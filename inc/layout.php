<?php
// Shared page frame for the public site.

function page_head(string $title, string $class = 'page', string $current = '', string $description = '', $banner = null): void   // $banner: an artwork row or an image URL
{
    $name = setting('site_name');
    ?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title) ?></title>
<?php if ($description !== ''): ?><meta name="description" content="<?= e($description) ?>">
<?php endif; ?>
<link rel="icon" href="<?= e(asset('favicon.ico')) ?>" sizes="48x48">
<link rel="icon" type="image/png" href="<?= e(asset('assets/icons/icon-32.png')) ?>" sizes="32x32">
<link rel="icon" type="image/png" href="<?= e(asset('assets/icons/icon-192.png')) ?>" sizes="192x192">
<link rel="apple-touch-icon" href="<?= e(asset('apple-touch-icon.png')) ?>">
<link rel="manifest" href="<?= e(url('site.webmanifest')) ?>">
<link rel="stylesheet" href="<?= e(asset('assets/css/site.css')) ?>">
<noscript><style>.tile img{opacity:1}</style></noscript>
</head>
<body class="<?= e($class) ?><?= $banner ? ' has-banner' : '' ?>">
<?php if ($banner): ?>
<div class="banner" aria-hidden="true"><img src="<?= e(is_array($banner) ? img_large($banner) : $banner) ?>" alt=""></div>
<?php endif; ?>
<?php
    $cur  = $current !== '' ? section_by_slug($current) : null;
    $mainId = $cur ? ((int)$cur['parent_id'] ?: (int)$cur['id']) : 0;
    $tree = array_filter(section_tree(), fn($m) => $m['total'] > 0);
    $subs = [];
    foreach ($tree as $m) { if ((int)$m['id'] === $mainId) { $subs = array_filter($m['subs'], fn($x) => (int)$x['n'] > 0); $mainSlug = $m['slug']; } }
?>
<header class="chips">
  <a class="chip brand" href="<?= e(url()) ?>">
    <span class="name"><?= e($name) ?></span>
    <?php if (setting('tagline') !== ''): ?><span class="tagline"><?= e(setting('tagline')) ?></span><?php endif; ?>
  </a>
  <div class="navs">
    <nav class="chip nav" aria-label="Main sections">
      <?php foreach ($tree as $m): ?>
        <a href="<?= e(url('work/' . $m['slug'])) ?>" class="<?= (int)$m['id'] === $mainId ? 'on' : '' ?>"><?= e($m['title']) ?></a>
      <?php endforeach; ?>
      <?php if (trim(setting('about')) !== ''): ?>
        <a href="<?= e(url('about')) ?>" class="<?= $current === 'about' ? 'on' : '' ?>">About</a>
      <?php endif; ?>
      <?php if (setting('contact_email') !== ''): ?>
        <a href="mailto:<?= e(setting('contact_email')) ?>">Contact</a>
      <?php endif; ?>
    </nav>
    <?php if (count($subs) > 0): ?>
    <nav class="chip nav sub" aria-label="Subsections">
      <a href="<?= e(url('work/' . $mainSlug)) ?>" class="<?= $current === $mainSlug ? 'on' : '' ?>">All</a>
      <?php foreach ($subs as $x): ?>
        <a href="<?= e(url('work/' . $x['slug'])) ?>" class="<?= $current === $x['slug'] ? 'on' : '' ?>"><?= e($x['title']) ?></a>
      <?php endforeach; ?>
    </nav>
    <?php $curSub = 'All'; foreach ($subs as $x) { if ($current === $x['slug']) { $curSub = $x['title']; } } ?>
    <details class="chip subdd">
      <summary><?= e($curSub) ?><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 9l6 6 6-6"/></svg></summary>
      <div class="subdd-list">
        <a href="<?= e(url('work/' . $mainSlug)) ?>" class="<?= $current === $mainSlug ? 'on' : '' ?>">All</a>
        <?php foreach ($subs as $x): ?>
          <a href="<?= e(url('work/' . $x['slug'])) ?>" class="<?= $current === $x['slug'] ? 'on' : '' ?>"><?= e($x['title']) ?></a>
        <?php endforeach; ?>
      </div>
    </details>
    <?php endif; ?>
  </div>
</header>
<?php
}

function page_foot(bool $show_footer = true): void
{
    if ($show_footer) {
        echo '<footer class="foot">&copy; ' . date('Y') . ' ' . e(setting('site_name')) . '</footer>';
    }
    echo "\n</body>\n</html>\n";
}
