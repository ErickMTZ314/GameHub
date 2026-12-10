<?php
require __DIR__ . "/config.php";
if (usuario_actual()) {
  redirigir("perfil.php");
}

$error = "";
$errores = []; // mensajes junto a cada campo
$nombre = trim($_POST["nombre"] ?? "");
$correo = trim($_POST["correo"] ?? "");

if ($_SERVER["REQUEST_METHOD"] === "POST") {
  $pass = $_POST["contrasena"] ?? "";
  $pass2 = $_POST["confirmar"] ?? "";

  if (!csrf_valido($_POST["csrf"] ?? null)) {
    $error = "Sesión expirada, intenta de nuevo.";
  } else {
    if (!preg_match('/^[\w.\-]{3,30}$/u', $nombre)) {
      $errores["nombre"] = "De 3 a 30 caracteres (letras, números, . _ -).";
    }
    if (!filter_var($correo, FILTER_VALIDATE_EMAIL)) {
      $errores["correo"] = "Correo electrónico no válido.";
    }
    if (strlen($pass) < 8) {
      $errores["contrasena"] = "Debe tener al menos 8 caracteres.";
    }
    if ($pass2 === "" || $pass !== $pass2) {
      $errores["confirmar"] = "Las contraseñas no coinciden.";
    }

    if (!$errores) {
      $pdo = db();
      $st = $pdo->prepare(
        "SELECT correo, nombre_usuario FROM usuarios WHERE correo = ? OR nombre_usuario = ?"
      );
      $st->execute([$correo, $nombre]);
      foreach ($st->fetchAll() as $f) {
        if (strcasecmp($f["correo"], $correo) === 0) {
          $errores["correo"] = "Ese correo ya está registrado.";
        }
        if (strcasecmp($f["nombre_usuario"], $nombre) === 0) {
          $errores["nombre"] = "Ese nombre de usuario ya está en uso.";
        }
      }
    }
    if (!$errores) {
      try {
        $pdo->beginTransaction();
        $pdo
          ->prepare(
            "INSERT INTO usuarios (nombre_usuario, correo, contrasena, rol) VALUES (?, ?, ?, 'jugador')"
          )
          ->execute([$nombre, $correo, password_hash($pass, PASSWORD_DEFAULT)]);
        $id = (int) $pdo->lastInsertId();
        $convertido = asociar_jugador($id); // convierte al invitado actual conservando su progreso
        $pdo->commit();
        session_regenerate_id(true);
        $_SESSION["id_usuario"] = $id;
        $_SESSION["ultimo_acceso"] = time();
        registrar_auditoria("registro", "usuario", $id, [
          "rol" => "jugador",
          "invitado_convertido" => $convertido,
        ]);
        redirigir("perfil.php");
      } catch (PDOException $ex) {
        // Dos registros simultáneos con el mismo correo/usuario: gana uno y el otro cae en la clave UNIQUE
        if ($pdo->inTransaction()) {
          $pdo->rollBack();
        }
        if ($ex->getCode() !== "23000") {
          throw $ex;
        }
        $errores["correo"] =
          "El correo o el nombre de usuario ya están registrados.";
      }
    }
  }
}
?>
<!DOCTYPE html>
<html lang="es" data-bs-theme="dark">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>GameHub - Crear Cuenta</title>
  <link href="https://fonts.googleapis.com/css2?family=Roboto:wght@300;400;500&display=swap" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link rel="stylesheet" href="css/style.css?v=<?= (int) @filemtime(__DIR__ . " /css/style.css") ?>">
</head>

<body>
  <div class="container min-vh-100 d-flex align-items-center justify-content-center py-4">
    <div class="card gh-auth">
      <div class="card-body p-4 p-md-5">
        <a class="gh-logo d-block text-center" href="index.php">🎮 GameHub</a>
        <h2 class="h4 fw-normal text-center mt-2 mb-4">Crear Cuenta</h2>
        <?php if ($error): ?>
        <div class="alert alert-danger" role="alert">
          <?= e($error) ?>
        </div>
        <?php endif; ?>
        <form method="post">
          <?= csrf_input() ?>
          <div class="mb-3">
            <label class="form-label" for="nombre">Nombre de usuario</label>
            <input class="form-control<?= isset($errores[" nombre"]) ? " is-invalid" : "" ?>"
              type="text" 
              id="nombre" 
              name="nombre" 
              placeholder="Ingresa tu nombre de usuario" 
              value="<?= e($nombre) ?>" 
              required>
            <?php if (isset($errores["nombre"])): ?>
            <div class="invalid-feedback">
              <?= e($errores["nombre"]) ?>
            </div>
            <?php endif; ?>
          </div>
          <div class="mb-3">
            <label class="form-label" for="correo">Correo electrónico</label>
            <input class="form-control<?= isset($errores[" correo"]) ? " is-invalid" : "" ?>" 
              type="email" 
              id="correo"
              name="correo" 
              placeholder="correo@ejemplo.com" 
              value="<?= e($correo) ?>" 
              required>
            <?php if (isset($errores["correo"])): ?>
            <div class="invalid-feedback">
              <?= e($errores["correo"]) ?>
            </div>
            <?php endif; ?>
          </div>
          <div class="mb-3">
            <label class="form-label" for="contrasena">Contraseña</label>
            <input class="form-control<?= isset($errores[" contrasena"]) ? " is-invalid" : "" ?>" 
              type="password"
              id="contrasena" 
              name="contrasena" 
              placeholder="********" 
              minlength="8" 
              required>
            <?php if (isset($errores["contrasena"])) : ?>
            <div class="invalid-feedback">
              <?= e($errores["contrasena"]) ?>
            </div>
            <?php endif; ?>
          </div>
          <div class="mb-4">
            <label class="form-label" for="confirmar">Confirmar contraseña</label>
            <input class="form-control<?= isset($errores[" confirmar"]) ? " is-invalid" : "" ?>" 
              type="password"
              id="confirmar" 
              name="confirmar" 
              placeholder="********" 
              minlength="8" 
              required>
            <?php if (isset($errores["confirmar"])) : ?>
            <div class="invalid-feedback">
              <?= e($errores["confirmar"]) ?>
            </div>
            <?php endif; ?>
          </div>
          <button class="btn btn-gh w-100" type="submit">Crear Cuenta</button>
        </form>
        <div class="d-flex flex-column align-items-center gap-2 mt-4">
          <a href="login.php">¿Ya tienes cuenta? Inicia sesión</a>
          <a href="index.php">← Volver al inicio</a>
        </div>
      </div>
    </div>
  </div>
</body>

</html>