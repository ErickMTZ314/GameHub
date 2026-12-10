<?php
// Solo ADMIN: aprobar o rechazar un juego (versión sin JavaScript; con JavaScript la página usa PATCH /api/juegos.php/{id}).
require __DIR__ . "/../config.php";
require_once __DIR__ . "/../includes/modelo.php";

$u = usuario_actual();
if (!$u || $u["rol"] !== "admin") {
  http_response_code(403);
  exit("Acceso denegado");
}
if (
  $_SERVER["REQUEST_METHOD"] !== "POST" ||
  !csrf_valido($_POST["csrf"] ?? null)
) {
  http_response_code(400);
  exit("Solicitud inválida");
}

$id = (int) ($_POST["id_juego"] ?? 0);
$decision = $_POST["decision"] ?? "";
$obs = trim($_POST["observaciones"] ?? "");
$nuevo =
  ["aprobar" => "aprobado", "rechazar" => "rechazado"][$decision] ?? null;

if ($id <= 0 || !$nuevo) {
  http_response_code(400);
  exit("Datos inválidos");
}
if ($nuevo === "rechazado" && $obs === "") {
  $_SESSION["flash"] = [
    "error",
    "Escribe una observación para rechazar el juego.",
  ];
  redirigir("../perfil.php");
}

$r = juego_revisar($id, $nuevo, $obs);
$_SESSION["flash"] =
  $r === "ok"
    ? ["ok", "Juego $nuevo correctamente."]
    : ["error", "El juego no existe o ya fue revisado."];
redirigir("../perfil.php");
