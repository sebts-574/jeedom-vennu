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
 * - Toutes les 5 minutes (cron5) : lecture du planning dans Vennu, avec la clé
 *   du lieu (en-tête Authorization, jamais écrite dans le journal).
 * - Toutes les minutes (cron) : calcul des valeurs de chaque salle à partir du
 *   dernier planning reçu. Si Vennu ne répond pas, le dernier planning connu
 *   continue de servir.
 */

require_once __DIR__ . '/../../../../core/php/core.inc.php';
require_once __DIR__ . '/vennuSchedule.class.php';

class vennu extends eqLogic {
	/* La clé du lieu est rangée chiffrée par Jeedom. */
	public static $_encryptConfigKey = array('apiKey');

	const DEFAULT_URL = 'https://vennu.app';
	const HTTP_TIMEOUT = 20;

	/* ------------------------------------------------------------- tâches */

	public static function cron() {
		self::updateAllValues();
	}

	public static function cron5() {
		try {
			self::refreshFromVennu();
		} catch (Exception $e) {
			// Déjà noté dans le journal et dans « Connexion Vennu OK ».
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
