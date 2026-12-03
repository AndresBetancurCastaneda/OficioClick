<?php

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/helpers.php';

// Configura la cookie antes de iniciar la sesión para proteger su identificador.
if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');

    $isHttps = APP_FORCE_SECURE_COOKIES
        || (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== '' && $_SERVER['HTTPS'] !== 'off');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);

    session_start();
}

// Valida la sesión y registra el estado de la base para la solicitud actual.
enforceSessionIdleTimeout(time());

if (!ensureDatabase()) {
    $_SESSION['db_status'] = 'warning';
}
