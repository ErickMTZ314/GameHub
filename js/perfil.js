/* Interfaz del perfil (perfil.php): consume la API REST con fetch. Requiere js/gh-api.js.
   - Favoritos: quitar            -> DELETE api/favoritos.php/{id}
   - Mis juegos: editar / baja    -> PATCH / DELETE api/juegos.php/{id}
   - Admin: aprobar / rechazar    -> PATCH api/juegos.php/{id}  {"estado": ...}
   - Admin y creador: cuentas     -> GET / PATCH api/usuarios.php
   - Admin y creador: reporte     -> GET api/reportes.php/juegos
   - Creador: probar conexión     -> POST api/test_conexion.php
   Todo texto de la API se inserta con textContent (nunca innerHTML). */
(function () {
  'use strict';
  var raiz = document.getElementById('gh-perfil');
  if (!raiz || !window.GH) return;
  var el = GH.el;
  var CLASE_ESTADO = { aprobado: 'success', pendiente: 'warning', rechazado: 'danger' };
  var MAX_CAT = parseInt(raiz.dataset.maxCategorias || '4', 10);
  var CATEGORIAS = [];
  try { CATEGORIAS = JSON.parse(raiz.dataset.categorias || '[]'); } catch (e) { CATEGORIAS = []; }

  // ---------- utilidades ----------
  function porId(id) { return document.getElementById(id); }

  function marcarError(campo, texto) {
    campo.classList.add('is-invalid');
    var fb = campo.parentNode.querySelector('.invalid-feedback');
    if (!fb) { fb = el('div', { class: 'invalid-feedback' }); campo.parentNode.appendChild(fb); }
    fb.textContent = texto;
    campo.addEventListener('input', function () { campo.classList.remove('is-invalid'); }, { once: true });
  }

  function cargando(contenedor, texto) {
    contenedor.className = 'text-center text-secondary my-4';
    contenedor.textContent = '';
    contenedor.appendChild(el('span', { class: 'gh-cargando me-2', 'aria-hidden': 'true' }));
    contenedor.appendChild(document.createTextNode(texto || 'Cargando...'));
  }

  function mostrarAviso(contenedor, texto, reintentar) {
    contenedor.className = 'text-center text-secondary my-4';
    contenedor.textContent = texto;
    if (reintentar) {
      contenedor.appendChild(document.createElement('br'));
      contenedor.appendChild(el('button', { type: 'button', class: 'btn btn-secondary btn-sm mt-2', onclick: reintentar }, 'Reintentar'));
    }
  }

  function insignia(texto, clase) {
    return el('span', { class: 'badge rounded-pill text-bg-' + clase }, texto);
  }

  /** Ventana con formulario. o = {titulo, campos:[{name,label,tipo,valor,opciones,max}], ok, claseOk, enviar(valores) -> respuesta de GH.api}.
      Los errores por campo (r.datos.errores) se muestran junto a cada campo. Devuelve una promesa true si se guardó. */
  function dialogo(o) {
    return new Promise(function (resolve) {
      var hecho = false, inputs = {};
      var idForm = 'dlg-form-' + Date.now();
      var aviso = el('div', { class: 'alert alert-danger d-none', role: 'alert' });
      var form = el('form', { id: idForm, novalidate: true });
      form.appendChild(aviso);
      o.campos.forEach(function (c) {
        var id = 'dlg-' + c.name, inp;
        if (c.tipo === 'checks') {                       // varias casillas: el valor es un arreglo
          inp = el('div', { class: 'd-flex flex-wrap gap-3', id: id });
          inp.cajas = c.opciones.map(function (op, i) {
            var cb = el('input', { type: 'checkbox', class: 'form-check-input', id: id + '-' + i, value: op });
            cb.checked = (c.valor || []).indexOf(op) >= 0;
            inp.appendChild(el('div', { class: 'form-check' }, cb, el('label', { class: 'form-check-label', for: id + '-' + i }, op)));
            return cb;
          });
        } else if (c.tipo === 'textarea') inp = el('textarea', { class: 'form-control', rows: '3', id: id, maxlength: c.max });
        else if (c.tipo === 'select') {
          inp = el('select', { class: 'form-select', id: id });
          c.opciones.forEach(function (op) { var x = el('option', { value: op }, op); if (op === c.valor) x.selected = true; inp.appendChild(x); });
        } else inp = el('input', { class: 'form-control', type: 'text', id: id, maxlength: c.max });
        if (c.tipo !== 'select' && c.tipo !== 'checks') inp.value = c.valor || '';
        inputs[c.name] = inp;
        form.appendChild(el('div', { class: 'mb-3' }, el('label', { class: 'form-label', for: id }, c.label), inp));
      });
      var btnOk = el('button', { type: 'submit', form: idForm, class: 'btn ' + (o.claseOk || 'btn-gh') }, o.ok || 'Guardar');
      var modal = el('div', { class: 'modal fade', tabindex: '-1', 'aria-hidden': 'true' },
        el('div', { class: 'modal-dialog modal-dialog-centered' },
          el('div', { class: 'modal-content' },
            el('div', { class: 'modal-header' },
              el('h2', { class: 'modal-title h5' }, o.titulo),
              el('button', { type: 'button', class: 'btn-close', 'data-bs-dismiss': 'modal', 'aria-label': 'Cerrar' })),
            el('div', { class: 'modal-body' }, form),
            el('div', { class: 'modal-footer' },
              el('button', { type: 'button', class: 'btn btn-secondary', 'data-bs-dismiss': 'modal' }, 'Cancelar'), btnOk))));
      document.body.appendChild(modal);
      var inst = new bootstrap.Modal(modal);

      form.addEventListener('submit', async function (ev) {
        ev.preventDefault();
        aviso.classList.add('d-none');
        Object.keys(inputs).forEach(function (k) { inputs[k].classList.remove('is-invalid'); });
        var valores = {};
        Object.keys(inputs).forEach(function (k) {
          valores[k] = inputs[k].cajas
            ? inputs[k].cajas.filter(function (cb) { return cb.checked; }).map(function (cb) { return cb.value; })
            : inputs[k].value.trim();
        });
        btnOk.disabled = true;
        var r = await o.enviar(valores);
        btnOk.disabled = false;
        if (r.ok) { hecho = true; inst.hide(); return; }
        var errores = (r.datos && r.datos.errores) || {}, hayCampo = false;
        Object.keys(errores).forEach(function (k) { if (inputs[k]) { marcarError(inputs[k], String(errores[k])); hayCampo = true; } });
        if (!hayCampo || r.status === 0 || r.status === 403 || r.status === 409) {
          aviso.textContent = (r.datos && r.datos.mensaje) || 'No se pudo completar la acción.';
          aviso.classList.remove('d-none');
        }
      });
      modal.addEventListener('shown.bs.modal', function () { var p = form.querySelector('input,textarea,select'); if (p) p.focus(); });
      modal.addEventListener('hidden.bs.modal', function () { inst.dispose(); modal.remove(); resolve(hecho); });
      inst.show();
    });
  }

  // ---------- Editar nombre de usuario ----------
  var btnNombre = porId('btn-editar-nombre');
  if (btnNombre) btnNombre.addEventListener('click', async function () {
    var ok = await dialogo({
      titulo: 'Editar nombre de usuario', ok: 'Guardar',
      campos: [{ name: 'nombre_usuario', label: 'Nombre de usuario (3 a 30 caracteres: letras, números, . _ -)', tipo: 'text', valor: btnNombre.dataset.nombre, max: 30 }],
      enviar: async function (v) {
        var r = await GH.api('PATCH', 'api/perfil.php', v);
        if (r.ok && r.datos.usuario) {
          var n = r.datos.usuario.nombre_usuario;
          btnNombre.dataset.nombre = n;
          porId('perfil-nombre').textContent = n;
          var enlace = document.querySelector('nav a[href="perfil.php"]');      // el nombre del menú superior
          if (enlace) enlace.textContent = '👤 ' + n;
        }
        return r;
      }
    });
    if (ok) GH.aviso('Nombre actualizado.', 'success');
  });

  // ---------- Creador: probar conexión ----------
  var btnBd = porId('btn-probar-bd');
  if (btnBd) btnBd.addEventListener('click', async function () {
    var out = porId('resultado-bd');
    btnBd.disabled = true; out.className = 'alert alert-secondary mt-3 gh-pre'; out.textContent = 'Probando conexión...';
    var r = await GH.api('POST', 'api/test_conexion.php'), d = r.datos;
    out.className = 'alert mt-3 gh-pre ' + (r.ok && d.ok ? 'alert-success' : 'alert-danger');
    out.textContent = r.ok && d.ok
      ? '✅ ' + d.mensaje + '\nBase de datos: ' + d.base_de_datos + '\nVersión: ' + d.version +
        '\nTablas: ' + d.tablas + '\nLatencia: ' + d.latencia_ms + ' ms\nHora del servidor: ' + d.hora_servidor
      : '❌ ' + (d.mensaje || 'No se pudo completar la prueba.');
    btnBd.disabled = false;
  });

  // ---------- Admin: aprobar / rechazar con fetch ----------
  function quitarPendiente(form) {
    form.remove();
    var restantes = document.querySelectorAll('#lista-pendientes form[data-revision]').length;
    var num = porId('num-pendientes'); if (num) num.textContent = restantes;
    var vacio = porId('sin-pendientes'); if (vacio) vacio.classList.toggle('d-none', restantes > 0);
  }
  document.querySelectorAll('form[data-revision]').forEach(function (form) {
    form.addEventListener('submit', async function (ev) {
      if (!ev.submitter) return;                      // sin JavaScript moderno el formulario clásico sigue funcionando
      ev.preventDefault();
      var estado = ev.submitter.value === 'aprobar' ? 'aprobado' : 'rechazado';
      var obsEl = form.querySelector('textarea[name="observaciones"]'), obs = obsEl.value.trim();
      obsEl.classList.remove('is-invalid');
      if (estado === 'rechazado' && obs === '') { marcarError(obsEl, 'Escribe una observación para rechazar el juego.'); return; }
      var botones = form.querySelectorAll('button'); botones.forEach(function (b) { b.disabled = true; });
      var r = await GH.api('PATCH', 'api/juegos.php/' + form.dataset.idJuego, { estado: estado, observaciones: obs });
      if (r.ok) { GH.aviso(r.datos.mensaje || 'Juego revisado.', 'success'); quitarPendiente(form); }
      else if (r.status === 409 || r.status === 404) { GH.aviso(r.datos.mensaje, 'danger'); quitarPendiente(form); }  // otro admin ya lo revisó
      else { GH.aviso(r.datos.mensaje || 'No se pudo guardar la revisión.', 'danger'); botones.forEach(function (b) { b.disabled = false; }); }
    });
  });

  // ---------- Jugador: mis juegos (editar / baja) ----------
  var listaMios = porId('lista-mis-juegos');
  if (listaMios) listaMios.addEventListener('click', async function (ev) {
    var fila = ev.target.closest('[data-juego]');
    if (!fila) return;
    var id = fila.dataset.juego;

    if (ev.target.closest('[data-juego-editar]')) {
      var ok = await dialogo({
        titulo: 'Editar juego', ok: 'Guardar cambios',
        campos: [
          { name: 'titulo', label: 'Título', tipo: 'text', valor: fila.dataset.titulo, max: 100 },
          { name: 'descripcion', label: 'Descripción', tipo: 'textarea', valor: fila.dataset.descripcion, max: 1000 },
          { name: 'categorias', label: 'Categorías (1 a ' + MAX_CAT + ': género y dispositivo)', tipo: 'checks', valor: JSON.parse(fila.dataset.categorias || '[]'), opciones: CATEGORIAS }
        ],
        enviar: async function (v) {
          var r = await GH.api('PATCH', 'api/juegos.php/' + id, v);
          if (r.ok && r.datos.juego) {
            fila.dataset.titulo = r.datos.juego.titulo; fila.dataset.descripcion = r.datos.juego.descripcion; fila.dataset.categorias = JSON.stringify(r.datos.juego.categorias || []);
            fila.querySelector('[data-campo="titulo"]').textContent = r.datos.juego.titulo;
          }
          return r;
        }
      });
      if (ok) GH.aviso('Juego actualizado.', 'success');
    }

    if (ev.target.closest('[data-juego-baja]')) {
      var si = await GH.confirmar('Dar de baja el juego', '"' + fila.dataset.titulo + '" dejará de mostrarse en el catálogo. No se borran sus puntajes ni su progreso.', 'Dar de baja');
      if (!si) return;
      var r = await GH.api('DELETE', 'api/juegos.php/' + id);
      if (r.ok || r.status === 404 || r.status === 409) {
        fila.remove();
        var vacio = porId('sin-mis-juegos'); if (vacio) vacio.classList.toggle('d-none', listaMios.children.length > 0);
        GH.aviso(r.ok ? 'Juego dado de baja.' : (r.datos.mensaje || 'El juego ya no estaba disponible.'), r.ok ? 'success' : 'danger');
      } else GH.aviso(r.datos.mensaje || 'No se pudo dar de baja el juego.', 'danger');
    }
  });

  // ---------- Favoritos: quitar ----------
  var listaFav = porId('lista-favoritos');
  if (listaFav) listaFav.addEventListener('click', async function (ev) {
    var btn = ev.target.closest('[data-fav-quitar]');
    if (!btn) return;
    var fila = btn.closest('[data-favorito]');
    btn.disabled = true;
    var r = await GH.api('DELETE', 'api/favoritos.php/' + fila.dataset.favorito);
    if (r.ok || r.status === 404) {                    // 404: ya no estaba (otra pestaña); el resultado es el mismo
      fila.remove();
      var vacio = porId('sin-favoritos'); if (vacio) vacio.classList.toggle('d-none', listaFav.children.length > 0);
      GH.aviso('Quitado de favoritos.', 'success');
    } else { btn.disabled = false; GH.aviso(r.datos.mensaje || 'No se pudo quitar el favorito.', 'danger'); }
  });

  // ---------- Admin y creador: cuentas (bloquear / desbloquear) ----------
  var formCuentas = porId('form-cuentas');
  if (formCuentas) {
    var pagCuentas = 1;
    var avisoC = porId('cuentas-aviso'), tablaC = porId('cuentas-tabla'), cuerpoC = porId('cuentas-cuerpo');
    var navC = porId('cuentas-paginas'), ulC = navC.querySelector('ul');

    var cargarCuentas = async function (pagina) {
      if (pagina) pagCuentas = pagina;
      tablaC.classList.add('d-none'); navC.classList.add('d-none');
      cargando(avisoC, 'Cargando cuentas...');
      var qs = new URLSearchParams({ pagina: String(pagCuentas) });
      new FormData(formCuentas).forEach(function (v, k) { if (String(v).trim() !== '') qs.set(k, String(v).trim()); });
      var r = await GH.api('GET', 'api/usuarios.php?' + qs.toString());
      if (!r.ok) { mostrarAviso(avisoC, r.datos.mensaje || 'No se pudieron cargar las cuentas.', function () { cargarCuentas(); }); return; }
      var d = r.datos;
      porId('cuentas-total').textContent = d.total + ' cuenta' + (d.total === 1 ? '' : 's');
      if (!d.usuarios.length) { mostrarAviso(avisoC, 'No hay cuentas con esos filtros.'); return; }
      avisoC.className = 'd-none'; avisoC.textContent = '';
      cuerpoC.textContent = '';
      d.usuarios.forEach(function (u) { cuerpoC.appendChild(filaCuenta(u)); });
      tablaC.classList.remove('d-none');
      paginar(d.pagina, Math.ceil(d.total / d.por_pagina));
    };

    var filaCuenta = function (u) {
      var estado = u.bloqueado
        ? el('td', null, insignia('Bloqueada', 'danger'), u.motivo_bloqueo ? el('div', { class: 'text-secondary mt-1' }, 'Motivo: ' + u.motivo_bloqueo) : null)
        : el('td', null, insignia('Activa', 'success'));
      var accion = el('td', { class: 'text-end' });
      if (u.puede_bloquear) {
        accion.appendChild(u.bloqueado
          ? el('button', { type: 'button', class: 'btn btn-secondary btn-sm', onclick: function () { desbloquear(u); } }, 'Desbloquear')
          : el('button', { type: 'button', class: 'btn btn-danger btn-sm', onclick: function () { bloquear(u); } }, 'Bloquear'));
      } else accion.appendChild(el('span', { class: 'text-secondary' }, '—'));
      return el('tr', null,
        el('td', null, u.nombre_usuario, el('div', { class: 'text-secondary' }, u.correo)),
        el('td', null, u.rol), el('td', { class: 'text-nowrap' }, GH.fecha(u.fecha_registro)), estado, accion);
    };

    var bloquear = async function (u) {
      var ok = await dialogo({
        titulo: 'Bloquear a ' + u.nombre_usuario, ok: 'Bloquear cuenta', claseOk: 'btn-danger',
        campos: [{ name: 'motivo', label: 'Motivo (se le mostrará al usuario)', tipo: 'textarea', max: 255 }],
        enviar: function (v) { return GH.api('PATCH', 'api/usuarios.php/' + u.id_usuario, { bloqueado: true, motivo: v.motivo }); }
      });
      if (ok) { GH.aviso('Cuenta bloqueada.', 'success'); cargarCuentas(); }
      else cargarCuentas();                            // por si otro administrador cambió el estado mientras tanto
    };
    var desbloquear = async function (u) {
      var si = await GH.confirmar('Desbloquear cuenta', '¿Permitir de nuevo el acceso a ' + u.nombre_usuario + '?', 'Desbloquear', 'btn-gh');
      if (!si) return;
      var r = await GH.api('PATCH', 'api/usuarios.php/' + u.id_usuario, { bloqueado: false });
      GH.aviso(r.datos.mensaje || (r.ok ? 'Cuenta desbloqueada.' : 'No se pudo desbloquear.'), r.ok ? 'success' : 'danger');
      cargarCuentas();
    };

    var paginar = function (actual, total) {
      ulC.textContent = '';
      if (total <= 1) { navC.classList.add('d-none'); return; }
      var item = function (texto, pag, desactivado, activo) {
        ulC.appendChild(el('li', { class: 'page-item' + (desactivado ? ' disabled' : '') + (activo ? ' active' : '') },
          el('button', { type: 'button', class: 'page-link', disabled: desactivado, onclick: function () { cargarCuentas(pag); } }, texto)));
      };
      item('«', Math.max(1, actual - 1), actual <= 1);
      for (var i = Math.max(1, actual - 2); i <= Math.min(total, actual + 2); i++) item(String(i), i, false, i === actual);
      item('»', Math.min(total, actual + 1), actual >= total);
      navC.classList.remove('d-none');
    };

    formCuentas.addEventListener('submit', function (ev) { ev.preventDefault(); cargarCuentas(1); });
    cargarCuentas(1);
  }

  // ---------- Admin y creador: reporte de juegos ----------
  var formRep = porId('form-reporte');
  if (formRep) {
    var avisoR = porId('reporte-aviso'), tablaR = porId('reporte-tabla'), cuerpoR = porId('reporte-cuerpo');

    var cargarReporte = async function () {
      tablaR.classList.add('d-none');
      cargando(avisoR, 'Generando reporte...');
      var qs = new URLSearchParams();
      new FormData(formRep).forEach(function (v, k) { if (String(v).trim() !== '') qs.set(k, String(v).trim()); });
      var r = await GH.api('GET', 'api/reportes.php/juegos?' + qs.toString());
      if (!r.ok) {
        porId('reporte-totales').textContent = '';
        mostrarAviso(avisoR, r.datos.mensaje || 'No se pudo generar el reporte.', cargarReporte); return;
      }
      var t = r.datos.totales;
      porId('reporte-totales').textContent = t.juegos + ' juego' + (t.juegos === 1 ? '' : 's') + ' · ' + t.partidas + ' partidas · ' + t.favoritos + ' favoritos';
      if (!r.datos.filas.length) { mostrarAviso(avisoR, 'No hay juegos con esos filtros.'); return; }
      avisoR.className = 'd-none'; avisoR.textContent = '';
      cuerpoR.textContent = '';
      r.datos.filas.forEach(function (f) {
        var acc = el('td', { class: 'text-end' });
        if (f.activo) acc.appendChild(el('button', { type: 'button', class: 'btn btn-danger btn-sm', onclick: function () { darBaja(f); } }, 'Dar de baja'));
        else acc.appendChild(insignia('Baja', 'secondary'));
        var num = function (v, dec) { return el('td', { class: 'text-end' }, v === null ? '—' : Number(v).toLocaleString('es-MX', { maximumFractionDigits: dec || 0 })); };
        cuerpoR.appendChild(el('tr', null,
          el('td', null, f.titulo), el('td', null, f.autor), el('td', null, f.motor), el('td', null, (f.categorias || []).join(', ')),
          el('td', null, insignia(f.estado.charAt(0).toUpperCase() + f.estado.slice(1), CLASE_ESTADO[f.estado] || 'secondary')),
          num(f.partidas), num(f.jugadores), num(f.mejor_puntaje), num(f.promedio, 1), num(f.favoritos), acc));
      });
      tablaR.classList.remove('d-none');
    };

    var darBaja = async function (f) {
      var si = await GH.confirmar('Dar de baja el juego', '"' + f.titulo + '" dejará de mostrarse en el catálogo. Sus puntajes y progreso se conservan.', 'Dar de baja');
      if (!si) return;
      var r = await GH.api('DELETE', 'api/juegos.php/' + f.id_juego);
      GH.aviso(r.ok ? 'Juego dado de baja.' : (r.datos.mensaje || 'No se pudo dar de baja.'), r.ok ? 'success' : 'danger');
      cargarReporte();
    };

    formRep.addEventListener('submit', function (ev) { ev.preventDefault(); cargarReporte(); });
    cargarReporte();
  }
})();
