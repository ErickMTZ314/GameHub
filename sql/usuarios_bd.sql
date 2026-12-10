-- Usuarios de MariaDB de GameHub (ninguno es root). Se ejecuta UNA vez como administrador de MariaDB (root solo para instalar):
-- Requiere que ya exista la base `gamehub` (importa antes sql/gamehub.sql).
-- ANTES DE EJECUTAR: cambia 'TuClaveSegura' (4 veces) por tu contraseña y escribe la MISMA en config.php
-- (DB_PASS y la fila 'jugador' de BD_POR_ROL). Las otras claves son de DEMOSTRACIÓN: si las cambias, cámbialas también en config.php.

-- 1) gamehub: usuario de la aplicación (visitantes y jugadores). Consulta, registra, modifica y borra datos.
CREATE USER IF NOT EXISTS 'gamehub'@'127.0.0.1' IDENTIFIED BY 'TuClaveSegura';
CREATE USER IF NOT EXISTS 'gamehub'@'localhost' IDENTIFIED BY 'TuClaveSegura';
GRANT SELECT, INSERT, UPDATE, DELETE ON gamehub.* TO 'gamehub'@'127.0.0.1';
GRANT SELECT, INSERT, UPDATE, DELETE ON gamehub.* TO 'gamehub'@'localhost';

-- 2) gamehub_editor (lo usa el rol admin): consulta, registra y modifica datos; solo puede borrar favoritos y categorías; no cambia la estructura.
CREATE USER IF NOT EXISTS 'gamehub_editor'@'127.0.0.1' IDENTIFIED BY 'ClaveEditor1';
CREATE USER IF NOT EXISTS 'gamehub_editor'@'localhost' IDENTIFIED BY 'ClaveEditor1';
GRANT SELECT, INSERT, UPDATE ON gamehub.* TO 'gamehub_editor'@'127.0.0.1';
GRANT SELECT, INSERT, UPDATE ON gamehub.* TO 'gamehub_editor'@'localhost';
-- Las únicas dos operaciones DELETE que hace GameHub (quitar un favorito y reemplazar las categorías de un juego):
GRANT DELETE ON gamehub.favoritos        TO 'gamehub_editor'@'127.0.0.1';
GRANT DELETE ON gamehub.favoritos        TO 'gamehub_editor'@'localhost';
GRANT DELETE ON gamehub.juego_categorias TO 'gamehub_editor'@'127.0.0.1';
GRANT DELETE ON gamehub.juego_categorias TO 'gamehub_editor'@'localhost';

-- 3) gamehub_admin (lo usa el rol creador): control total de la base gamehub (tablas, datos, estructura). Sin GRANT OPTION: no puede dar permisos a otros.
CREATE USER IF NOT EXISTS 'gamehub_admin'@'127.0.0.1' IDENTIFIED BY 'ClaveAdmin1';
CREATE USER IF NOT EXISTS 'gamehub_admin'@'localhost' IDENTIFIED BY 'ClaveAdmin1';
GRANT ALL PRIVILEGES ON gamehub.* TO 'gamehub_admin'@'127.0.0.1';
GRANT ALL PRIVILEGES ON gamehub.* TO 'gamehub_admin'@'localhost';

FLUSH PRIVILEGES;
