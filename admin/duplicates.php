<?php
// Admin > Artwork > Find duplicates: groups pictures that look the same, ticks the extra copies, deletes only what stays ticked.
require __DIR__ . '/inc/auth.php';
require_login();

const DUP_SAME = 3;      // fingerprints this close = the same picture (pre-ticked for deletion)
const DUP_SIMILAR = 8;   // this close = probably another shot of the same thing (shown, not ticked)

$sid = (int)($_GET['section'] ?? $_POST['section'] ?? 0);
$back = admin_url('duplicates.php' . ($sid ? '?section=' . $sid : ''));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $ids = array_filter(array_map('intval', (array)($_POST['ids'] ?? [])));
    $n = 0;
    foreach ($ids as $id) {
        if (!($it = get_item($id))) { continue; }
        delete_item_files($it);
        db()->prepare('DELETE FROM items WHERE id = ?')->execute([$id]);
        db()->prepare('UPDATE sections SET bg_item = 0 WHERE bg_item = ?')->execute([$id]);   // it was a page background: fall back to the default
        $n++;
    }
    flash($n ? $n . ' duplicate' . ($n === 1 ? '' : 's') . ' deleted.' : 'Nothing was ticked, nothing deleted.', $n ? 'ok' : 'err');
    redirect($back);
}

$where = $sid ? 'WHERE i.section_id IN (' . implode(',', section_family_ids($sid) ?: [0]) . ')' : '';
$items = db()->query('SELECT i.*, s.title AS section_title FROM items i JOIN sections s ON s.id = i.section_id ' . $where . ' ORDER BY i.id')->fetchAll();

// Work out missing fingerprints, a batch at a time so a big section can't time out; the page reloads itself until done.
@set_time_limit(60);
$t0 = microtime(true); $todo = 0;
foreach ($items as &$it) {
    if ($it['dhash'] !== '') { continue; }
    if (microtime(true) - $t0 > 20) { $todo++; continue; }
    $it['dhash'] = item_dhash($it);
}
unset($it);

$bgIds = array_map('intval', array_column(db()->query('SELECT bg_item FROM sections WHERE bg_item > 0')->fetchAll(), 'bg_item'));

// group pictures whose fingerprints are close (each joins the group of any close picture)
$groups = [];
if (!$todo) {
    $hashed = array_values(array_filter($items, fn($i) => $i['dhash'] !== ''));
    $n = count($hashed); $root = range(0, max(0, $n - 1));
    $find = function ($a) use (&$root) { while ($root[$a] !== $a) { $a = $root[$a] = $root[$root[$a]]; } return $a; };
    for ($a = 0; $a < $n; $a++) {
        for ($b = $a + 1; $b < $n; $b++) {
            if (dhash_distance($hashed[$a]['dhash'], $hashed[$b]['dhash']) <= DUP_SIMILAR) { $root[$find($b)] = $find($a); }
        }
    }
    foreach ($hashed as $k => $it) { $groups[$find($k)][] = $it; }
    $groups = array_values(array_filter($groups, fn($g) => count($g) > 1));
    foreach ($groups as &$g) {
        // keep the one on Home, else a page background, else the first uploaded
        usort($g, fn($x, $y) => [-(int)$x['featured'], in_array((int)$x['id'], $bgIds, true) ? 0 : 1, (int)$x['id']]
                            <=> [-(int)$y['featured'], in_array((int)$y['id'], $bgIds, true) ? 0 : 1, (int)$y['id']]);
        foreach ($g as $k => &$it) { $it['dist'] = $k ? dhash_distance($g[0]['dhash'], $it['dhash']) : 0; }
        unset($it);
    }
    unset($g);
}
$ticked = 0;
foreach ($groups as $g) { foreach ($g as $k => $it) { if ($k && $it['dist'] <= DUP_SAME) { $ticked++; } } }

admin_head('Duplicates', 'items');
?>
<?php if ($todo): ?><meta http-equiv="refresh" content="1"><?php endif; ?>
<div class="toolbar">
  <form method="get" class="filters">
    <select name="section" onchange="this.form.submit()" aria-label="Section">
      <option value="0">All sections</option>
      <?php foreach (section_choices() as $cid => $label): ?><option value="<?= $cid ?>" <?= $sid === $cid ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
    </select>
  </form>
  <a class="btn ghost" href="<?= e(admin_url('items.php' . ($sid ? '?section=' . $sid : ''))) ?>">Back to artwork</a>
</div>

<?php if ($todo): ?>
  <p>Checking pictures… <?= count($items) - $todo ?> of <?= count($items) ?> done. This page carries on by itself.</p>
<?php elseif (!$groups): ?>
  <p class="muted">No duplicates found among <?= count($items) ?> pictures.</p>
<?php else: ?>
  <p class="muted"><?= count($groups) ?> group<?= count($groups) === 1 ? '' : 's' ?> of look-alike pictures. In each group the first one is kept.
    Copies of the same picture are ticked for deletion; similar shots are shown unticked, tick them if you want them gone. Nothing is deleted until you press the button.</p>
  <form method="post" onsubmit="var n = this.querySelectorAll('input[name=&quot;ids[]&quot;]:checked').length; return n > 0 && confirm('Delete ' + n + ' picture' + (n === 1 ? '' : 's') + ' permanently?')">
    <?= csrf_field() ?><input type="hidden" name="section" value="<?= $sid ?>">
    <?php foreach ($groups as $g): ?>
    <div class="dupgroup cards">
      <?php foreach ($g as $k => $it): $tick = $k && $it['dist'] <= DUP_SAME; ?>
      <label class="card dup<?= $k ? '' : ' keep' ?>">
        <img src="<?= e(img_large($it)) ?>" alt="" loading="lazy">
        <span class="t"><?= $k ? '<input type="checkbox" name="ids[]" value="' . (int)$it['id'] . '"' . ($tick ? ' checked' : '') . '> Delete' : 'Keep' ?></span>
        <span class="s"><?= e($it['title'] ?: 'Untitled') ?></span>
        <span class="s"><?= e($it['section_title']) ?><?= $k ? ' · ' . ($it['dist'] <= DUP_SAME ? 'same picture' : 'similar shot') : '' ?><?= $it['featured'] ? ' · ★ Home' : '' ?></span>
      </label>
      <?php endforeach; ?>
    </div>
    <?php endforeach; ?>
    <p class="dupbar"><button class="btn" type="submit">Delete ticked (<span id="dupn"><?= $ticked ?></span>)</button></p>
  </form>
  <script>
  document.querySelectorAll('.dup input').forEach(function (c) {
    c.addEventListener('change', function () { document.getElementById('dupn').textContent = document.querySelectorAll('.dup input:checked').length; });
  });
  </script>
<?php endif; ?>
<?php admin_foot();
