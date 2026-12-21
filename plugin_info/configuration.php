<?php
/* This file is part of the Jeedom plugin « Vennu ».
 *
 * This program is free software: you can redistribute it and/or modify it
 * under the terms of the GNU Affero General Public License as published by the
 * Free Software Foundation, version 3. See the LICENSE file.
 */

require_once dirname(__FILE__) . '/../../../core/php/core.inc.php';
include_file('core', 'authentification', 'php');
if (!isConnect()) {
	include_file('desktop', '404', 'php');
	die();
}
?>
<form class="form-horizontal">
	<fieldset>
		<div class="form-group">
			<label class="col-md-4 control-label">{{Adresse de Vennu}}
				<sup><i class="fas fa-question-circle tooltips" title="{{Adresse du site Vennu, en général https://vennu.app}}"></i></sup>
			</label>
			<div class="col-md-4">
				<input class="configKey form-control" data-l1key="url" placeholder="https://vennu.app">
			</div>
		</div>
		<div class="form-group">
			<label class="col-md-4 control-label">{{Clé du lieu}}
				<sup><i class="fas fa-question-circle tooltips" title="{{Clé créée dans Vennu par un admin du lieu : réglages du lieu, section « Domotique (Jeedom) »}}"></i></sup>
			</label>
			<div class="col-md-4">
				<input class="configKey form-control inputPassword" data-l1key="apiKey" autocomplete="off" placeholder="vennu_…">
			</div>
		</div>
		<div class="form-group">
			<label class="col-md-4 control-label"></label>
			<div class="col-md-8">
				<a class="btn btn-default" id="bt_vennuTest"><i class="fas fa-plug"></i> {{Tester la connexion}}</a>
				<a class="btn btn-success" id="bt_vennuSync"><i class="fas fa-sync"></i> {{Synchroniser les salles}}</a>
				<div id="div_vennuResult" style="margin-top:10px;"></div>
				<div class="help-block">{{Sauvegardez avant de synchroniser. Ensuite, le plugin lit Vennu toutes les 5 minutes et ajoute tout seul les nouvelles salles.}}</div>
			</div>
		</div>
	</fieldset>
</form>
<script>
	(function () {
		function vennuShow(level, text) {
			var div = $('#div_vennuResult')
			div.empty().append($('<div class="alert"></div>').addClass('alert-' + level).text(text))
		}
		function vennuCall(data, onSuccess) {
			vennuShow('info', '{{En cours…}}')
			$.ajax({
				type: 'POST',
				url: 'plugins/vennu/core/ajax/vennu.ajax.php',
				data: data,
				dataType: 'json',
				global: false,
				error: function (request, status, error) {
					vennuShow('danger', '{{Erreur de communication avec Jeedom}} : ' + (error || status))
				},
				success: function (res) {
					if (res.state != 'ok') {
						vennuShow('danger', res.result)
						return
					}
					onSuccess(res.result)
				}
			})
		}
		$('#bt_vennuTest').off('click').on('click', function () {
			vennuCall({
				action: 'testConnection',
				url: $('.configKey[data-l1key=url]').val(),
				key: $('.configKey[data-l1key=apiKey]').val()
			}, function (r) {
				vennuShow('success', '{{Connexion réussie}} : ' + r.venue + ' — ' + r.rooms + ' {{salle(s)}}, ' + r.bookings + ' {{réservation(s) dans les 48 prochaines heures}}')
			})
		})
		$('#bt_vennuSync').off('click').on('click', function () {
			vennuCall({ action: 'sync' }, function (r) {
				vennuShow('success', r.venue + ' — ' + r.rooms + ' {{salle(s)}} : ' + r.created + ' {{équipement(s) créé(s)}}, ' + r.renamed + ' {{renommé(s)}}, ' + r.missing + ' {{absente(s) de Vennu}}')
			})
		})
	})()
</script>
