<?php
$usuario_hdr = usuario_actual(); ?>
<!DOCTYPE html>
<html lang="es" data-bs-theme="dark">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title> <?= e($titulo ?? "GameHub") ?> </title>
  <?php if ($usuario_hdr): ?>
  <meta name="gh-csrf" content="<?= e(csrf_token()) ?>">
  <?php endif; ?>
  <link href="https://fonts.googleapis.com/css2?family=Roboto:wght@300;400;500&display=swap" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link rel="stylesheet" href="css/style.css?v=<?= (int) @filemtime(__DIR__ . " /../css/style.css") ?>">
</head>

<body>
  <nav class="navbar navbar-expand-md bg-black py-3">
    <div class="container-fluid px-4">
      <a class="navbar-brand fs-2 fw-normal text-info" href="index.php">🎮 GameHub</a>
      <button class="navbar-toggler" 
        type="button" 
        data-bs-toggle="collapse" 
        data-bs-target="#menuPrincipal"
        aria-controls="menuPrincipal" 
        aria-expanded="false" 
        aria-label="Abrir menú">
        <span class="navbar-toggler-icon"></span>
      </button>
      <div class="collapse navbar-collapse" id="menuPrincipal">
        <?php if (!empty($mostrar_busqueda)): ?>
        <form class="col-md-4 col-lg-3 mx-md-auto my-3 my-md-0" 
          method="get" 
          action="index.php" 
          role="search">
          <input data-bs-theme="light" 
            class="form-control" 
            type="search" 
            name="q" 
            placeholder="Buscar juego..." 
            value="<?= e($_GET[" q"] ?? "" ) ?>">
          <?php if (!empty($_GET["cat"])): ?>
          <input type="hidden" 
            name="cat" 
            value="<?= e($_GET[" cat"]) ?>">
          <?php endif; ?>
        </form>
        <?php endif; ?>
        <div class="d-flex flex-column flex-md-row gap-2 ms-md-auto">
          <a class="btn btn-dark" href="docs.php">📖 Documentación</a>
          <?php if ($usuario_hdr): ?>
          <a class="btn btn-dark" href="perfil.php">👤
            <?= e($usuario_hdr["nombre_usuario"]) ?>
          </a>
          <?php if (in_array($usuario_hdr["rol"], ["jugador", "creador"], true)): ?>
          <a class="btn btn-info" href="agregar-juego.php">+ Agregar Juego</a>
          <?php endif; ?>
          <?php else: ?>
          <a class="btn btn-dark" href="login.php">Iniciar Sesión</a>
          <a class="btn btn-info" href="agregar-juego.php">+ Agregar Juego</a>
          <?php endif; ?>
          <?php if (REQUIERE_CONEXION): ?><a class="btn btn-outline-secondary" href="desconectar.php"
            title="Cerrar la conexión a la base de datos">🔌 Desconectar</a>
          <?php endif; ?>
        </div>
      </div>
    </div>
  </nav>
