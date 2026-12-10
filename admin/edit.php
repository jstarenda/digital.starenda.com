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
  <div class="preview"><img src="<?= e(img_large($it)) ?>" alt=""></div>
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
<?php admin_foot();
