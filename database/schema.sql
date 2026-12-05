SET NAMES utf8mb4;

CREATE DATABASE IF NOT EXISTS `oficioclick` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `oficioclick`;

CREATE TABLE IF NOT EXISTS `rol` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `nombre` VARCHAR(50) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_rol_nombre` (`nombre`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `categoria` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `nombre` VARCHAR(80) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_categoria_nombre` (`nombre`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `ciudad` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `nombre` VARCHAR(100) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_ciudad_nombre` (`nombre`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `usuario` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `rol_id` INT UNSIGNED NOT NULL,
  `ciudad_id` INT UNSIGNED DEFAULT NULL,
  `nombre` VARCHAR(100) NOT NULL,
  `apellido` VARCHAR(100) NOT NULL,
  `email` VARCHAR(150) NOT NULL,
  `telefono` VARCHAR(40) DEFAULT NULL,
  `documento_identidad` VARCHAR(30) DEFAULT NULL,
  `direccion` VARCHAR(255) DEFAULT NULL,
  `password_hash` VARCHAR(255) NOT NULL,
  `estado` ENUM('activo','inactivo','pendiente') NOT NULL DEFAULT 'activo',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_usuario_email` (`email`),
  UNIQUE KEY `uq_usuario_documento` (`documento_identidad`),
  KEY `idx_usuario_rol` (`rol_id`),
  KEY `idx_usuario_ciudad` (`ciudad_id`),
  CONSTRAINT `fk_usuario_rol` FOREIGN KEY (`rol_id`) REFERENCES `rol` (`id`),
  CONSTRAINT `fk_usuario_ciudad` FOREIGN KEY (`ciudad_id`) REFERENCES `ciudad` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `admin_action` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `admin_id` INT UNSIGNED NOT NULL,
  `action` VARCHAR(60) NOT NULL,
  `entity` VARCHAR(60) NOT NULL,
  `entity_id` INT UNSIGNED DEFAULT NULL,
  `details` TEXT DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_admin_action_admin_date` (`admin_id`, `created_at`),
  KEY `idx_admin_action_entity` (`entity`, `entity_id`),
  CONSTRAINT `fk_admin_action_admin` FOREIGN KEY (`admin_id`) REFERENCES `usuario` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `servicio` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `trabajador_id` INT UNSIGNED NOT NULL,
  `categoria_id` INT UNSIGNED NOT NULL,
  `titulo` VARCHAR(150) NOT NULL,
  `descripcion` TEXT NOT NULL,
  `precio` DECIMAL(10,2) NOT NULL,
  `estado` ENUM('activo','inactivo') NOT NULL DEFAULT 'activo',
  `disponible` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_servicio_trabajador` (`trabajador_id`),
  KEY `idx_servicio_categoria` (`categoria_id`),
  CONSTRAINT `chk_servicio_precio` CHECK (`precio` > 0),
  CONSTRAINT `fk_servicio_trabajador` FOREIGN KEY (`trabajador_id`) REFERENCES `usuario` (`id`),
  CONSTRAINT `fk_servicio_categoria` FOREIGN KEY (`categoria_id`) REFERENCES `categoria` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `reserva` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `cliente_id` INT UNSIGNED NOT NULL,
  `servicio_id` INT UNSIGNED NOT NULL,
  `fecha` DATE NOT NULL,
  `hora` TIME NOT NULL,
  `direccion_atencion` VARCHAR(255) DEFAULT NULL,
  `estado` ENUM('pendiente','confirmada','finalizada','cancelada') NOT NULL DEFAULT 'pendiente',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_reserva_cliente` (`cliente_id`),
  KEY `idx_reserva_servicio` (`servicio_id`),
  CONSTRAINT `fk_reserva_cliente` FOREIGN KEY (`cliente_id`) REFERENCES `usuario` (`id`),
  CONSTRAINT `fk_reserva_servicio` FOREIGN KEY (`servicio_id`) REFERENCES `servicio` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `calificacion` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `reserva_id` INT UNSIGNED NOT NULL,
  `estrellas` TINYINT UNSIGNED NOT NULL,
  `comentario` TEXT DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_calificacion_reserva` (`reserva_id`),
  CONSTRAINT `chk_calificacion_estrellas` CHECK (`estrellas` BETWEEN 1 AND 5),
  CONSTRAINT `fk_calificacion_reserva` FOREIGN KEY (`reserva_id`) REFERENCES `reserva` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `solicitud_soporte` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `usuario_id` INT UNSIGNED DEFAULT NULL,
  `tipo` ENUM('Queja cliente','Queja trabajador','Incumplimiento de reserva','Pago','Cambio de contraseña','Otro') NOT NULL,
  `nombre` VARCHAR(120) NOT NULL,
  `correo` VARCHAR(150) NOT NULL,
  `telefono` VARCHAR(40) DEFAULT NULL,
  `asunto` VARCHAR(150) NOT NULL,
  `mensaje` TEXT NOT NULL,
  `estado` ENUM('nueva','en_revision','resuelta') NOT NULL DEFAULT 'nueva',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_soporte_estado_fecha` (`estado`, `created_at`),
  KEY `idx_soporte_usuario` (`usuario_id`),
  CONSTRAINT `fk_soporte_usuario` FOREIGN KEY (`usuario_id`) REFERENCES `usuario` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `ciudad` (`nombre`) VALUES
  ('Medellín'), ('Bello'), ('Envigado'), ('Itagüí'), ('Sabaneta'),
  ('La Estrella'), ('Copacabana'), ('Girardota'), ('Barbosa'), ('Caldas')
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`);

INSERT INTO `rol` (`nombre`) VALUES ('Administrador')
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`);
INSERT INTO `rol` (`nombre`) VALUES ('Trabajador')
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`);
INSERT INTO `rol` (`nombre`) VALUES ('Cliente')
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`);

INSERT INTO `categoria` (`nombre`) VALUES ('Plomería')
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`);
INSERT INTO `categoria` (`nombre`) VALUES ('Electricidad')
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`);
INSERT INTO `categoria` (`nombre`) VALUES ('Obra blanca')
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`);
INSERT INTO `categoria` (`nombre`) VALUES ('Aseo general')
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`);
