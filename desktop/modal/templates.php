<?php
/* This file is part of the Jeedom plugin « Vennu » (AGPL-3.0, see LICENSE). */
if (!isConnect('admin')) {
	throw new Exception('{{401 - Accès non autorisé}}');
}
?>
<div id="md_vennuTemplates">
	<div class="alert alert-info">
		{{Un modèle d'évènement se prépare une fois : son nom, l'agenda où le placer, les salles concernées et vos actions de début et de fin. Pour chaque réservation confirmée d'une de ces salles, le plugin crée un évènement dans l'Agenda ; c'est ensuite l'Agenda qui lance vos actions, comme pour un évènement créé à la main.}}
		<br>
		{{Appareil partagé par plusieurs salles (couloir, ventilation…) : cochez toutes ces salles dans le même modèle ; l'action de fin attend la fin de la dernière réservation.}}
		{{Une réservation déplacée ou annulée dans Vennu déplace ou supprime son évènement. Si vous changez les actions d'un évènement dans l'Agenda, le plugin garde votre changement.}}
	</div>
	<div id="div_vennuTemplatesWarning"></div>
	<div style="margin-bottom:10px;">
		<a class="btn btn-sm btn-default" id="bt_vennuAddTemplate"><i class="fas fa-plus-circle"></i> {{Ajouter un modèle}}</a>
		<a class="btn btn-sm btn-success pull-right" id="bt_vennuSaveTemplates"><i class="fas fa-check-circle"></i> {{Sauvegarder}}</a>
	</div>
	<div id="div_vennuTemplates"></div>
</div>
<?php include_file('desktop', 'templates', 'js', 'vennu'); ?>
