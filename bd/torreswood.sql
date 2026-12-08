-- ============================================================
-- BD/TORRESWOOD.SQL — base de datos del Aserradero Torres
-- Se importa desde phpMyAdmin (XAMPP): pestaña "Importar".
-- ============================================================
SET NAMES utf8mb4;

CREATE DATABASE IF NOT EXISTS torreswood
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_general_ci;

USE torreswood;

-- Borramos en orden inverso para no chocar con las llaves foráneas
DROP TABLE IF EXISTS IntentoLogin;
DROP TABLE IF EXISTS MovimientoInventario;
DROP TABLE IF EXISTS DetalleVenta;
DROP TABLE IF EXISTS Venta;
DROP TABLE IF EXISTS DetalleCotizacion;
DROP TABLE IF EXISTS Cotizacion;
DROP TABLE IF EXISTS ProductoMadera;
DROP TABLE IF EXISTS Categoria;
DROP TABLE IF EXISTS Usuario;
DROP TABLE IF EXISTS Rol;

CREATE TABLE Rol (
  id_rol      INT AUTO_INCREMENT PRIMARY KEY,
  nombre      VARCHAR(100) NOT NULL,
  descripcion VARCHAR(255)
) ENGINE=InnoDB;

CREATE TABLE Usuario (
  id_usuario INT AUTO_INCREMENT PRIMARY KEY,
  nombre     VARCHAR(150) NOT NULL,
  correo     VARCHAR(255) NOT NULL UNIQUE,      -- un correo = una cuenta
  contrasena VARCHAR(255) NOT NULL,             -- aquí se guarda el HASH, no la clave
  telefono   VARCHAR(30)  NOT NULL,
  activo     TINYINT NOT NULL DEFAULT 1,        -- 1 = activo, 0 = desactivado
  id_rol     INT NOT NULL,
  FOREIGN KEY (id_rol) REFERENCES Rol(id_rol)
) ENGINE=InnoDB;

CREATE TABLE Categoria (
  id_categoria INT AUTO_INCREMENT PRIMARY KEY,
  nombre       VARCHAR(100) NOT NULL
) ENGINE=InnoDB;

CREATE TABLE ProductoMadera (
  id_producto  INT AUTO_INCREMENT PRIMARY KEY,
  tipo_madera  VARCHAR(100) NOT NULL,
  dimensiones  VARCHAR(100) NOT NULL,
  precio       DECIMAL(12,2) NOT NULL,
  stock_piezas INT NOT NULL DEFAULT 0,
  stock_minimo INT NOT NULL DEFAULT 0,
  estado       VARCHAR(30) NOT NULL DEFAULT 'Activo',   -- Activo u Oculto
  imagen       VARCHAR(255) NULL,                       -- nombre del archivo dentro de la carpeta imagenes/
  id_categoria INT NOT NULL,
  FOREIGN KEY (id_categoria) REFERENCES Categoria(id_categoria)
) ENGINE=InnoDB;

CREATE TABLE Cotizacion (
  id_cotizacion   INT AUTO_INCREMENT PRIMARY KEY,
  fecha           DATE NOT NULL,
  estado          VARCHAR(30) NOT NULL DEFAULT 'Pendiente',
  subtotal        DECIMAL(12,2) NOT NULL,
  costo_flete     DECIMAL(12,2) NOT NULL DEFAULT 0,
  direccion_envio VARCHAR(255) NOT NULL,
  total           DECIMAL(12,2) NOT NULL,
  id_usuario      INT NOT NULL,
  FOREIGN KEY (id_usuario) REFERENCES Usuario(id_usuario)
) ENGINE=InnoDB;

CREATE TABLE DetalleCotizacion (
  id_detalle      INT AUTO_INCREMENT PRIMARY KEY,
  id_cotizacion   INT NOT NULL,
  id_producto     INT NOT NULL,
  cantidad_piezas INT NOT NULL,
  precio_unitario DECIMAL(12,2) NOT NULL,
  FOREIGN KEY (id_cotizacion) REFERENCES Cotizacion(id_cotizacion),
  FOREIGN KEY (id_producto)   REFERENCES ProductoMadera(id_producto)
) ENGINE=InnoDB;

CREATE TABLE Venta (
  id_venta      INT AUTO_INCREMENT PRIMARY KEY,
  fecha         DATE NOT NULL,
  total         DECIMAL(12,2) NOT NULL,
  id_cotizacion INT NOT NULL UNIQUE,            -- una cotización genera una sola venta
  id_usuario    INT NOT NULL,                   -- vendedor que aprobó
  FOREIGN KEY (id_cotizacion) REFERENCES Cotizacion(id_cotizacion),
  FOREIGN KEY (id_usuario)    REFERENCES Usuario(id_usuario)
) ENGINE=InnoDB;

CREATE TABLE DetalleVenta (
  id_detalle      INT AUTO_INCREMENT PRIMARY KEY,
  id_venta        INT NOT NULL,
  id_producto     INT NOT NULL,
  cantidad_piezas INT NOT NULL,
  precio_unitario DECIMAL(12,2) NOT NULL,
  FOREIGN KEY (id_venta)    REFERENCES Venta(id_venta),
  FOREIGN KEY (id_producto) REFERENCES ProductoMadera(id_producto)
) ENGINE=InnoDB;

CREATE TABLE MovimientoInventario (
  id_movimiento   INT AUTO_INCREMENT PRIMARY KEY,
  tipo_movimiento VARCHAR(30) NOT NULL,         -- Entrada o Salida
  cantidad_piezas INT NOT NULL,
  motivo          VARCHAR(255) NOT NULL,
  fecha           DATETIME NOT NULL,
  id_producto     INT NOT NULL,
  id_usuario      INT NOT NULL,
  FOREIGN KEY (id_producto) REFERENCES ProductoMadera(id_producto),
  FOREIGN KEY (id_usuario)  REFERENCES Usuario(id_usuario)
) ENGINE=InnoDB;

-- Intentos fallidos de inicio de sesión (bloqueo temporal tras 5 fallos en 10 minutos)
CREATE TABLE IntentoLogin (
  id_intento INT AUTO_INCREMENT PRIMARY KEY,
  correo     VARCHAR(255) NOT NULL,
  ip         VARCHAR(45)  NOT NULL,
  fecha      DATETIME     NOT NULL,
  INDEX (correo, fecha),
  INDEX (ip, fecha)
) ENGINE=InnoDB;

-- ---------------- DATOS DE PRUEBA ----------------
INSERT INTO Rol (nombre, descripcion) VALUES
  ('Administrador', 'Administra productos, inventario, usuarios y reportes'),
  ('Vendedor',      'Revisa y aprueba cotizaciones, registra salidas'),
  ('Cliente',       'Consulta el catálogo y solicita cotizaciones');

-- Contraseñas de prueba: admin123, vendedor123 y cliente123
INSERT INTO Usuario (nombre, correo, contrasena, telefono, id_rol) VALUES
  ('José Luis Torres',   'dueno@torreswood.com',    '$2b$12$YuecUqsgzlQnlcC4KvaWc.5Caspx1RLfroVIyzpXuOSaGoKwYUDjO',    '7861177459', 1),
  ('Vendedor de prueba', 'vendedor@torreswood.com', '$2b$12$xWa2sKNlNJv59k9FG9VqwO8OaTLosKjLvWIyPiQCjj.IYGRkiBLGy', '7860000001', 2),
  ('Cliente de prueba',  'cliente@torreswood.com',  '$2b$12$8N.XFHaTFwaZmAyhqbkzvOmXCZ3JxSPHNng26m6FSuetIXaP5m28a',  '7860000002', 3);

INSERT INTO Categoria (nombre) VALUES ('Tabla'), ('Polín'), ('Viga');

INSERT INTO ProductoMadera (tipo_madera, dimensiones, precio, stock_piezas, stock_minimo, estado, id_categoria) VALUES
  ('Pino', '4 pulgadas',  85,  120, 20, 'Activo', 1),
  ('Pino', '8 pulgadas',  160, 80,  15, 'Activo', 1),
  ('Pino', '10 pulgadas', 210, 0,   5,  'Activo', 1),
  ('Pino', '12 pulgadas', 260, 40,  10, 'Activo', 1),
  ('Pino', 'Polín 4x4',   120, 60,  10, 'Activo', 2);
