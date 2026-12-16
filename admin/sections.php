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
    } elseif ($act === 'setbg' && ($cur = section_by_id($id))) {
        // one click in the background picker: a picture, an uploaded file, or '' = none
        $up = $_FILES['bg_upload'] ?? null;
        $r = set_section_background($cur, (string)($_POST['bg'] ?? 'keep'), $up && ($up['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE ? $up : null);
        flash($r['ok'] ? 'Background of “' . $cur['title'] . '” updated.' : 'Background not saved: ' . $r['error'], $r['ok'] ? 'ok' : 'err');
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

// One section: its background (click to change), name, picture count, and an Edit panel for everything else.
// $groups = the pictures it can use as background, as [label => pictures]; $main = the main section a subsection belongs to
function section_row(array $s, array $mains, array $groups, ?array $main): void
{
    $isSub = $main !== null;
    $own = section_background(['parent_id' => 0] + $s);              // this section's own choice, never its main section's
    $n = $isSub || empty($s['subs']) ? (int)$s['n'] : (int)$s['total'];
    $id = (int)$s['id'];
    ?>
<div class="srow <?= $isSub ? 'sub' : 'lvl1' ?>">
  <button type="button" class="bgbtn" onclick="document.getElementById('bg<?= $id ?>').showModal()" title="Choose the background of this page">
    <?php if ($own): ?><img src="<?= e($own) ?>" alt="" loading="lazy"><?php else: ?><span><?= $isSub ? 'Same as<br>' . e($main['title']) : 'No background<br>chosen' ?></span><?php endif; ?>
    <em>Change</em>
  </button>
  <div class="sinfo">
    <span class="nm"><?= e($s['title']) ?></span>
    <span class="muted"><?= $n ?> picture<?= $n === 1 ? '' : 's' ?> · <a href="<?= e(url('work/' . $s['slug'])) ?>" target="_blank" rel="noopener">view page ↗</a></span>
  </div>
  <button type="button" class="btn ghost small" onclick="this.closest('.srow').classList.toggle('editing')">Edit</button>

  <form method="post" class="secform">
    <?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>">
    <div class="row">
      <label>Name <input type="text" name="title" value="<?= e($s['title']) ?>" required></label>
      <label>Description <small>(optional, shown above the pictures)</small><input type="text" name="description" value="<?= e($s['description']) ?>"></label>
    </div>
    <div class="row">
      <label>Belongs to
        <?php if (!$isSub && !empty($s['subs'])): ?>
          <input type="text" value="Main section (has subsections)" disabled><input type="hidden" name="parent_id" value="0">
        <?php else: ?>
          <select name="parent_id">
            <option value="0" <?= !$isSub ? 'selected' : '' ?>>— Main section —</option>
            <?php foreach ($mains as $m): if ((int)$m['id'] === $id) continue; ?>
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
    <label class="check"><input type="checkbox" name="crop_existing" value="1"> Also crop the pictures already here that aren't cropped yet</label>
    <div class="acts2">
      <button class="btn" name="action" value="save">Save</button>
      <button class="link danger" name="action" value="delete" onclick="return confirm('Delete this section?')">Delete section</button>
      <span class="muted">Web address: <code>/work/<?= e($s['slug']) ?></code> (follows the name)</span>
    </div>
  </form>

  <dialog id="bg<?= $id ?>" class="bgdlg">
    <form method="post" enctype="multipart/form-data">
      <?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="action" value="setbg">
      <div class="dlghead"><h2>Background of the <?= e($s['title']) ?> page</h2><button type="button" class="link" onclick="this.closest('dialog').close()">Close ✕</button></div>
      <p class="muted">Click a picture to use it. <?= $isSub ? 'Without one, this page uses the ' . e($main['title']) . ' background.' : 'Without one, the page shows a random wide picture.' ?></p>
      <?php foreach ($groups as $label => $pics): ?>
        <?php if (count($groups) > 1): ?><h3><?= e($label) ?></h3><?php endif; ?>
        <div class="bgpick">
          <?php foreach ($pics as $p): $on = $own && (int)$s['bg_item'] === (int)$p['id'] && $s['bg_file'] === ''; ?>
            <button class="opt<?= $on ? ' on' : '' ?>" name="bg" value="item:<?= (int)$p['id'] ?>"><img src="<?= e(img_large($p)) ?>" alt="" loading="lazy"><?= $on ? '<i>current</i>' : '' ?></button>
          <?php endforeach; ?>
          <?php if (!$pics): ?><p class="muted">No pictures here yet.</p><?php endif; ?>
        </div>
      <?php endforeach; ?>
      <div class="dlgfoot">
        <label class="btn ghost upl">Upload a different picture<input type="file" name="bg_upload" accept="image/jpeg,image/png,image/webp,image/gif" onchange="this.form.submit()"></label>
        <?php if ($own): ?><button class="link" name="bg" value=""><?= $isSub ? 'Remove (use ' . e($main['title']) . '’s)' : 'Remove background' ?></button><?php endif; ?>
      </div>
    </form>
  </dialog>
</div>
<?php }

admin_head('Sections', 'sections');
?>
<p class="muted">Every section is a page on the site. Click a section's picture to choose the background of its page. Click Edit to rename it or change its settings.</p>

<?php foreach ($tree as $m):
    $mgroups = [];
    if ($own = items_of((int)$m['id'])) { $mgroups[$m['title']] = $own; }
    foreach ($m['subs'] as $s) { if ($p = items_of((int)$s['id'])) { $mgroups[$s['title']] = $p; } } ?>
<div class="group">
  <?php section_row($m, $mains, $mgroups, null); ?>
  <div class="subs">
    <?php foreach ($m['subs'] as $s): section_row($s + ['subs' => []], $mains, [$s['title'] => items_of((int)$s['id'])], $m); endforeach; ?>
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
