<?php
// Recurso JUEGOS.
//   GET    /api/juegos.php?cat=Arcade&q=mina&pagina=1     -> 200 catálogo público (aprobados y activos)
//   GET    /api/juegos.php?mios=1                          -> 200 mis juegos, todos los estados (requiere sesión)
//   GET    /api/juegos.php?estado=pendiente                -> 200 filtro por estado (solo admin/creador)
//   GET    /api/juegos.php/5                               -> 200 | 404 (inexistente o privado de otra cuenta)
//   POST   /api/juegos.php  (multipart: titulo, descripcion, motor, categorias[], zip, portada) -> 201 | 401 | 403 | 409 | 413 | 422
//   PATCH  /api/juegos.php/5 {"titulo","descripcion","categorias":["Arcade","PC"]}   -> 200 edición (dueño, admin o creador)
//   PATCH  /api/juegos.php/5 {"estado":"aprobado"|"rechazado","observaciones":"..."} -> 200 revisión (solo admin) | 409 si ya no está pendiente
//   DELETE /api/juegos.php/5                               -> 204 baja lógica (dueño, admin o creador) | 409 si ya estaba dado de baja
declare(strict_types=1);
require __DIR__ . "/_api.php";
require __DIR__ . "/../includes/subida_juego.php";

function juego_json(
  array $j,
  bool $favorito = false,
  ?array $cats = null
): array {
  $cats ??= categorias_de_juegos([(int) $j["id_juego"]])[
    (int) $j["id_juego"]
  ] ?? [$j["categoria"]];
  return [
    "id_juego" => (int) $j["id_juego"],
    "titulo" => $j["titulo"],
    "descripcion" => $j["descripcion"],
    "motor" => $j["motor"],
    "categoria" => $j["categoria"],
    "categorias" => $cats,
    "portada" => $j["portada"],
    "ruta_juego" => $j["ruta_juego"],
    "estado" => $j["estado"],
    "autor" => $j["autor"] ?? null,
    "fecha_subida" => $j["fecha_subida"],
    "favorito" => $favorito,
  ];
}

manejar(function () {
  $metodo = metodo_requerido("GET", "POST", "PATCH", "DELETE");
  $pdo = db();
  $seg = segmentos_ruta();

  // ---------- GET ----------
  if ($metodo === "GET") {
    $actor = usuario_actual();

    if ($seg) {
      // detalle
      $id = id_de_ruta($seg[0]);
      $j = juego_visible_para($id, $actor);
      if (!$j) {
        responder(404, ["ok" => false, "mensaje" => "Juego no encontrado."]);
      }
      responder(200, ["ok" => true, "juego" => juego_json($j)]);
    }

    $donde = ["j.activo = 1"];
    $par = [];
    if (($_GET["mios"] ?? "") === "1") {
      $a = usuario_api();
      $donde[] = "j.id_usuario = ?";
      $par[] = $a["id_usuario"];
    } elseif (($_GET["estado"] ?? "") !== "") {
      rol_api("admin", "creador");
      $est = (string) $_GET["estado"];
      if (!in_array($est, ["pendiente", "aprobado", "rechazado"], true)) {
        responder(400, ["ok" => false, "mensaje" => "Estado inválido."]);
      }
      $donde[] = "j.estado = ?";
      $par[] = $est;
    } else {
      $donde[] = "j.estado = 'aprobado'";
    }
    $cat = (string) ($_GET["cat"] ?? "");
    if ($cat !== "" && $cat !== "Todos") {
      if (!in_array($cat, TODAS_CATEGORIAS, true)) {
        responder(400, ["ok" => false, "mensaje" => "Categoría inválida."]);
      }
      $donde[] =
        "j.id_juego IN (SELECT id_juego FROM juego_categorias WHERE categoria = ?)";
      $par[] = $cat;
    }
    $q = mb_substr(trim((string) ($_GET["q"] ?? "")), 0, 100);
    if ($q !== "") {
      $donde[] = "j.titulo LIKE ?";
      $par[] = "%$q%";
    }
    $w = "WHERE " . implode(" AND ", $donde);

    [$pag, $por, $desp] = paginacion(12);
    $st = $pdo->prepare("SELECT COUNT(*) FROM juegos j $w");
    $st->execute($par);
    $total = (int) $st->fetchColumn();

    $st = $pdo->prepare("SELECT j.*, u.nombre_usuario AS autor FROM juegos j JOIN usuarios u ON u.id_usuario = j.id_usuario
                             $w ORDER BY j.fecha_subida DESC, j.id_juego DESC LIMIT $por OFFSET $desp");
    $st->execute($par);
    $filas = $st->fetchAll();

    $favs = [];
    if ($actor) {
      $f = $pdo->prepare("SELECT id_juego FROM favoritos WHERE id_jugador = ?");
      $f->execute([obtener_jugador()["id_jugador"]]);
      $favs = array_flip(array_map("intval", $f->fetchAll(PDO::FETCH_COLUMN)));
    }
    $cm = categorias_de_juegos(array_column($filas, "id_juego"));
    responder(200, [
      "ok" => true,
      "total" => $total,
      "pagina" => $pag,
      "por_pagina" => $por,
      "juegos" => array_map(
        fn($j) => juego_json(
          $j,
          isset($favs[(int) $j["id_juego"]]),
          $cm[(int) $j["id_juego"]] ?? []
        ),
        $filas
      ),
    ]);
  }

  // ---------- Escrituras: sesión + token CSRF ----------
  $actor = usuario_api();
  csrf_api();

  // ---------- POST (alta con ZIP) ----------
  if ($metodo === "POST") {
    rol_api("jugador", "creador");
    if (
      empty($_POST) &&
      empty($_FILES) &&
      (int) ($_SERVER["CONTENT_LENGTH"] ?? 0) > 0
    ) {
      responder(413, [
        "ok" => false,
        "mensaje" =>
          "El archivo supera el límite del servidor (post_max_size / upload_max_filesize).",
      ]);
    }
    try {
      $id = procesar_subida_juego(
        $actor,
        $_POST,
        $_FILES,
        TODAS_CATEGORIAS,
        MOTORES_JUEGO
      );
    } catch (SubidaLimiteError $ex) {
      registrar_auditoria("subida_rechazada", null, null, [
        "motivo" => $ex->getMessage(),
      ]);
      responder(409, ["ok" => false, "mensaje" => $ex->getMessage()]);
    } catch (SubidaError $ex) {
      registrar_auditoria("subida_rechazada", null, null, [
        "motivo" => $ex->getMessage(),
      ]);
      responder(422, ["ok" => false, "mensaje" => $ex->getMessage()]);
    }
    header("Location: juegos.php/" . $id);
    responder(201, [
      "ok" => true,
      "id_juego" => $id,
      "estado" => "pendiente",
      "mensaje" => "Juego enviado. Quedó pendiente de revisión.",
    ]);
  }

  // ---------- PATCH / DELETE sobre un juego ----------
  $id = id_de_ruta($seg[0] ?? null);
  $j = juego_visible_para($id, $actor);
  if (!$j || (int) $j["activo"] !== 1) {
    responder(404, ["ok" => false, "mensaje" => "Juego no encontrado."]);
  }

  if ($metodo === "DELETE") {
    if (!actor_puede_gestionar_juego($actor, $j)) {
      responder(403, [
        "ok" => false,
        "mensaje" =>
          "Solo el dueño del juego, un administrador o el creador pueden darlo de baja.",
      ]);
    }
    if (juego_dar_baja($id) === "ya_baja") {
      responder(409, [
        "ok" => false,
        "mensaje" => "El juego ya estaba dado de baja.",
      ]);
    }
    sin_contenido();
  }

  // PATCH
  $c = leer_json(8192);
  $revision = array_key_exists("estado", $c);
  $edicion = array_intersect_key($c, [
    "titulo" => 1,
    "descripcion" => 1,
    "categorias" => 1,
  ]);
  if ($revision && $edicion) {
    responder(400, [
      "ok" => false,
      "mensaje" =>
        "No mezcles revisión (estado) y edición en la misma petición.",
    ]);
  }

  if ($revision) {
    if ($actor["rol"] !== "admin") {
      responder(403, [
        "ok" => false,
        "mensaje" => "Solo un administrador puede aprobar o rechazar juegos.",
      ]);
    }
    $nuevo = $c["estado"];
    if (!in_array($nuevo, ["aprobado", "rechazado"], true)) {
      responder(400, [
        "ok" => false,
        "mensaje" => '"estado" debe ser "aprobado" o "rechazado".',
        "errores" => ["estado" => "Valor inválido"],
      ]);
    }
    $obs = trim((string) ($c["observaciones"] ?? ""));
    if ($nuevo === "rechazado" && $obs === "") {
      responder(400, [
        "ok" => false,
        "mensaje" => "Escribe una observación para rechazar el juego.",
        "errores" => ["observaciones" => "Obligatoria al rechazar"],
      ]);
    }
    $r = juego_revisar($id, $nuevo, mb_substr($obs, 0, 1000));
    if ($r === "no_existe") {
      responder(404, ["ok" => false, "mensaje" => "Juego no encontrado."]);
    }
    if ($r === "ya_revisado") {
      responder(409, [
        "ok" => false,
        "mensaje" => "El juego ya fue revisado por otro administrador.",
      ]);
    }
    responder(200, [
      "ok" => true,
      "mensaje" => "Juego $nuevo correctamente.",
      "id_juego" => $id,
      "estado" => $nuevo,
    ]);
  }

  if (!actor_puede_gestionar_juego($actor, $j)) {
    responder(403, [
      "ok" => false,
      "mensaje" =>
        "Solo el dueño del juego, un administrador o el creador pueden editarlo.",
    ]);
  }
  if (!$edicion) {
    responder(400, [
      "ok" => false,
      "mensaje" => "Envía al menos un campo: titulo, descripcion o categorias.",
    ]);
  }

  $errores = [];
  $nuevos = [];
  if (array_key_exists("titulo", $edicion)) {
    $t = trim((string) $edicion["titulo"]);
    if (mb_strlen($t) < 3 || mb_strlen($t) > 100) {
      $errores["titulo"] = "Entre 3 y 100 caracteres.";
    } else {
      $nuevos["titulo"] = $t;
    }
  }
  if (array_key_exists("descripcion", $edicion)) {
    $d = trim((string) $edicion["descripcion"]);
    if (mb_strlen($d) < 10 || mb_strlen($d) > 1000) {
      $errores["descripcion"] = "Entre 10 y 1000 caracteres.";
    } else {
      $nuevos["descripcion"] = $d;
    }
  }
  $cats_nuevas = null;
  if (array_key_exists("categorias", $edicion)) {
    [$lista, $err_cat] = categorias_validar($edicion["categorias"]);
    if ($err_cat !== null) {
      $errores["categorias"] = $err_cat;
    } else {
      $cats_nuevas = $lista;
    }
  }
  if ($errores) {
    responder(422, [
      "ok" => false,
      "mensaje" => "Revisa los campos.",
      "errores" => $errores,
    ]);
  }

  $pdo->beginTransaction();
  if ($nuevos) {
    $sets = implode(", ", array_map(fn($k) => "$k = ?", array_keys($nuevos)));
    $pdo
      ->prepare("UPDATE juegos SET $sets WHERE id_juego = ? AND activo = 1")
      ->execute([...array_values($nuevos), $id]);
  }
  if ($cats_nuevas !== null) {
    juego_guardar_categorias($id, $cats_nuevas);
  }
  registrar_auditoria("juego_editado", "juego", $id, [
    "campos" => array_merge(
      array_keys($nuevos),
      $cats_nuevas !== null ? ["categorias"] : []
    ),
  ]);
  $pdo->commit();

  $j = juego_visible_para($id, $actor);
  responder(200, [
    "ok" => true,
    "mensaje" => "Juego actualizado.",
    "juego" => juego_json($j),
  ]);
});
