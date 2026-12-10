<?php
// Cierra la sesión del usuario Y la conexión a la base de datos; vuelve a la pantalla de conexión.
require __DIR__ . "/config.php";
require_once __DIR__ . "/includes/modelo.php";
try {
  if (!empty($_SESSION["conn"]) && usuario_actual()) {
    registrar_auditoria("logout");
  }
} catch (Throwable $ex) {
  /* sin BD: se sigue */
}
$_SESSION = [];
if (ini_get("session.use_cookies")) {
  $p = session_get_cookie_params();
  setcookie(
    session_name(),
    "",
    time() - 3600,
    $p["path"],
    $p["domain"],
    $p["secure"],
    $p["httponly"]
  );
}
session_destroy();
redirigir("conexion.php");
