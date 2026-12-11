-- ============================================================================
-- SISTEMA WEB DE GESTIÓN Y TRAZABILIDAD PRODUCTIVA - CASO KOTODUO (ES3)
-- Motor: MariaDB 10.5+ / MySQL 8.0+ (InnoDB - 3FN)
-- ============================================================================

CREATE DATABASE IF NOT EXISTS kotoduo_taller CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE kotoduo_taller;

-- 1. ROLES (RBAC)
CREATE TABLE roles (
    id_rol INT AUTO_INCREMENT PRIMARY KEY,
    codigo_rol VARCHAR(30) NOT NULL UNIQUE,
    nombre_rol VARCHAR(60) NOT NULL,
    descripcion VARCHAR(255) NOT NULL
) ENGINE=InnoDB;

-- 2. USUARIOS
CREATE TABLE usuarios (
    id_usuario INT AUTO_INCREMENT PRIMARY KEY,
    nombre_completo VARCHAR(120) NOT NULL,
    email VARCHAR(120) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    id_rol INT NOT NULL,
    area_asignada ENUM('TODAS', 'SUBLIMACION', 'BORDADO', 'LETREROS', 'DISENO') NOT NULL DEFAULT 'TODAS',
    activo TINYINT(1) NOT NULL DEFAULT 1,
    intentos_fallidos INT NOT NULL DEFAULT 0,
    bloqueado_hasta DATETIME NULL,
    creado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_usuario_rol FOREIGN KEY (id_rol) REFERENCES roles(id_rol) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB;

-- 3. CLIENTES (Corregido según observación 2.1.4.8 del docente)
CREATE TABLE clientes (
    id_cliente INT AUTO_INCREMENT PRIMARY KEY,
    rut_cliente VARCHAR(20) NOT NULL UNIQUE,
    nombre_razon_social VARCHAR(150) NOT NULL,
    telefono VARCHAR(30) NULL,
    email VARCHAR(120) NULL,
    creado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- 4. PLANTILLAS DE RUTAS DE PRODUCCIÓN (Reutilizables por tipo de trabajo - obs. 2.1.4.8)
CREATE TABLE rutas_plantillas (
    id_plantilla INT AUTO_INCREMENT PRIMARY KEY,
    nombre_plantilla VARCHAR(100) NOT NULL,
    area_principal ENUM('SUBLIMACION', 'BORDADO', 'LETREROS') NOT NULL,
    requiere_aprobacion_diseno TINYINT(1) NOT NULL DEFAULT 1,
    activa TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB;

CREATE TABLE rutas_plantillas_pasos (
    id_paso INT AUTO_INCREMENT PRIMARY KEY,
    id_plantilla INT NOT NULL,
    secuencia INT NOT NULL,
    nombre_etapa VARCHAR(100) NOT NULL,
    CONSTRAINT fk_paso_plantilla FOREIGN KEY (id_plantilla) REFERENCES rutas_plantillas(id_plantilla) ON DELETE CASCADE,
    UNIQUE KEY uk_plantilla_secuencia (id_plantilla, secuencia)
) ENGINE=InnoDB;

-- 5. ÓRDENES DE TRABAJO
CREATE TABLE ordenes_trabajo (
    id_orden INT AUTO_INCREMENT PRIMARY KEY,
    codigo_ot VARCHAR(20) NOT NULL UNIQUE,
    id_cliente INT NOT NULL,
    id_vendedor INT NOT NULL,
    id_plantilla INT NULL,
    producto_descripcion VARCHAR(200) NOT NULL,
    area ENUM('SUBLIMACION', 'BORDADO', 'LETREROS') NOT NULL,
    prioridad ENUM('NORMAL', 'MEDIA', 'ALTA', 'CRITICA') NOT NULL DEFAULT 'NORMAL',
    estado_global ENUM('POR_INICIAR', 'APROBACION_DISENO', 'EN_PROCESO', 'DETENIDO_SISTEMA', 'COMPLETADO') NOT NULL DEFAULT 'APROBACION_DISENO',
    diseno_aprobado TINYINT(1) NOT NULL DEFAULT 0,
    diseno_archivo_uri VARCHAR(255) NULL,
    diseno_checksum_sha256 VARCHAR(64) NULL,
    aprobado_por INT NULL,
    fecha_aprobacion DATETIME NULL,
    detenido_24h TINYINT(1) NOT NULL DEFAULT 0,
    entregada TINYINT(1) NOT NULL DEFAULT 0,
    fecha_entrega DATETIME NULL,
    insumo_alerta TINYINT(1) NOT NULL DEFAULT 0,
    fecha_entrega_comprometida DATE NULL,
    creado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    actualizado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_ot_cliente FOREIGN KEY (id_cliente) REFERENCES clientes(id_cliente) ON DELETE RESTRICT,
    CONSTRAINT fk_ot_vendedor FOREIGN KEY (id_vendedor) REFERENCES usuarios(id_usuario) ON DELETE RESTRICT,
    CONSTRAINT fk_ot_plantilla FOREIGN KEY (id_plantilla) REFERENCES rutas_plantillas(id_plantilla) ON DELETE SET NULL,
    CONSTRAINT fk_ot_aprobador FOREIGN KEY (aprobado_por) REFERENCES usuarios(id_usuario) ON DELETE SET NULL,
    INDEX idx_ot_estado (estado_global),
    INDEX idx_ot_area (area),
    INDEX idx_ot_entregada (entregada)
) ENGINE=InnoDB;

-- 6. ETAPAS DE PRODUCCIÓN POR ORDEN
CREATE TABLE etapas_produccion (
    id_etapa INT AUTO_INCREMENT PRIMARY KEY,
    id_orden INT NOT NULL,
    secuencia INT NOT NULL,
    nombre_etapa VARCHAR(100) NOT NULL,
    estado ENUM('PENDIENTE', 'EN_PROCESO', 'DETENIDO', 'FINALIZADO') NOT NULL DEFAULT 'PENDIENTE',
    id_operario INT NULL,
    fecha_inicio DATETIME NULL,
    fecha_fin DATETIME NULL,
    observaciones VARCHAR(255) NULL,
    CONSTRAINT fk_etapa_orden FOREIGN KEY (id_orden) REFERENCES ordenes_trabajo(id_orden) ON DELETE CASCADE,
    CONSTRAINT fk_etapa_operario FOREIGN KEY (id_operario) REFERENCES usuarios(id_usuario) ON DELETE SET NULL,
    INDEX idx_etapa_orden_estado (id_orden, estado)
) ENGINE=InnoDB;

-- 7. ALERTAS DE FALTANTE DE INSUMOS
CREATE TABLE insumos_alertas (
    id_alerta INT AUTO_INCREMENT PRIMARY KEY,
    id_orden INT NULL,
    id_usuario_reporta INT NOT NULL,
    insumo_nombre VARCHAR(120) NOT NULL,
    urgencia ENUM('MEDIO', 'ALTO') NOT NULL DEFAULT 'ALTO',
    observacion TEXT NULL,
    estado_alerta ENUM('ABIERTA', 'RESUELTA') NOT NULL DEFAULT 'ABIERTA',
    creado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    resuelto_en DATETIME NULL,
    CONSTRAINT fk_alerta_orden FOREIGN KEY (id_orden) REFERENCES ordenes_trabajo(id_orden) ON DELETE SET NULL,
    CONSTRAINT fk_alerta_usuario FOREIGN KEY (id_usuario_reporta) REFERENCES usuarios(id_usuario) ON DELETE RESTRICT
) ENGINE=InnoDB;

-- 8. BITÁCORA DE AUDITORÍA Y SEGURIDAD
CREATE TABLE auditoria_logs (
    id_log INT AUTO_INCREMENT PRIMARY KEY,
    id_usuario INT NULL,
    accion VARCHAR(80) NOT NULL,
    entidad_afectada VARCHAR(50) NOT NULL,
    id_registro VARCHAR(30) NULL,
    detalle TEXT NOT NULL,
    ip_origen VARCHAR(45) NOT NULL,
    creado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_log_usuario FOREIGN KEY (id_usuario) REFERENCES usuarios(id_usuario) ON DELETE SET NULL,
    INDEX idx_log_fecha (creado_en)
) ENGINE=InnoDB;

-- ============================================================================
-- DATOS INICIALES DE PRUEBA (SEED)
-- Contraseña común de prueba para todos los usuarios demo: Kotoduo2026!
-- Hash generado con password_hash('Kotoduo2026!', PASSWORD_BCRYPT, ['cost' => 12])
-- ============================================================================

INSERT INTO roles (id_rol, codigo_rol, nombre_rol, descripcion) VALUES
(1, 'ADMIN', 'Supervisor / Administrador', 'Control total del taller, rutas, aprobaciones, cierre y auditoría'),
(2, 'DISENO', 'Coordinador de Diseño', 'Revisión, validación y firma digital de matrices y artes'),
(3, 'OPERARIO_SUB', 'Operario Sublimación', 'Ejecución de etapas de sublimación y confección'),
(4, 'OPERARIO_BOR', 'Operario Bordado', 'Ejecución de etapas de bordado industrial'),
(5, 'VENDEDOR', 'Vendedor / Atención Cliente', 'Ingreso de órdenes y consulta de estado para clientes');

INSERT INTO usuarios (id_usuario, nombre_completo, email, password_hash, id_rol, area_asignada) VALUES -- <--- Los nombres, correos y usuarios son momentaneos (ficticios) sin revelar credenciales reales en el repositorio público. -Bryan
(1, 'René López (Admin)', 'rene@kotoduo.cl', '$2y$12$8K1p/a0dL1LXMIgoEDFrwOfMQ1/w.H4wG.6N2jJ2p.x6L/6x6L6x6', 1, 'TODAS'),
(2, 'Bianca (Diseño)', 'bianca@kotoduo.cl', '$2y$12$8K1p/a0dL1LXMIgoEDFrwOfMQ1/w.H4wG.6N2jJ2p.x6L/6x6L6x6', 2, 'DISENO'),
(3, 'Operario Sublimación 1', 'sublimacion@kotoduo.cl', '$2y$12$8K1p/a0dL1LXMIgoEDFrwOfMQ1/w.H4wG.6N2jJ2p.x6L/6x6L6x6', 3, 'SUBLIMACION'),
(4, 'Operario Bordado 1', 'bordado@kotoduo.cl', '$2y$12$8K1p/a0dL1LXMIgoEDFrwOfMQ1/w.H4wG.6N2jJ2p.x6L/6x6L6x6', 4, 'BORDADO'),
(5, 'Vendedor Comercial', 'ventas@kotoduo.cl', '$2y$12$8K1p/a0dL1LXMIgoEDFrwOfMQ1/w.H4wG.6N2jJ2p.x6L/6x6L6x6', 5, 'TODAS');

INSERT INTO clientes (id_cliente, rut_cliente, nombre_razon_social, telefono, email) VALUES
(1, '76.123.456-7', 'Colegio Deportivo Temuco', '+56987654321', 'contacto@colegiodeportivo.cl'),
(2, '77.987.654-3', 'Constructora Sur Ltda.', '+56912345678', 'adquisiciones@sur.cl'),
(3, '76.555.444-2', 'Ferretería El Roble', '+56922334455', 'ventas@elroble.cl');

INSERT INTO rutas_plantillas (id_plantilla, nombre_plantilla, area_principal, requiere_aprobacion_diseno) VALUES
(1, 'Ruta Estándar Sublimación Textil', 'SUBLIMACION', 1),
(2, 'Ruta Estándar Bordado Corporativo', 'BORDADO', 1),
(3, 'Ruta Letreros y Gráfica Gran Formato', 'LETREROS', 0);

INSERT INTO rutas_plantillas_pasos (id_plantilla, secuencia, nombre_etapa) VALUES
(1, 1, 'Validación de Arte y Tallas'),
(1, 2, 'Impresión Papel Sublimación'),
(1, 3, 'Termotransferencia y Confección'),
(1, 4, 'Control de Calidad y Empaque'),
(2, 1, 'Picaje / Matriz .EMB'),
(2, 2, 'Bordado Industrial'),
(2, 3, 'Deshilachado y Planchado'),
(3, 1, 'Corte de Estructura y Sustrato'),
(3, 2, 'Impresión e Instalación Vinilo');

INSERT INTO ordenes_trabajo (id_orden, codigo_ot, id_cliente, id_vendedor, id_plantilla, producto_descripcion, area, prioridad, estado_global, diseno_aprobado, diseno_archivo_uri, detenido_24h) VALUES
(1, 'ORD-101', 1, 5, 1, '50 Camisetas Deportivas Sublimadas', 'SUBLIMACION', 'ALTA', 'APROBACION_DISENO', 0, 'uploads/disenos/Arte_Camiseta_Sublimada_v2.pdf', 0),
(2, 'ORD-102', 2, 5, 2, '30 Polerones Corporativos Bordados', 'BORDADO', 'CRITICA', 'EN_PROCESO', 1, 'uploads/disenos/Matriz_Logo_Sur_v1.emb', 1),
(3, 'ORD-103', 3, 5, 3, 'Letrero Publicitario 3x2m', 'LETREROS', 'MEDIA', 'POR_INICIAR', 1, 'uploads/disenos/Letrero_Roble_3x2.ai', 0),
(4, 'ORD-104', 1, 5, NULL, '100 Mochilas Escolares Estampadas (Sin Ruta)', 'SUBLIMACION', 'ALTA', 'EN_PROCESO', 1, 'uploads/disenos/Mochilas_Escudo.pdf', 0),
(5, 'ORD-105', 1, 5, 1, '20 Banderines de Graduación', 'SUBLIMACION', 'NORMAL', 'COMPLETADO', 1, 'uploads/disenos/Banderin_2026.pdf', 0);

INSERT INTO etapas_produccion (id_orden, secuencia, nombre_etapa, estado, id_operario) VALUES
(1, 1, 'Validación de Arte y Tallas', 'EN_PROCESO', 2),
(1, 2, 'Impresión Papel Sublimación', 'PENDIENTE', 3),
(1, 3, 'Termotransferencia y Confección', 'PENDIENTE', 3),
(2, 1, 'Picaje / Matriz .EMB', 'FINALIZADO', 2),
(2, 2, 'Bordado Industrial', 'DETENIDO', 4),
(3, 1, 'Corte de Estructura y Sustrato', 'PENDIENTE', NULL),
(4, 1, 'Estampado Frontal (Etapa Única Sin Ruta)', 'EN_PROCESO', 3),
(5, 1, 'Control de Calidad y Empaque', 'FINALIZADO', 3);
