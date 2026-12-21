<?php
/* This file is part of the Jeedom plugin « Vennu ».
 *
 * This program is free software: you can redistribute it and/or modify it
 * under the terms of the GNU Affero General Public License as published by the
 * Free Software Foundation, version 3. See the LICENSE file.
 */

/*
 * Calcul des valeurs d'une salle à partir du planning lu dans Vennu.
 * Aucune dépendance à Jeedom : testé seul (tests/schedule_test.php).
 *
 * Planning (réponse de GET /api/vennu/home/v1/schedule) :
 *   timezone  fuseau du lieu (« Europe/Oslo »)
 *   bookings  [{ room, start, end, startTs, endTs }] : réservations confirmées
 *             en cours ou qui commencent dans les 48 heures
 */
class vennuSchedule {
	/* Valeur de « Minutes avant la prochaine réservation » quand aucune
	 * réservation n'est prévue dans la période lue (48 heures). Une valeur vide
	 * ou 0 risquerait de déclencher un scénario « moins de 90 minutes ». */
	const NO_BOOKING_MINUTES = 99999;
	/* Valeur des informations texte quand il n'y a rien à afficher. */
	const NONE_TEXT = '-';

	/**
	 * @param array  $schedule planning décodé (tableau associatif)
	 * @param string $roomId   identifiant Vennu de la salle
	 * @param int    $now      heure actuelle (secondes Unix)
	 * @return array occupied, minutesToNext, nextStart, currentEnd, minutesToEnd, remainingToday
	 */
	public static function roomValues($schedule, $roomId, $now) {
		$tz = self::timezone($schedule);
		$mine = array();
		foreach (self::bookings($schedule) as $b) {
			if ((string) $b['room'] === (string) $roomId && $b['endTs'] > $now) {
				$mine[] = $b;
			}
		}
		usort($mine, function ($a, $b) {
			return $a['startTs'] - $b['startTs'];
		});

		// Occupation en cours : les réservations qui se suivent sans interruption
		// comptent comme une seule (le chauffage ne doit pas couper entre deux).
		$occupiedUntil = null;
		foreach ($mine as $b) {
			if ($b['startTs'] <= $now) {
				$occupiedUntil = max((int) $occupiedUntil, $b['endTs']);
			}
		}
		if ($occupiedUntil !== null) {
			foreach ($mine as $b) {
				if ($b['startTs'] <= $occupiedUntil && $b['endTs'] > $occupiedUntil) {
					$occupiedUntil = $b['endTs'];
				}
			}
		}

		// Prochaine réservation : la première qui commence plus tard.
		$next = null;
		foreach ($mine as $b) {
			if ($b['startTs'] > $now) {
				$next = $b['startTs'];
				break;
			}
		}

		// Réservations pas encore finies qui commencent aujourd'hui (jour du lieu).
		$today = self::localDate($now, $tz, 'Y-m-d');
		$remainingToday = 0;
		foreach ($mine as $b) {
			if (self::localDate($b['startTs'], $tz, 'Y-m-d') === $today) {
				$remainingToday++;
			}
		}

		$occupied = $occupiedUntil !== null;
		return array(
			'occupied' => $occupied ? 1 : 0,
			'minutesToNext' => $next === null ? self::NO_BOOKING_MINUTES : (int) ceil(($next - $now) / 60),
			'nextStart' => $next === null ? self::NONE_TEXT : self::localDate($next, $tz, 'Y-m-d H:i'),
			'currentEnd' => $occupied ? self::localDate($occupiedUntil, $tz, self::localDate($occupiedUntil, $tz, 'Y-m-d') === $today ? 'H:i' : 'Y-m-d H:i') : self::NONE_TEXT,
			'minutesToEnd' => $occupied ? (int) ceil(($occupiedUntil - $now) / 60) : 0,
			'remainingToday' => $remainingToday,
		);
	}

	/** Réservations valides du planning (startTs et endTs entiers, fin après début). */
	public static function bookings($schedule) {
		$out = array();
		if (!is_array($schedule) || !isset($schedule['bookings']) || !is_array($schedule['bookings'])) {
			return $out;
		}
		foreach ($schedule['bookings'] as $b) {
			if (!is_array($b) || !isset($b['room'], $b['startTs'], $b['endTs'])) {
				continue;
			}
			$s = (int) $b['startTs'];
			$e = (int) $b['endTs'];
			if ($e <= $s) {
				continue;
			}
			$out[] = array('room' => (string) $b['room'], 'startTs' => $s, 'endTs' => $e);
		}
		return $out;
	}

	/** Vérifie la forme d'une réponse de Vennu ; renvoie un message d'erreur ou ''. */
	public static function validate($data) {
		if (!is_array($data)) {
			return 'invalid_json';
		}
		if (!isset($data['api']) || (int) $data['api'] !== 1) {
			return 'unsupported_api';
		}
		if (!isset($data['venue']['name'], $data['rooms'], $data['bookings']) || !is_array($data['rooms']) || !is_array($data['bookings'])) {
			return 'invalid_data';
		}
		foreach ($data['rooms'] as $r) {
			if (!is_array($r) || !isset($r['id'], $r['name']) || $r['id'] === '') {
				return 'invalid_data';
			}
		}
		return '';
	}

	/** Adresse de lecture à partir de l'adresse de Vennu saisie. */
	public static function scheduleUrl($baseUrl) {
		$base = rtrim(trim((string) $baseUrl), '/');
		if (!preg_match('#^https?://[^/\s]+(/[^\s]*)?$#i', $base)) {
			return '';
		}
		return $base . '/api/vennu/home/v1/schedule';
	}

	public static function timezone($schedule) {
		$name = is_array($schedule) && !empty($schedule['timezone']) ? $schedule['timezone'] : 'Europe/Oslo';
		try {
			return new DateTimeZone($name);
		} catch (Exception $e) {
			return new DateTimeZone('Europe/Oslo');
		}
	}

	public static function localDate($ts, $tz, $format) {
		$d = new DateTime('@' . (int) $ts);
		$d->setTimezone($tz);
		return $d->format($format);
	}
}
