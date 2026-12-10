<?php
require __DIR__ . "/config.php";
require_once __DIR__ . "/includes/modelo.php";
obtener_jugador(); // crea/actualiza invitado o jugador (cookie token_invitado)

$categorias = array_merge(["Todos"], TODAS_CATEGORIAS);
$cat = $_GET["cat"] ?? "Todos";
if (!in_array($cat, $categorias, true)) {
  $cat = "Todos";
}
$q = trim($_GET["q"] ?? "");

$sql =
  "SELECT id_juego, titulo, descripcion, categoria, portada, ruta_juego FROM juegos WHERE estado = 'aprobado' AND activo = 1";
$params = [];
if ($cat !== "Todos") {
  $sql .=
    " AND id_juego IN (SELECT id_juego FROM juego_categorias WHERE categoria = ?)";
  $params[] = $cat;
}
if ($q !== "") {
  $sql .= " AND titulo LIKE ?";
  $params[] = "%$q%";
}
$sql .= " ORDER BY fecha_subida DESC";
$st = db()->prepare($sql);
$st->execute($params);
$juegos = $st->fetchAll();
$total_juegos = count($juegos); // cambia con la categoría y la búsqueda

// Favoritos del usuario con sesión (la estrella aparece rellena)
$favoritos = [];
if (usuario_actual()) {
  $sf = db()->prepare("SELECT id_juego FROM favoritos WHERE id_jugador = ?");
  $sf->execute([obtener_jugador()["id_jugador"]]);
  $favoritos = array_flip(
    array_map("intval", $sf->fetchAll(PDO::FETCH_COLUMN))
  );
}

$titulo = "GameHub - Inicio";
$mostrar_busqueda = true;
include __DIR__ . "/includes/header.php"; ?>
<div class="container py-4">
    <ul class="nav justify-content-center align-items-center gap-2 mb-4">
      <li class="nav-item" role="status" aria-live="polite" title="Juegos que coinciden con la categoría y la búsqueda">
        <span class="badge rounded-pill text-bg-info fs-6">
          <?= $total_juegos ?>
        </span>
        <span class="text-secondary">
          <?= $total_juegos === 1 ? "juego" : "juegos" ?>
        </span>
      </li>
      <?php foreach ($categorias as $c): ?>
      <li class="nav-item">
        <a class="btn rounded-pill px-4 <?= $c === $cat ? "btn-info" : "btn-dark" ?>"
          href="?cat=<?= urlencode($c)$q !== "" ? "&q=" . urlencode($q) : "" ?>">
          <?= e($c) ?>
        </a>
      </li>
      <?php endforeach; ?>
    </ul>

    <?php if (!$juegos): ?>
    <p class="text-center text-secondary py-5">No se encontraron juegos.</p>
    <?php else: ?>
    <main class="row row-cols-1 row-cols-sm-2 row-cols-lg-3 g-4">
      <?php foreach ($juegos as $j): ?>
      <div class="col">
        <article class="card h-100 border-0 rounded-4 overflow-hidden text-bg-dark">
          <?php $es_fav = isset($favoritos[(int) $j["id_juego"]]); ?>
          <button type="button" 
            class="gh-fav position-absolute top-0 end-0 m-2 z-1<?= $es_fav ? " activo" : "" ?>"
            data-id-juego="<?= (int) $j["id_juego"] ?>" 
            data-titulo="<?= e($j["titulo"]) ?>"
            aria-pressed="<?= $es_fav ? "true" : "false" ?>"
            aria-label="<?= $es_fav ? "Quitar de favoritos" : "Agregar a favoritos" ?>: <?= e($j["titulo"]) ?>"
            title="<?= $es_fav ? "Quitar de favoritos" : "Agregar a favoritos" ?>">
            <?= $es_fav ? "★" : "☆" ?>
          </button>
          <div class="ratio ratio-16x9">
            <?php if ($j["portada"]): ?>
            <img src="<?= e($j["portada"]) ?>" 
              class="object-fit-cover" 
              alt="<?= e($j["titulo"]) ?>">
            <?php else: ?>
            <div class="d-flex align-items-center justify-content-center bg-secondary-subtle text-secondary fs-2 fw-medium">
              300 x 180
            </div>
            <?php endif; ?>
          </div>
          <div class="card-body d-flex flex-column gap-2">
            <h3 class="card-title h5 mb-0">
              <?= e($j["titulo"]) ?>
            </h3>
            <p class="card-text text-secondary fw-light flex-grow-1 mb-0">
              <?= e($j["descripcion"]) ?>
            </p>
            <a class="btn btn-info w-100 fw-medium" 
              href="<?= e(rtrim($j["ruta_juego"], "/")) ?>/index.html">Jugar</a>
          </div>
        </article>
      </div>
      <?php endforeach; ?>
    </main>
    <?php endif; ?>
</div>
<?php $scripts = ["js/gh-api.js", "js/favoritos.js"];
include __DIR__ . "/includes/footer.php"; ?>
