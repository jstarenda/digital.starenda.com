<?php
// Local preview only:  php -S localhost:8080 dev-router.php
// Mimics the live server: the .htaccess rewrites, and a real 404 for anything that does not exist.
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$file = __DIR__ . $path;
if (preg_match('#^/(data|inc|uploads/_originals)/#', $path)) { http_response_code(403); return true; }
if (preg_match('#^/work/([a-z0-9-]+)/?$#', $path, $m)) { $_GET['s'] = $m[1]; require __DIR__ . '/section.php'; return true; }
if (preg_match('#^/about/?$#', $path)) { require __DIR__ . '/about.php'; return true; }
if ($path === '/') { require __DIR__ . '/index.php'; return true; }
if (is_file($file)) { return false; }
if (is_dir($file) && is_file(rtrim($file, '/') . '/index.php')) { require rtrim($file, '/') . '/index.php'; return true; }
http_response_code(404); echo 'Not found'; return true;
