<?php

require_once __DIR__ . '/../app/config.php';
require_once __DIR__ . '/../app/helpers.php';

/** Solicita un dato textual durante la creación interactiva del primer administrador. */
function promptValue(string $label): string
{
    fwrite(STDOUT, $label . ': ');
    $value = fgets(STDIN);

    return trim($value === false ? '' : $value);
}

/** Lee la contraseña sin mostrarla en el terminal y restaura el eco al terminar. */
function promptPassword(): string
{
    if (!function_exists('stream_isatty') || !stream_isatty(STDIN)) {
        fwrite(STDERR, "Run this command interactively so the password is not echoed." . PHP_EOL);
        exit(1);
    }

    fwrite(STDOUT, 'Password: ');
    exec('stty -echo 2>/dev/null', $output, $status);
    if ($status !== 0) {
        fwrite(STDERR, "Could not disable terminal echo; no administrator was created." . PHP_EOL);
        exit(1);
    }

    try {
        $password = fgets(STDIN);
    } finally {
        exec('stty echo 2>/dev/null');
        fwrite(STDOUT, PHP_EOL);
    }

    return trim($password === false ? '' : $password);
}

/** Informa un error de configuración y termina el proceso sin crear la cuenta. */
function fail(string $message): never
{
    fwrite(STDERR, $message . PHP_EOL);
    exit(1);
}

$name = promptValue('First name');
$lastName = promptValue('Last name');
$email = strtolower(promptValue('Email'));
$phone = promptValue('Phone');
$document = promptValue('Identity document');
$address = promptValue('Address');
$cityName = promptValue('City (default: Medellín)');
$password = promptPassword();

if ($name === '' || $lastName === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    fail('A valid name and email are required.');
}
if ($phone === '' || $document === '' || $address === '' || !isValidAccountPassword($password)) {
    fail('Phone, identity document, address, and a valid password are required.');
}

$db = dbConnection();
if ($db === null) {
    fail('Could not connect to the configured database.');
}

$adminCountResult = mysqli_query(
    $db,
    "SELECT COUNT(*) AS admin_count FROM usuario u JOIN rol r ON r.id = u.rol_id WHERE r.nombre = 'Administrador'"
);
if ($adminCountResult === false) {
    error_log('OficioClick administrator bootstrap query failed: ' . mysqli_error($db));
    fail('Could not check whether an administrator already exists.');
}
$adminCount = (int) (mysqli_fetch_assoc($adminCountResult)['admin_count'] ?? 0);
mysqli_free_result($adminCountResult);
if ($adminCount > 0) {
    fail('An administrator already exists; refusing to create another bootstrap account.');
}

$cityName = $cityName === '' ? 'Medellín' : $cityName;
$cityResult = mysqli_prepare($db, 'SELECT id FROM ciudad WHERE nombre = ? LIMIT 1');
if ($cityResult === false) {
    error_log('OficioClick administrator city query preparation failed: ' . mysqli_error($db));
    fail('Could not prepare the city lookup.');
}
mysqli_stmt_bind_param($cityResult, 's', $cityName);
if (!mysqli_stmt_execute($cityResult)) {
    error_log('OficioClick administrator city query failed: ' . mysqli_stmt_error($cityResult));
    mysqli_stmt_close($cityResult);
    fail('Could not find the selected city.');
}
$cityResultSet = mysqli_stmt_get_result($cityResult);
if ($cityResultSet === false) {
    error_log('OficioClick administrator city result failed: ' . mysqli_error($db));
    mysqli_stmt_close($cityResult);
    fail('Could not read the selected city.');
}
$cityRow = mysqli_fetch_assoc($cityResultSet);
mysqli_free_result($cityResultSet);
mysqli_stmt_close($cityResult);
if (!$cityRow) {
    fail('The selected city is not in the application catalog.');
}

$roleResult = mysqli_query($db, "SELECT id FROM rol WHERE nombre = 'Administrador' LIMIT 1");
if ($roleResult === false) {
    error_log('OficioClick administrator role query failed: ' . mysqli_error($db));
    fail('Could not find the administrator role.');
}
$roleRow = mysqli_fetch_assoc($roleResult);
mysqli_free_result($roleResult);
if (!$roleRow) {
    fail('The administrator role is missing from the database schema.');
}

$userId = insertUserAccount(
    $db,
    (int) $roleRow['id'],
    (int) $cityRow['id'],
    $name,
    $lastName,
    $email,
    $phone,
    $document,
    $address,
    $password
);
if ($userId === false) {
    fail('Could not create the administrator; inspect the server log for details.');
}

fwrite(STDOUT, "Administrator account created (user ID {$userId})." . PHP_EOL);
