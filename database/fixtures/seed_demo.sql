USE `oficioclick`;

INSERT INTO `usuario` (`rol_id`, `ciudad_id`, `nombre`, `apellido`, `email`, `telefono`, `documento_identidad`, `direccion`, `password_hash`, `estado`)
SELECT r.id, c.id, 'Admin', 'OficioClick', 'admin@oficioclick.com', '3000000000', '1000000001', 'Medellín', '$2y$10$.NbKWZsEOhGUMgrtq6HYCuH2OcSmTelpKdxrjp9EpHfeT1.M3f4pS', 'activo'
FROM `rol` r INNER JOIN `ciudad` c ON c.nombre = 'Medellín'
WHERE r.nombre = 'Administrador'
AND NOT EXISTS (SELECT 1 FROM `usuario` WHERE `email` = 'admin@oficioclick.com');

INSERT INTO `usuario` (`rol_id`, `ciudad_id`, `nombre`, `apellido`, `email`, `telefono`, `documento_identidad`, `direccion`, `password_hash`, `estado`)
SELECT r.id, c.id, 'Carlos', 'Pérez', 'carlos@oficioclick.com', '3001112233', '1000000040', 'Bello', '$2y$10$.NbKWZsEOhGUMgrtq6HYCuH2OcSmTelpKdxrjp9EpHfeT1.M3f4pS', 'activo'
FROM `rol` r INNER JOIN `ciudad` c ON c.nombre = 'Bello'
WHERE r.nombre = 'Trabajador'
AND NOT EXISTS (SELECT 1 FROM `usuario` WHERE `email` = 'carlos@oficioclick.com');

INSERT INTO `usuario` (`rol_id`, `ciudad_id`, `nombre`, `apellido`, `email`, `telefono`, `documento_identidad`, `direccion`, `password_hash`, `estado`)
SELECT r.id, c.id, 'María', 'Gómez', 'maria@oficioclick.com', '3001112234', '1000000041', 'Envigado', '$2y$10$.NbKWZsEOhGUMgrtq6HYCuH2OcSmTelpKdxrjp9EpHfeT1.M3f4pS', 'activo'
FROM `rol` r INNER JOIN `ciudad` c ON c.nombre = 'Envigado'
WHERE r.nombre = 'Trabajador'
AND NOT EXISTS (SELECT 1 FROM `usuario` WHERE `email` = 'maria@oficioclick.com');

INSERT INTO `usuario` (`rol_id`, `ciudad_id`, `nombre`, `apellido`, `email`, `telefono`, `documento_identidad`, `direccion`, `password_hash`, `estado`)
SELECT r.id, c.id, 'Ana', 'Ríos', 'ana@oficioclick.com', '3002223344', '1000000042', 'Medellín', '$2y$10$.NbKWZsEOhGUMgrtq6HYCuH2OcSmTelpKdxrjp9EpHfeT1.M3f4pS', 'activo'
FROM `rol` r INNER JOIN `ciudad` c ON c.nombre = 'Medellín'
WHERE r.nombre = 'Cliente'
AND NOT EXISTS (SELECT 1 FROM `usuario` WHERE `email` = 'ana@oficioclick.com');

INSERT INTO `usuario` (`rol_id`, `ciudad_id`, `nombre`, `apellido`, `email`, `telefono`, `documento_identidad`, `direccion`, `password_hash`, `estado`)
SELECT r.id, c.id, 'Luis', 'Torres', 'luis@oficioclick.com', '3002223345', '1000000043', 'Itagüí', '$2y$10$.NbKWZsEOhGUMgrtq6HYCuH2OcSmTelpKdxrjp9EpHfeT1.M3f4pS', 'activo'
FROM `rol` r INNER JOIN `ciudad` c ON c.nombre = 'Itagüí'
WHERE r.nombre = 'Cliente'
AND NOT EXISTS (SELECT 1 FROM `usuario` WHERE `email` = 'luis@oficioclick.com');

INSERT INTO `servicio` (`trabajador_id`, `categoria_id`, `titulo`, `descripcion`, `precio`, `estado`, `disponible`)
SELECT u.id, c.id, 'Reparación de fugas', 'Solución rápida de fugas en cocina, baño y tuberías.', 12000, 'activo', 1
FROM `usuario` u
JOIN `categoria` c ON c.nombre = 'Plomería'
WHERE u.email = 'carlos@oficioclick.com'
AND NOT EXISTS (SELECT 1 FROM `servicio` WHERE `titulo` = 'Reparación de fugas');

INSERT INTO `servicio` (`trabajador_id`, `categoria_id`, `titulo`, `descripcion`, `precio`, `estado`, `disponible`)
SELECT u.id, c.id, 'Instalación eléctrica residencial', 'Instalación y revisión de luminarias, enchufes y circuitos.', 15000, 'activo', 1
FROM `usuario` u
JOIN `categoria` c ON c.nombre = 'Electricidad'
WHERE u.email = 'maria@oficioclick.com'
AND NOT EXISTS (SELECT 1 FROM `servicio` WHERE `titulo` = 'Instalación eléctrica residencial');

INSERT INTO `servicio` (`trabajador_id`, `categoria_id`, `titulo`, `descripcion`, `precio`, `estado`, `disponible`)
SELECT u.id, c.id, 'Pintura y reparación de paredes', 'Pintura interior, empastes y acabados para hogares.', 9000, 'activo', 1
FROM `usuario` u
JOIN `categoria` c ON c.nombre = 'Obra blanca'
WHERE u.email = 'carlos@oficioclick.com'
AND NOT EXISTS (SELECT 1 FROM `servicio` WHERE `titulo` = 'Pintura y reparación de paredes');

INSERT INTO `servicio` (`trabajador_id`, `categoria_id`, `titulo`, `descripcion`, `precio`, `estado`, `disponible`)
SELECT u.id, c.id, 'Limpieza profunda del hogar', 'Aseo general y detalles para vivienda y oficinas.', 11000, 'activo', 1
FROM `usuario` u
JOIN `categoria` c ON c.nombre = 'Aseo general'
WHERE u.email = 'maria@oficioclick.com'
AND NOT EXISTS (SELECT 1 FROM `servicio` WHERE `titulo` = 'Limpieza profunda del hogar');

INSERT INTO `reserva` (`cliente_id`, `servicio_id`, `fecha`, `hora`, `estado`)
SELECT c.id, s.id, DATE_ADD(CURRENT_DATE, INTERVAL 1 DAY), '09:00:00', 'pendiente'
FROM `usuario` c
JOIN `servicio` s ON s.titulo = 'Reparación de fugas'
WHERE c.email = 'ana@oficioclick.com'
AND NOT EXISTS (SELECT 1 FROM `reserva` WHERE `servicio_id` = s.id AND `cliente_id` = c.id);

INSERT INTO `reserva` (`cliente_id`, `servicio_id`, `fecha`, `hora`, `estado`)
SELECT c.id, s.id, DATE_SUB(CURRENT_DATE, INTERVAL 1 DAY), '15:30:00', 'finalizada'
FROM `usuario` c
JOIN `servicio` s ON s.titulo = 'Instalación eléctrica residencial'
WHERE c.email = 'luis@oficioclick.com'
AND NOT EXISTS (SELECT 1 FROM `reserva` WHERE `servicio_id` = s.id AND `cliente_id` = c.id);

INSERT INTO `calificacion` (`reserva_id`, `estrellas`, `comentario`)
SELECT r.id, 5, 'Servicio muy puntual y bien realizado.'
FROM `reserva` r
WHERE r.estado = 'finalizada'
AND NOT EXISTS (SELECT 1 FROM `calificacion` WHERE `reserva_id` = r.id);
