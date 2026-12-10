<?php
declare(strict_types=1);

// CONFIGURACIÓN (ajusta a tu servidor)
const DB_HOST = "127.0.0.1"; //127.0.0.1 o localhost para servidor local
const DB_PORT = "3306"; //puerto donde tengas la base
const DB_NAME = "gamehub"; //nombre de la base
const DB_USER = "gamehub";
const DB_PASS = "TuClaveSegura"; 
const REQUIERE_CONEXION = false; // true = pide pantalla de conexión | false = entra directo
const CONEXION_POR_ROL = true; // true = al iniciar sesión, la base se usa con el usuario de MariaDB que corresponde al rol
// Usuario de MariaDB para cada rol de GameHub (se crean con sql/usuarios_bd.sql). Visitantes y jugadores usan DB_USER.
const BD_POR_ROL = [
  "jugador" => ["gamehub", "TuClaveSegura"], // consultar, registrar, modificar y borrar sus datos
  "admin" => ["gamehub_editor", "ClaveEditor1"], // consultar, registrar y modificar (borra solo favoritos y categorías)
  "creador" => ["gamehub_admin", "ClaveAdmin1"], // todos los privilegios sobre la base gamehub
];

// ---------- Sesión: dura 30 días de inactividad (se renueva con cada visita) ----------
const SESION_DURACION = 60 * 60 * 24 * 30;
$es_https =
  (!empty($_SERVER["HTTPS"]) && $_SERVER["HTTPS"] !== "off") ||
  (int) ($_SERVER["SERVER_PORT"] ?? 0) === 443;
ini_set("session.gc_maxlifetime", (string) SESION_DURACION);
session_set_cookie_params([
  "lifetime" => SESION_DURACION,
  "path" => "/",
  "httponly" => true,
  "samesite" => "Lax",
  "secure" => $es_https, // la cookie solo viaja por HTTPS cuando el sitio usa HTTPS
]);
session_start();
if (!empty($_SESSION["id_usuario"])) {
  if (time() - (int) ($_SESSION["ultimo_acceso"] ?? time()) > SESION_DURACION) {
    session_unset(); // pasó más de un mes sin entrar: la sesión caduca
  } else {
    $_SESSION["ultimo_acceso"] = time();
    setcookie(session_name(), session_id(), [
      // renueva la caducidad de la cookie
      "expires" => time() + SESION_DURACION,
      "path" => "/",
      "httponly" => true,
      "samesite" => "Lax",
      "secure" => $es_https,
    ]);
  }
}

// ---------- Conexión a la base de datos ----------
// Los datos de la conexión elegida en conexion.php viven solo en la sesión del servidor (nunca se muestran de vuelta).
function conexion_datos(): array
{
  if (!empty($_SESSION["conn"])) {
    return $_SESSION["conn"];
  } // elegida a mano en conexion.php
  $base = [
    "host" => DB_HOST,
    "port" => DB_PORT,
    "db" => DB_NAME,
    "user" => DB_USER,
    "pass" => DB_PASS,
  ];
  $rol = (string) ($_SESSION["rol_bd"] ?? ""); // la fija el inicio de sesión (modelo.php)
  if (CONEXION_POR_ROL && isset(BD_POR_ROL[$rol])) {
    return ["user" => BD_POR_ROL[$rol][0], "pass" => BD_POR_ROL[$rol][1]] +
      $base;
  }
  return $base;
}
/** Devuelve un mensaje de error si los datos no son válidos, o null si están bien. */
function conexion_validar(array $c): ?string
{
  if (
    $c["host"] === "" ||
    !preg_match('/^[A-Za-z0-9._-]{1,100}$/', $c["host"])
  ) {
    return "Servidor no válido (solo letras, números, punto y guion).";
  }
  if (
    !ctype_digit($c["port"]) ||
    (int) $c["port"] < 1 ||
    (int) $c["port"] > 65535
  ) {
    return "Puerto no válido (1 a 65535).";
  }
  if ($c["db"] === "" || !preg_match('/^[A-Za-z0-9_$]{1,64}$/', $c["db"])) {
    return "Nombre de base de datos no válido.";
  }
  if ($c["user"] === "" || strlen($c["user"]) > 80) {
    return "Escribe el usuario.";
  }
  if (strtolower($c["user"]) === "root") {
    return "Por seguridad no se permite conectarse con el usuario root. Usa otro usuario.";
  }
  return null;
}
function conexion_abrir(array $c): PDO
{
  return new PDO(
    "mysql:host=" .
      $c["host"] .
      ";port=" .
      $c["port"] .
      ";dbname=" .
      $c["db"] .
      ";charset=utf8mb4",
    $c["user"],
    $c["pass"],
    [
      PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
      PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
      PDO::ATTR_EMULATE_PREPARES => false,
      PDO::ATTR_TIMEOUT => 5,
    ]
  );
}
/** Traduce una excepción de conexión a un mensaje claro (sin revelar contraseñas). */
function conexion_mensaje_error(Throwable $ex): string
{
  error_log("GameHub conexión: " . $ex->getMessage());
  return match ((int) $ex->getCode()) {
    1045 => "Usuario o contraseña incorrectos.",
    1049 => "La base de datos no existe.",
    1044 => "El usuario no tiene permisos sobre esa base de datos.",
    2002,
    2006
      => "No se pudo llegar al servidor. Revisa servidor y puerto, y que MariaDB esté encendido.",
    default => "No se pudo conectar a la base de datos.",
  };
}
function db(): PDO
{
  static $pdo = null;
  if ($pdo === null) {
    $c = conexion_datos();
    if ($err = conexion_validar($c)) {
      throw new RuntimeException($err);
    }
    $pdo = conexion_abrir($c);
  }
  return $pdo;
}

// Sin conexión elegida en esta sesión: solo se puede ver conexion.php (las demás páginas redirigen; la API responde 401).
if (
  REQUIERE_CONEXION &&
  PHP_SAPI !== "cli" &&
  empty($_SESSION["conn"]) &&
  !in_array(
    basename($_SERVER["SCRIPT_NAME"] ?? ""),
    ["conexion.php", "desconectar.php"],
    true
  )
) {
  if (str_contains($_SERVER["SCRIPT_NAME"] ?? "", "/api/")) {
    http_response_code(401);
    header("Content-Type: application/json; charset=utf-8");
    echo json_encode([
      "error" => "Sin conexión a la base de datos. Entra a conexion.php.",
    ]);
    exit();
  }
  header("Location: conexion.php");
  exit();
}

function e($s): string
{
  return htmlspecialchars((string) $s, ENT_QUOTES, "UTF-8");
}

function redirigir(string $url): never
{
  header("Location: $url");
  exit();
}

// ---------- CSRF ----------
function csrf_token(): string
{
  if (empty($_SESSION["csrf"])) {
    $_SESSION["csrf"] = bin2hex(random_bytes(32));
  }
  return $_SESSION["csrf"];
}
function csrf_input(): string
{
  return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}
function csrf_valido(?string $t): bool
{
  return $t && !empty($_SESSION["csrf"]) && hash_equals($_SESSION["csrf"], $t);
}

// ---------- Sesión / roles ----------
function usuario_actual(): ?array
{
  if (empty($_SESSION["id_usuario"])) {
    return null;
  }
  $st = db()->prepare(
    "SELECT id_usuario, nombre_usuario, correo, rol, fecha_registro, bloqueado FROM usuarios WHERE id_usuario = ?"
  );
  $st->execute([$_SESSION["id_usuario"]]);
  $u = $st->fetch();
  if (!$u || (int) $u["bloqueado"] === 1) {
    // cuenta inexistente o bloqueada: se cierra la sesión al instante
    unset($_SESSION["id_usuario"]);
    return null;
  }
  unset($u["bloqueado"]);
  return $u;
}
function requiere_login(): array
{
  $u = usuario_actual();
  if (!$u) {
    redirigir("login.php");
  }
  return $u;
}

// ---------- Jugadores (invitados y usuarios) ----------
function crear_cookie_invitado(string $token): void
{
  setcookie("token_invitado", $token, [
    "expires" => time() + 60 * 60 * 24 * 30,
    "path" => "/",
    "httponly" => true,
    "samesite" => "Lax",
  ]);
  $_COOKIE["token_invitado"] = $token;
}

/** Devuelve el jugador actual (usuario o invitado). Siempre lo determina el servidor. */
function obtener_jugador(): array
{
  $pdo = db();
  if (!empty($_SESSION["id_usuario"])) {
    $st = $pdo->prepare("SELECT * FROM jugadores WHERE id_usuario = ? LIMIT 1");
    $st->execute([$_SESSION["id_usuario"]]);
    $j = $st->fetch();
    if (!$j) {
      $pdo
        ->prepare(
          "INSERT INTO jugadores (id_usuario, tipo) VALUES (?, 'usuario')"
        )
        ->execute([$_SESSION["id_usuario"]]);
      $st->execute([$_SESSION["id_usuario"]]);
      $j = $st->fetch();
    }
  } else {
    $token = $_COOKIE["token_invitado"] ?? "";
    $j = false;
    if (preg_match('/^[a-f0-9]{32}$/', $token)) {
      $st = $pdo->prepare(
        "SELECT * FROM jugadores WHERE token_invitado = ? AND tipo = 'invitado'"
      );
      $st->execute([$token]);
      $j = $st->fetch();
    }
    if (!$j) {
      $token = bin2hex(random_bytes(16));
      $pdo
        ->prepare(
          "INSERT INTO jugadores (token_invitado, tipo) VALUES (?, 'invitado')"
        )
        ->execute([$token]);
      crear_cookie_invitado($token);
      $st = $pdo->prepare("SELECT * FROM jugadores WHERE id_jugador = ?");
      $st->execute([(int) $pdo->lastInsertId()]);
      $j = $st->fetch();
    }
  }
  $pdo
    ->prepare(
      "UPDATE jugadores SET ultima_actividad = NOW() WHERE id_jugador = ?"
    )
    ->execute([$j["id_jugador"]]);
  return $j;
}

/** Vincula un usuario con su jugador: convierte al invitado actual (conserva progreso) o crea uno nuevo. */
function asociar_jugador(int $id_usuario): bool
{
  $pdo = db();
  $st = $pdo->prepare("SELECT 1 FROM jugadores WHERE id_usuario = ?");
  $st->execute([$id_usuario]);
  if ($st->fetchColumn()) {
    return false;
  }

  $token = $_COOKIE["token_invitado"] ?? "";
  if (preg_match('/^[a-f0-9]{32}$/', $token)) {
    $up = $pdo->prepare("UPDATE jugadores SET id_usuario = ?, token_invitado = NULL, tipo = 'usuario'
                             WHERE token_invitado = ? AND tipo = 'invitado'");
    $up->execute([$id_usuario, $token]);
    if ($up->rowCount() > 0) {
      setcookie("token_invitado", "", time() - 3600, "/");
      unset($_COOKIE["token_invitado"]);
      return true; // el invitado se convirtió en usuario
    }
  }
  $pdo->prepare("INSERT INTO jugadores (id_usuario, tipo) VALUES (?, 'usuario')")
    ->execute([$id_usuario]);
  return false;
}

/** Tipo de visitante: 'invitado' | 'jugador' | 'admin' | 'creador' */
function rol_visitante(): string
{
  $u = usuario_actual();
  return $u ? $u["rol"] : "invitado";
}

/** Exige uno de los roles indicados; si no, redirige o responde 403. */
function requiere_rol(string ...$roles): array
{
  $u = requiere_login();
  if (!in_array($u["rol"], $roles, true)) {
    http_response_code(403);
    exit("Acceso denegado");
  }
  return $u;
}

// ---------- Auditoría ----------
/** Quita recursivamente claves sensibles antes de guardar detalles. */
function auditoria_limpiar(array $d): array
{
  foreach ($d as $k => $v) {
    if (preg_match("/pass|contrasena|token|csrf|secret/i", (string) $k)) {
      unset($d[$k]);
      continue;
    }
    if (is_array($v)) {
      $d[$k] = auditoria_limpiar($v);
    } elseif (is_string($v)) {
      $d[$k] = mb_substr($v, 0, 500);
    }
  }
  return $d;
}

/**
 * Registra una acción en la tabla `auditoria`. Nunca lanza excepciones: si la tabla no existe
 * o falla el INSERT, la acción principal continúa (se anota en el log del servidor).
 * Si se llama dentro de una transacción, el registro se confirma o se deshace junto con ella.
 */
function registrar_auditoria(
  string $accion,
  ?string $entidad = null,
  ?int $id_entidad = null,
  array $detalles = []
): void {
  try {
    $u = usuario_actual();
    $ip = filter_var($_SERVER["REMOTE_ADDR"] ?? "", FILTER_VALIDATE_IP) ?: null; // REMOTE_ADDR: no falsificable por el cliente
    $ua = isset($_SERVER["HTTP_USER_AGENT"]) ? mb_substr((string) $_SERVER["HTTP_USER_AGENT"], 0, 255) : null;
    $json = $detalles
      ? json_encode(
        auditoria_limpiar($detalles),
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
      ) : null;
    db() ->prepare('INSERT INTO auditoria (id_usuario, rol_usuario, accion, entidad, id_entidad, detalles, ip, user_agent)
    VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
      ->execute([
        $u["id_usuario"] ?? null,
        $u["rol"] ?? null,
        mb_substr($accion, 0, 40),
        $entidad,
        $id_entidad,
        $json,
        $ip,
        $ua,
      ]);
  } catch (Throwable $ex) {
    error_log("GameHub auditoria: " . $ex->getMessage());
  }
}
