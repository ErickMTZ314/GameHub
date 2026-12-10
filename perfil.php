<?php
require __DIR__ . "/config.php";
require_once __DIR__ . "/includes/modelo.php";
$u = requiere_login(); // el invitado no tiene perfil: va a login
$pdo = db();
$jugador = obtener_jugador();
$rol = $u["rol"]; // 'jugador' | 'admin' | 'creador'
$etiquetas = [
  "jugador" => "Jugador",
  "admin" => "Administrador",
  "creador" => "Creador de GameHub",
];

$flash = $_SESSION["flash"] ?? null;
unset($_SESSION["flash"]);

if ($rol === "admin") {
  $pendientes = $pdo
    ->query(
      "SELECT j.id_juego, j.titulo, j.descripcion, j.motor, j.categoria, j.ruta_juego, j.fecha_subida, u.nombre_usuario
                               FROM juegos j JOIN usuarios u ON u.id_usuario = j.id_usuario
                               WHERE j.estado = 'pendiente' ORDER BY j.fecha_subida ASC"
    )
    ->fetchAll();
  $cats_pend = categorias_de_juegos(array_column($pendientes, "id_juego"));
} elseif ($rol === "creador") {
  $stats = [
    "Usuarios registrados" => (int) $pdo
      ->query("SELECT COUNT(*) FROM usuarios")
      ->fetchColumn(),
    "Invitados" => (int) $pdo
      ->query("SELECT COUNT(*) FROM jugadores WHERE tipo = 'invitado'")
      ->fetchColumn(),
    "Juegos aprobados" => (int) $pdo
      ->query("SELECT COUNT(*) FROM juegos WHERE estado = 'aprobado'")
      ->fetchColumn(),
    "Juegos pendientes" => (int) $pdo
      ->query("SELECT COUNT(*) FROM juegos WHERE estado = 'pendiente'")
      ->fetchColumn(),
  ];

  // ---- Auditoría: filtros + paginación (solo lectura) ----
  $aud_acciones = [
    "login_ok" => "Inicio de sesión",
    "login_fallido" => "Login fallido",
    "logout" => "Cierre de sesión",
    "registro" => "Registro",
    "juego_subido" => "Juego subido",
    "subida_rechazada" => "Subida rechazada",
    "juego_aprobado" => "Juego aprobado",
    "juego_rechazado" => "Juego rechazado",
    "prueba_conexion" => "Prueba de conexión",
    "prueba_conexion_fallida" => "Conexión fallida",
    "login_bloqueado" => "Login de cuenta bloqueada",
    "usuario_bloqueado" => "Cuenta bloqueada",
    "usuario_desbloqueado" => "Cuenta desbloqueada",
    "juego_editado" => "Juego editado",
    "perfil_editado" => "Perfil editado",
    "juego_baja" => "Juego dado de baja",
  ];
  $aud_clase = [
    "login_ok" => "info",
    "registro" => "info",
    "logout" => "secondary",
    "juego_aprobado" => "success",
    "juego_subido" => "warning",
    "prueba_conexion" => "secondary",
    "login_fallido" => "danger",
    "subida_rechazada" => "danger",
    "juego_rechazado" => "danger",
    "prueba_conexion_fallida" => "danger",
    "login_bloqueado" => "danger",
    "usuario_bloqueado" => "danger",
    "usuario_desbloqueado" => "success",
    "juego_editado" => "info",
    "perfil_editado" => "info",
    "juego_baja" => "warning",
  ];
  $fecha_ok = fn($v) => ($d = DateTime::createFromFormat(
    "Y-m-d",
    (string) $v
  )) && $d->format("Y-m-d") === $v
    ? $v
    : "";
  $f_accion = isset($aud_acciones[$_GET["aud_accion"] ?? ""])
    ? $_GET["aud_accion"]
    : "";
  $f_usuario = mb_substr(trim((string) ($_GET["aud_usuario"] ?? "")), 0, 30);
  $f_desde = $fecha_ok($_GET["aud_desde"] ?? "");
  $f_hasta = $fecha_ok($_GET["aud_hasta"] ?? "");
  $aud_filtros = array_filter([
    "aud_accion" => $f_accion,
    "aud_usuario" => $f_usuario,
    "aud_desde" => $f_desde,
    "aud_hasta" => $f_hasta,
  ]);

  $aud_error = null;
  $aud_filas = [];
  $aud_total = 0;
  $aud_pags = 1;
  $aud_pag = 1;
  $aud_por_pag = 25;
  try {
    $donde = [];
    $par = [];
    if ($f_accion !== "") {
      $donde[] = "a.accion = ?";
      $par[] = $f_accion;
    }
    if ($f_usuario !== "") {
      $donde[] = "u.nombre_usuario LIKE ?";
      $par[] = "%$f_usuario%";
    }
    if ($f_desde !== "") {
      $donde[] = "a.fecha >= ?";
      $par[] = $f_desde . " 00:00:00";
    }
    if ($f_hasta !== "") {
      $donde[] = "a.fecha < ?";
      $par[] = date("Y-m-d", strtotime($f_hasta . " +1 day")) . " 00:00:00";
    }
    $w = $donde ? "WHERE " . implode(" AND ", $donde) : "";

    $st = $pdo->prepare(
      "SELECT COUNT(*) FROM auditoria a LEFT JOIN usuarios u ON u.id_usuario = a.id_usuario $w"
    );
    $st->execute($par);
    $aud_total = (int) $st->fetchColumn();
    $aud_pags = max(1, (int) ceil($aud_total / $aud_por_pag));
    $aud_pag = min(max(1, (int) ($_GET["aud_pag"] ?? 1)), $aud_pags);
    $desplaza = ($aud_pag - 1) * $aud_por_pag;

    $st = $pdo->prepare("SELECT a.*, u.nombre_usuario FROM auditoria a
                             LEFT JOIN usuarios u ON u.id_usuario = a.id_usuario $w
                             ORDER BY a.fecha DESC, a.id_auditoria DESC LIMIT $aud_por_pag OFFSET $desplaza");
    $st->execute($par);
    $aud_filas = $st->fetchAll();
  } catch (Throwable $ex) {
    error_log("GameHub perfil auditoria: " . $ex->getMessage());
    $aud_error =
      "No se pudo leer la tabla de auditoría. ¿Ya importaste sql/auditoria.sql?";
  }
  $aud_url = fn(int $pag) => "?" .
    http_build_query($aud_filtros + ["aud_pag" => $pag]) .
    "#auditoria";
  $aud_detalle = function (?string $json): string {
    if (!$json) {
      return "";
    }
    $d = json_decode($json, true);
    if (!is_array($d)) {
      return "";
    }
    $partes = [];
    foreach ($d as $k => $v) {
      if (is_bool($v)) {
        $v = $v ? "sí" : "no";
      } elseif (is_array($v)) {
        $v = json_encode($v, JSON_UNESCAPED_UNICODE);
      }
      $partes[] = $k . ": " . $v;
    }
    return mb_substr(implode(" · ", $partes), 0, 200);
  };
} else {
  // jugador
  $st = $pdo->prepare(
    "SELECT id_juego, titulo, descripcion, categoria, estado FROM juegos WHERE id_usuario = ? AND activo = 1 ORDER BY fecha_subida DESC"
  );
  $st->execute([$u["id_usuario"]]);
  $misJuegos = $st->fetchAll();
  $cats_mis = categorias_de_juegos(array_column($misJuegos, "id_juego"));
}

// Favoritos (cualquier rol con sesión): solo juegos aprobados y activos
$st = $pdo->prepare("SELECT j.id_juego, j.titulo, j.ruta_juego FROM favoritos f JOIN juegos j ON j.id_juego = f.id_juego
                     WHERE f.id_jugador = ? AND j.estado = 'aprobado' AND j.activo = 1 ORDER BY f.fecha_agregado DESC");
$st->execute([$jugador["id_jugador"]]);
$favoritos = $st->fetchAll();

$titulo = "GameHub - Mi Perfil";
include __DIR__ . "/includes/header.php";
?>
<?php $clase_estado = [
  "aprobado" => "success",
  "pendiente" => "warning",
  "rechazado" => "danger",
]; ?>

<div class="container py-4 gh-contenedor-md" 
  id="gh-perfil" 
  data-rol="<?= e($rol) ?>" 
  data-categorias="<?= e(json_encode(TODAS_CATEGORIAS, JSON_UNESCAPED_UNICODE)) ?>" data-max-categorias="<?= MAX_CATEGORIAS ?>">
    <?php if ($flash): ?>
    <div class="alert alert-<?= $flash[0] === " ok" ? "success" : "danger" ?>" role="alert">
      <?= e($flash[1]) ?>
    </div>
    <?php endif; ?>

    <section class="card gh-panel mb-4">
      <div class="card-body p-4">
        <h2>Información personal</h2>
        <div class="row row-cols-1 row-cols-sm-2 row-cols-md-3 g-3">
          <div class="col gh-dato">
            <small>Nombre de usuario</small>
            <span id="perfil-nombre"><?= e($u["nombre_usuario"]) ?></span>
            <button class="btn btn-secondary btn-sm ms-1" 
              type="button" 
              id="btn-editar-nombre" 
              data-nombre="<?= e($u[" nombre_usuario"] ) ?>">Editar
            </button>
          </div>
          <div class="col gh-dato">
            <small>Correo</small>
            <?= e($u["correo"]) ?>
          </div>
          <div class="col gh-dato">
            <small>Fecha de registro</small>
            <?= e(date("d/m/Y", strtotime($u["fecha_registro"]))) ?>
          </div>
          <div class="col gh-dato">
            <small>Rol</small>
            <span class="badge rounded-pill text-bg-info"><?= e($etiquetas[$rol] ?? $rol) ?></span>
          </div>
        </div>
        <a class="btn btn-danger mt-4" href="logout.php">Cerrar sesión</a>
      </div>
    </section>

    <?php if ($rol === "admin"): ?>
    <section class="card gh-panel mb-4">
      <div class="card-body p-4">
        <h2>Juegos pendientes de revisión (<span id="num-pendientes"><?= count($pendientes) ?></span>)</h2>
        <p class="text-center text-secondary my-4<?= $pendientes? " d-none" : "" ?>" id="sin-pendientes">No hay juegos pendientes.</p>
        <div class="list-group list-group-flush" id="lista-pendientes">
          <?php foreach ($pendientes as $p): ?>
          <form class="list-group-item px-0 py-3" method="post" action="admin/revisar.php" data-revision data-id-juego="<?= (int) $p[" id_juego" ] ?>">
            <?= csrf_input() ?>
            <input type="hidden" name="id_juego" value="<?= (int) $p[" id_juego" ] ?>">
            <strong><?= e($p["titulo"]) ?></strong> · <?= e($p["motor"]) ?> · <?= e(implode(", ", $cats_pend[(int) $p["id_juego"]] ?? [$p["categoria"]])) ?><br>
            <small class="text-secondary">Por <?= e($p["nombre_usuario"]) ?> el
              <?= e(date("d/m/Y", strtotime($p["fecha_subida"]))) ?>
            </small>
            <p class="mt-2 mb-2">
              <?= e($p["descripcion"]) ?>
            </p>
            <a href="<?= e(rtrim($p[" ruta_juego"], "/" ) ) ?>/index.html" target="_blank" rel="noopener">▶ Probar juego</a>
            <textarea class="form-control mt-3" 
              name="observaciones" 
              rows="2" 
              placeholder="Observaciones (obligatorias al rechazar)">
            </textarea>
            <div class="d-flex gap-2 mt-3">
              <button class="btn btn-success" 
                name="decision" 
                value="aprobar" 
                type="submit">Aprobar
              </button>
              <button class="btn btn-danger" 
                name="decision" 
                value="rechazar" 
                type="submit">Rechazar
              </button>
            </div>
          </form>
          <?php endforeach; ?>
        </div>
      </div>
    </section>
    <?php include __DIR__ . "/includes/perfil_gestion.php"; ?>

    <?php elseif ($rol === "creador"): ?>
    <section class="card gh-panel mb-4">
      <div class="card-body p-4">
        <h2>Resumen de la plataforma</h2>
        <div class="row row-cols-2 row-cols-md-4 g-3">
          <?php foreach ($stats as $k => $v): ?>
          <div class="col gh-dato">
            <small><?= e($k) ?></small>
            <strong class="fs-3"><?= $v ?></strong></div>
          <?php endforeach; ?>
        </div>
      </div>
    </section>
    <section class="card gh-panel mb-4">
      <div class="card-body p-4">
        <h2>Herramientas del creador</h2>
        <button class="btn btn-gh" 
          id="btn-probar-bd" 
          type="button">🔌 Probar conexión a la base de datos
        </button>
        <div id="resultado-bd" 
          class="gh-pre">
        </div>
      </div>
    </section>
    <?php include __DIR__ . "/includes/perfil_gestion.php"; ?>

    <section class="card gh-panel mb-4" id="auditoria">
      <div class="card-body p-4">
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
          <h2 class="mb-0">Auditoría</h2>
          <span class="text-secondary">
            <?= $aud_total ?> registro
            <?= $aud_total === 1 ? "" : "s" ?>
          </span>
        </div>

        <form class="row g-2 mb-4" 
          method="get" 
          action="perfil.php#auditoria">
          <div class="col-12 col-md-3">
            <select class="form-select" 
              name="aud_accion" 
              aria-label="Acción">
              <option value="">Todas las acciones</option>
              <?php foreach ($aud_acciones as $k => $etq): ?>
              <option value="<?= e($k) ?>" <?=$f_accion===$k ? "selected" : "" ?>>
                <?= e($etq) ?>
              </option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-12 col-md-3">
            <input class="form-control" 
              type="text" 
              name="aud_usuario" 
              maxlength="30"
              placeholder="Usuario"
              value="<?= e($f_usuario) ?>">
          </div>
          <div class="col-6 col-md-2">
            <input class="form-control" 
              type="date" 
              name="aud_desde" 
              value="<?= e($f_desde) ?>" 
              aria-label="Desde">
          </div>
          <div class="col-6 col-md-2">
            <input class="form-control" 
              type="date" 
              name="aud_hasta" 
              value="<?= e($f_hasta) ?>" 
              aria-label="Hasta">
          </div>
          <div class="col-12 col-md-2 d-flex gap-2">
            <button class="btn btn-gh flex-grow-1" 
              type="submit">Filtrar
            </button>
            <?php if ($aud_filtros): ?>
              <a class="btn btn-secondary" 
                href="perfil.php#auditoria"
                title="Limpiar filtros">✕</a>
            <?php endif; ?>
          </div>
        </form>

        <?php if ($aud_error): ?>
        <div class="alert alert-danger mb-0">
          <?= e($aud_error) ?>
        </div>
        <?php elseif (!$aud_filas): ?>
        <p class="text-center text-secondary my-4">No hay registros
          <?= $aud_filtros ? " con esos filtros" : " todavía" ?>.
        </p>
        <?php else: ?>
        <div class="table-responsive">
          <table class="table table-hover align-middle small mb-0 gh-tabla-transparente">
            <thead>
              <tr>
                <th>Fecha</th>
                <th>Usuario</th>
                <th>Acción</th>
                <th>Entidad</th>
                <th>Detalle</th>
                <th>IP</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($aud_filas as $a): ?>
              <tr>
                <td class="text-nowrap">
                  <?= e(date("d/m/Y H:i:s", strtotime($a["fecha"]))) ?>
                </td>
                <td>
                  <?php if ($a["nombre_usuario"]): ?>
                  <?=e($a["nombre_usuario"])
                  if ($a["rol_usuario"]): ?> 
                  <span class="text-secondary">(<?= e($a["rol_usuario"]) ?>)</span>
                  <?php endif;?>
                  <?php else: ?>
                  <span class="text-secondary">— anónimo</span>
                  <?php endif; ?>
                </td>
                <td>
                  <span class="badge rounded-pill text-bg-<?= e($aud_clase[$a[" accion"]] ?? "secondary" ) ?>">
                    <?= e($aud_acciones[$a["accion"]] ?? $a["accion"]) ?>
                  </span>
                </td>
                <td class="text-nowrap">
                  <?= $a["entidad"] ? e($a["entidad"] . ($a["id_entidad"] ? " #" . $a["id_entidad"] : "")): "—" ?>
                </td>
                <td class="text-secondary">
                  <?= e($aud_detalle($a["detalles"])) ?>
                </td>
                <td class="text-nowrap text-secondary">
                  <?= e($a["ip"] ?? "—") ?>
                </td>
              </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>

        <?php if ($aud_pags > 1): ?>
        <nav class="mt-3" aria-label="Paginación de auditoría">
          <ul class="pagination pagination-sm justify-content-center flex-wrap mb-0">
            <li class="page-item <?= $aud_pag <= 1 ? " disabled" : "" ?>">
              <a class="page-link" href="<?= e($aud_url(max(1, $aud_pag - 1))) ?>">«</a>
            </li>
            <?php for ($i = max(1, $aud_pag - 2); $i <= min($aud_pags, $aud_pag + 2); $i++): ?>
            <li class="page-item <?= $i === $aud_pag ? " active" : "" ?>">
              <a class="page-link" href="<?= e($aud_url($i)) ?>">
                <?= $i ?>
              </a>
            </li>
            <?php endfor; ?>
            <li class="page-item <?= $aud_pag >= $aud_pags ? " disabled" : "" ?>">
              <a class="page-link" href="<?= e($aud_url(min($aud_pags, $aud_pag + 1))) ?>">»</a>
            </li>
          </ul>
        </nav>
        <?php endif; ?>
        <?php endif; ?>
      </div>
    </section>

    <?php else: ?>
    <section class="card gh-panel mb-4">
      <div class="card-body p-4">
        <h2>Mis juegos</h2>
        <p class="text-center text-secondary my-4<?= $misJuegos ? " d-none" : "" ?>" id="sin-mis-juegos">Aún no has publicado juegos.</p>
        <div class="list-group list-group-flush" id="lista-mis-juegos">
          <?php foreach ($misJuegos as $g): ?>
          <div class="list-group-item d-flex justify-content-between align-items-center gap-2 px-0 flex-wrap"
            data-juego="<?= (int) $g[" id_juego" ] ?>"
            data-titulo="<?= e($g["titulo"]) ?>" 
            data-descripcion="<?= e($g["descripcion"]) ?>" 
            data-categorias="<?= e(json_encode($cats_mis[(int) $g["id_juego"]] ?? [$g["categoria"]], JSON_UNESCAPED_UNICODE)) ?>">
            <span class="flex-grow-1" data-campo="titulo">
              <?= e($g["titulo"]) ?>
            </span>
            <span class="badge rounded-pill text-bg-<?= $clase_estado[$g[" estado"] ] ?? "secondary" ?>">
              <?= e(ucfirst($g["estado"])) ?>
            </span>
            <span class="d-flex gap-2">
              <button class="btn btn-secondary btn-sm" 
                type="button" 
                data-juego-editar>
                Editar
              </button>
              <button class="btn btn-danger btn-sm" 
                type="button" 
                data-juego-baja>
                Dar de baja
              </button>
            </span>
          </div>
          <?php endforeach; ?>
        </div>
        <a class="btn btn-gh mt-3" href="agregar-juego.php">+ Agregar Juego</a>
      </div>
    </section>
    <?php endif; ?>

    <section class="card gh-panel mb-4" id="favoritos">
      <div class="card-body p-4">
        <h2>Favoritos</h2>
        <p class="text-center text-secondary my-4<?= $favoritos ? " d-none" : "" ?>" id="sin-favoritos">No tienes juegos favoritos.</p>
        <div class="list-group list-group-flush" id="lista-favoritos">
          <?php foreach ($favoritos as $f): ?>
          <div class="list-group-item d-flex justify-content-between align-items-center gap-2 px-0" 
            data-favorito="<?= (int) $f[" id_juego" ] ?>">
            <span class="flex-grow-1">
              <?= e($f["titulo"]) ?>
            </span>
            <a class="btn btn-secondary btn-sm" 
              href="<?= e(rtrim($f[" ruta_juego"], "/" ) ) ?>/index.html">Jugar
            </a>
            <button class="btn btn-danger btn-sm" 
              type="button" 
              data-fav-quitar data-titulo="<?= e($f[" titulo"] ) ?>">
              Quitar
            </button>
          </div>
          <?php endforeach; ?>
        </div>
      </div>
    </section>
  </div>
<?php $scripts = ["js/gh-api.js", "js/perfil.js"]; 
include __DIR__ . "/includes/footer.php";?>
