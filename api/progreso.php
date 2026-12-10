<?php
// GET  /api/progreso.php?id_juego=1   (o ?ruta=games/juego1/)  -> lee el progreso del jugador actual
// POST /api/progreso.php  {"id_juego":1,"datos":{...}}          -> guarda/actualiza el progreso
declare(strict_types=1);
require __DIR__ . "/_api.php";

const MAX_DATOS_BYTES = 65536; // 64 KB de JSON por juego y jugador

manejar(function () {
  $metodo = metodo_requerido("GET", "POST");
  $pdo = db();

  if ($metodo === "GET") {
    $id_juego = resolver_juego($_GET);
    $jugador = obtener_jugador(); // sesión o cookie token_invitado; actualiza ultima_actividad

    $st = $pdo->prepare(
      "SELECT datos, fecha_actualizacion FROM progreso_juegos WHERE id_jugador = ? AND id_juego = ?"
    );
    $st->execute([$jugador["id_jugador"], $id_juego]);
    $fila = $st->fetch();

    responder(200, [
      "ok" => true,
      "datos" => $fila ? json_decode($fila["datos"]) : null,
      "fecha" => $fila["fecha_actualizacion"] ?? null,
      "tipo" => $jugador["tipo"],
    ]);
  }

  // POST
  $cuerpo = leer_json();
  $id_juego = resolver_juego($cuerpo);
  $datos = $cuerpo["datos"] ?? null;
  if (!is_object($datos) && !is_array($datos)) {
    responder(400, [
      "ok" => false,
      "mensaje" => '"datos" debe ser un objeto o arreglo JSON.',
    ]);
  }
  $json = json_encode($datos, JSON_UNESCAPED_UNICODE);
  if ($json === false || strlen($json) > MAX_DATOS_BYTES) {
    responder(413, [
      "ok" => false,
      "mensaje" => "El progreso excede el tamaño máximo permitido (64 KB).",
    ]);
  }

  $jugador = obtener_jugador();
  // Un solo INSERT ... ON DUPLICATE KEY UPDATE sobre UNIQUE (id_jugador, id_juego): es atómico, así que dos
  // primeros guardados simultáneos (dos pestañas) no chocan; gana el último y nunca hay error por clave duplicada.
  $pdo
    ->prepare(
      'INSERT INTO progreso_juegos (id_jugador, id_juego, datos) VALUES (?, ?, ?)
                   ON DUPLICATE KEY UPDATE datos = VALUES(datos), fecha_actualizacion = NOW()'
    )
    ->execute([$jugador["id_jugador"], $id_juego, $json]);

  responder(200, ["ok" => true, "mensaje" => "Progreso guardado."]);
});
