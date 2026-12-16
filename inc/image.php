<?php
// Image upload processing (needs the PHP GD extension, standard on cPanel hosts)

const LARGE_MAX = 2400;   // longest edge of the one image kept per piece; it is used everywhere (grid, slideshow, lightbox)
const JPEG_QUALITY = 88;

function ensure_upload_dirs(): void
{
    if (!is_dir(UPLOAD_DIR)) {
        mkdir(UPLOAD_DIR, 0755, true);
    }
}

function upload_error_text(int $code): string
{
    switch ($code) {
        case UPLOAD_ERR_INI_SIZE:
        case UPLOAD_ERR_FORM_SIZE: return 'File is larger than the server allows (upload_max_filesize ' . ini_get('upload_max_filesize') . ')';
        case UPLOAD_ERR_PARTIAL:   return 'Upload was interrupted, try again';
        case UPLOAD_ERR_NO_FILE:   return 'No file selected';
        default:                   return 'Upload failed (code ' . $code . ')';
    }
}

const MASTER_MAX = 4800;  // the uncropped copy kept privately so a crop can be changed or undone later
const MASTER_QUALITY = 92;

// Crop ratios offered in admin: value => label. '' = keep the whole picture.
function crop_ratios(): array
{
    return ['' => 'Original', '3:2' => '3:2', '2:3' => '2:3', '4:3' => '4:3', '3:4' => '3:4',
            '5:4' => '5:4', '4:5' => '4:5', '16:9' => '16:9', '1:1' => '1:1 square'];
}

function ratio_value(string $r): float
{
    return preg_match('/^(\d+(?:\.\d+)?):(\d+(?:\.\d+)?)$/', $r, $m) && (float)$m[2] > 0 ? (float)$m[1] / (float)$m[2] : 0.0;
}

// "x,y,w,h" as fractions of the uncropped picture -> array, or null for "no crop"
function parse_crop(string $s): ?array
{
    $p = array_map('floatval', explode(',', $s));
    if (count($p) !== 4) { return null; }
    [$x, $y, $w, $h] = $p;
    $x = max(0, min(1, $x)); $y = max(0, min(1, $y));
    $w = max(0, min(1 - $x, $w)); $h = max(0, min(1 - $y, $h));
    if ($w < 0.02 || $h < 0.02 || ($w > 0.999 && $h > 0.999)) { return null; }
    return [$x, $y, $w, $h];
}

function crop_string(?array $c): string
{
    return $c ? implode(',', array_map(fn($v) => rtrim(rtrim(number_format($v, 5, '.', ''), '0'), '.'), $c)) : '';
}

// the largest centered area of the given ratio
function centered_crop(int $sw, int $sh, float $ratio): ?array
{
    if ($ratio <= 0 || !$sw || !$sh) { return null; }
    $w = $sw; $h = $sw / $ratio;
    if ($h > $sh) { $h = $sh; $w = $sh * $ratio; }
    return parse_crop(crop_string([($sw - $w) / 2 / $sw, ($sh - $h) / 2 / $sh, $w / $sw, $h / $sh]));
}

function resized_copy($src, int $sw, int $sh, int $max, int $sx = 0, int $sy = 0)
{
    $scale = min(1, $max / max($sw, $sh));
    $w = max(1, (int)round($sw * $scale));
    $h = max(1, (int)round($sh * $scale));
    $dst = imagecreatetruecolor($w, $h);
    imagefilledrectangle($dst, 0, 0, $w, $h, imagecolorallocate($dst, 255, 255, 255)); // flatten transparency
    imagecopyresampled($dst, $src, 0, 0, $sx, $sy, $w, $h, $sw, $sh);
    return $dst;
}

/* ---------- the private uncropped copy: uploads/_originals/<item id>.jpg (blocked from the web by .htaccess) ---------- */

function master_path(int $id): string { return UPLOAD_DIR . '/_originals/' . $id . '.jpg'; }

// Load the uncropped picture of a piece. Pieces uploaded before cropping existed have none yet:
// their web copy becomes the uncropped copy the first time they are cropped.
function load_master(array $item)
{
    $m = master_path((int)$item['id']);
    if (!is_file($m)) {
        $web = UPLOAD_DIR . '/' . $item['filename'];
        if (!is_file($web) || !is_dir(dirname($m)) && !@mkdir(dirname($m), 0755, true) || !@copy($web, $m)) { return false; }
    }
    @ini_set('memory_limit', '512M');
    return @imagecreatefromjpeg($m);
}

function clean_angle($a): float
{
    $a = round((float)$a, 2);
    return abs($a) < 0.05 ? 0.0 : max(-45.0, min(45.0, $a));
}

// Write the web copy of a piece from $src (the uncropped picture), the crop and the straightening
// ($angle degrees clockwise, turned around the center; the crop is measured on the picture's own frame).
// Updates size and version.
function render_web_copy(array $item, $src, ?array $crop, float $angle = 0.0): bool
{
    $sw = imagesx($src); $sh = imagesy($src);
    [$x, $y, $w, $h] = $crop ?: [0, 0, 1, 1];
    $ox = 0; $oy = 0; $turned = null;
    if ($angle != 0.0) {
        @set_time_limit(120);
        $turned = imagerotate($src, -$angle, imagecolorallocate($src, 255, 255, 255));   // GD turns counter-clockwise
        if ($turned) {
            $ox = (imagesx($turned) - $sw) / 2; $oy = (imagesy($turned) - $sh) / 2;   // the frame sits centered in the bigger turned image
        }
    }
    $from = $turned ?: $src;
    $cx = max(0, (int)round($x * $sw + $ox)); $cy = max(0, (int)round($y * $sh + $oy));
    $cw = max(1, min(imagesx($from) - $cx, (int)round($w * $sw))); $ch = max(1, min(imagesy($from) - $cy, (int)round($h * $sh)));
    $large = resized_copy($from, $cw, $ch, LARGE_MAX, $cx, $cy);
    if ($turned) { imagedestroy($turned); }
    imageinterlace($large, true);
    $ok = imagejpeg($large, UPLOAD_DIR . '/' . $item['filename'], JPEG_QUALITY);
    $ow = imagesx($large); $oh = imagesy($large);
    imagedestroy($large);
    if ($ok) {
        db()->prepare('UPDATE items SET width = ?, height = ?, ver = ver + 1 WHERE id = ?')->execute([$ow, $oh, $item['id']]);
    }
    return $ok;
}

// Crop (or un-crop) an existing piece. $ratio is the label remembered for the crop tool ('' / 'free' / '3:2'...).
function crop_item(array $item, ?array $crop, string $ratio, float $angle = 0.0): array
{
    if (!function_exists('imagecreatetruecolor')) { return ['ok' => false, 'error' => 'PHP GD extension is not installed on this server']; }
    $src = load_master($item);
    if (!$src) { return ['ok' => false, 'error' => 'Could not read the picture (is /uploads writable?)']; }
    $angle = $crop ? clean_angle($angle) : 0.0;
    $ok = render_web_copy($item, $src, $crop, $angle);
    imagedestroy($src);
    if (!$ok) { return ['ok' => false, 'error' => 'Could not save the picture (is /uploads writable?)']; }
    db()->prepare('UPDATE items SET crop = ?, crop_ratio = ?, rotate = ? WHERE id = ?')->execute([crop_string($crop), $crop ? $ratio : '', $angle, $item['id']]);
    return ['ok' => true, 'error' => ''];
}

// Read an uploaded picture into a GD image, turned upright. Returns ['src' => image or null, 'error' => string]
function decode_image(string $tmp): array
{
    $info = @getimagesize($tmp);
    $types = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_GIF => 'gif'];
    if (defined('IMAGETYPE_WEBP')) {
        $types[IMAGETYPE_WEBP] = 'webp';
    }
    if (!$info || !isset($types[$info[2]])) {
        return ['src' => null, 'error' => 'Not a supported image (use JPG, PNG, WebP or GIF; HEIC must be exported to JPG first)'];
    }

    @ini_set('memory_limit', '512M');
    @set_time_limit(120);

    switch ($info[2]) {
        case IMAGETYPE_JPEG: $src = @imagecreatefromjpeg($tmp); break;
        case IMAGETYPE_PNG:  $src = @imagecreatefrompng($tmp);  break;
        case IMAGETYPE_GIF:  $src = @imagecreatefromgif($tmp);  break;
        default:             $src = function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($tmp) : false;
    }
    if (!$src) {
        return ['src' => null, 'error' => 'Could not read the image (too large for server memory, or corrupt)'];
    }

    // Respect camera orientation
    if ($info[2] === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
        $ex = @exif_read_data($tmp);
        $o = (int)($ex['Orientation'] ?? 1);
        $rot = [3 => 180, 6 => -90, 8 => 90][$o] ?? 0;
        if ($rot) {
            $r = imagerotate($src, $rot, 0);
            if ($r) { $src = $r; }
        }
    }
    return ['src' => $src, 'error' => ''];
}

/**
 * Process one uploaded file and add it to the gallery.
 * $meta: title, caption, tags, featured, crop ("x,y,w,h" fractions, "none" for the whole picture,
 *        missing = use the section's default ratio), crop_ratio, angle (straightening, degrees clockwise)
 * Returns ['ok' => bool, 'error' => string, 'id' => int]
 */
function process_upload(array $f, int $section_id, array $meta = []): array
{
    $fail = function (string $m) { return ['ok' => false, 'error' => $m, 'id' => 0]; };

    if (!function_exists('imagecreatetruecolor')) {
        return $fail('PHP GD extension is not installed on this server');
    }
    if (($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        return $fail(upload_error_text((int)$f['error']));
    }
    $tmp = $f['tmp_name'];
    if (empty($f['_local']) && !is_uploaded_file($tmp)) {
        return $fail('Invalid upload');
    }
    $sec = section_by_id($section_id);
    if (!$sec) {
        return $fail('Choose a section first');
    }

    $img = decode_image($tmp);
    if (!$img['src']) {
        return $fail($img['error']);
    }
    $src = $img['src'];

    $sw = imagesx($src);
    $sh = imagesy($src);
    ensure_upload_dirs();

    // One file per piece, kept in uploads/<main section>/<subsection>/ under a readable name
    $rel = section_rel_dir($sec);
    $dir = UPLOAD_DIR . '/' . $rel;
    if (!is_dir($dir) && !@mkdir($dir, 0755, true)) {
        return $fail('Could not create the folder uploads/' . $rel . ' (is /uploads writable?)');
    }
    $odir = dirname(master_path(0));
    if (!is_dir($odir) && !@mkdir($odir, 0755, true)) {
        return $fail('Could not create the folder uploads/_originals (is /uploads writable?)');
    }
    $name = free_name($dir, safe_base($f['name']));

    // Crop: what was chosen in the upload list, else the section's default ratio (centered)
    $cs = (string)($meta['crop'] ?? '');
    $ratio = (string)($meta['crop_ratio'] ?? '');
    if ($cs === '' && ($rv = ratio_value((string)($sec['aspect'] ?? ''))) > 0) {
        $crop = centered_crop($sw, $sh, $rv);
        $ratio = (string)$sec['aspect'];
    } else {
        $crop = parse_crop($cs);
    }
    $angle = $crop ? clean_angle($meta['angle'] ?? 0) : 0.0;

    $title = trim((string)($meta['title'] ?? ''));
    if ($title === '') {
        $title = trim(preg_replace('/[\s_\-]+/', ' ', pathinfo($f['name'], PATHINFO_FILENAME)));
    }
    $st = db()->prepare('INSERT INTO items (section_id, title, caption, filename, width, height, tags, featured, crop, crop_ratio, rotate)
                         VALUES (?, ?, ?, ?, 0, 0, ?, ?, ?, ?, ?)');
    $st->execute([
        $section_id, $title, trim((string)($meta['caption'] ?? '')), $rel . '/' . $name,
        implode(', ', parse_tags((string)($meta['tags'] ?? ''))),
        !empty($meta['featured']) ? 1 : 0, crop_string($crop), $crop ? $ratio : '', $angle,
    ]);
    $item = get_item((int)db()->lastInsertId());

    // keep the uncropped picture privately, then write the (cropped) web copy
    $master = resized_copy($src, $sw, $sh, MASTER_MAX);
    imagedestroy($src);
    $ok = imagejpeg($master, master_path((int)$item['id']), MASTER_QUALITY) && render_web_copy($item, $master, $crop, $angle);
    if ($ok) { db()->prepare('UPDATE items SET dhash = ? WHERE id = ?')->execute([image_dhash($master), $item['id']]); }
    imagedestroy($master);
    if (!$ok) {
        delete_item_files($item);
        db()->prepare('DELETE FROM items WHERE id = ?')->execute([$item['id']]);
        return $fail('Could not save the image (is /uploads writable?)');
    }
    return ['ok' => true, 'error' => '', 'id' => (int)$item['id']];
}

/* ---------- section backgrounds: uploads/backgrounds/<section id>-<time>.jpg ---------- */

const BACKGROUND_MAX = 2400;

// Save an uploaded picture as a section's background. Returns ['ok' => bool, 'error' => string, 'file' => path under uploads/]
function save_background(array $f, int $section_id): array
{
    $fail = fn(string $m) => ['ok' => false, 'error' => $m, 'file' => ''];
    if (!function_exists('imagecreatetruecolor')) { return $fail('PHP GD extension is not installed on this server'); }
    if (($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) { return $fail(upload_error_text((int)$f['error'])); }
    if (!is_uploaded_file($f['tmp_name'])) { return $fail('Invalid upload'); }
    $img = decode_image($f['tmp_name']);
    if (!$img['src']) { return $fail($img['error']); }
    ensure_upload_dirs();
    $dir = UPLOAD_DIR . '/backgrounds';
    if (!is_dir($dir) && !@mkdir($dir, 0755, true)) { return $fail('Could not create the folder uploads/backgrounds (is /uploads writable?)'); }
    $rel = 'backgrounds/' . $section_id . '-' . time() . '.jpg';
    $out = resized_copy($img['src'], imagesx($img['src']), imagesy($img['src']), BACKGROUND_MAX);
    imagedestroy($img['src']);
    imageinterlace($out, true);
    $ok = imagejpeg($out, UPLOAD_DIR . '/' . $rel, JPEG_QUALITY);
    imagedestroy($out);
    return $ok ? ['ok' => true, 'error' => '', 'file' => $rel] : $fail('Could not save the picture (is /uploads writable?)');
}

// Set a section's background. $bg: 'item:<id>' = that picture, '' = none; an $upload (from $_FILES) wins over $bg.
function set_section_background(array $sec, string $bg, ?array $upload = null): array
{
    $id = (int)$sec['id'];
    if ($upload) {
        $r = save_background($upload, $id);
        if (!$r['ok']) { return $r; }
        delete_background_file((string)$sec['bg_file']);
        db()->prepare('UPDATE sections SET bg_file = ?, bg_item = 0 WHERE id = ?')->execute([$r['file'], $id]);
    } elseif ($bg === '' || (preg_match('/^item:(\d+)$/', $bg, $m) && get_item((int)$m[1]))) {
        delete_background_file((string)$sec['bg_file']);
        db()->prepare("UPDATE sections SET bg_file = '', bg_item = ? WHERE id = ?")->execute([$bg === '' ? 0 : (int)$m[1], $id]);
    }
    return ['ok' => true, 'error' => ''];
}

function delete_background_file(string $rel): void
{
    if ($rel !== '' && strpos($rel, 'backgrounds/') === 0 && strpos($rel, '..') === false) { @unlink(UPLOAD_DIR . '/' . $rel); }
}

/* ---------- duplicate finder: a 64-bit "difference hash" of each uncropped picture ---------- */

// Shrink to 9x8 grey and note, for each pixel, whether it is brighter than its right neighbour: same picture = same hash,
// even after re-saving or resizing; a slightly different shot differs in a few bits.
function image_dhash($src): string
{
    $t = imagecreatetruecolor(9, 8);
    imagecopyresampled($t, $src, 0, 0, 0, 0, 9, 8, imagesx($src), imagesy($src));
    $hex = '';
    for ($y = 0; $y < 8; $y++) {
        $byte = 0;
        for ($x = 0; $x < 8; $x++) {
            $a = imagecolorat($t, $x, $y); $b = imagecolorat($t, $x + 1, $y);
            $ga = (($a >> 16) & 255) * 299 + (($a >> 8) & 255) * 587 + ($a & 255) * 114;
            $gb = (($b >> 16) & 255) * 299 + (($b >> 8) & 255) * 587 + ($b & 255) * 114;
            $byte = ($byte << 1) | ($ga > $gb ? 1 : 0);
        }
        $hex .= sprintf('%02x', $byte);
    }
    imagedestroy($t);
    return $hex;
}

// Work out and save the fingerprint of a piece (from its uncropped copy, else its web copy). '' if the file can't be read.
function item_dhash(array $item): string
{
    if ($item['dhash'] !== '') { return $item['dhash']; }
    $m = master_path((int)$item['id']);
    $file = is_file($m) ? $m : UPLOAD_DIR . '/' . $item['filename'];
    @ini_set('memory_limit', '512M');
    $src = is_file($file) ? @imagecreatefromjpeg($file) : false;
    if (!$src) { return ''; }
    $h = image_dhash($src);
    imagedestroy($src);
    db()->prepare('UPDATE items SET dhash = ? WHERE id = ?')->execute([$h, $item['id']]);
    return $h;
}

// number of differing bits between two fingerprints
function dhash_distance(string $a, string $b): int
{
    $n = 0;
    for ($i = 0; $i < 16; $i += 4) {
        $n += substr_count(decbin(hexdec(substr($a, $i, 4)) ^ hexdec(substr($b, $i, 4))), '1');
    }
    return $n;
}
