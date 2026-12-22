<?php
/* This file is part of the Jeedom plugin « Vennu ».
 *
 * This program is free software: you can redistribute it and/or modify it
 * under the terms of the GNU Affero General Public License as published by the
 * Free Software Foundation, version 3. See the LICENSE file.
 */

try {
	require_once dirname(__FILE__) . '/../../../../core/php/core.inc.php';
	include_file('core', 'authentification', 'php');

	if (!isConnect('admin')) {
		throw new Exception(__('401 - Accès non autorisé', __FILE__));
	}

	ajax::init();

	// « Tester la connexion » : avec l'adresse et la clé saisies (même pas encore sauvegardées).
	if (init('action') == 'testConnection') {
		$data = vennu::fetchSchedule(init('url'), init('key'));
		ajax::success(array(
			'venue' => $data['venue']['name'],
			'rooms' => count($data['rooms']),
			'bookings' => count($data['bookings']),
		));
	}

	// « Synchroniser les salles » : avec la configuration sauvegardée.
	if (init('action') == 'sync') {
		ajax::success(vennu::refreshFromVennu());
	}

	// Modèles d'évènement (Agenda) : modèles, agendas et salles pour la fenêtre des modèles.
	if (init('action') == 'getTemplates') {
		$available = vennu::agendaAvailable();
		$calendars = array();
		if ($available) {
			foreach (eqLogic::byType('calendar') as $calendar) {
				$calendars[] = array('id' => $calendar->getId(), 'name' => $calendar->getHumanName(), 'enabled' => $calendar->getIsEnable());
			}
		}
		$rooms = array();
		$schedule = vennu::storedSchedule();
		if (is_array($schedule) && isset($schedule['rooms']) && is_array($schedule['rooms'])) {
			foreach ($schedule['rooms'] as $room) {
				$rooms[] = array('id' => (string) $room['id'], 'name' => (string) $room['name'], 'building' => isset($room['building']) && $room['building'] !== null ? (string) $room['building'] : '');
			}
		}
		// Bâtiments (Vennu 2.5.0 et plus ; liste vide avec un Vennu plus ancien).
		$buildings = array();
		if (is_array($schedule) && isset($schedule['buildings']) && is_array($schedule['buildings'])) {
			foreach ($schedule['buildings'] as $building) {
				if (is_array($building) && isset($building['id'], $building['name'])) {
					$buildings[] = array('id' => (string) $building['id'], 'name' => (string) $building['name']);
				}
			}
		}
		$templates = array();
		foreach (vennu::eventTemplates() as $template) {
			foreach (array('start', 'end', 'endNextDay', 'endIdle') as $key) {
				$template[$key] = jeedom::toHumanReadable($template[$key]);
			}
			$template['problems'] = vennuAgenda::problems($template);
			$templates[] = $template;
		}
		ajax::success(array('agendaAvailable' => $available ? 1 : 0, 'calendars' => $calendars, 'rooms' => $rooms, 'buildings' => $buildings, 'templates' => $templates));
	}

	// Enregistrement des modèles, puis mise à jour de l'Agenda avec le dernier planning lu.
	if (init('action') == 'saveTemplates') {
		$templates = json_decode(init('templates'), true);
		vennu::saveEventTemplates($templates);
		ajax::success(vennu::syncAgenda());
	}

	throw new Exception(__('Aucune méthode correspondante à', __FILE__) . ' : ' . init('action'));
} catch (Exception $e) {
	ajax::error(displayException($e), $e->getCode());
}
