<?php
// Datos del perfil de la cuenta con sesión (por ahora solo el nombre de usuario).
//   GET   /api/perfil.php                                   -> 200 usuario | 401
//   PATCH /api/perfil.php {"nombre_usuario":"nuevo_nombre"} -> 200 | 400 | 401 | 403 (CSRF) | 409 (nombre en uso) | 422 (formato)
declare(strict_types=1);
require __DIR__ . "/_api.php";

manejar(function () {
  $metodo = metodo_requerido("GET", "PATCH");
  $u = usuario_api();
  if ($metodo === "GET") {
    responder(200, ["ok" => true, "usuario" => usuario_json($u)]);
  }

  csrf_api();
  $c = leer_json(1024);
  if (
    !array_key_exists("nombre_usuario", $c) ||
    !is_string($c["nombre_usuario"])
  ) {
    responder(400, [
      "ok" => false,
      "mensaje" => 'Envía "nombre_usuario".',
      "errores" => ["nombre_usuario" => "Requerido"],
    ]);
  }
  $nombre = trim($c["nombre_usuario"]);
  if (!preg_match('/^[\w.\-]{3,30}$/u', $nombre)) {
    responder(422, [
      "ok" => false,
      "mensaje" => "Revisa el nombre.",
      "errores" => [
        "nombre_usuario" => "De 3 a 30 caracteres (letras, números, . _ -).",
      ],
    ]);
  }

  $r = usuario_cambiar_nombre($u, $nombre);
  if ($r === "duplicado") {
    responder(409, [
      "ok" => false,
      "mensaje" => "Ese nombre de usuario ya está en uso.",
      "errores" => ["nombre_usuario" => "Ese nombre ya está en uso."],
    ]);
  }
  responder(200, [
    "ok" => true,
    "mensaje" => $r === "ok" ? "Nombre actualizado." : "No hubo cambios.",
    "usuario" => usuario_json(usuario_actual()),
  ]);
});
