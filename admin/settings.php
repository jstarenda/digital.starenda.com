<?php
require __DIR__ . '/inc/auth.php';
require_login();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    if (($_POST['action'] ?? '') === 'password') {
        $cur = (string)$_POST['current']; $new = (string)$_POST['new'];
        $user = trim((string)$_POST['username']);
        if (!password_verify($cur, setting('admin_hash'))) {
            flash('Current password is wrong.', 'err');
        } elseif (!preg_match('/^[A-Za-z0-9._-]{3,40}$/', $user)) {
            flash('Username: 3 to 40 letters, numbers, dot, dash or underscore.', 'err');
        } elseif ($new !== '' && strlen($new) < 10) {
            flash('New password needs at least 10 characters.', 'err');
        } elseif ($new !== (string)$_POST['new2']) {
            flash('The new passwords do not match.', 'err');
        } else {
            set_setting('admin_user', strtolower($user));
            if ($new !== '') { set_setting('admin_hash', password_hash($new, PASSWORD_DEFAULT)); }
            flash('Login details updated.');
        }
    } else {
        set_setting('site_name', trim((string)$_POST['site_name']) ?: 'My Gallery');
        set_setting('tagline', trim((string)$_POST['tagline']));
        $mail = trim((string)$_POST['contact_email']);
        set_setting('contact_email', ($mail === '' || filter_var($mail, FILTER_VALIDATE_EMAIL)) ? $mail : '');
        set_setting('about', trim((string)$_POST['about']));
        set_setting('interval', (string)min(60, max(2, (int)$_POST['interval'])));
        set_setting('autoplay', !empty($_POST['autoplay']) ? '1' : '0');
        flash('Settings saved.');
    }
    redirect(admin_url('settings.php'));
}

admin_head('Settings', 'settings');
?>
<form method="post" class="panel">
  <?= csrf_field() ?>
  <div class="row">
    <label>Site name <input type="text" name="site_name" value="<?= e(setting('site_name')) ?>"></label>
    <label>Tagline <input type="text" name="tagline" value="<?= e(setting('tagline')) ?>"></label>
  </div>
  <label>Contact email <small>(adds a Contact link to the menu)</small> <input type="email" name="contact_email" value="<?= e(setting('contact_email')) ?>"></label>
  <label>About text <small>(adds an About page to the menu; leave empty for none)</small> <textarea name="about" rows="5"><?= e(setting('about')) ?></textarea></label>

  <h2>Home slideshow</h2>
  <p class="muted">Every piece is shown whole, at its own proportions: never cropped or stretched.</p>
  <label class="narrow">Seconds per slide <input type="number" name="interval" min="2" max="60" value="<?= (int)setting('interval') ?>"></label>
  <label class="check"><input type="checkbox" name="autoplay" value="1" <?= setting('autoplay') === '1' ? 'checked' : '' ?>> Start playing automatically</label>

  <p><button class="btn" type="submit">Save settings</button></p>
</form>

<h2>Login details</h2>
<form method="post" class="panel">
  <?= csrf_field() ?><input type="hidden" name="action" value="password">
  <label>Username <input type="text" name="username" value="<?= e(setting('admin_user')) ?>" autocomplete="username" required></label>
  <label>Current password <small>(needed to change anything here)</small> <input type="password" name="current" autocomplete="current-password" required></label>
  <div class="row">
    <label>New password <small>(leave empty to keep the current one)</small> <input type="password" name="new" autocomplete="new-password"></label>
    <label>Repeat new password <input type="password" name="new2" autocomplete="new-password"></label>
  </div>
  <button class="btn" type="submit">Save login details</button>
</form>
<?php admin_foot();
