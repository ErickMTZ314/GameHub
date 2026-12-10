<?php
// Reporte calculado con datos reales (solo admin y creador).
//   GET /api/reportes.php/juegos?estado=aprobado&motor=HTML5&categoria=PC&desde=2026-01-01&hasta=2026-12-31&bajas=si
//   -> 200 { filas: [...], totales: {...} } | 400 (filtro inválido) | 401 | 403
declare(strict_types=1);
require __DIR__ . "/_api.php";

function fecha_valida(string $v): bool
{
  $d = DateTime::createFromFormat("Y-m-d", $v);
  return $d && $d->format("Y-m-d") === $v;
}

manejar(function () {
  metodo_requerido("GET");
  rol_api("admin", "creador");
  if ((segmentos_ruta()[0] ?? "juegos") !== "juegos") {
    responder(404, [
      "ok" => false,
      "mensaje" => "Reporte no encontrado. Usa /juegos.",
    ]);
  }

  $donde = [];
  $par = [];
  $estado = (string) ($_GET["estado"] ?? "");
  if ($estado !== "") {
    if (!in_array($estado, ["pendiente", "aprobado", "rechazado"], true)) {
      responder(400, ["ok" => false, "mensaje" => "Estado inválido."]);
    }
    $donde[] = "j.estado = ?";
    $par[] = $estado;
  }
  $motor = (string) ($_GET["motor"] ?? "");
  if ($motor !== "") {
    if (!in_array($motor, MOTORES_JUEGO, true)) {
      responder(400, ["ok" => false, "mensaje" => "Motor inválido."]);
    }
    $donde[] = "j.motor = ?";
    $par[] = $motor;
  }
  $cat = (string) ($_GET["categoria"] ?? "");
  if ($cat !== "") {
    if (!in_array($cat, TODAS_CATEGORIAS, true)) {
      responder(400, ["ok" => false, "mensaje" => "Categoría inválida."]);
    }
    $donde[] =
      "j.id_juego IN (SELECT id_juego FROM juego_categorias WHERE categoria = ?)";
    $par[] = $cat;
  }
  $desde = (string) ($_GET["desde"] ?? "");
  $hasta = (string) ($_GET["hasta"] ?? "");
  if ($desde !== "") {
    if (!fecha_valida($desde)) {
      responder(400, [
        "ok" => false,
        "mensaje" => 'Fecha "desde" inválida (AAAA-MM-DD).',
      ]);
    }
    $donde[] = "j.fecha_subida >= ?";
    $par[] = $desde . " 00:00:00";
  }
  if ($hasta !== "") {
    if (!fecha_valida($hasta)) {
      responder(400, [
        "ok" => false,
        "mensaje" => 'Fecha "hasta" inválida (AAAA-MM-DD).',
      ]);
    }
    $donde[] = "j.fecha_subida < ?";
    $par[] = date("Y-m-d", strtotime($hasta . " +1 day")) . " 00:00:00";
  }
  if ($desde !== "" && $hasta !== "" && $desde > $hasta) {
    responder(400, [
      "ok" => false,
      "mensaje" => 'La fecha "desde" no puede ser posterior a "hasta".',
    ]);
  }
  if (($_GET["bajas"] ?? "") !== "si") {
    $donde[] = "j.activo = 1";
  }
  $w = $donde ? "WHERE " . implode(" AND ", $donde) : "";

  $st = db()
    ->prepare("SELECT j.id_juego, j.titulo, u.nombre_usuario AS autor, j.motor, j.categoria, j.estado, j.activo, j.fecha_subida,
            (SELECT COUNT(*) FROM favoritos f WHERE f.id_juego = j.id_juego) AS favoritos,
            (SELECT COUNT(*) FROM puntuaciones p WHERE p.id_juego = j.id_juego) AS partidas,
            (SELECT COUNT(DISTINCT p.id_jugador) FROM puntuaciones p WHERE p.id_juego = j.id_juego) AS jugadores,
            (SELECT MAX(p.puntaje) FROM puntuaciones p WHERE p.id_juego = j.id_juego) AS mejor_puntaje,
            (SELECT ROUND(AVG(p.puntaje), 1) FROM puntuaciones p WHERE p.id_juego = j.id_juego) AS promedio
        FROM juegos j JOIN usuarios u ON u.id_usuario = j.id_usuario
        $w ORDER BY partidas DESC, j.fecha_subida DESC LIMIT 200");
  $st->execute($par);

  $datos = $st->fetchAll();
  $cm = categorias_de_juegos(array_column($datos, "id_juego"));
  $filas = [];
  $tot = ["juegos" => 0, "partidas" => 0, "favoritos" => 0];
  foreach ($datos as $f) {
    $fila = [
      "id_juego" => (int) $f["id_juego"],
      "titulo" => $f["titulo"],
      "autor" => $f["autor"],
      "motor" => $f["motor"],
      "categoria" => $f["categoria"],
      "categorias" => $cm[(int) $f["id_juego"]] ?? [$f["categoria"]],
      "estado" => $f["estado"],
      "activo" => (int) $f["activo"] === 1,
      "fecha_subida" => $f["fecha_subida"],
      "favoritos" => (int) $f["favoritos"],
      "partidas" => (int) $f["partidas"],
      "jugadores" => (int) $f["jugadores"],
      "mejor_puntaje" =>
        $f["mejor_puntaje"] === null ? null : (int) $f["mejor_puntaje"],
      "promedio" => $f["promedio"] === null ? null : (float) $f["promedio"],
    ];
    $tot["juegos"]++;
    $tot["partidas"] += $fila["partidas"];
    $tot["favoritos"] += $fila["favoritos"];
    $filas[] = $fila;
  }
  responder(200, ["ok" => true, "totales" => $tot, "filas" => $filas]);
});
