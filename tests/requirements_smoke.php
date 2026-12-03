<?php

require_once __DIR__ . '/../app/config.php';
require_once __DIR__ . '/../app/helpers.php';

function verify(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, $message . PHP_EOL);
        exit(1);
    }
}

$cities = cityOptions();
$categories = categoryOptions();
$db = dbConnection();
verify($db !== null, 'The account uniqueness check requires the configured database.');
$emailIndexes = mysqli_query($db, 'SHOW INDEX FROM usuario');
verify($emailIndexes !== false, 'The account email index must be inspectable.');
$emailIsUnique = false;
while ($index = mysqli_fetch_assoc($emailIndexes)) {
    if ($index['Column_name'] === 'email' && (int) $index['Non_unique'] === 0) {
        $emailIsUnique = true;
    }
}
mysqli_free_result($emailIndexes);
verify($emailIsUnique, 'Email must remain unique for active and inactive accounts.');
verify(count($cities) >= 10, 'Expected the Medellin metropolitan-area city list.');
verify(count($categories) === 4, 'Only the four project service categories should be offered.');
verify(findCityById((int) $cities[0]['id']), 'A listed city must be valid for registration.');
verify(isAllowedServiceCategory('Plomería'), 'Plomería must be an allowed category.');
verify(isAllowedServiceCategory('Obra blanca'), 'Obra blanca must be an allowed category.');
verify(!isAllowedServiceCategory('Jardinería'), 'Categories outside the scope must be rejected.');

[$where, $params, $types] = serviceFilterConditions([
    'category' => 'Electricidad',
    'search' => 'instalación',
    'available_only' => true,
    'min_price' => '1000',
    'max_price' => '50000',
    'min_rating' => '3',
]);
verify(strpos($where, 's.disponible = 1') !== false, 'Availability must be included in the catalog filters.');
verify(strpos($where, 'u.estado = "activo"') !== false, 'Inactive workers must not appear in the public catalog.');
verify(strpos($where, 'r.nombre = "Trabajador"') !== false, 'Only worker accounts may publish public services.');
verify(strpos($where, 's.precio >= ?') !== false, 'Minimum price must be included in the catalog filters.');
verify(strpos($where, 's.precio <= ?') !== false, 'Maximum price must be included in the catalog filters.');
verify(strpos($where, 'AVG(cal.estrellas)') !== false, 'Minimum rating must use recorded reviews.');
verify(strlen($types) === count($params), 'Every dynamic catalog filter must have a bound parameter.');

$catalogFilters = ['available_only' => true];
$serviceCount = countServices($catalogFilters);
verify($serviceCount !== null && $serviceCount >= 0, 'Catalog count must be available.');
$services = fetchServices($catalogFilters + ['per_page' => 12, 'page' => 1]);
verify(count($services) <= 12, 'Catalog pagination must respect its page size.');
foreach ($services as $service) {
    verify(isAllowedServiceCategory((string) $service['category_name']), 'Catalog results must stay within the four categories.');
    verify($service['worker_status'] === 'activo', 'Catalog services must belong to active workers.');
    verify($service['worker_role'] === 'Trabajador', 'Catalog services must belong to worker accounts.');
    verify((float) $service['precio'] > 0, 'Published service prices must be positive.');
}

$reservations = fetchReservationsForUser(0, 'Administrador', [
    'status' => 'finalizada',
    'date_from' => '2000-01-01',
]);
foreach ($reservations as $reservation) {
    verify($reservation['estado'] === 'finalizada', 'Admin reservation status filter must be applied.');
    verify($reservation['fecha'] >= '2000-01-01', 'Admin reservation date filter must be applied.');
}

$metrics = fetchDashboardMetrics();
verify($metrics !== null, 'Dashboard metrics must be available.');
verify(isset($metrics['users_total'], $metrics['active_services'], $metrics['reservations_total']), 'Admin summary metrics must include users, active services, and reservations.');
$analytics = fetchAdminAnalyticsData();
verify(
    $analytics !== null
        && isset($analytics['monthly_reservations'], $analytics['category_demand'], $analytics['category_ratings']),
    'Admin analytics must provide monthly reservations, category demand, and category ratings.'
);
foreach ([
    'analytics-reservations-monthly',
    'analytics-category-demand',
    'analytics-category-ratings',
] as $analyticsDataset) {
    verify(
        fetchAdminCsvData($analyticsDataset) !== null,
        'Each analytics report must be exportable as CSV for an administrator.'
    );
}
verify(is_array(fetchAdminServices()), 'Admin service management query must return a list.');
verify(is_array(fetchAdminReviews()), 'Admin review moderation query must return a list.');
verify(is_array(fetchAdminActions()), 'Admin audit query must return a list.');
$users = fetchUsersTable();
verify(count($users) > 0, 'At least one account must be available to administer.');
$profile = fetchUserProfile((int) $users[0]['id']);
verify(
    $profile !== null
        && array_key_exists('email', $profile)
        && array_key_exists('ciudad_id', $profile),
    'Profile details must be retrievable for an existing account, including an optional city.'
);
$userFilters = [
    'role' => $users[0]['role_name'],
    'status' => $users[0]['estado'],
    'search' => $users[0]['email'],
];
if (!empty($users[0]['ciudad_id'])) {
    $userFilters['city_id'] = (int) $users[0]['ciudad_id'];
}
$filteredUsers = fetchUsersTable($userFilters);
verify(
    count(array_filter($filteredUsers, static fn(array $user): bool => (int) $user['id'] === (int) $users[0]['id'])) === 1,
    'Admin user role, status, city, and search filters must include the matching account.'
);

$allAdminReservations = fetchReservationsForUser(0, 'Administrador');
if ($allAdminReservations) {
    $reservationToFind = $allAdminReservations[0];
    $filteredReservations = fetchReservationsForUser(0, 'Administrador', [
        'search' => substr($reservationToFind['titulo'], 0, 40),
    ]);
    verify(
        count(array_filter(
            $filteredReservations,
            static fn(array $reservation): bool => (int) $reservation['id'] === (int) $reservationToFind['id']
        )) === 1,
        'Admin reservation search must find a matching service.'
    );
}

$supportRequests = fetchSupportRequests();
if ($supportRequests) {
    $supportRequestToFind = $supportRequests[0];
    $filteredSupportRequests = fetchSupportRequests([
        'status' => $supportRequestToFind['estado'],
        'type' => $supportRequestToFind['tipo'],
        'search' => substr($supportRequestToFind['asunto'], 0, 40),
    ]);
    verify(
        count(array_filter(
            $filteredSupportRequests,
            static fn(array $request): bool => (int) $request['id'] === (int) $supportRequestToFind['id']
        )) === 1,
        'Admin support status, type, and search filters must find a matching request.'
    );
}

fwrite(STDOUT, "Requirement smoke checks passed." . PHP_EOL);
