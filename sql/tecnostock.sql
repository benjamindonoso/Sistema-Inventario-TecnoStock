-- ============================================================================
-- Script SQL reproducible: Sistema de Inventario TecnoStock
-- Caso 1 - Sistemas de Información
-- Compatible con MySQL 8+ y MariaDB 10.4+ (XAMPP)
-- ============================================================================
-- Este script crea la base de datos desde cero, define las 4 tablas del modelo
-- relacional (usuario, categoria, producto, movimiento) con claves primarias,
-- claves foráneas, restricciones de integridad (UNIQUE, CHECK, NOT NULL) e
-- índices, e inserta datos iniciales de prueba para verificar el MVP.
-- ============================================================================

-- 1. Creación de la base de datos con soporte completo para caracteres UTF-8
--    (incluyendo tildes, ñ y símbolos monetarios).
DROP DATABASE IF EXISTS tecnostock_db;
CREATE DATABASE tecnostock_db
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE tecnostock_db;

-- ============================================================================
-- 2. Tabla: usuario
--    Almacena las cuentas de los encargados de inventario autorizados.
--    - clave: se almacena siempre hasheada con bcrypt (password_hash en PHP).
--    - estado: 1 = activo, 0 = inactivo (borrado lógico).
-- ============================================================================
CREATE TABLE usuario (
    id_usuario  INT AUTO_INCREMENT PRIMARY KEY,
    nombre      VARCHAR(100) NOT NULL,
    correo      VARCHAR(120) NOT NULL,
    clave       VARCHAR(255) NOT NULL,
    rol         ENUM('ADMINISTRADOR', 'VENDEDOR') NOT NULL DEFAULT 'VENDEDOR',
    estado      TINYINT(1) NOT NULL DEFAULT 1,
    creado_en   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,

    -- Restricción de unicidad: no pueden existir dos usuarios con el mismo correo
    CONSTRAINT uq_usuario_correo UNIQUE (correo),
    -- Restricción de dominio: estado solo puede ser 0 (inactivo) o 1 (activo)
    CONSTRAINT chk_usuario_estado CHECK (estado IN (0, 1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- 3. Tabla: categoria
--    Agrupa los accesorios tecnológicos (ej. Audio, Cargadores, Periféricos).
--    Normaliza el catálogo evitando repetir textos de categoría en producto.
-- ============================================================================
CREATE TABLE categoria (
    id_categoria INT AUTO_INCREMENT PRIMARY KEY,
    nombre       VARCHAR(80) NOT NULL,
    descripcion  VARCHAR(255) NULL,
    estado       TINYINT(1) NOT NULL DEFAULT 1,
    creado_en    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,

    -- Restricción de unicidad: evita categorías con nombres duplicados
    CONSTRAINT uq_categoria_nombre UNIQUE (nombre),
    -- Restricción de dominio: estado solo 0 o 1
    CONSTRAINT chk_categoria_estado CHECK (estado IN (0, 1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- 4. Tabla: producto
--    Entidad central del catálogo de TecnoStock.
--    Reglas de negocio protegidas a nivel de base de datos:
--    - RN1: codigo es UNIQUE (no puede repetirse).
--    - RN2: precio, stock_actual y stock_minimo no pueden ser negativos (>= 0).
--    - RN5: estado permite desactivar (0) sin eliminar físicamente el registro.
-- ============================================================================
CREATE TABLE producto (
    id_producto    INT AUTO_INCREMENT PRIMARY KEY,
    codigo         VARCHAR(30) NOT NULL,
    nombre         VARCHAR(120) NOT NULL,
    descripcion    TEXT NULL,
    precio         DECIMAL(10, 2) NOT NULL DEFAULT 0.00,
    stock_actual   INT NOT NULL DEFAULT 0,
    stock_minimo   INT NOT NULL DEFAULT 0,
    estado         TINYINT(1) NOT NULL DEFAULT 1,
    id_categoria   INT NOT NULL,
    creado_en      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    actualizado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    -- Regla de negocio 1: el código de producto no puede repetirse
    CONSTRAINT uq_producto_codigo UNIQUE (codigo),

    -- Regla de negocio 2: precio, stock actual y stock mínimo >= 0
    CONSTRAINT chk_producto_precio       CHECK (precio >= 0),
    CONSTRAINT chk_producto_stock_actual CHECK (stock_actual >= 0),
    CONSTRAINT chk_producto_stock_minimo CHECK (stock_minimo >= 0),
    CONSTRAINT chk_producto_estado       CHECK (estado IN (0, 1)),

    -- Integridad referencial: todo producto pertenece a una categoría válida.
    -- ON DELETE RESTRICT impide borrar una categoría que tiene productos.
    CONSTRAINT fk_producto_categoria
        FOREIGN KEY (id_categoria)
        REFERENCES categoria (id_categoria)
        ON UPDATE CASCADE
        ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Índices para acelerar búsquedas por nombre, categoría y estado/stock
CREATE INDEX idx_producto_nombre    ON producto (nombre);
CREATE INDEX idx_producto_categoria ON producto (id_categoria);
CREATE INDEX idx_producto_estado    ON producto (estado);

-- ============================================================================
-- 5. Tabla: movimiento
--    Registra el historial auditable de todas las entradas y salidas de stock.
--    Reglas de negocio protegidas a nivel de base de datos:
--    - RN2: cantidad debe ser estrictamente mayor que cero (> 0).
--    - RN3: registra fecha_hora, tipo, cantidad, id_producto e id_usuario.
--    - RN5: ON DELETE RESTRICT sobre producto impide la eliminación física de
--           un producto que ya posea movimientos registrados.
-- ============================================================================
CREATE TABLE movimiento (
    id_movimiento INT AUTO_INCREMENT PRIMARY KEY,
    fecha_hora    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    tipo          ENUM('ENTRADA', 'SALIDA') NOT NULL,
    cantidad      INT NOT NULL,
    observacion   VARCHAR(255) NULL,
    id_producto   INT NOT NULL,
    id_usuario    INT NOT NULL,

    -- Regla de negocio 2: la cantidad de un movimiento debe ser positiva (> 0)
    CONSTRAINT chk_movimiento_cantidad CHECK (cantidad > 0),

    -- Integridad referencial hacia producto (ON DELETE RESTRICT protege RN5)
    CONSTRAINT fk_movimiento_producto
        FOREIGN KEY (id_producto)
        REFERENCES producto (id_producto)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,

    -- Integridad referencial hacia usuario responsable (protege RN3)
    CONSTRAINT fk_movimiento_usuario
        FOREIGN KEY (id_usuario)
        REFERENCES usuario (id_usuario)
        ON UPDATE CASCADE
        ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Índices para consultas rápidas de historial por fecha, producto y tipo
CREATE INDEX idx_movimiento_fecha    ON movimiento (fecha_hora);
CREATE INDEX idx_movimiento_producto ON movimiento (id_producto);
CREATE INDEX idx_movimiento_tipo     ON movimiento (tipo);

-- ============================================================================
-- 6. Tabla: auditoria
--    Bitácora inmutable de todos los eventos realizados por administradores y
--    vendedores en el sistema (login, logout, creación, edición, desactivación
--    y movimientos de stock) para trazabilidad y monitoreo en tiempo real.
-- ============================================================================
CREATE TABLE auditoria (
    id_auditoria INT AUTO_INCREMENT PRIMARY KEY,
    fecha_hora   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    id_usuario   INT NOT NULL,
    rol_usuario  ENUM('ADMINISTRADOR', 'VENDEDOR') NOT NULL,
    modulo       VARCHAR(40) NOT NULL,
    accion       VARCHAR(30) NOT NULL,
    registro_id  INT NULL,
    detalle      VARCHAR(500) NOT NULL,
    ip_cliente   VARCHAR(45) NULL,

    -- Integridad referencial hacia el usuario que ejecutó la acción
    CONSTRAINT fk_auditoria_usuario
        FOREIGN KEY (id_usuario)
        REFERENCES usuario (id_usuario)
        ON UPDATE CASCADE
        ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Índices para acelerar las consultas en tiempo real y los filtros de auditoría
CREATE INDEX idx_auditoria_fecha   ON auditoria (fecha_hora);
CREATE INDEX idx_auditoria_usuario ON auditoria (id_usuario);
CREATE INDEX idx_auditoria_rol     ON auditoria (rol_usuario);
CREATE INDEX idx_auditoria_modulo  ON auditoria (modulo);
CREATE INDEX idx_auditoria_accion  ON auditoria (accion);

-- ============================================================================
-- 7. Datos iniciales de prueba (Seed Data)
--    Permiten probar el sistema inmediatamente después de importar el script.
-- ============================================================================

-- Usuarios de prueba (contraseñas cifradas con bcrypt compatible con PHP 8):
--   1) admin@tecnostock.cl      -> admin123      (ADMINISTRADOR)
--   2) encargado@tecnostock.cl  -> encargado123  (VENDEDOR)
INSERT INTO usuario (nombre, correo, clave, rol, estado) VALUES
('Administrador TecnoStock', 'admin@tecnostock.cl', '$2y$10$9DVmkNNScUksJj00WiVbfuOWPYd4eATVjYzE9H660.vOGCFn5jlva', 'ADMINISTRADOR', 1),
('Camila Rojas (Vendedora)', 'encargado@tecnostock.cl', '$2y$10$ncCLS5KE3gqd.uT4t53onOX71LYUeex4SK0x3Isl.012UR9QWyPle', 'VENDEDOR', 1);

-- Categorías iniciales de accesorios tecnológicos
INSERT INTO categoria (nombre, descripcion, estado) VALUES
('Audio', 'Audífonos inalámbricos, parlantes Bluetooth y micrófonos.', 1),
('Cargadores y Cables', 'Cargadores rápidos USB-C, cables reforzados y adaptadores.', 1),
('Periféricos', 'Mouse, teclados mecánicos, mousepads y hubs USB.', 1),
('Protección y Fundas', 'Carcasas antigolpes, láminas de vidrio templado y bolsos.', 1),
('Almacenamiento', 'Pendrives, tarjetas microSD y discos SSD externos.', 1);

-- Productos iniciales (incluye casos normales, casos con stock bajo y 1 inactivo
-- para demostrar todas las funcionalidades del MVP desde el primer ingreso)
INSERT INTO producto (codigo, nombre, descripcion, precio, stock_actual, stock_minimo, estado, id_categoria) VALUES
('AUD-001', 'Audífonos Bluetooth Pro ANC', 'Audífonos inalámbricos con cancelación activa de ruido y estuche de carga USB-C.', 34990.00, 15, 5, 1, 1),
('AUD-002', 'Parlante Portátil Mini Bass', 'Parlante resistente al agua IPX5 con 10 horas de batería.', 19990.00, 3, 6, 1, 1),
('CAR-001', 'Cargador Rápido USB-C 30W GaN', 'Cargador compacto con tecnología GaN compatible con carga rápida PD.', 14990.00, 22, 8, 1, 2),
('CAR-002', 'Cable USB-C a USB-C 2m Trenzado', 'Cable de nylon reforzado soporta hasta 60W de potencia.', 6990.00, 4, 10, 1, 2),
('PER-001', 'Mouse Inalámbrico Ergonómico', 'Mouse recargable silencioso con receptor USB y conexión Bluetooth.', 16990.00, 12, 5, 1, 3),
('PER-002', 'Hub USB-C 7 en 1 HDMI 4K', 'Adaptador multipuerto con HDMI 4K, 3 puertos USB 3.0 y lector SD.', 24990.00, 2, 5, 1, 3),
('PRO-001', 'Lámina Vidrio Templado 9H Universal', 'Protector de pantalla resistente a rayaduras y golpes.', 4990.00, 30, 10, 1, 4),
('ALM-001', 'Pendrive 64GB USB 3.2 Metálico', 'Memoria flash de alta velocidad con cuerpo metálico compacto.', 8990.00, 18, 6, 1, 5),
('PER-099', 'Teclado USB Clásico (Descontinuado)', 'Modelo anterior retirado del catálogo comercial.', 9990.00, 0, 2, 0, 3);

-- Movimientos iniciales coherentes con el stock actual de algunos productos
INSERT INTO movimiento (fecha_hora, tipo, cantidad, observacion, id_producto, id_usuario) VALUES
(DATE_SUB(NOW(), INTERVAL 5 DAY), 'ENTRADA', 20, 'Compra inicial a proveedor mayorista', 1, 1),
(DATE_SUB(NOW(), INTERVAL 3 DAY), 'SALIDA',  5,  'Venta tienda física lote #101', 1, 1),
(DATE_SUB(NOW(), INTERVAL 4 DAY), 'ENTRADA', 10, 'Reposición de inventario mensual', 2, 1),
(DATE_SUB(NOW(), INTERVAL 1 DAY), 'SALIDA',  7,  'Venta pedido online #204', 2, 2),
(DATE_SUB(NOW(), INTERVAL 2 DAY), 'ENTRADA', 15, 'Ingreso de stock cables trenzados', 4, 2),
(DATE_SUB(NOW(), INTERVAL 1 DAY), 'SALIDA',  11, 'Despacho a cliente corporativo', 4, 1),
(DATE_SUB(NOW(), INTERVAL 2 DAY), 'ENTRADA', 8,  'Recepción de hubs USB-C', 6, 1),
(DATE_SUB(NOW(), INTERVAL 6 HOUR), 'SALIDA', 6,  'Ventas del día', 6, 2);

-- Registros iniciales en la bitácora de auditoría para demostración inmediata
INSERT INTO auditoria (fecha_hora, id_usuario, rol_usuario, modulo, accion, registro_id, detalle, ip_cliente) VALUES
(DATE_SUB(NOW(), INTERVAL 2 DAY), 1, 'ADMINISTRADOR', 'PRODUCTOS', 'CREAR', 1, 'Registró producto AUD-001 (Audífonos Bluetooth Pro ANC) con precio $34.990 y stock inicial 15.', '127.0.0.1'),
(DATE_SUB(NOW(), INTERVAL 1 DAY), 2, 'VENDEDOR', 'MOVIMIENTOS', 'SALIDA', 2, 'Registró SALIDA de 7 u. en AUD-002 (Parlante Portátil Mini Bass). Stock: 10 -> 3.', '127.0.0.1'),
(DATE_SUB(NOW(), INTERVAL 6 HOUR), 2, 'VENDEDOR', 'MOVIMIENTOS', 'SALIDA', 6, 'Registró SALIDA de 6 u. en PER-002 (Hub USB-C 7 en 1 HDMI 4K). Stock: 8 -> 2.', '127.0.0.1');
