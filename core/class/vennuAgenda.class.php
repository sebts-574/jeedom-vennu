<?php
/* This file is part of the Jeedom plugin « Vennu ».
 *
 * This program is free software: you can redistribute it and/or modify it
 * under the terms of the GNU Affero General Public License as published by the
 * Free Software Foundation, version 3. See the LICENSE file.
 */

/*
 * Calcul des évènements de l'Agenda à partir des réservations Vennu, sans
 * Jeedom (testé par tests/agenda_test.php).
 *
 * Un « modèle d'évènement » est préparé une fois par l'utilisateur (nom,
 * agenda, actions de début et de fin, avance, décalage de fin) et associé à
 * une ou plusieurs salles. Chaque réservation d'une de ces salles donne un
 * évènement ; quand plusieurs réservations se chevauchent ou se suivent (y
 * compris dans des salles différentes qui partagent le même appareil), elles
 * ne donnent qu'un évènement, qui se termine à la fin de la dernière.
 */
class vennuAgenda {
	const MAX_START_OFFSET = 1440; // minutes (24 h)
	const MAX_END_OFFSET = 1440;
	const MIN_DURATION = 60; // secondes : l'Agenda refuse un évènement trop court
	const MAX_IDLE_DAYS = 60; // Vennu renvoie deux mois de réservations

	/* Modèle nettoyé (valeurs par défaut, bornes), ou exception si incomplet. */
	public static function normalizeTemplate($t) {
		if (!is_array($t)) {
			throw new Exception('invalid_template');
		}
		$id = isset($t['id']) ? preg_replace('/[^A-Za-z0-9_-]/', '', (string) $t['id']) : '';
		if ($id === '') {
			$id = 'tpl_' . bin2hex(random_bytes(6));
		}
		$rooms = self::idList(isset($t['rooms']) ? $t['rooms'] : array());
		$buildings = self::idList(isset($t['buildings']) ? $t['buildings'] : array());
		return array(
			'id' => $id,
			'enabled' => self::flag($t, 'enabled', 1),
			'name' => trim(isset($t['name']) ? (string) $t['name'] : ''),
			'calendar' => isset($t['calendar']) ? trim((string) $t['calendar']) : '',
			'rooms' => $rooms,
			'buildings' => $buildings,
			'startOffset' => self::bounded($t, 'startOffset', 0, 0, self::MAX_START_OFFSET),
			'endOffset' => self::bounded($t, 'endOffset', 0, -self::MAX_END_OFFSET, self::MAX_END_OFFSET),
			'color' => self::color($t, 'color', '#2980b9'),
			'textColor' => self::color($t, 'textColor', '#ffffff'),
			'hideOnWidget' => self::flag($t, 'hideOnWidget', 0),
			'dailyEvent' => self::flag($t, 'dailyEvent', 0),
			'idleDays' => self::bounded($t, 'idleDays', 0, 0, self::MAX_IDLE_DAYS),
			'start' => self::normalizeActions(isset($t['start']) ? $t['start'] : array()),
			'end' => self::normalizeActions(isset($t['end']) ? $t['end'] : array()),
			'endNextDay' => self::normalizeActions(isset($t['endNextDay']) ? $t['endNextDay'] : array()),
			'endIdle' => self::normalizeActions(isset($t['endIdle']) ? $t['endIdle'] : array()),
		);
	}

	/* Problèmes qui empêchent un modèle de créer des évènements (pour l'affichage). */
	public static function problems($t) {
		$problems = array();
		if ($t['name'] === '') {
			$problems[] = 'name';
		}
		if ($t['calendar'] === '') {
			$problems[] = 'calendar';
		}
		if (count($t['rooms']) == 0 && count(self::templateBuildings($t)) == 0) {
			$problems[] = 'rooms';
		}
		return $problems;
	}

	/* Liste d'identifiants sans vide ni doublon. */
	private static function idList($values) {
		$result = array();
		if (!is_array($values)) {
			return $result;
		}
		foreach ($values as $value) {
			$value = trim((string) $value);
			if ($value !== '' && !in_array($value, $result, true)) {
				$result[] = $value;
			}
		}
		return $result;
	}

	private static function templateBuildings($t) {
		return isset($t['buildings']) && is_array($t['buildings']) ? $t['buildings'] : array();
	}

	/*
	 * Salles visées par un modèle : celles cochées une à une, plus toutes les salles
	 * des bâtiments cochés d'après le dernier planning de Vennu (une salle ajoutée
	 * plus tard à un bâtiment suit donc toute seule).
	 */
	public static function templateRooms($schedule, $template) {
		$rooms = isset($template['rooms']) && is_array($template['rooms']) ? array_map('strval', $template['rooms']) : array();
		$buildings = self::templateBuildings($template);
		if (count($buildings) > 0 && is_array($schedule) && isset($schedule['rooms']) && is_array($schedule['rooms'])) {
			foreach ($schedule['rooms'] as $room) {
				if (!is_array($room) || !isset($room['id']) || !isset($room['building']) || $room['building'] === null) {
					continue;
				}
				if (in_array((string) $room['building'], $buildings, true) && !in_array((string) $room['id'], $rooms, true)) {
					$rooms[] = (string) $room['id'];
				}
			}
		}
		return $rooms;
	}

	/* Identifiants des commandes d'une liste d'actions (« #123# » → « 123 »), sans doublon. */
	public static function actionCmdIds($actions) {
		$ids = array();
		foreach (is_array($actions) ? $actions : array() as $action) {
			if (is_array($action) && isset($action['cmd']) && preg_match('/^#(\d+)#$/', trim((string) $action['cmd']), $m) && !in_array($m[1], $ids, true)) {
				$ids[] = $m[1];
			}
		}
		return $ids;
	}

	/*
	 * Un démarrage anticipé du Thermostat (option « next » de sa tâche) vise-t-il
	 * cet évènement ? Même agenda, même heure (début ou fin) et une commande de
	 * l'évènement : un mode du thermostat, ou sa consigne ($thermostatCmdId).
	 */
	public static function smartStartMatches($next, $calendarId, $dates, $cmdIds, $thermostatCmdId = '') {
		if (!is_array($next) || !isset($next['date'], $next['calendar_id'])) {
			return false;
		}
		if ((string) $next['calendar_id'] !== (string) $calendarId || !in_array((string) $next['date'], array_map('strval', $dates), true)) {
			return false;
		}
		$type = isset($next['type']) ? $next['type'] : '';
		$cmd = $type == 'mode' ? (isset($next['cmd']) ? (string) $next['cmd'] : '') : ($type == 'thermostat' ? (string) $thermostatCmdId : '');
		return $cmd !== '' && in_array($cmd, array_map('strval', $cmdIds), true);
	}

	/* Actions sous une forme stable : commande, options non vides en texte, triées. */
	public static function normalizeActions($actions) {
		$result = array();
		if (!is_array($actions)) {
			return $result;
		}
		foreach ($actions as $action) {
			if (!is_array($action) || !isset($action['cmd']) || trim((string) $action['cmd']) === '') {
				continue;
			}
			$options = array();
			if (isset($action['options']) && is_array($action['options'])) {
				foreach ($action['options'] as $key => $value) {
					if (is_array($value) || is_object($value)) {
						$value = json_encode($value);
					}
					$value = (string) $value;
					if ($value !== '') {
						$options[(string) $key] = $value;
					}
				}
			}
			ksort($options);
			$result[] = array('cmd' => trim((string) $action['cmd']), 'options' => $options);
		}
		return $result;
	}

	/* Empreinte des actions : sert à savoir si l'utilisateur les a changées à la main. */
	public static function actionsFingerprint($start, $end) {
		return md5(json_encode(array(self::comparable($start), self::comparable($end))));
	}

	/* Actions sans les options laissées à leur valeur par défaut (« activée », « pas en parallèle »),
	   que l'Agenda ajoute quand on ouvre puis enregistre un évènement sans rien changer. */
	private static function comparable($actions) {
		$result = self::normalizeActions($actions);
		foreach ($result as $i => $action) {
			if (isset($action['options']['enable']) && $action['options']['enable'] === '1') {
				unset($result[$i]['options']['enable']);
			}
			if (isset($action['options']['background']) && $action['options']['background'] === '0') {
				unset($result[$i]['options']['background']);
			}
		}
		return $result;
	}

	/* Empreinte de l'apparence (nom, couleurs, masqué sur le widget). */
	public static function lookFingerprint($name, $color, $textColor, $hide) {
		return md5(json_encode(array((string) $name, strtolower((string) $color), strtolower((string) $textColor), (string) intval($hide))));
	}

	/*
	 * Intervalles voulus pour un modèle : réservations de ses salles, avance et
	 * décalage appliqués, chevauchements fusionnés ; seuls ceux qui ne sont pas
	 * finis à $now. Renvoie une liste triée de
	 * array('start' => ts, 'end' => ts, 'day' => 'Y-m-d', 'endCase' => …).
	 *
	 * - Modèle « un seul évènement par jour » : toutes les réservations d'une
	 *   même journée (jour de leur début) donnent un évènement, du début de la
	 *   première à la fin de la dernière, même avec un trou entre les deux.
	 * - endCase dit quelle liste d'actions de fin employer, d'après l'évènement
	 *   suivant du même modèle : 'nextDay' s'il commence le jour même ou le
	 *   lendemain, 'idle' s'il n'y en a aucun pendant idleDays jours (et que la
	 *   période lue par Vennu permet de le savoir), sinon 'default'.
	 *
	 * $kept : intervalles d'évènements déjà commencés dont la réservation est
	 * finie (Vennu ne la renvoie plus) mais qui continuent après elle (fin après
	 * la réservation) : ils sont gardés et fusionnés comme les autres, pour
	 * qu'une réservation qui suit ne fasse pas couper l'appareil entre les deux.
	 * $anchors : évènements « par jour » déjà commencés (array('start', 'day')) :
	 * si d'autres réservations restent ce jour-là, l'évènement garde son début
	 * (les réservations finies du matin ne sont plus renvoyées par Vennu).
	 * $dayOf : fonction ts → jour (« Y-m-d » à l'heure de Jeedom).
	 */
	public static function desiredEvents($schedule, $template, $now, $kept = array(), $anchors = array(), $dayOf = null) {
		if ($dayOf === null) {
			$dayOf = function ($ts) {
				return date('Y-m-d', $ts);
			};
		}
		$daily = !empty($template['dailyEvent']);
		$rooms = self::templateRooms($schedule, $template);
		$intervals = array();
		foreach ($kept as $k) {
			$intervals[] = array('start' => intval($k['start']), 'end' => intval($k['end']), 'day' => isset($k['day']) && $k['day'] !== '' ? $k['day'] : $dayOf(intval($k['start'])));
		}
		$bookings = isset($schedule['bookings']) && is_array($schedule['bookings']) ? $schedule['bookings'] : array();
		foreach ($bookings as $b) {
			if (!isset($b['room'], $b['startTs'], $b['endTs']) || !in_array((string) $b['room'], $rooms, true)) {
				continue;
			}
			$start = intval($b['startTs']) - 60 * $template['startOffset'];
			$end = intval($b['endTs']) + 60 * $template['endOffset'];
			if ($end - $start < self::MIN_DURATION) {
				continue;
			}
			$intervals[] = array('start' => $start, 'end' => $end, 'day' => $dayOf(intval($b['startTs'])));
		}
		if ($daily) {
			$days = array();
			foreach ($intervals as $i) {
				if (!isset($days[$i['day']])) {
					$days[$i['day']] = $i;
				} else {
					$days[$i['day']]['start'] = min($days[$i['day']]['start'], $i['start']);
					$days[$i['day']]['end'] = max($days[$i['day']]['end'], $i['end']);
				}
			}
			foreach ($anchors as $a) {
				if (isset($a['day'], $a['start']) && isset($days[$a['day']]) && intval($a['start']) < $days[$a['day']]['end']) {
					$days[$a['day']]['start'] = min($days[$a['day']]['start'], intval($a['start']));
				}
			}
			$intervals = array_values($days);
		}
		usort($intervals, function ($a, $b) {
			return $a['start'] == $b['start'] ? $a['end'] - $b['end'] : $a['start'] - $b['start'];
		});
		$merged = array();
		foreach ($intervals as $i) {
			$last = count($merged) - 1;
			if ($last >= 0 && $i['start'] <= $merged[$last]['end']) {
				$merged[$last]['end'] = max($merged[$last]['end'], $i['end']);
			} else {
				$merged[] = $i;
			}
		}
		$horizon = null;
		if (isset($schedule['generatedTs'], $schedule['windowHours']) && is_numeric($schedule['generatedTs']) && is_numeric($schedule['windowHours'])) {
			$horizon = intval($schedule['generatedTs']) + 3600 * intval($schedule['windowHours']);
		}
		$idleDays = isset($template['idleDays']) ? intval($template['idleDays']) : 0;
		$result = array();
		foreach ($merged as $n => $m) {
			$next = isset($merged[$n + 1]) ? $merged[$n + 1] : null;
			$case = 'default';
			$tomorrow = date('Y-m-d', strtotime($m['day'] . ' 12:00 +1 day'));
			if ($next !== null && $dayOf($next['start']) <= $tomorrow) {
				$case = 'nextDay';
			} elseif ($idleDays > 0) {
				$limit = $m['end'] + 86400 * $idleDays;
				if ($next !== null ? $next['start'] >= $limit : ($horizon === null || $limit <= $horizon)) {
					$case = 'idle';
				}
			}
			$m['endCase'] = $case;
			if ($m['end'] > $now) {
				$result[] = $m;
			}
		}
		return $result;
	}

	/* Actions de fin à employer pour un évènement, d'après son endCase (liste vide → actions de fin ordinaires). */
	public static function endActionsFor($template, $case) {
		if ($case == 'nextDay' && !empty($template['endNextDay'])) {
			return $template['endNextDay'];
		}
		if ($case == 'idle' && !empty($template['endIdle'])) {
			return $template['endIdle'];
		}
		return $template['end'];
	}

	/*
	 * Compare les évènements voulus avec ceux que le plugin a déjà créés (non
	 * finis) et dit quoi faire, en gardant le plus possible les évènements
	 * existants (donc les actions que l'utilisateur y a changées) :
	 * 1. même début et même fin : gardé ;
	 * 2. horaires qui se chevauchent : déplacé ;
	 * 3. même jour : déplacé ;
	 * 4. le reste : créé ou supprimé.
	 * $existing : liste de array('id' => …, 'start' => ts, 'end' => ts).
	 * $dayOf : fonction ts → jour (« Y-m-d » à l'heure de Jeedom).
	 */
	public static function reconcile($desired, $existing, $dayOf = null) {
		if ($dayOf === null) {
			$dayOf = function ($ts) {
				return date('Y-m-d', $ts);
			};
		}
		$keep = array();
		$move = array();
		$freeDesired = array_values($desired);
		$freeExisting = array_values($existing);

		// 1. Identiques.
		foreach ($freeDesired as $d => $want) {
			foreach ($freeExisting as $e => $have) {
				if ($have['start'] == $want['start'] && $have['end'] == $want['end']) {
					$keep[] = array_merge($want, array('id' => $have['id']));
					unset($freeDesired[$d], $freeExisting[$e]);
					break;
				}
			}
		}
		// 2. Chevauchement (le plus grand d'abord).
		foreach ($freeDesired as $d => $want) {
			$best = null;
			$bestOverlap = 0;
			foreach ($freeExisting as $e => $have) {
				$overlap = min($want['end'], $have['end']) - max($want['start'], $have['start']);
				if ($overlap > $bestOverlap) {
					$best = $e;
					$bestOverlap = $overlap;
				}
			}
			if ($best !== null) {
				$move[] = array_merge($want, array('id' => $freeExisting[$best]['id']));
				unset($freeDesired[$d], $freeExisting[$best]);
			}
		}
		// 3. Même jour.
		foreach ($freeDesired as $d => $want) {
			foreach ($freeExisting as $e => $have) {
				if ($dayOf($have['start']) == $dayOf($want['start'])) {
					$move[] = array_merge($want, array('id' => $have['id']));
					unset($freeDesired[$d], $freeExisting[$e]);
					break;
				}
			}
		}
		$remove = array();
		foreach ($freeExisting as $have) {
			$remove[] = $have['id'];
		}
		return array(
			'keep' => $keep,
			'move' => $move,
			'create' => array_values($freeDesired),
			'remove' => $remove,
		);
	}

	private static function flag($t, $key, $default) {
		if (!isset($t[$key]) || $t[$key] === '') {
			return $default;
		}
		$v = $t[$key];
		return ($v === true || $v === 1 || $v === '1' || $v === 'true' || $v === 'on') ? 1 : 0;
	}

	private static function bounded($t, $key, $default, $min, $max) {
		if (!isset($t[$key]) || !is_numeric($t[$key])) {
			return $default;
		}
		return max($min, min($max, intval($t[$key])));
	}

	private static function color($t, $key, $default) {
		if (isset($t[$key]) && preg_match('/^#[0-9A-Fa-f]{6}$/', (string) $t[$key])) {
			return strtolower((string) $t[$key]);
		}
		return $default;
	}
}
