<?php
/* This file is part of the Jeedom plugin « Vennu ».
 *
 * This program is free software: you can redistribute it and/or modify it
 * under the terms of the GNU Affero General Public License as published by the
 * Free Software Foundation, version 3. See the LICENSE file.
 */

/*
 * Plugin « Vennu » : chaque salle d'un lieu Vennu devient un équipement Jeedom
 * (occupée, minutes avant la prochaine réservation…). Le plugin ne pilote
 * aucun appareil : l'utilisateur écrit ses propres scénarios.
 *
 * - Toutes les minutes (cron) : lecture du planning dans Vennu, avec la clé
 *   du lieu (en-tête Authorization, jamais écrite dans le journal).
 *   puis calcul des valeurs de chaque salle à partir du dernier planning reçu. Si Vennu ne répond pas, le dernier planning connu
 *   continue de servir.
 * - Agenda (facultatif, plugin « Agenda » de Jeedom) : après chaque lecture
 *   réussie, les « modèles d'évènement » préparés par l'utilisateur créent,
 *   déplacent ou suppriment des évènements dans l'Agenda. Les actions de ces
 *   évènements sont celles que l'utilisateur a choisies ; c'est l'Agenda qui
 *   les lance. Voir vennuAgenda.class.php.
 */

require_once __DIR__ . '/../../../../core/php/core.inc.php';
require_once __DIR__ . '/vennuSchedule.class.php';
require_once __DIR__ . '/vennuAgenda.class.php';
require_once __DIR__ . '/vennuThermostat.class.php';

class vennu extends eqLogic {
	/* La clé du lieu est rangée chiffrée par Jeedom. */
	public static $_encryptConfigKey = array('apiKey');

	const DEFAULT_URL = 'https://vennu.app';
	const HTTP_TIMEOUT = 20;

	/* ------------------------------------------------------------- tâches */

	/* Chaque minute : lecture de Vennu (et mise à jour de l'Agenda), puis calcul des valeurs. */
	public static function cron() {
		try {
			self::refreshFromVennu();
		} catch (Exception $e) {
			// Déjà noté dans le journal et dans « Connexion Vennu OK » : le dernier planning reçu continue de servir.
			self::updateAllValues();
		}
	}

	/* ------------------------------------------------------ lecture Vennu */

	/** Adresse et clé enregistrées (ou celles passées en paramètre, pour un test). */
	public static function connectionSettings($url = null, $key = null) {
		$url = trim((string) ($url !== null && $url !== '' ? $url : config::byKey('url', __CLASS__, self::DEFAULT_URL)));
		$key = trim((string) ($key !== null && $key !== '' ? $key : config::byKey('apiKey', __CLASS__, '')));
		return array($url === '' ? self::DEFAULT_URL : $url, $key);
	}

	/** Lit le planning dans Vennu. Lève une exception avec un message lisible. */
	public static function fetchSchedule($url = null, $key = null) {
		list($url, $key) = self::connectionSettings($url, $key);
		$endpoint = vennuSchedule::scheduleUrl($url);
		if ($endpoint === '') {
			throw new Exception(__('Adresse de Vennu invalide (elle doit commencer par https://)', __FILE__));
		}
		if ($key === '') {
			throw new Exception(__('Aucune clé saisie : créez-en une dans Vennu (réglages du lieu, « Domotique (Jeedom) »)', __FILE__));
		}
		$ch = curl_init($endpoint);
		curl_setopt_array($ch, array(
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_FOLLOWLOCATION => false,
			CURLOPT_CONNECTTIMEOUT => 10,
			CURLOPT_TIMEOUT => self::HTTP_TIMEOUT,
			CURLOPT_HTTPHEADER => array(
				'Authorization: Bearer ' . $key,
				'Accept: application/json',
				'User-Agent: jeedom-vennu',
			),
		));
		$body = curl_exec($ch);
		$code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
		$curlError = curl_error($ch);
		curl_close($ch);

		if ($body === false) {
			throw new Exception(__('Vennu injoignable', __FILE__) . ' : ' . $curlError);
		}
		if ($code === 401) {
			throw new Exception(__('Clé refusée par Vennu (incorrecte ou révoquée)', __FILE__));
		}
		if ($code === 429) {
			throw new Exception(__('Trop de lectures : Vennu demande d\'attendre une minute', __FILE__));
		}
		if ($code !== 200) {
			throw new Exception(__('Vennu a répondu par une erreur', __FILE__) . ' (HTTP ' . $code . ')');
		}
		$data = json_decode($body, true);
		$problem = vennuSchedule::validate($data);
		if ($problem !== '') {
			throw new Exception(__('Réponse de Vennu inattendue', __FILE__) . ' (' . $problem . ')');
		}
		return $data;
	}

	/** Lit Vennu, range le planning, met à jour les salles et leurs valeurs.
	 * Renvoie le résumé de la synchronisation (lieu, salles créées, renommées, absentes). */
	public static function refreshFromVennu() {
		try {
			$data = self::fetchSchedule();
		} catch (Exception $e) {
			log::add(__CLASS__, 'error', __('Lecture de Vennu impossible', __FILE__) . ' : ' . $e->getMessage());
			self::setConnectionState(false, $e->getMessage());
			throw $e;
		}
		config::save('schedule', json_encode($data), __CLASS__);
		config::save('lastSuccess', time(), __CLASS__);
		log::add(__CLASS__, 'debug', 'Planning lu : ' . count($data['rooms']) . ' salle(s), ' . count($data['bookings']) . ' réservation(s)');
		$sync = self::syncRooms($data);
		self::setConnectionState(true, '');
		self::updateAllValues();
		$sync['venue'] = $data['venue']['name'];
		try {
			$sync['agenda'] = self::syncAgenda($data);
		} catch (Throwable $e) {
			log::add(__CLASS__, 'error', __('Agenda : mise à jour impossible', __FILE__) . ' : ' . $e->getMessage());
		}
		return $sync;
	}

	/** Dernier planning reçu (tableau), ou null. */
	public static function storedSchedule() {
		$value = config::byKey('schedule', __CLASS__, '');
		if (is_array($value)) {
			return $value;
		}
		$decoded = json_decode((string) $value, true);
		return is_array($decoded) ? $decoded : null;
	}

	/* ------------------------------------------------------- équipements */

	/** Crée les salles nouvelles, renomme celles qui ont changé, signale celles qui ont disparu. */
	public static function syncRooms($data) {
		$created = 0;
		$renamed = 0;
		$missing = 0;

		$venue = self::byLogicalId('venue', __CLASS__);
		if (!is_object($venue)) {
			$venue = self::newEquipment('venue', $data['venue']['name']);
			$venue->setConfiguration('type', 'venue');
			self::saveWithUniqueName($venue);
			$created++;
		}

		$seen = array();
		foreach ($data['rooms'] as $room) {
			$roomId = (string) $room['id'];
			$name = trim((string) $room['name']) !== '' ? trim((string) $room['name']) : $roomId;
			$seen[$roomId] = true;
			$eq = self::byLogicalId('room_' . $roomId, __CLASS__);
			if (!is_object($eq)) {
				$eq = self::newEquipment('room_' . $roomId, $name);
				$eq->setConfiguration('type', 'room');
				$eq->setConfiguration('roomId', $roomId);
				$eq->setConfiguration('vennuName', $name);
				self::saveWithUniqueName($eq);
				log::add(__CLASS__, 'info', __('Salle ajoutée', __FILE__) . ' : ' . $name);
				$created++;
				continue;
			}
			$changed = false;
			$oldName = (string) $eq->getConfiguration('vennuName', '');
			if ($oldName !== $name) {
				// Renommée dans Vennu : on suit, sauf si l'équipement a été renommé dans Jeedom.
				if ($eq->getName() === $oldName) {
					$eq->setName($name);
					$renamed++;
				}
				$eq->setConfiguration('vennuName', $name);
				$changed = true;
			}
			if ((int) $eq->getConfiguration('missing', 0) === 1) {
				$eq->setConfiguration('missing', 0);
				$changed = true;
			}
			if ($changed) {
				self::saveWithUniqueName($eq);
			}
		}

		foreach (self::byType(__CLASS__) as $eq) {
			if ($eq->getConfiguration('type') !== 'room' || isset($seen[(string) $eq->getConfiguration('roomId')])) {
				continue;
			}
			$missing++;
			if ((int) $eq->getConfiguration('missing', 0) !== 1) {
				$eq->setConfiguration('missing', 1);
				$eq->save();
				log::add(__CLASS__, 'warning', __('Salle absente de Vennu (équipement gardé, à supprimer à la main si elle n\'existe plus)', __FILE__) . ' : ' . $eq->getName());
			}
		}
		return array('created' => $created, 'renamed' => $renamed, 'missing' => $missing, 'rooms' => count($data['rooms']));
	}

	private static function newEquipment($logicalId, $name) {
		$eq = new self();
		$eq->setEqType_name(__CLASS__);
		$eq->setLogicalId($logicalId);
		$eq->setName($name);
		$eq->setIsEnable(1);
		$eq->setIsVisible(1);
		return $eq;
	}

	/* Un autre équipement peut déjà porter ce nom dans le même objet : on ajoute un numéro. */
	private static function saveWithUniqueName($eq) {
		$base = $eq->getName();
		for ($i = 1; $i <= 20; $i++) {
			try {
				$eq->save();
				return;
			} catch (Exception $e) {
				if ($i === 20) {
					throw $e;
				}
				$eq->setName($base . ' (' . ($i + 1) . ')');
			}
		}
	}

	/* --------------------------------------------------------- valeurs */

	/** Calcule et publie les valeurs de chaque salle à partir du dernier planning. */
	public static function updateAllValues() {
		$schedule = self::storedSchedule();
		if ($schedule === null) {
			return;
		}
		$now = time();
		foreach (self::byType(__CLASS__, true) as $eq) {
			if ($eq->getConfiguration('type') !== 'room') {
				continue;
			}
			$values = vennuSchedule::roomValues($schedule, $eq->getConfiguration('roomId'), $now);
			foreach ($values as $logicalId => $value) {
				$eq->checkAndUpdateCmd($logicalId, $value);
			}
		}
	}

	private static function setConnectionState($ok, $error) {
		$venue = self::byLogicalId('venue', __CLASS__);
		if (!is_object($venue)) {
			return;
		}
		$venue->checkAndUpdateCmd('connectionOk', $ok ? 1 : 0);
		if ($ok) {
			$venue->checkAndUpdateCmd('lastSuccess', date('Y-m-d H:i:s'));
			$venue->checkAndUpdateCmd('lastError', vennuSchedule::NONE_TEXT);
		} else {
			$venue->checkAndUpdateCmd('lastError', date('Y-m-d H:i') . ' ' . $error);
		}
	}

	/* ------------------------------------------------ Agenda (calendar) */

	/* Marques rangées dans chaque évènement créé par le plugin (paramètres de l'évènement). */
	const AGENDA_TEMPLATE = 'vennuTemplate';
	const AGENDA_ACTIONS = 'vennuActions';
	const AGENDA_LOOK = 'vennuLook';
	const AGENDA_DAY = 'vennuDay'; // jour de l'évènement (modèles « un seul évènement par jour »)

	/** Le plugin Agenda (calendar) est-il installé et actif ? */
	public static function agendaAvailable() {
		try {
			$plugin = plugin::byId('calendar');
			if (!is_object($plugin) || $plugin->isActive() != 1) {
				return false;
			}
		} catch (Throwable $e) {
			return false;
		}
		if (!class_exists('calendar_event')) {
			$file = __DIR__ . '/../../../calendar/core/class/calendar.class.php';
			if (file_exists($file)) {
				require_once $file;
			}
		}
		return class_exists('calendar') && class_exists('calendar_event');
	}

	/** Modèles d'évènement enregistrés (nettoyés). */
	public static function eventTemplates() {
		$value = config::byKey('eventTemplates', __CLASS__, array());
		if (!is_array($value)) {
			$value = json_decode((string) $value, true);
		}
		$result = array();
		if (is_array($value)) {
			foreach ($value as $template) {
				try {
					$result[] = vennuAgenda::normalizeTemplate($template);
				} catch (Throwable $e) {
					// Modèle illisible : ignoré.
				}
			}
		}
		return $result;
	}

	/** Enregistre les modèles venus de la page du plugin (commandes en #[Objet][Équipement][Commande]#). */
	public static function saveEventTemplates($templates) {
		if (!is_array($templates)) {
			throw new Exception(__('Modèles d\'évènement illisibles', __FILE__));
		}
		$clean = array();
		$ids = array();
		foreach ($templates as $template) {
			if (!is_array($template)) {
				continue;
			}
			foreach (array('start', 'end', 'endNextDay', 'endIdle') as $key) {
				if (isset($template[$key]) && is_array($template[$key])) {
					$template[$key] = jeedom::fromHumanReadable($template[$key]);
				}
			}
			$template = vennuAgenda::normalizeTemplate($template);
			while (isset($ids[$template['id']])) {
				$template['id'] = 'tpl_' . bin2hex(random_bytes(6));
			}
			$ids[$template['id']] = true;
			$clean[] = $template;
		}
		config::save('eventTemplates', json_encode($clean), __CLASS__);
		return $clean;
	}

	/**
	 * Met l'Agenda en accord avec le planning : crée, déplace ou supprime les
	 * évènements des modèles. Les évènements finis ne sont jamais touchés.
	 */
	public static function syncAgenda($schedule = null) {
		$summary = array('created' => 0, 'moved' => 0, 'updated' => 0, 'removed' => 0, 'errors' => 0, 'agendaMissing' => 0);
		$templates = self::eventTemplates();
		if ($schedule === null) {
			$schedule = self::storedSchedule();
		}
		if ($schedule === null) {
			return $summary;
		}
		if (!self::agendaAvailable()) {
			if (count($templates) > 0) {
				$summary['agendaMissing'] = 1;
				log::add(__CLASS__, 'warning', __('Agenda : le plugin Agenda n\'est pas installé ou pas activé, aucun évènement créé', __FILE__));
			}
			return $summary;
		}
		$now = time();
		vennuThermostat::begin();
		$byTemplate = array();
		foreach (calendar_event::searchByCmd_param('"' . self::AGENDA_TEMPLATE . '"') as $event) {
			$templateId = (string) $event->getCmd_param(self::AGENDA_TEMPLATE, '');
			if ($templateId === '' || strtotime($event->getEndDate()) <= $now) {
				continue; // pas à nous, ou fini : gardé tel quel dans l'historique
			}
			$byTemplate[$templateId][] = $event;
		}
		$calendars = array();
		foreach ($templates as $template) {
			$events = isset($byTemplate[$template['id']]) ? $byTemplate[$template['id']] : array();
			unset($byTemplate[$template['id']]);
			$calendar = $template['calendar'] !== '' ? eqLogic::byId($template['calendar']) : null;
			$usable = is_object($calendar) && $calendar->getEqType_name() == 'calendar';
			if ($template['enabled'] == 1 && count(vennuAgenda::problems($template)) == 0 && !$usable) {
				log::add(__CLASS__, 'warning', __('Agenda : agenda introuvable pour le modèle', __FILE__) . ' « ' . $template['name'] . ' »');
			}
			$active = $usable && $template['enabled'] == 1 && count(vennuAgenda::problems($template)) == 0;
			$existing = array();
			$kept = array();
			$anchors = array();
			$index = array();
			foreach ($events as $event) {
				if (!$active || $event->getEqLogic_id() != $calendar->getId()) {
					$calendars[$event->getEqLogic_id()] = true;
					self::removeAgendaEvent($event, $summary);
					continue;
				}
				$interval = array('id' => $event->getId(), 'start' => strtotime($event->getStartDate()), 'end' => strtotime($event->getEndDate()));
				// Réservation finie mais évènement prolongé après elle (« Finir … minutes après ») : il va à son terme.
				$day = (string) $event->getCmd_param(self::AGENDA_DAY, '');
				if ($interval['start'] <= $now && $interval['end'] - 60 * $template['endOffset'] <= $now) {
					$kept[] = array_merge($interval, array('day' => $day));
				}
				// Évènement « par jour » commencé : il garde son début tant que la journée a encore des réservations.
				if ($interval['start'] <= $now && $day !== '') {
					$anchors[] = array('start' => $interval['start'], 'day' => $day);
				}
				$existing[] = $interval;
				$index[$event->getId()] = $event;
			}
			if (!$active) {
				continue;
			}
			$desired = vennuAgenda::desiredEvents($schedule, $template, $now, $kept, $template['dailyEvent'] == 1 ? $anchors : array());
			$plan = vennuAgenda::reconcile($desired, $existing);
			foreach ($plan['keep'] as $keep) {
				self::updateAgendaEvent($index[$keep['id']], $template, $keep, false, $summary);
			}
			foreach ($plan['move'] as $move) {
				self::updateAgendaEvent($index[$move['id']], $template, $move, true, $summary);
			}
			foreach ($plan['remove'] as $id) {
				self::removeAgendaEvent($index[$id], $summary);
			}
			foreach ($plan['create'] as $interval) {
				self::createAgendaEvent($calendar, $template, $interval, $summary);
			}
			if (count($plan['move']) + count($plan['remove']) + count($plan['create']) > 0) {
				$calendars[$calendar->getId()] = true;
			}
		}
		// Modèles supprimés : leurs évènements à venir sont retirés.
		foreach ($byTemplate as $events) {
			foreach ($events as $event) {
				$calendars[$event->getEqLogic_id()] = true;
				self::removeAgendaEvent($event, $summary);
			}
		}
		self::followSmartStarts($now);
		foreach (array_keys($calendars) as $calendarId) {
			$calendar = eqLogic::byId($calendarId);
			if (is_object($calendar)) {
				$calendar->refreshWidget();
			}
		}
		if ($summary['created'] + $summary['moved'] + $summary['updated'] + $summary['removed'] + $summary['errors'] > 0) {
			log::add(__CLASS__, 'info', 'Agenda : ' . json_encode($summary));
		}
		return $summary;
	}

	/*
	 * Démarrages anticipés du Thermostat : retient ceux qui visent nos évènements
	 * à venir, oublie les évènements disparus, fait recalculer les thermostats
	 * dont un démarrage a été effacé (voir vennuThermostat.class.php).
	 */
	private static function followSmartStarts($now) {
		if (!vennuThermostat::available()) {
			return;
		}
		$live = array();
		foreach (calendar_event::searchByCmd_param('"' . self::AGENDA_TEMPLATE . '"') as $event) {
			if ((string) $event->getCmd_param(self::AGENDA_TEMPLATE, '') === '' || strtotime($event->getEndDate()) <= $now) {
				continue;
			}
			$live[(string) $event->getId()] = true;
			if (strtotime($event->getStartDate()) > $now && $event->getCmd_param('in_progress', 0) != 1) {
				vennuThermostat::remember($event);
			}
		}
		vennuThermostat::finish($live);
	}

	/*
	 * Réservation annulée ou repoussée alors que le Thermostat a déjà commencé
	 * à chauffer en avance pour elle : les actions de fin de l'évènement sont
	 * lancées (par exemple Absent), sauf si un autre évènement en cours utilise
	 * le même mode. Sans actions de fin, rien n'est lancé.
	 */
	private static function stopPreheat($event, $snap, $now) {
		if (strtotime($snap['start']) <= $now || $event->getCmd_param('in_progress', 0) == 1) {
			return;
		}
		if (count((array) $event->getCmd_param('end', array())) == 0 || !vennuThermostat::preheatStarted($snap, $now) || vennuThermostat::usedByAnotherRunningEvent($snap)) {
			return;
		}
		log::add(__CLASS__, 'info', 'Thermostat : chauffe anticipée arrêtée (réservation annulée ou repoussée), actions de fin de « ' . $event->getCmd_param('eventName', '') . ' » lancées');
		$event->doAction('end');
	}

	private static function agendaDate($ts) {
		return date('Y-m-d H:i:s', $ts);
	}

	private static function createAgendaEvent($calendar, $template, $interval, &$summary) {
		try {
			$event = new calendar_event();
			$event->setEqLogic_id($calendar->getId());
			$event->setCmd_param('eventName', $template['name']);
			$event->setCmd_param('icon', '');
			$event->setCmd_param('color', $template['color']);
			$event->setCmd_param('text_color', $template['textColor']);
			$event->setCmd_param('transparent', 0);
			$event->setCmd_param('noDisplayOnDashboard', $template['hideOnWidget']);
			$endActions = vennuAgenda::endActionsFor($template, $interval['endCase']);
			$event->setCmd_param('start', $template['start']);
			$event->setCmd_param('end', $endActions);
			$event->setCmd_param(self::AGENDA_TEMPLATE, $template['id']);
			$event->setCmd_param(self::AGENDA_DAY, $template['dailyEvent'] == 1 ? $interval['day'] : '');
			$event->setCmd_param(self::AGENDA_ACTIONS, vennuAgenda::actionsFingerprint($template['start'], $endActions));
			$event->setCmd_param(self::AGENDA_LOOK, vennuAgenda::lookFingerprint($template['name'], $template['color'], $template['textColor'], $template['hideOnWidget']));
			$event->setRepeat('enable', 0);
			$event->setStartDate(self::agendaDate($interval['start']));
			$event->setEndDate(self::agendaDate($interval['end']));
			$event->save();
			$summary['created']++;
			log::add(__CLASS__, 'debug', 'Agenda : « ' . $template['name'] . ' » ' . self::agendaDate($interval['start']) . ' → ' . self::agendaDate($interval['end']));
		} catch (Throwable $e) {
			$summary['errors']++;
			log::add(__CLASS__, 'error', __('Agenda : évènement non créé', __FILE__) . ' « ' . $template['name'] . ' » : ' . $e->getMessage());
		}
	}

	/**
	 * Met l'évènement à l'heure (si $moved) et au goût du modèle : actions de
	 * début et de fin (celle qui convient à la suite : lendemain, longue
	 * absence…), nom et couleurs suivent le modèle tant que l'utilisateur ne
	 * les a pas changés à la main dans l'Agenda ; sinon ses changements sont gardés.
	 * $wanted : array('start', 'end', 'day', 'endCase').
	 */
	private static function updateAgendaEvent($event, $template, $wanted, $moved, &$summary) {
		try {
			$changed = false;
			$snap = vennuThermostat::snapshot($event);
			if ($moved && (strtotime($event->getStartDate()) != $wanted['start'] || strtotime($event->getEndDate()) != $wanted['end'])) {
				vennuThermostat::forget($snap);
				if ($wanted['start'] > strtotime($snap['start'])) {
					self::stopPreheat($event, $snap, time());
				}
				$event->setStartDate(self::agendaDate($wanted['start']));
				$event->setEndDate(self::agendaDate($wanted['end']));
			} else {
				$moved = false;
			}
			$day = $template['dailyEvent'] == 1 ? $wanted['day'] : '';
			if ((string) $event->getCmd_param(self::AGENDA_DAY, '') !== $day) {
				$event->setCmd_param(self::AGENDA_DAY, $day);
				$changed = true;
			}
			$endActions = vennuAgenda::endActionsFor($template, $wanted['endCase']);
			$actionsNow = vennuAgenda::actionsFingerprint($event->getCmd_param('start', array()), $event->getCmd_param('end', array()));
			$actionsWanted = vennuAgenda::actionsFingerprint($template['start'], $endActions);
			if ($actionsNow !== $actionsWanted && $actionsNow === $event->getCmd_param(self::AGENDA_ACTIONS, '')) {
				vennuThermostat::forget($snap);
				$event->setCmd_param('start', $template['start']);
				$event->setCmd_param('end', $endActions);
				$event->setCmd_param(self::AGENDA_ACTIONS, $actionsWanted);
				$changed = true;
			}
			$lookNow = vennuAgenda::lookFingerprint($event->getCmd_param('eventName', ''), $event->getCmd_param('color', ''), $event->getCmd_param('text_color', ''), $event->getCmd_param('noDisplayOnDashboard', 0));
			$lookWanted = vennuAgenda::lookFingerprint($template['name'], $template['color'], $template['textColor'], $template['hideOnWidget']);
			if ($lookNow !== $lookWanted && $lookNow === $event->getCmd_param(self::AGENDA_LOOK, '')) {
				$event->setCmd_param('eventName', $template['name']);
				$event->setCmd_param('color', $template['color']);
				$event->setCmd_param('text_color', $template['textColor']);
				$event->setCmd_param('noDisplayOnDashboard', $template['hideOnWidget']);
				$event->setCmd_param(self::AGENDA_LOOK, $lookWanted);
				$changed = true;
			}
			if ($moved || $changed) {
				$event->save();
				$summary[$moved ? 'moved' : 'updated']++;
			}
		} catch (Throwable $e) {
			$summary['errors']++;
			log::add(__CLASS__, 'error', __('Agenda : évènement non mis à jour', __FILE__) . ' « ' . $template['name'] . ' » : ' . $e->getMessage());
		}
	}

	/**
	 * Retire un évènement à venir ; s'il est en cours (ou si le Thermostat a déjà
	 * commencé à chauffer en avance pour lui), ses actions de fin sont lancées
	 * d'abord. Le démarrage anticipé programmé pour lui est effacé.
	 */
	private static function removeAgendaEvent($event, &$summary) {
		try {
			$snap = vennuThermostat::snapshot($event);
			if ($event->getCmd_param('in_progress', 0) == 1) {
				$event->doAction('end');
			} else {
				self::stopPreheat($event, $snap, time());
			}
			vennuThermostat::forget($snap);
			$event->remove();
			vennuThermostat::drop($snap['id']);
			$summary['removed']++;
		} catch (Throwable $e) {
			$summary['errors']++;
			log::add(__CLASS__, 'error', __('Agenda : évènement non supprimé', __FILE__) . ' : ' . $e->getMessage());
		}
	}

	/* ------------------------------------------------------- commandes */

	public function postSave() {
		$order = 0;
		if ($this->getConfiguration('type') === 'venue') {
			$this->ensureCmd('connectionOk', __('Connexion Vennu OK', __FILE__), 'info', 'binary', '', $order++);
			$this->ensureCmd('lastSuccess', __('Dernière lecture réussie', __FILE__), 'info', 'string', '', $order++);
			$this->ensureCmd('lastError', __('Dernière erreur', __FILE__), 'info', 'string', '', $order++);
		} else {
			$this->ensureCmd('occupied', __('Occupée', __FILE__), 'info', 'binary', '', $order++);
			$this->ensureCmd('minutesToNext', __('Minutes avant la prochaine réservation', __FILE__), 'info', 'numeric', 'min', $order++);
			$this->ensureCmd('nextStart', __('Début de la prochaine réservation', __FILE__), 'info', 'string', '', $order++);
			$this->ensureCmd('currentEnd', __('Fin de l\'occupation en cours', __FILE__), 'info', 'string', '', $order++);
			$this->ensureCmd('minutesToEnd', __('Minutes avant la fin', __FILE__), 'info', 'numeric', 'min', $order++);
			$this->ensureCmd('remainingToday', __('Réservations restantes aujourd\'hui', __FILE__), 'info', 'numeric', '', $order++);
		}
		$this->ensureCmd('refresh', __('Rafraîchir', __FILE__), 'action', 'other', '', $order++);
	}

	private function ensureCmd($logicalId, $name, $type, $subType, $unit, $order) {
		$cmd = $this->getCmd(null, $logicalId);
		if (is_object($cmd)) {
			return $cmd;
		}
		$cmd = new vennuCmd();
		$cmd->setLogicalId($logicalId);
		$cmd->setEqLogic_id($this->getId());
		$cmd->setName($name);
		$cmd->setType($type);
		$cmd->setSubType($subType);
		$cmd->setOrder($order);
		if ($unit !== '') {
			$cmd->setUnite($unit);
		}
		if ($subType === 'numeric' && $unit === 'min') {
			$cmd->setConfiguration('minValue', 0);
		}
		$cmd->save();
		return $cmd;
	}
}

class vennuCmd extends cmd {
	/* Les commandes sont créées par le plugin : pas de suppression depuis la page de l'équipement. */
	public function dontRemoveCmd() {
		return true;
	}

	public function execute($_options = array()) {
		if ($this->getLogicalId() === 'refresh') {
			vennu::refreshFromVennu();
		}
	}
}
