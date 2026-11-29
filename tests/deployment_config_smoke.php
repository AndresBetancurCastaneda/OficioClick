<?php

require_once __DIR__ . '/../app/config.php';

$validSettings = [
    'base_url' => 'https://oficioclick-demo.net',
    'db_user' => 'oficioclick_app',
    'db_pass' => str_repeat('a', 32),
    'secure_cookies' => true,
];

if (productionConfigurationErrors($validSettings) !== []) {
    fwrite(STDERR, "A complete production configuration must be accepted." . PHP_EOL);
    exit(1);
}

$invalidSettings = $validSettings;
$invalidSettings['base_url'] = 'http://localhost:8080';
$invalidSettings['db_user'] = 'root';
$invalidSettings['db_pass'] = 'short';
$invalidSettings['secure_cookies'] = false;

if (count(productionConfigurationErrors($invalidSettings)) !== 4) {
    fwrite(STDERR, "Incomplete production settings must be rejected with actionable errors." . PHP_EOL);
    exit(1);
}

$privateAddressSettings = $validSettings;
$privateAddressSettings['base_url'] = 'https://192.168.1.10';
if (productionConfigurationErrors($privateAddressSettings) === []) {
    fwrite(STDERR, "A private network address must not be accepted as a public production URL." . PHP_EOL);
    exit(1);
}

fwrite(STDOUT, "Deployment configuration smoke checks passed." . PHP_EOL);
