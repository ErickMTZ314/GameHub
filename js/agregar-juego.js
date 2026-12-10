/* Formulario de subida de juegos (agregar-juego.php): vista previa, arrastrar y soltar, progreso y cancelación. */
(function () {
  const $ = (id) => document.getElementById(id);
  const form = $('form-juego');
  const fmt = (b) => b >= 1048576 ? (b / 1048576).toFixed(1) + ' MB' : Math.max(1, Math.round(b / 1024)) + ' KB';

  // ---------- Contadores y vista previa de texto ----------
  const titulo = $('titulo'), desc = $('descripcion');
  const MAX_CAT = 4;
  const cats = () => Array.from(form.querySelectorAll('input[name="categorias[]"]'));
  function sincronizar() {
    $('c-titulo').textContent = titulo.value.length + '/100';
    $('c-desc').textContent = desc.value.length + '/1000';
    $('pv-titulo').textContent = titulo.value.trim() || 'Título de tu juego';
    const d = desc.value.trim();
    $('pv-desc').textContent = d ? (d.length > 140 ? d.slice(0, 140) + '…' : d) : 'Aquí aparecerá la descripción.';
    const m = form.querySelector('input[name=motor]:checked');
    $('pv-motor').textContent = m ? m.value : '';
    const marcadas = cats().filter((c) => c.checked);
    $('pv-cat').textContent = marcadas.map((c) => c.value).join(' · ') || 'Sin categoría';
    cats().forEach((c) => { c.disabled = !c.checked && marcadas.length >= MAX_CAT; });   // máximo 4
    $('cat-error').classList.toggle('d-none', marcadas.length > 0 || !form.dataset.intentado);
  }
  ['input', 'change'].forEach((ev) => form.addEventListener(ev, sincronizar));
  sincronizar();

  // ---------- Zonas de arrastrar y soltar ----------
  function zona(label, input) {
    ['dragenter', 'dragover'].forEach((ev) => label.addEventListener(ev, (e) => {
      e.preventDefault(); label.classList.remove('border-secondary'); label.classList.add('border-info');
    }));
    ['dragleave', 'drop'].forEach((ev) => label.addEventListener(ev, (e) => {
      e.preventDefault(); label.classList.remove('border-info'); label.classList.add('border-secondary');
    }));
    label.addEventListener('drop', (e) => {
      if (e.dataTransfer && e.dataTransfer.files.length) {
        input.files = e.dataTransfer.files;
        input.dispatchEvent(new Event('change', { bubbles: true }));
      }
    });
    label.addEventListener('keydown', (e) => {           // accesible con teclado
      if ((e.key === 'Enter' || e.key === ' ') && e.target === label) { e.preventDefault(); input.click(); }
    });
  }

  function error(idError, input, msg) {
    const el = $(idError);
    input.setCustomValidity(msg || '');
    el.textContent = msg || '';
    el.classList.toggle('d-none', !msg);
  }

  // ---------- ZIP ----------
  const zip = $('zip');
  zona($('dz-zip'), zip);
  function pintarZip() {
    const f = zip.files[0];
    $('zip-vacio').classList.toggle('d-none', !!f);
    $('zip-lleno').classList.toggle('d-none', !f);
    if (!f) { error('zip-error', zip, ''); return; }
    $('zip-nombre').textContent = f.name;
    $('zip-tam').textContent = fmt(f.size);
    if (!/\.zip$/i.test(f.name))            error('zip-error', zip, 'El archivo debe tener extensión .zip.');
    else if (f.size > Number(zip.dataset.max)) error('zip-error', zip, 'El archivo pesa ' + fmt(f.size) + ' y el máximo permitido es ' + fmt(Number(zip.dataset.max)) + '.');
    else                                    error('zip-error', zip, '');
  }
  zip.addEventListener('change', pintarZip);
  $('zip-quitar').addEventListener('click', (e) => { e.preventDefault(); zip.value = ''; pintarZip(); });

  // ---------- Portada ----------
  const por = $('portada');
  let urlActual = null;
  zona($('dz-portada'), por);
  function pintarPortada() {
    if (urlActual) { URL.revokeObjectURL(urlActual); urlActual = null; }
    const f = por.files[0];
    $('por-vacio').classList.toggle('d-none', !!f);
    $('por-lleno').classList.toggle('d-none', !f);
    let ok = !!f;
    if (f) {
      $('por-nombre').textContent = f.name;
      $('por-tam').textContent = fmt(f.size);
      if (!/^image\/(jpeg|png|gif|webp)$/.test(f.type)) { error('por-error', por, 'La portada debe ser JPG, PNG, GIF o WEBP.'); ok = false; }
      else if (f.size > Number(por.dataset.max))        { error('por-error', por, 'La portada pesa ' + fmt(f.size) + ' y el máximo es ' + fmt(Number(por.dataset.max)) + '.'); ok = false; }
      else error('por-error', por, '');
    } else error('por-error', por, '');
    if (ok) urlActual = URL.createObjectURL(f);
    ['por', 'pv'].forEach((p) => {
      $(p + '-img').classList.toggle('d-none', !ok);
      $(p + '-ph').classList.toggle('d-none', ok);
      if (ok) $(p + '-img').src = urlActual; else $(p + '-img').removeAttribute('src');
    });
  }
  por.addEventListener('change', pintarPortada);
  $('por-quitar').addEventListener('click', (e) => { e.preventDefault(); por.value = ''; pintarPortada(); });

  // ---------- Envío con barra de progreso ----------
  const aviso = $('aviso');
  function mostrarError(msg) {
    aviso.textContent = msg; aviso.classList.remove('d-none');
    aviso.scrollIntoView({ behavior: 'smooth', block: 'center' });
  }
  function reiniciar() {
    $('zona-progreso').classList.add('d-none');
    $('zona-enviar').classList.remove('d-none');
    $('enviar').disabled = false;
  }

  form.addEventListener('submit', function (ev) {
    if (!window.XMLHttpRequest || !window.FormData) return;     // navegador antiguo: envío normal
    ev.preventDefault();
    form.dataset.intentado = '1';
    if (!cats().some((c) => c.checked)) {                       // hace falta al menos una categoría
      sincronizar(); $('grupo-categorias').scrollIntoView({ behavior: 'smooth', block: 'center' }); return;
    }
    aviso.classList.add('d-none');

    const barra = $('prog-barra'), texto = $('prog-texto'), detalle = $('prog-detalle');
    barra.className = 'progress-bar bg-info'; barra.style.width = '0%';
    texto.textContent = 'Subiendo… 0%';
    detalle.textContent = 'No cierres esta página hasta que termine.';
    $('enviar').disabled = true;
    $('zona-enviar').classList.add('d-none');
    $('zona-progreso').classList.remove('d-none');

    const xhr = new XMLHttpRequest();
    xhr.open('POST', location.href);
    xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');

    const t0 = Date.now();
    xhr.upload.onprogress = (e) => {
      if (!e.lengthComputable) return;
      const pct = Math.min(100, Math.round(e.loaded / e.total * 100));
      barra.style.width = pct + '%';
      $('prog-barra').parentElement.setAttribute('aria-valuenow', pct);
      const seg = (Date.now() - t0) / 1000;
      const vel = seg > 0.5 ? ' · ' + fmt(e.loaded / seg) + '/s' : '';
      texto.textContent = 'Subiendo… ' + pct + '% (' + fmt(e.loaded) + ' de ' + fmt(e.total) + vel + ')';
    };
    xhr.upload.onload = () => {                                  // el archivo llegó: el servidor lo valida y extrae
      barra.style.width = '100%';
      barra.className = 'progress-bar bg-info progress-bar-striped progress-bar-animated';
      texto.textContent = 'Procesando el juego en el servidor…';
      detalle.textContent = 'Se está validando y descomprimiendo tu ZIP. Puede tardar un poco.';
      $('prog-cancelar').disabled = true;
    };
    xhr.onload = () => {
      let d = null;
      try { d = JSON.parse(xhr.responseText); } catch (e) { /* respuesta no JSON */ }
      $('prog-cancelar').disabled = false;
      if (d && d.ok) {
        texto.textContent = '¡Listo! Redirigiendo…';
        barra.className = 'progress-bar bg-success'; barra.style.width = '100%';
        window.location.href = d.redirect || 'perfil.php';
        return;
      }
      reiniciar();
      mostrarError((d && d.mensaje) || 'El servidor respondió con un error inesperado (' + xhr.status + '). Inténtalo de nuevo.');
    };
    xhr.onerror = () => { $('prog-cancelar').disabled = false; reiniciar(); mostrarError('No se pudo conectar con el servidor. Revisa tu conexión e inténtalo de nuevo.'); };
    xhr.onabort = () => { reiniciar(); mostrarError('Subida cancelada.'); };
    $('prog-cancelar').onclick = () => xhr.abort();

    xhr.send(new FormData(form));
  });
})();
