<?php
require __DIR__ . "/config.php";

$mensaje = "";
$tipo = "info";
$conectado = !empty($_SESSION["conn"]);
$v = [
  "host" => "127.0.0.1",
  "port" => "3306",
  "db" => "gamehub",
  "user" => "",
  "pass" => "",
];

if ($_SERVER["REQUEST_METHOD"] === "POST") {
  $accion = $_POST["accion"] ?? "";
  if (!csrf_valido($_POST["csrf"] ?? null)) {
    $mensaje = "Sesión expirada, intenta de nuevo.";
    $tipo = "danger";
  } else {
    if ($accion === "defecto") {
      $c = [
        "host" => DB_HOST,
        "port" => (string) DB_PORT,
        "db" => DB_NAME,
        "user" => DB_USER,
        "pass" => DB_PASS,
      ];
    } else {
      $c = [
        "host" => trim($_POST["host"] ?? ""),
        "port" => trim($_POST["port"] ?? ""),
        "db" => trim($_POST["db"] ?? ""),
        "user" => trim($_POST["user"] ?? ""),
        "pass" => (string) ($_POST["pass"] ?? ""),
      ];
    }
    $v = [
      "host" => $c["host"],
      "port" => $c["port"],
      "db" => $c["db"],
      "user" => $accion === "defecto" ? "" : $c["user"],
      "pass" => "",
    ];
    if ($err = conexion_validar($c)) {
      $mensaje = $err;
      $tipo = "danger";
    } else {
      try {
        $pdo = conexion_abrir($c);
        $info = $pdo->query("SELECT VERSION() AS version")->fetch();
        if ($accion === "probar") {
          $mensaje =
            "✓ Conexión exitosa (servidor " .
            $info["version"] .
            '). Aún no estás conectado: pulsa "Conectar".';
          $tipo = "success";
        } else {
          // conectar / defecto
          session_regenerate_id(true);
          $_SESSION["conn"] = $c;
          redirigir("index.php");
        }
      } catch (Throwable $ex) {
        $mensaje = "X " . conexion_mensaje_error($ex);
        $tipo = "danger";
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
  <title>GameHub - Conexión</title>
  <link href="https://fonts.googleapis.com/css2?family=Roboto:wght@300;400;500&display=swap" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link rel="stylesheet" href="css/style.css?v=<?= (int) @filemtime(__DIR__ . " /css/style.css" ) ?>">
</head>

<body>
  <div class="container min-vh-100 d-flex align-items-center justify-content-center py-4">
    <div class="card gh-auth">
      <div class="card-body p-4 p-md-5">
        <div class="gh-logo d-block text-center">🎮 GameHub</div>
        <h2 class="h4 fw-normal text-center mt-2 mb-1">Conexión a la base de datos</h2>
        <p class="text-secondary text-center small mb-4">Sistema gestor de juegos. Conéctate para continuar.</p>

        <?php if ($mensaje): ?>
        <div class="alert alert-<?= e($tipo) ?>" role="alert">
          <?= e($mensaje) ?>
        </div>
        <?php endif; ?>

        <?php if ($conectado): ?>
        <div class="alert alert-success">Ya estás conectado a <strong>
            <?= e($_SESSION["conn"]["db"]) ?>
          </strong> como <strong>
            <?= e($_SESSION["conn"]["user"]) ?>
          </strong>.</div>
        <a class="btn btn-gh w-100 mb-2" href="index.php">Ir al sistema</a>
        <a class="btn btn-outline-secondary w-100" href="desconectar.php">🔌 Desconectar</a>
        <?php else: ?>
        <form method="post" autocomplete="off">
          <?= csrf_input() ?>
          <div class="row g-2 mb-3">
            <div class="col-8">
              <label class="form-label" for="host">Servidor</label>
              <input class="form-control" 
                id="host" 
                name="host" 
                maxlength="100" 
                value="<?= e($v[" host"] ) ?>" 
                placeholder="127.0.0.1" 
                required>
            </div>
            <div class="col-4">
              <label class="form-label" for="port">Puerto</label>
              <input class="form-control" 
                id="port" 
                name="port" 
                inputmode="numeric" 
                maxlength="5" 
                value="<?= e($v[" port"] ) ?>" 
                placeholder="3306" 
                required>
            </div>
          </div>
          <div class="mb-3">
            <label class="form-label" for="db">Base de datos</label>
            <input class="form-control" 
              id="db" 
              name="db" 
              maxlength="64" 
              value="<?= e($v[" db"] ) ?>" 
              placeholder="gamehub" 
              required>
          </div>
          <div class="mb-3">
            <label class="form-label" for="user">Usuario</label>
            <input class="form-control" 
              id="user" 
              name="user" 
              maxlength="80" 
              value="<?= e($v[" user"] ) ?>" 
              placeholder="gamehub" 
              required>
          </div>
          <div class="mb-4">
            <label class="form-label" for="pass">Contraseña</label>
            <input class="form-control" 
              type="password" 
              id="pass" 
              name="pass" 
              placeholder="********"
              autocomplete="new-password">
          </div>
          <div class="d-grid gap-2">
            <button class="btn btn-outline-info" 
              type="submit" 
              name="accion" 
              value="probar">
              Probar conexión
            </button>
            <button class="btn btn-gh" 
              type="submit" 
              name="accion" 
              value="conectar">
              Conectar
            </button>
            <button class="btn btn-outline-secondary" 
              type="submit" 
              name="accion" 
              value="defecto" 
              formnovalidate>
              Usar conexión por defecto
            </button>
          </div>
        </form>
        <p class="text-secondary small text-center mt-3 mb-0">No se permite el usuario <code>root</code>.</p>
        <?php endif; ?>
      </div>
    </div>
  </div>
</body>

</html>
