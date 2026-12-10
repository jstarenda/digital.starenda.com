<?php
require __DIR__ . '/inc/auth.php';
require_login();

$total    = (int)db()->query('SELECT COUNT(*) FROM items')->fetchColumn();
$featured = (int)db()->query('SELECT COUNT(*) FROM items WHERE featured = 1')->fetchColumn();
$recent   = db()->query('SELECT i.*, s.title AS section_title FROM items i JOIN sections s ON s.id = i.section_id ORDER BY i.id DESC LIMIT 12')->fetchAll();
$secs     = sections();

admin_head('Dashboard', 'dashboard');
?>
<div class="stats">
  <div class="stat"><b><?= $total ?></b><span>artworks</span></div>
  <div class="stat"><b><?= count($secs) ?></b><span>sections</span></div>
  <div class="stat"><b><?= $featured ?></b><span>featured on home</span></div>
</div>

<p><a class="btn" href="<?= e(admin_url('upload.php')) ?>">Upload artwork</a>
   <a class="btn ghost" href="<?= e(admin_url('sections.php')) ?>">Manage sections</a></p>

<?php if ($total > 0 && $featured === 0): ?>
  <p class="muted">Nothing is featured yet, so the home page is empty. In <b>Artwork</b>, tick pieces and press <b>★ Feature</b> (or use the ☆ on a single piece) to choose what the home slideshow shows.</p>
<?php endif; ?>

<?php if ($recent): ?>
<h2>Recently added</h2>
<div class="cards">
  <?php foreach ($recent as $it): ?>
    <a class="card" href="<?= e(admin_url('edit.php?id=' . $it['id'])) ?>">
      <img src="<?= e(img_large($it)) ?>" alt="" loading="lazy">
      <span class="t"><?= e($it['title'] ?: 'Untitled') ?></span>
      <span class="s"><?= e($it['section_title']) ?></span>
    </a>
  <?php endforeach; ?>
</div>
<?php endif; ?>
<?php admin_foot();
