<?php

/** Abre y reutiliza la conexión MySQL configurada para la solicitud actual. */
function dbConnection(): ?mysqli
{
    static $connection = null;

    if (is_object($connection) && $connection instanceof mysqli) {
        return $connection;
    }

    mysqli_report(MYSQLI_REPORT_OFF);
    try {
        if (filter_var(getenv('DB_SSL') ?: 'false', FILTER_VALIDATE_BOOLEAN)) {
            // Bases en la nube (TiDB) exigen TLS y se verifica el certificado
            $connection = mysqli_init();
            mysqli_ssl_set($connection, null, null, '/etc/ssl/certs/ca-certificates.crt', null, null);
            if (!@mysqli_real_connect($connection, DB_HOST, DB_USER, DB_PASS, DB_NAME, DB_PORT, null, MYSQLI_CLIENT_SSL)) {
                $connection = null;
                return null;
            }
        } else {
            $connection = @mysqli_connect(DB_HOST, DB_USER, DB_PASS, DB_NAME, DB_PORT);
        }
    } catch (Throwable $e) {
        $connection = null;
        return null;
    }

    if (!is_object($connection) || !($connection instanceof mysqli) || mysqli_connect_errno() !== 0) {
        $connection = null;
        return null;
    }

    mysqli_set_charset($connection, 'utf8mb4');
    return $connection;
}

/** Comprueba que la conexión y la tabla principal de cuentas estén disponibles. */
function ensureDatabase(): bool
{
    $connection = dbConnection();
    if ($connection === null) {
        return false;
    }

    $result = mysqli_query($connection, 'SELECT 1 FROM usuario LIMIT 0');
    if ($result === false) {
        error_log('OficioClick database check failed: ' . mysqli_error($connection));
        return false;
    }

    mysqli_free_result($result);
    return true;
}

/** Escapa texto para insertarlo de forma segura en una página HTML. */
function e(string $value): string
{
    return htmlspecialchars($value ?? '', ENT_QUOTES, 'UTF-8');
}

/** Redirige a una página interna y termina la solicitud actual. */
function redirect(string $page): void
{
    header('Location: index.php?page=' . rawurlencode($page));
    exit;
}

/** Guarda un mensaje temporal para mostrarlo después de una redirección. */
function flash(string $type, string $message): void
{
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

/** Recupera y elimina el mensaje temporal de la sesión. */
function getFlash(): ?array
{
    if (!isset($_SESSION['flash'])) {
        return null;
    }

    $flash = $_SESSION['flash'];
    unset($_SESSION['flash']);
    return $flash;
}

/** Indica si la sesión contiene una identidad de usuario autenticada. */
function isLoggedIn(): bool
{
    return isset($_SESSION['user']['id']);
}

/** Obtiene o crea el token CSRF aleatorio de la sesión. */
function csrfToken(): string
{
    if (!isset($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

/** Sustituye el token CSRF después de un cambio de contexto de autenticación. */
function rotateCsrfToken(): void
{
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

/** Genera el campo oculto CSRF para incluirlo en un formulario. */
function csrfField(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrfToken()) . '">';
}

/** Compara el token enviado con el token vigente usando comparación constante. */
function verifyCsrfToken(mixed $submittedToken): bool
{
    $sessionToken = $_SESSION['csrf_token'] ?? null;

    return is_string($sessionToken)
        && is_string($submittedToken)
        && hash_equals($sessionToken, $submittedToken);
}

/** Invalida sesiones vencidas o con actividad manipulada y registra la actividad actual. */
function enforceSessionIdleTimeout(int $now, int $timeoutSeconds = 1800): bool
{
    $lastActivity = $_SESSION['last_activity'] ?? null;
    $hasInvalidActivity = $lastActivity !== null
        && (!is_int($lastActivity) || $lastActivity > $now);
    $hasExpiredActivity = is_int($lastActivity)
        && $now - $lastActivity >= $timeoutSeconds;

    if ($hasInvalidActivity || $hasExpiredActivity) {
        $_SESSION = [];
        if (!session_regenerate_id(true)) {
            throw new RuntimeException('Could not rotate the expired session ID.');
        }
        rotateCsrfToken();
        flash('error', 'Tu sesión expiró por inactividad. Inicia sesión nuevamente.');
    }

    $_SESSION['last_activity'] = $now;
    return $hasInvalidActivity || $hasExpiredActivity;
}

/** Elimina los datos de sesión y expira su cookie en el navegador. */
function destroyCurrentSession(): void
{
    $_SESSION = [];

    if (ini_get('session.use_cookies') === '1') {
        $cookie = session_get_cookie_params();
        if (!setcookie(session_name(), '', [
            'expires' => time() - 42000,
            'path' => $cookie['path'],
            'domain' => $cookie['domain'],
            'secure' => $cookie['secure'],
            'httponly' => $cookie['httponly'],
            'samesite' => $cookie['samesite'] ?? 'Lax',
        ])) {
            throw new RuntimeException('Could not expire the current session cookie.');
        }
    }

    if (!session_destroy()) {
        throw new RuntimeException('Could not destroy the current session.');
    }
}

/** Aplica los requisitos mínimos de longitud, letras y números de la contraseña. */
function isValidAccountPassword(string $password): bool
{
    return strlen($password) >= 8
        && preg_match('/[A-Za-z]/', $password) === 1
        && preg_match('/\d/', $password) === 1;
}

/** Devuelve la identidad autenticada almacenada en la sesión, si existe. */
function currentUser(): ?array
{
    if (!isLoggedIn()) {
        return null;
    }

    return $_SESSION['user'];
}

/** Exige una sesión autenticada antes de continuar con una ruta protegida. */
function requireLogin(): void
{
    if (!isLoggedIn()) {
        flash('error', 'Debes iniciar sesión para continuar.');
        redirect('login');
    }
}

/** Revalida el estado y rol en la base antes de autorizar una acción protegida. */
function requireRole(array $allowedRoles): void
{
    requireLogin();

    $user = currentUser();
    $databaseUser = $user === null ? null : fetchUserById((int) $user['id']);
    if ($databaseUser === null) {
        if (dbConnection() === null) {
            flash('error', 'No se pudo verificar tu cuenta porque MySQL no está disponible. Inténtalo más tarde.');
            redirect('login');
        }

        invalidateCurrentUserSession('Tu cuenta ya no está disponible. Inicia sesión nuevamente.');
    }

    if (!sessionMatchesActiveUser($user, $databaseUser)) {
        invalidateCurrentUserSession('Tu cuenta está inactiva o sus permisos cambiaron. Inicia sesión nuevamente.');
    }

    if (!in_array($databaseUser['role_name'], $allowedRoles, true)) {
        flash('error', 'No tienes permisos para acceder a esta vista.');
        redirect('home');
    }
}

/** Verifica que la sesión corresponda a la cuenta activa y conserve su rol. */
function sessionMatchesActiveUser(array $sessionUser, array $databaseUser): bool
{
    return isset(
        $sessionUser['id'],
        $sessionUser['role'],
        $databaseUser['id'],
        $databaseUser['role_name'],
        $databaseUser['estado']
    )
        && (int) $sessionUser['id'] === (int) $databaseUser['id']
        && $databaseUser['estado'] === 'activo'
        && $sessionUser['role'] === $databaseUser['role_name'];
}

/** Cierra la identidad actual y redirige con el motivo de invalidación. */
function invalidateCurrentUserSession(string $message): void
{
    unset($_SESSION['user']);
    session_regenerate_id(true);
    flash('error', $message);
    redirect('login');
}

/** Busca el nombre del rol asociado a una cuenta. */
function userRoleName(int $roleId): string
{
    $db = dbConnection();
    if ($db === null) {
        return 'Usuario';
    }

    $stmt = mysqli_prepare($db, 'SELECT nombre FROM rol WHERE id = ?');
    mysqli_stmt_bind_param($stmt, 'i', $roleId);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $row = mysqli_fetch_assoc($result);
    mysqli_stmt_close($stmt);

    return $row['nombre'] ?? 'Usuario';
}

/** Obtiene las categorías permitidas que se muestran en formularios. */
function categoryOptions(): array
{
    $db = dbConnection();
    if ($db === null) {
        return [];
    }

    $result = mysqli_query(
        $db,
        "SELECT id, nombre FROM categoria
         WHERE nombre IN ('Plomería', 'Electricidad', 'Obra blanca', 'Aseo general')
         ORDER BY FIELD(nombre, 'Plomería', 'Electricidad', 'Obra blanca', 'Aseo general')"
    );
    if ($result === false) {
        error_log('OficioClick category query failed: ' . mysqli_error($db));
        return [];
    }

    $categories = [];
    while ($row = mysqli_fetch_assoc($result)) {
        $categories[] = $row;
    }
    return $categories;
}

/** Obtiene el catálogo de ciudades disponible para la aplicación. */
function cityOptions(): array
{
    $db = dbConnection();
    if ($db === null) {
        return [];
    }

    $result = mysqli_query($db, 'SELECT id, nombre FROM ciudad ORDER BY nombre');
    if ($result === false) {
        error_log('OficioClick city query failed: ' . mysqli_error($db));
        return [];
    }

    $cities = [];
    while ($row = mysqli_fetch_assoc($result)) {
        $cities[] = $row;
    }
    mysqli_free_result($result);

    return $cities;
}

/** Confirma que el identificador de ciudad exista en el catálogo. */
function findCityById(int $cityId): bool
{
    $db = dbConnection();
    if ($db === null || $cityId <= 0) {
        return false;
    }

    $stmt = mysqli_prepare($db, 'SELECT id FROM ciudad WHERE id = ? LIMIT 1');
    if ($stmt === false) {
        error_log('OficioClick city validation preparation failed: ' . mysqli_error($db));
        return false;
    }

    mysqli_stmt_bind_param($stmt, 'i', $cityId);
    if (!mysqli_stmt_execute($stmt)) {
        error_log('OficioClick city validation failed: ' . mysqli_stmt_error($stmt));
        mysqli_stmt_close($stmt);
        return false;
    }

    $result = mysqli_stmt_get_result($stmt);
    $exists = $result !== false && mysqli_num_rows($result) === 1;
    mysqli_stmt_close($stmt);

    return $exists;
}

/** Recupera los datos de perfil editables de una cuenta existente. */
function fetchUserProfile(int $userId): ?array
{
    $db = dbConnection();
    if ($db === null) {
        return null;
    }

    $stmt = mysqli_prepare(
        $db,
        'SELECT id, ciudad_id, nombre, apellido, email, telefono, documento_identidad, direccion
         FROM usuario
         WHERE id = ?
         LIMIT 1'
    );
    if ($stmt === false) {
        error_log('OficioClick profile query preparation failed: ' . mysqli_error($db));
        return null;
    }

    mysqli_stmt_bind_param($stmt, 'i', $userId);
    if (!mysqli_stmt_execute($stmt)) {
        error_log('OficioClick profile query failed: ' . mysqli_stmt_error($stmt));
        mysqli_stmt_close($stmt);
        return null;
    }

    $result = mysqli_stmt_get_result($stmt);
    if ($result === false) {
        error_log('OficioClick profile result retrieval failed: ' . mysqli_error($db));
        mysqli_stmt_close($stmt);
        return null;
    }

    $profile = mysqli_fetch_assoc($result);
    mysqli_stmt_close($stmt);

    return $profile ?: null;
}

/** Crea una cuenta nueva y conserva en la base únicamente el hash de su contraseña. */
function insertUserAccount(
    mysqli $db,
    int $roleId,
    int $cityId,
    string $name,
    string $lastName,
    string $email,
    string $phone,
    string $document,
    string $address,
    string $password,
    ?int &$errorCode = null
): int|false {
    $errorCode = 0;
    $passwordHash = password_hash($password, PASSWORD_DEFAULT);
    $stmt = mysqli_prepare(
        $db,
        'INSERT INTO usuario
            (rol_id, ciudad_id, nombre, apellido, email, telefono, documento_identidad, direccion, password_hash, estado)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, "activo")'
    );
    if ($stmt === false) {
        $errorCode = mysqli_errno($db);
        error_log('OficioClick user insert preparation failed: ' . mysqli_error($db));
        return false;
    }

    mysqli_stmt_bind_param(
        $stmt,
        'iisssssss',
        $roleId,
        $cityId,
        $name,
        $lastName,
        $email,
        $phone,
        $document,
        $address,
        $passwordHash
    );
    if (!mysqli_stmt_execute($stmt)) {
        $errorCode = mysqli_stmt_errno($stmt);
        error_log('OficioClick user insert failed: ' . mysqli_stmt_error($stmt));
        mysqli_stmt_close($stmt);
        return false;
    }

    $userId = mysqli_insert_id($db);
    mysqli_stmt_close($stmt);

    return $userId;
}

/** Normaliza variantes conocidas de escritura de las categorías del proyecto. */
function normalizeCategoryName(string $value): string
{
    $map = [
        'plomeria' => 'Plomería',
        'electricidad' => 'Electricidad',
        'obra blanca' => 'Obra blanca',
        'obra_blanca' => 'Obra blanca',
        'aseo general' => 'Aseo general',
        'aseo_general' => 'Aseo general',
    ];

    $key = strtolower(trim($value));
    return $map[$key] ?? trim($value);
}

/** Limita los servicios a las cuatro categorías aprobadas por el producto. */
function isAllowedServiceCategory(string $value): bool
{
    return in_array(
        normalizeCategoryName($value),
        ['Plomería', 'Electricidad', 'Obra blanca', 'Aseo general'],
        true
    );
}

/** Busca una cuenta por correo y agrega el nombre de su rol. */
function fetchUserByEmail(string $email): ?array
{
    $db = dbConnection();
    if ($db === null) {
        return null;
    }

    $stmt = mysqli_prepare($db, 'SELECT u.*, r.nombre AS role_name FROM usuario u INNER JOIN rol r ON r.id = u.rol_id WHERE u.email = ? LIMIT 1');
    mysqli_stmt_bind_param($stmt, 's', $email);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $user = mysqli_fetch_assoc($result);
    mysqli_stmt_close($stmt);

    return $user ?: null;
}

/** Busca una cuenta por identificador y agrega el nombre de su rol. */
function fetchUserById(int $id): ?array
{
    $db = dbConnection();
    if ($db === null) {
        return null;
    }

    $stmt = mysqli_prepare($db, 'SELECT u.*, r.nombre AS role_name FROM usuario u INNER JOIN rol r ON r.id = u.rol_id WHERE u.id = ? LIMIT 1');
    mysqli_stmt_bind_param($stmt, 'i', $id);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $user = mysqli_fetch_assoc($result);
    mysqli_stmt_close($stmt);

    return $user ?: null;
}

/** Construye condiciones SQL y parámetros enlazados para filtrar el catálogo. */
function serviceFilterConditions(array $filters): array
{
    $conditions = [
        's.estado = "activo"',
        'u.estado = "activo"',
        'r.nombre = "Trabajador"',
        "c.nombre IN ('Plomería', 'Electricidad', 'Obra blanca', 'Aseo general')",
    ];
    $params = [];
    $types = '';

    if (!empty($filters['category'])) {
        $conditions[] = 'c.nombre = ?';
        $params[] = normalizeCategoryName((string) $filters['category']);
        $types .= 's';
    }

    if (!empty($filters['search'])) {
        $conditions[] = '(s.titulo LIKE ? OR s.descripcion LIKE ? OR c.nombre LIKE ?)';
        $term = '%' . trim((string) $filters['search']) . '%';
        array_push($params, $term, $term, $term);
        $types .= 'sss';
    }

    if (!empty($filters['available_only'])) {
        $conditions[] = 's.disponible = 1';
    }

    if (isset($filters['min_price']) && $filters['min_price'] !== '') {
        $conditions[] = 's.precio >= ?';
        $params[] = (float) $filters['min_price'];
        $types .= 'd';
    }

    if (isset($filters['max_price']) && $filters['max_price'] !== '') {
        $conditions[] = 's.precio <= ?';
        $params[] = (float) $filters['max_price'];
        $types .= 'd';
    }

    if (isset($filters['min_rating']) && $filters['min_rating'] !== '') {
        $conditions[] = 'COALESCE((
            SELECT AVG(cal.estrellas)
            FROM calificacion cal
            INNER JOIN reserva res ON res.id = cal.reserva_id
            WHERE res.servicio_id = s.id
        ), 0) >= ?';
        $params[] = (float) $filters['min_rating'];
        $types .= 'd';
    }

    return [implode(' AND ', $conditions), $params, $types];
}

/** Recupera servicios activos aplicando filtros y paginación opcional. */
function fetchServices(array $filters = []): array
{
    $db = dbConnection();
    if ($db === null) {
        return [];
    }

    [$where, $params, $types] = serviceFilterConditions($filters);
    $query = 'SELECT s.*, c.nombre AS category_name, u.nombre AS worker_name, u.apellido AS worker_lastname,
                     u.estado AS worker_status, r.nombre AS worker_role
              FROM servicio s
              INNER JOIN categoria c ON c.id = s.categoria_id
              INNER JOIN usuario u ON u.id = s.trabajador_id
              INNER JOIN rol r ON r.id = u.rol_id
              WHERE ' . $where . ' ORDER BY s.created_at DESC';

    if (isset($filters['per_page'])) {
        $perPage = max(1, min(50, (int) $filters['per_page']));
        $page = max(1, (int) ($filters['page'] ?? 1));
        $query .= ' LIMIT ? OFFSET ?';
        $params[] = $perPage;
        $params[] = ($page - 1) * $perPage;
        $types .= 'ii';
    }

    $stmt = $db->prepare($query);
    if ($stmt && $params) {
        $stmt->bind_param($types, ...$params);
    }

    if ($stmt && $stmt->execute()) {
        $result = $stmt->get_result();
        $services = [];
        while ($row = $result->fetch_assoc()) {
            $services[] = $row;
        }
        $stmt->close();
        return $services;
    }

    return [];
}

/** Cuenta servicios que cumplen los mismos filtros del catálogo. */
function countServices(array $filters = []): ?int
{
    $db = dbConnection();
    if ($db === null) {
        return null;
    }

    [$where, $params, $types] = serviceFilterConditions($filters);
    $stmt = $db->prepare(
        'SELECT COUNT(*) AS total
         FROM servicio s
         INNER JOIN categoria c ON c.id = s.categoria_id
         INNER JOIN usuario u ON u.id = s.trabajador_id
         INNER JOIN rol r ON r.id = u.rol_id
         WHERE ' . $where
    );
    if ($stmt === false) {
        error_log('OficioClick service count preparation failed: ' . mysqli_error($db));
        return null;
    }

    if ($params) {
        $stmt->bind_param($types, ...$params);
    }
    if (!$stmt->execute()) {
        error_log('OficioClick service count failed: ' . $stmt->error);
        $stmt->close();
        return null;
    }

    $result = $stmt->get_result();
    $row = $result === false ? null : $result->fetch_assoc();
    if ($result === false) {
        error_log('OficioClick service count result retrieval failed: ' . $stmt->error);
    }
    $stmt->close();

    return $row === null ? null : (int) $row['total'];
}

/** Recupera el servicio junto con el estado y rol del trabajador que lo publica. */
function fetchServiceById(int $id): ?array
{
    $db = dbConnection();
    if ($db === null) {
        return null;
    }

    $stmt = mysqli_prepare($db, "SELECT s.*, c.nombre AS category_name, u.nombre AS worker_name, u.apellido AS worker_lastname, u.telefono AS worker_phone, u.estado AS worker_status, r.nombre AS worker_role
        FROM servicio s
        INNER JOIN categoria c ON c.id = s.categoria_id
        INNER JOIN usuario u ON u.id = s.trabajador_id
        INNER JOIN rol r ON r.id = u.rol_id
        WHERE s.id = ?
          AND c.nombre IN ('Plomería', 'Electricidad', 'Obra blanca', 'Aseo general')
        LIMIT 1");
    mysqli_stmt_bind_param($stmt, 'i', $id);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $service = mysqli_fetch_assoc($result);
    mysqli_stmt_close($stmt);

    return $service ?: null;
}

/** Lista reservas según el rol y aplica filtros administrativos cuando corresponda. */
function fetchReservationsForUser(int $userId, string $role, array $filters = []): array
{
    $db = dbConnection();
    if ($db === null) {
        return [];
    }

    if ($role === 'Cliente') {
        $sql = 'SELECT r.*, cal.id AS calificacion_id, s.titulo, s.precio, c.nombre AS category_name,
                       u.nombre AS worker_name, u.apellido AS worker_lastname, u.telefono AS worker_phone
                FROM reserva r
                INNER JOIN servicio s ON s.id = r.servicio_id
                INNER JOIN categoria c ON c.id = s.categoria_id
                INNER JOIN usuario u ON u.id = s.trabajador_id
                LEFT JOIN calificacion cal ON cal.reserva_id = r.id
                WHERE r.cliente_id = ? ORDER BY r.fecha DESC, r.hora DESC';
        $stmt = mysqli_prepare($db, $sql);
        mysqli_stmt_bind_param($stmt, 'i', $userId);
        mysqli_stmt_execute($stmt);
    } elseif ($role === 'Trabajador') {
        $sql = 'SELECT r.*, s.titulo, s.precio, c.nombre AS category_name,
                       u.nombre AS client_name, u.apellido AS client_lastname, u.telefono AS client_phone
                FROM reserva r
                INNER JOIN servicio s ON s.id = r.servicio_id
                INNER JOIN categoria c ON c.id = s.categoria_id
                INNER JOIN usuario u ON u.id = r.cliente_id
                WHERE s.trabajador_id = ? ORDER BY r.fecha DESC, r.hora DESC';
        $stmt = mysqli_prepare($db, $sql);
        mysqli_stmt_bind_param($stmt, 'i', $userId);
        mysqli_stmt_execute($stmt);
    } else {
        $sql = 'SELECT r.*, s.titulo, s.precio, c.nombre AS category_name, client.nombre AS client_name, client.apellido AS client_lastname
                FROM reserva r
                INNER JOIN servicio s ON s.id = r.servicio_id
                INNER JOIN categoria c ON c.id = s.categoria_id
                INNER JOIN usuario client ON client.id = r.cliente_id
                WHERE 1 = 1';
        $params = [];
        $types = '';

        if (!empty($filters['status']) && in_array($filters['status'], ['pendiente', 'confirmada', 'finalizada', 'cancelada'], true)) {
            $sql .= ' AND r.estado = ?';
            $params[] = $filters['status'];
            $types .= 's';
        }
        if (!empty($filters['date_from'])) {
            $sql .= ' AND r.fecha >= ?';
            $params[] = $filters['date_from'];
            $types .= 's';
        }
        if (!empty($filters['date_to'])) {
            $sql .= ' AND r.fecha <= ?';
            $params[] = $filters['date_to'];
            $types .= 's';
        }
        if (!empty($filters['category_id'])) {
            $sql .= ' AND s.categoria_id = ?';
            $params[] = (int) $filters['category_id'];
            $types .= 'i';
        }
        if (!empty($filters['search'])) {
            $sql .= ' AND (s.titulo LIKE ? OR CONCAT(client.nombre, " ", client.apellido) LIKE ?)';
            $search = '%' . trim((string) $filters['search']) . '%';
            $params[] = $search;
            $params[] = $search;
            $types .= 'ss';
        }
        $sql .= ' ORDER BY r.fecha DESC, r.hora DESC';

        $stmt = mysqli_prepare($db, $sql);
        if ($stmt === false) {
            error_log('OficioClick admin reservation query preparation failed: ' . mysqli_error($db));
            return [];
        }
        if ($params) {
            mysqli_stmt_bind_param($stmt, $types, ...$params);
        }
        mysqli_stmt_execute($stmt);
    }

    $result = mysqli_stmt_get_result($stmt);
    if ($result === false) {
        error_log('OficioClick reservation query result failed: ' . mysqli_stmt_error($stmt));
        mysqli_stmt_close($stmt);
        return [];
    }
    $rows = [];
    while ($row = mysqli_fetch_assoc($result)) {
        $rows[] = $row;
    }
    mysqli_stmt_close($stmt);

    return $rows;
}

/** Lista los servicios publicados por un trabajador específico. */
function fetchUserServices(int $userId): array
{
    $db = dbConnection();
    if ($db === null) {
        return [];
    }

    $stmt = mysqli_prepare($db, 'SELECT s.*, c.nombre AS category_name FROM servicio s INNER JOIN categoria c ON c.id = s.categoria_id WHERE s.trabajador_id = ? ORDER BY s.created_at DESC');
    mysqli_stmt_bind_param($stmt, 'i', $userId);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $rows = [];
    while ($row = mysqli_fetch_assoc($result)) {
        $rows[] = $row;
    }
    mysqli_stmt_close($stmt);

    return $rows;
}

/** Recupera cuentas para administración con filtros por rol, estado, ciudad y texto. */
function fetchUsersTable(array $filters = []): array
{
    $db = dbConnection();
    if ($db === null) {
        return [];
    }

    $sql = 'SELECT u.*, r.nombre AS role_name, c.nombre AS city_name
            FROM usuario u
            INNER JOIN rol r ON r.id = u.rol_id
            LEFT JOIN ciudad c ON c.id = u.ciudad_id
            WHERE 1 = 1';
    $params = [];
    $types = '';

    if (!empty($filters['role']) && in_array($filters['role'], ['Cliente', 'Trabajador', 'Administrador'], true)) {
        $sql .= ' AND r.nombre = ?';
        $params[] = $filters['role'];
        $types .= 's';
    }
    if (!empty($filters['status']) && in_array($filters['status'], ['activo', 'inactivo'], true)) {
        $sql .= ' AND u.estado = ?';
        $params[] = $filters['status'];
        $types .= 's';
    }
    if (!empty($filters['city_id'])) {
        $sql .= ' AND u.ciudad_id = ?';
        $params[] = (int) $filters['city_id'];
        $types .= 'i';
    }
    if (!empty($filters['search'])) {
        $sql .= ' AND (u.nombre LIKE ? OR u.apellido LIKE ? OR u.email LIKE ? OR u.documento_identidad LIKE ?)';
        $search = '%' . trim((string) $filters['search']) . '%';
        array_push($params, $search, $search, $search, $search);
        $types .= 'ssss';
    }
    $sql .= ' ORDER BY u.created_at DESC';

    $stmt = mysqli_prepare($db, $sql);
    if ($stmt === false) {
        error_log('OficioClick users query preparation failed: ' . mysqli_error($db));
        return [];
    }
    if ($params) {
        mysqli_stmt_bind_param($stmt, $types, ...$params);
    }
    if (!mysqli_stmt_execute($stmt)) {
        error_log('OficioClick users query failed: ' . mysqli_stmt_error($stmt));
        mysqli_stmt_close($stmt);
        return [];
    }

    $result = mysqli_stmt_get_result($stmt);
    if ($result === false) {
        error_log('OficioClick users query result failed: ' . mysqli_stmt_error($stmt));
        mysqli_stmt_close($stmt);
        return [];
    }
    $rows = [];
    while ($row = mysqli_fetch_assoc($result)) {
        $rows[] = $row;
    }
    mysqli_stmt_close($stmt);
    return $rows;
}

/** Recupera el inventario completo de servicios para el panel administrativo. */
function fetchAdminServices(): array
{
    $db = dbConnection();
    if ($db === null) {
        return [];
    }

    $result = mysqli_query(
        $db,
        'SELECT s.*, c.nombre AS category_name, u.nombre AS worker_name, u.apellido AS worker_lastname
         FROM servicio s
         INNER JOIN categoria c ON c.id = s.categoria_id
         INNER JOIN usuario u ON u.id = s.trabajador_id
         ORDER BY s.created_at DESC'
    );
    if ($result === false) {
        error_log('OficioClick admin services query failed: ' . mysqli_error($db));
        return [];
    }

    $rows = [];
    while ($row = mysqli_fetch_assoc($result)) {
        $rows[] = $row;
    }
    mysqli_free_result($result);

    return $rows;
}

/** Recupera reseñas con datos de reserva, servicio, cliente y trabajador. */
function fetchAdminReviews(): array
{
    $db = dbConnection();
    if ($db === null) {
        return [];
    }

    $result = mysqli_query(
        $db,
        'SELECT cal.id, cal.estrellas, cal.comentario, cal.created_at,
                r.id AS reservation_id, s.titulo,
                client.nombre AS client_name, client.apellido AS client_lastname,
                worker.nombre AS worker_name, worker.apellido AS worker_lastname
         FROM calificacion cal
         INNER JOIN reserva r ON r.id = cal.reserva_id
         INNER JOIN servicio s ON s.id = r.servicio_id
         INNER JOIN usuario client ON client.id = r.cliente_id
         INNER JOIN usuario worker ON worker.id = s.trabajador_id
         ORDER BY cal.created_at DESC'
    );
    if ($result === false) {
        error_log('OficioClick admin reviews query failed: ' . mysqli_error($db));
        return [];
    }

    $rows = [];
    while ($row = mysqli_fetch_assoc($result)) {
        $rows[] = $row;
    }
    mysqli_free_result($result);

    return $rows;
}

/** Recupera las acciones administrativas más recientes para auditoría. */
function fetchAdminActions(int $limit = 50): array
{
    $db = dbConnection();
    if ($db === null) {
        return [];
    }

    $stmt = mysqli_prepare(
        $db,
        'SELECT a.*, u.nombre AS admin_name, u.apellido AS admin_lastname
         FROM admin_action a
         INNER JOIN usuario u ON u.id = a.admin_id
         ORDER BY a.created_at DESC, a.id DESC
         LIMIT ?'
    );
    if ($stmt === false) {
        error_log('OficioClick admin audit query preparation failed: ' . mysqli_error($db));
        return [];
    }

    mysqli_stmt_bind_param($stmt, 'i', $limit);
    if (!mysqli_stmt_execute($stmt)) {
        error_log('OficioClick admin audit query failed: ' . mysqli_stmt_error($stmt));
        mysqli_stmt_close($stmt);
        return [];
    }

    $result = mysqli_stmt_get_result($stmt);
    $rows = [];
    while ($result !== false && ($row = mysqli_fetch_assoc($result))) {
        $rows[] = $row;
    }
    mysqli_stmt_close($stmt);

    return $rows;
}

/** Registra una solicitud de soporte vinculada a la cuenta autenticada. */
function createSupportRequest(array $request): bool
{
    $db = dbConnection();
    if ($db === null) {
        return false;
    }

    $stmt = mysqli_prepare(
        $db,
        'INSERT INTO solicitud_soporte
         (usuario_id, tipo, nombre, correo, telefono, asunto, mensaje)
         VALUES (?, ?, ?, ?, ?, ?, ?)'
    );
    if ($stmt === false) {
        return false;
    }

    $userId = isset($request['usuario_id']) ? (int) $request['usuario_id'] : null;
    $tipo = (string) $request['tipo'];
    $nombre = (string) $request['nombre'];
    $correo = (string) $request['correo'];
    $telefono = (string) ($request['telefono'] ?? '');
    $asunto = (string) $request['asunto'];
    $mensaje = (string) $request['mensaje'];
    mysqli_stmt_bind_param(
        $stmt,
        'issssss',
        $userId,
        $tipo,
        $nombre,
        $correo,
        $telefono,
        $asunto,
        $mensaje
    );
    $created = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);
    return $created;
}

/** Lista solicitudes de soporte y aplica filtros administrativos permitidos. */
function fetchSupportRequests(array $filters = []): array
{
    $db = dbConnection();
    if ($db === null) {
        return [];
    }

    $sql = 'SELECT s.*, u.nombre AS user_name, u.apellido AS user_lastname, r.nombre AS role_name
            FROM solicitud_soporte s
            LEFT JOIN usuario u ON u.id = s.usuario_id
            LEFT JOIN rol r ON r.id = u.rol_id
            WHERE 1 = 1';
    $params = [];
    $types = '';

    if (!empty($filters['status']) && in_array($filters['status'], ['nueva', 'en_revision', 'resuelta'], true)) {
        $sql .= ' AND s.estado = ?';
        $params[] = $filters['status'];
        $types .= 's';
    }
    if (!empty($filters['type']) && in_array($filters['type'], ['Queja cliente', 'Queja trabajador', 'Incumplimiento de reserva', 'Pago', 'Cambio de contraseña', 'Otro'], true)) {
        $sql .= ' AND s.tipo = ?';
        $params[] = $filters['type'];
        $types .= 's';
    }
    if (!empty($filters['search'])) {
        $sql .= ' AND (s.nombre LIKE ? OR s.correo LIKE ? OR s.asunto LIKE ? OR s.mensaje LIKE ?)';
        $search = '%' . trim((string) $filters['search']) . '%';
        array_push($params, $search, $search, $search, $search);
        $types .= 'ssss';
    }
    $sql .= ' ORDER BY s.created_at DESC, s.id DESC';

    $stmt = mysqli_prepare($db, $sql);
    if ($stmt === false) {
        error_log('OficioClick support request query preparation failed: ' . mysqli_error($db));
        return [];
    }
    if ($params) {
        mysqli_stmt_bind_param($stmt, $types, ...$params);
    }
    if (!mysqli_stmt_execute($stmt)) {
        error_log('OficioClick support request query failed: ' . mysqli_stmt_error($stmt));
        mysqli_stmt_close($stmt);
        return [];
    }

    $result = mysqli_stmt_get_result($stmt);
    if ($result === false) {
        error_log('OficioClick support request query result failed: ' . mysqli_stmt_error($stmt));
        mysqli_stmt_close($stmt);
        return [];
    }
    $requests = [];
    while ($row = mysqli_fetch_assoc($result)) {
        $requests[] = $row;
    }
    mysqli_stmt_close($stmt);
    return $requests;
}

/** Cambia el estado de una solicitud solo a uno de los valores admitidos. */
function updateSupportRequestStatus(int $requestId, string $status): bool
{
    $db = dbConnection();
    if ($db === null || !in_array($status, ['nueva', 'en_revision', 'resuelta'], true)) {
        return false;
    }

    $stmt = mysqli_prepare(
        $db,
        'UPDATE solicitud_soporte SET estado = ? WHERE id = ?'
    );
    if ($stmt === false) {
        return false;
    }
    mysqli_stmt_bind_param($stmt, 'si', $status, $requestId);
    $updated = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);
    return $updated;
}

/** Registra en auditoría una acción administrativa con sus detalles serializados. */
function logAdminAction(int $adminId, string $action, string $entity, ?int $entityId, array $details = []): bool
{
    $db = dbConnection();
    if ($db === null) {
        error_log('OficioClick could not record an administrative action because the database is unavailable.');
        return false;
    }

    $encodedDetails = json_encode($details, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($encodedDetails === false) {
        error_log('OficioClick could not encode administrative audit details.');
        return false;
    }

    $stmt = mysqli_prepare(
        $db,
        'INSERT INTO admin_action (admin_id, action, entity, entity_id, details) VALUES (?, ?, ?, ?, ?)'
    );
    if ($stmt === false) {
        error_log('OficioClick admin audit insert preparation failed: ' . mysqli_error($db));
        return false;
    }

    mysqli_stmt_bind_param($stmt, 'issis', $adminId, $action, $entity, $entityId, $encodedDetails);
    $success = mysqli_stmt_execute($stmt);
    if (!$success) {
        error_log('OficioClick admin audit insert failed: ' . mysqli_stmt_error($stmt));
    }
    mysqli_stmt_close($stmt);

    return $success;
}

/** Calcula el promedio de estrellas de las reseñas asociadas a un servicio. */
function getAverageRating(int $serviceId): ?float
{
    $db = dbConnection();
    if ($db === null) {
        return null;
    }

    $stmt = mysqli_prepare($db, 'SELECT AVG(c.estrellas) AS rating FROM calificacion c INNER JOIN reserva r ON r.id = c.reserva_id WHERE r.servicio_id = ?');
    if ($stmt === false) {
        error_log('OficioClick rating query preparation failed: ' . mysqli_error($db));
        return null;
    }

    mysqli_stmt_bind_param($stmt, 'i', $serviceId);
    if (!mysqli_stmt_execute($stmt)) {
        error_log('OficioClick rating query failed: ' . mysqli_stmt_error($stmt));
        mysqli_stmt_close($stmt);
        return null;
    }

    $result = mysqli_stmt_get_result($stmt);
    if ($result === false) {
        error_log('OficioClick rating result retrieval failed: ' . mysqli_stmt_error($stmt));
        mysqli_stmt_close($stmt);
        return null;
    }

    $row = mysqli_fetch_assoc($result);
    mysqli_stmt_close($stmt);

    return ($row['rating'] ?? null) === null ? null : (float) $row['rating'];
}

/** Recupera los indicadores agregados que muestra el panel administrativo. */
function fetchDashboardMetrics(): ?array
{
    $db = dbConnection();
    if ($db === null) {
        return null;
    }

    $query = "SELECT
                  (SELECT COUNT(*) FROM usuario) AS users_total,
                  (SELECT COUNT(*) FROM servicio WHERE estado = 'activo') AS active_services,
                  (SELECT COUNT(*)
                   FROM servicio s
                   INNER JOIN usuario worker ON worker.id = s.trabajador_id
                   INNER JOIN rol worker_role ON worker_role.id = worker.rol_id
                   WHERE s.estado = 'activo' AND s.disponible = 1
                     AND worker.estado = 'activo' AND worker_role.nombre = 'Trabajador') AS available_services,
                  (SELECT COUNT(*) FROM reserva) AS reservations_total,
                  (SELECT COUNT(*) FROM reserva WHERE estado = 'pendiente') AS reservations_pending,
                  (SELECT COUNT(*) FROM reserva WHERE estado = 'confirmada') AS reservations_confirmed,
                  (SELECT COUNT(*) FROM reserva WHERE estado = 'finalizada') AS reservations_finished,
                  (SELECT COUNT(*) FROM reserva WHERE estado = 'cancelada') AS reservations_cancelled,
                  (SELECT COUNT(*) FROM calificacion c
                   INNER JOIN reserva r ON r.id = c.reserva_id
                   INNER JOIN servicio s ON s.id = r.servicio_id
                   INNER JOIN usuario worker ON worker.id = s.trabajador_id
                   INNER JOIN rol worker_role ON worker_role.id = worker.rol_id
                   WHERE s.estado = 'activo' AND s.disponible = 1
                     AND worker.estado = 'activo' AND worker_role.nombre = 'Trabajador') AS available_review_count,
                  (SELECT AVG(c.estrellas) FROM calificacion c
                   INNER JOIN reserva r ON r.id = c.reserva_id
                   INNER JOIN servicio s ON s.id = r.servicio_id
                   INNER JOIN usuario worker ON worker.id = s.trabajador_id
                   INNER JOIN rol worker_role ON worker_role.id = worker.rol_id
                   WHERE s.estado = 'activo' AND s.disponible = 1
                     AND worker.estado = 'activo' AND worker_role.nombre = 'Trabajador') AS available_average_rating";
    $result = mysqli_query($db, $query);
    if ($result === false) {
        error_log('OficioClick dashboard metrics query failed: ' . mysqli_error($db));
        return null;
    }

    $row = mysqli_fetch_assoc($result);
    mysqli_free_result($result);
    if ($row === null || $row === false) {
        error_log('OficioClick dashboard metrics query returned no result.');
        return null;
    }

    return [
        'users_total' => (int) $row['users_total'],
        'active_services' => (int) $row['active_services'],
        'available_services' => (int) $row['available_services'],
        'reservations_total' => (int) $row['reservations_total'],
        'reservations_pending' => (int) $row['reservations_pending'],
        'reservations_confirmed' => (int) $row['reservations_confirmed'],
        'reservations_finished' => (int) $row['reservations_finished'],
        'reservations_cancelled' => (int) $row['reservations_cancelled'],
        'available_review_count' => (int) $row['available_review_count'],
        'available_average_rating' => $row['available_average_rating'] === null
            ? null
            : (float) $row['available_average_rating'],
    ];
}

/** Obtiene los agregados de reservas, demanda y calificaciones para los gráficos. */
function fetchAdminAnalyticsData(): ?array
{
    $db = dbConnection();
    if ($db === null) {
        return null;
    }

    $queries = [
        'monthly_reservations' => [
            'sql' => "SELECT DATE_FORMAT(created_at, '%Y-%m') AS month, estado AS status, COUNT(*) AS reservation_count
                      FROM reserva
                      GROUP BY DATE_FORMAT(created_at, '%Y-%m'), estado
                      ORDER BY month, status",
            'fields' => ['month' => 'string', 'status' => 'string', 'reservation_count' => 'int'],
        ],
        'category_demand' => [
            'sql' => "SELECT c.nombre AS category,
                             COUNT(DISTINCT r.id) AS reservation_count,
                             COUNT(DISTINCT CASE
                                 WHEN s.estado = 'activo' AND s.disponible = 1
                                      AND worker.id IS NOT NULL AND worker_role.id IS NOT NULL THEN s.id
                             END) AS available_service_count
                      FROM categoria c
                      LEFT JOIN servicio s ON s.categoria_id = c.id
                      LEFT JOIN reserva r ON r.servicio_id = s.id
                      LEFT JOIN usuario worker ON worker.id = s.trabajador_id AND worker.estado = 'activo'
                      LEFT JOIN rol worker_role ON worker_role.id = worker.rol_id AND worker_role.nombre = 'Trabajador'
                      GROUP BY c.id, c.nombre
                      ORDER BY c.nombre",
            'fields' => ['category' => 'string', 'reservation_count' => 'int', 'available_service_count' => 'int'],
        ],
        'category_ratings' => [
            'sql' => "SELECT c.nombre AS category, cal.estrellas AS stars, COUNT(*) AS rating_count
                      FROM calificacion cal
                      INNER JOIN reserva r ON r.id = cal.reserva_id
                      INNER JOIN servicio s ON s.id = r.servicio_id
                      INNER JOIN categoria c ON c.id = s.categoria_id
                      GROUP BY c.id, c.nombre, cal.estrellas
                      ORDER BY c.nombre, cal.estrellas",
            'fields' => ['category' => 'string', 'stars' => 'int', 'rating_count' => 'int'],
        ],
    ];

    $analytics = [];
    foreach ($queries as $key => $query) {
        $result = mysqli_query($db, $query['sql']);
        if ($result === false) {
            error_log('OficioClick admin analytics query failed (' . $key . '): ' . mysqli_error($db));
            return null;
        }

        $rows = [];
        while ($row = mysqli_fetch_assoc($result)) {
            foreach ($query['fields'] as $field => $type) {
                $row[$field] = $type === 'int' ? (int) $row[$field] : (string) $row[$field];
            }
            $rows[] = $row;
        }
        mysqli_free_result($result);
        $analytics[$key] = $rows;
    }

    return $analytics;
}

/** Solicita al servicio interno de análisis un PNG y valida su respuesta. */
function generateAdminAnalyticsChart(array $analytics): ?string
{
    $analyticsUrl = getenv('ANALYTICS_URL') ?: 'http://127.0.0.1:8000/charts';
    if (filter_var($analyticsUrl, FILTER_VALIDATE_URL) === false) {
        error_log('OficioClick analytics service URL is invalid.');
        return null;
    }

    $payload = json_encode($analytics, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    if ($payload === false) {
        error_log('OficioClick could not encode admin analytics data.');
        return null;
    }

    $context = stream_context_create([
        'http' => [
            'method' => 'POST',
            'header' => "Content-Type: application/json\r\nAccept: image/png\r\n",
            'content' => $payload,
            'timeout' => 8,
            'ignore_errors' => true,
        ],
    ]);
    $chart = @file_get_contents($analyticsUrl, false, $context);
    $responseHeaders = $http_response_header ?? [];
    $statusLine = $responseHeaders[0] ?? '';
    $contentType = '';
    foreach ($responseHeaders as $header) {
        if (stripos($header, 'Content-Type:') === 0) {
            $contentType = trim(substr($header, strlen('Content-Type:')));
            break;
        }
    }

    if (
        $chart === false
        || strlen($chart) > 5 * 1024 * 1024
        || preg_match('/\s200\s/', $statusLine) !== 1
        || stripos($contentType, 'image/png') !== 0
        || substr($chart, 0, 8) !== "\x89PNG\r\n\x1a\n"
    ) {
        error_log('OficioClick analytics service did not return a valid chart image.');
        return null;
    }

    return $chart;
}

/** Prepara filas y encabezados para los conjuntos CSV habilitados al administrador. */
function fetchAdminCsvData(string $dataset): ?array
{
    $analyticsReports = [
        'analytics-reservations-monthly' => [
            'filename' => 'oficioclick_reservas_por_mes.csv',
            'headers' => ['Mes de registro', 'Estado actual', 'Reservas'],
            'source' => 'monthly_reservations',
            'fields' => ['month', 'status', 'reservation_count'],
        ],
        'analytics-category-demand' => [
            'filename' => 'oficioclick_demanda_por_categoria.csv',
            'headers' => ['Categoría', 'Reservas', 'Servicios activos disponibles'],
            'source' => 'category_demand',
            'fields' => ['category', 'reservation_count', 'available_service_count'],
        ],
        'analytics-category-ratings' => [
            'filename' => 'oficioclick_calificaciones_por_categoria.csv',
            'headers' => ['Categoría', 'Estrellas', 'Número de calificaciones'],
            'source' => 'category_ratings',
            'fields' => ['category', 'stars', 'rating_count'],
        ],
    ];

    if (isset($analyticsReports[$dataset])) {
        $analytics = fetchAdminAnalyticsData();
        if ($analytics === null) {
            return null;
        }

        $report = $analyticsReports[$dataset];
        $rows = [];
        foreach ($analytics[$report['source']] as $row) {
            $rows[] = array_map(
                static fn(string $field) => $row[$field],
                $report['fields']
            );
        }

        return [
            'filename' => $report['filename'],
            'headers' => $report['headers'],
            'rows' => $rows,
        ];
    }

    $reports = [
        'reservations' => [
            'filename' => 'oficioclick_reservas.csv',
            'headers' => ['ID reserva', 'Servicio', 'Cliente', 'Fecha', 'Hora', 'Estado', 'Registrada el'],
            'query' => "SELECT r.id, s.titulo, CONCAT(client.nombre, ' ', client.apellido), r.fecha, r.hora, r.estado, r.created_at
                        FROM reserva r
                        INNER JOIN servicio s ON s.id = r.servicio_id
                        INNER JOIN usuario client ON client.id = r.cliente_id
                        ORDER BY r.created_at DESC, r.id DESC",
        ],
        'services' => [
            'filename' => 'oficioclick_servicios.csv',
            'headers' => ['ID servicio', 'Título', 'Categoría', 'Trabajador', 'Precio por hora', 'Estado', 'Disponible', 'Publicado el'],
            'query' => "SELECT s.id, s.titulo, c.nombre, CONCAT(worker.nombre, ' ', worker.apellido), s.precio, s.estado,
                               IF(s.disponible = 1, 'Sí', 'No'), s.created_at
                        FROM servicio s
                        INNER JOIN categoria c ON c.id = s.categoria_id
                        INNER JOIN usuario worker ON worker.id = s.trabajador_id
                        ORDER BY s.created_at DESC, s.id DESC",
        ],
        'users' => [
            'filename' => 'oficioclick_usuarios.csv',
            'headers' => ['ID usuario', 'Nombre', 'Apellido', 'Correo', 'Rol', 'Estado', 'Registrado el'],
            'query' => "SELECT u.id, u.nombre, u.apellido, u.email, r.nombre, u.estado, u.created_at
                        FROM usuario u
                        INNER JOIN rol r ON r.id = u.rol_id
                        ORDER BY u.created_at DESC, u.id DESC",
        ],
    ];

    if ($dataset === 'summary') {
        $metrics = fetchDashboardMetrics();
        if ($metrics === null) {
            return null;
        }

        return [
            'filename' => 'oficioclick_resumen.csv',
            'headers' => ['Indicador', 'Valor'],
            'rows' => [
                ['Usuarios registrados', $metrics['users_total']],
                ['Servicios activos', $metrics['active_services']],
                ['Servicios disponibles', $metrics['available_services']],
                ['Reservas registradas', $metrics['reservations_total']],
                ['Reservas pendientes', $metrics['reservations_pending']],
                ['Reservas confirmadas', $metrics['reservations_confirmed']],
                ['Reservas finalizadas', $metrics['reservations_finished']],
                ['Reservas canceladas', $metrics['reservations_cancelled']],
                [
                    'Promedio de reseñas de servicios disponibles (sobre 5)',
                    $metrics['available_average_rating'] === null ? '' : number_format($metrics['available_average_rating'], 1, '.', ''),
                ],
                ['Número de reseñas incluidas en el promedio', $metrics['available_review_count']],
            ],
        ];
    }

    if (!isset($reports[$dataset])) {
        return null;
    }

    $db = dbConnection();
    if ($db === null) {
        return null;
    }

    $result = mysqli_query($db, $reports[$dataset]['query']);
    if ($result === false) {
        error_log('OficioClick admin CSV query failed (' . $dataset . '): ' . mysqli_error($db));
        return null;
    }

    $rows = [];
    while ($row = mysqli_fetch_row($result)) {
        $rows[] = $row;
    }
    mysqli_free_result($result);

    return [
        'filename' => $reports[$dataset]['filename'],
        'headers' => $reports[$dataset]['headers'],
        'rows' => $rows,
    ];
}

/** Neutraliza prefijos que una hoja de cálculo podría interpretar como fórmulas. */
function csvSafeCell($value): string
{
    if ($value === null) {
        return '';
    }

    $value = (string) $value;
    if (preg_match('/^[\x00-\x20]*[=+\-@]/', $value) === 1) {
        return "'" . $value;
    }

    return $value;
}

/** Transmite una descarga CSV con encabezados seguros y codificación UTF-8. */
function sendCsvDownload(array $csvData): bool
{
    $stream = fopen('php://temp/maxmemory:2097152', 'w+b');
    if ($stream === false) {
        error_log('OficioClick could not create a temporary stream for CSV output.');
        return false;
    }

    if (fwrite($stream, "\xEF\xBB\xBF") === false) {
        error_log('OficioClick could not write the UTF-8 BOM for CSV output.');
        fclose($stream);
        return false;
    }

    $headers = array_map('csvSafeCell', $csvData['headers']);
    if (fputcsv($stream, $headers, ',', '"', '') === false) {
        error_log('OficioClick could not write CSV headers.');
        fclose($stream);
        return false;
    }

    foreach ($csvData['rows'] as $row) {
        $safeRow = array_map('csvSafeCell', $row);
        if (fputcsv($stream, $safeRow, ',', '"', '') === false) {
            error_log('OficioClick could not write a CSV row.');
            fclose($stream);
            return false;
        }
    }

    rewind($stream);
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $csvData['filename'] . '"');
    header('Cache-Control: no-store, private');
    header('X-Content-Type-Options: nosniff');
    if (fpassthru($stream) === false) {
        error_log('OficioClick could not stream the completed CSV download.');
    }
    fclose($stream);

    return true;
}

/** Lista las reseñas públicas vinculadas a las reservas de un servicio. */
function fetchReviewsForService(int $serviceId): array
{
    $db = dbConnection();
    if ($db === null) {
        return [];
    }

    $stmt = mysqli_prepare(
        $db,
        'SELECT c.*, u.nombre, u.apellido
         FROM calificacion c
         INNER JOIN reserva r ON r.id = c.reserva_id
         INNER JOIN usuario u ON u.id = r.cliente_id
         WHERE r.servicio_id = ?
         ORDER BY c.created_at DESC'
    );
    mysqli_stmt_bind_param($stmt, 'i', $serviceId);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $rows = [];
    while ($row = mysqli_fetch_assoc($result)) {
        $rows[] = $row;
    }
    mysqli_stmt_close($stmt);

    return $rows;
}

/** Presenta un valor monetario con separadores usados por la interfaz colombiana. */
function formatMoney(float $amount): string
{
    return '$' . number_format($amount, 0, ',', '.');
}
