-- Datos de PRUEBA (solo para desarrollo). Contraseña de las tres cuentas: Demo12345
-- Ejecutar después de gamehub.sql. No usar en producción.
USE gamehub;

INSERT IGNORE INTO usuarios (nombre_usuario, correo, contrasena, rol) VALUES
 ('creador', 'creador@gamehub.test', '$2y$10$f1dXk7jtnhWQpt6J3VsVGu06KKKy3r9a19ixad8x.maHtZ7boz3Gy', 'creador'),
 ('admin',   'admin@gamehub.test',   '$2y$10$f1dXk7jtnhWQpt6J3VsVGu06KKKy3r9a19ixad8x.maHtZ7boz3Gy', 'admin'),
 ('ana',     'ana@gamehub.test',     '$2y$10$f1dXk7jtnhWQpt6J3VsVGu06KKKy3r9a19ixad8x.maHtZ7boz3Gy', 'jugador');

INSERT INTO juegos (titulo, descripcion, motor, categoria, portada, ruta_juego, estado, id_usuario)
SELECT 'Mina de Oro', 'Clicker de ejemplo que usa el SDK: guarda nivel, oro y puntajes.', 'HTML5', 'Arcade',
       'portadas/ejemplo-clicker.svg', 'games/ejemplo-clicker/', 'aprobado', id_usuario
FROM usuarios WHERE nombre_usuario = 'ana'
AND NOT EXISTS (SELECT 1 FROM juegos WHERE ruta_juego = 'games/ejemplo-clicker/');

INSERT INTO juegos (titulo, descripcion, motor, categoria, portada, ruta_juego, estado, id_usuario)
SELECT 'Laberinto Neón', 'Juego de prueba pendiente de revisión para el panel del administrador.', 'HTML5', 'Puzzle',
       NULL, 'games/laberinto-neon/', 'pendiente', id_usuario
FROM usuarios WHERE nombre_usuario = 'ana'
AND NOT EXISTS (SELECT 1 FROM juegos WHERE ruta_juego = 'games/laberinto-neon/');

-- Categorías de los juegos de ejemplo (género + PC)
INSERT IGNORE INTO juego_categorias (id_juego, categoria) SELECT id_juego, categoria FROM juegos;
INSERT IGNORE INTO juego_categorias (id_juego, categoria) SELECT id_juego, 'PC' FROM juegos;
