<?php
// Lógica de negocio compartida por las páginas y por la API REST (un solo lugar para cada regla).
// Requiere config.php ya cargado. Las funciones devuelven un código de resultado (string)
// y cada capa (página o API) decide cómo mostrarlo (mensaje flash o código HTTP).
declare(strict_types=1);

const CATEGORIAS_JUEGO = ["Arcade", "Puzzle", "Plataformas", "Aventura"]; // géneros
const PLATAFORMAS_JUEGO = ["PC", "Móvil"]; // dispositivos
const TODAS_CATEGORIAS = [...CATEGORIAS_JUEGO, ...PLATAFORMAS_JUEGO]; // lo que se puede elegir y filtrar
const MAX_CATEGORIAS = 4; // numero de categoria máximo por juego
const MOTORES_JUEGO = ["HTML5", "Godot Web", "Unity WebGL"]; //motores de juego disponible
const RANGO_ROL = ["jugador" => 1, "admin" => 2, "creador" => 3];

// ---------- Categorías (un juego puede tener varias) ----------
/**
 * Valida la lista de categorías elegidas. Devuelve [lista limpia sin repetidos, ?mensaje de error].
 * Acepta un arreglo o, por compatibilidad, un solo texto.
 */
function categorias_validar(mixed $entrada): array
{
  if (is_string($entrada) && $entrada !== "") {
    $entrada = [$entrada];
  }
  if (!is_array($entrada) || !$entrada) {
    return [[], "Selecciona al menos una categoría."];
  }
  $lista = [];
  foreach ($entrada as $c) {
    if (!is_string($c) || !in_array($c, TODAS_CATEGORIAS, true)) {
      return [[], "Alguna categoría no es válida."];
    }
    $lista[$c] = true;
  }
  $lista = array_keys($lista);
  if (count($lista) > MAX_CATEGORIAS) {
    return [[], "Elige como máximo " . MAX_CATEGORIAS . " categorías."];
  }
  return [$lista, null];
}

/** Categoría "principal" que se guarda también en juegos.categoria: el primer género elegido, o la primera categoría. */
function categoria_principal(array $cats): string
{
  foreach ($cats as $c) {
    if (in_array($c, CATEGORIAS_JUEGO, true)) {
      return $c;
    }
  }
  return $cats[0];
}

/** Reemplaza las categorías de un juego. Llamar dentro de una transacción. */
function juego_guardar_categorias(int $id_juego, array $cats): void
{
  $pdo = db();
  $pdo
    ->prepare("DELETE FROM juego_categorias WHERE id_juego = ?")
    ->execute([$id_juego]);
  $ins = $pdo->prepare(
    "INSERT INTO juego_categorias (id_juego, categoria) VALUES (?, ?)"
  );
  foreach ($cats as $c) {
    $ins->execute([$id_juego, $c]);
  }
  $pdo
    ->prepare("UPDATE juegos SET categoria = ? WHERE id_juego = ?")
    ->execute([categoria_principal($cats), $id_juego]);
}

/** Categorías de varios juegos de una vez: [id_juego => ['Arcade','PC', ...]] (en el orden de TODAS_CATEGORIAS). */
function categorias_de_juegos(array $ids): array
{
  $ids = array_values(array_unique(array_map("intval", $ids)));
  if (!$ids) {
    return [];
  }
  $in = implode(",", array_fill(0, count($ids), "?"));
  $st = db()->prepare(
    "SELECT id_juego, categoria FROM juego_categorias WHERE id_juego IN ($in)"
  );
  $st->execute($ids);
  $out = array_fill_keys($ids, []);
  foreach ($st->fetchAll() as $f) {
    $out[(int) $f["id_juego"]][] = $f["categoria"];
  }
  foreach ($out as &$l) {
    usort(
      $l,
      fn($a, $b) => array_search($a, TODAS_CATEGORIAS, true) <=>
        array_search($b, TODAS_CATEGORIAS, true)
    );
  }
  return $out;
}

// ---------- Inicio de sesión ----------
/**
 * Verifica credenciales. Devuelve ['estado' => 'ok'|'credenciales'|'bloqueado', 'motivo' => ?string].
 * Si es 'ok' deja la sesión iniciada (id regenerado, invitado convertido) y registra la auditoría.
 */
function intentar_login(string $correo, string $pass): array
{
  $st = db()->prepare(
    "SELECT id_usuario, contrasena, rol, bloqueado, motivo_bloqueo FROM usuarios WHERE correo = ?"
  );
  $st->execute([$correo]);
  $u = $st->fetch();

  if ($u && password_verify($pass, $u["contrasena"])) {
    if ((int) $u["bloqueado"] === 1) {
      registrar_auditoria("login_bloqueado", "usuario", (int) $u["id_usuario"]);
      return ["estado" => "bloqueado", "motivo" => $u["motivo_bloqueo"]];
    }
    session_regenerate_id(true);
    $_SESSION["id_usuario"] = (int) $u["id_usuario"];
    $_SESSION["rol_bd"] = $u["rol"];
    $_SESSION["ultimo_acceso"] = time();
    $convertido = asociar_jugador((int) $u["id_usuario"]);
    registrar_auditoria("login_ok", "usuario", (int) $u["id_usuario"], [
      "invitado_convertido" => $convertido,
    ]);
    return ["estado" => "ok", "motivo" => null];
  }
  registrar_auditoria(
    "login_fallido",
    $u ? "usuario" : null,
    $u ? (int) $u["id_usuario"] : null,
    ["correo" => mb_substr($correo, 0, 120)]
  );
  return ["estado" => "credenciales", "motivo" => null];
}

// ---------- Favoritos ----------
/** 'ok' | 'no_existe' (juego no aprobado o dado de baja) | 'duplicado' */
function favorito_agregar(int $id_jugador, int $id_juego): string
{
  $pdo = db();
  $st = $pdo->prepare(
    "SELECT 1 FROM juegos WHERE id_juego = ? AND estado = 'aprobado' AND activo = 1"
  );
  $st->execute([$id_juego]);
  if (!$st->fetchColumn()) {
    return "no_existe";
  }
  try {
    $pdo
      ->prepare("INSERT INTO favoritos (id_jugador, id_juego) VALUES (?, ?)")
      ->execute([$id_jugador, $id_juego]);
  } catch (PDOException $ex) {
    if ($ex->getCode() === "23000") {
      return "duplicado";
    } // UNIQUE uq_fav: dos clics simultáneos no duplican
    throw $ex;
  }
  return "ok";
}

function favorito_quitar(int $id_jugador, int $id_juego): bool
{
  $st = db()->prepare(
    "DELETE FROM favoritos WHERE id_jugador = ? AND id_juego = ?"
  );
  $st->execute([$id_jugador, $id_juego]);
  return $st->rowCount() > 0;
}

// ---------- Revisión de juegos ----------
/** $nuevo: 'aprobado' | 'rechazado'. Devuelve 'ok' | 'no_existe' | 'ya_revisado'. Atómico: solo cambia si sigue pendiente. */
function juego_revisar(int $id, string $nuevo, string $obs): string
{
  $pdo = db();
  $pdo->beginTransaction();
  try {
    $st = $pdo->prepare(
      "UPDATE juegos SET estado = ? WHERE id_juego = ? AND estado = 'pendiente' AND activo = 1"
    );
    $st->execute([$nuevo, $id]);
    if ($st->rowCount() === 1) {
      $pdo
        ->prepare(
          "INSERT INTO revisiones (id_juego, observaciones) VALUES (?, ?)"
        )
        ->execute([$id, $obs]);
      registrar_auditoria("juego_" . $nuevo, "juego", $id, [
        "estado_anterior" => "pendiente",
        "estado_nuevo" => $nuevo,
        "observaciones" => $obs,
      ]);
      $pdo->commit();
      return "ok";
    }
    $pdo->rollBack();
  } catch (Throwable $ex) {
    if ($pdo->inTransaction()) {
      $pdo->rollBack();
    }
    throw $ex;
  }
  $st = $pdo->prepare("SELECT 1 FROM juegos WHERE id_juego = ? AND activo = 1");
  $st->execute([$id]);
  return $st->fetchColumn() ? "ya_revisado" : "no_existe";
}

// ---------- Baja lógica ----------
/** Visible para el actor: dueño, admin o creador. Devuelve el juego o null (se responde 404 para no revelar su existencia). */
function juego_visible_para(int $id, ?array $actor): ?array
{
  $st = db()->prepare(
    "SELECT j.*, u.nombre_usuario AS autor FROM juegos j JOIN usuarios u ON u.id_usuario = j.id_usuario WHERE j.id_juego = ?"
  );
  $st->execute([$id]);
  $j = $st->fetch();
  if (!$j) {
    return null;
  }
  $publico = $j["estado"] === "aprobado" && (int) $j["activo"] === 1;
  $privilegiado =
    $actor &&
    (in_array($actor["rol"], ["admin", "creador"], true) ||
      (int) $actor["id_usuario"] === (int) $j["id_usuario"]);
  if ($publico) {
    return $j;
  }
  return $privilegiado ? $j : null;
}

function actor_puede_gestionar_juego(array $actor, array $juego): bool
{
  return in_array($actor["rol"], ["admin", "creador"], true) ||
    (int) $actor["id_usuario"] === (int) $juego["id_usuario"];
}

/** 'ok' | 'ya_baja'. Marca activo = 0 (no borra filas ni archivos: puntajes y progreso se conservan). */
function juego_dar_baja(int $id): string
{
  $pdo = db();
  $pdo->beginTransaction();
  $st = $pdo->prepare(
    "UPDATE juegos SET activo = 0 WHERE id_juego = ? AND activo = 1"
  );
  $st->execute([$id]);
  if ($st->rowCount() !== 1) {
    $pdo->rollBack();
    return "ya_baja";
  }
  registrar_auditoria("juego_baja", "juego", $id);
  $pdo->commit();
  return "ok";
}

// ---------- Bloqueo de cuentas ----------
/** Jerarquía: creador > admin > jugador. Se puede bloquear solo a quien tiene un rango menor; nadie se bloquea a sí mismo. */
function puede_bloquear(array $actor, array $objetivo): bool
{
  if ((int) $actor["id_usuario"] === (int) $objetivo["id_usuario"]) {
    return false;
  }
  return (RANGO_ROL[$actor["rol"]] ?? 0) > (RANGO_ROL[$objetivo["rol"]] ?? 99);
}

/** 'ok' | 'no_existe' | 'prohibido' | 'sin_cambio' (ya estaba en ese estado). */
function usuario_cambiar_bloqueo(
  array $actor,
  int $id_objetivo,
  bool $bloquear,
  string $motivo = ""
): string {
  $pdo = db();
  $st = $pdo->prepare(
    "SELECT id_usuario, nombre_usuario, rol FROM usuarios WHERE id_usuario = ?"
  );
  $st->execute([$id_objetivo]);
  $obj = $st->fetch();
  if (!$obj) {
    return "no_existe";
  }
  if (!puede_bloquear($actor, $obj)) {
    return "prohibido";
  }

  $pdo->beginTransaction();
  if ($bloquear) {
    $up = $pdo->prepare('UPDATE usuarios SET bloqueado = 1, motivo_bloqueo = ?, fecha_bloqueo = NOW(), bloqueado_por = ?
                             WHERE id_usuario = ? AND bloqueado = 0');
    $up->execute([
      mb_substr($motivo, 0, 255),
      $actor["id_usuario"],
      $id_objetivo,
    ]);
  } else {
    $up = $pdo->prepare('UPDATE usuarios SET bloqueado = 0, motivo_bloqueo = NULL, fecha_bloqueo = NULL, bloqueado_por = NULL
                             WHERE id_usuario = ? AND bloqueado = 1');
    $up->execute([$id_objetivo]);
  }
  if ($up->rowCount() !== 1) {
    $pdo->rollBack();
    return "sin_cambio";
  }
  registrar_auditoria(
    $bloquear ? "usuario_bloqueado" : "usuario_desbloqueado",
    "usuario",
    $id_objetivo,
    ["usuario" => $obj["nombre_usuario"], "rol" => $obj["rol"]] +
      ($bloquear ? ["motivo" => $motivo] : [])
  );
  $pdo->commit();
  return "ok";
}

// ---------- Perfil ----------
/** 'ok' | 'sin_cambio' | 'duplicado' (UNIQUE: dos personas eligiendo el mismo nombre a la vez no pueden coexistir). */
function usuario_cambiar_nombre(array $u, string $nuevo): string
{
  if ($nuevo === $u["nombre_usuario"]) {
    return "sin_cambio";
  }
  $pdo = db();
  $pdo->beginTransaction();
  try {
    $pdo
      ->prepare("UPDATE usuarios SET nombre_usuario = ? WHERE id_usuario = ?")
      ->execute([$nuevo, $u["id_usuario"]]);
    registrar_auditoria("perfil_editado", "usuario", (int) $u["id_usuario"], [
      "campo" => "nombre_usuario",
      "anterior" => $u["nombre_usuario"],
      "nuevo" => $nuevo,
    ]);
    $pdo->commit();
    return "ok";
  } catch (PDOException $ex) {
    if ($pdo->inTransaction()) {
      $pdo->rollBack();
    }
    if ($ex->getCode() === "23000") {
      return "duplicado";
    }
    throw $ex;
  }
}
