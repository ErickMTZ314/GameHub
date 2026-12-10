<?php
// Gestión de cuentas (solo admin y creador). Jerarquía: creador > admin > jugador; nadie se bloquea a sí mismo.
//   GET   /api/usuarios.php?q=ana&rol=jugador&estado=bloqueado&pagina=1   -> 200 lista paginada | 401 | 403
//   PATCH /api/usuarios.php/7   {"bloqueado":true,"motivo":"Subió contenido ofensivo"}  -> 200 | 400 | 401 | 403 | 404 | 409
//   PATCH /api/usuarios.php/7   {"bloqueado":false}                                    -> 200 (desbloquear)
declare(strict_types=1);
require __DIR__ . "/_api.php";

manejar(function () {
  $metodo = metodo_requerido("GET", "PATCH");
  $actor = rol_api("admin", "creador");
  $pdo = db();

  if ($metodo === "GET") {
    $donde = [];
    $par = [];
    $q = mb_substr(trim((string) ($_GET["q"] ?? "")), 0, 60);
    if ($q !== "") {
      $donde[] = "(nombre_usuario LIKE ? OR correo LIKE ?)";
      $par[] = "%$q%";
      $par[] = "%$q%";
    }
    $rol = (string) ($_GET["rol"] ?? "");
    if (isset(RANGO_ROL[$rol])) {
      $donde[] = "rol = ?";
      $par[] = $rol;
    }
    $estado = (string) ($_GET["estado"] ?? "");
    if ($estado === "bloqueado") {
      $donde[] = "bloqueado = 1";
    } elseif ($estado === "activo") {
      $donde[] = "bloqueado = 0";
    }
    $w = $donde ? "WHERE " . implode(" AND ", $donde) : "";

    [$pag, $por, $desp] = paginacion(10);
    $st = $pdo->prepare("SELECT COUNT(*) FROM usuarios $w");
    $st->execute($par);
    $total = (int) $st->fetchColumn();

    $st = $pdo->prepare("SELECT id_usuario, nombre_usuario, correo, rol, fecha_registro, bloqueado, motivo_bloqueo, fecha_bloqueo
                             FROM usuarios $w ORDER BY bloqueado DESC, fecha_registro DESC, id_usuario DESC LIMIT $por OFFSET $desp");
    $st->execute($par);
    $filas = [];
    foreach ($st->fetchAll() as $f) {
      $filas[] = [
        "id_usuario" => (int) $f["id_usuario"],
        "nombre_usuario" => $f["nombre_usuario"],
        "correo" => $f["correo"],
        "rol" => $f["rol"],
        "fecha_registro" => $f["fecha_registro"],
        "bloqueado" => (int) $f["bloqueado"] === 1,
        "motivo_bloqueo" => $f["motivo_bloqueo"],
        "fecha_bloqueo" => $f["fecha_bloqueo"],
        "puede_bloquear" => puede_bloquear($actor, $f), // la interfaz solo muestra el botón si es posible
      ];
    }
    responder(200, [
      "ok" => true,
      "total" => $total,
      "pagina" => $pag,
      "por_pagina" => $por,
      "usuarios" => $filas,
    ]);
  }

  // PATCH
  csrf_api();
  $id = id_de_ruta(segmentos_ruta()[0] ?? null);
  $c = leer_json(4096);
  if (!array_key_exists("bloqueado", $c) || !is_bool($c["bloqueado"])) {
    responder(400, [
      "ok" => false,
      "mensaje" => '"bloqueado" debe ser true o false.',
      "errores" => ["bloqueado" => "Requerido"],
    ]);
  }
  $bloquear = $c["bloqueado"];
  $motivo = trim((string) ($c["motivo"] ?? ""));
  if ($bloquear && (mb_strlen($motivo) < 3 || mb_strlen($motivo) > 255)) {
    responder(400, [
      "ok" => false,
      "mensaje" => "Escribe el motivo del bloqueo (3 a 255 caracteres).",
      "errores" => ["motivo" => "Entre 3 y 255 caracteres"],
    ]);
  }

  $r = usuario_cambiar_bloqueo($actor, $id, $bloquear, $motivo);
  if ($r === "no_existe") {
    responder(404, ["ok" => false, "mensaje" => "La cuenta no existe."]);
  }
  if ($r === "prohibido") {
    responder(403, [
      "ok" => false,
      "mensaje" =>
        "No puedes cambiar el bloqueo de esa cuenta (tu propia cuenta o un rol igual o superior).",
    ]);
  }
  if ($r === "sin_cambio") {
    responder(409, [
      "ok" => false,
      "mensaje" => $bloquear
        ? "La cuenta ya estaba bloqueada."
        : "La cuenta no estaba bloqueada.",
    ]);
  }
  responder(200, [
    "ok" => true,
    "mensaje" => $bloquear ? "Cuenta bloqueada." : "Cuenta desbloqueada.",
    "id_usuario" => $id,
    "bloqueado" => $bloquear,
  ]);
});
