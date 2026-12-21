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

	throw new Exception(__('Aucune méthode correspondante à', __FILE__) . ' : ' . init('action'));
} catch (Exception $e) {
	ajax::error(displayException($e), $e->getCode());
}
