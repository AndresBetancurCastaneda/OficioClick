<?php

require_once __DIR__ . '/../app/config.php';
require_once __DIR__ . '/../app/helpers.php';

function promptPromotionValue(string $label): string
{
    fwrite(STDOUT, $label . ': ');
    $value = fgets(STDIN);

    return trim($value === false ? '' : $value);
}

function failPromotion(mysqli $db, string $message, bool $inTransaction = false): never
{
    if ($inTransaction) {
        mysqli_rollback($db);
    }

    fwrite(STDERR, $message . PHP_EOL);
    exit(1);
}

$email = strtolower(promptPromotionValue('Existing account email'));
$document = promptPromotionValue('Identity document');

if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $document === '') {
    fwrite(STDERR, 'A valid account email and identity document are required.' . PHP_EOL);
    exit(1);
}

$confirmation = promptPromotionValue('Type PROMOTE to grant this account administrator access');
if ($confirmation !== 'PROMOTE') {
    fwrite(STDERR, 'Promotion cancelled; no account was changed.' . PHP_EOL);
    exit(1);
}

$db = dbConnection();
if ($db === null) {
    fwrite(STDERR, 'Could not connect to the configured database.' . PHP_EOL);
    exit(1);
}

$roleResult = mysqli_query($db, "SELECT id FROM rol WHERE nombre = 'Administrador' LIMIT 1");
if ($roleResult === false) {
    error_log('OficioClick administrator promotion role query failed: ' . mysqli_error($db));
    fwrite(STDERR, 'Could not find the administrator role.' . PHP_EOL);
    exit(1);
}
$roleRow = mysqli_fetch_assoc($roleResult);
mysqli_free_result($roleResult);
if (!$roleRow) {
    fwrite(STDERR, 'The administrator role is missing from the database schema.' . PHP_EOL);
    exit(1);
}
$adminRoleId = (int) $roleRow['id'];

if (!mysqli_begin_transaction($db)) {
    error_log('OficioClick administrator promotion transaction could not start: ' . mysqli_error($db));
    fwrite(STDERR, 'Could not start the administrator promotion safely.' . PHP_EOL);
    exit(1);
}

$accountStmt = mysqli_prepare(
    $db,
    'SELECT u.id, u.rol_id, r.nombre AS role_name
     FROM usuario u
     JOIN rol r ON r.id = u.rol_id
     WHERE u.email = ? AND u.documento_identidad = ?
     LIMIT 1
     FOR UPDATE'
);
if ($accountStmt === false) {
    error_log('OficioClick administrator promotion account query preparation failed: ' . mysqli_error($db));
    failPromotion($db, 'Could not prepare the account lookup.', true);
}
mysqli_stmt_bind_param($accountStmt, 'ss', $email, $document);
if (!mysqli_stmt_execute($accountStmt)) {
    error_log('OficioClick administrator promotion account query failed: ' . mysqli_stmt_error($accountStmt));
    mysqli_stmt_close($accountStmt);
    failPromotion($db, 'Could not look up the account.', true);
}
$accountResult = mysqli_stmt_get_result($accountStmt);
if ($accountResult === false) {
    error_log('OficioClick administrator promotion account result failed: ' . mysqli_stmt_error($accountStmt));
    mysqli_stmt_close($accountStmt);
    failPromotion($db, 'Could not read the account lookup result.', true);
}
$account = mysqli_fetch_assoc($accountResult);
mysqli_free_result($accountResult);
mysqli_stmt_close($accountStmt);

if (!$account) {
    failPromotion($db, 'No account matched both values; no account was changed.', true);
}

if ((int) $account['rol_id'] === $adminRoleId) {
    mysqli_commit($db);
    fwrite(STDOUT, 'This account is already an administrator; no change was needed.' . PHP_EOL);
    exit(0);
}

$adminCountResult = mysqli_query(
    $db,
    "SELECT COUNT(*) AS admin_count
     FROM usuario u
     JOIN rol r ON r.id = u.rol_id
     WHERE r.nombre = 'Administrador'"
);
if ($adminCountResult === false) {
    error_log('OficioClick administrator promotion count query failed: ' . mysqli_error($db));
    failPromotion($db, 'Could not check whether another administrator exists.', true);
}
$adminCount = (int) (mysqli_fetch_assoc($adminCountResult)['admin_count'] ?? 0);
mysqli_free_result($adminCountResult);
if ($adminCount > 0) {
    failPromotion($db, 'An administrator already exists; no account was changed.', true);
}

$updateStmt = mysqli_prepare($db, 'UPDATE usuario SET rol_id = ? WHERE id = ? AND rol_id <> ?');
if ($updateStmt === false) {
    error_log('OficioClick administrator promotion update preparation failed: ' . mysqli_error($db));
    failPromotion($db, 'Could not prepare the account update.', true);
}
$userId = (int) $account['id'];
mysqli_stmt_bind_param($updateStmt, 'iii', $adminRoleId, $userId, $adminRoleId);
if (!mysqli_stmt_execute($updateStmt)) {
    error_log('OficioClick administrator promotion update failed: ' . mysqli_stmt_error($updateStmt));
    mysqli_stmt_close($updateStmt);
    failPromotion($db, 'Could not promote the account.', true);
}
$updatedRows = mysqli_stmt_affected_rows($updateStmt);
mysqli_stmt_close($updateStmt);
if ($updatedRows !== 1) {
    failPromotion($db, 'The account was not changed; verify its current role and try again.', true);
}

if (!mysqli_commit($db)) {
    error_log('OficioClick administrator promotion commit failed: ' . mysqli_error($db));
    failPromotion($db, 'Could not confirm the promotion; inspect the database before retrying.', true);
}

fwrite(STDOUT, "Existing account promoted to administrator (user ID {$userId}); its email and password are unchanged." . PHP_EOL);
