<?php
require __DIR__ . '/inc/auth.php';
require_login();

// A main section sits in the top menu; a subsection belongs to one main section and appears in the second row.
function valid_parent(int $parent, int $self = 0): int
{
    if ($parent <= 0 || $parent === $self) { return 0; }
    $p = section_by_id($parent);
    if (!$p || (int)$p['parent_id'] !== 0) { return 0; }                       // only main sections can be a parent
    if ($self && (int)db()->query('SELECT COUNT(*) FROM sections WHERE parent_id = ' . $self)->fetchColumn() > 0) { return 0; } // a section that has subsections stays a main section
    return $parent;
}
function unique_slug(string $title, int $self = 0): string
{
    $slug = slugify($title); $base = $slug; $n = 2;
    while (($o = section_by_slug($slug)) && (int)$o['id'] !== $self) { $slug = $base . '-' . $n++; }
    return $slug;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $act = $_POST['action'] ?? '';
    $id  = (int)($_POST['id'] ?? 0);

    if ($act === 'add') {
        $title = trim((string)($_POST['title'] ?? ''));
        $parent = valid_parent((int)($_POST['parent_id'] ?? 0));
        if ($title === '') {
            flash('Give the section a name.', 'err');
        } else {
            $max = (int)db()->query('SELECT COALESCE(MAX(sort), 0) FROM sections WHERE parent_id = ' . $parent)->fetchColumn();
            db()->prepare('INSERT INTO sections (slug, title, description, sort, parent_id) VALUES (?, ?, ?, ?, ?)')
                ->execute([unique_slug($title), $title, trim((string)($_POST['description'] ?? '')), $max + 1, $parent]);
            flash(($parent ? 'Subsection “' : 'Section “') . $title . '” added.');
        }
    } elseif ($act === 'save' && ($cur = section_by_id($id))) {
        $title = trim((string)($_POST['title'] ?? ''));
        if ($title !== '') {
            $slug = $title !== $cur['title'] ? unique_slug($title, $id) : $cur['slug'];     // the web address follows the name
            db()->prepare('UPDATE sections SET title = ?, slug = ?, description = ?, sort = ?, parent_id = ? WHERE id = ?')
                ->execute([$title, $slug, trim((string)($_POST['description'] ?? '')), (int)($_POST['sort'] ?? 0), valid_parent((int)($_POST['parent_id'] ?? 0), $id), $id]);
            sync_item_paths();                                                   // folders follow renames and moves between main sections
            $aspect = array_key_exists((string)($_POST['aspect'] ?? ''), crop_ratios()) ? (string)$_POST['aspect'] : '';
            db()->prepare('UPDATE sections SET aspect = ? WHERE id = ?')->execute([$aspect, $id]);
            $done = 0; $bad = 0;
            if (!empty($_POST['crop_existing']) && ($rv = ratio_value($aspect)) > 0) {
                // only pieces nobody has cropped yet; the whole picture is kept, so each can still be adjusted in Artwork > Edit
                foreach (db()->query('SELECT * FROM items WHERE section_id = ' . $id . " AND crop = ''")->fetchAll() as $it) {
                    @set_time_limit(60);
                    $c = centered_crop((int)$it['width'], (int)$it['height'], $rv);
                    if (!$c) { continue; }                                       // already that shape
                    crop_item($it, $c, $aspect)['ok'] ? $done++ : $bad++;
                }
            }
            flash('Saved.' . ($done ? ' Cropped ' . $done . ' piece' . ($done > 1 ? 's' : '') . ' to ' . $aspect . '.' : ''));
            if ($bad) { flash($bad . ' piece(s) could not be cropped (is /uploads writable?).', 'err'); }
        }
    } elseif ($act === 'delete' && ($s = section_by_id($id))) {
        $n = (int)db()->query('SELECT COUNT(*) FROM items WHERE section_id = ' . $id)->fetchColumn();
        $k = (int)db()->query('SELECT COUNT(*) FROM sections WHERE parent_id = ' . $id)->fetchColumn();
        if ($n > 0) {
            flash('“' . $s['title'] . '” still has ' . $n . ' artwork(s). Move them to another section first (Artwork > select > Move).', 'err');
        } elseif ($k > 0) {
            flash('“' . $s['title'] . '” still has subsections. Delete or move them first.', 'err');
        } elseif ((int)db()->query('SELECT COUNT(*) FROM sections')->fetchColumn() <= 1) {
            flash('You need at least one section.', 'err');
        } else {
            db()->prepare('DELETE FROM sections WHERE id = ?')->execute([$id]);
            prune_empty_dirs();
            flash('Section deleted.');
        }
    }
    redirect(admin_url('sections.php'));
}

$tree = section_tree();
$mains = array_map(fn($m) => ['id' => (int)$m['id'], 'title' => $m['title']], $tree);

function section_form(array $s, array $mains, bool $isSub): void { ?>
<form method="post" class="panel secrow <?= $isSub ? 'subrow' : '' ?>">
  <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$s['id'] ?>">
  <div class="row">
    <label>Name <input type="text" name="title" value="<?= e($s['title']) ?>" required></label>
    <label>Belongs to
      <?php if (!$isSub && !empty($s['subs'])): ?>
        <input type="text" value="Main section (has subsections)" disabled><input type="hidden" name="parent_id" value="0">
      <?php else: ?>
        <select name="parent_id">
          <option value="0" <?= !$isSub ? 'selected' : '' ?>>— Main section —</option>
          <?php foreach ($mains as $m): if ((int)$m['id'] === (int)$s['id']) continue; ?>
            <option value="<?= $m['id'] ?>" <?= (int)$s['parent_id'] === $m['id'] ? 'selected' : '' ?>>Subsection of <?= e($m['title']) ?></option>
          <?php endforeach; ?>
        </select>
      <?php endif; ?>
    </label>
    <label class="narrow">Order <input type="number" name="sort" value="<?= (int)$s['sort'] ?>"></label>
    <label class="narrow">Crop new uploads to
      <select name="aspect"><?php foreach (crop_ratios() as $rv => $rl): ?><option value="<?= e($rv) ?>" <?= (string)$s['aspect'] === (string)$rv ? 'selected' : '' ?>><?= e($rl) ?></option><?php endforeach; ?></select>
    </label>
  </div>
  <label class="check"><input type="checkbox" name="crop_existing" value="1"> Also crop the pieces already here that aren't cropped yet (centered; adjust any of them later in Artwork › Edit)</label>
  <details <?= trim($s['description']) !== '' ? 'open' : '' ?>><summary>Description <small>(shown above the grid, optional)</small></summary>
    <textarea name="description" rows="2"><?= e($s['description']) ?></textarea></details>
  <p class="muted"><?= (int)$s['n'] ?> artwork(s) · address: <code>/work/<?= e($s['slug']) ?></code></p>
  <button class="btn" name="action" value="save">Save</button>
  <button class="link danger" name="action" value="delete" onclick="return confirm('Delete this section?')">Delete</button>
</form>
<?php }

admin_head('Sections', 'sections');
?>
<p class="muted">Two levels: <b>main sections</b> run along the top of the site, and each one can have <b>subsections</b> in a second row (for example Photography › India). A main section also shows everything from its subsections. A section appears in the menu once it has artwork. Renaming changes its web address and its image folder.</p>

<h2>Add a main section</h2>
<form method="post" class="panel">
  <?= csrf_field() ?><input type="hidden" name="action" value="add"><input type="hidden" name="parent_id" value="0">
  <div class="row">
    <label>Name <input type="text" name="title" placeholder="e.g. Photography" required></label>
    <label>Description <small>(optional)</small> <input type="text" name="description"></label>
  </div>
  <button class="btn" type="submit">Add main section</button>
</form>

<?php foreach ($tree as $m): ?>
<div class="group">
  <h2><?= e($m['title']) ?></h2>
  <?php section_form($m, $mains, false); ?>
  <div class="subs">
    <?php foreach ($m['subs'] as $s): section_form($s + ['subs' => []], $mains, true); endforeach; ?>
    <form method="post" class="panel addsub">
      <?= csrf_field() ?><input type="hidden" name="action" value="add"><input type="hidden" name="parent_id" value="<?= (int)$m['id'] ?>">
      <div class="row">
        <label>New subsection of <?= e($m['title']) ?> <input type="text" name="title" placeholder="e.g. India" required></label>
        <label>Description <small>(optional)</small> <input type="text" name="description"></label>
      </div>
      <button class="btn" type="submit">Add subsection</button>
    </form>
  </div>
</div>
<?php endforeach; ?>
<?php admin_foot();
