<?php
// POST /api/puntuacion.php {"id_juego":1,"puntaje":1200} -> registra un puntaje del jugador actual (201 Created)
// GET  /api/puntuacion.php?id_juego=1                    -> top 10 + mejor puntaje del jugador actual
declare(strict_types=1);
require __DIR__ . "/_api.php";

const PUNTAJE_MAX = 2147483647; // INT firmado de MySQL

manejar(function () {
  $metodo = metodo_requerido("GET", "POST");
  $pdo = db();

  if ($metodo === "POST") {
    $cuerpo = leer_json();
    $id_juego = resolver_juego($cuerpo);

    $p = $cuerpo["puntaje"] ?? null;
    if (
      !(is_int($p) || is_float($p)) ||
      !is_finite((float) $p) ||
      $p < 0 ||
      $p > PUNTAJE_MAX
    ) {
      responder(400, [
        "ok" => false,
        "mensaje" =>
          '"puntaje" debe ser un número entre 0 y ' . PUNTAJE_MAX . ".",
      ]);
    }
    $puntaje = (int) floor($p);

    $jugador = obtener_jugador();
    $pdo
      ->prepare(
        "INSERT INTO puntuaciones (id_jugador, id_juego, puntaje) VALUES (?, ?, ?)"
      )
      ->execute([$jugador["id_jugador"], $id_juego, $puntaje]);

    $st = $pdo->prepare(
      "SELECT MAX(puntaje) FROM puntuaciones WHERE id_jugador = ? AND id_juego = ?"
    );
    $st->execute([$jugador["id_jugador"], $id_juego]);
    $mejor = (int) $st->fetchColumn();

    responder(201, [
      "ok" => true,
      "puntaje" => $puntaje,
      "mejor" => $mejor,
      "es_record" => $puntaje >= $mejor,
    ]);
  }

  // GET: ranking (mejor puntaje por jugador)
  $id_juego = resolver_juego($_GET);
  $jugador = obtener_jugador();

  $st = $pdo->prepare(
    'SELECT p.id_jugador, COALESCE(u.nombre_usuario, \'Invitado\') AS jugador, MAX(p.puntaje) AS puntaje
         FROM puntuaciones p
         JOIN jugadores j ON j.id_jugador = p.id_jugador
         LEFT JOIN usuarios u ON u.id_usuario = j.id_usuario
         WHERE p.id_juego = ?
         GROUP BY p.id_jugador, u.nombre_usuario
         ORDER BY puntaje DESC, p.id_jugador ASC
         LIMIT 10'
  );
  $st->execute([$id_juego]);
  $ranking = [];
  foreach ($st->fetchAll() as $i => $f) {
    $ranking[] = [
      "posicion" => $i + 1,
      "jugador" => $f["jugador"],
      "puntaje" => (int) $f["puntaje"],
      "tu" => (int) $f["id_jugador"] === (int) $jugador["id_jugador"], // sin exponer ids
    ];
  }

  $st = $pdo->prepare(
    "SELECT MAX(puntaje) FROM puntuaciones WHERE id_jugador = ? AND id_juego = ?"
  );
  $st->execute([$jugador["id_jugador"], $id_juego]);
  $mejor = $st->fetchColumn();

  responder(200, [
    "ok" => true,
    "ranking" => $ranking,
    "mejor" => $mejor === null || $mejor === false ? null : (int) $mejor,
  ]);
});
