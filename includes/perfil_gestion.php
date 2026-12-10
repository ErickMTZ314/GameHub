<?php
// Paneles de gestión para admin y creador (se incluyen desde perfil.php). Los llena js/perfil.js con fetch a la API.
?>
  <section class="card gh-panel mb-4" id="cuentas">
  <div class="card-body p-4">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
      <h2 class="mb-0">Cuentas de usuario</h2>
      <span class="text-secondary" id="cuentas-total"></span>
    </div>
    <form class="row g-2 mb-4" id="form-cuentas" role="search">
      <div class="col-12 col-md-4">
        <input class="form-control" 
          type="search" 
          name="q" 
          maxlength="60"
          placeholder="Nombre o correo" 
          aria-label="Buscar cuenta">
      </div>
      <div class="col-6 col-md-3">
        <select class="form-select" name="rol" aria-label="Rol">
          <option value="">Todos los roles</option>
          <option value="jugador">Jugador</option>
          <option value="admin">Administrador</option>
          <option value="creador">Creador</option>
        </select>
      </div>
      <div class="col-6 col-md-3">
        <select class="form-select" name="estado" aria-label="Estado de la cuenta">
          <option value="">Activas y bloqueadas</option>
          <option value="activo">Solo activas</option>
          <option value="bloqueado">Solo bloqueadas</option>
        </select>
      </div>
      <div class="col-12 col-md-2">
        <button class="btn btn-gh w-100" type="submit">
          Filtrar
        </button>
      </div>
    </form>
    <div id="cuentas-aviso" class="text-center text-secondary my-4" role="status" aria-live="polite"></div>
    <div class="table-responsive d-none" id="cuentas-tabla">
      <table class="table table-hover align-middle small mb-0 gh-tabla-transparente">
        <thead>
          <tr>
            <th>Usuario</th>
            <th>Rol</th>
            <th>Registro</th>
            <th>Estado</th>
            <th class="text-end">Acción</th>
          </tr>
        </thead>
        <tbody id="cuentas-cuerpo"></tbody>
      </table>
    </div>
    <nav class="mt-3 d-none" id="cuentas-paginas" aria-label="Paginación de cuentas">
      <ul class="pagination pagination-sm justify-content-center flex-wrap mb-0"></ul>
    </nav>
  </div>
</section>

<section class="card gh-panel mb-4" id="reporte">
  <div class="card-body p-4">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
      <h2 class="mb-0">Reporte de juegos</h2>
      <span class="text-secondary" id="reporte-totales"></span>
    </div>
    <form class="row g-2 mb-4" id="form-reporte">
      <div class="col-6 col-md-3">
        <select class="form-select" name="estado" aria-label="Estado">
          <option value="">Todos los estados</option>
          <option value="aprobado">Aprobado</option>
          <option value="pendiente">Pendiente</option>
          <option value="rechazado">Rechazado</option>
        </select>
      </div>
      <div class="col-6 col-md-3">
        <select class="form-select" name="motor" aria-label="Motor">
          <option value="">Todos los motores</option>
          <?php foreach (MOTORES_JUEGO as $m): ?>
          <option value="<?= e($m) ?>">
            <?= e($m) ?>
          </option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-6 col-md-3">
        <select class="form-select" name="categoria" aria-label="Categoría">
          <option value="">Todas las categorías</option>
          <?php foreach (TODAS_CATEGORIAS as $c): ?>
          <option value="<?= e($c) ?>">
            <?= e($c) ?>
          </option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-6 col-md-3 d-flex align-items-center">
        <div class="form-check">
          <input class="form-check-input" 
            type="checkbox" 
            name="bajas" 
            value="si" 
            id="rep-bajas">
          <label class="form-check-label" for="rep-bajas">Incluir bajas</label>
        </div>
      </div>
      <div class="col-6 col-md-3">
        <input class="form-control" 
          type="date" 
          name="desde" 
          aria-label="Desde">
      </div>
      <div class="col-6 col-md-3">
        <input class="form-control" 
          type="date" 
          name="hasta" 
          aria-label="Hasta">
      </div>
      <div class="col-12 col-md-3">
        <button class="btn btn-gh w-100" type="submit">
          Generar reporte
        </button>
      </div>
    </form>
    <div id="reporte-aviso" 
      class="text-center text-secondary my-4" 
      role="status" 
      aria-live="polite">
    </div>
    <div class="table-responsive d-none" id="reporte-tabla">
      <table class="table table-hover align-middle small mb-0 gh-tabla-transparente">
        <thead>
          <tr>
            <th>Juego</th>
            <th>Autor</th>
            <th>Motor</th>
            <th>Categorías</th>
            <th>Estado</th>
            <th class="text-end">Partidas</th>
            <th class="text-end">Jugadores</th>
            <th class="text-end">Mejor</th>
            <th class="text-end">Prom.</th>
            <th class="text-end">★</th>
            <th class="text-end">Acción</th>
          </tr>
        </thead>
        <tbody id="reporte-cuerpo"></tbody>
      </table>
    </div>
  </div>
</section>
