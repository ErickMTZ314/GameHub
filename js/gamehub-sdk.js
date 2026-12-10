/*!
 * GameHub SDK v1.0
 * Uso (dentro del juego, servido desde games/<carpeta>/):
 *   <script src="../../js/gamehub-sdk.js"></script>
 *   const datos = await GameHub.cargarProgreso();      // objeto | null
 *   await GameHub.guardarProgreso({ nivel: 5, oro: 250 });
 *   await GameHub.guardarPuntaje(1200);
 *   const r = await GameHub.obtenerRanking();          // { ranking: [...], mejor }
 *
 * Identificación del juego (en este orden):
 *   1) <script data-id-juego="12" ...>  2) window.GAMEHUB_ID_JUEGO  3) ?id_juego=12
 *   4) la ruta de la página: .../games/<carpeta>/...  (plug-and-play, sin configurar nada)
 *
 * Si no hay juego identificable o la API no responde, todo funciona con localStorage
 * (modo local / desarrollo) sin romper el juego, y se sincroniza cuando vuelve la conexión.
 * El servidor decide siempre el id_jugador (sesión o cookie token_invitado): el SDK nunca lo envía.
 */
(function (global) {
  'use strict';

  var VERSION = '1.0.0';
  var TIMEOUT_MS = 6000;
  var MAX_PUNTAJES_PENDIENTES = 20;

  // ---------- Contexto ----------
  var script = document.currentScript ||
    document.querySelector('script[src*="gamehub-sdk.js"]');

  var apiBase = null;
  try { apiBase = new URL('../api/', script.src).href; } catch (e) { /* sin API: modo local */ }

  function detectarJuego() {
    var id = (script && script.getAttribute('data-id-juego')) ||
      global.GAMEHUB_ID_JUEGO ||
      new URLSearchParams(global.location.search).get('id_juego');
    id = parseInt(id, 10);
    if (id > 0) return { params: { id_juego: id }, clave: 'id' + id };

    var m = global.location.pathname.match(/(?:^|\/)(games\/[^\/]+)\//);
    if (m) return { params: { ruta: m[1] + '/' }, clave: m[1] };
    return null;
  }

  var juego = detectarJuego();
  var estado = { modo: 'desconocido' }; // 'servidor' | 'local'

  // ---------- localStorage seguro (puede no existir o lanzar) ----------
  function lsKey(sufijo) { return 'gamehub:' + (juego ? juego.clave : 'local:' + global.location.pathname) + ':' + sufijo; }
  function lsGet(sufijo) {
    try { var v = global.localStorage.getItem(lsKey(sufijo)); return v === null ? null : JSON.parse(v); }
    catch (e) { return null; }
  }
  function lsSet(sufijo, valor) {
    try { global.localStorage.setItem(lsKey(sufijo), JSON.stringify(valor)); return true; }
    catch (e) { return false; }
  }
  function lsDel(sufijo) { try { global.localStorage.removeItem(lsKey(sufijo)); } catch (e) { /* noop */ } }

  // ---------- HTTP ----------
  // Distingue: error de red / 5xx (reintentable) de 4xx (el juego no usa la API: modo local).
  function peticion(archivo, opciones) {
    if (!apiBase || !juego || !global.fetch) return Promise.reject({ tipo: 'sin-api' });
    var ctl = global.AbortController ? new AbortController() : null;
    var timer = ctl ? setTimeout(function () { ctl.abort(); }, TIMEOUT_MS) : null;

    opciones = opciones || {};
    var init = { method: opciones.method || 'GET', credentials: 'same-origin', signal: ctl ? ctl.signal : undefined };
    var url = apiBase + archivo;
    if (init.method === 'GET') {
      url += '?' + new URLSearchParams(juego.params).toString();
    } else {
      init.headers = { 'Content-Type': 'application/json' };
      init.body = JSON.stringify(Object.assign({}, juego.params, opciones.cuerpo));
    }

    return global.fetch(url, init).then(function (res) {
      return res.json().catch(function () { return {}; }).then(function (data) {
        if (res.ok && data && data.ok) return data;
        throw { tipo: res.status >= 500 ? 'red' : 'rechazo', status: res.status, mensaje: data && data.mensaje };
      });
    }, function () {
      throw { tipo: 'red' };
    }).then(function (d) { if (timer) clearTimeout(timer); return d; },
            function (e) { if (timer) clearTimeout(timer); throw e; });
  }

  function esReintentable(err) { return err && err.tipo === 'red'; }

  // ---------- Sincronización de pendientes ----------
  var sincronizando = null;
  function sincronizarPendientes() {
    if (sincronizando) return sincronizando;
    var cadena = Promise.resolve();

    if (lsGet('progreso_pendiente') === true) {
      cadena = cadena.then(function () {
        var local = lsGet('progreso');
        if (local === null) { lsDel('progreso_pendiente'); return; }
        return peticion('progreso.php', { method: 'POST', cuerpo: { datos: local } })
          .then(function () { lsDel('progreso_pendiente'); estado.modo = 'servidor'; });
      });
    }

    cadena = cadena.then(function () {
      var cola = lsGet('puntajes_pendientes') || [];
      var seq = Promise.resolve();
      cola.forEach(function (p) {
        seq = seq.then(function () {
          return peticion('puntuacion.php', { method: 'POST', cuerpo: { puntaje: p } }).then(function () {
            var rest = (lsGet('puntajes_pendientes') || []);
            var i = rest.indexOf(p); if (i >= 0) rest.splice(i, 1);
            lsSet('puntajes_pendientes', rest);
          });
        });
      });
      return seq;
    });

    sincronizando = cadena.catch(function (e) {
      if (e && e.tipo === 'rechazo') { lsDel('progreso_pendiente'); lsDel('puntajes_pendientes'); }
    }).then(function () { sincronizando = null; });
    return sincronizando;
  }

  global.addEventListener('online', function () { sincronizarPendientes(); });

  // ---------- API pública ----------
  function cargarProgreso() {
    return sincronizarPendientes().then(function () {
      return peticion('progreso.php');
    }).then(function (r) {
      estado.modo = 'servidor';
      if (r.datos !== null && r.datos !== undefined) {
        lsSet('progreso', r.datos);        // caché rápida
        return r.datos;
      }
      // El servidor aún no tiene progreso: si hay uno local (jugado en modo local), se sube.
      var local = lsGet('progreso');
      if (local !== null) guardarProgreso(local);
      return local;
    }).catch(function () {
      estado.modo = 'local';
      return lsGet('progreso');            // fallback sin conexión / modo desarrollo
    });
  }

  function guardarProgreso(datos) {
    if (datos === null || typeof datos !== 'object') {
      return Promise.reject(new TypeError('GameHub.guardarProgreso espera un objeto o arreglo.'));
    }
    lsSet('progreso', datos);              // siempre una copia local
    return peticion('progreso.php', { method: 'POST', cuerpo: { datos: datos } })
      .then(function () {
        estado.modo = 'servidor'; lsDel('progreso_pendiente');
        return { ok: true, origen: 'servidor' };
      }, function (err) {
        estado.modo = 'local';
        if (esReintentable(err)) lsSet('progreso_pendiente', true);
        return { ok: true, origen: 'local', pendiente: esReintentable(err) };
      });
  }

  function guardarPuntaje(puntaje) {
    puntaje = Math.floor(Number(puntaje));
    if (!isFinite(puntaje) || puntaje < 0) {
      return Promise.reject(new RangeError('GameHub.guardarPuntaje espera un número >= 0.'));
    }
    var mejorLocal = Math.max(lsGet('mejor') || 0, puntaje);
    lsSet('mejor', mejorLocal);

    return peticion('puntuacion.php', { method: 'POST', cuerpo: { puntaje: puntaje } })
      .then(function (r) {
        estado.modo = 'servidor';
        return { ok: true, origen: 'servidor', mejor: r.mejor, esRecord: r.es_record };
      }, function (err) {
        estado.modo = 'local';
        if (esReintentable(err)) {
          var cola = lsGet('puntajes_pendientes') || [];
          cola.push(puntaje);
          lsSet('puntajes_pendientes', cola.slice(-MAX_PUNTAJES_PENDIENTES));
        }
        return { ok: true, origen: 'local', mejor: mejorLocal, esRecord: puntaje >= mejorLocal, pendiente: esReintentable(err) };
      });
  }

  function obtenerRanking() {
    return peticion('puntuacion.php').then(function (r) {
      return { ranking: r.ranking, mejor: r.mejor, origen: 'servidor' };
    }, function () {
      var m = lsGet('mejor');
      return { ranking: [], mejor: m === null ? null : m, origen: 'local' };
    });
  }

  global.GameHub = {
    version: VERSION,
    cargarProgreso: cargarProgreso,
    guardarProgreso: guardarProgreso,
    guardarPuntaje: guardarPuntaje,
    obtenerRanking: obtenerRanking,
    get modo() { return estado.modo; },
    get idJuego() { return juego && juego.params.id_juego ? juego.params.id_juego : null; }
  };
})(window);
