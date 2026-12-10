<?php
// Lógica de subida de juegos: validación del formulario, del ZIP y de la portada,
// extracción segura, inyección del SDK y alta en la base de datos (estado 'pendiente').
declare(strict_types=1);
require_once __DIR__ . "/modelo.php";

const SUBIDA_MAX_ZIP = 1024 * 1024 * 1024; // tamaño máximo del .zip (1 GB)
const SUBIDA_MAX_DESCOMP = 3 * 1024 * 1024 * 1024; // tamaño máximo descomprimido (anti zip-bomb)
const SUBIDA_MAX_ARCHIVOS = 3000;
const SUBIDA_MAX_PORTADA = 2 * 1024 * 1024; // (2 Mb)
const SUBIDA_MAX_PENDIENTES = 5; // juegos pendientes por usuario

/** Lista blanca: solo se aceptan estas extensiones (cubre HTML5, Godot Web y Unity WebGL). */
const SUBIDA_EXT_PERMITIDAS = [
  "html",
  "htm",
  "js",
  "mjs",
  "css",
  "json",
  "txt",
  "xml",
  "csv",
  "map",
  "png",
  "jpg",
  "jpeg",
  "gif",
  "webp",
  "svg",
  "ico",
  "bmp",
  "mp3",
  "ogg",
  "wav",
  "m4a",
  "mp4",
  "webm",
  "ogv",
  "ttf",
  "otf",
  "woff",
  "woff2",
  "fnt",
  "atlas",
  "glb",
  "gltf",
  "tmj",
  "tmx",
  "tsx",
  "wasm",
  "data",
  "pck",
  "bin",
  "mem",
  "unityweb",
  "br",
  "gz",
];

/** Si CUALQUIER parte del nombre coincide (p. ej. "shell.php.png") se rechaza todo el ZIP. */
const SUBIDA_EXT_PELIGROSAS = [
  "php",
  "php3",
  "php4",
  "php5",
  "php7",
  "php8",
  "phtml",
  "phar",
  "pht",
  "phps",
  "inc",
  "exe",
  "bat",
  "cmd",
  "com",
  "scr",
  "msi",
  "dll",
  "so",
  "dylib",
  "lnk",
  "hta",
  "sh",
  "bash",
  "cgi",
  "pl",
  "py",
  "rb",
  "ps1",
  "vbs",
  "jar",
  "jsp",
  "jspx",
  "asp",
  "aspx",
  "cfm",
  "htaccess",
  "htpasswd",
  "ini",
];

/** Error de validación con un mensaje apto para mostrar al usuario. */
class SubidaError extends RuntimeException
{
}
/** Se superó el límite de juegos pendientes (la API lo responde como 409). */
class SubidaLimiteError extends SubidaError
{
}

function subida_bytes_ini(string $v): int
{
  $v = trim($v);
  if ($v === "") {
    return 0;
  }
  $n = (int) $v;
  return match (strtolower(substr($v, -1))) {
    "g" => $n * 1024 ** 3,
    "m" => $n * 1024 ** 2,
    "k" => $n * 1024,
    default => $n,
  };
}

function subida_formato_bytes(int $b): string
{
  return $b >= 1048576
    ? round($b / 1048576, 1) . " MB"
    : round($b / 1024) . " KB";
}

function subida_error_php(int $code): string
{
  return match ($code) {
    UPLOAD_ERR_INI_SIZE,
    UPLOAD_ERR_FORM_SIZE
      => "El archivo supera el límite de subida del servidor (upload_max_filesize).",
    UPLOAD_ERR_PARTIAL => "La subida se interrumpió. Inténtalo de nuevo.",
    UPLOAD_ERR_NO_FILE => "No se recibió el archivo.",
    UPLOAD_ERR_NO_TMP_DIR,
    UPLOAD_ERR_CANT_WRITE,
    UPLOAD_ERR_EXTENSION
      => "El servidor no pudo guardar el archivo.",
    default => "Error desconocido al subir el archivo.",
  };
}

function subida_borrar_arbol(string $dir): void
{
  if (!is_dir($dir) || is_link($dir)) {
    return;
  }
  $it = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
    RecursiveIteratorIterator::CHILD_FIRST
  );
  foreach ($it as $f) {
    if ($f->isDir() && !$f->isLink()) {
      @rmdir($f->getPathname());
    } else {
      @unlink($f->getPathname());
    }
  }
  @rmdir($dir);
}

function subida_contar_pendientes(int $id_usuario): int
{
  $st = db()->prepare(
    "SELECT COUNT(*) FROM juegos WHERE id_usuario = ? AND estado = 'pendiente' AND activo = 1"
  );
  $st->execute([$id_usuario]);
  return (int) $st->fetchColumn();
}

function subida_error_limite(): SubidaLimiteError
{
  return new SubidaLimiteError(
    "Ya tienes " .
      SUBIDA_MAX_PENDIENTES .
      " juegos pendientes de revisión. Espera a que se revisen antes de subir más."
  );
}

/** Convierte un título en un nombre de carpeta seguro: solo [a-z0-9-] + sufijo aleatorio. */
function subida_carpeta(string $titulo): string
{
  $t = @iconv("UTF-8", "ASCII//TRANSLIT", $titulo);
  $t = strtolower($t === false ? "" : $t);
  $t = trim((string) preg_replace("/[^a-z0-9]+/", "-", $t), "-");
  $t = substr($t, 0, 40) ?: "juego";
  return $t . "-" . bin2hex(random_bytes(3));
}

/**
 * Valida un nombre de entrada del ZIP. Devuelve la ruta normalizada,
 * '' para entradas que se ignoran (basura de macOS/Windows) o lanza SubidaError.
 */
function subida_validar_entrada(string $nombre): string
{
  if (str_contains($nombre, "\0")) {
    throw new SubidaError("El ZIP contiene nombres de archivo inválidos.");
  }
  $n = str_replace("\\", "/", $nombre);
  if ($n === "" || $n[0] === "/" || preg_match("#^[A-Za-z]:#", $n)) {
    throw new SubidaError(
      "El ZIP contiene rutas absolutas (no permitido): " .
        mb_substr($nombre, 0, 80)
    );
  }
  if (preg_match('/[\x00-\x1F\x7F]/', $n)) {
    throw new SubidaError("El ZIP contiene nombres con caracteres de control.");
  }

  $partes = [];
  foreach (explode("/", $n) as $seg) {
    if ($seg === "" || $seg === ".") {
      continue;
    }
    if ($seg === "..") {
      throw new SubidaError(
        'El ZIP contiene rutas con ".." (no permitido): ' .
          mb_substr($nombre, 0, 80)
      );
    }
    $partes[] = $seg;
  }
  if (!$partes) {
    return "";
  }
  // Basura típica de empaquetadores: se ignora sin error
  if (
    $partes[0] === "__MACOSX" ||
    end($partes) === ".DS_Store" ||
    end($partes) === "Thumbs.db"
  ) {
    return "";
  }

  foreach ($partes as $seg) {
    if ($seg[0] === ".") {
      throw new SubidaError(
        "El ZIP contiene archivos ocultos o de configuración (no permitido): " .
          mb_substr($seg, 0, 60)
      );
    }
  }
  return implode("/", $partes);
}

/** Comprueba la extensión de un archivo (no de directorios) contra las listas blanca y negra. */
function subida_validar_extension(string $ruta): void
{
  $base = basename($ruta);
  $trozos = explode(".", strtolower($base));
  $ext = count($trozos) > 1 ? end($trozos) : "";
  foreach (array_slice($trozos, 1) as $t) {
    if (in_array($t, SUBIDA_EXT_PELIGROSAS, true)) {
      throw new SubidaError(
        "Archivo no permitido por seguridad: «" . mb_substr($ruta, 0, 80) . "»."
      );
    }
  }
  if ($ext === "" || !in_array($ext, SUBIDA_EXT_PERMITIDAS, true)) {
    throw new SubidaError(
      "Tipo de archivo no permitido: «" . mb_substr($ruta, 0, 80) . "»."
    );
  }
}

/**
 * Valida y extrae el ZIP en $destino (que no debe existir). Devuelve estadísticas.
 * Si falla, el llamador se encarga de borrar $destino.
 */
function subida_extraer_zip(string $zip_tmp, string $destino): array
{
  if (!class_exists("ZipArchive")) {
    throw new SubidaError(
      "El servidor no tiene habilitada la extensión ZIP de PHP."
    );
  }
  $zip = new ZipArchive();
  if ($zip->open($zip_tmp) !== true) {
    throw new SubidaError("El archivo no es un ZIP válido o está dañado.");
  }

  try {
    if ($zip->numFiles < 1) {
      throw new SubidaError("El ZIP está vacío.");
    }
    if ($zip->numFiles > SUBIDA_MAX_ARCHIVOS) {
      throw new SubidaError(
        "El ZIP tiene demasiados archivos (máximo " . SUBIDA_MAX_ARCHIVOS . ")."
      );
    }

    // ---- Pasada 1: validar TODO antes de escribir nada ----
    $archivos = []; // índice del zip => ruta relativa
    $total = 0;
    for ($i = 0; $i < $zip->numFiles; $i++) {
      $st = $zip->statIndex($i);
      $nombre = (string) $st["name"];
      $es_dir = str_ends_with(str_replace("\\", "/", $nombre), "/");

      $ruta = subida_validar_entrada($nombre);
      if ($ruta === "") {
        continue;
      }
      if ($es_dir) {
        continue;
      }

      // Enlaces simbólicos: no se aceptan
      $op = 0;
      $attr = 0;
      if (
        $zip->getExternalAttributesIndex($i, $op, $attr) &&
        $op === ZipArchive::OPSYS_UNIX &&
        (($attr >> 16) & 0170000) === 0120000
      ) {
        throw new SubidaError(
          "El ZIP contiene enlaces simbólicos (no permitido)."
        );
      }
      subida_validar_extension($ruta);
      $total += (int) $st["size"];
      if ($total > SUBIDA_MAX_DESCOMP) {
        throw new SubidaError(
          "El contenido descomprimido supera " .
            subida_formato_bytes(SUBIDA_MAX_DESCOMP) .
            "."
        );
      }
      $archivos[$i] = $ruta;
    }
    if (!$archivos) {
      throw new SubidaError("El ZIP no contiene archivos utilizables.");
    }

    // ---- index.html en la raíz, o dentro de UNA única carpeta que lo envuelve ----
    $prefijo = "";
    if (!in_array("index.html", $archivos, true)) {
      $tops = [];
      foreach ($archivos as $r) {
        $tops[] = str_contains($r, "/") ? explode("/", $r, 2)[0] : "";
      }
      $tops = array_unique($tops);
      if (
        count($tops) === 1 &&
        $tops[0] !== "" &&
        in_array($tops[0] . "/index.html", $archivos, true)
      ) {
        $prefijo = $tops[0] . "/";
      } else {
        throw new SubidaError(
          "No se encontró «index.html» en la raíz del ZIP (el nombre debe estar en minúsculas)."
        );
      }
    }

    // ---- Pasada 2: extraer comprobando los bytes reales (no solo los declarados) ----
    if (!mkdir($destino, 0755, true)) {
      throw new SubidaError(
        "No se pudo crear la carpeta del juego en el servidor."
      );
    }
    $base = realpath($destino);
    $leidos_total = 0;
    foreach ($archivos as $i => $ruta) {
      $rel = $prefijo !== "" ? substr($ruta, strlen($prefijo)) : $ruta;
      $objetivo = $base . "/" . $rel;
      $dir = dirname($objetivo);
      if (!is_dir($dir) && !mkdir($dir, 0755, true)) {
        throw new SubidaError("No se pudo crear una subcarpeta del juego.");
      }
      if (!str_starts_with((string) realpath($dir) . "/", $base . "/")) {
        throw new SubidaError("Ruta fuera de la carpeta del juego.");
      }

      $in = $zip->getStream($zip->getNameIndex($i));
      $out = fopen($objetivo, "wb");
      if (!$in || !$out) {
        throw new SubidaError("No se pudo extraer un archivo del ZIP.");
      }
      while (!feof($in)) {
        $chunk = fread($in, 65536);
        if ($chunk === false) {
          break;
        }
        $leidos_total += strlen($chunk);
        if ($leidos_total > SUBIDA_MAX_DESCOMP) {
          fclose($in);
          fclose($out);
          throw new SubidaError(
            "El contenido descomprimido supera el límite permitido."
          );
        }
        fwrite($out, $chunk);
      }
      fclose($in);
      fclose($out);
      @chmod($objetivo, 0644);
    }
    return ["archivos" => count($archivos), "bytes" => $leidos_total];
  } finally {
    $zip->close();
  }
}

/** Inserta <script src="../../js/gamehub-sdk.js"> en el index.html si no está ya. Devuelve true si lo añadió. */
function subida_inyectar_sdk(string $index_html): bool
{
  $html = file_get_contents($index_html);
  if ($html === false) {
    throw new SubidaError("No se pudo leer el index.html del juego.");
  }
  if (stripos($html, "gamehub-sdk.js") !== false) {
    return false;
  } // idempotente: ya lo incluye

  $tag = '<script src="../../js/gamehub-sdk.js"></script>';
  $n = 0;
  $nuevo = preg_replace_callback(
    "#</head\s*>#i",
    fn($m) => $tag . "\n" . $m[0],
    $html,
    1,
    $n
  );
  if ($n === 0) {
    $nuevo = preg_replace_callback(
      "#<head[^>]*>#i",
      fn($m) => $m[0] . "\n" . $tag,
      $html,
      1,
      $n
    );
  }
  if ($n === 0) {
    $nuevo = preg_replace_callback(
      "#<html[^>]*>#i",
      fn($m) => $m[0] . "\n" . $tag,
      $html,
      1,
      $n
    );
  }
  if ($n === 0) {
    $nuevo = $tag . "\n" . $html;
  }
  if ($nuevo === null) {
    throw new SubidaError("No se pudo preparar el index.html del juego.");
  }
  file_put_contents($index_html, $nuevo);
  return true;
}

/** Valida y guarda la portada (opcional). Devuelve la ruta relativa ('portadas/xxx.jpg') o null. */
function subida_guardar_portada(
  ?array $f,
  string $carpeta,
  string $dir_portadas
): ?string {
  if (!$f || ($f["error"] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
    return null;
  }
  if ($f["error"] !== UPLOAD_ERR_OK) {
    throw new SubidaError("Portada: " . subida_error_php((int) $f["error"]));
  }
  if ($f["size"] > SUBIDA_MAX_PORTADA) {
    throw new SubidaError(
      "La portada supera " . subida_formato_bytes(SUBIDA_MAX_PORTADA) . "."
    );
  }
  if (!is_uploaded_file($f["tmp_name"])) {
    throw new SubidaError("Portada inválida.");
  }

  $info = @getimagesize($f["tmp_name"]);
  $tipos = [
    IMAGETYPE_JPEG => "jpg",
    IMAGETYPE_PNG => "png",
    IMAGETYPE_GIF => "gif",
    IMAGETYPE_WEBP => "webp",
  ];
  if (!$info || !isset($tipos[$info[2]])) {
    throw new SubidaError(
      "La portada debe ser una imagen JPG, PNG, GIF o WEBP."
    );
  }
  if ($info[0] > 4000 || $info[1] > 4000) {
    throw new SubidaError("La portada no puede superar 4000 × 4000 píxeles.");
  }

  if (!is_dir($dir_portadas) && !mkdir($dir_portadas, 0755, true)) {
    throw new SubidaError("No se pudo guardar la portada.");
  }
  $nombre = $carpeta . "." . $tipos[$info[2]]; // la extensión sale del contenido real, no del nombre subido
  if (!move_uploaded_file($f["tmp_name"], $dir_portadas . "/" . $nombre)) {
    throw new SubidaError("No se pudo guardar la portada.");
  }
  return "portadas/" . $nombre;
}

/**
 * Procesa el formulario completo. Devuelve el id del juego creado (estado 'pendiente')
 * o lanza SubidaError con un mensaje para el usuario. No deja archivos huérfanos si algo falla.
 */
function procesar_subida_juego(
  array $usuario,
  array $post,
  array $files,
  array $categorias,
  array $motores
): int {
  $titulo = trim((string) ($post["titulo"] ?? ""));
  $desc = trim((string) ($post["descripcion"] ?? ""));
  $motor = (string) ($post["motor"] ?? "");
  [$cats, $err_cat] = categorias_validar(
    $post["categorias"] ?? ($post["categoria"] ?? null)
  );

  $len = mb_strlen($titulo);
  if ($len < 3 || $len > 100) {
    throw new SubidaError("El título debe tener entre 3 y 100 caracteres.");
  }
  if (mb_strlen($desc) < 10 || mb_strlen($desc) > 1000) {
    throw new SubidaError(
      "La descripción debe tener entre 10 y 1000 caracteres."
    );
  }
  if (!in_array($motor, $motores, true)) {
    throw new SubidaError("Selecciona un motor válido.");
  }
  if ($err_cat !== null) {
    throw new SubidaError($err_cat);
  }

  $pdo = db();
  // Comprobación rápida (antes de extraer el ZIP). La definitiva se repite con bloqueo dentro de la transacción.
  if (
    subida_contar_pendientes((int) $usuario["id_usuario"]) >=
    SUBIDA_MAX_PENDIENTES
  ) {
    throw subida_error_limite();
  }

  // ---- ZIP ----
  $z = $files["zip"] ?? null;
  if (!$z || $z["error"] === UPLOAD_ERR_NO_FILE) {
    throw new SubidaError("Selecciona el archivo .zip de tu juego.");
  }
  if ($z["error"] !== UPLOAD_ERR_OK) {
    throw new SubidaError("ZIP: " . subida_error_php((int) $z["error"]));
  }
  if ($z["size"] > SUBIDA_MAX_ZIP) {
    throw new SubidaError(
      "El ZIP supera " . subida_formato_bytes(SUBIDA_MAX_ZIP) . "."
    );
  }
  if (!is_uploaded_file($z["tmp_name"])) {
    throw new SubidaError("Archivo inválido.");
  }
  if (strtolower(pathinfo((string) $z["name"], PATHINFO_EXTENSION)) !== "zip") {
    throw new SubidaError("El archivo del juego debe tener extensión .zip.");
  }
  $f = fopen($z["tmp_name"], "rb");
  $firma = $f ? fread($f, 2) : "";
  if ($f) {
    fclose($f);
  }
  if ($firma !== "PK") {
    throw new SubidaError("El archivo no es un ZIP válido.");
  }

  $raiz = dirname(__DIR__);
  $carpeta = subida_carpeta($titulo);
  $destino = $raiz . "/games/" . $carpeta;
  $portada = null;

  try {
    $stats = subida_extraer_zip($z["tmp_name"], $destino);
    $sdk = subida_inyectar_sdk($destino . "/index.html");
    $portada = subida_guardar_portada(
      $files["portada"] ?? null,
      $carpeta,
      $raiz . "/portadas"
    );

    $pdo->beginTransaction();
    // Bloquea la fila del usuario: dos subidas simultáneas se serializan y no pueden rebasar el límite.
    $pdo
      ->prepare(
        "SELECT id_usuario FROM usuarios WHERE id_usuario = ? FOR UPDATE"
      )
      ->execute([$usuario["id_usuario"]]);
    if (
      subida_contar_pendientes((int) $usuario["id_usuario"]) >=
      SUBIDA_MAX_PENDIENTES
    ) {
      throw subida_error_limite();
    }
    $pdo
      ->prepare(
        "INSERT INTO juegos (titulo, descripcion, motor, categoria, portada, ruta_juego, estado, id_usuario)
                       VALUES (?, ?, ?, ?, ?, ?, 'pendiente', ?)"
      )
      ->execute([
        $titulo,
        $desc,
        $motor,
        categoria_principal($cats),
        $portada,
        "games/" . $carpeta . "/",
        $usuario["id_usuario"],
      ]);
    $id = (int) $pdo->lastInsertId();
    juego_guardar_categorias($id, $cats);
    registrar_auditoria("juego_subido", "juego", $id, [
      "titulo" => $titulo,
      "motor" => $motor,
      "categorias" => $cats,
      "carpeta" => $carpeta,
      "archivos" => $stats["archivos"],
      "bytes" => $stats["bytes"],
      "sdk_inyectado" => $sdk,
      "portada" => $portada !== null,
    ]);
    $pdo->commit();
    return $id;
  } catch (Throwable $ex) {
    if ($pdo->inTransaction()) {
      $pdo->rollBack();
    }
    subida_borrar_arbol($destino); // sin carpetas huérfanas
    if ($portada) {
      @unlink($raiz . "/" . $portada);
    }
    if ($ex instanceof SubidaError) {
      throw $ex;
    }
    error_log("GameHub subida: " . $ex->getMessage());
    throw new SubidaError(
      "Error interno al procesar el juego. Inténtalo de nuevo."
    );
  }
}
