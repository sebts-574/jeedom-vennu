<?php
// Tests du calcul des valeurs d'une salle (sans Jeedom) : php tests/schedule_test.php
require_once __DIR__ . '/../core/class/vennuSchedule.class.php';

$failures = 0;
function check($label, $expected, $actual) {
	global $failures;
	if ($expected === $actual) {
		echo "ok   - $label\n";
	} else {
		$failures++;
		echo "FAIL - $label\n       attendu : " . var_export($expected, true) . "\n       obtenu  : " . var_export($actual, true) . "\n";
	}
}
// Heure d'Oslo → secondes Unix.
function oslo($s) {
	$d = new DateTime($s, new DateTimeZone('Europe/Oslo'));
	return $d->getTimestamp();
}
function booking($room, $start, $end) {
	return array('room' => $room, 'start' => '', 'end' => '', 'startTs' => oslo($start), 'endTs' => oslo($end));
}

$now = oslo('2026-12-22 13:00');
$schedule = array(
	'api' => 1,
	'timezone' => 'Europe/Oslo',
	'venue' => array('id' => 'v', 'name' => 'Lieu'),
	'rooms' => array(array('id' => 'a', 'name' => 'Grande salle'), array('id' => 'b', 'name' => 'Cuisine')),
	'bookings' => array(
		booking('a', '2026-12-22 12:00', '2026-12-22 14:00'), // en cours
		booking('a', '2026-12-22 14:00', '2026-12-22 15:30'), // suit sans interruption
		booking('a', '2026-12-22 18:00', '2026-12-22 20:00'),
		booking('a', '2026-12-23 09:00', '2026-12-23 10:00'), // demain
		booking('b', '2026-12-22 14:15', '2026-12-22 15:00'),
		booking('b', '2026-12-22 10:00', '2026-12-22 11:00'), // finie
	),
);

$a = vennuSchedule::roomValues($schedule, 'a', $now);
check('salle occupée', 1, $a['occupied']);
check('fin de l’occupation : réservations qui se suivent réunies', '15:30', $a['currentEnd']);
check('minutes avant la fin', 150, $a['minutesToEnd']);
check('prochaine réservation : la suivante qui commence plus tard', 60, $a['minutesToNext']);
check('début de la prochaine réservation', '2026-12-22 14:00', $a['nextStart']);
check('réservations restantes aujourd’hui (en cours comprise)', 3, $a['remainingToday']);

$b = vennuSchedule::roomValues($schedule, 'b', $now);
check('salle libre', 0, $b['occupied']);
check('libre : minutes avant la fin = 0', 0, $b['minutesToEnd']);
check('libre : fin = -', '-', $b['currentEnd']);
check('minutes avant la prochaine (75)', 75, $b['minutesToNext']);
check('réservation finie ignorée', 1, $b['remainingToday']);

$c = vennuSchedule::roomValues($schedule, 'inconnue', $now);
check('aucune réservation : 99999', 99999, $c['minutesToNext']);
check('aucune réservation : début = -', '-', $c['nextStart']);
check('aucune réservation : 0 aujourd’hui', 0, $c['remainingToday']);

// Arrondi au-dessus : 30 secondes avant le début comptent pour 1 minute.
$d = vennuSchedule::roomValues($schedule, 'a', oslo('2026-12-22 17:59:30'));
check('arrondi à la minute supérieure', 1, $d['minutesToNext']);
check('entre deux réservations : libre', 0, $d['occupied']);

// Occupation qui finit le lendemain (après minuit) : date affichée.
$late = array('timezone' => 'Europe/Oslo', 'bookings' => array(booking('a', '2026-12-22 22:00', '2026-12-23 00:00')));
$e = vennuSchedule::roomValues($late, 'a', oslo('2026-12-22 23:00'));
check('fin à minuit : date du lendemain', '2026-12-23 00:00', $e['currentEnd']);
check('fin à minuit : 60 minutes', 60, $e['minutesToEnd']);

// Heure d'été (mars) : 1 h de réservation = 60 minutes malgré le changement d'heure du 29/03.
$dst = array('timezone' => 'Europe/Oslo', 'bookings' => array(booking('a', '2026-03-29 03:00', '2026-03-29 04:00')));
check('changement d’heure : minutes réelles', 60, vennuSchedule::roomValues($dst, 'a', oslo('2026-03-29 01:00'))['minutesToNext']);

// Données reçues.
check('réponse valide', '', vennuSchedule::validate($schedule));
check('réponse non JSON', 'invalid_json', vennuSchedule::validate(null));
check('autre version de l’API', 'unsupported_api', vennuSchedule::validate(array('api' => 2)));
check('salle sans identifiant', 'invalid_data', vennuSchedule::validate(array('api' => 1, 'venue' => array('name' => 'x'), 'rooms' => array(array('id' => '', 'name' => 'x')), 'bookings' => array())));
check('réservation incohérente ignorée', array(), vennuSchedule::bookings(array('bookings' => array(array('room' => 'a', 'startTs' => 10, 'endTs' => 5)))));

// Adresse de Vennu.
check('adresse de lecture', 'https://vennu.app/api/vennu/home/v1/schedule', vennuSchedule::scheduleUrl(' https://vennu.app/ '));
check('adresse refusée sans http(s)', '', vennuSchedule::scheduleUrl('vennu.app'));
check('adresse refusée : autre protocole', '', vennuSchedule::scheduleUrl('file:///etc/passwd'));

echo $failures ? "\n$failures échec(s)\n" : "\nTous les tests passent.\n";
exit($failures ? 1 : 0);
