<?php
/* This file is part of the Jeedom plugin « Vennu » (AGPL-3.0, see LICENSE). */

/*
 * Démarrage anticipé du plugin Thermostat (« Smart start »), 23/12/2026.
 *
 * Le Thermostat lit l'Agenda et programme lui-même, à l'avance, le mode prévu
 * par le prochain évènement (une tâche thermostat::pull avec l'option
 * « smartThermostat »). Quand le plugin Vennu retire ou déplace un évènement,
 * le Thermostat ne l'efface pas s'il ne trouve aucun autre évènement après :
 * il chaufferait pour une réservation annulée. Ici :
 *  1. on efface le démarrage programmé pour l'évènement retiré ou déplacé
 *     (même agenda, même heure, même commande), puis on demande au Thermostat
 *     de recalculer son prochain démarrage ;
 *  2. si ce démarrage a déjà eu lieu (chauffe anticipée en cours) et que la
 *     réservation est annulée ou repoussée, on lance les actions de fin de
 *     l'évènement, sauf si un autre évènement en cours utilise ce mode ou si
 *     le thermostat n'est plus dans le mode lancé (changé à la main).
 *
 * Rien ne se passe si le plugin Thermostat n'est pas installé. On ne touche
 * qu'aux démarrages qui visent un évènement créé par le plugin Vennu.
 */

require_once __DIR__ . '/vennuAgenda.class.php';

class vennuThermostat {
	const MEMO = 'smartStarts'; // config du plugin : démarrages vus, par évènement

	private static $crons = null;
	private static $touched = array();
	private static $memo = null;
	private static $memoChanged = false;

	public static function available() {
		return class_exists('thermostat') && class_exists('cron') && method_exists('cron', 'searchClassAndFunction');
	}

	/* Début d'une synchronisation de l'Agenda. */
	public static function begin() {
		self::$crons = null;
		self::$touched = array();
		self::$memo = null;
		self::$memoChanged = false;
	}

	/* Ce qu'il faut savoir d'un évènement avant de le changer. */
	public static function snapshot($event) {
		return array(
			'id' => (string) $event->getId(),
			'calendar' => (string) $event->getEqLogic_id(),
			'start' => (string) $event->getStartDate(),
			'end' => (string) $event->getEndDate(),
			'cmds' => vennuAgenda::actionCmdIds(array_merge((array) $event->getCmd_param('start', array()), (array) $event->getCmd_param('end', array()))),
			'startCmds' => vennuAgenda::actionCmdIds((array) $event->getCmd_param('start', array())),
		);
	}

	/* Démarrages anticipés programmés : array(array('cron', 'thermostat', 'next')). */
	private static function smartCrons() {
		if (self::$crons !== null) {
			return self::$crons;
		}
		self::$crons = array();
		$found = cron::searchClassAndFunction('thermostat', 'pull', '"smartThermostat":1');
		foreach (is_array($found) ? $found : array() as $cron) {
			$options = $cron->getOption();
			if (!is_array($options) || !isset($options['thermostat_id'], $options['next']) || !is_array($options['next'])) {
				continue;
			}
			self::$crons[] = array('cron' => $cron, 'thermostat' => (string) $options['thermostat_id'], 'next' => $options['next']);
		}
		return self::$crons;
	}

	private static function thermostatCmdId($thermostatId) {
		$thermostat = thermostat::byId($thermostatId);
		if (!is_object($thermostat)) {
			return '';
		}
		$cmd = $thermostat->getCmd(null, 'thermostat');
		return is_object($cmd) ? (string) $cmd->getId() : '';
	}

	private static function matching($snap) {
		$result = array();
		if (count($snap['cmds']) == 0) {
			return $result;
		}
		foreach (self::smartCrons() as $i => $c) {
			if (vennuAgenda::smartStartMatches($c['next'], $snap['calendar'], array($snap['start'], $snap['end']), $snap['cmds'], self::thermostatCmdId($c['thermostat']))) {
				$result[$i] = $c;
			}
		}
		return $result;
	}

	/* Mesure 1 : efface les démarrages programmés pour cet évènement (avant retrait ou déplacement). */
	public static function forget($snap) {
		if (!self::available()) {
			return 0;
		}
		$count = 0;
		try {
			foreach (self::matching($snap) as $i => $c) {
				$c['cron']->remove(false);
				unset(self::$crons[$i]);
				self::$touched[$c['thermostat']] = true;
				$count++;
				log::add('vennu', 'info', 'Thermostat : démarrage anticipé du ' . $c['next']['date'] . ' effacé (thermostat ' . $c['thermostat'] . ')');
			}
		} catch (Throwable $e) {
			log::add('vennu', 'error', 'Thermostat : ' . $e->getMessage());
		}
		return $count;
	}

	private static function &memo() {
		if (self::$memo === null) {
			$value = config::byKey(self::MEMO, 'vennu', array());
			self::$memo = is_array($value) ? $value : array();
		}
		return self::$memo;
	}

	/* Retient les démarrages programmés pour un évènement pas encore commencé (pour la mesure 2). */
	public static function remember($event) {
		if (!self::available()) {
			return;
		}
		try {
			$snap = self::snapshot($event);
			$memo = &self::memo();
			$seen = isset($memo[$snap['id']]) ? $memo[$snap['id']] : array();
			foreach (self::matching($snap) as $c) {
				$key = $c['thermostat'] . '@' . $c['next']['date'];
				$schedule = isset($c['next']['schedule']) ? intval(strtotime($c['next']['schedule'])) : 0;
				// On garde le plus tôt : après le démarrage, le Thermostat peut reprogrammer plus tard le même évènement.
				if (isset($seen[$key]['schedule']) && $seen[$key]['schedule'] > 0 && ($schedule == 0 || $seen[$key]['schedule'] < $schedule)) {
					$schedule = $seen[$key]['schedule'];
				}
				$record = array(
					'thermostat' => $c['thermostat'],
					'date' => (string) $c['next']['date'],
					'schedule' => $schedule,
					'type' => isset($c['next']['type']) ? (string) $c['next']['type'] : '',
					'cmd' => isset($c['next']['cmd']) ? (string) $c['next']['cmd'] : '',
					'consigne' => isset($c['next']['consigne']) ? (string) $c['next']['consigne'] : '',
				);
				if (!isset($seen[$key]) || $seen[$key] != $record) {
					$seen[$key] = $record;
					$memo[$snap['id']] = $seen;
					self::$memoChanged = true;
				}
			}
		} catch (Throwable $e) {
			log::add('vennu', 'error', 'Thermostat : ' . $e->getMessage());
		}
	}

	/*
	 * Mesure 2 : la chauffe anticipée de cet évènement a-t-elle commencé ?
	 * Oui si l'heure d'un démarrage retenu est passée et que le thermostat est
	 * toujours dans le mode (ou à la consigne) prévu par cet évènement.
	 */
	public static function preheatStarted($snap, $now) {
		if (!self::available()) {
			return false;
		}
		try {
			$memo = &self::memo();
			if (!isset($memo[$snap['id']])) {
				return false;
			}
			foreach ($memo[$snap['id']] as $r) {
				if ($r['schedule'] == 0 || $r['schedule'] > $now || $r['date'] !== $snap['start']) {
					continue;
				}
				$thermostat = thermostat::byId($r['thermostat']);
				if (!is_object($thermostat) || $thermostat->getIsEnable() != 1) {
					continue;
				}
				if ($r['type'] == 'mode') {
					$mode = cmd::byId($r['cmd']);
					$current = $thermostat->getCmd(null, 'mode');
					if (is_object($mode) && is_object($current) && $current->execCmd() == $mode->getName()) {
						return true;
					}
				} elseif ($r['type'] == 'thermostat') {
					$order = $thermostat->getCmd(null, 'order');
					if (is_object($order) && is_numeric($r['consigne']) && floatval($order->execCmd()) == floatval($r['consigne'])) {
						return true;
					}
				}
			}
		} catch (Throwable $e) {
			log::add('vennu', 'error', 'Thermostat : ' . $e->getMessage());
		}
		return false;
	}

	/* Un autre évènement en cours de l'Agenda lance-t-il aussi une de ces commandes ? */
	public static function usedByAnotherRunningEvent($snap) {
		foreach ($snap['startCmds'] as $cmdId) {
			foreach (calendar_event::searchByCmd($cmdId) as $other) {
				if ((string) $other->getId() !== $snap['id'] && $other->getCmd_param('in_progress', 0) == 1) {
					return true;
				}
			}
		}
		return false;
	}

	public static function drop($eventId) {
		$memo = &self::memo();
		if (isset($memo[(string) $eventId])) {
			unset($memo[(string) $eventId]);
			self::$memoChanged = true;
		}
	}

	/* Fin d'une synchronisation : oubli des évènements disparus, recalcul des thermostats touchés. */
	public static function finish($liveIds) {
		if (!self::available()) {
			return;
		}
		$memo = &self::memo();
		foreach (array_keys($memo) as $id) {
			if (!isset($liveIds[(string) $id])) {
				unset($memo[$id]);
				self::$memoChanged = true;
			}
		}
		if (self::$memoChanged) {
			config::save(self::MEMO, $memo, 'vennu');
		}
		foreach (array_keys(self::$touched) as $thermostatId) {
			try {
				$thermostat = thermostat::byId($thermostatId);
				if (!is_object($thermostat) || $thermostat->getIsEnable() != 1 || $thermostat->getConfiguration('smart_start') != 1 || $thermostat->getConfiguration('engine', 'temporal') != 'temporal') {
					continue;
				}
				// Comme le Thermostat lui-même (thermostat::pull) : ce calcul ponctuel ne doit pas changer sa régulation.
				$threshold = $thermostat->getCache('temporal_threshold', 0);
				$thermostat->getNextState();
				$thermostat->setCache('temporal_threshold', $threshold);
			} catch (Throwable $e) {
				log::add('vennu', 'error', 'Thermostat : ' . $e->getMessage());
			}
		}
		self::$touched = array();
	}
}
