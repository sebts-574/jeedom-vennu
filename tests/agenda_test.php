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

// --- Un seul évènement par jour ---
$jour = vennuAgenda::normalizeTemplate(array('name' => 'Chauffage', 'calendar' => '1', 'rooms' => array('a', 'b'), 'dailyEvent' => 1));
check('case « un seul évènement par jour » (absente = non)', array(1, 0), array($jour['dailyEvent'], $couloir['dailyEvent']));
$jours = array('bookings' => array(
	booking('a', '2026-12-22 08:00', '2026-12-22 10:00'),
	booking('b', '2026-12-22 18:00', '2026-12-22 20:00'), // autre salle, même jour, trou de 8 h
	booking('a', '2026-12-23 09:00', '2026-12-23 11:00'),
	booking('a', '2026-12-28 09:00', '2026-12-28 11:00'),
));
$now3 = oslo('2026-12-22 07:00');
check('un évènement par jour, du début de la première à la fin de la dernière', array('22 08:00-22 20:00', '23 09:00-23 11:00', '28 09:00-28 11:00'), show(vennuAgenda::desiredEvents($jours, $jour, $now3)));
check('sans la case : un évènement par réservation', 4, count(vennuAgenda::desiredEvents($jours, vennuAgenda::normalizeTemplate(array('name' => 'x', 'calendar' => '1', 'rooms' => array('a', 'b'))), $now3)));
$sansMatin = array('bookings' => array_slice($jours['bookings'], 1));
check(
	'évènement du jour commencé : garde son début quand la réservation du matin est finie',
	array('22 08:00-22 20:00', '23 09:00-23 11:00', '28 09:00-28 11:00'),
	show(vennuAgenda::desiredEvents($sansMatin, $jour, oslo('2026-12-22 10:30'), array(), array(array('start' => oslo('2026-12-22 08:00'), 'day' => '2026-12-22'))))
);
check(
	'… mais pas s\'il ne reste aucune réservation ce jour-là',
	array('23 09:00-23 11:00', '28 09:00-28 11:00'),
	show(vennuAgenda::desiredEvents(array('bookings' => array_slice($jours['bookings'], 2)), $jour, oslo('2026-12-22 10:30'), array(), array(array('start' => oslo('2026-12-22 08:00'), 'day' => '2026-12-22'))))
);

// --- Fin qui s'adapte à la suite ---
$fin = vennuAgenda::normalizeTemplate(array(
	'name' => 'Chauffage', 'calendar' => '1', 'rooms' => array('a', 'b'), 'dailyEvent' => 1, 'idleDays' => '4',
	'end' => array(array('cmd' => '#absent#')), 'endNextDay' => array(array('cmd' => '#eco#')), 'endIdle' => array(array('cmd' => '#horsgel#')),
));
$cases = function ($schedule, $t, $now) {
	return array_map(function ($i) use ($t) {
		return date('d', $i['start']) . ' ' . $i['endCase'] . ' ' . vennuAgenda::endActionsFor($t, $i['endCase'])[0]['cmd'];
	}, vennuAgenda::desiredEvents($schedule, $t, $now));
};
$jours['generatedTs'] = $now3;
$jours['windowHours'] = 62 * 24;
check(
	'réservée le lendemain → Éco ; suivante dans 5 jours (≥ 4) → Hors gel ; dernière, rien dans les 4 jours → Hors gel',
	array('22 nextDay #eco#', '23 idle #horsgel#', '28 idle #horsgel#'),
	$cases($jours, $fin, $now3)
);
$fin6 = $fin;
$fin6['idleDays'] = 6;
check('suivante dans 5 jours (< 6) → Absent', array('22 nextDay #eco#', '23 default #absent#', '28 idle #horsgel#'), $cases($jours, $fin6, $now3));
check('période lue trop courte pour savoir → Absent (corrigé plus tard)', 'default', vennuAgenda::desiredEvents(array('bookings' => array($jours['bookings'][3]), 'generatedTs' => $now3, 'windowHours' => 48), $fin, $now3)[0]['endCase']);
$fin0 = $fin;
$fin0['idleDays'] = 0;
check('nombre de jours vide → jamais Hors gel', array('22 nextDay #eco#', '23 default #absent#', '28 default #absent#'), $cases($jours, $fin0, $now3));
$vide = vennuAgenda::normalizeTemplate(array('name' => 'x', 'calendar' => '1', 'rooms' => array('a'), 'idleDays' => 4, 'end' => array(array('cmd' => '#absent#'))));
check('listes vides → actions de fin ordinaires', array('#absent#', '#absent#'), array(vennuAgenda::endActionsFor($vide, 'nextDay')[0]['cmd'], vennuAgenda::endActionsFor($vide, 'idle')[0]['cmd']));
check('nombre de jours borné à 60', 60, vennuAgenda::normalizeTemplate(array('idleDays' => 400))['idleDays']);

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
check('identique gardé', array(1), array_column($r['keep'], 'id'));
check('chevauchement et même jour : déplacés', array(
	array('start' => oslo('2026-12-22 18:30'), 'end' => oslo('2026-12-22 21:00'), 'id' => 2),
	array('start' => oslo('2026-12-25 09:00'), 'end' => oslo('2026-12-25 10:00'), 'id' => 3),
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

// --- Bâtiments (Vennu 2.4.3) ---
$bt = vennuAgenda::normalizeTemplate(array('name' => 'BAT 1', 'calendar' => '1', 'buildings' => array('b1', 'b1', ' ')));
check('bâtiments sans doublon ni vide', array('b1'), $bt['buildings']);
check('un bâtiment suffit : aucun problème', array(), vennuAgenda::problems($bt));
check('sans bâtiments : liste vide', array(), vennuAgenda::normalizeTemplate(array())['buildings']);
$bs = array(
	'rooms' => array(
		array('id' => 'cabine', 'name' => 'Cabine', 'building' => 'b1'),
		array('id' => 'grande', 'name' => 'Grande salle', 'building' => 'b1'),
		array('id' => 'studio', 'name' => 'Studio', 'building' => null),
		array('id' => 'club', 'name' => 'Club', 'building' => 'b2'),
	),
	'bookings' => array(
		booking('cabine', '2026-12-23 09:00', '2026-12-23 10:00'),
		booking('grande', '2026-12-24 18:00', '2026-12-24 20:00'),
		booking('studio', '2026-12-25 09:00', '2026-12-25 10:00'),
		booking('club', '2026-12-26 09:00', '2026-12-26 10:00'),
	),
);
check('salles du bâtiment coché', array('cabine', 'grande'), vennuAgenda::templateRooms($bs, $bt));
check('bâtiment + salle cochée à part', array('studio', 'cabine', 'grande'), vennuAgenda::templateRooms($bs, array_merge($bt, array('rooms' => array('studio')))));
check('évènements des salles du bâtiment seulement', array('23 09:00-23 10:00', '24 18:00-24 20:00'), show(vennuAgenda::desiredEvents($bs, $bt, oslo('2026-12-22 12:00'))));
$moved = $bs;
$moved['rooms'][2]['building'] = 'b1';
check('salle ajoutée plus tard au bâtiment : suit toute seule', array('23 09:00-23 10:00', '24 18:00-24 20:00', '25 09:00-25 10:00'), show(vennuAgenda::desiredEvents($moved, $bt, oslo('2026-12-22 12:00'))));
$old = $bs;
foreach ($old['rooms'] as &$r) {
	unset($r['building']);
}
unset($r);
check('Vennu sans bâtiments : aucune salle par bâtiment', array(), vennuAgenda::templateRooms($old, $bt));
check('Vennu sans bâtiments : salles cochées inchangées', array('studio'), vennuAgenda::templateRooms($old, array_merge($bt, array('rooms' => array('studio')))));

// --- Démarrage anticipé du Thermostat ---
check('commandes des actions', array('65', '67'), vennuAgenda::actionCmdIds(array(array('cmd' => '#65#'), array('cmd' => ' #67# '), array('cmd' => '#65#'), array('cmd' => 'variable(x)'), 'bad')));
$next = array('date' => '2026-12-23 16:11:00', 'calendar_id' => 3, 'cmd' => 65, 'type' => 'mode', 'event' => array());
$dates = array('2026-12-23 16:11:00', '2026-12-23 17:11:00');
check('démarrage qui vise l\'évènement', true, vennuAgenda::smartStartMatches($next, '3', $dates, array('65', '67')));
check('autre agenda : non', false, vennuAgenda::smartStartMatches($next, '4', $dates, array('65', '67')));
check('autre heure : non', false, vennuAgenda::smartStartMatches(array_merge($next, array('date' => '2026-12-23 16:12:00')), '3', $dates, array('65', '67')));
check('autre commande : non', false, vennuAgenda::smartStartMatches($next, '3', $dates, array('66')));
check('consigne du thermostat', true, vennuAgenda::smartStartMatches(array('date' => '2026-12-23 17:11:00', 'calendar_id' => '3', 'type' => 'thermostat', 'consigne' => 19), '3', $dates, array('70'), '70'));
check('consigne d\'un autre thermostat : non', false, vennuAgenda::smartStartMatches(array('date' => '2026-12-23 17:11:00', 'calendar_id' => '3', 'type' => 'thermostat'), '3', $dates, array('70'), '71'));
check('option incomplète : non', false, vennuAgenda::smartStartMatches(array('date' => '2026-12-23 16:11:00'), '3', $dates, array('65')));

echo $failures == 0 ? "\nTous les tests passent.\n" : "\n$failures test(s) en échec.\n";
exit($failures == 0 ? 0 : 1);
