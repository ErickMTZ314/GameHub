<?php
// Utilidades comunes de la API REST de GameHub (no se expone como endpoint: empieza con "_").
//
// REGLA ÚNICA DE CSRF PARA ESCRITURAS
//  - Endpoints con sesión (auth/logout, juegos, favoritos, usuarios, test_conexion): además de la cookie de sesión
//    exigen la cabecera  X-CSRF-Token  (el token lo entrega GET /api/auth.php/me o la etiqueta <meta name="gh-csrf">).
//  - Endpoints del SDK (progreso.php, puntuacion.php) y el login: no llevan token (los llama el juego, o aún no hay
//    sesión); su protección es exigir Content-Type: application/json (un formulario de otro sitio no puede enviarlo).
declare(strict_types=1);
require __DIR__ . "/../config.php";
require_once __DIR__ . "/../includes/modelo.php";

header("Content-Type: application/json; charset=utf-8");
header("Cache-Control: no-store");
header("X-Content-Type-Options: nosniff");

function responder(int $code, array $data): never
{
  http_response_code($code);
  echo json_encode(
    $data,
    JSON_UNESCAPED_UNICODE |
      JSON_UNESCAPED_SLASHES |
      JSON_PARTIAL_OUTPUT_ON_ERROR
  );
  exit();
}

/** Respuesta sin cuerpo (204 No Content). */
function sin_contenido(): never
{
  http_response_code(204);
  exit();
}

/** Segmentos de la ruta después del archivo: /api/juegos.php/5/algo  ->  ['5', 'algo']. También acepta ?id=5. */
function segmentos_ruta(): array
{
  $p = trim((string) ($_SERVER["PATH_INFO"] ?? ""), "/");
  $seg = $p === "" ? [] : explode("/", $p);
  if (!$seg && isset($_GET["id"])) {
    $seg = [(string) $_GET["id"]];
  }
  return $seg;
}

/** Convierte un segmento en id entero positivo, o responde 404. */
function id_de_ruta(?string $seg): int
{
  if ($seg === null || !ctype_digit($seg) || (int) $seg < 1) {
    responder(404, ["ok" => false, "mensaje" => "Recurso no encontrado."]);
  }
  return (int) $seg;
}

/** 401 si no hay sesión (o la cuenta fue bloqueada). Devuelve el usuario. */
function usuario_api(): array
{
  $u = usuario_actual();
  if (!$u) {
    responder(401, ["ok" => false, "mensaje" => "Debes iniciar sesión."]);
  }
  return $u;
}

/** 401 sin sesión, 403 si el rol no está permitido. */
function rol_api(string ...$roles): array
{
  $u = usuario_api();
  if (!in_array($u["rol"], $roles, true)) {
    responder(403, [
      "ok" => false,
      "mensaje" => "No tienes permiso para esta acción.",
    ]);
  }
  return $u;
}

/** Exige la cabecera X-CSRF-Token en escrituras con sesión (403 si falta o no coincide). */
function csrf_api(): void
{
  if (!csrf_valido($_SERVER["HTTP_X_CSRF_TOKEN"] ?? null)) {
    responder(403, [
      "ok" => false,
      "mensaje" => "Token CSRF inválido o ausente.",
    ]);
  }
}

/** Usuario público (sin datos sensibles) para respuestas JSON. */
function usuario_json(array $u): array
{
  return [
    "id_usuario" => (int) $u["id_usuario"],
    "nombre_usuario" => $u["nombre_usuario"],
    "correo" => $u["correo"],
    "rol" => $u["rol"],
  ];
}

/** Página y tamaño de página desde la query string (por_pagina máximo 50). */
function paginacion(int $por_defecto = 12): array
{
  $por = min(50, max(1, (int) ($_GET["por_pagina"] ?? $por_defecto)));
  $pag = max(1, (int) ($_GET["pagina"] ?? 1));
  return [$pag, $por, ($pag - 1) * $por];
}

function metodo_requerido(string ...$permitidos): string
{
  $m = $_SERVER["REQUEST_METHOD"] ?? "GET";
  if (!in_array($m, $permitidos, true)) {
    header("Allow: " . implode(", ", $permitidos));
    responder(405, ["ok" => false, "mensaje" => "Método no permitido."]);
  }
  return $m;
}

/**
 * Lee el cuerpo JSON de un POST.
 * Exigir application/json fuerza un preflight CORS en peticiones de otros orígenes,
 * lo que (sin cabeceras CORS) bloquea CSRF sin necesidad de token en el SDK.
 */
function leer_json(int $max_bytes = 131072): array
{
  $tipo = $_SERVER["CONTENT_TYPE"] ?? "";
  if (stripos($tipo, "application/json") !== 0) {
    responder(415, [
      "ok" => false,
      "mensaje" => "Content-Type debe ser application/json.",
    ]);
  }
  $raw = file_get_contents("php://input", false, null, 0, $max_bytes + 1);
  if ($raw === false || strlen($raw) > $max_bytes) {
    responder(413, ["ok" => false, "mensaje" => "Cuerpo demasiado grande."]);
  }
  $d = json_decode($raw);
  if (!is_object($d)) {
    responder(400, ["ok" => false, "mensaje" => "JSON inválido."]);
  }
  return (array) $d;
}

/**
 * Resuelve el juego a partir de id_juego o de la ruta (games/carpeta/).
 * Solo devuelve juegos APROBADOS y activos (no dados de baja). El id_jugador NUNCA viene del cliente.
 */
function resolver_juego(array $src): int
{
  $pdo = db();
  $id = isset($src["id_juego"]) ? (int) $src["id_juego"] : 0;

  if ($id > 0) {
    $st = $pdo->prepare(
      "SELECT id_juego FROM juegos WHERE id_juego = ? AND estado = 'aprobado' AND activo = 1"
    );
    $st->execute([$id]);
  } else {
    $ruta = trim((string) ($src["ruta"] ?? ""));
    if (
      !preg_match('#^games/[A-Za-z0-9._\-]+/?$#', $ruta) ||
      str_contains($ruta, "..")
    ) {
      responder(400, [
        "ok" => false,
        "mensaje" => "Falta id_juego o ruta válida.",
      ]);
    }
    $ruta = rtrim($ruta, "/");
    $st = $pdo->prepare(
      "SELECT id_juego FROM juegos WHERE ruta_juego IN (?, ?) AND estado = 'aprobado' AND activo = 1"
    );
    $st->execute([$ruta, $ruta . "/"]);
  }
  $juego = $st->fetchColumn();
  if (!$juego) {
    responder(404, [
      "ok" => false,
      "mensaje" => "Juego no encontrado o no aprobado.",
    ]);
  }
  return (int) $juego;
}

/** Envuelve el cuerpo de un endpoint para devolver 500 genérico sin filtrar detalles internos. */
function manejar(callable $fn): void
{
  try {
    $fn();
  } catch (Throwable $ex) {
    error_log("GameHub API: " . $ex->getMessage());
    responder(500, ["ok" => false, "mensaje" => "Error interno del servidor."]);
  }
}
