<?php
// Small shared helpers + data queries

function e($s): string
{
    return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function url(string $path = ''): string
{
    return BASE_URL . '/' . ltrim($path, '/');
}

// asset URL with a cache-busting version so CSS/JS edits show up immediately
function asset(string $path): string
{
    $file = ROOT . '/' . ltrim($path, '/');
    return url($path) . '?v=' . (is_file($file) ? filemtime($file) : 0);
}

function slugify(string $s): string
{
    if (function_exists('iconv')) {
        $t = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $s);
        if ($t !== false && $t !== '') {
            $s = $t;
        }
    }
    $s = strtolower(trim(preg_replace('/[^A-Za-z0-9]+/', '-', $s), '-'));
    return $s !== '' ? $s : 'section';
}

function redirect(string $to): void
{
    header('Location: ' . $to);
    exit;
}

function parse_tags(string $s): array
{
    $out = [];
    foreach (explode(',', $s) as $t) {
        $t = strtolower(trim(preg_replace('/\s+/', ' ', $t)));
        if ($t !== '' && !in_array($t, $out, true)) {
            $out[] = $t;
        }
    }
    return $out;
}

// The single stored image of a piece; it serves as the thumbnail too. 'filename' is a path inside uploads/.
// ?v= changes after a re-crop, so browsers fetch the new picture instead of a cached one.
function img_large(array $item): string { return url('uploads/' . $item['filename']) . (!empty($item['ver']) ? '?v=' . (int)$item['ver'] : ''); }

/* ---------- image folders: uploads/<main section>/<subsection>/<file>.jpg ---------- */

// folder (relative to uploads/) that holds a section's pieces
function section_rel_dir(array $sec): string
{
    if ((int)$sec['parent_id'] > 0 && ($p = section_by_id((int)$sec['parent_id']))) {
        return $p['slug'] . '/' . $sec['slug'];
    }
    return $sec['slug'];
}

function safe_base(string $filename): string
{
    $b = strtolower(trim(preg_replace('/[^A-Za-z0-9]+/', '-', pathinfo($filename, PATHINFO_FILENAME)), '-'));
    return $b !== '' ? $b : 'image';
}

// a file name that does not exist yet in $dir
function free_name(string $dir, string $base): string
{
    $name = $base . '.jpg'; $n = 2;
    while (file_exists($dir . '/' . $name)) { $name = $base . '-' . $n++ . '.jpg'; }
    return $name;
}

function prune_empty_dirs(string $dir = ''): void
{
    $dir = $dir !== '' ? $dir : UPLOAD_DIR;
    foreach (glob($dir . '/*', GLOB_ONLYDIR) ?: [] as $d) {
        prune_empty_dirs($d);
        if (!(glob($d . '/*') ?: []) && !(glob($d . '/.[!.]*') ?: [])) { @rmdir($d); }
    }
}

// Make every file sit in the folder of its section (after a move, a rename or a change of parent). Returns how many files moved.
function sync_item_paths(): int
{
    $moved = 0;
    foreach (db()->query('SELECT id, filename, section_id FROM items')->fetchAll() as $it) {
        $sec = section_by_id((int)$it['section_id']);
        if (!$sec) { continue; }
        $rel = section_rel_dir($sec);
        if (dirname($it['filename']) === $rel || !is_file(UPLOAD_DIR . '/' . $it['filename'])) { continue; }
        $dir = UPLOAD_DIR . '/' . $rel;
        if (!is_dir($dir) && !@mkdir($dir, 0755, true)) { continue; }
        $name = free_name($dir, pathinfo($it['filename'], PATHINFO_FILENAME));
        if (@rename(UPLOAD_DIR . '/' . $it['filename'], $dir . '/' . $name)) {
            db()->prepare('UPDATE items SET filename = ? WHERE id = ?')->execute([$rel . '/' . $name, $it['id']]);
            $moved++;
        }
    }
    prune_empty_dirs();
    return $moved;
}

/* ---------- queries ---------- */

function sections(): array
{
    return db()->query(
        'SELECT s.*, (SELECT COUNT(*) FROM items i WHERE i.section_id = s.id) AS n
         FROM sections s ORDER BY s.sort, s.id'
    )->fetchAll();
}

// Main sections, each with its ['subs']; ['n'] = own artwork, ['total'] = own + subsections'
function section_tree(): array
{
    $all = sections(); $main = []; $subs = [];
    foreach ($all as $s) {
        if ((int)$s['parent_id'] === 0) { $s['subs'] = []; $main[(int)$s['id']] = $s; }
        else { $subs[] = $s; }
    }
    foreach ($subs as $s) {
        if (isset($main[(int)$s['parent_id']])) { $main[(int)$s['parent_id']]['subs'][] = $s; }
    }
    foreach ($main as &$m) {
        $m['total'] = (int)$m['n'];
        foreach ($m['subs'] as $s) { $m['total'] += (int)$s['n']; }
    }
    unset($m);
    return array_values($main);
}

// [id => label] for every section in menu order; subsections are shown as "Main › Sub"
function section_choices(): array
{
    $out = [];
    foreach (section_tree() as $m) {
        $out[(int)$m['id']] = $m['title'];
        foreach ($m['subs'] as $s) { $out[(int)$s['id']] = $m['title'] . ' › ' . $s['title']; }
    }
    return $out;
}

// the section itself plus its subsections
function section_family_ids(int $id): array
{
    $st = db()->prepare('SELECT id FROM sections WHERE id = ? OR parent_id = ?');
    $st->execute([$id, $id]);
    return array_map('intval', array_column($st->fetchAll(), 'id'));
}

function section_by_slug(string $slug): ?array
{
    $st = db()->prepare('SELECT * FROM sections WHERE slug = ?');
    $st->execute([$slug]);
    return $st->fetch() ?: null;
}

function section_by_id(int $id): ?array
{
    $st = db()->prepare('SELECT * FROM sections WHERE id = ?');
    $st->execute([$id]);
    return $st->fetch() ?: null;
}

// A main section shows its own artwork plus everything in its subsections; a subsection shows only its own.
function items_in_section(int $id): array
{
    $ids = implode(',', section_family_ids($id));
    return db()->query('SELECT * FROM items WHERE section_id IN (' . ($ids !== '' ? $ids : '0') . ') ORDER BY sort, id DESC')->fetchAll();
}

// Only the pictures filed directly in this section (not its subsections')
function items_of(int $id): array
{
    $st = db()->prepare('SELECT * FROM items WHERE section_id = ? ORDER BY sort, id DESC');
    $st->execute([$id]);
    return $st->fetchAll();
}

// Title to show visitors: empty when it is just a camera file name (IMG_5768, DSC01234, PXL_2024..., 20231216_052851)
function shown_title(array $item): string
{
    $t = trim((string)($item['title'] ?? ''));
    $camera = '/^(img|dsc|dscn|dscf|pxl|mvimg|p|_mg|photo|image|screenshot)?[\s_-]*[\d_\s-]{3,}(\.\w+)?$/i';
    // "IMG_8587 – Reykjavík": hide the camera name, keep the place
    $parts = preg_split('/\s+–\s+/u', $t, 2);
    if (count($parts) === 2 && preg_match($camera, trim($parts[0]))) { return trim($parts[1]); }
    if (preg_match($camera, $t)) { return ''; }
    return $t;
}

// Banner photo for the top of a page: a random wide piece (featured ones first), or any piece
function banner_item(array $items): ?array
{
    $wide = fn($i) => $i['width'] && $i['height'] && $i['width'] / $i['height'] >= 1.3 && $i['width'] >= 1200;
    foreach ([fn($i) => $i['featured'] && $wide($i), $wide, fn($i) => true] as $test) {
        $pool = array_values(array_filter($items, $test));
        if ($pool) { return $pool[array_rand($pool)]; }
    }
    return null;
}

// The background chosen in Admin > Sections, as an image URL: the section's own, else (for a subsection) its main section's; null = none chosen
function section_background(array $sec, int $depth = 0): ?string
{
    if (($f = (string)($sec['bg_file'] ?? '')) !== '' && is_file(UPLOAD_DIR . '/' . $f)) {
        return url('uploads/' . $f);
    }
    if (!empty($sec['bg_item']) && ($it = get_item((int)$sec['bg_item']))) {
        return img_large($it);
    }
    if ($depth === 0 && (int)$sec['parent_id'] > 0 && ($p = section_by_id((int)$sec['parent_id']))) {
        return section_background($p, 1);
    }
    return null;
}

// Home slideshow: only the pieces marked "featured" (Admin > Artwork)
function home_items(): array
{
    return db()->query(
        'SELECT i.*, s.title AS section_title, s.slug AS section_slug, p.title AS parent_title
         FROM items i JOIN sections s ON s.id = i.section_id LEFT JOIN sections p ON p.id = s.parent_id
         WHERE i.featured = 1 ORDER BY i.sort, i.id DESC'
    )->fetchAll();
}

function get_item(int $id): ?array
{
    $st = db()->prepare('SELECT * FROM items WHERE id = ?');
    $st->execute([$id]);
    return $st->fetch() ?: null;
}

function delete_item_files(array $item): void
{
    @unlink(UPLOAD_DIR . '/' . $item['filename']);
    @unlink(master_path((int)$item['id']));
    prune_empty_dirs();
}
