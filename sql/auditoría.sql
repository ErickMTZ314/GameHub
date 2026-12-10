-- Tabla de auditoría de GameHub. Ejecutar una vez sobre la base `gamehub`.
-- Es de solo-agregar: la aplicación únicamente hace INSERT y SELECT sobre ella.
USE gamehub;

CREATE TABLE IF NOT EXISTS auditoria (
  id_auditoria BIGINT AUTO_INCREMENT PRIMARY KEY,
  id_usuario   INT NULL,                       -- quién actuó (NULL: anónimo / intento fallido)
  rol_usuario  VARCHAR(20) NULL,               -- rol en ese momento (copia histórica)
  accion       VARCHAR(40) NOT NULL,           -- login_ok, juego_aprobado, ...
  entidad      VARCHAR(30) NULL,               -- 'juego', 'usuario', ...
  id_entidad   INT NULL,
  detalles     JSON NULL,                      -- contexto (nunca contraseñas ni tokens)
  ip           VARCHAR(45) NULL,
  user_agent   VARCHAR(255) NULL,
  fecha        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_aud_fecha (fecha),
  INDEX idx_aud_usuario (id_usuario),
  INDEX idx_aud_accion (accion),
  -- SET NULL (no CASCADE): si se borra un usuario, su historial se conserva
  FOREIGN KEY (id_usuario) REFERENCES usuarios(id_usuario) ON DELETE SET NULL
) ENGINE=InnoDB;
