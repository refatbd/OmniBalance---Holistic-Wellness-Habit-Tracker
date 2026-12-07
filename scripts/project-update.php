<?php

declare(strict_types=1);

/**
 * Detached CLI worker for 14-step browser-initiated system updates.
 * Usage: php scripts/project-update.php <runId> <storedPackagePath> <optionsJson>
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit(1);
}

$runId = $argv[1] ?? '';
$storedPath = $argv[2] ?? '';
$optionsJson = $argv[3] ?? '{}';

if (! preg_match('/^[a-f0-9]{40}$/', $runId) || $storedPath === '') {
    fwrite(STDERR, "Invalid worker arguments.\n");
    exit(1);
}

$basePath = dirname(__DIR__);
require $basePath.'/vendor/autoload.php';
$app = require $basePath.'/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

$options = json_decode($optionsJson, true);
if (! is_array($options)) {
    $options = [];
}

/** @var App\Services\SystemZipUpdater $updater */
$updater = $app->make(App\Services\SystemZipUpdater::class);
$result = $updater->executeBackgroundRun($runId, $storedPath, $options);

exit(($result['ok'] ?? false) ? 0 : 1);
