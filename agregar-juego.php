<?php
require __DIR__ . "/config.php";
require __DIR__ . "/includes/subida_juego.php";

// Invitados -> login. Solo jugadores y el creador pueden publicar (el admin solo revisa).
$u = requiere_rol("jugador", "creador");

$categorias = TODAS_CATEGORIAS;
$motores = ["HTML5", "Godot Web", "Unity WebGL"];
$v = [
  "titulo" => trim((string) ($_POST["titulo"] ?? "")),
  "descripcion" => trim((string) ($_POST["descripcion"] ?? "")),
  "motor" => in_array($_POST["motor"] ?? "", $motores, true)
    ? $_POST["motor"]
    : "HTML5",
  "categorias" =>
    $_SERVER["REQUEST_METHOD"] === "POST"
      ? (categorias_validar($_POST["categorias"] ?? null)[0] ?:
      [])
      : ["Arcade", "PC"],
];
$error = "";
$limite_php = min(
  subida_bytes_ini((string) ini_get("upload_max_filesize")) ?: PHP_INT_MAX,
  subida_bytes_ini((string) ini_get("post_max_size")) ?: PHP_INT_MAX
);
$limite_zip = min(SUBIDA_MAX_ZIP, $limite_php);

// La página envía el formulario con XMLHttpRequest (para mostrar el progreso) y espera JSON.
// Sin JavaScript, el formulario funciona igual con el envío normal.
$ajax = ($_SERVER["HTTP_X_REQUESTED_WITH"] ?? "") === "XMLHttpRequest";
function responder_ajax(array $d): never
{
  header("Content-Type: application/json; charset=utf-8");
  header("Cache-Control: no-store");
  echo json_encode($d, JSON_UNESCAPED_UNICODE);
  exit();
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {
  if (
    empty($_POST) &&
    empty($_FILES) &&
    (int) ($_SERVER["CONTENT_LENGTH"] ?? 0) > 0
  ) {
    // PHP descarta todo el formulario cuando supera post_max_size
    $error =
      "El archivo es más grande de lo que permite el servidor (" .
      subida_formato_bytes($limite_php) .
      "). Aumenta upload_max_filesize y post_max_size en php.ini.";
  } elseif (!csrf_valido($_POST["csrf"] ?? null)) {
    $error = "Sesión expirada, recarga la página e intenta de nuevo.";
  } else {
    try {
      procesar_subida_juego($u, $_POST, $_FILES, $categorias, $motores);
      $_SESSION["flash"] = [
        "ok",
        "¡Juego enviado! Quedó pendiente de revisión por un administrador.",
      ];
      if ($ajax) {
        responder_ajax(["ok" => true, "redirect" => "perfil.php"]);
      }
      redirigir("perfil.php");
    } catch (SubidaError $ex) {
      $error = $ex->getMessage();
      registrar_auditoria("subida_rechazada", null, null, [
        "motivo" => $error,
        "titulo" => $v["titulo"],
        "motor" => $v["motor"],
      ]);
    }
  }
  if ($ajax && $error !== "") {
    responder_ajax(["ok" => false, "mensaje" => $error]);
  }
}

$titulo = "GameHub - Agregar Juego";
include __DIR__ . "/includes/header.php";
?>
<div class="container py-4 gh-contenedor-lg">

  <div class="mb-4">
    <h1 class="h2 text-info mb-1">Agregar juego</h1>
    <p class="text-secondary mb-0">Sube tu juego y un administrador lo revisará antes de publicarlo.</p>
  </div>

  <div class="alert alert-info d-flex flex-column flex-sm-row align-items-sm-center justify-content-between gap-3"
    role="note">
    <div>
      <strong>Antes de subir tu juego, revisa los requisitos.</strong><br>
      <span class="small">Estructura del ZIP, archivos permitidos, límites de tamaño y cómo preparar tu juego según el
        motor.</span>
    </div>
    <a class="btn btn-info flex-shrink-0" href="docs.php#requisitos" target="_blank" rel="noopener">📖 Ver
      documentación</a>
  </div>

  <div id="aviso" class="alert alert-danger <?= $error ? "" : " d-none" ?>" role="alert">
    <?= e($error) ?>
  </div>

  <form method="post" enctype="multipart/form-data" id="form-juego">
    <?= csrf_input() ?>
    <div class="row g-4">

      <!-- Columna del formulario -->
      <div class="col-lg-7">

        <div class="card border-0 mb-4">
          <div class="card-body p-4">
            <h2 class="h5 mb-4"><span class="badge rounded-pill text-bg-info me-2">1</span>Información</h2>

            <div class="mb-3">
              <div class="d-flex justify-content-between">
                <label class="form-label" for="titulo">Título</label>
                <small class="text-secondary" id="c-titulo">0/100</small>
              </div>
              <input class="form-control" 
                type="text" 
                id="titulo" 
                name="titulo" 
                minlength="3" 
                maxlength="100"
                placeholder="Ej. Atrapa Monedas" 
                value="<?= e($v[" titulo"] ) ?>" 
                required>
            </div>

            <div class="mb-3">
              <div class="d-flex justify-content-between">
                <label class="form-label" for="descripcion">Descripción</label>
                <small class="text-secondary" id="c-desc">0/1000</small>
              </div>
              <textarea class="form-control" 
                id="descripcion" 
                name="descripcion" 
                rows="4" 
                minlength="10"
                maxlength="1000" 
                placeholder="Cuenta de qué trata, cómo se juega y los controles." 
                required>
                <?= e($v["descripcion"]) ?>
              </textarea>
            </div>

            <div class="mb-3">
              <label class="form-label d-block">Motor</label>
              <div class="btn-group w-100" 
                role="group" 
                aria-label="Motor del juego">
                <?php foreach ($motores as $i => $m): ?>
                <input type="radio" 
                  class="btn-check" 
                  name="motor" 
                  id="motor<?= $i ?>" 
                  value="<?= e($m) ?>" 
                  <?=$v["motor"]===$m ? "checked" : "" ?> 
                  required>
                <label class="btn btn-outline-info" for="motor<?= $i ?>">
                  <?= e($m) ?>
                </label>
                <?php endforeach; ?>
              </div>
            </div>

            <fieldset id="grupo-categorias">
              <legend class="form-label fs-6">Categorías <span class="text-secondary">(elige de 1 a <?= MAX_CATEGORIAS ?>)
                </span></legend>
              <div class="small text-secondary mb-1">Género</div>
              <div class="d-flex flex-wrap gap-2 mb-3">
                <?php foreach (CATEGORIAS_JUEGO as $i => $c): ?>
                <input type="checkbox" 
                  class="btn-check" 
                  name="categorias[]" 
                  id="cat-g<?= $i ?>" 
                  value="<?= e($c) ?>" 
                  <?=in_array($c, $v["categorias"], true) ? "checked" : "" ?>>
                <label class="btn btn-sm btn-outline-info" for="cat-g<?= $i ?>">
                  <?= e($c) ?>
                </label>
                <?php endforeach; ?>
              </div>
              <div class="small text-secondary mb-1">Dispositivo</div>
              <div class="d-flex flex-wrap gap-2">
                <?php foreach (PLATAFORMAS_JUEGO as $i => $c): ?>
                <input type="checkbox" 
                  class="btn-check" 
                  name="categorias[]" 
                  id="cat-p<?= $i ?>" 
                  value="<?= e($c) ?>" 
                  <?=in_array($c, $v["categorias"], true) ? "checked" : "" ?>>
                <label class="btn btn-sm btn-outline-info" for="cat-p<?= $i ?>">
                  <?= e($c) ?>
                </label>
                <?php endforeach; ?>
              </div>
              <div class="small text-danger mt-2 d-none" id="cat-error" role="alert">Elige al menos una categoría.</div>
            </fieldset>
          </div>
        </div>

        <div class="card border-0 mb-4">
          <div class="card-body p-4">
            <h2 class="h5 mb-4"><span class="badge rounded-pill text-bg-info me-2">2</span>Archivos</h2>

            <!-- ZIP -->
            <div class="mb-4">
              <div class="form-label">Archivo del juego <span class="text-secondary">(.zip)</span></div>
              <label for="zip" 
                id="dz-zip" 
                tabindex="0"
                class="d-block border border-2 border-secondary rounded-4 p-4 text-center gh-dashed">
                <div id="zip-vacio">
                  <div class="fs-1">📦</div>
                  <div class="fw-medium">Arrastra tu ZIP aquí o <span class="text-info">haz clic para elegirlo</span>
                  </div>
                  <div class="small text-secondary mt-1">Máximo
                    <?= e(subida_formato_bytes($limite_zip)) ?> · debe incluir <code>index.html</code> en la raíz
                  </div>
                </div>
                <div id="zip-lleno" class="d-none">
                  <div class="d-flex align-items-center gap-3 text-start">
                    <div class="fs-1">🗜️</div>
                    <div class="flex-grow-1 text-truncate">
                      <div class="fw-medium text-truncate" id="zip-nombre"></div>
                      <div class="small text-secondary" id="zip-tam"></div>
                    </div>
                    <button type="button" class="btn btn-secondary btn-sm" id="zip-quitar">Quitar</button>
                  </div>
                </div>
              </label>
              <input class="visually-hidden" 
                type="file" 
                id="zip" 
                name="zip"
                accept=".zip,application/zip,application/x-zip-compressed" 
                required data-max="<?= (int) $limite_zip ?>">
              <div class="small text-danger mt-2 d-none" id="zip-error"></div>
            </div>

            <!-- Portada -->
            <div>
              <div class="form-label">Portada <span class="text-secondary">(opcional)</span></div>
              <label for="portada" id="dz-portada" tabindex="0"
                class="d-block border border-2 border-secondary rounded-4 p-3 gh-dashed">
                <div class="d-flex align-items-center gap-3">
                  <div class="ratio gh-ratio-portada gh-ancho-150 flex-shrink-0 rounded-3 overflow-hidden bg-secondary-subtle">
                    <div class="d-flex align-items-center justify-content-center text-secondary small" id="por-ph">
                      300 x 180
                    </div>
                    <img class="object-fit-cover d-none" id="por-img" alt="Vista previa de la portada">
                  </div>
                  <div class="flex-grow-1 text-truncate">
                    <div id="por-vacio">
                      <div class="fw-medium">Arrastra una imagen o <span class="text-info">elige una</span></div>
                      <div class="small text-secondary">JPG, PNG, GIF o WEBP · máx.
                        <?= e(subida_formato_bytes(SUBIDA_MAX_PORTADA)) ?> · 300 × 180 recomendado
                      </div>
                    </div>
                    <div id="por-lleno" class="d-none">
                      <div class="fw-medium text-truncate" id="por-nombre"></div>
                      <div class="small text-secondary mb-2" id="por-tam"></div>
                      <button type="button" class="btn btn-secondary btn-sm" id="por-quitar">Quitar</button>
                    </div>
                  </div>
                </div>
              </label>
              <input class="visually-hidden" 
                type="file" 
                id="portada" 
                name="portada"
                accept="image/jpeg,image/png,image/gif,image/webp" 
                data-max="<?= SUBIDA_MAX_PORTADA ?>">
              <div class="small text-danger mt-2 d-none" id="por-error"></div>
            </div>
          </div>
        </div>

        <!-- Enviar + progreso -->
        <div id="zona-enviar">
          <button class="btn btn-info w-100 fw-medium py-3" type="submit" id="enviar">Enviar a revisión</button>
        </div>
        <div id="zona-progreso" class="card border-0 d-none">
          <div class="card-body p-4">
            <div class="d-flex justify-content-between align-items-center mb-2 gap-3">
              <div class="fw-medium" id="prog-texto">Subiendo…</div>
              <button type="button" class="btn btn-secondary btn-sm flex-shrink-0" id="prog-cancelar">Cancelar</button>
            </div>
            <div class="progress gh-prog-14" 
              role="progressbar" 
              aria-label="Progreso de la subida" 
              aria-valuemin="0"
              aria-valuemax="100" 
              aria-valuenow="0">
              <div class="progress-bar bg-info gh-barra-0" id="prog-barra"></div>
            </div>
            <div class="small text-secondary mt-2" id="prog-detalle">No cierres esta página hasta que termine.</div>
          </div>
        </div>
      </div>

      <!-- Columna de vista previa -->
      <div class="col-lg-5">
        <div class="sticky-top gh-sticky-1">
          <div class="text-secondary small mb-2">Así se verá tu juego en la página principal</div>
          <article class="card h-100 border-0 rounded-4 overflow-hidden text-bg-dark mb-4">
            <div class="ratio gh-ratio-portada">
              <div
                class="d-flex align-items-center justify-content-center bg-secondary-subtle text-secondary fs-2 fw-medium"
                id="pv-ph">300 x 180</div>
              <img class="object-fit-cover d-none" id="pv-img" alt="">
            </div>
            <div class="card-body d-flex flex-column gap-2">
              <h3 class="card-title h5 mb-0" id="pv-titulo">Título de tu juego</h3>
              <p class="card-text text-secondary fw-light mb-0" id="pv-desc">Aquí aparecerá la descripción.</p>
              <div class="d-flex flex-wrap gap-2 align-items-center">
                <span class="badge rounded-pill text-bg-secondary" id="pv-motor">HTML5</span>
                <span class="badge rounded-pill text-bg-secondary" id="pv-cat">Arcade · PC</span>
              </div>
              <span class="btn btn-info w-100 fw-medium disabled" aria-hidden="true">Jugar</span>
            </div>
          </article>

          <div class="card border-0">
            <div class="card-body p-4">
              <h2 class="h6 text-info">Recuerda</h2>
              <ul class="small text-secondary ps-3 mb-3">
                <li><code>index.html</code> en la raíz del ZIP.</li>
                <li>Sin archivos <code>.php</code>, ejecutables ni ocultos.</li>
                <li>Máximo
                  <?= SUBIDA_MAX_ARCHIVOS ?> archivos y
                  <?= e(subida_formato_bytes(SUBIDA_MAX_DESCOMP)) ?> descomprimido.
                </li>
                <li>Tu juego queda <strong>pendiente</strong> hasta que se revise.</li>
                <li>El SDK de GameHub es opcional.</li>
              </ul>
              <a href="docs.php" target="_blank" rel="noopener">Ver la documentación completa →</a>
            </div>
          </div>
        </div>
      </div>

    </div>
  </form>
</div>

<?php $scripts = ["js/agregar-juego.js"];
include __DIR__ . "/includes/footer.php"; ?>
