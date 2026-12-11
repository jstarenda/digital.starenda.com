<?php
require __DIR__ . '/inc/auth.php';
require_login();

$choices = section_choices();
$ajax = (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'fetch');

function normalize_files($f): array
{
    $out = [];
    if (!$f || !isset($f['name'])) { return $out; }
    if (is_array($f['name'])) {
        foreach ($f['name'] as $i => $n) {
            $out[] = ['name' => $n, 'tmp_name' => $f['tmp_name'][$i], 'error' => $f['error'][$i], 'size' => $f['size'][$i]];
        }
    } else {
        $out[] = $f;
    }
    return $out;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // file bigger than post_max_size: PHP throws away the whole request
    if (empty($_POST) && empty($_FILES) && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
        $msg = 'That upload is larger than the server limit (post_max_size ' . ini_get('post_max_size') . ').';
        if ($ajax) { header('Content-Type: application/json'); echo json_encode(['results' => [['ok' => false, 'error' => $msg, 'name' => '']]]); exit; }
        flash($msg, 'err'); redirect(admin_url('upload.php'));
    }
    csrf_check();
    $sid  = (int)($_POST['section_id'] ?? 0);
    $meta = ['tags' => (string)($_POST['tags'] ?? ''), 'featured' => !empty($_POST['featured']), 'title' => (string)($_POST['title'] ?? ''), 'caption' => (string)($_POST['caption'] ?? ''),
             'crop' => (string)($_POST['crop'] ?? ''), 'crop_ratio' => (string)($_POST['crop_ratio'] ?? ''), 'angle' => (float)($_POST['angle'] ?? 0)];
    $results = [];
    foreach (normalize_files($_FILES['files'] ?? null) as $f) {
        if ($f['error'] === UPLOAD_ERR_NO_FILE) { continue; }
        $results[] = ['name' => $f['name']] + process_upload($f, $sid, $meta);
    }
    if ($ajax) {
        header('Content-Type: application/json');
        echo json_encode(['results' => $results]);
        exit;
    }
    $okc = count(array_filter($results, function ($r) { return $r['ok']; }));
    if ($okc) { flash($okc . ' image' . ($okc > 1 ? 's' : '') . ' uploaded.'); }
    foreach ($results as $r) { if (!$r['ok']) { flash($r['name'] . ': ' . $r['error'], 'err'); } }
    redirect(admin_url('items.php?section=' . $sid));
}

admin_head('Upload artwork', 'upload');
$pre = (int)($_GET['section'] ?? array_key_first($choices));
?>
<form id="upform" method="post" enctype="multipart/form-data" class="panel">
  <?= csrf_field() ?>
  <div class="row">
    <label>Section <small>(main section or subsection)</small>
      <select name="section_id">
        <?php foreach ($choices as $cid => $label): ?><option value="<?= $cid ?>" <?= $pre === $cid ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
      </select>
    </label>
    <label>Tags <small>(comma separated, used for filters)</small>
      <input type="text" name="tags" placeholder="india, street, black and white">
    </label>
  </div>
  <label class="check"><input type="checkbox" name="featured" value="1"> Feature on home slideshow</label>

  <div id="drop" class="drop">
    <p><b>Drop images here</b> or <label class="pick">choose files<input type="file" id="files" name="files[]" accept="image/jpeg,image/png,image/webp,image/gif" multiple></label></p>
    <p class="muted">JPG, PNG, WebP or GIF. Each image is resized for the web; the uncropped picture is kept privately, so a crop can be changed later in Artwork › Edit.</p>
  </div>
  <div class="cropall" id="cropall" hidden>
    <label for="cropall-r">Crop all to</label>
    <select id="cropall-r"><?php foreach (crop_ratios() as $rv => $rl): ?><option value="<?= e($rv) ?>"><?= e($rl) ?></option><?php endforeach; ?></select>
    <span class="muted">Centered. Use <b>Crop</b> on a picture to move or resize its frame. The section's default is picked for you (Sections page).</span>
  </div>
  <ul id="queue" class="queue"></ul>
  <button class="btn" type="submit" id="go">Upload</button>
  <p class="muted">Give each image its title in the list above (it starts as the file name). You can change titles, captions and sections later in Artwork.</p>
</form>
<script>window.SECTION_ASPECT = <?= json_encode((object)array_column(array_map(fn($x) => ['id' => (int)$x['id'], 'a' => (string)$x['aspect']], sections()), 'a', 'id')) ?>;</script>
<script src="<?= e(admin_asset('crop.js')) ?>"></script>
<script>window.UPLOAD_URL = <?= json_encode(admin_url('upload.php')) ?>; window.ITEMS_URL = <?= json_encode(admin_url('items.php')) ?>;</script>
<script src="<?= e(admin_asset('upload.js')) ?>"></script>
<?php admin_foot();
