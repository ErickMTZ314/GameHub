<?php
require __DIR__ . "/config.php";
require_once __DIR__ . "/includes/modelo.php";
if (usuario_actual()) {
  redirigir("perfil.php");
}

$error = "";
$errores = []; // mensajes junto a cada campo
if ($_SERVER["REQUEST_METHOD"] === "POST") {
  $correo = trim($_POST["correo"] ?? "");
  $pass = $_POST["contrasena"] ?? "";
  if (!csrf_valido($_POST["csrf"] ?? null)) {
    $error = "Sesión expirada, intenta de nuevo.";
  } else {
    if ($correo === "") {
      $errores["correo"] = "Escribe tu correo.";
    } elseif (!filter_var($correo, FILTER_VALIDATE_EMAIL)) {
      $errores["correo"] = "Correo electrónico no válido.";
    }
    if ($pass === "") {
      $errores["contrasena"] = "Escribe tu contraseña.";
    }

    if (!$errores) {
      $r = intentar_login($correo, $pass);
      if ($r["estado"] === "ok") {
        redirigir("perfil.php");
      }
      $error =
        $r["estado"] === "bloqueado" ? "Tu cuenta está bloqueada." . 
        ($r["motivo"] ? " Motivo: " . 
         $r["motivo"] : "") . 
        " Contacta a un administrador." : "Correo o contraseña incorrectos.";
    }
  }
}
?>
<!DOCTYPE html>
<html lang="es" data-bs-theme="dark">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>GameHub - Iniciar Sesión</title>
  <link href="https://fonts.googleapis.com/css2?family=Roboto:wght@300;400;500&display=swap" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link rel="stylesheet" href="css/style.css?v=<?= (int) @filemtime(__DIR__ . " /css/style.css" ) ?>">
</head>

<body>
  <div class="container min-vh-100 d-flex align-items-center justify-content-center py-4">
    <div class="card gh-auth">
      <div class="card-body p-4 p-md-5">
        <a class="gh-logo d-block text-center" href="index.php">🎮 GameHub</a>
        <h2 class="h4 fw-normal text-center mt-2 mb-4">Iniciar Sesión</h2>
        <?php if ($error): ?>
        <div class="alert alert-danger" role="alert">
          <?= e($error) ?>
        </div>
        <?php endif; ?>
        <form method="post" autocomplete="on">
          <?= csrf_input() ?>
          <div class="mb-3">
            <label class="form-label" for="correo">Correo electrónico</label>
            <input class="form-control<?= isset($errores[" correo"]) ? " is-invalid" : "" ?>" 
              type="email" 
              id="correo"
              name="correo" 
              placeholder="correo@ejemplo.com" 
              value="<?= e($_POST["correo"] ?? "" ) ?>" 
              required>
            <?php if (isset($errores["correo"])): ?>
            <div class="invalid-feedback">
              <?= e($errores["correo"]) ?>
            </div>
            <?php endif; ?>
          </div>
          <div class="mb-4">
            <label class="form-label" for="contrasena">Contraseña</label>
            <input class="form-control<?= isset($errores[" contrasena"]) ? " is-invalid" : "" ?>" 
              type="password"
              id="contrasena" 
              name="contrasena" 
              placeholder="********" 
              required>
            <?php if (isset($errores["contrasena"])): ?>
            <div class="invalid-feedback">
              <?= e($errores["contrasena"]) ?>
            </div>
            <?php endif; ?>
          </div>
          <button class="btn btn-gh w-100" type="submit">Ingresar</button>
        </form>
        <div class="d-flex flex-column align-items-center gap-2 mt-4">
          <a href="#">¿Olvidaste tu contraseña?</a>
          <a href="registro.php">Crear una cuenta nueva</a>
          <a href="index.php">← Volver al inicio</a>
        </div>
      </div>
    </div>
  </div>
</body>

</html>
