-- ============================================================
-- BD/ACTUALIZACION.SQL — solo para quien YA tenía la base importada
-- Pestaña "SQL" de phpMyAdmin, con la base torreswood seleccionada.
-- (Si importas de cero bd/torreswood.sql, este archivo no hace falta.)
-- ============================================================
USE torreswood;

CREATE TABLE IF NOT EXISTS IntentoLogin (
  id_intento INT AUTO_INCREMENT PRIMARY KEY,
  correo     VARCHAR(255) NOT NULL,
  ip         VARCHAR(45)  NOT NULL,
  fecha      DATETIME     NOT NULL,
  INDEX (correo, fecha),
  INDEX (ip, fecha)
) ENGINE=InnoDB;

-- Si tu tabla Usuario o ProductoMadera es antigua, descomenta estas dos líneas:
-- ALTER TABLE Usuario ADD COLUMN activo TINYINT NOT NULL DEFAULT 1;
-- ALTER TABLE ProductoMadera ADD COLUMN imagen VARCHAR(255) NULL;
