<?php
// One section: thumbnail grid and lightbox.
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
page_head($sec['title'] . ' — ' . setting('site_name'), 'page', $sec['slug'], $sec['description'], section_background($sec) ?? banner_item($items));
?>
<main class="wrap">
  <h1><?= e($sec['title']) ?></h1>
  <?php if (trim($sec['description']) !== ''): ?><p class="desc"><?= nl2br(e($sec['description'])) ?></p><?php endif; ?>

  <?php if (!$items): ?>
    <p class="desc">Nothing in this section yet.</p>
  <?php else: ?>
  <?php if (count($items) > 1): ?>
  <p class="showbar"><button type="button" class="playall" id="playall"><svg viewBox="0 0 24 24"><path d="M8 5l11 7-11 7z"/></svg>Slideshow</button></p>
  <?php endif; ?>
  <div class="grid" id="grid" data-interval="<?= (int)setting('interval') ?>">
    <?php foreach ($items as $it): ?>
      <a class="tile" href="<?= e(img_large($it)) ?>"
         style="--w:<?= (int)$it['width'] ?>;--ar:<?= $ar = ($it['width'] && $it['height']) ? round($it['width'] / $it['height'], 5) : 1.5 ?>" data-ar="<?= $ar ?>" data-w="<?= (int)$it['width'] ?>"
         data-tags="<?= e(implode('|', parse_tags($it['tags']))) ?>"
         data-title="<?= e(shown_title($it)) ?>" data-caption="<?= e($it['caption']) ?>">
        <img src="<?= e(img_large($it)) ?>" alt="<?= e(shown_title($it)) ?>" loading="lazy"
             <?php if ($it['width'] && $it['height']): ?>width="<?= (int)$it['width'] ?>" height="<?= (int)$it['height'] ?>"<?php endif; ?>>
        <?php if (shown_title($it) !== ''): ?><span class="cap"><?= e(shown_title($it)) ?></span><?php endif; ?>
      </a>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>
</main>
<script src="<?= e(asset('assets/js/grid.js')) ?>"></script>
<?php page_foot();
