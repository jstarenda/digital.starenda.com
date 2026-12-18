<?php
// Admin session, CSRF protection, login guard, and the admin page frame.
require __DIR__ . '/../../inc/bootstrap.php';

// The admin folder can be renamed to anything (e.g. "studio-7k2"): all links follow its real name.
define('ADMIN_DIR', basename(dirname(__DIR__)));
function admin_url(string $path = ''): string
{
    return url(ADMIN_DIR . '/' . ltrim($path, '/'));
}

function is_https(): bool
{
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
}

session_name('gal_admin');
session_set_cookie_params([
    'lifetime' => 0,
    'path'     => BASE_URL . '/' . ADMIN_DIR,
    'secure'   => is_https(),
    'httponly' => true,
    'samesite' => 'Lax',
]);
session_start();
header('X-Robots-Tag: noindex, nofollow');
header('X-Frame-Options: SAMEORIGIN');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header('Cache-Control: no-store');

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(16));
    }
    return $_SESSION['csrf'];
}
function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}
function csrf_check(): void
{
    $ok = isset($_POST['csrf'], $_SESSION['csrf']) && hash_equals($_SESSION['csrf'], (string)$_POST['csrf']);
    if (!$ok) {
        http_response_code(400);
        exit('Security token expired. Go back, refresh the page and try again.');
    }
}

function flash(string $msg, string $type = 'ok'): void
{
    $_SESSION['flash'][] = [$type, $msg];
}

function is_setup(): bool { return setting('admin_hash') !== '' && setting('admin_user') !== ''; }

// admin's own css/js live inside the admin folder, so nothing admin-related exists outside it
function admin_asset(string $file): string
{
    $f = dirname(__DIR__) . '/assets/' . $file;
    return admin_url('assets/' . $file) . '?v=' . (is_file($f) ? filemtime($f) : 0);
}
function logged_in(): bool { return !empty($_SESSION['admin']) && is_setup(); }

// Not logged in: the folder address itself leads to the login form; every other admin page answers
// with a plain 404, so nobody poking around can tell what is behind it.
function require_login(): void
{
    if (logged_in()) { return; }
    if (basename($_SERVER['SCRIPT_NAME']) === 'index.php') {
        redirect(admin_url('login.php'));
    }
    http_response_code(404);
    exit('Not found');
}

function admin_head(string $title, string $active = ''): void
{
    $items = [
        'dashboard' => ['index.php', 'Dashboard'],
        'upload'    => ['upload.php', 'Upload'],
        'items'     => ['items.php', 'Artwork'],
        'sections'  => ['sections.php', 'Sections'],
        'settings'  => ['settings.php', 'Settings'],
        'update'    => ['update.php', 'Update'],
    ];
    ?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?= e($title) ?> — Admin</title>
<link rel="icon" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 32 32'%3E%3Crect width='32' height='32' fill='%23000'/%3E%3Ccircle cx='16' cy='16' r='8' fill='none' stroke='%23ddd' stroke-width='2'/%3E%3C/svg%3E">
<link rel="stylesheet" href="<?= e(admin_asset('admin.css')) ?>">
</head>
<body>
<header class="top">
  <a class="brand" href="<?= e(admin_url('')) ?>"><?= e(setting('site_name')) ?> <small>admin</small></a>
  <nav>
    <?php foreach ($items as $k => $v): ?>
      <a href="<?= e(admin_url('' . $v[0])) ?>" class="<?= $active === $k ? 'on' : '' ?>"><?= e($v[1]) ?></a>
    <?php endforeach; ?>
  </nav>
  <div class="right">
    <a href="<?= e(url()) ?>" target="_blank" rel="noopener">View site ↗</a>
    <form method="post" action="<?= e(admin_url('logout.php')) ?>"><?= csrf_field() ?><button class="link">Log out</button></form>
  </div>
</header>
<main class="main">
<?php foreach ($_SESSION['flash'] ?? [] as $f): ?>
  <div class="flash <?= e($f[0]) ?>"><?= e($f[1]) ?></div>
<?php endforeach; unset($_SESSION['flash']); ?>
<h1><?= e($title) ?></h1>
<?php
}

function admin_foot(): void
{
    echo "\n</main>\n</body>\n</html>\n";
}
