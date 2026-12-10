<?php
// POST /api/test_conexion.php  — solo el CREADOR. 401 sin sesión, 403 si no es creador o falta el token CSRF.
declare(strict_types=1);
require __DIR__ . "/_api.php";

manejar(function () {
  metodo_requerido("POST");
  rol_api("creador");
  csrf_api();

  try {
    $t0 = microtime(true);
    $pdo = db();
    $row = $pdo
      ->query("SELECT DATABASE() AS bd, VERSION() AS version, NOW() AS ahora")
      ->fetch();
    $tablas = (int) $pdo
      ->query(
        "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE()"
      )
      ->fetchColumn();
    $latencia = round((microtime(true) - $t0) * 1000, 1);
    registrar_auditoria("prueba_conexion", null, null, [
      "base_de_datos" => $row["bd"],
      "latencia_ms" => $latencia,
    ]);
    responder(200, [
      "ok" => true,
      "mensaje" => "Conexión exitosa",
      "base_de_datos" => $row["bd"],
      "version" => $row["version"],
      "tablas" => $tablas,
      "hora_servidor" => $row["ahora"],
      "latencia_ms" => $latencia,
    ]);
  } catch (Throwable $ex) {
    // No exponemos detalles internos (credenciales/host) al navegador
    error_log("GameHub test_conexion: " . $ex->getMessage());
    registrar_auditoria("prueba_conexion_fallida");
    responder(500, [
      "ok" => false,
      "mensaje" =>
        "No se pudo conectar a la base de datos. Revisa config.php y el log del servidor.",
    ]);
  }
});
