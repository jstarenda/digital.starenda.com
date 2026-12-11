<?php
require __DIR__ . '/inc/auth.php';
require_login();

$it = get_item((int)($_GET['id'] ?? $_POST['id'] ?? 0));
if (!$it) { flash('That item no longer exists.', 'err'); redirect(admin_url('items.php')); }

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    if (($_POST['action'] ?? '') === 'delete') {
        delete_item_files($it);
        db()->prepare('DELETE FROM items WHERE id = ?')->execute([$it['id']]);
        flash('Deleted.');
        redirect(admin_url('items.php?section=' . $it['section_id']));
    }
    if (($_POST['action'] ?? '') === 'crop') {
        $r = crop_item($it, parse_crop((string)($_POST['crop'] ?? '')), (string)($_POST['crop_ratio'] ?? ''), (float)($_POST['angle'] ?? 0));
        flash($r['ok'] ? 'Crop saved.' : $r['error'], $r['ok'] ? 'ok' : 'err');
        redirect(admin_url('edit.php?id=' . $it['id']));
    }
    $sid = (int)($_POST['section_id'] ?? 0);
    if (!section_by_id($sid)) { $sid = (int)$it['section_id']; }
    db()->prepare('UPDATE items SET title = ?, caption = ?, tags = ?, section_id = ?, featured = ?, sort = ? WHERE id = ?')->execute([
        trim((string)$_POST['title']), trim((string)$_POST['caption']),
        implode(', ', parse_tags((string)$_POST['tags'])), $sid,
        !empty($_POST['featured']) ? 1 : 0, (int)($_POST['sort'] ?? 0), $it['id'],
    ]);
    sync_item_paths();                                                   // the file follows into the new section's folder
    flash('Saved.');
    redirect(admin_url('edit.php?id=' . $it['id']));
}

$choices = section_choices();
admin_head('Edit artwork', 'items');
?>
<div class="split">
  <div class="preview"><img src="<?= e(img_large($it)) ?>" alt="">
    <form method="post" class="cropnote" id="cropform">
      <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$it['id'] ?>"><input type="hidden" name="action" value="crop">
      <input type="hidden" name="crop" value=""><input type="hidden" name="crop_ratio" value=""><input type="hidden" name="angle" value="0">
      <button type="button" class="btn ghost" id="cropbtn">Crop…</button>
      <span class="muted"><?= $it['crop'] !== '' ? 'Cropped' . ($it['crop_ratio'] !== '' ? ' to ' . e($it['crop_ratio'] === 'free' ? 'a free shape' : $it['crop_ratio']) : '') . ((float)$it['rotate'] ? ', straightened ' . e(rtrim(rtrim(number_format((float)$it['rotate'], 1), '0'), '.')) . '°' : '') . '. The whole picture is kept, so you can change or undo this.' : 'Not cropped.' ?></span>
    </form>
  </div>
  <form method="post" class="panel">
    <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$it['id'] ?>">
    <label>Title <input type="text" name="title" value="<?= e($it['title']) ?>"></label>
    <label>Caption <small>(optional: year, place, medium…)</small> <input type="text" name="caption" value="<?= e($it['caption']) ?>"></label>
    <label>Section
      <select name="section_id"><?php foreach ($choices as $cid => $label): ?><option value="<?= $cid ?>" <?= (int)$it['section_id'] === $cid ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select>
    </label>
    <label>Tags <small>(comma separated)</small> <input type="text" name="tags" value="<?= e($it['tags']) ?>"></label>
    <label class="check"><input type="checkbox" name="featured" value="1" <?= $it['featured'] ? 'checked' : '' ?>> Feature on home slideshow</label>
    <label>Order <small>(0 = newest first; lower numbers come first)</small> <input type="number" name="sort" value="<?= (int)$it['sort'] ?>"></label>
    <p>
      <button class="btn" type="submit">Save</button>
      <a class="btn ghost" href="<?= e(admin_url('items.php?section=' . $it['section_id'])) ?>">Back</a>
    </p>
    <p class="muted"><?= (int)$it['width'] ?> × <?= (int)$it['height'] ?> px on the site · added <?= e($it['created_at']) ?></p>
  </form>
</div>
<form method="post" onsubmit="return confirm('Delete this artwork permanently?')">
  <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$it['id'] ?>"><input type="hidden" name="action" value="delete">
  <button class="link danger">Delete this artwork</button>
</form>
<script src="<?= e(admin_asset('crop.js')) ?>"></script>
<script>
document.getElementById('cropbtn').addEventListener('click', function () {
  var f = document.getElementById('cropform');
  var cur = <?= json_encode(parse_crop($it['crop'])) ?>;
  CropTool.open({ src: <?= json_encode(admin_url('original.php?id=' . $it['id'] . '&v=' . (int)$it['ver'])) ?>, ratio: <?= json_encode($it['crop_ratio']) ?>, crop: cur, angle: <?= json_encode((float)$it['rotate']) ?> })
    .then(function (v) {
      if (!v) return;
      f.crop.value = CropTool.cropString(v.crop); f.crop_ratio.value = v.crop ? v.ratio : ''; f.angle.value = v.angle || 0;
      f.submit();
    });
});
</script>
<?php admin_foot();
