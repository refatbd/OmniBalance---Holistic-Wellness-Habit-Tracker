<?php

use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));
define('OMNIBALANCE_PUBLIC_PATH', __DIR__);

$resolveAppRoot = static function (): array {
    $parent = dirname(__DIR__);
    $isAppRoot = static fn (string $dir): bool =>
        $dir !== ''
        && is_file($dir.'/vendor/autoload.php')
        && is_file($dir.'/bootstrap/app.php')
        && is_file($dir.'/artisan');

    // Mode A: Standard Laravel layout (<appRoot>/public/index.php).
    if ($isAppRoot($parent)) {
        return [$parent, 'mode_a'];
    }

    // Mode C: Separate web root (public_html/) locating its private Laravel directory dynamically.
    $candidates = [];

    $pointerFile = __DIR__.'/.omnibalance-root';
    if (is_file($pointerFile)) {
        $pointed = trim((string) @file_get_contents($pointerFile));
        if ($pointed !== '') {
            $candidates[] = $pointed;
        }
    }

    $envRoot = getenv('OMNIBALANCE_APP_ROOT');
    if (is_string($envRoot) && trim($envRoot) !== '') {
        $candidates[] = trim($envRoot);
    }

    foreach (['omnibalance_private', 'omnibalance', 'OmniBalance', 'private', 'app'] as $namedSibling) {
        $candidates[] = $parent.'/'.$namedSibling;
    }

    foreach ($candidates as $candidate) {
        $real = @realpath($candidate);
        if (is_string($real) && $isAppRoot($real)) {
            return [$real, 'mode_c'];
        }
    }

    $entries = @scandir($parent);
    if (is_array($entries)) {
        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $candidate = $parent.'/'.$entry;
            if (is_dir($candidate) && $isAppRoot($candidate)) {
                return [$candidate, 'mode_c'];
            }
        }
    }

    http_response_code(503);
    header('Content-Type: text/plain; charset=UTF-8');
    echo "OmniBalance application root could not be resolved automatically.\n"
        ."If using separate public_html hosting, place the private folder beside public_html "
        ."or set OMNIBALANCE_APP_ROOT / public_html/.omnibalance-root.";
    exit(1);
};

[$appRoot, $detectedMode] = $resolveAppRoot();
define('OMNIBALANCE_DEPLOYMENT_MODE', $detectedMode);

if (file_exists($maintenance = $appRoot.'/storage/framework/maintenance.php')) {
    require $maintenance;
}

$previousErrorReporting = error_reporting();
error_reporting(0);
require $appRoot.'/vendor/autoload.php';
error_reporting($previousErrorReporting);

(function () use ($appRoot) {
    $envPath     = $appRoot.'/.env';
    $examplePath = $appRoot.'/.env.example';

    if (! file_exists($envPath) && file_exists($examplePath)) {
        copy($examplePath, $envPath);
    }

    if (file_exists($envPath)) {
        $fp = @fopen($envPath, 'c+');
        if ($fp !== false) {
            if (@flock($fp, LOCK_EX)) {
                $size = filesize($envPath);
                $envContent = $size > 0 ? (string) fread($fp, $size) : '';

                if (preg_match('/^APP_KEY=\s*$/m', $envContent) || preg_match('/^APP_KEY=\'\'$/m', $envContent)) {
                    $key    = 'base64:'.base64_encode(random_bytes(32));
                    $newEnv = preg_replace('/^APP_KEY=.*$/m', 'APP_KEY='.$key, $envContent);
                    rewind($fp);
                    ftruncate($fp, 0);
                    fwrite($fp, (string) $newEnv);
                    fflush($fp);

                    $configCache = $appRoot.'/bootstrap/cache/config.php';
                    if (file_exists($configCache)) {
                        @unlink($configCache);
                    }
                }
                @flock($fp, LOCK_UN);
            }
            @fclose($fp);
        }
    }
})();

(require_once $appRoot.'/bootstrap/app.php')
    ->handleRequest(Request::capture());
