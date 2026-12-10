<?php
// Favoritos del usuario con sesión (cada quien solo ve y modifica los suyos).
//   GET    /api/favoritos.php           -> 200 lista | 401
//   POST   /api/favoritos.php           {"id_juego":3} -> 201 | 400 | 401 | 403 | 404 (juego no disponible) | 409 (ya estaba)
//   DELETE /api/favoritos.php/3         -> 204 | 401 | 403 | 404 (no estaba en tus favoritos)
declare(strict_types=1);
require __DIR__ . "/_api.php";

manejar(function () {
  $metodo = metodo_requerido("GET", "POST", "DELETE");
  $u = usuario_api();
  $jugador = obtener_jugador(); // el servidor decide de quién son los favoritos
  $idj = (int) $jugador["id_jugador"];

  if ($metodo === "GET") {
    $st = db()
      ->prepare("SELECT j.id_juego, j.titulo, j.descripcion, j.categoria, j.portada, j.ruta_juego, f.fecha_agregado
                             FROM favoritos f JOIN juegos j ON j.id_juego = f.id_juego
                             WHERE f.id_jugador = ? AND j.estado = 'aprobado' AND j.activo = 1
                             ORDER BY f.fecha_agregado DESC, f.id_favorito DESC");
    $st->execute([$idj]);
    $filas = $st->fetchAll();
    responder(200, [
      "ok" => true,
      "total" => count($filas),
      "favoritos" => $filas,
    ]);
  }

  csrf_api();

  if ($metodo === "POST") {
    $c = leer_json(1024);
    $id = $c["id_juego"] ?? null;
    if (!is_int($id) || $id < 1) {
      responder(400, [
        "ok" => false,
        "mensaje" => '"id_juego" debe ser un entero positivo.',
        "errores" => ["id_juego" => "Requerido"],
      ]);
    }
    $r = favorito_agregar($idj, $id);
    if ($r === "no_existe") {
      responder(404, [
        "ok" => false,
        "mensaje" => "El juego no existe o no está disponible.",
      ]);
    }
    if ($r === "duplicado") {
      responder(409, [
        "ok" => false,
        "mensaje" => "El juego ya está en tus favoritos.",
      ]);
    }
    header("Location: favoritos.php");
    responder(201, ["ok" => true, "favorito" => true, "id_juego" => $id]);
  }

  // DELETE
  $id = id_de_ruta(segmentos_ruta()[0] ?? null);
  if (!favorito_quitar($idj, $id)) {
    responder(404, [
      "ok" => false,
      "mensaje" => "Ese juego no está en tus favoritos.",
    ]);
  }
  sin_contenido();
});
