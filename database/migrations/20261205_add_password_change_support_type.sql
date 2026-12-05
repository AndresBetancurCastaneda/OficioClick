ALTER TABLE `solicitud_soporte`
  MODIFY COLUMN `tipo` ENUM(
    'Queja cliente',
    'Queja trabajador',
    'Incumplimiento de reserva',
    'Pago',
    'Cambio de contraseña',
    'Otro'
  ) NOT NULL;
