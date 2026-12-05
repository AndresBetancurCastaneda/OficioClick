# OficioClick

OficioClick es una aplicación web para publicar, buscar, reservar y calificar servicios por horas en Medellín y su área metropolitana. El producto principal es un monolito PHP con páginas renderizadas en el servidor; el servicio Python interno se usa únicamente para generar gráficos estadísticos del panel administrativo.

## Funcionalidades

- Registro e inicio de sesión para clientes y trabajadores.
- Catálogo de servicios con búsqueda por categoría, texto, precio, calificación y disponibilidad.
- Reservas y gestión de solicitudes por clientes y trabajadores.
- Perfiles para clientes y trabajadores.
- Administración de cuentas, estados, reservas, servicios y reseñas, con auditoría y exportación CSV.
- Panel administrativo con indicadores y gráficos agregados de reservas, demanda por categoría y calificaciones.
- Diseño adaptable a móviles.

Los usuarios pueden solicitar un cambio de contraseña desde Soporte y quejas; el administrador puede realizarlo desde Gestión de usuarios.

## Tecnologías y requisitos

- PHP 8.2, Apache, MySQL 8.0, MySQLi, HTML, CSS y JavaScript.
- Docker Desktop con Docker Compose, o XAMPP con PHP 8.2+, Apache y MySQL 8.0.
- Python 3.12 y pip para ejecutar localmente el servicio de gráficos fuera de Docker.
- Git para clonar el repositorio.

## Inicio con Docker

Desde la raíz del proyecto:

1. Copia `.env.example` a `.env` y configura credenciales locales únicas. No subas `.env` a Git.
2. Construye e inicia la aplicación, MySQL y el servicio interno de análisis:

   ```powershell
   docker compose up --build -d
   ```

3. Abre `http://localhost:8080` (o el puerto configurado en `APP_PORT`).
4. Revisa el estado y los logs con `docker compose ps` y `docker compose logs -f web`.
5. Detén los servicios con `docker compose down`.

El servicio `analytics` no publica puertos al host ni se conecta directamente a MySQL. La aplicación PHP le envía únicamente resultados agregados y no identificables después de comprobar el rol de administrador. El puerto de MySQL tampoco se publica al host.

MySQL carga `database/schema.sql` al inicializar un volumen nuevo. El esquema crea tablas y catálogos, pero no cuentas ni reservas de demostración. En una instancia local desechable, carga el fixture opcional:

```powershell
docker compose exec -T db sh -lc 'mysql -uroot -p"$MYSQL_ROOT_PASSWORD" "$MYSQL_DATABASE"' < database\fixtures\seed_demo.sql
```

No cargues fixtures en producción. `docker compose down` conserva el volumen; `docker compose down -v` elimina el almacenamiento persistente y sus datos. Haz un respaldo antes de eliminarlo.

## Inicio con XAMPP

1. Coloca el proyecto en `htdocs/OficioClick` e inicia Apache y MySQL.
2. Importa `database/schema.sql` desde phpMyAdmin en una base nueva o desechable.
3. Configura `DB_HOST`, `DB_PORT`, `DB_USER`, `DB_PASS` y `DB_NAME` en el entorno de Apache si no usas `127.0.0.1:3306`, `root` y contraseña vacía.
4. Para habilitar los gráficos del panel administrativo, instala los paquetes y ejecuta el servicio Python en una terminal:

   ```powershell
   python -m pip install -r analytics\requirements.txt
   python analytics\app.py
   ```

   El servicio local de desarrollo escucha en `127.0.0.1:8000`. Los reportes CSV de PHP no dependen de este servicio.

La aplicación comprueba la conexión y la tabla `usuario`; no crea la base ni importa el esquema automáticamente.

## Base de datos y migraciones

En una instalación nueva, `database/schema.sql` crea el esquema actual y los catálogos básicos. Para una base existente:

1. Haz un respaldo verificado.
2. Ejecuta las migraciones en orden:
   - `database/migrations/20261113_add_data_quality_checks.sql`
   - `database/migrations/20261118_complete_requirement_gaps.sql`
   - `database/migrations/20261130_add_support_tickets.sql`
   - `database/migrations/20261205_add_password_change_support_type.sql`
3. Verifica la estructura y la aplicación antes de continuar usando la base.

En Docker, copia y aplica cada archivo:

```powershell
docker compose cp database\migrations\20261113_add_data_quality_checks.sql db:/tmp/20261113_add_data_quality_checks.sql
docker compose exec -T db sh -lc 'mysql -uroot -p"$MYSQL_ROOT_PASSWORD" "$MYSQL_DATABASE" < /tmp/20261113_add_data_quality_checks.sql'
docker compose cp database\migrations\20261118_complete_requirement_gaps.sql db:/tmp/20261118_complete_requirement_gaps.sql
docker compose exec -T db sh -lc 'mysql -uroot -p"$MYSQL_ROOT_PASSWORD" "$MYSQL_DATABASE" < /tmp/20261118_complete_requirement_gaps.sql'
docker compose cp database\migrations\20261130_add_support_tickets.sql db:/tmp/20261130_add_support_tickets.sql
docker compose exec -T db sh -lc 'mysql -uroot -p"$MYSQL_ROOT_PASSWORD" "$MYSQL_DATABASE" < /tmp/20261130_add_support_tickets.sql'
docker compose cp database\migrations\20261205_add_password_change_support_type.sql db:/tmp/20261205_add_password_change_support_type.sql
docker compose exec -T db sh -lc 'mysql -uroot -p"$MYSQL_ROOT_PASSWORD" "$MYSQL_DATABASE" < /tmp/20261205_add_password_change_support_type.sql'
```

Las migraciones son manuales y no se ejecutan al iniciar los contenedores. La segunda conserva referencias de calificaciones antiguas en `calificacion_legacy_refs` antes de retirar columnas redundantes. En XAMPP, selecciona la base en phpMyAdmin y ejecuta esos mismos archivos en el mismo orden.

## Panel administrativo y análisis de datos

Las gráficas y los reportes analíticos se muestran únicamente en el panel de administrador. Las rutas que entregan el gráfico y los CSV verifican el rol en PHP; el servicio Python permanece en la red privada de Compose. Se conservan las exportaciones CSV existentes de resumen, reservas, servicios y usuarios.

El panel añade tres indicadores:

1. **Reservas por mes y estado actual:** agrupa por `reserva.created_at` y `reserva.estado`; se presenta como barras apiladas. El estado es el vigente, no el historial de transiciones.
2. **Demanda por categoría:** cuenta las reservas de todos los estados relacionadas con cada categoría y muestra como contexto cuántos servicios están activos y disponibles. No representa conversiones ni utilización de capacidad.
3. **Calificaciones por categoría:** calcula el promedio ponderado de estrellas y presenta el número de calificaciones para contextualizar la muestra; interpreta con cautela categorías con pocas evaluaciones.

El flujo de datos consulta MySQL desde PHP, obtiene solo periodos, estados, categorías y conteos de estrellas, y envía esos agregados al servicio Python. Este los procesa con pandas y genera el gráfico con matplotlib/seaborn. No se envían nombres, correos, direcciones ni comentarios; el servicio Python no almacena datos ni recibe credenciales de la base.

Además de los CSV existentes, el administrador puede descargar los datos agregados de reservas mensuales, demanda por categoría y calificaciones por categoría. Los CSV de usuarios y reservas contienen información del negocio y deben tratarse como archivos privados.

Las tablas no registran visualizaciones del catálogo, pagos ni cambios históricos de estado. Por ello, estos informes no calculan tasa de conversión, ingresos ni tiempos de transición. Los datos de fixtures son sintéticos y no deben presentarse como resultados reales.

## Cuentas y datos de desarrollo

El fixture `database/fixtures/seed_demo.sql` crea cuentas locales de demostración. La contraseña de desarrollo es `12345678a`:

| Rol | Correo |
|---|---|
| Administrador | `admin@oficioclick.com` |
| Trabajador | `carlos@oficioclick.com` |
| Cliente | `ana@oficioclick.com` |

Son credenciales conocidas para desarrollo/QA; no las uses en producción. En una instalación nueva de producción, crea el primer administrador de forma interactiva:

```powershell
docker compose exec web php /var/www/html/scripts/create_admin.php
```

## Pruebas y QA

Con Docker y `.env` configurados:

```powershell
docker compose config --quiet
docker compose build
docker compose run --rm --no-deps analytics python -m unittest discover -s /app/tests -v
docker compose up -d
docker compose exec -T web php tests/deployment_config_smoke.php
docker compose exec -T web php tests/requirements_smoke.php
docker compose exec -T web php tests/analytics_service_smoke.php
docker compose exec -T web php tests/security_helpers_smoke.php
docker compose exec -T web php tests/p0_p1_smoke.php
powershell -File scripts\qa_backup_restore.ps1 -DatabaseName oficioclick_backup_restore_local
```

Las pruebas de respaldo/restauración usan una base desechable con prefijo `oficioclick_backup_restore_`; elige un nombre que no exista. No apuntan a la base de desarrollo.

El chequeo de sintaxis PHP usado por CI:

```powershell
docker compose exec -T web sh -lc 'find app public views scripts tests -name "*.php" -print | while IFS= read -r file; do php -l "/var/www/html/$file" || exit 1; done'
```

GitHub Actions valida Compose, construye los servicios, ejecuta las pruebas Python y PHP, verifica respaldo/restauración y revisa respuestas HTTP y páginas principales.

Para generar un respaldo comprimido en una ruta privada del host:

```bash
BACKUP_DIR=/ruta/segura/de/backups bash scripts/backup.sh
```

Guarda respaldos cifrados fuera del servidor y ensaya la restauración en una base aislada. El script de QA no sustituye un procedimiento de recuperación productivo.

Las pruebas de carga opcionales consultan páginas HTTP y comparan p95 con 2 segundos y errores con 1%:

```powershell
python scripts\load_check.py http://localhost:8080
powershell -File scripts\load_check.ps1 -BaseUrl http://localhost:8080 -RequestCount 200
```

Son comprobaciones locales breves; no certifican rendimiento sostenido ni disponibilidad operativa en un entorno público.

## Datos sintéticos

Los fixtures son ficticios y no demuestran participación real ni resultados de aceptación:

- `tests/fixtures/seed_pilot_100.sql` reemplaza registros; úsalo únicamente en una base desechable.
- `tests/fixtures/append_pilot_100.sql` agrega los registros faltantes sin borrar los existentes. Respalda primero.
- `tests/fixtures/normalize_pilot_display.sql` normaliza registros antiguos de demostración. Respalda primero.
- `tests/fixtures/seed_data001.sql` y `seed_data002.sql` amplían datos para QA; el segundo presupone el esquema y los datos DATA-001.
- `tests/fixtures/verify_pilot_100.sql` consulta los conteos del conjunto de demostración.

El conjunto `seed_pilot_100.sql` está diseñado para producir 100 cuentas, 50 servicios, 30 reservas y 20 calificaciones. Los datos de demostración usan correos `.test` y documentos `SIM-`. Los fixtures destructivos solo deben importarse en bases aisladas.

## Documentación y estructura

- [Guía de despliegue y operación](docs/DEPLOYMENT.md)
- [Guion de UAT](docs/qa/UAT-GUION.md)
- Diagramas de arquitectura y datos: `docs/arquitectura/diagramas/`
- Los manuales de usuario y operación en Word se entregan por separado y no se versionan en este repositorio.

| Ruta | Contenido |
|---|---|
| `app/` | Configuración, autenticación de aplicación y helpers |
| `analytics/` | Funciones de análisis, servicio de gráficos y pruebas Python |
| `database/` | Esquema, migraciones y fixtures |
| `public/` | Punto de entrada y archivos CSS/JavaScript |
| `views/` | Vistas públicas y paneles por rol |
| `tests/` | Pruebas PHP y fixtures de QA |
| `scripts/` | Validación de carga y respaldo/restauración |
| `docs/` | Despliegue, UAT y diagramas |

## Límites antes de producción

El código y CI no sustituyen UAT con participantes, evaluación de accesibilidad con NVDA, compatibilidad entre navegadores ni aprobación formal Go/No-Go. Antes de abrir el entorno público, configura dominio, TLS, secretos únicos, un administrador inicial, monitoreo y respaldos externos; registra esas validaciones por separado.
