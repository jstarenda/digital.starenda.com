<?php
// Login (username + password). On the very first visit it asks you to create them.
require __DIR__ . '/inc/auth.php';

$setup = !is_setup();
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $user = trim((string)($_POST['username'] ?? ''));
    $pw   = (string)($_POST['password'] ?? '');

    if ($setup) {
        if (!preg_match('/^[A-Za-z0-9._-]{3,40}$/', $user)) {
            $error = 'Username: 3 to 40 letters, numbers, dot, dash or underscore.';
        } elseif (strlen($pw) < 10) {
            $error = 'Use a password of at least 10 characters.';
        } elseif ($pw !== (string)($_POST['password2'] ?? '')) {
            $error = 'The two passwords do not match.';
        } else {
            set_setting('admin_user', strtolower($user));
            set_setting('admin_hash', password_hash($pw, PASSWORD_DEFAULT));
            session_regenerate_id(true);
            $_SESSION['admin'] = true;
            flash('Login created. Start by checking Settings.');
            redirect(admin_url('settings.php'));
        }
    } else {
        // brake: 8 failures lock logins for 5 minutes
        $locked = (int)setting('fail_count') >= 8 && (time() - (int)setting('fail_last')) < 300;
        if ($locked) {
            $error = 'Too many attempts. Wait a few minutes and try again.';
        } else {
            // always check both, so a wrong username takes as long as a wrong password
            $userOk = hash_equals(setting('admin_user'), strtolower($user));
            $pwOk   = password_verify($pw, setting('admin_hash'));
            if ($userOk && $pwOk) {
                set_setting('fail_count', '0');
                session_regenerate_id(true);
                $_SESSION['admin'] = true;
                redirect(admin_url(''));
            }
            $n = ((time() - (int)setting('fail_last')) > 300 ? 0 : (int)setting('fail_count')) + 1;
            set_setting('fail_count', (string)$n);
            set_setting('fail_last', (string)time());
            sleep(1);
            $error = 'Wrong username or password.';   // deliberately does not say which
        }
    }
}
if (logged_in()) { redirect(admin_url('')); }
?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow, noarchive">
<title><?= $setup ? 'Create login' : 'Log in' ?></title>
<link rel="icon" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 32 32'%3E%3Crect width='32' height='32' fill='%23000'/%3E%3Ccircle cx='16' cy='16' r='8' fill='none' stroke='%23ddd' stroke-width='2'/%3E%3C/svg%3E">
<link rel="stylesheet" href="<?= e(admin_asset('admin.css')) ?>">
</head>
<body class="loginpage">
<form method="post" class="login" autocomplete="on">
  <h1>Log in</h1>
  <p class="muted"><?= $setup ? 'First visit: choose the username and password for this site.' : 'Authorised access only.' ?></p>
  <?php if ($error): ?><div class="flash err"><?= e($error) ?></div><?php endif; ?>
  <?= csrf_field() ?>
  <label>Username <input type="text" name="username" autocomplete="username" autocapitalize="none" spellcheck="false" autofocus required></label>
  <label>Password <input type="password" name="password" autocomplete="<?= $setup ? 'new-password' : 'current-password' ?>" required></label>
  <?php if ($setup): ?>
  <label>Repeat password <input type="password" name="password2" autocomplete="new-password" required></label>
  <?php endif; ?>
  <button class="btn" type="submit"><?= $setup ? 'Create login' : 'Log in' ?></button>
</form>
</body>
</html>
