<?php
// Tests du calcul des évènements de l'Agenda (sans Jeedom) : php tests/agenda_test.php
require_once __DIR__ . '/../core/class/vennuAgenda.class.php';
date_default_timezone_set('Europe/Oslo');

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
function oslo($s) {
	$d = new DateTime($s, new DateTimeZone('Europe/Oslo'));
	return $d->getTimestamp();
}
function booking($room, $start, $end) {
	return array('room' => $room, 'start' => '', 'end' => '', 'startTs' => oslo($start), 'endTs' => oslo($end));
}
function show($intervals) {
	return array_map(function ($i) {
		return date('d H:i', $i['start']) . '-' . date('d H:i', $i['end']);
	}, $intervals);
}

// --- Modèle ---
$t = vennuAgenda::normalizeTemplate(array(
	'name' => '  STUDIO ', 'calendar' => '12', 'rooms' => array('studio', 'studio', ''),
	'startOffset' => '90', 'endOffset' => '-5000', 'color' => '#FF0000', 'textColor' => 'blue',
	'start' => array(array('cmd' => '#15#', 'options' => array('enable' => 1, 'background' => 0, 'slider' => '', 'x' => array('a' => 1)))),
	'end' => array(array('cmd' => ' '), array('cmd' => '#16#')),
));
check('nom nettoyé', 'STUDIO', $t['name']);
check('identifiant créé', 1, preg_match('/^tpl_[0-9a-f]{12}$/', $t['id']));
check('salles sans doublon ni vide', array('studio'), $t['rooms']);
check('avance en minutes', 90, $t['startOffset']);
check('décalage de fin borné', -1440, $t['endOffset']);
check('couleur en minuscules', '#ff0000', $t['color']);
check('couleur invalide → défaut', '#ffffff', $t['textColor']);
check('actif par défaut', 1, $t['enabled']);
check('options vides retirées, valeurs en texte, triées', array('background' => '0', 'enable' => '1', 'x' => '{"a":1}'), $t['start'][0]['options']);
check('action sans commande ignorée', 1, count($t['end']));
check('aucun problème', array(), vennuAgenda::problems($t));
check('problèmes signalés', array('name', 'calendar', 'rooms'), vennuAgenda::problems(vennuAgenda::normalizeTemplate(array())));
check('identifiant gardé', 'tpl_abc', vennuAgenda::normalizeTemplate(array('id' => 'tpl_abc'))['id']);

// --- Empreinte des actions : insensible à la forme ---
check(
	'même empreinte malgré la forme (1 / "1", ordre des options, options vides)',
	vennuAgenda::actionsFingerprint(array(array('cmd' => '#15#', 'options' => array('enable' => '1', 'background' => '0'))), array()),
	vennuAgenda::actionsFingerprint(array(array('cmd' => '#15#', 'options' => array('background' => 0, 'enable' => 1, 'title' => ''))), array())
);
check(
	'options par défaut ajoutées par l\'Agenda (enable 1, background 0) : même empreinte',
	vennuAgenda::actionsFingerprint(array(array('cmd' => '#15#')), array()),
	vennuAgenda::actionsFingerprint(array(array('cmd' => '#15#', 'options' => array('enable' => '1', 'background' => '0'))), array())
);
check(
	'action désactivée → autre empreinte',
	false,
	vennuAgenda::actionsFingerprint(array(array('cmd' => '#15#')), array()) === vennuAgenda::actionsFingerprint(array(array('cmd' => '#15#', 'options' => array('enable' => '0'))), array())
);
check(
	'autre commande → autre empreinte',
	false,
	vennuAgenda::actionsFingerprint(array(array('cmd' => '#15#')), array()) === vennuAgenda::actionsFingerprint(array(array('cmd' => '#17#')), array())
);

// --- Évènements voulus ---
$now = oslo('2026-12-22 13:00');
$schedule = array('bookings' => array(
	booking('bat1', '2026-12-22 12:00', '2026-12-22 14:00'),
	booking('cabine', '2026-12-22 13:00', '2026-12-22 16:00'), // même couloir, chevauche
	booking('bat1', '2026-12-22 18:00', '2026-12-22 20:00'),
	booking('bat1', '2026-12-22 20:00', '2026-12-22 21:00'), // suit sans interruption
	booking('bat1', '2026-12-22 08:00', '2026-12-22 10:00'), // finie
	booking('studio', '2026-12-23 09:00', '2026-12-23 10:00'), // autre salle
	booking('bat1', '2026-12-24 10:00', '2026-12-24 10:30'),
));
$couloir = vennuAgenda::normalizeTemplate(array('name' => 'Couloir', 'calendar' => '1', 'rooms' => array('bat1', 'cabine')));
check(
	'appareil partagé : fin à la fin de la dernière réservation ; réservations qui se suivent fusionnées ; finies ignorées',
	array('22 12:00-22 16:00', '22 18:00-22 21:00', '24 10:00-24 10:30'),
	show(vennuAgenda::desiredEvents($schedule, $couloir, $now))
);
$salle = vennuAgenda::normalizeTemplate(array('name' => 'Salle', 'calendar' => '1', 'rooms' => array('bat1'), 'startOffset' => 120, 'endOffset' => -15));
check(
	'avance et arrêt avant la fin ; deux évènements qui se touchent après l\'avance sont fusionnés',
	array('22 10:00-22 13:45', '22 16:00-22 20:45', '24 08:00-24 10:15'),
	show(vennuAgenda::desiredEvents($schedule, $salle, $now))
);
$court = vennuAgenda::normalizeTemplate(array('name' => 'x', 'calendar' => '1', 'rooms' => array('bat1'), 'endOffset' => -30));
check('évènement de durée nulle ignoré', array('22 12:00-22 13:30', '22 18:00-22 19:30', '22 20:00-22 20:30'), show(vennuAgenda::desiredEvents($schedule, $court, $now)));
check('aucune réservation', array(), vennuAgenda::desiredEvents(array('bookings' => array()), $couloir, $now));
check('planning sans réservations (champ absent)', array(), vennuAgenda::desiredEvents(array(), $couloir, $now));

// Réservation finie à 13:00, évènement prolongé jusqu'à 13:15 (fin + 15) : gardé, et fusionné avec la suivante.
$tail = vennuAgenda::normalizeTemplate(array('name' => 't', 'calendar' => '1', 'rooms' => array('x'), 'endOffset' => 15));
$now2 = oslo('2026-12-22 13:05');
check(
	'évènement prolongé après une réservation finie : gardé jusqu\'à son terme',
	array('22 12:00-22 13:15'),
	show(vennuAgenda::desiredEvents(array('bookings' => array()), $tail, $now2, array(array('start' => oslo('2026-12-22 12:00'), 'end' => oslo('2026-12-22 13:15')))))
);
check(
	'… et fusionné avec une réservation qui commence avant sa fin (pas de coupure)',
	array('22 12:00-22 14:15'),
	show(vennuAgenda::desiredEvents(array('bookings' => array(booking('x', '2026-12-22 13:10', '2026-12-22 14:00'))), $tail, $now2, array(array('start' => oslo('2026-12-22 12:00'), 'end' => oslo('2026-12-22 13:15')))))
);

// --- Rapprochement ---
$d = function ($s, $e) {
	return array('start' => oslo($s), 'end' => oslo($e));
};
$x = function ($id, $s, $e) {
	return array('id' => $id, 'start' => oslo($s), 'end' => oslo($e));
};
$r = vennuAgenda::reconcile(
	array($d('2026-12-22 12:00', '2026-12-22 16:00'), $d('2026-12-22 18:30', '2026-12-22 21:00'), $d('2026-12-25 09:00', '2026-12-25 10:00'), $d('2026-12-28 09:00', '2026-12-28 10:00')),
	array(
		$x(1, '2026-12-22 12:00', '2026-12-22 16:00'), // identique
		$x(2, '2026-12-22 18:00', '2026-12-22 20:00'), // chevauche : déplacé
		$x(3, '2026-12-25 15:00', '2026-12-25 16:00'), // même jour : déplacé
		$x(4, '2026-12-26 09:00', '2026-12-26 10:00'), // annulée : supprimé
	)
);
check('identique gardé', array(1), $r['keep']);
check('chevauchement et même jour : déplacés', array(
	array('id' => 2, 'start' => oslo('2026-12-22 18:30'), 'end' => oslo('2026-12-22 21:00')),
	array('id' => 3, 'start' => oslo('2026-12-25 09:00'), 'end' => oslo('2026-12-25 10:00')),
), $r['move']);
check('nouvelle réservation : créé', array($d('2026-12-28 09:00', '2026-12-28 10:00')), $r['create']);
check('réservation annulée : supprimé', array(4), $r['remove']);

$r = vennuAgenda::reconcile(
	array($d('2026-12-22 12:00', '2026-12-22 16:00')),
	array($x(7, '2026-12-22 12:00', '2026-12-22 14:00'), $x(8, '2026-12-22 13:00', '2026-12-22 16:00'))
);
check('deux évènements fusionnés en un : le plus recouvrant gardé', array(array(8), array(7)), array(array_column($r['move'], 'id'), $r['remove']));

$r = vennuAgenda::reconcile(array(), array());
check('rien à faire', array('keep' => array(), 'move' => array(), 'create' => array(), 'remove' => array()), $r);

echo $failures == 0 ? "\nTous les tests passent.\n" : "\n$failures test(s) en échec.\n";
exit($failures == 0 ? 0 : 1);
