<?php

declare(strict_types=1);

/**
 * Maintainer release packager for OmniBalance.
 *
 * Builds ONE unified production release ZIP outside the project root:
 *   - omnibalance-release.zip (Mode A public/ + Mode B root compatibility + DEPLOYMENT_GUIDE.md for zero-SSH Mode C)
 */

$projectRoot = dirname(__DIR__);
$outputDir = dirname($projectRoot).DIRECTORY_SEPARATOR.'releases';

if (! is_dir($outputDir) && ! mkdir($outputDir, 0775, true) && ! is_dir($outputDir)) {
    fwrite(STDERR, "Failed to create output directory: {$outputDir}\n");
    exit(1);
}

$excludedExact = [
    '.env',
    '.env.backup',
    '.phpunit.result.cache',
    'router.php',
    'check_user.php',
    'create_admin.php',
    'fix_admin.php',
    'CRON_FPM_AUDIT.md',
    'CHANGED_FILES.md',
    'SECURITY_REVIEW.md',
    'storage/installed.lock',
    'storage/framework/install.lock',
    'storage/framework/system-update.lock',
    'storage/framework/install-finished.flag',
];

$excludedPrefixes = [
    '.git/',
    '.github/',
    'node_modules/',
    'tests/',
    'docs/',
    'scripts/',
    'storage/logs/',
    'storage/app/updates/',
    'storage/app/private/installer-token',
    'storage/app/private/system-backups/',
    'storage/app/private/system-updates/',
    'storage/framework/cache/data/',
    'storage/framework/sessions/',
    'storage/framework/testing/',
    'storage/framework/views/',
    'bootstrap/cache/',
    'public/update-progress/',
    'update-progress/',
];

$shouldExclude = static function (string $relPath) use ($excludedExact, $excludedPrefixes): bool {
    $norm = str_replace('\\', '/', ltrim($relPath, '/\\'));
    if ($norm === '') {
        return false;
    }
    if (in_array($norm, $excludedExact, true) || $norm === 'storage/installed') {
        return true;
    }
    if (preg_match('/\.(sqlite|sqlite3|db|log|bak|old|orig|save|zip)$/i', $norm) === 1) {
        return true;
    }
    if (preg_match('#^database/[^/]+\.(sqlite|sqlite3|db)$#i', $norm) === 1) {
        return true;
    }
    if (preg_match('#^(SECURITY_REVIEW[^/]*\.md|[^/]*AUDIT[^/]*\.md)$#i', $norm) === 1) {
        return true;
    }
    if (preg_match('#^phpunit\.xml(\.dist)?$#i', $norm) === 1) {
        return true;
    }
    foreach ($excludedPrefixes as $prefix) {
        if ($norm === rtrim($prefix, '/') || str_starts_with($norm, $prefix)) {
            return true;
        }
    }

    return false;
};

$addTree = static function (ZipArchive $zip, string $sourceDir, string $zipPrefix, callable $filter) {
    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($sourceDir, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::SELF_FIRST,
    );

    $prefix = $zipPrefix !== '' ? rtrim(str_replace('\\', '/', $zipPrefix), '/').'/' : '';

    foreach ($it as $fileInfo) {
        $fullPath = $fileInfo->getPathname();
        $rel = str_replace('\\', '/', substr($fullPath, strlen($sourceDir) + 1));

        if ($filter($rel)) {
            continue;
        }

        $entryName = $prefix.$rel;
        if ($fileInfo->isDir()) {
            $zip->addEmptyDir($entryName);
        } else {
            $zip->addFile($fullPath, $entryName);
        }
    }
};

$ensureSkeletonDirs = static function (ZipArchive $zip): void {
    foreach ([
        'bootstrap/cache',
        'storage/app/private',
        'storage/app/public',
        'storage/framework/cache/data',
        'storage/framework/sessions',
        'storage/framework/views',
        'storage/logs',
        'public/update-progress',
    ] as $dir) {
        $zip->addEmptyDir($dir);
    }
};

// Keep ONLY one unified release ZIP (remove any legacy split or separate Mode C ZIPs)
foreach (['omnibalance-hybrid-ab-release.zip', 'omnibalance-mode-c-release.zip'] as $legacyZip) {
    @unlink($outputDir.DIRECTORY_SEPARATOR.$legacyZip);
}

$releasePath = $outputDir.DIRECTORY_SEPARATOR.'omnibalance-release.zip';
@unlink($releasePath);

$zip = new ZipArchive();
if ($zip->open($releasePath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
    fwrite(STDERR, "Failed to open {$releasePath}\n");
    exit(1);
}

$addTree($zip, $projectRoot, '', $shouldExclude);
$ensureSkeletonDirs($zip);
$zip->close();

echo "Built single unified release:\n  - {$releasePath} (".filesize($releasePath)." bytes)\n";
