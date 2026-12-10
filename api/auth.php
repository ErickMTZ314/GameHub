<?php
// Autenticación por REST (sesión con cookie HttpOnly).
//   POST /api/auth.php/login   {"correo":"...","contrasena":"..."}  -> 200 usuario + csrf | 400 | 401 | 403 (cuenta bloqueada)
//   GET  /api/auth.php/me                                           -> 200 usuario + csrf | 401
//   POST /api/auth.php/logout  (cabecera X-CSRF-Token)               -> 204 | 401 | 403
declare(strict_types=1);
require __DIR__ . "/_api.php";

manejar(function () {
  $ruta = segmentos_ruta()[0] ?? "";

  if ($ruta === "login") {
    metodo_requerido("POST");
    $c = leer_json(4096);
    $correo = trim((string) ($c["correo"] ?? ""));
    $pass = (string) ($c["contrasena"] ?? "");

    $errores = [];
    if ($correo === "") {
      $errores["correo"] = "Escribe tu correo.";
    } elseif (!filter_var($correo, FILTER_VALIDATE_EMAIL)) {
      $errores["correo"] = "Correo electrónico no válido.";
    }
    if ($pass === "") {
      $errores["contrasena"] = "Escribe tu contraseña.";
    }
    if ($errores) {
      responder(400, [
        "ok" => false,
        "mensaje" => "Revisa los campos.",
        "errores" => $errores,
      ]);
    }

    $r = intentar_login($correo, $pass);
    if ($r["estado"] === "credenciales") {
      responder(401, [
        "ok" => false,
        "mensaje" => "Correo o contraseña incorrectos.",
      ]);
    }
    if ($r["estado"] === "bloqueado") {
      responder(403, [
        "ok" => false,
        "mensaje" =>
          "Tu cuenta está bloqueada." .
          ($r["motivo"] ? " Motivo: " . $r["motivo"] : ""),
      ]);
    }
    responder(200, [
      "ok" => true,
      "usuario" => usuario_json(usuario_actual()),
      "csrf" => csrf_token(),
    ]);
  }

  if ($ruta === "me") {
    metodo_requerido("GET");
    responder(200, [
      "ok" => true,
      "usuario" => usuario_json(usuario_api()),
      "csrf" => csrf_token(),
    ]);
  }

  if ($ruta === "logout") {
    metodo_requerido("POST");
    usuario_api();
    csrf_api();
    registrar_auditoria("logout");
    $_SESSION = [];
    if (ini_get("session.use_cookies")) {
      $p = session_get_cookie_params();
      setcookie(session_name(), "", [
        "expires" => time() - 3600,
        "path" => $p["path"],
        "httponly" => true,
        "samesite" => "Lax",
        "secure" => (bool) $p["secure"],
      ]);
    }
    session_destroy();
    sin_contenido();
  }

  responder(404, [
    "ok" => false,
    "mensaje" => "Ruta no encontrada. Usa /login, /me o /logout.",
  ]);
});
