CREATE DATABASE IF NOT EXISTS gamehub CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE gamehub;

CREATE TABLE IF NOT EXISTS usuarios (
  id_usuario INT AUTO_INCREMENT PRIMARY KEY,
  nombre_usuario VARCHAR(30) NOT NULL UNIQUE,
  correo VARCHAR(120) NOT NULL UNIQUE,
  contrasena VARCHAR(255) NOT NULL,
  rol ENUM('jugador','admin','creador') NOT NULL DEFAULT 'jugador',
  fecha_registro DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  bloqueado TINYINT(1) NOT NULL DEFAULT 0,
  motivo_bloqueo VARCHAR(255) NULL,
  fecha_bloqueo DATETIME NULL,
  bloqueado_por INT NULL,
  KEY idx_usuarios_rol (rol, bloqueado),
  FOREIGN KEY (bloqueado_por) REFERENCES usuarios(id_usuario) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS jugadores (
  id_jugador INT AUTO_INCREMENT PRIMARY KEY,
  id_usuario INT NULL,
  token_invitado CHAR(32) NULL UNIQUE,
  tipo ENUM('usuario','invitado') NOT NULL,
  fecha_creacion DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  ultima_actividad DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (id_usuario) REFERENCES usuarios(id_usuario) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS juegos (
  id_juego INT AUTO_INCREMENT PRIMARY KEY,
  titulo VARCHAR(100) NOT NULL,
  descripcion TEXT,
  motor ENUM('HTML5','Godot Web','Unity WebGL') NOT NULL DEFAULT 'HTML5',
  categoria VARCHAR(30) NOT NULL,
  portada VARCHAR(255) NULL,
  ruta_juego VARCHAR(255) NOT NULL,
  estado ENUM('pendiente','aprobado','rechazado') NOT NULL DEFAULT 'pendiente',
  id_usuario INT NOT NULL,
  fecha_subida DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  activo TINYINT(1) NOT NULL DEFAULT 1,
  KEY idx_juegos_catalogo (estado, activo, categoria),
  KEY idx_juegos_usuario (id_usuario, estado),
  FOREIGN KEY (id_usuario) REFERENCES usuarios(id_usuario) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Varias categorías por juego: géneros (Arcade, Puzzle, Plataformas, Aventura) y dispositivos (PC, Móvil).
CREATE TABLE IF NOT EXISTS juego_categorias (
  id_juego  INT         NOT NULL,
  categoria VARCHAR(30) NOT NULL,
  PRIMARY KEY (id_juego, categoria),
  KEY idx_juego_categorias_cat (categoria, id_juego),
  FOREIGN KEY (id_juego) REFERENCES juegos(id_juego) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS revisiones (
  id_revision INT AUTO_INCREMENT PRIMARY KEY,
  id_juego INT NOT NULL,
  observaciones TEXT,
  fecha_revision DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (id_juego) REFERENCES juegos(id_juego) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS progreso_juegos (
  id_progreso INT AUTO_INCREMENT PRIMARY KEY,
  id_jugador INT NOT NULL,
  id_juego INT NOT NULL,
  datos JSON NOT NULL,
  fecha_actualizacion DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_progreso (id_jugador, id_juego),
  FOREIGN KEY (id_jugador) REFERENCES jugadores(id_jugador) ON DELETE CASCADE,
  FOREIGN KEY (id_juego) REFERENCES juegos(id_juego) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS puntuaciones (
  id_puntuacion INT AUTO_INCREMENT PRIMARY KEY,
  id_jugador INT NOT NULL,
  id_juego INT NOT NULL,
  puntaje INT NOT NULL,
  fecha DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_puntuaciones_ranking (id_juego, puntaje),
  FOREIGN KEY (id_jugador) REFERENCES jugadores(id_jugador) ON DELETE CASCADE,
  FOREIGN KEY (id_juego) REFERENCES juegos(id_juego) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS favoritos (
  id_favorito INT AUTO_INCREMENT PRIMARY KEY,
  id_jugador INT NOT NULL,
  id_juego INT NOT NULL,
  fecha_agregado DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_fav (id_jugador, id_juego),
  FOREIGN KEY (id_jugador) REFERENCES jugadores(id_jugador) ON DELETE CASCADE,
  FOREIGN KEY (id_juego) REFERENCES juegos(id_juego) ON DELETE CASCADE
) ENGINE=InnoDB;
