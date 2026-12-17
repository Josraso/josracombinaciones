/**
 * josracombinaciones - asignación rápida de combinaciones
 * @author josra
 */
(function () {
  'use strict';

  var dataEl = document.getElementById('jc-data');
  if (!dataEl) {
    return;
  }
  var T = window.jcTexts || {};
  var D = JSON.parse(dataEl.textContent || '{}');

  var FIELDS = ['price', 'weight', 'quantity', 'reference', 'ean13', 'mpn', 'minimal_quantity'];
  var NUMERIC = { price: 1, weight: 1, quantity: 1, minimal_quantity: 1 };

  var S = {
    product: D.product,
    images: D.images || [],
    groups: D.groups || [],
    combos: [],
    orig: {},
    defaultId: 0,
    origDefault: 0,
    selected: {},
    attrFilter: {},
    bulkImgs: {},
    tab: 'photos',
    chattr: 0,
    groupValues: D.group_values || {},
    busy: false
  };

  /* ---------------------------------------------------------------- */
  /*  Utilidades                                                      */
  /* ---------------------------------------------------------------- */

  function $(id) { return document.getElementById(id); }

  function each(sel, fn) {
    var list = document.querySelectorAll(sel);
    for (var i = 0; i < list.length; i++) { fn(list[i]); }
  }

  function esc(s) {
    return String(s === null || s === undefined ? '' : s)
      .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
  }

  function fmt(n, dec) {
    var v = Number(n);
    if (!isFinite(v)) { return ''; }
    return String(parseFloat(v.toFixed(dec === undefined ? 6 : dec)));
  }

  function money(n) {
    var v = Number(n);
    if (!isFinite(v)) { return ''; }
    return v.toFixed(2).replace('.', ',') + ' ' + (D.currency_sign || '');
  }

  function parseNum(s) {
    var t = String(s).trim().replace(',', '.');
    if (t === '' || t === '-') { return null; }
    if (!/^-?\d*(\.\d+)?$/.test(t)) { return NaN; }
    return parseFloat(t);
  }

  function round6(n) { return Math.round(n * 1000000) / 1000000; }

  function copyCombo(c) {
    return {
      id: c.id,
      attrs: c.attrs,
      label: c.label,
      images: c.images.slice(),
      price: c.price,
      weight: c.weight,
      quantity: c.quantity,
      reference: c.reference,
      ean13: c.ean13,
      mpn: c.mpn,
      minimal_quantity: c.minimal_quantity
    };
  }

  function sameImages(a, b) {
    if (a.length !== b.length) { return false; }
    var x = a.slice().sort(function (p, q) { return p - q; });
    var y = b.slice().sort(function (p, q) { return p - q; });
    for (var i = 0; i < x.length; i++) {
      if (x[i] !== y[i]) { return false; }
    }
    return true;
  }

  function changedFields(c) {
    var o = S.orig[c.id];
    var out = {};
    if (!o) { return out; }
    FIELDS.forEach(function (f) {
      if (NUMERIC[f]) {
        if (round6(Number(c[f])) !== round6(Number(o[f]))) { out[f] = c[f]; }
      } else if (String(c[f]) !== String(o[f])) {
        out[f] = c[f];
      }
    });
    if (!sameImages(c.images, o.images)) { out.images = c.images.slice(); }
    return out;
  }

  function isDirty(c) { return Object.keys(changedFields(c)).length > 0; }

  function dirtyCount() {
    var n = 0;
    S.combos.forEach(function (c) { if (isDirty(c)) { n++; } });
    if (S.defaultId !== S.origDefault) { n++; }
    return n;
  }

  function comboById(id) {
    for (var i = 0; i < S.combos.length; i++) {
      if (S.combos[i].id === id) { return S.combos[i]; }
    }
    return null;
  }

  function selectedCombos() {
    return S.combos.filter(function (c) { return S.selected[c.id]; });
  }

  function targetsOrAll() {
    var sel = selectedCombos();
    return sel.length ? sel : S.combos;
  }

  function message(type, lines) {
    if (!lines || !lines.length) { return; }
    var box = $(S.msgBox || 'jc-messages');
    var cls = type === 'error' ? 'alert-danger' : (type === 'warning' ? 'alert-warning' : 'alert-success');
    var html = '<div class="alert ' + cls + '"><button type="button" class="close" data-dismiss="alert">&times;</button>';
    if (lines.length === 1) {
      html += esc(lines[0]);
    } else {
      html += '<ul>' + lines.map(function (l) { return '<li>' + esc(l) + '</li>'; }).join('') + '</ul>';
    }
    html += '</div>';
    box.insertAdjacentHTML('afterbegin', html);
    var alerts = box.querySelectorAll('.alert');
    for (var i = 4; i < alerts.length; i++) { alerts[i].parentNode.removeChild(alerts[i]); }
  }

  function clearMessages() {
    $('jc-messages').innerHTML = '';
    $('jc-messages-bottom').innerHTML = '';
  }

  function ajax(action, fd) {
    fd = fd || new FormData();
    fd.append('action', action);
    return fetch(D.ajax_url, { method: 'POST', body: fd, credentials: 'same-origin' })
      .then(function (res) {
        return res.text().then(function (txt) {
          var json = null;
          try { json = JSON.parse(txt); } catch (e) { json = null; }
          if (!json) {
            var info = 'HTTP ' + res.status + (txt ? ': ' + txt.replace(/<[^>]*>/g, ' ').replace(/\s+/g, ' ').trim().substring(0, 200) : '');
            throw new Error((T.serverError || '%s').replace('%s', info));
          }
          return json;
        });
      });
  }

  /* ---------------------------------------------------------------- */
  /*  Estado                                                          */
  /* ---------------------------------------------------------------- */

  function loadData(data, keepEdits) {
    S.product = data.product;
    S.images = data.images || [];
    S.groups = data.groups || [];
    S.groupValues = data.group_values || S.groupValues || {};
    var validImg = {};
    S.images.forEach(function (im) { validImg[im.id] = true; });

    var current = {};
    if (keepEdits) {
      S.combos.forEach(function (c) { current[c.id] = c; });
    }
    var newOrig = {};
    var combos = [];
    var serverDefault = 0;
    (data.combos || []).forEach(function (sc) {
      newOrig[sc.id] = copyCombo(sc);
      if (sc['default']) { serverDefault = sc.id; }
      var cur = null;
      if (keepEdits && current[sc.id]) {
        var old = S.orig[sc.id];
        cur = copyCombo(sc);
        // Conserva solo lo que el usuario había cambiado y aún no ha guardado.
        var ch = old ? changedFieldsAgainst(current[sc.id], old) : {};
        Object.keys(ch).forEach(function (f) { cur[f] = ch[f]; });
        cur.images = cur.images.filter(function (id) { return validImg[id]; });
      } else {
        cur = copyCombo(sc);
      }
      combos.push(cur);
    });
    var keepDefault = keepEdits && S.defaultId !== S.origDefault && newOrig[S.defaultId];
    S.orig = newOrig;
    S.combos = combos;
    S.origDefault = serverDefault;
    S.defaultId = keepDefault ? S.defaultId : serverDefault;

    Object.keys(S.selected).forEach(function (id) { if (!newOrig[id]) { delete S.selected[id]; } });
    Object.keys(S.bulkImgs).forEach(function (id) { if (!validImg[id]) { delete S.bulkImgs[id]; } });
  }

  function changedFieldsAgainst(c, o) {
    var saved = S.orig;
    var tmp = {};
    tmp[c.id] = o;
    S.orig = tmp;
    var out = changedFields(c);
    S.orig = saved;
    return out;
  }

  /* ---------------------------------------------------------------- */
  /*  Galería (portada, orden, subida)                                */
  /* ---------------------------------------------------------------- */

  function renderGallery() {
    var g = $('jc-gallery');
    $('jc-img-count').textContent = S.images.length;
    if (!S.images.length) {
      g.innerHTML = '<p class="text-muted">' + esc(T.noImages) + '</p>';
      return;
    }
    g.innerHTML = S.images.map(function (im) {
      return '<div class="jc-gal-item' + (im.cover ? ' jc-cover' : '') + '" draggable="true" data-id="' + im.id + '">' +
        '<img src="' + esc(im.thumb) + '" alt="" draggable="false" title="#' + im.id + '">' +
        '<button type="button" class="btn btn-link jc-star" data-cover="' + im.id + '" title="' + esc(im.cover ? T.cover : T.makeCover) + '">' +
        '<i class="' + (im.cover ? 'icon-star' : 'icon-star-empty') + '"></i></button>' +
        '<span class="jc-gal-id">#' + im.id + '</span></div>';
    }).join('');
  }

  var dragId = null;

  function bindGallery() {
    var g = $('jc-gallery');
    g.addEventListener('click', function (e) {
      var b = e.target.closest('[data-cover]');
      if (!b || S.busy) { return; }
      var fd = new FormData();
      fd.append('id_image', b.getAttribute('data-cover'));
      busy(true);
      ajax('cover', fd).then(handleImageResult).catch(handleError).then(function () { busy(false); });
    });
    g.addEventListener('dragstart', function (e) {
      var it = e.target.closest('.jc-gal-item');
      if (!it) { return; }
      dragId = it.getAttribute('data-id');
      it.classList.add('jc-dragging');
      e.dataTransfer.effectAllowed = 'move';
      try { e.dataTransfer.setData('text/plain', dragId); } catch (err) { /* IE */ }
    });
    g.addEventListener('dragover', function (e) {
      if (!dragId) { return; }
      e.preventDefault();
      var over = e.target.closest('.jc-gal-item');
      var moving = g.querySelector('.jc-gal-item[data-id="' + dragId + '"]');
      if (!over || !moving || over === moving) { return; }
      var rect = over.getBoundingClientRect();
      var after = (e.clientX - rect.left) > rect.width / 2;
      g.insertBefore(moving, after ? over.nextSibling : over);
    });
    g.addEventListener('drop', function (e) {
      if (dragId) { e.preventDefault(); }
    });
    g.addEventListener('dragend', function () {
      if (!dragId) { return; }
      dragId = null;
      var items = g.querySelectorAll('.jc-gal-item');
      var ids = [];
      for (var i = 0; i < items.length; i++) {
        items[i].classList.remove('jc-dragging');
        ids.push(parseInt(items[i].getAttribute('data-id'), 10));
      }
      var before = S.images.map(function (im) { return im.id; });
      if (before.join(',') === ids.join(',')) { return; }
      var fd = new FormData();
      ids.forEach(function (id) { fd.append('ids[]', id); });
      busy(true);
      ajax('order', fd).then(handleImageResult).catch(handleError).then(function () { busy(false); });
    });

    // Subida
    var input = $('jc-file');
    $('jc-upload-btn').addEventListener('click', function () { input.click(); });
    input.addEventListener('change', function () {
      if (input.files && input.files.length) { uploadFiles(input.files); }
      input.value = '';
    });
    var drop = $('jc-drop');
    ['dragenter', 'dragover'].forEach(function (ev) {
      drop.addEventListener(ev, function (e) {
        if (dragId) { return; }
        e.preventDefault();
        drop.classList.add('jc-drop-over');
      });
    });
    ['dragleave', 'drop'].forEach(function (ev) {
      drop.addEventListener(ev, function (e) {
        if (dragId) { return; }
        e.preventDefault();
        drop.classList.remove('jc-drop-over');
        if (ev === 'drop' && e.dataTransfer && e.dataTransfer.files && e.dataTransfer.files.length) {
          uploadFiles(e.dataTransfer.files);
        }
      });
    });
  }

  function uploadFiles(files) {
    if (S.busy) { return; }
    var fd = new FormData();
    var n = 0;
    for (var i = 0; i < files.length; i++) {
      if (/^image\//.test(files[i].type) || /\.(jpe?g|png|gif|webp)$/i.test(files[i].name)) {
        fd.append('images[]', files[i]);
        n++;
      }
    }
    if (!n) { return; }
    $('jc-upload-status').innerHTML = ' <i class="icon-refresh icon-spin"></i> ' + esc(T.uploading) + ' (' + n + ')';
    busy(true);
    ajax('upload', fd).then(handleImageResult).catch(handleError).then(function () {
      $('jc-upload-status').innerHTML = '';
      busy(false);
    });
  }

  function handleImageResult(res) {
    if (res.data) {
      loadData(res.data, true);
      renderAll();
    }
    message('success', res.messages);
    message('error', res.errors);
  }

  function handleError(err) {
    message('error', [err && err.message ? err.message : String(err)]);
  }

  /* ---------------------------------------------------------------- */
  /*  Selección por atributo                                          */
  /* ---------------------------------------------------------------- */

  // Filtro por atributo con varios valores: dentro de un grupo vale cualquiera (O), entre grupos todos (Y)
  function chosen(gid) {
    var set = S.attrFilter[gid] || {};
    return Object.keys(set).filter(function (k) { return set[k]; }).map(function (k) { return parseInt(k, 10); });
  }

  function ddLabel(g) {
    var ids = chosen(g.id);
    if (!ids.length) { return esc(T.any); }
    var names = g.values.filter(function (v) { return ids.indexOf(v.id) !== -1; }).map(function (v) { return v.name; });
    var txt = names.slice(0, 3).join(', ') + (names.length > 3 ? '…' : '');
    return esc(txt) + ' <span class="badge">' + names.length + '</span>';
  }

  function renderAttrFilters() {
    var box = $('jc-attr-filters');
    box.innerHTML = S.groups.map(function (g) {
      var ids = chosen(g.id);
      var items = g.values.map(function (v) {
        return '<label class="jc-dd-item"><input type="checkbox" data-group="' + g.id + '" data-value="' + v.id + '"' +
          (ids.indexOf(v.id) !== -1 ? ' checked' : '') + '> ' + esc(v.name) + '</label>';
      }).join('');
      return '<div class="form-group jc-attr-group"><label>' + esc(g.name) + '</label> ' +
        '<div class="jc-dd" data-dd="' + g.id + '">' +
        '<button type="button" class="btn btn-default jc-dd-btn" data-dd-toggle="' + g.id + '"><span class="jc-dd-label">' + ddLabel(g) + '</span> <i class="icon-caret-down"></i></button>' +
        '<div class="jc-dd-menu">' +
        '<div class="jc-dd-actions"><a href="#" data-dd-all="' + g.id + '">' + esc(T.all) + '</a> · <a href="#" data-dd-none="' + g.id + '">' + esc(T.none) + '</a></div>' +
        items + '</div></div></div>';
    }).join(' ');
  }

  function refreshDdLabel(gid) {
    var g = S.groups.filter(function (x) { return String(x.id) === String(gid); })[0];
    var el = document.querySelector('[data-dd="' + gid + '"] .jc-dd-label');
    if (g && el) { el.innerHTML = ddLabel(g); }
  }

  function applyAttrFilter() {
    var keys = Object.keys(S.attrFilter).filter(function (k) { return chosen(k).length; });
    S.selected = {};
    if (!keys.length) { return; }
    S.combos.forEach(function (c) {
      var ok = keys.every(function (gid) {
        var ids = chosen(gid);
        return c.attrs.some(function (a) { return a.group === parseInt(gid, 10) && ids.indexOf(a.id) !== -1; });
      });
      if (ok) { S.selected[c.id] = true; }
    });
  }

  function bindSelection() {
    var box = $('jc-attr-filters');
    box.addEventListener('change', function (e) {
      var cb = e.target.closest('input[data-group]');
      if (!cb) { return; }
      var gid = cb.getAttribute('data-group');
      S.attrFilter[gid] = S.attrFilter[gid] || {};
      S.attrFilter[gid][cb.getAttribute('data-value')] = cb.checked;
      refreshDdLabel(gid);
      applyAttrFilter();
      renderGrid();
    });
    box.addEventListener('click', function (e) {
      var t = e.target.closest('[data-dd-toggle]');
      if (t) {
        var dd = t.closest('.jc-dd');
        var open = dd.classList.contains('open');
        each('.jc-dd.open', function (el) { el.classList.remove('open'); });
        if (!open) { dd.classList.add('open'); }
        return;
      }
      var all = e.target.closest('[data-dd-all]');
      var none = e.target.closest('[data-dd-none]');
      if (all || none) {
        e.preventDefault();
        var gid = (all || none).getAttribute(all ? 'data-dd-all' : 'data-dd-none');
        S.attrFilter[gid] = {};
        if (all) {
          S.groups.forEach(function (g) {
            if (String(g.id) === String(gid)) { g.values.forEach(function (v) { S.attrFilter[gid][v.id] = true; }); }
          });
        }
        var cbs = document.querySelectorAll('[data-dd="' + gid + '"] input[data-group]');
        for (var i = 0; i < cbs.length; i++) { cbs[i].checked = !!all; }
        refreshDdLabel(gid);
        applyAttrFilter();
        renderGrid();
      }
    });
    // Cerrar el desplegable al hacer clic fuera
    document.addEventListener('click', function (e) {
      if (!e.target.closest('.jc-dd')) { each('.jc-dd.open', function (el) { el.classList.remove('open'); }); }
    });
    document.querySelectorAll('[data-jc-select]').forEach(function (b) {
      b.addEventListener('click', function () {
        var what = b.getAttribute('data-jc-select');
        if (what === 'all') {
          S.combos.forEach(function (c) { S.selected[c.id] = true; });
        } else if (what === 'none') {
          S.selected = {};
          S.attrFilter = {};
          renderAttrFilters();
        } else if (what === 'invert') {
          S.combos.forEach(function (c) {
            if (S.selected[c.id]) { delete S.selected[c.id]; } else { S.selected[c.id] = true; }
          });
        } else if (what === 'delete') {
          var sel = selectedCombos().map(function (c) { return c.id; });
          if (!sel.length) { message('warning', [T.noSelection]); return; }
          deleteCombos(sel);
          return;
        } else if (what === 'nophoto') {
          S.selected = {};
          S.combos.forEach(function (c) { if (!c.images.length) { S.selected[c.id] = true; } });
        }
        renderGrid();
      });
    });
  }

  /* ---------------------------------------------------------------- */
  /*  Acciones masivas                                                */
  /* ---------------------------------------------------------------- */

  var BULK = {
    price: { label: 'fPrice', modes: ['set', 'add', 'pct'] },
    price_ti: { label: 'fPriceTi', modes: ['set', 'add'] },
    final: { label: 'fFinal', modes: ['set'], help: 'finalHelp' },
    final_ti: { label: 'fFinalTi', modes: ['set'], help: 'finalHelp' },
    weight: { label: 'fWeight', modes: ['set', 'add'] },
    final_weight: { label: 'fFinalWeight', modes: ['set'], help: 'finalHelp' },
    quantity: { label: 'fStock', modes: ['set', 'add'], help: 'stockHelp' },
    reference: { label: 'fRef', modes: ['pattern', 'set', 'clear'] },
    ean13: { label: 'fEan', modes: ['set', 'clear'] },
    mpn: { label: 'fMpn', modes: ['set', 'pattern', 'clear'] },
    minimal_quantity: { label: 'fMin', modes: ['set'] }
  };
  var MODE_LABEL = { set: 'mSet', add: 'mAdd', pct: 'mPct', pattern: 'mPattern', clear: 'mClear' };

  function renderBulkFields() {
    var f = $('jc-bulk-field');
    f.innerHTML = Object.keys(BULK).map(function (k) {
      return '<option value="' + k + '">' + esc(T[BULK[k].label]) + '</option>';
    }).join('');
    renderBulkModes();
  }

  function renderBulkModes() {
    var field = $('jc-bulk-field').value;
    var conf = BULK[field];
    $('jc-bulk-mode').innerHTML = conf.modes.map(function (m) {
      return '<option value="' + m + '">' + esc(T[MODE_LABEL[m]]) + '</option>';
    }).join('');
    updateBulkHelp();
  }

  function updateBulkHelp() {
    var field = $('jc-bulk-field').value;
    var mode = $('jc-bulk-mode').value;
    var help = '';
    var input = $('jc-bulk-value');
    input.disabled = mode === 'clear';
    if (mode === 'pattern') {
      help = D.pattern_help || '';
      if (!input.value) { input.value = '{REF}-{VALORES}'; }
    } else if (BULK[field].help) {
      help = T[BULK[field].help];
    }
    $('jc-bulk-help').textContent = help;
  }

  function patternValue(pattern, c, n) {
    var vals = c.attrs.map(function (a) { return String(a.name).trim().replace(/\s+/g, '-'); }).join('-');
    return pattern
      .replace(/\{REF\}/g, S.product.reference || '')
      .replace(/\{VALORES\}/g, vals)
      .replace(/\{ID\}/g, String(c.id))
      .replace(/\{N\}/g, String(n))
      .substring(0, 64);
  }

  function applyBulk() {
    var targets = selectedCombos();
    if (!targets.length) { message('warning', [T.noSelection]); return; }
    var field = $('jc-bulk-field').value;
    var mode = $('jc-bulk-mode').value;
    var raw = $('jc-bulk-value').value;
    var num = null;
    var numericField = ['price', 'price_ti', 'final', 'final_ti', 'weight', 'final_weight', 'quantity', 'minimal_quantity'].indexOf(field) !== -1;
    if (numericField) {
      num = parseNum(raw);
      if (num === null || isNaN(num)) { message('error', [T.badNumber]); return; }
    }
    if (field === 'ean13' && mode === 'set' && !/^\d{0,13}$/.test(raw.trim())) {
      message('error', [T.badEan]); return;
    }
    var base = Number(S.product.price) || 0;
    var rate = Number(S.product.tax_rate) || 0;
    var baseW = Number(S.product.weight) || 0;

    targets.forEach(function (c, i) {
      switch (field) {
        case 'price':
          if (mode === 'set') { c.price = num; } else if (mode === 'add') { c.price = c.price + num; } else { c.price = c.price * (1 + num / 100); }
          c.price = round6(c.price);
          break;
        case 'price_ti': c.price = round6(mode === 'set' ? num / (1 + rate / 100) : c.price + num / (1 + rate / 100)); break;
        case 'final': c.price = round6(num - base); break;
        case 'final_ti': c.price = round6(num / (1 + rate / 100) - base); break;
        case 'weight': c.weight = round6(mode === 'set' ? num : c.weight + num); break;
        case 'final_weight': c.weight = round6(num - baseW); break;
        case 'quantity': c.quantity = Math.round(mode === 'set' ? num : c.quantity + num); break;
        case 'minimal_quantity': c.minimal_quantity = Math.max(1, Math.round(num)); break;
        case 'reference':
        case 'mpn':
        case 'ean13':
          if (mode === 'clear') { c[field] = ''; } else if (mode === 'pattern') { c[field] = patternValue(raw, c, i + 1).substring(0, field === 'mpn' ? 40 : 64); } else { c[field] = raw.trim(); }
          break;
      }
    });
    message('success', [(T.applied || '%d').replace('%d', targets.length)]);
    renderGrid();
  }

  function renderBulkImages() {
    var box = $('jc-bulk-images');
    if (!S.images.length) {
      box.innerHTML = '<p class="text-muted">' + esc(T.noImages) + '</p>';
      return;
    }
    box.innerHTML = S.images.map(function (im) {
      return '<label class="jc-bimg' + (S.bulkImgs[im.id] ? ' jc-on' : '') + '" title="#' + im.id + '">' +
        '<input type="checkbox" data-bimg="' + im.id + '"' + (S.bulkImgs[im.id] ? ' checked' : '') + '>' +
        '<img src="' + esc(im.thumb) + '" alt=""></label>';
    }).join('');
  }

  function bindBulk() {
    $('jc-bulk-field').addEventListener('change', renderBulkModes);
    $('jc-bulk-mode').addEventListener('change', updateBulkHelp);
    $('jc-bulk-apply').addEventListener('click', applyBulk);
    $('jc-bulk-value').addEventListener('keydown', function (e) {
      if (e.key === 'Enter') { e.preventDefault(); applyBulk(); }
    });
    $('jc-bulk-images').addEventListener('change', function (e) {
      var cb = e.target.closest('[data-bimg]');
      if (!cb) { return; }
      var id = parseInt(cb.getAttribute('data-bimg'), 10);
      if (cb.checked) { S.bulkImgs[id] = true; } else { delete S.bulkImgs[id]; }
      cb.parentNode.classList.toggle('jc-on', cb.checked);
    });
    document.querySelectorAll('[data-jc-img]').forEach(function (b) {
      b.addEventListener('click', function () {
        var op = b.getAttribute('data-jc-img');
        var targets = selectedCombos();
        if (!targets.length) { message('warning', [T.noSelection]); return; }
        var ids = Object.keys(S.bulkImgs).map(function (x) { return parseInt(x, 10); });
        if (op !== 'clear' && !ids.length) { message('warning', [T.noImagesSel]); return; }
        targets.forEach(function (c) {
          if (op === 'add') {
            ids.forEach(function (id) { if (c.images.indexOf(id) === -1) { c.images.push(id); } });
          } else if (op === 'replace') {
            c.images = ids.slice();
          } else if (op === 'remove') {
            c.images = c.images.filter(function (id) { return ids.indexOf(id) === -1; });
          } else {
            c.images = [];
          }
        });
        message('success', [(T.applied || '%d').replace('%d', targets.length)]);
        renderGrid();
      });
    });
  }

  /* ---------------------------------------------------------------- */
  /*  Tabla                                                           */
  /* ---------------------------------------------------------------- */

  function rowHead(c) {
    var o = S.orig[c.id] || c;
    var dirty = isDirty(c);
    return '<td class="jc-sel-cell"><input type="checkbox" data-sel="' + c.id + '"' + (S.selected[c.id] ? ' checked' : '') + ' title="' + esc(T.selectRow) + '"></td>' +
      '<td class="jc-label-cell' + (dirty ? ' jc-dirty' : '') + '"><strong>' + esc(c.label) + '</strong> <small class="text-muted">#' + c.id + '</small>' +
      (o && !c.images.length ? ' <i class="icon-picture text-danger" title="sin foto"></i>' : '') +
      ' <button type="button" class="btn btn-default btn-xs jc-chattr-btn' + (S.chattr === c.id ? ' active' : '') + '" data-chattr="' + c.id + '" title="' + esc(T.changeAttr) + '"><i class="icon-exchange"></i> ' + esc(T.changeAttrShort) + '</button>' +
      ' <button type="button" class="btn btn-default btn-xs jc-del-btn" data-del="' + c.id + '" title="' + esc(T.deleteOne) + '"><i class="icon-trash"></i></button>' +
      '</td>' +
      '<td class="text-center"><input type="radio" name="jc_default" data-default="' + c.id + '"' + (S.defaultId === c.id ? ' checked' : '') + '></td>';
  }

  function renderGrid() {
    var tbl = $('jc-grid');
    var selCount = selectedCombos().length;
    var allSel = selCount === S.combos.length && selCount > 0;
    var head = '<thead><tr><th class="jc-sel-cell"><input type="checkbox" data-sel-all="1"' + (allSel ? ' checked' : '') + '></th>' +
      '<th class="jc-label-cell">' + esc(T.combination) + '</th><th class="text-center">' + esc(T.defaultCol) + '</th>';
    var body = '';

    if (S.tab === 'photos') {
      S.images.forEach(function (im) {
        head += '<th class="text-center jc-img-head" data-col="' + im.id + '" title="#' + im.id + '">' +
          '<img src="' + esc(im.thumb) + '" alt="">' + (im.cover ? '<i class="icon-star jc-head-star"></i>' : '') + '</th>';
      });
      head += '</tr></thead>';
      S.combos.forEach(function (c) {
        var o = S.orig[c.id];
        body += '<tr data-row="' + c.id + '"' + (S.selected[c.id] ? ' class="jc-selected"' : '') + '>' + rowHead(c);
        S.images.forEach(function (im) {
          var on = c.images.indexOf(im.id) !== -1;
          var was = o ? o.images.indexOf(im.id) !== -1 : on;
          body += '<td class="text-center jc-img-cell' + (on ? ' jc-on' : '') + (on !== was ? ' jc-dirty' : '') + '" data-cell="' + im.id + '">' +
            '<input type="checkbox"' + (on ? ' checked' : '') + ' tabindex="-1"></td>';
        });
        body += '</tr>' + chattrRow(c);
      });
      $('jc-grid-help').textContent = S.images.length ? T.photosHelp : T.noImages;
    } else {
      head += '<th>' + esc(T.priceImpact) + '<br><small>' + esc(T.taxExcl) + '</small></th><th>' + esc(T.priceImpact) + '<br><small>' + esc(T.taxIncl) + '</small></th><th>' + esc(T.finalPrice) + '</th><th>' + esc(T.weightImpact) + '</th><th>' + esc(T.finalWeight) + '</th>' +
        '<th>' + esc(T.stock) + '</th><th>' + esc(T.reference) + '</th><th>' + esc(T.ean13) + '</th><th>' + esc(T.mpn) + '</th><th>' + esc(T.minQty) + '</th></tr></thead>';
      S.combos.forEach(function (c) {
        body += '<tr data-row="' + c.id + '"' + (S.selected[c.id] ? ' class="jc-selected"' : '') + '>' + rowHead(c) +
          inputCell(c, 'price', fmt(c.price), 'jc-num') +
          inputCell(c, 'price_ti', fmt(c.price * taxFactor()), 'jc-num') +
          '<td class="jc-final" data-final-price="' + c.id + '">' + finalPriceHtml(c) + '</td>' +
          inputCell(c, 'weight', fmt(c.weight), 'jc-num') +
          '<td class="jc-final" data-final-weight="' + c.id + '">' + finalWeightHtml(c) + '</td>' +
          inputCell(c, 'quantity', String(c.quantity), 'jc-num') +
          inputCell(c, 'reference', c.reference, 'jc-txt') +
          inputCell(c, 'ean13', c.ean13, 'jc-ean') +
          inputCell(c, 'mpn', c.mpn, 'jc-txt') +
          inputCell(c, 'minimal_quantity', String(c.minimal_quantity), 'jc-num jc-small') +
          '</tr>' + chattrRow(c);
      });
      $('jc-grid-help').textContent = T.dataHelp;
    }
    tbl.innerHTML = head + '<tbody>' + body + '</tbody>';
    updateCounters();
  }

  function chattrRow(c) {
    if (S.chattr !== c.id) { return ''; }
    var html = '<tr class="jc-chattr-row" data-chattr-row="' + c.id + '"><td></td><td colspan="100"><div class="jc-chattr-box">' +
      '<strong>' + esc(T.changeAttr) + ':</strong> ';
    c.attrs.forEach(function (a) {
      var vals = S.groupValues[a.group] || [];
      html += '<label class="jc-chattr-group">' + esc(a.g_name || '') + ' ' +
        '<select class="form-control input-sm" data-chattr-group="' + a.group + '">' +
        vals.map(function (v) {
          return '<option value="' + v.id + '"' + (v.id === a.id ? ' selected' : '') + '>' + esc(v.name) + (v.id === a.id ? ' ✓' : '') + '</option>';
        }).join('') + '</select></label> ';
    });
    html += '<button type="button" class="btn btn-primary btn-sm" data-chattr-apply="' + c.id + '"><i class="icon-check"></i> ' + esc(T.changeAttrApply) + '</button> ' +
      '<button type="button" class="btn btn-default btn-sm" data-chattr-cancel="1">' + esc(T.cancel) + '</button>' +
      '<div class="help-block">' + esc(T.changeAttrHelp) + '</div></div></td></tr>';
    return html;
  }

  function applyChattr(idPa) {
    if (S.busy) { return; }
    var row = document.querySelector('[data-chattr-row="' + idPa + '"]');
    var c = comboById(idPa);
    if (!row || !c) { return; }
    var fd = new FormData();
    fd.append('id_pa', idPa);
    var changed = 0;
    var sels = row.querySelectorAll('[data-chattr-group]');
    for (var i = 0; i < sels.length; i++) {
      var gid = parseInt(sels[i].getAttribute('data-chattr-group'), 10);
      var aid = parseInt(sels[i].value, 10);
      fd.append('attrs[' + gid + ']', aid);
      c.attrs.forEach(function (a) { if (a.group === gid && a.id !== aid) { changed++; } });
    }
    if (!changed) { S.chattr = 0; renderGrid(); return; }
    if (!window.confirm(T.changeAttrConfirm)) { return; }
    S.msgBox = 'jc-messages-bottom';
    busy(true);
    ajax('changeattr', fd).then(function (res) {
      if (res.ok) { S.chattr = 0; }
      if (res.data) {
        loadData(res.data, true);
        renderAll();
      }
      message('success', res.messages);
      message('error', res.errors);
    }).catch(handleError).then(function () { busy(false); S.msgBox = 'jc-messages'; });
  }

  function deleteCombos(ids) {
    if (S.busy || !ids.length) { return; }
    var names = ids.map(function (id) { var c = comboById(id); return c ? c.label : '#' + id; });
    var msg = (T.deleteConfirm || '%d').replace('%d', ids.length) + '\n\n' + names.slice(0, 15).join('\n') + (names.length > 15 ? '\n…' : '');
    if (!window.confirm(msg)) { return; }
    var fd = new FormData();
    ids.forEach(function (id) { fd.append('ids[]', id); });
    S.msgBox = 'jc-messages-bottom';
    busy(true);
    ajax('delete', fd).then(function (res) {
      ids.forEach(function (id) { delete S.selected[id]; });
      if (res.data) {
        loadData(res.data, true);
        renderAll();
      } else if (res.ok) {
        // Ya no le quedan combinaciones: vuelve al listado
        window.onbeforeunload = null;
        window.location.href = D.list_url;
        return;
      }
      message('success', res.messages);
      message('error', res.errors);
    }).catch(handleError).then(function () { busy(false); S.msgBox = 'jc-messages'; });
  }

  function inputCell(c, field, value, cls) {
    var o = S.orig[c.id];
    var dirty = false;
    if (o && field === 'price_ti') {
      dirty = round6(Number(c.price)) !== round6(Number(o.price));
    } else if (o) {
      dirty = NUMERIC[field] ? round6(Number(c[field])) !== round6(Number(o[field])) : String(c[field]) !== String(o[field]);
    }
    return '<td class="' + (dirty ? 'jc-dirty' : '') + '"><input type="text" class="form-control input-sm ' + cls + '" data-field="' + field + '" data-id="' + c.id + '" value="' + esc(value) + '"></td>';
  }

  function taxFactor() {
    return 1 + (Number(S.product.tax_rate) || 0) / 100;
  }

  function finalPriceHtml(c) {
    var te = (Number(S.product.price) || 0) + (Number(c.price) || 0);
    var ti = te * taxFactor();
    return money(te) + ' <small class="text-muted">' + esc(T.taxExcl) + '</small><br>' +
      money(ti) + ' <small class="text-muted">' + esc(T.taxIncl) + '</small>';
  }

  function finalWeightHtml(c) {
    return fmt((Number(S.product.weight) || 0) + (Number(c.weight) || 0), 3) + ' kg';
  }

  function toggleImage(c, idImage, force) {
    var i = c.images.indexOf(idImage);
    var on = force === undefined ? i === -1 : force;
    if (on && i === -1) { c.images.push(idImage); }
    if (!on && i !== -1) { c.images.splice(i, 1); }
  }

  function bindGrid() {
    var tbl = $('jc-grid');

    tbl.addEventListener('click', function (e) {
      var del = e.target.closest('[data-del]');
      if (del) {
        deleteCombos([parseInt(del.getAttribute('data-del'), 10)]);
        return;
      }
      var chb = e.target.closest('[data-chattr]');
      if (chb) {
        var cid = parseInt(chb.getAttribute('data-chattr'), 10);
        S.chattr = S.chattr === cid ? 0 : cid;
        renderGrid();
        return;
      }
      var cha = e.target.closest('[data-chattr-apply]');
      if (cha) {
        applyChattr(parseInt(cha.getAttribute('data-chattr-apply'), 10));
        return;
      }
      if (e.target.closest('[data-chattr-cancel]')) {
        S.chattr = 0;
        renderGrid();
        return;
      }
      if (e.target.closest('.jc-chattr-row')) {
        return;
      }
      // Cabecera de una foto: ponerla o quitarla en las seleccionadas (o en todas)
      var th = e.target.closest('[data-col]');
      if (th) {
        var idImg = parseInt(th.getAttribute('data-col'), 10);
        var targets = targetsOrAll();
        var allHave = targets.every(function (c) { return c.images.indexOf(idImg) !== -1; });
        targets.forEach(function (c) { toggleImage(c, idImg, !allHave); });
        renderGrid();
        return;
      }
      var td = e.target.closest('[data-cell]');
      if (td) {
        e.preventDefault();
        var row = td.closest('[data-row]');
        var c = comboById(parseInt(row.getAttribute('data-row'), 10));
        toggleImage(c, parseInt(td.getAttribute('data-cell'), 10));
        renderGrid();
      }
    });

    tbl.addEventListener('change', function (e) {
      var t = e.target;
      if (t.hasAttribute('data-sel-all')) {
        S.selected = {};
        if (t.checked) { S.combos.forEach(function (c) { S.selected[c.id] = true; }); }
        renderGrid();
        return;
      }
      if (t.hasAttribute('data-sel')) {
        var id = parseInt(t.getAttribute('data-sel'), 10);
        if (t.checked) { S.selected[id] = true; } else { delete S.selected[id]; }
        t.closest('tr').classList.toggle('jc-selected', t.checked);
        updateCounters();
        return;
      }
      if (t.hasAttribute('data-default')) {
        S.defaultId = parseInt(t.getAttribute('data-default'), 10);
        updateCounters();
        return;
      }
      if (t.hasAttribute('data-field')) {
        commitInput(t, true);
      }
    });

    tbl.addEventListener('input', function (e) {
      if (e.target.hasAttribute('data-field')) { commitInput(e.target, false); }
    });

    // Enter / flechas: mismo campo en la fila siguiente o anterior
    tbl.addEventListener('keydown', function (e) {
      var t = e.target;
      if (!t.hasAttribute('data-field')) { return; }
      var dir = 0;
      if (e.key === 'Enter' || e.key === 'ArrowDown') { dir = 1; }
      if (e.key === 'ArrowUp') { dir = -1; }
      if (!dir) { return; }
      e.preventDefault();
      var tr = t.closest('tr');
      var next = dir > 0 ? tr.nextElementSibling : tr.previousElementSibling;
      if (next) {
        var inp = next.querySelector('[data-field="' + t.getAttribute('data-field') + '"]');
        if (inp) { inp.focus(); inp.select(); }
      }
    });
  }

  function commitInput(inp, final) {
    var c = comboById(parseInt(inp.getAttribute('data-id'), 10));
    var f = inp.getAttribute('data-field');
    var td = inp.closest('td');
    var v = inp.value;
    var ok = true;
    var tr0 = inp.closest('tr');
    if (f === 'price_ti' || f === 'price') {
      var pn = parseNum(v);
      if (pn === null) { pn = 0; }
      if (isNaN(pn)) {
        ok = false;
      } else {
        c.price = f === 'price_ti' ? round6(pn / taxFactor()) : pn;
        var other = tr0.querySelector('[data-field="' + (f === 'price' ? 'price_ti' : 'price') + '"]');
        if (other) {
          other.value = f === 'price' ? fmt(c.price * taxFactor()) : fmt(c.price);
          other.closest('td').classList.remove('has-error');
        }
      }
      f = 'price';
    } else if (NUMERIC[f]) {
      var n = parseNum(v);
      if (n === null) { n = 0; }
      if (isNaN(n)) {
        ok = false;
      } else {
        if (f === 'quantity') { n = Math.round(n); }
        if (f === 'minimal_quantity') { n = Math.max(1, Math.round(n)); }
        c[f] = n;
      }
    } else if (f === 'ean13') {
      ok = /^\d{0,13}$/.test(v.trim());
      if (ok) { c[f] = v.trim(); }
    } else {
      c[f] = v;
    }
    td.classList.toggle('has-error', !ok);
    var o = S.orig[c.id];
    var dirty = o && (NUMERIC[f] ? round6(Number(c[f])) !== round6(Number(o[f])) : String(c[f]) !== String(o[f]));
    td.classList.toggle('jc-dirty', !!dirty);
    var tr = tr0;
    ['price', 'price_ti'].forEach(function (pf) {
      if (f !== 'price') { return; }
      var pi = tr.querySelector('[data-field="' + pf + '"]');
      if (pi) { pi.closest('td').classList.toggle('jc-dirty', !!dirty); }
    });
    var fp = tr.querySelector('[data-final-price]');
    if (fp) { fp.innerHTML = finalPriceHtml(c); }
    var fw = tr.querySelector('[data-final-weight]');
    if (fw) { fw.innerHTML = finalWeightHtml(c); }
    var lab = tr.querySelector('.jc-label-cell');
    if (lab) { lab.classList.toggle('jc-dirty', isDirty(c)); }
    if (final && ok && NUMERIC[f] && inp.getAttribute('data-field') !== 'price_ti') { inp.value = f === 'quantity' || f === 'minimal_quantity' ? String(c[f]) : fmt(c[f]); }
    updateCounters();
  }

  /* ---------------------------------------------------------------- */
  /*  Contadores, guardado y navegación                               */
  /* ---------------------------------------------------------------- */

  function updateCounters() {
    var n = dirtyCount();
    each('.jc-dirty-count', function (el) { el.textContent = n; });
    each('.jc-btn-save', function (el) { el.disabled = !n || S.busy; });
    each('.jc-btn-discard', function (el) { el.disabled = !n || S.busy; });
    each('.jc-btn-save-next', function (el) { el.disabled = S.busy; });
    $('jc-sel-count').textContent = selectedCombos().length + ' / ' + S.combos.length;
    $('jc-combo-count').textContent = S.combos.length;
    var info = (T.base || '')
      .replace('%price%', money(S.product.price))
      .replace('%tax%', fmt(S.product.tax_rate, 3))
      .replace('%weight%', fmt(S.product.weight, 3));
    $('jc-base-info').textContent = info;
  }

  function busy(on) {
    S.busy = on;
    updateCounters();
  }

  function buildPayload() {
    var payload = { combos: {} };
    S.combos.forEach(function (c) {
      var ch = changedFields(c);
      if (Object.keys(ch).length) { payload.combos[c.id] = ch; }
    });
    if (S.defaultId && S.defaultId !== S.origDefault) { payload['default'] = S.defaultId; }
    return payload;
  }

  function save(thenUrl) {
    if (S.busy) { return; }
    var payload = buildPayload();
    if (!Object.keys(payload.combos).length && !payload['default']) {
      if (thenUrl) { window.location.href = thenUrl; }
      return;
    }
    var fd = new FormData();
    fd.append('payload', JSON.stringify(payload));
    clearMessages();
    message('warning', [T.saving]);
    busy(true);
    ajax('save', fd).then(function (res) {
      clearMessages();
      if (res.data) {
        loadData(res.data, !res.ok);
        renderAll();
      }
      message('success', res.messages);
      message('error', res.errors);
      if (res.ok && thenUrl) {
        window.onbeforeunload = null;
        window.location.href = thenUrl;
      }
    }).catch(function (err) {
      clearMessages();
      handleError(err);
    }).then(function () { busy(false); });
  }

  function renderAll() {
    renderGallery();
    renderBulkImages();
    renderAttrFilters();
    renderGrid();
  }

  function init() {
    loadData(D, false);
    renderBulkFields();
    bindGallery();
    bindSelection();
    bindBulk();
    bindGrid();
    renderAll();

    // Los avisos del guardado salen junto al botón pulsado (arriba o abajo)
    each('.jc-btn-save, .jc-btn-save-next, .jc-btn-discard', function (el) {
      el.addEventListener('click', function () {
        S.msgBox = el.closest('.panel-footer') ? 'jc-messages-bottom' : 'jc-messages';
      }, true);
    });
    document.addEventListener('click', function (e) {
      if (!e.target.closest('.jc-btn-save, .jc-btn-save-next, .jc-btn-discard')) { S.msgBox = 'jc-messages'; }
    }, true);
    each('.jc-btn-save', function (el) {
      el.addEventListener('click', function () { save(null); });
    });
    each('.jc-btn-save-next', function (el) {
      el.addEventListener('click', function () { save(el.getAttribute('data-next')); });
    });
    each('.jc-btn-discard', function (el) {
      el.addEventListener('click', function () {
        S.combos = S.combos.map(function (c) { return copyCombo(S.orig[c.id] || c); });
        S.defaultId = S.origDefault;
        renderGrid();
      });
    });

    document.querySelectorAll('#jc-tabs [data-jc-tab]').forEach(function (a) {
      a.addEventListener('click', function (e) {
        e.preventDefault();
        S.tab = a.getAttribute('data-jc-tab');
        document.querySelectorAll('#jc-tabs li').forEach(function (li) { li.classList.remove('active'); });
        a.parentNode.classList.add('active');
        renderGrid();
      });
    });

    document.querySelectorAll('[data-jc-nav]').forEach(function (a) {
      a.addEventListener('click', function (e) {
        if (a.classList.contains('disabled')) { e.preventDefault(); return; }
        if (dirtyCount() && !window.confirm(T.unsaved)) { e.preventDefault(); return; }
        window.onbeforeunload = null;
      });
    });

    window.onbeforeunload = function () {
      if (dirtyCount()) { return T.unsaved; }
      return undefined;
    };
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }
})();
