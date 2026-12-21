/* This file is part of the Jeedom plugin « Vennu » (AGPL-3.0, see LICENSE). */

/* Réorganisation des commandes dans l'équipement */
$('#table_cmd').sortable({
  axis: 'y',
  cursor: 'move',
  items: '.cmd',
  placeholder: 'ui-state-highlight',
  tolerance: 'intersect',
  forcePlaceholderSize: true
})

/* Bouton « Synchroniser les salles » de la page du plugin */
$('#bt_vennuSyncRooms').off('click').on('click', function () {
  $.ajax({
    type: 'POST',
    url: 'plugins/vennu/core/ajax/vennu.ajax.php',
    data: { action: 'sync' },
    dataType: 'json',
    global: false,
    error: function (request, status, error) {
      alert('{{Erreur de communication avec Jeedom}} : ' + (error || status))
    },
    success: function (res) {
      if (res.state != 'ok') {
        alert(res.result)
        return
      }
      window.location.reload()
    }
  })
})

/* Bouton « Modèles d'évènement (Agenda) » : fenêtre des modèles (Jeedom 4.4 et plus) */
$('#bt_vennuTemplates').off('click').on('click', function () {
  if (typeof jeeDialog === 'undefined') {
    alert('{{Les modèles d’évènement demandent Jeedom 4.4 ou plus (comme le plugin Agenda).}}')
    return
  }
  jeeDialog.dialog({
    id: 'md_vennuTemplatesDialog',
    title: '{{Modèles d’évènement (Agenda)}}',
    width: Math.min(1100, window.innerWidth - 40),
    height: Math.max(400, window.innerHeight - 120),
    contentUrl: 'index.php?v=d&plugin=vennu&modal=templates'
  })
})

/* Affichage des commandes (créées par le plugin) */
function addCmdToTable(_cmd) {
  if (!isset(_cmd)) {
    var _cmd = { configuration: {} }
  }
  if (!isset(_cmd.configuration)) {
    _cmd.configuration = {}
  }
  var tr = '<tr class="cmd" data-cmd_id="' + init(_cmd.id) + '">'
  tr += '<td class="hidden-xs">'
  tr += '<span class="cmdAttr" data-l1key="id"></span>'
  tr += '</td>'
  tr += '<td>'
  tr += '<input class="cmdAttr form-control input-sm" data-l1key="name" placeholder="{{Nom de la commande}}">'
  tr += '</td>'
  tr += '<td>'
  tr += '<span class="type" type="' + init(_cmd.type) + '">' + jeedom.cmd.availableType() + '</span>'
  tr += '<span class="subType" subType="' + init(_cmd.subType) + '"></span>'
  tr += '</td>'
  tr += '<td>'
  tr += '<label class="checkbox-inline"><input type="checkbox" class="cmdAttr" data-l1key="isVisible" checked/>{{Afficher}}</label> '
  if (init(_cmd.type) == 'info') {
    tr += '<label class="checkbox-inline"><input type="checkbox" class="cmdAttr" data-l1key="isHistorized"/>{{Historiser}}</label> '
  }
  tr += '</td>'
  tr += '<td>'
  tr += '<span class="cmdAttr" data-l1key="htmlstate"></span>'
  tr += '</td>'
  tr += '<td>'
  if (is_numeric(_cmd.id)) {
    tr += '<a class="btn btn-default btn-xs cmdAction" data-action="configure"><i class="fas fa-cogs"></i></a> '
    tr += '<a class="btn btn-default btn-xs cmdAction" data-action="test"><i class="fas fa-rss"></i> {{Tester}}</a>'
  }
  tr += '</td>'
  tr += '</tr>'
  $('#table_cmd tbody').append(tr)
  var tr = $('#table_cmd tbody tr').last()
  tr.setValues(_cmd, '.cmdAttr')
  jeedom.cmd.changeType(tr, init(_cmd.subType))
}
