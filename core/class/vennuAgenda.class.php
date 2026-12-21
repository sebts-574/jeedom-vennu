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

	/* Modèle nettoyé (valeurs par défaut, bornes), ou exception si incomplet. */
	public static function normalizeTemplate($t) {
		if (!is_array($t)) {
			throw new Exception('invalid_template');
		}
		$id = isset($t['id']) ? preg_replace('/[^A-Za-z0-9_-]/', '', (string) $t['id']) : '';
		if ($id === '') {
			$id = 'tpl_' . bin2hex(random_bytes(6));
		}
		$rooms = array();
		if (isset($t['rooms']) && is_array($t['rooms'])) {
			foreach ($t['rooms'] as $room) {
				$room = trim((string) $room);
				if ($room !== '' && !in_array($room, $rooms, true)) {
					$rooms[] = $room;
				}
			}
		}
		return array(
			'id' => $id,
			'enabled' => self::flag($t, 'enabled', 1),
			'name' => trim(isset($t['name']) ? (string) $t['name'] : ''),
			'calendar' => isset($t['calendar']) ? trim((string) $t['calendar']) : '',
			'rooms' => $rooms,
			'startOffset' => self::bounded($t, 'startOffset', 0, 0, self::MAX_START_OFFSET),
			'endOffset' => self::bounded($t, 'endOffset', 0, -self::MAX_END_OFFSET, self::MAX_END_OFFSET),
			'color' => self::color($t, 'color', '#2980b9'),
			'textColor' => self::color($t, 'textColor', '#ffffff'),
			'hideOnWidget' => self::flag($t, 'hideOnWidget', 0),
			'start' => self::normalizeActions(isset($t['start']) ? $t['start'] : array()),
			'end' => self::normalizeActions(isset($t['end']) ? $t['end'] : array()),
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
		if (count($t['rooms']) == 0) {
			$problems[] = 'rooms';
		}
		return $problems;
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
	 * finis à $now. Renvoie une liste triée de array('start' => ts, 'end' => ts).
	 * $kept : intervalles d'évènements déjà commencés dont la réservation est
	 * finie (Vennu ne la renvoie plus) mais qui continuent après elle (fin après
	 * la réservation) : ils sont gardés et fusionnés comme les autres, pour
	 * qu'une réservation qui suit ne fasse pas couper l'appareil entre les deux.
	 */
	public static function desiredEvents($schedule, $template, $now, $kept = array()) {
		$intervals = array();
		foreach ($kept as $k) {
			$intervals[] = array('start' => intval($k['start']), 'end' => intval($k['end']));
		}
		$bookings = isset($schedule['bookings']) && is_array($schedule['bookings']) ? $schedule['bookings'] : array();
		foreach ($bookings as $b) {
			if (!isset($b['room'], $b['startTs'], $b['endTs']) || !in_array((string) $b['room'], $template['rooms'], true)) {
				continue;
			}
			$start = intval($b['startTs']) - 60 * $template['startOffset'];
			$end = intval($b['endTs']) + 60 * $template['endOffset'];
			if ($end - $start < self::MIN_DURATION) {
				continue;
			}
			$intervals[] = array('start' => $start, 'end' => $end);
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
		$result = array();
		foreach ($merged as $m) {
			if ($m['end'] > $now) {
				$result[] = $m;
			}
		}
		return $result;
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
					$keep[] = $have['id'];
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
				$move[] = array('id' => $freeExisting[$best]['id'], 'start' => $want['start'], 'end' => $want['end']);
				unset($freeDesired[$d], $freeExisting[$best]);
			}
		}
		// 3. Même jour.
		foreach ($freeDesired as $d => $want) {
			foreach ($freeExisting as $e => $have) {
				if ($dayOf($have['start']) == $dayOf($want['start'])) {
					$move[] = array('id' => $have['id'], 'start' => $want['start'], 'end' => $want['end']);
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
