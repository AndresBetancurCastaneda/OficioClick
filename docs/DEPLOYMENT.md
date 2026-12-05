# Despliegue de OficioClick

## Alcance y estado

Compose prepara los contenedores de la aplicación, el servicio interno de gráficos Python y MySQL. El servicio `analytics` no publica puertos al host ni se conecta a MySQL; recibe agregados no identificables desde rutas PHP protegidas para administradores. La configuración de este repositorio no instala un certificado TLS ni elige un proveedor, dominio, política de copias externas o monitor. No declares producción lista hasta completar esta guía con esos datos y ejecutar las verificaciones.

La aplicación se publica en HTTP dentro de Docker, enlazada por defecto a `127.0.0.1`. Termina TLS en un proxy inverso del mismo host y no publiques el puerto de MySQL. El proxy debe redirigir HTTP a HTTPS y enviar el tráfico al puerto local configurado para `APP_PORT`.

## Preparación del servidor

1. Usa un servidor Linux actualizado con Docker Engine, Docker Compose y un proxy inverso mantenido.
2. Configura DNS para el dominio y TLS válido en el proxy. No expongas directamente el puerto HTTP del contenedor a Internet.
3. Clona la rama aprobada en una carpeta de despliegue y registra el commit exacto.
4. Crea `.env` fuera de Git. No reutilices datos ni cuentas de desarrollo.
5. Configura, como mínimo:

   ```dotenv
   APP_ENV=production
   APP_BASE_URL=https://app.tu-dominio-real.com
   APP_FORCE_SECURE_COOKIES=true
   APP_PORT=8080
   DB_NAME=oficioclick
   DB_USER=oficioclick_app
   DB_PASS=<secreto aleatorio de al menos 32 caracteres>
   DB_ROOT_PASS=<secreto aleatorio diferente>
   ```

   Genera secretos con un gestor de contraseñas o con `openssl rand -hex 32`. No copies los valores de ejemplo ni guardes secretos en Git, capturas, tickets o logs.

6. Inicia los servicios y verifica que MySQL esté saludable:

   ```bash
   docker compose up --build -d
   docker compose ps
   docker compose logs --tail=100 web analytics db
   ```

   Los servicios `db` y `analytics` no publican puertos al host. El puerto del servicio web queda enlazado a loopback para que el proxy local pueda conectarse.

7. Obtén primero un certificado TLS válido y configura Nginx a partir de [`deploy/nginx/oficioclick.conf.example`](../deploy/nginx/oficioclick.conf.example): reemplaza `oficioclick.example` por el dominio real y las rutas del certificado; valida con `nginx -t` antes de recargar el servicio. El ejemplo limita todas las solicitudes POST a 5 por minuto por IP, con una ráfaga de 5; esto incluye el login porque el formulario envía `action=login` en el cuerpo. Ajusta la política según el tráfico real. Si hay un CDN/proxy delante, configura IP real solo para rangos de confianza.

8. Aplica manualmente las migraciones pendientes para bases existentes, en orden y con respaldo previo. Las migraciones no se ejecutan automáticamente al iniciar los contenedores:

   ```bash
   docker compose cp database/migrations/20261113_add_data_quality_checks.sql db:/tmp/20261113.sql
   docker compose exec -T db sh -lc 'mysql -uroot -p"$MYSQL_ROOT_PASSWORD" "$MYSQL_DATABASE" < /tmp/20261113.sql'
   docker compose cp database/migrations/20261118_complete_requirement_gaps.sql db:/tmp/20261118.sql
   docker compose exec -T db sh -lc 'mysql -uroot -p"$MYSQL_ROOT_PASSWORD" "$MYSQL_DATABASE" < /tmp/20261118.sql'
   docker compose cp database/migrations/20261130_add_support_tickets.sql db:/tmp/20261130.sql
   docker compose exec -T db sh -lc 'mysql -uroot -p"$MYSQL_ROOT_PASSWORD" "$MYSQL_DATABASE" < /tmp/20261130.sql'
   docker compose cp database/migrations/20261205_add_password_change_support_type.sql db:/tmp/20261205.sql
   docker compose exec -T db sh -lc 'mysql -uroot -p"$MYSQL_ROOT_PASSWORD" "$MYSQL_DATABASE" < /tmp/20261205.sql'
   ```

   Para una instalación nueva, `schema.sql` contiene el esquema actual y no requiere volver a aplicar esas migraciones. Verifica la estructura resultante antes de habilitar tráfico.

9. En una base nueva, `schema.sql` crea el esquema y los catálogos básicos. Las cuentas y datos de demostración no se cargan automáticamente. Crea el primer administrador de forma interactiva:

   ```bash
   docker compose exec web php /var/www/html/scripts/create_admin.php
   ```

   El script exige terminal interactiva, oculta la contraseña, verifica que no exista ya un administrador y no imprime la contraseña. No ejecutes el fixture de desarrollo en producción.

10. Comprueba en el navegador que HTTPS funciona, que la cookie de sesión tiene `Secure`, `HttpOnly` y `SameSite=Lax`, que no se filtran errores PHP y que las páginas y acciones por rol operan con cuentas no sintéticas.

## Respaldo y recuperación

- Ejecuta `scripts/backup.sh` con `BACKUP_DIR` apuntando a almacenamiento privado. El archivo SQL se comprime, valida y crea con permisos restringidos.
- Copia los respaldos a un destino externo cifrado; define retención, responsable, RPO y RTO antes de aceptar datos reales.
- Prueba la restauración periódicamente en una base aislada y registra fecha, commit, resultado y responsable. No restaures sobre la base productiva como prueba.
- Conserva un respaldo inmediatamente anterior a cada migración y un procedimiento de reversión. Un respaldo cuya restauración no se ha probado no es evidencia suficiente.

## Verificaciones antes de abrir tráfico

- `APP_ENV=production` debe iniciar solo con URL HTTPS, usuario de base de datos dedicado, contraseña de base de datos de 32 caracteres o más y cookies seguras forzadas. La aplicación rechaza una configuración incompleta.
- Cambia los secretos de base de datos antes del despliegue y limita el acceso SSH, Docker y al panel administrativo.
- El proxy de ejemplo limita solicitudes POST por IP; registra cualquier ajuste y vigila respuestas HTTP 429 para no afectar participantes legítimos.
- Configura monitoreo de disponibilidad, alertas, logs con retención y revisión de errores; no registres contraseñas, cookies, tokens ni datos personales.
- Usa `docker compose config --quiet`, las pruebas de CI y los smoke tests antes de la liberación. Los datos sintéticos y una carga breve no demuestran UAT, rendimiento sostenido con 50 usuarios ni disponibilidad operativa.
- Registra un Go/No-Go con commit, responsable, resultados, defectos abiertos, respaldo/restauración probados y plan de reversión.

## Límites aún externos al repositorio

Elegir el proveedor y dominio, emitir/renovar TLS, configurar el proxy, crear el archivo `.env` de producción, proteger los respaldos fuera del servidor, ejecutar UAT con participantes, evaluar NVDA, medir la disponibilidad operativa y obtener aprobaciones formales requiere acceso, responsables y evidencia que no se puede generar desde el código.
