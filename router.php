<?php

// Local dev router for PHP's built-in server (enforces sensitive-path blocking parity).
$uri = urldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?: '/');
$trimmed = ltrim($uri, '/');

$blockedPattern = '#^(\.|(app|bootstrap|config|database|deployment|docs|resources|routes|scripts|storage|tests|vendor)(/|$)|composer\.(json|lock)$|package(-lock)?\.json$|artisan$|phpunit\.xml|router\.php$|.*\.(php|md|sqlite|sqlite3|db|sql|zip|tar|gz|bak|old|orig|save|log)$)#i';

if ($trimmed !== '' && $trimmed !== 'index.php' && preg_match($blockedPattern, $trimmed) === 1) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=UTF-8');
    echo 'Not Found';
    exit;
}

if ($uri !== '/' && file_exists(__DIR__.$uri) && ! is_dir(__DIR__.$uri)) {
    return false;
}

require __DIR__.'/index.php';
