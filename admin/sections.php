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
            // background: an uploaded picture wins; else the picked artwork, or '' = automatic / same as the main section
            $bg = (string)($_POST['bg'] ?? 'file');
            $up = $_FILES['bg_upload'] ?? null;
            if ($up && ($up['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                $r = save_background($up, $id);
                if ($r['ok']) {
                    delete_background_file((string)$cur['bg_file']);
                    db()->prepare('UPDATE sections SET bg_file = ?, bg_item = 0 WHERE id = ?')->execute([$r['file'], $id]);
                } else {
                    flash('Background not saved: ' . $r['error'], 'err');
                }
            } elseif ($bg === '' || preg_match('/^item:(\d+)$/', $bg, $mm)) {
                delete_background_file((string)$cur['bg_file']);
                db()->prepare('UPDATE sections SET bg_file = \'\', bg_item = ? WHERE id = ?')->execute([$bg === '' ? 0 : (int)$mm[1], $id]);
            }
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
            delete_background_file((string)$s['bg_file']);
            db()->prepare('DELETE FROM sections WHERE id = ?')->execute([$id]);
            prune_empty_dirs();
            flash('Section deleted.');
        }
    }
    redirect(admin_url('sections.php'));
}

$tree = section_tree();
$mains = array_map(fn($m) => ['id' => (int)$m['id'], 'title' => $m['title']], $tree);

// $pics = the pictures offered as backgrounds: a subsection's own, or for a main section everything in it and its subsections; $main = the main section a subsection belongs to
function section_form(array $s, array $mains, array $pics, ?array $main): void
{
    $isSub = $main !== null;
    $own = section_background(['parent_id' => 0] + $s);          // this section's own choice only
    $shown = $own ?? ($isSub ? section_background(['parent_id' => 0] + $main) : null);
    $note = $own ? 'own background' : ($shown ? 'background from ' . $main['title'] : ($isSub ? 'automatic background' : 'automatic background (a random wide piece)'));
    $n = $isSub || empty($s['subs']) ? (int)$s['n'] : (int)$s['total'];
    $cur = $s['bg_file'] !== '' && $own ? 'file' : (!empty($s['bg_item']) && $own ? 'item:' . (int)$s['bg_item'] : '');
    ?>
<details class="sec <?= $isSub ? 'sub' : 'lvl1' ?>">
  <summary>
    <span class="bgthumb"<?= $shown ? ' style="background-image:url(\'' . e($shown) . '\')"' : '' ?>></span>
    <span class="nm"><?= e($s['title']) ?></span>
    <span class="muted"><?= $n ?> picture<?= $n === 1 ? '' : 's' ?> · <?= e($note) ?></span>
    <span class="ed">Edit</span>
  </summary>
  <form method="post" enctype="multipart/form-data" class="secform">
    <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$s['id'] ?>">
    <label>Name <input type="text" name="title" value="<?= e($s['title']) ?>" required></label>

    <div class="field">
      <span class="lbl">Background <small>(the photo behind the top of the page)</small></span>
      <div class="bgpick">
        <label class="opt none"><input type="radio" name="bg" value="" <?= $cur === '' ? 'checked' : '' ?>><span><?= $isSub ? 'Same as ' . e($main['title']) : 'Automatic' ?></span></label>
        <?php if ($cur === 'file'): ?>
          <label class="opt"><input type="radio" name="bg" value="file" checked><img src="<?= e($own) ?>" alt="" loading="lazy"><i>uploaded</i></label>
        <?php endif; ?>
        <?php foreach ($pics as $p): ?>
          <label class="opt"><input type="radio" name="bg" value="item:<?= (int)$p['id'] ?>" <?= $cur === 'item:' . (int)$p['id'] ? 'checked' : '' ?>><img src="<?= e(img_large($p)) ?>" alt="" loading="lazy"></label>
        <?php endforeach; ?>
      </div>
      <label class="upl">Or upload a picture <input type="file" name="bg_upload" accept="image/jpeg,image/png,image/webp,image/gif"></label>
    </div>

    <label>Description <small>(optional, shown above the pictures)</small><textarea name="description" rows="2"><?= e($s['description']) ?></textarea></label>

    <details class="more"><summary>More options</summary>
      <div class="row">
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
      <label class="check"><input type="checkbox" name="crop_existing" value="1"> Also crop the pieces already here that aren't cropped yet</label>
      <p class="muted">Web address: <code>/work/<?= e($s['slug']) ?></code> (follows the name)</p>
    </details>

    <div class="acts2">
      <button class="btn" name="action" value="save">Save</button>
      <button class="link danger" name="action" value="delete" onclick="return confirm('Delete this section?')">Delete section</button>
    </div>
  </form>
</details>
<?php }

admin_head('Sections', 'sections');
?>
<p class="muted">Main sections run along the top of the site; subsections sit under them. Click a section to rename it or choose its background. A subsection uses its main section's background unless you give it its own.</p>

<?php foreach ($tree as $m):
    $pics = array_slice(items_in_section((int)$m['id']), 0, 120); ?>
<div class="group">
  <?php section_form($m, $mains, $pics, null); ?>
  <div class="subs">
    <?php foreach ($m['subs'] as $s): section_form($s + ['subs' => []], $mains, array_slice(items_in_section((int)$s['id']), 0, 120), $m); endforeach; ?>
    <form method="post" class="inline-add">
      <?= csrf_field() ?><input type="hidden" name="action" value="add"><input type="hidden" name="parent_id" value="<?= (int)$m['id'] ?>">
      <input type="text" name="title" placeholder="New subsection of <?= e($m['title']) ?>" required>
      <button class="btn ghost" type="submit">Add</button>
    </form>
  </div>
</div>
<?php endforeach; ?>

<form method="post" class="inline-add top-add">
  <?= csrf_field() ?><input type="hidden" name="action" value="add"><input type="hidden" name="parent_id" value="0">
  <input type="text" name="title" placeholder="New main section, e.g. Photography" required>
  <button class="btn ghost" type="submit">Add main section</button>
</form>
<?php admin_foot();
