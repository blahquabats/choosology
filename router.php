<?php
/**
 * Router for PHP's built-in server (php -S), which ignores .htaccess.
 * Real files and directories that contain an index are served unchanged.
 * The site root and any other path redirect to /index.php#/home.
 * On Apache this file is not a page: a direct request redirects the same way.
 * DreamHost uses .htaccess for the equivalent rules.
 */

function choosology_router_go_home(): void
{
    header('Cache-Control: no-store');
    header('Location: /index.php#/home', true, 302);
    exit;
}

if (PHP_SAPI !== 'cli-server') {
    choosology_router_go_home();
}

$uriPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
if (!is_string($uriPath) || $uriPath === '') {
    $uriPath = '/';
}
$uriPath = rawurldecode($uriPath);
if (strpos($uriPath, "\0") !== false) {
    choosology_router_go_home();
}

$docroot = realpath($_SERVER['DOCUMENT_ROOT'] ?? __DIR__);
if ($docroot === false) {
    $docroot = realpath(__DIR__);
}
if ($docroot === false) {
    choosology_router_go_home();
}

$rootNorm = rtrim(str_replace('\\', '/', $docroot), '/');
$relative = '/' . ltrim(str_replace('\\', '/', $uriPath), '/');
if ($relative !== '/' && substr($relative, -1) === '/') {
    $relative = substr($relative, 0, -1);
}

$candidate = $docroot . str_replace('/', DIRECTORY_SEPARATOR, $relative === '/' ? '' : $relative);
$real = realpath($candidate);
if ($real === false) {
    choosology_router_go_home();
}

$realNorm = str_replace('\\', '/', $real);
$inside = strcasecmp($realNorm, $rootNorm) === 0
    || stripos($realNorm, $rootNorm . '/') === 0;
if (!$inside) {
    choosology_router_go_home();
}

if (strcasecmp($realNorm, $rootNorm . '/router.php') === 0) {
    choosology_router_go_home();
}

if (is_file($real)) {
    return false;
}

if (is_dir($real) && strcasecmp($realNorm, $rootNorm) !== 0) {
    $indexPhp = $real . DIRECTORY_SEPARATOR . 'index.php';
    $indexHtml = $real . DIRECTORY_SEPARATOR . 'index.html';
    if (is_file($indexPhp) || is_file($indexHtml)) {
        return false;
    }
}

choosology_router_go_home();
