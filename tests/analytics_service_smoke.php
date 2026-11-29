<?php

require_once __DIR__ . '/../app/config.php';
require_once __DIR__ . '/../app/helpers.php';

$analytics = fetchAdminAnalyticsData();
if ($analytics === null) {
    fwrite(STDERR, "Admin analytics data could not be queried." . PHP_EOL);
    exit(1);
}

$chart = generateAdminAnalyticsChart($analytics);
if ($chart === null || substr($chart, 0, 8) !== "\x89PNG\r\n\x1a\n") {
    fwrite(STDERR, "The Python analytics service did not return a PNG chart." . PHP_EOL);
    exit(1);
}

fwrite(STDOUT, "Admin analytics service smoke check passed." . PHP_EOL);
