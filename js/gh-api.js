/* Utilidades de la interfaz de GameHub para consumir la API REST con fetch.
   Expone window.GH: api(), aviso(), confirmar(), el(), fecha(). No usa innerHTML con datos (evita XSS). */
(function () {
  'use strict';
  var GH = window.GH = window.GH || {};
  var meta = document.querySelector('meta[name="gh-csrf"]');
  GH.csrf = meta ? meta.content : '';
  GH.logueado = !!meta;

  /** Llama a la API. Devuelve siempre {ok, status, datos} (nunca lanza): status 0 = sin conexión. */
  GH.api = async function (metodo, url, cuerpo) {
    var op = { method: metodo, credentials: 'same-origin', headers: { 'Accept': 'application/json' } };
    if (metodo !== 'GET') op.headers['X-CSRF-Token'] = GH.csrf;
    if (cuerpo !== undefined) {
      op.headers['Content-Type'] = 'application/json';
      op.body = JSON.stringify(cuerpo);
    }
    var res;
    try { res = await fetch(url, op); }
    catch (e) { return { ok: false, status: 0, datos: { mensaje: 'No se pudo contactar con el servidor.' } }; }
    var datos = null;
    if (res.status !== 204) { try { datos = await res.json(); } catch (e) { datos = null; } }
    if (res.status === 401 && url.indexOf('auth.php') === -1) {      // sesión vencida o cuenta bloqueada
      window.location.href = 'login.php';
    }
    return { ok: res.ok, status: res.status, datos: datos || {} };
  };

  /** Crea un elemento: el('button', {class:'btn', onclick: fn}, 'Texto', otroNodo). */
  GH.el = function (tag, attrs) {
    var n = document.createElement(tag);
    Object.keys(attrs || {}).forEach(function (k) {
      var v = attrs[k];
      if (v === false || v == null) return;
      if (k.slice(0, 2) === 'on') n.addEventListener(k.slice(2), v);
      else if (k === 'class') n.className = v;
      else n.setAttribute(k, v === true ? '' : v);
    });
    for (var i = 2; i < arguments.length; i++) {
      var c = arguments[i];
      if (c == null || c === false) continue;
      n.appendChild(c.nodeType ? c : document.createTextNode(String(c)));
    }
    return n;
  };

  GH.fecha = function (s) {
    if (!s) return '—';
    var d = new Date(String(s).replace(' ', 'T'));
    return isNaN(d) ? s : d.toLocaleDateString('es-MX', { day: '2-digit', month: '2-digit', year: 'numeric' });
  };

  /** Aviso flotante (toast de Bootstrap). tipo: 'success' | 'danger' | 'info'. */
  GH.aviso = function (texto, tipo) {
    var cont = document.getElementById('gh-avisos');
    if (!cont) {
      cont = GH.el('div', { id: 'gh-avisos', class: 'toast-container position-fixed bottom-0 end-0 p-3', 'aria-live': 'polite' });
      document.body.appendChild(cont);
    }
    var t = GH.el('div', { class: 'toast align-items-center border-0 text-bg-' + (tipo || 'info'), role: 'status' },
      GH.el('div', { class: 'd-flex' },
        GH.el('div', { class: 'toast-body' }, texto),
        GH.el('button', { type: 'button', class: 'btn-close btn-close-white me-2 m-auto', 'data-bs-dismiss': 'toast', 'aria-label': 'Cerrar' })));
    cont.appendChild(t);
    var inst = window.bootstrap ? new bootstrap.Toast(t, { delay: 4500 }) : null;
    if (inst) { t.addEventListener('hidden.bs.toast', function () { t.remove(); }); inst.show(); }
    else { t.classList.add('show'); setTimeout(function () { t.remove(); }, 4500); }
  };

  /** Ventana de confirmación. Devuelve una promesa que resuelve true/false. */
  GH.confirmar = function (titulo, texto, botonTexto, botonClase) {
    return new Promise(function (resolve) {
      var aceptado = false;
      var btnOk = GH.el('button', { type: 'button', class: 'btn ' + (botonClase || 'btn-danger') }, botonTexto || 'Aceptar');
      var modal = GH.el('div', { class: 'modal fade', tabindex: '-1', 'aria-hidden': 'true' },
        GH.el('div', { class: 'modal-dialog modal-dialog-centered' },
          GH.el('div', { class: 'modal-content' },
            GH.el('div', { class: 'modal-header' },
              GH.el('h2', { class: 'modal-title h5' }, titulo),
              GH.el('button', { type: 'button', class: 'btn-close', 'data-bs-dismiss': 'modal', 'aria-label': 'Cerrar' })),
            GH.el('div', { class: 'modal-body' }, texto),
            GH.el('div', { class: 'modal-footer' },
              GH.el('button', { type: 'button', class: 'btn btn-secondary', 'data-bs-dismiss': 'modal' }, 'Cancelar'),
              btnOk))));
      document.body.appendChild(modal);
      var inst = new bootstrap.Modal(modal);
      btnOk.addEventListener('click', function () { aceptado = true; inst.hide(); });
      modal.addEventListener('hidden.bs.modal', function () { inst.dispose(); modal.remove(); resolve(aceptado); });
      inst.show();
    });
  };
})();
