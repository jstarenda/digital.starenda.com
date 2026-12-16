<?php
require __DIR__ . '/inc/auth.php';
require_login();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $id  = (int)($_POST['id'] ?? 0);
    $act = $_POST['action'] ?? '';
    $it  = get_item($id);
    if ($act === 'feature_on') {                                         // Home feature button: ticked pieces go on Home, then show the Home view;
        $ids = array_filter(array_map('intval', (array)($_POST['ids'] ?? [])));   // nothing ticked = just switch the Home view on/off
        $fav = !empty($_POST['fav']);
        if ($ids) {
            $st = db()->prepare('UPDATE items SET featured = 1 WHERE id = ?');
            foreach ($ids as $i) { $st->execute([$i]); }
            flash(count($ids) . ' added to Home.');
            $fav = true;
        } else { $fav = !$fav; }
        redirect(admin_url('items.php?' . http_build_query(array_filter(['section' => $_POST['section'] ?? '', 'fav' => $fav ? 1 : 0]))));
    }
    if ($act === 'move') {
        $to  = (int)($_POST['to'] ?? 0);
        $ids = array_filter(array_map('intval', (array)($_POST['ids'] ?? [])));
        if (!section_by_id($to)) { flash('Choose where to move them.', 'err'); }
        elseif (!$ids) { flash('Tick the artwork you want to move.', 'err'); }
        else {
            $st = db()->prepare('UPDATE items SET section_id = ? WHERE id = ?');
            foreach ($ids as $i) { $st->execute([$to, $i]); }
            sync_item_paths();                                           // the files follow into the new section's folder
            flash(count($ids) . ' moved to “' . (section_choices()[$to] ?? '') . '”.');
        }
        redirect(admin_url('items.php?' . http_build_query(array_filter(['section' => $_POST['section'] ?? '', 'fav' => $_POST['fav'] ?? '', 'p' => $_POST['p'] ?? '']))));
    }
    if ($it && $act === 'title') {
        db()->prepare('UPDATE items SET title = ? WHERE id = ?')->execute([trim((string)($_POST['title'] ?? '')), $id]);
        if (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'fetch') { header('Content-Type: application/json'); echo '{"ok":true}'; exit; }
    } elseif ($it && $act === 'feature') {
        $on = $it['featured'] ? 0 : 1;
        db()->prepare('UPDATE items SET featured = ? WHERE id = ?')->execute([$on, $id]);
        if (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'fetch') { header('Content-Type: application/json'); echo json_encode(['ok' => true, 'featured' => $on]); exit; }
    } elseif ($it && $act === 'bgitem' && ($sec = section_by_id((int)($_POST['sec'] ?? 0)))) {
        set_section_background($sec, 'item:' . $id);                     // this picture becomes the background of that page
        flash('Now the background of the “' . $sec['title'] . '” page.');
    } elseif ($it && $act === 'delete') {
        delete_item_files($it);
        db()->prepare('DELETE FROM items WHERE id = ?')->execute([$id]);
        flash('Deleted “' . ($it['title'] ?: 'Untitled') . '”.');
    }
    redirect(admin_url('items.php?' . http_build_query(array_filter(['section' => $_POST['section'] ?? '', 'fav' => $_POST['fav'] ?? '', 'p' => $_POST['p'] ?? '']))));
}

$sid  = (int)($_GET['sub'] ?? 0) ?: (int)($_GET['section'] ?? 0);   // subsection filter wins over its section
$page = max(1, (int)($_GET['p'] ?? 1));
$per  = 48;
$fav  = !empty($_GET['fav']);                                          // Home view: only pieces featured on Home
$conds = [];
if ($sid) $conds[] = 'i.section_id IN (' . implode(',', section_family_ids($sid)) . ')';
if ($fav) $conds[] = 'i.featured = 1';
$where = $conds ? 'WHERE ' . implode(' AND ', $conds) : '';
$homeCount = (int)db()->query('SELECT COUNT(*) FROM items WHERE featured = 1')->fetchColumn();
$total = (int)db()->query('SELECT COUNT(*) FROM items i ' . $where)->fetchColumn();
$rows  = db()->query('SELECT i.*, s.title AS section_title FROM items i JOIN sections s ON s.id = i.section_id ' . $where .
                     ' ORDER BY i.sort, i.id DESC LIMIT ' . $per . ' OFFSET ' . (($page - 1) * $per))->fetchAll();
$pages = max(1, (int)ceil($total / $per));
$choices = section_choices();
$allSecs = array_column(sections(), null, 'id');
$bgOf = [];                                                            // picture id => titles of the pages it is the background of
foreach ($allSecs as $sx) { if ((int)$sx['bg_item'] && $sx['bg_file'] === '') { $bgOf[(int)$sx['bg_item']][] = $sx['title']; } }

admin_head('Artwork', 'items');
?>
<div class="toolbar">
  <form method="get" class="filters">
    <?php if ($fav): ?><input type="hidden" name="fav" value="1"><?php endif; ?>
    <?php $tree = array_column(section_tree(), null, 'id'); $mainId = $sid; $subId = 0;              // two filters: section, then its subsection
      foreach ($tree as $m) foreach ($m['subs'] as $sb) if ((int)$sb['id'] === $sid) { $mainId = (int)$m['id']; $subId = $sid; }
      $mainSubs = $tree[$mainId]['subs'] ?? []; ?>
    <select name="section" onchange="if (this.form.sub) this.form.sub.disabled = true; this.form.submit()" aria-label="Section">
      <option value="0">All sections (<?= (int)db()->query('SELECT COUNT(*) FROM items')->fetchColumn() ?>)</option>
      <?php foreach ($tree as $m): ?><option value="<?= (int)$m['id'] ?>" <?= $mainId === (int)$m['id'] ? 'selected' : '' ?>><?= e($m['title']) ?> (<?= (int)$m['total'] ?>)</option><?php endforeach; ?>
    </select>
    <?php if ($mainSubs): ?>
    <select name="sub" onchange="this.form.submit()" aria-label="Subsection">
      <option value="0">All of <?= e($tree[$mainId]['title']) ?></option>
      <?php foreach ($mainSubs as $sb): ?><option value="<?= (int)$sb['id'] ?>" <?= $subId === (int)$sb['id'] ? 'selected' : '' ?>><?= e($sb['title']) ?> (<?= (int)$sb['n'] ?>)</option><?php endforeach; ?>
    </select>
    <?php endif; ?>
  </form>
  <span><a class="btn ghost" href="<?= e(admin_url('duplicates.php' . ($sid ? '?section=' . $sid : ''))) ?>">Find duplicates</a>
  <a class="btn" href="<?= e(admin_url('upload.php' . ($sid ? '?section=' . $sid : ''))) ?>">Upload</a></span>
</div>

<?php if (!$rows && $fav): ?>
  <p class="muted">Nothing here is on Home yet. <a href="<?= e(admin_url('items.php' . ($sid ? '?section=' . $sid : ''))) ?>">Show all artwork</a>, tick some and press ★ Home feature, or tap the star on a picture.</p>
<?php elseif (!$rows): ?>
  <p class="muted">Nothing here yet. <a href="<?= e(admin_url('upload.php')) ?>">Upload your first image</a>.</p>
<?php else: ?>
<form method="post" id="moveform" class="movebar">
  <?= csrf_field() ?><input type="hidden" name="section" value="<?= $sid ?>"><input type="hidden" name="p" value="<?= $page ?>"><input type="hidden" name="fav" value="<?= $fav ? 1 : 0 ?>">
  <label class="check"><input type="checkbox" id="selall"> Select all</label>
  <button class="btn ghost homebtn<?= $fav ? ' on' : '' ?>" type="submit" name="action" value="feature_on" aria-pressed="<?= $fav ? 'true' : 'false' ?>"
    title="Tick pictures and press to put them on Home. With nothing ticked, press to show only Home pictures; press again to show everything.">★ Home feature <span class="n"><?= $homeCount ?></span></button>
  <span class="grow"></span>
  <select name="to"><option value="0">Move selected to…</option>
    <?php foreach ($choices as $cid => $label): ?><option value="<?= $cid ?>"><?= e($label) ?></option><?php endforeach; ?></select>
  <button class="btn" type="submit" name="action" value="move">Move</button>
</form>
<div class="cards">
  <?php foreach ($rows as $it): ?>
  <div class="card">
    <label class="sel"><input type="checkbox" form="moveform" name="ids[]" value="<?= (int)$it['id'] ?>"></label>
    <button type="button" class="homestar<?= $it['featured'] ? ' on' : '' ?>" data-id="<?= (int)$it['id'] ?>" aria-pressed="<?= $it['featured'] ? 'true' : 'false' ?>"
      title="On Home: tap to switch on or off"><?= $it['featured'] ? '★' : '☆' ?></button>
    <?php if (!empty($bgOf[(int)$it['id']])): ?><span class="bgmark">Background: <?= e(implode(', ', $bgOf[(int)$it['id']])) ?></span><?php endif; ?>
    <a href="<?= e(admin_url('edit.php?id=' . $it['id'])) ?>"><img src="<?= e(img_large($it)) ?>" alt="" loading="lazy"></a>
    <input class="tin" type="text" value="<?= e($it['title']) ?>" placeholder="Untitled" data-id="<?= (int)$it['id'] ?>" aria-label="Title">
    <span class="s"><?= e($it['section_title']) ?><?= $it['tags'] ? ' · ' . e($it['tags']) : '' ?></span>
    <div class="acts">
      <a href="<?= e(admin_url('edit.php?id=' . $it['id'])) ?>">Edit</a>
      <?php $own = $allSecs[(int)$it['section_id']] ?? null; $par = $own && (int)$own['parent_id'] ? ($allSecs[(int)$own['parent_id']] ?? null) : null; ?>
      <?php if ($own): ?><details class="bgmenu"><summary>Background…</summary>
        <form method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$it['id'] ?>"><input type="hidden" name="action" value="bgitem">
          <input type="hidden" name="section" value="<?= $sid ?>"><input type="hidden" name="p" value="<?= $page ?>"><input type="hidden" name="fav" value="<?= $fav ? 1 : '' ?>">
          <?php foreach (array_filter([$own, $par]) as $bs): ?><button class="link" name="sec" value="<?= (int)$bs['id'] ?>">Use as background of <?= e($bs['title']) ?></button><?php endforeach; ?>
        </form></details><?php endif; ?>
      <form method="post" onsubmit="return confirm('Delete this artwork permanently?')"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$it['id'] ?>"><input type="hidden" name="action" value="delete">
        <input type="hidden" name="section" value="<?= $sid ?>"><input type="hidden" name="p" value="<?= $page ?>"><button class="link danger">Delete</button></form>
    </div>
  </div>
  <?php endforeach; ?>
</div>
<?php if ($pages > 1): ?>
<p class="pager">
  <?php for ($i = 1; $i <= $pages; $i++): ?>
    <a class="<?= $i === $page ? 'on' : '' ?>" href="<?= e(admin_url('items.php?section=' . $sid . ($fav ? '&fav=1' : '') . '&p=' . $i)) ?>"><?= $i ?></a>
  <?php endfor; ?>
</p>
<?php endif; ?>
<script>
(function () {
  var all = document.getElementById('selall');
  if (all) all.addEventListener('change', function () { document.querySelectorAll('input[name="ids[]"]').forEach(function (c) { c.checked = all.checked; }); });
  var tok = <?= json_encode(csrf_token()) ?>, url = <?= json_encode(admin_url('items.php')) ?>;
  var cnt = document.querySelector('.homebtn .n');
  document.querySelectorAll('.homestar').forEach(function (b) {         // star on the picture = Home on/off switch, saves at once
    b.addEventListener('click', function () {
      var fd = new FormData(); fd.append('csrf', tok); fd.append('action', 'feature'); fd.append('id', b.dataset.id);
      b.disabled = true;
      fetch(url, { method: 'POST', body: fd, headers: { 'X-Requested-With': 'fetch' }, credentials: 'same-origin' })
        .then(function (r) { return r.json(); }).then(function (d) {
          var on = !!d.featured;
          b.classList.toggle('on', on); b.textContent = on ? '★' : '☆'; b.setAttribute('aria-pressed', on ? 'true' : 'false');
          b.closest('.card').classList.toggle('off', !on);
          if (cnt) cnt.textContent = (+cnt.textContent || 0) + (on ? 1 : -1);
        }).catch(function () {}).then(function () { b.disabled = false; });
    });
  });
  document.querySelectorAll('.tin').forEach(function (inp) {              // title saves as soon as you leave the box
    var was = inp.value;
    inp.addEventListener('change', function () {
      var fd = new FormData(); fd.append('csrf', tok); fd.append('action', 'title'); fd.append('id', inp.dataset.id); fd.append('title', inp.value);
      inp.classList.remove('saved', 'bad');
      fetch(url, { method: 'POST', body: fd, headers: { 'X-Requested-With': 'fetch' }, credentials: 'same-origin' })
        .then(function (r) { return r.json(); }).then(function () { inp.classList.add('saved'); was = inp.value; })
        .catch(function () { inp.classList.add('bad'); inp.value = was; });
    });
  });
})();
</script>
<?php endif; ?>
<?php admin_foot();
