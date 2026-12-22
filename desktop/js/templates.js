/* This file is part of the Jeedom plugin « Vennu » (AGPL-3.0, see LICENSE). */
/* Fenêtre « Modèles d'évènement (Agenda) » (Jeedom 4.4 et plus). */
(function () {
  const root = document.getElementById('md_vennuTemplates')
  if (!root) return
  const list = root.querySelector('#div_vennuTemplates')
  const warning = root.querySelector('#div_vennuTemplatesWarning')
  let calendars = []
  let rooms = []
  let buildings = []

  function esc(value) {
    const div = document.createElement('div')
    div.textContent = value == null ? '' : String(value)
    return div.innerHTML
  }

  function notify(message, level) {
    if (typeof jeedomUtils !== 'undefined' && jeedomUtils.showAlert) {
      jeedomUtils.showAlert({ message: message, level: level })
    } else {
      alert(message)
    }
  }

  function call(action, data, success) {
    domUtils.ajax({
      type: 'POST',
      url: 'plugins/vennu/core/ajax/vennu.ajax.php',
      data: Object.assign({ action: action }, data || {}),
      dataType: 'json',
      global: false,
      error: function (request, status, error) {
        notify('{{Erreur de communication avec Jeedom}} : ' + (error || status), 'danger')
      },
      success: function (res) {
        if (res.state != 'ok') {
          notify(res.result, 'danger')
          return
        }
        success(res.result)
      }
    })
  }

  function actionRow(action, type) {
    action = action || {}
    action.options = action.options || {}
    const row = document.createElement('div')
    row.className = 'vennuAction ' + type + ' row'
    row.style.marginBottom = '5px'
    row.innerHTML = '<div class="col-sm-1">'
      + '<input type="checkbox" class="expressionAttr" data-l1key="options" data-l2key="enable" checked title="{{Décocher pour désactiver l’action}}"> '
      + '<input type="checkbox" class="expressionAttr" data-l1key="options" data-l2key="background" title="{{Cocher pour lancer l’action en parallèle des autres}}">'
      + '</div>'
      + '<div class="col-sm-5"><div class="input-group">'
      + '<span class="input-group-btn"><a class="btn btn-default btn-sm bt_vennuRemoveAction roundedLeft" title="{{Supprimer l’action}}"><i class="fas fa-minus-circle"></i></a></span>'
      + '<input class="expressionAttr form-control input-sm" data-l1key="cmd" placeholder="{{Commande (bouton à droite)}}">'
      + '<span class="input-group-btn"><a class="btn btn-default btn-sm bt_vennuSelectCmd roundedRight" title="{{Choisir la commande}}"><i class="fas fa-list-alt"></i></a></span>'
      + '</div></div>'
      + '<div class="col-sm-6 actionOptions"></div>'
    row.setJeeValues(action, '.expressionAttr')
    showOptions(row, action.cmd || '', action.options)
    return row
  }

  function showOptions(row, cmd, options) {
    jeedom.cmd.displayActionOption(cmd, options || {}, function (html) {
      row.querySelector('.actionOptions').innerHTML = html
    })
  }

  function templatePanel(t) {
    t = t || { enabled: 1, dailyEvent: 0, idleDays: '', startOffset: 0, endOffset: 0, color: '#2980b9', textColor: '#ffffff', rooms: [], buildings: [], start: [], end: [], endNextDay: [], endIdle: [] }
    if (t.idleDays == 0) t.idleDays = ''
    const panel = document.createElement('div')
    panel.className = 'panel panel-default vennuTemplate'
    panel.setAttribute('data-id', t.id || '')
    let calendarOptions = '<option value="">{{Choisir un agenda}}</option>'
    calendars.forEach(function (c) {
      calendarOptions += '<option value="' + esc(c.id) + '">' + esc(c.name) + (c.enabled == 1 ? '' : ' ({{désactivé}})') + '</option>'
    })
    const roomBox = function (r) {
      return '<label class="checkbox-inline" style="margin-left:0;margin-right:15px;"><input type="checkbox" class="vennuRoom" value="' + esc(r.id) + '" data-building="' + esc(r.building || '') + '"> ' + esc(r.name) + '</label>'
    }
    const buildingBox = function (id, label) {
      return '<div class="checkbox" style="margin-top:0;"><label style="font-weight:bold;"><input type="checkbox" class="vennuBuilding" value="' + esc(id) + '"> ' + label + '</label></div>'
    }
    let roomBoxes = ''
    const known = buildings.map(function (b) { return b.id })
    buildings.forEach(function (b) {
      const inside = rooms.filter(function (r) { return r.building == b.id })
      roomBoxes += '<div class="vennuBuildingGroup" style="margin-bottom:8px;">' + buildingBox(b.id, '<i class="fas fa-building"></i> ' + esc(b.name) + ' <span style="font-weight:normal;">({{tout le bâtiment, y compris les salles ajoutées plus tard}})</span>')
      roomBoxes += '<div style="padding-left:20px;">' + (inside.length ? inside.map(roomBox).join('') : '<span class="text-muted">{{Aucune salle pour l’instant}}</span>') + '</div></div>'
    })
    ;(t.buildings || []).forEach(function (id) {
      if (known.indexOf(id) < 0) {
        roomBoxes += buildingBox(id, '<span class="label label-warning">{{Bâtiment absent de Vennu}}</span>')
      }
    })
    const others = rooms.filter(function (r) { return !r.building || known.indexOf(r.building) < 0 })
    if (others.length && buildings.length) {
      roomBoxes += '<div class="checkbox" style="margin-top:0;font-weight:bold;">{{Autres salles}}</div><div style="padding-left:20px;">' + others.map(roomBox).join('') + '</div>'
    } else {
      roomBoxes += others.map(roomBox).join('')
    }
    ;(t.rooms || []).forEach(function (id) {
      if (!rooms.some(function (r) { return r.id == id })) {
        roomBoxes += '<label class="checkbox-inline" style="margin-left:0;margin-right:15px;"><input type="checkbox" class="vennuRoom" value="' + esc(id) + '" data-building=""> <span class="label label-warning">{{Salle absente de Vennu}}</span></label>'
      }
    })
    if (roomBoxes == '') {
      roomBoxes = '<span class="label label-warning">{{Aucune salle : synchronisez d’abord les salles}}</span>'
    }
    panel.innerHTML = '<div class="panel-heading" style="display:flex;align-items:center;justify-content:space-between;gap:10px;">'
      + '<h3 class="panel-title" style="min-width:0;overflow-wrap:anywhere;"><i class="far fa-calendar-alt"></i> <span class="vennuTitle"></span></h3>'
      + '<a class="btn btn-xs btn-danger bt_vennuRemoveTemplate" style="flex-shrink:0;" title="{{Le modèle et ses évènements à venir seront supprimés à la sauvegarde}}"><i class="fas fa-trash"></i> {{Supprimer le modèle}}</a>'
      + '</div>'
      + '<div class="panel-body"><form class="form-horizontal" onsubmit="return false">'
      + '<div class="form-group"><label class="col-sm-3 control-label">{{Nom de l’évènement}}</label>'
      + '<div class="col-sm-5"><input class="tplAttr form-control" data-l1key="name" placeholder="{{Ex. : STUDIO, BAT 1 Couloir}}"></div>'
      + '<div class="col-sm-4"><label class="checkbox-inline"><input type="checkbox" class="tplAttr" data-l1key="enabled"> {{Actif}}</label></div></div>'
      + '<div class="form-group"><label class="col-sm-3 control-label">{{Agenda}}</label>'
      + '<div class="col-sm-5"><select class="tplAttr form-control" data-l1key="calendar">' + calendarOptions + '</select></div></div>'
      + '<div class="form-group"><label class="col-sm-3 control-label">{{Salles}}</label>'
      + '<div class="col-sm-9">' + roomBoxes + '</div></div>'
      + '<div class="form-group"><label class="col-sm-3 control-label">{{Regroupement}}</label>'
      + '<div class="col-sm-9"><label class="checkbox-inline" style="margin-left:0;"><input type="checkbox" class="tplAttr" data-l1key="dailyEvent"> {{Un seul évènement par jour, de la première à la dernière réservation de la journée}}</label></div></div>'
      + '<div class="form-group"><label class="col-sm-3 control-label">{{Commencer}}</label>'
      + '<div class="col-sm-9"><input type="number" min="0" max="1440" class="tplAttr form-control input-sm" data-l1key="startOffset" style="display:inline-block;width:90px;"> {{minutes avant le début de la réservation}}</div></div>'
      + '<div class="form-group"><label class="col-sm-3 control-label">{{Finir}}</label>'
      + '<div class="col-sm-9"><input type="number" min="-1440" max="1440" class="tplAttr form-control input-sm" data-l1key="endOffset" style="display:inline-block;width:90px;"> {{minutes après la fin de la réservation (nombre négatif : avant la fin)}}</div></div>'
      + '<div class="form-group"><label class="col-sm-3 control-label">{{Couleurs}}</label>'
      + '<div class="col-sm-9"><label class="checkbox-inline" style="margin-left:0;">{{Fond}} <input type="color" class="tplAttr" data-l1key="color"></label>'
      + ' <label class="checkbox-inline">{{Texte}} <input type="color" class="tplAttr" data-l1key="textColor"></label>'
      + ' <label class="checkbox-inline"><input type="checkbox" class="tplAttr" data-l1key="hideOnWidget"> {{Masquer sur le widget}}</label></div></div>'
      + '<legend style="font-size:1em;">{{Actions de début}} <a class="btn btn-xs btn-default bt_vennuAddAction" data-type="start"><i class="fas fa-plus-circle"></i> {{Ajouter une action}}</a></legend>'
      + '<div class="vennuActions" data-type="start"></div>'
      + '<legend style="font-size:1em;">{{Actions de fin}} <a class="btn btn-xs btn-default bt_vennuAddAction" data-type="end"><i class="fas fa-plus-circle"></i> {{Ajouter une action}}</a></legend>'
      + '<div class="vennuActions" data-type="end"></div>'
      + '<legend style="font-size:1em;">{{Actions de fin s’il y a encore une réservation le jour même ou le lendemain}} <a class="btn btn-xs btn-default bt_vennuAddAction" data-type="endNextDay"><i class="fas fa-plus-circle"></i> {{Ajouter une action}}</a></legend>'
      + '<div class="help-block" style="margin-top:-8px;">{{Par exemple Éco. Laissez vide pour utiliser les actions de fin ci-dessus.}}</div>'
      + '<div class="vennuActions" data-type="endNextDay"></div>'
      + '<legend style="font-size:1em;">{{Actions de fin s’il n’y a aucune réservation pendant}} <input type="number" min="0" max="60" class="tplAttr form-control input-sm" data-l1key="idleDays" style="display:inline-block;width:70px;"> {{jours}} <a class="btn btn-xs btn-default bt_vennuAddAction" data-type="endIdle"><i class="fas fa-plus-circle"></i> {{Ajouter une action}}</a></legend>'
      + '<div class="help-block" style="margin-top:-8px;">{{Par exemple Hors gel. Nombre de jours vide : jamais. Laissez les actions vides pour utiliser les actions de fin ci-dessus.}}</div>'
      + '<div class="vennuActions" data-type="endIdle"></div>'
      + '</form></div>'
    panel.setJeeValues(t, '.tplAttr')
    panel.querySelectorAll('.vennuRoom').forEach(function (box) {
      box.checked = (t.rooms || []).indexOf(box.value) >= 0
    })
    panel.querySelectorAll('.vennuBuilding').forEach(function (box) {
      box.checked = (t.buildings || []).indexOf(box.value) >= 0
      followBuilding(panel, box)
    })
    ;['start', 'end', 'endNextDay', 'endIdle'].forEach(function (type) {
      const holder = panel.querySelector('.vennuActions[data-type="' + type + '"]')
      ;(t[type] || []).forEach(function (a) { holder.appendChild(actionRow(a, type)) })
    })
    updateTitle(panel)
    return panel
  }

  // Bâtiment coché : ses salles sont incluses d'office (cases cochées et grisées).
  function followBuilding(panel, box) {
    panel.querySelectorAll('.vennuRoom').forEach(function (room) {
      if (room.getAttribute('data-building') !== box.value) return
      if (box.checked) {
        room.checked = true
        room.disabled = true
      } else if (room.disabled) {
        room.checked = false
        room.disabled = false
      }
    })
  }

  function updateTitle(panel) {
    const name = panel.querySelector('.tplAttr[data-l1key="name"]').value.trim()
    panel.querySelector('.vennuTitle').textContent = name || '{{Nouveau modèle}}'
  }

  function readTemplates() {
    const result = []
    list.querySelectorAll('.vennuTemplate').forEach(function (panel) {
      const t = panel.getJeeValues('.tplAttr')[0]
      t.id = panel.getAttribute('data-id')
      t.rooms = []
      panel.querySelectorAll('.vennuRoom').forEach(function (box) {
        if (box.checked && !box.disabled) t.rooms.push(box.value)
      })
      t.buildings = []
      panel.querySelectorAll('.vennuBuilding').forEach(function (box) {
        if (box.checked) t.buildings.push(box.value)
      })
      ;['start', 'end', 'endNextDay', 'endIdle'].forEach(function (type) {
        t[type] = panel.querySelectorAll('.vennuActions[data-type="' + type + '"] .vennuAction').getJeeValues('.expressionAttr')
      })
      result.push(t)
    })
    return result
  }

  function load() {
    call('getTemplates', {}, function (data) {
      calendars = data.calendars
      rooms = data.rooms
      buildings = data.buildings || []
      let html = ''
      if (data.agendaAvailable != 1) {
        html += '<div class="alert alert-warning">{{Le plugin Agenda n’est pas installé ou pas activé : installez-le et créez un agenda pour que les modèles créent des évènements.}}</div>'
      } else if (calendars.length == 0) {
        html += '<div class="alert alert-warning">{{Aucun agenda : créez-en un dans le plugin Agenda.}}</div>'
      }
      warning.innerHTML = html
      list.innerHTML = ''
      data.templates.forEach(function (t) { list.appendChild(templatePanel(t)) })
      if (data.templates.length == 0) {
        list.appendChild(templatePanel())
      }
    })
  }

  root.addEventListener('click', function (event) {
    let target
    if ((target = event.target.closest('#bt_vennuAddTemplate'))) {
      const panel = templatePanel()
      list.appendChild(panel)
      panel.scrollIntoView()
      return
    }
    if ((target = event.target.closest('.bt_vennuRemoveTemplate'))) {
      target.closest('.vennuTemplate').remove()
      return
    }
    if ((target = event.target.closest('.bt_vennuAddAction'))) {
      const type = target.getAttribute('data-type')
      target.closest('.vennuTemplate').querySelector('.vennuActions[data-type="' + type + '"]').appendChild(actionRow({}, type))
      return
    }
    if ((target = event.target.closest('.bt_vennuRemoveAction'))) {
      target.closest('.vennuAction').remove()
      return
    }
    if ((target = event.target.closest('.bt_vennuSelectCmd'))) {
      const row = target.closest('.vennuAction')
      jeedom.cmd.getSelectModal({ cmd: { type: 'action' } }, function (result) {
        row.querySelector('.expressionAttr[data-l1key="cmd"]').value = result.human
        showOptions(row, result.human, {})
      })
      return
    }
    if ((target = event.target.closest('#bt_vennuSaveTemplates'))) {
      call('saveTemplates', { templates: JSON.stringify(readTemplates()) }, function (summary) {
        let message = '{{Modèles sauvegardés.}}'
        if (summary.agendaMissing == 1) {
          message += ' {{Le plugin Agenda n’est pas actif : aucun évènement créé.}}'
        } else {
          message += ' {{Agenda}} : ' + summary.created + ' {{créé(s)}}, ' + summary.moved + ' {{déplacé(s)}}, ' + summary.updated + ' {{mis à jour}}, ' + summary.removed + ' {{supprimé(s)}}.'
        }
        if (summary.errors > 0) {
          message += ' ' + summary.errors + ' {{erreur(s) : voir le journal du plugin.}}'
        }
        notify(message, summary.errors > 0 ? 'warning' : 'success')
        load()
      })
    }
  })

  root.addEventListener('change', function (event) {
    const building = event.target.closest('.vennuBuilding')
    if (building) {
      followBuilding(building.closest('.vennuTemplate'), building)
      return
    }
    const input = event.target.closest('.expressionAttr[data-l1key="cmd"]')
    if (input) {
      showOptions(input.closest('.vennuAction'), input.value, {})
    }
  })

  root.addEventListener('input', function (event) {
    if (event.target.closest('.tplAttr[data-l1key="name"]')) {
      updateTitle(event.target.closest('.vennuTemplate'))
    }
  })

  load()
})()
