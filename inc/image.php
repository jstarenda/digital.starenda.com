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

function resized_copy($src, int $sw, int $sh, int $max)
{
    $scale = min(1, $max / max($sw, $sh));
    $w = max(1, (int)round($sw * $scale));
    $h = max(1, (int)round($sh * $scale));
    $dst = imagecreatetruecolor($w, $h);
    imagefilledrectangle($dst, 0, 0, $w, $h, imagecolorallocate($dst, 255, 255, 255)); // flatten transparency
    imagecopyresampled($dst, $src, 0, 0, 0, 0, $w, $h, $sw, $sh);
    return $dst;
}

/**
 * Process one uploaded file and add it to the gallery.
 * $meta: title, caption, tags, featured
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
    if (!section_by_id($section_id)) {
        return $fail('Choose a section first');
    }

    $info = @getimagesize($tmp);
    $types = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_GIF => 'gif'];
    if (defined('IMAGETYPE_WEBP')) {
        $types[IMAGETYPE_WEBP] = 'webp';
    }
    if (!$info || !isset($types[$info[2]])) {
        return $fail('Not a supported image (use JPG, PNG, WebP or GIF; HEIC must be exported to JPG first)');
    }
    $ext = $types[$info[2]];

    @ini_set('memory_limit', '512M');
    @set_time_limit(120);

    switch ($info[2]) {
        case IMAGETYPE_JPEG: $src = @imagecreatefromjpeg($tmp); break;
        case IMAGETYPE_PNG:  $src = @imagecreatefrompng($tmp);  break;
        case IMAGETYPE_GIF:  $src = @imagecreatefromgif($tmp);  break;
        default:             $src = function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($tmp) : false;
    }
    if (!$src) {
        return $fail('Could not read the image (too large for server memory, or corrupt)');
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

    $sw = imagesx($src);
    $sh = imagesy($src);
    ensure_upload_dirs();

    // One file per piece, kept in uploads/<main section>/<subsection>/ under a readable name
    $rel = section_rel_dir(section_by_id($section_id));
    $dir = UPLOAD_DIR . '/' . $rel;
    if (!is_dir($dir) && !@mkdir($dir, 0755, true)) {
        return $fail('Could not create the folder uploads/' . $rel . ' (is /uploads writable?)');
    }
    $name = free_name($dir, safe_base($f['name']));

    $large = resized_copy($src, $sw, $sh, LARGE_MAX);
    imageinterlace($large, true);
    $ok = imagejpeg($large, $dir . '/' . $name, JPEG_QUALITY);
    $w = imagesx($large);
    $h = imagesy($large);
    imagedestroy($src); imagedestroy($large);
    if (!$ok) {
        return $fail('Could not save the image (is /uploads writable?)');
    }

    $title = trim((string)($meta['title'] ?? ''));
    if ($title === '') {
        $title = trim(preg_replace('/[\s_\-]+/', ' ', pathinfo($f['name'], PATHINFO_FILENAME)));
    }
    $st = db()->prepare('INSERT INTO items (section_id, title, caption, filename, width, height, tags, featured)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
    $st->execute([
        $section_id, $title, trim((string)($meta['caption'] ?? '')), $rel . '/' . $name, $w, $h,
        implode(', ', parse_tags((string)($meta['tags'] ?? ''))),
        !empty($meta['featured']) ? 1 : 0,
    ]);
    return ['ok' => true, 'error' => '', 'id' => (int)db()->lastInsertId()];
}
