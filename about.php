<?php
// Optional About page (shown in the menu only when text is entered in Admin > Settings).
require __DIR__ . '/inc/bootstrap.php';

if (trim(setting('about')) === '') {
    http_response_code(404);
}
$all = db()->query('SELECT * FROM items')->fetchAll();
page_head('About — ' . setting('site_name'), 'page', 'about', '', banner_item($all));
?>
<main class="wrap narrow">
  <h1>About</h1>
  <div class="prose"><?= nl2br(e(setting('about'))) ?></div>
  <?php if (setting('contact_email') !== ''): ?>
    <p class="prose"><a href="mailto:<?= e(setting('contact_email')) ?>"><?= e(setting('contact_email')) ?></a></p>
  <?php endif; ?>
</main>
<?php page_foot();
