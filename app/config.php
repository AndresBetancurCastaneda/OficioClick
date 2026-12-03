<?php

date_default_timezone_set('America/Bogota');

define('APP_ROOT', dirname(__DIR__));
define('APP_NAME', 'OficioClick');
define('APP_ENV', strtolower(getenv('APP_ENV') ?: 'development'));
define('APP_BASE_URL', rtrim(getenv('APP_BASE_URL') ?: 'http://localhost:8080', '/'));
define(
    'APP_FORCE_SECURE_COOKIES',
    filter_var(getenv('APP_FORCE_SECURE_COOKIES') ?: 'false', FILTER_VALIDATE_BOOLEAN)
);
define('DB_HOST', getenv('DB_HOST') ?: '127.0.0.1');
define('DB_PORT', (int) (getenv('DB_PORT') ?: 3306));
define('DB_USER', getenv('DB_USER') ?: 'root');
$databasePassword = getenv('DB_PASS');
define('DB_PASS', $databasePassword === false ? '' : $databasePassword);
define('DB_NAME', getenv('DB_NAME') ?: 'oficioclick');

if (!in_array(APP_ENV, ['development', 'test', 'production'], true)) {
    error_log('OficioClick rejected an unsupported APP_ENV value.');
    $message = 'La configuración de ambiente no es válida. Revisa los logs del servidor.';
    if (PHP_SAPI === 'cli') {
        fwrite(STDERR, $message . PHP_EOL);
        exit(1);
    }
    http_response_code(503);
    exit($message);
}

/** Devuelve errores que impedirían iniciar con una configuración segura de producción. */
function productionConfigurationErrors(array $settings): array
{
    $errors = [];
    $url = parse_url((string) ($settings['base_url'] ?? ''));
    $host = strtolower((string) ($url['host'] ?? ''));
    $isPrivateOrReservedIp = filter_var($host, FILTER_VALIDATE_IP) !== false
        && filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false;
    $reservedHost = in_array($host, ['localhost', '127.0.0.1', 'example.com', 'example.net', 'example.org'], true)
        || $isPrivateOrReservedIp
        || preg_match('/\.(example|test|invalid|localhost)\z/i', $host) === 1;

    if (($settings['db_user'] ?? '') === '' || ($settings['db_user'] ?? '') === 'root') {
        $errors[] = 'DB_USER must be a dedicated application account';
    }
    if (strlen((string) ($settings['db_pass'] ?? '')) < 32) {
        $errors[] = 'DB_PASS must contain at least 32 characters';
    }
    if (empty($settings['secure_cookies'])) {
        $errors[] = 'APP_FORCE_SECURE_COOKIES must be true behind HTTPS';
    }
    if (
        !is_array($url)
        || ($url['scheme'] ?? '') !== 'https'
        || $host === ''
        || strpos($host, '.') === false
        || $reservedHost
    ) {
        $errors[] = 'APP_BASE_URL must be the public HTTPS URL';
    }

    return $errors;
}

if (APP_ENV === 'production') {
    ini_set('display_errors', '0');
    ini_set('log_errors', '1');

    $configurationErrors = productionConfigurationErrors([
        'base_url' => APP_BASE_URL,
        'db_user' => DB_USER,
        'db_pass' => DB_PASS,
        'secure_cookies' => APP_FORCE_SECURE_COOKIES,
    ]);

    if ($configurationErrors !== []) {
        error_log('OficioClick production configuration rejected: ' . implode('; ', $configurationErrors));
        $message = 'La configuración de producción está incompleta. Revisa los logs del servidor.';
        if (PHP_SAPI === 'cli') {
            fwrite(STDERR, $message . PHP_EOL);
            exit(1);
        }
        http_response_code(503);
        exit($message);
    }
}
