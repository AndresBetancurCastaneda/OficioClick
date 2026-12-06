<?php

require_once __DIR__ . '/../app/config.php';
require_once __DIR__ . '/../app/helpers.php';

session_start();
$_SESSION['user'] = ['id' => 1, 'name' => 'Admin', 'role' => 'Administrador'];

function renderAdminPanel(string $page): string
{
    $formErrorDescription = '';
    $metrics = null;
    $categories = [];
    $cities = [];
    $services = [];
    $reviews = [];
    $adminActions = [];
    $users = $page === 'admin-users' ? [[
        'id' => 2,
        'nombre' => 'Ana',
        'apellido' => 'Ejemplo',
        'email' => 'ana@example.test',
        'city_name' => 'Medellín',
        'role_name' => 'Trabajador',
        'estado' => 'activo',
    ]] : [];
    $userFilters = ['role' => '', 'status' => '', 'city_id' => '', 'search' => ''];
    $reservations = [];
    $reservationFilters = [
        'date_from' => '',
        'date_to' => '',
        'status' => '',
        'category_id' => '',
        'search' => '',
    ];
    $supportRequests = [];
    $supportFilters = ['status' => '', 'type' => '', 'search' => ''];

    ob_start();
    include __DIR__ . '/../views/admin-dashboard.php';
    return (string) ob_get_clean();
}

function checkPanel(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
}

$dashboard = renderAdminPanel('admin-dashboard');
$users = renderAdminPanel('admin-users');
$reservations = renderAdminPanel('admin-reservations');
$support = renderAdminPanel('admin-support');

checkPanel(str_contains($dashboard, '<h2>Resumen de datos</h2>'), 'Admin home must show its summary.');
checkPanel(!str_contains($dashboard, 'Paneles de administración'), 'Admin panel links must remain only in the top navigation.');
checkPanel(!str_contains($dashboard, '<h2>Gestión de usuarios</h2>'), 'Admin home must not include user management.');
checkPanel(!str_contains($dashboard, '<h2>Reservas y reportes</h2>'), 'Admin home must not include reservation management.');
checkPanel(!str_contains($dashboard, '<h2>Soporte y quejas</h2>'), 'Admin home must not include support requests.');

checkPanel(str_contains($users, '<h2>Gestión de usuarios</h2>'), 'User panel must show user management.');
checkPanel(str_contains($users, 'Filtrar usuarios'), 'User panel must include its filters.');
checkPanel(str_contains($users, 'name="action" value="change-user-password"'), 'User panel must include an admin password-change form for each user.');
checkPanel(str_contains($users, 'Cambiar contraseña'), 'User panel must provide a password-change action.');
checkPanel(!str_contains($users, '<h2>Reservas y reportes</h2>'), 'User panel must not include reservations.');
checkPanel(!str_contains($users, '<h2>Soporte y quejas</h2>'), 'User panel must not include support requests.');

checkPanel(str_contains($reservations, '<h2>Reservas y reportes</h2>'), 'Reservation panel must show reservations.');
checkPanel(str_contains($reservations, 'Filtrar reservas'), 'Reservation panel must include its filters.');
checkPanel(!str_contains($reservations, '<h2>Gestión de usuarios</h2>'), 'Reservation panel must not include users.');
checkPanel(!str_contains($reservations, '<h2>Soporte y quejas</h2>'), 'Reservation panel must not include support requests.');

checkPanel(str_contains($support, '<h2>Soporte y quejas</h2>'), 'Support panel must show received requests.');
checkPanel(str_contains($support, 'Filtrar solicitudes'), 'Support panel must include its filters.');
checkPanel(!str_contains($support, '<h2>Gestión de usuarios</h2>'), 'Support panel must not include users.');
checkPanel(!str_contains($support, '<h2>Reservas y reportes</h2>'), 'Support panel must not include reservations.');

$_SESSION['user']['email'] = 'admin@example.test';
$formErrorDescription = '';
ob_start();
include __DIR__ . '/../views/support.php';
$supportForm = (string) ob_get_clean();
checkPanel(str_contains($supportForm, '<option value="Cambio de contraseña">Cambio de contraseña</option>'), 'Support form must offer password changes.');
checkPanel(str_contains($supportForm, 'máximo de 3 horas'), 'Support page must explain the password-request response time.');

$sessionUser = $_SESSION['user'];
unset($_SESSION['user']);
ob_start();
include __DIR__ . '/../views/support.php';
$anonymousSupportForm = (string) ob_get_clean();
checkPanel(str_contains($anonymousSupportForm, '<option value="Cambio de contraseña">Cambio de contraseña</option>'), 'Anonymous support form must offer password-change requests.');
checkPanel(!str_contains($anonymousSupportForm, '<option value="Queja cliente">'), 'Anonymous support form must not offer other complaint types.');

ob_start();
include __DIR__ . '/../views/login.php';
$login = (string) ob_get_clean();
checkPanel(str_contains($login, 'index.php?page=support#support-request'), 'Forgot-password message must link to the support request form.');
$_SESSION['user'] = $sessionUser;

fwrite(STDOUT, "Admin panel smoke checks passed.\n");
