<?php
// Home (design option): a dimmed random hero picture, a large title, gallery cards on top of it,
// and every gallery with its subgalleries below.
require __DIR__ . '/inc/bootstrap.php';

$all = db()->query('SELECT i.*, s.slug AS sslug, s.title AS stitle, s.parent_id FROM items i JOIN sections s ON s.id = i.section_id ORDER BY i.sort, i.id DESC')->fetchAll();
$ar  = fn($i) => ($i['width'] && $i['height']) ? $i['width'] / $i['height'] : 1;
$pool = array_values(array_filter($all, fn($i) => $i['featured']));       // your featured pieces, if you marked any
if (!$pool) { $pool = $all; }
$wide = array_values(array_filter($pool, fn($i) => $ar($i) >= 1.3 && $i['width'] >= 1200));
if ($wide) { $pool = $wide; }
$hero = $pool ? $pool[array_rand($pool)] : null;                            // a different one on every visit

// cover picture of a gallery = its first wide piece (or first piece)
function cover_of(array $items, array $ids): ?array
{
    $mine = array_values(array_filter($items, fn($i) => in_array((int)$i['section_id'], $ids, true)));
    foreach ($mine as $i) { if ($i['height'] && $i['width'] / $i['height'] >= 1.2) { return $i; } }
    return $mine[0] ?? null;
}

$tree = array_values(array_filter(section_tree(), fn($m) => $m['total'] > 0));
page_head(setting('site_name') . (setting('tagline') !== '' ? ' — ' . setting('tagline') : ''), 'landing', 'home', setting('tagline'));
?>
<main>
  <section class="hero">
    <?php if ($hero): ?><img class="hero-img" src="<?= e(img_large($hero)) ?>" alt=""><?php endif; ?>
    <div class="hero-shade"></div>
    <div class="hero-text">
      <h1><?= e(setting('site_name')) ?></h1>
      <?php if (setting('tagline') !== ''): ?><p><?= e(setting('tagline')) ?></p><?php endif; ?>
    </div>
    <nav class="gcards" aria-label="Galleries">
      <?php foreach ($tree as $m): $c = cover_of($all, section_family_ids((int)$m['id'])); ?>
        <a class="gcard" href="<?= e(url('work/' . $m['slug'])) ?>">
          <?php if ($c): ?><img src="<?= e(img_large($c)) ?>" alt="" loading="lazy"><?php endif; ?>
          <span class="gt"><b><?= e($m['title']) ?></b><small><?= (int)$m['total'] ?> pieces<?= count($m['subs']) ? ' · ' . count($m['subs']) . ' galleries' : '' ?></small></span>
          <svg viewBox="0 0 24 24"><path d="M5 12h14M13 6l6 6-6 6"/></svg>
        </a>
      <?php endforeach; ?>
    </nav>
    <?php if ($hero): ?><a class="hero-credit" href="<?= e(url('work/' . $hero['sslug'])) ?>"><?= e($hero['title'] !== '' ? $hero['title'] : $hero['stitle']) ?></a><?php endif; ?>
  </section>

  <section class="galleries">
    <?php foreach ($tree as $m): ?>
      <div class="ggroup">
        <div class="gh"><h2><?= e($m['title']) ?></h2><a href="<?= e(url('work/' . $m['slug'])) ?>">View all <?= (int)$m['total'] ?> →</a></div>
        <div class="gbox">
          <?php $list = $m['subs'] ?: [$m + ['n' => $m['total']]]; foreach ($list as $s):
                if ((int)$s['n'] < 1) continue; $c = cover_of($all, [(int)$s['id']]); ?>
            <a class="gtile" href="<?= e(url('work/' . $s['slug'])) ?>">
              <?php if ($c): ?><img src="<?= e(img_large($c)) ?>" alt="" loading="lazy"><?php endif; ?>
              <span><b><?= e($s['title']) ?></b><small><?= (int)$s['n'] ?></small></span>
            </a>
          <?php endforeach; ?>
        </div>
      </div>
    <?php endforeach; ?>
  </section>
</main>
<?php page_foot();
