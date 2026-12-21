<?php
/* This file is part of the Jeedom plugin « Vennu ».
 *
 * This program is free software: you can redistribute it and/or modify it
 * under the terms of the GNU Affero General Public License as published by the
 * Free Software Foundation, version 3. See the LICENSE file.
 */

require_once dirname(__FILE__) . '/../../../core/php/core.inc.php';

// Après l'installation : adresse de Vennu par défaut.
function vennu_install() {
	if (config::byKey('url', 'vennu', '') === '') {
		config::save('url', 'https://vennu.app', 'vennu');
	}
}

// Après une mise à jour : les commandes ajoutées par une nouvelle version sont
// créées en sauvegardant chaque équipement (postSave).
function vennu_update() {
	foreach (eqLogic::byType('vennu') as $eq) {
		$eq->save();
	}
}

function vennu_remove() {
}
