CREATE TABLE IF NOT EXISTS `solicitud_soporte` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `usuario_id` INT UNSIGNED DEFAULT NULL,
  `tipo` ENUM('Queja cliente','Queja trabajador','Incumplimiento de reserva','Pago','Otro') NOT NULL,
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
