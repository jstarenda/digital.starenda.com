<?php
// One section: thumbnail grid, tag filters, lightbox.
require __DIR__ . '/inc/bootstrap.php';

$sec = section_by_slug((string)($_GET['s'] ?? ''));
if (!$sec) {
    http_response_code(404);
    page_head('Not found — ' . setting('site_name'));
    echo '<main class="wrap"><h1>Not found</h1><p class="desc"><a href="' . e(url()) . '">Back to home</a></p></main>';
    page_foot();
    exit;
}

$items = items_in_section((int)$sec['id']);
$tags  = [];
foreach ($items as $it) {
    foreach (parse_tags($it['tags']) as $t) {
        $tags[$t] = ($tags[$t] ?? 0) + 1;
    }
}
ksort($tags);

// Gallery boxes: on a main section with subgalleries, or on one of its subgalleries, list "All" + each subgallery
$main = (int)$sec['parent_id'] > 0 ? section_by_id((int)$sec['parent_id']) : $sec;
$gals = [];
foreach (section_tree() as $m) {
    if ($main && (int)$m['id'] === (int)$main['id']) {
        $subs = array_filter($m['subs'], fn($x) => (int)$x['n'] > 0);
        if ($subs) { $gals = array_merge([['slug' => $m['slug'], 'title' => 'All', 'n' => $m['total']]], $subs); }
    }
}

page_head($sec['title'] . ' — ' . setting('site_name'), 'page', $sec['slug'], $sec['description'], banner_item($items));
?>
<main class="wrap">
  <h1><?= e($sec['title']) ?></h1>
  <?php if (trim($sec['description']) !== ''): ?><p class="desc"><?= nl2br(e($sec['description'])) ?></p><?php endif; ?>

  <?php if ($gals): ?>
  <nav class="filters" aria-label="Galleries">
    <?php foreach ($gals as $g): ?>
      <a href="<?= e(url('work/' . $g['slug'])) ?>" class="<?= $g['slug'] === $sec['slug'] ? 'on' : '' ?>"<?= $g['slug'] === $sec['slug'] ? ' aria-current="page"' : '' ?>><?= e($g['title']) ?> <span><?= (int)$g['n'] ?></span></a>
    <?php endforeach; ?>
  </nav>
  <?php endif; ?>

  <?php if (count($tags) > 0): ?>
  <div class="filters" role="group" aria-label="Filter">
    <button type="button" class="on" data-tag="*">All <span><?= count($items) ?></span></button>
    <?php foreach ($tags as $t => $n): ?>
      <button type="button" data-tag="<?= e($t) ?>"><?= e($t) ?> <span><?= $n ?></span></button>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>

  <?php if (!$items): ?>
    <p class="desc">Nothing in this section yet.</p>
  <?php else: ?>
  <div class="grid" id="grid">
    <?php foreach ($items as $it): ?>
      <a class="tile" href="<?= e(img_large($it)) ?>"
         style="--w:<?= (int)$it['width'] ?>;--ar:<?= $ar = ($it['width'] && $it['height']) ? round($it['width'] / $it['height'], 5) : 1.5 ?>" data-ar="<?= $ar ?>" data-w="<?= (int)$it['width'] ?>"
         data-tags="<?= e(implode('|', parse_tags($it['tags']))) ?>"
         data-title="<?= e($it['title']) ?>" data-caption="<?= e($it['caption']) ?>">
        <img src="<?= e(img_large($it)) ?>" alt="<?= e($it['title']) ?>" loading="lazy"
             <?php if ($it['width'] && $it['height']): ?>width="<?= (int)$it['width'] ?>" height="<?= (int)$it['height'] ?>"<?php endif; ?>>
        <?php if ($it['title'] !== ''): ?><span class="cap"><?= e($it['title']) ?></span><?php endif; ?>
      </a>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>
</main>
<script src="<?= e(asset('assets/js/grid.js')) ?>"></script>
<?php page_foot();
