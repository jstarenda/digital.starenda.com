<?php
require __DIR__ . '/inc/auth.php';
require_login();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $id  = (int)($_POST['id'] ?? 0);
    $act = $_POST['action'] ?? '';
    $it  = get_item($id);
    if ($act === 'feature_on' || $act === 'feature_off') {
        $ids = array_filter(array_map('intval', (array)($_POST['ids'] ?? [])));
        if (!$ids) { flash('Tick the artwork first.', 'err'); }
        else {
            $st = db()->prepare('UPDATE items SET featured = ? WHERE id = ?');
            foreach ($ids as $i) { $st->execute([$act === 'feature_on' ? 1 : 0, $i]); }
            flash(count($ids) . ($act === 'feature_on' ? ' featured on the home page.' : ' removed from the home page.'));
        }
        redirect(admin_url('items.php?' . http_build_query(array_filter(['section' => $_POST['section'] ?? '', 'p' => $_POST['p'] ?? '']))));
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
        redirect(admin_url('items.php?' . http_build_query(array_filter(['section' => $_POST['section'] ?? '', 'p' => $_POST['p'] ?? '']))));
    }
    if ($it && $act === 'title') {
        db()->prepare('UPDATE items SET title = ? WHERE id = ?')->execute([trim((string)($_POST['title'] ?? '')), $id]);
        if (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'fetch') { header('Content-Type: application/json'); echo '{"ok":true}'; exit; }
    } elseif ($it && $act === 'feature') {
        db()->prepare('UPDATE items SET featured = ? WHERE id = ?')->execute([$it['featured'] ? 0 : 1, $id]);
    } elseif ($it && $act === 'delete') {
        delete_item_files($it);
        db()->prepare('DELETE FROM items WHERE id = ?')->execute([$id]);
        flash('Deleted “' . ($it['title'] ?: 'Untitled') . '”.');
    }
    redirect(admin_url('items.php?' . http_build_query(array_filter(['section' => $_POST['section'] ?? '', 'p' => $_POST['p'] ?? '']))));
}

$sid  = (int)($_GET['section'] ?? 0);
$page = max(1, (int)($_GET['p'] ?? 1));
$per  = 48;
$where = $sid ? 'WHERE i.section_id IN (' . implode(',', section_family_ids($sid)) . ')' : '';
$total = (int)db()->query('SELECT COUNT(*) FROM items i ' . $where)->fetchColumn();
$rows  = db()->query('SELECT i.*, s.title AS section_title FROM items i JOIN sections s ON s.id = i.section_id ' . $where .
                     ' ORDER BY i.sort, i.id DESC LIMIT ' . $per . ' OFFSET ' . (($page - 1) * $per))->fetchAll();
$pages = max(1, (int)ceil($total / $per));
$choices = section_choices();

admin_head('Artwork', 'items');
?>
<div class="toolbar">
  <form method="get">
    <select name="section" onchange="this.form.submit()">
      <option value="0">All sections (<?= (int)db()->query('SELECT COUNT(*) FROM items')->fetchColumn() ?>)</option>
      <?php foreach ($choices as $cid => $label): ?><option value="<?= $cid ?>" <?= $sid === $cid ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
    </select>
  </form>
  <a class="btn" href="<?= e(admin_url('upload.php' . ($sid ? '?section=' . $sid : ''))) ?>">Upload</a>
</div>

<?php if (!$rows): ?>
  <p class="muted">Nothing here yet. <a href="<?= e(admin_url('upload.php')) ?>">Upload your first image</a>.</p>
<?php else: ?>
<form method="post" id="moveform" class="movebar">
  <?= csrf_field() ?><input type="hidden" name="section" value="<?= $sid ?>"><input type="hidden" name="p" value="<?= $page ?>">
  <label class="check"><input type="checkbox" id="selall"> Select all on this page</label>
  <button class="btn ghost" type="submit" name="action" value="feature_on">★ Feature on home</button>
  <button class="btn ghost" type="submit" name="action" value="feature_off">Remove from home</button>
  <span class="grow"></span>
  <select name="to"><option value="0">Move selected to…</option>
    <?php foreach ($choices as $cid => $label): ?><option value="<?= $cid ?>"><?= e($label) ?></option><?php endforeach; ?></select>
  <button class="btn" type="submit" name="action" value="move">Move</button>
</form>
<div class="cards">
  <?php foreach ($rows as $it): ?>
  <div class="card">
    <label class="sel"><input type="checkbox" form="moveform" name="ids[]" value="<?= (int)$it['id'] ?>"></label>
    <a href="<?= e(admin_url('edit.php?id=' . $it['id'])) ?>"><img src="<?= e(img_large($it)) ?>" alt="" loading="lazy"></a>
    <input class="tin" type="text" value="<?= e($it['title']) ?>" placeholder="Untitled" data-id="<?= (int)$it['id'] ?>" aria-label="Title">
    <span class="s"><?= e($it['section_title']) ?><?= $it['tags'] ? ' · ' . e($it['tags']) : '' ?></span>
    <div class="acts">
      <form method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$it['id'] ?>"><input type="hidden" name="action" value="feature">
        <input type="hidden" name="section" value="<?= $sid ?>"><input type="hidden" name="p" value="<?= $page ?>">
        <button class="link <?= $it['featured'] ? 'star on' : 'star' ?>" title="Feature on home slideshow"><?= $it['featured'] ? '★ Featured' : '☆ Feature' ?></button></form>
      <a href="<?= e(admin_url('edit.php?id=' . $it['id'])) ?>">Edit</a>
      <form method="post" onsubmit="return confirm('Delete this artwork permanently?')"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$it['id'] ?>"><input type="hidden" name="action" value="delete">
        <input type="hidden" name="section" value="<?= $sid ?>"><input type="hidden" name="p" value="<?= $page ?>"><button class="link danger">Delete</button></form>
    </div>
  </div>
  <?php endforeach; ?>
</div>
<?php if ($pages > 1): ?>
<p class="pager">
  <?php for ($i = 1; $i <= $pages; $i++): ?>
    <a class="<?= $i === $page ? 'on' : '' ?>" href="<?= e(admin_url('items.php?section=' . $sid . '&p=' . $i)) ?>"><?= $i ?></a>
  <?php endfor; ?>
</p>
<?php endif; ?>
<script>
(function () {
  var all = document.getElementById('selall');
  if (all) all.addEventListener('change', function () { document.querySelectorAll('input[name="ids[]"]').forEach(function (c) { c.checked = all.checked; }); });
  var tok = <?= json_encode(csrf_token()) ?>, url = <?= json_encode(admin_url('items.php')) ?>;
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
