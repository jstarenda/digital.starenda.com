<?php
// SQLite database: created automatically on first visit in /data/gallery.sqlite

function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        if (!is_dir(DATA_DIR)) {
            mkdir(DATA_DIR, 0755, true);
        }
        $pdo = new PDO('sqlite:' . DATA_DIR . '/gallery.sqlite');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        $pdo->exec('PRAGMA foreign_keys = ON');
        $pdo->exec('PRAGMA busy_timeout = 5000');
        migrate($pdo);
    }
    return $pdo;
}

function migrate(PDO $pdo): void
{
    $pdo->exec('CREATE TABLE IF NOT EXISTS settings (k TEXT PRIMARY KEY, v TEXT)');
    $pdo->exec('CREATE TABLE IF NOT EXISTS sections (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        slug TEXT NOT NULL UNIQUE,
        title TEXT NOT NULL,
        description TEXT NOT NULL DEFAULT "",
        sort INTEGER NOT NULL DEFAULT 0,
        parent_id INTEGER NOT NULL DEFAULT 0
    )');
    // installs made before subsections existed
    $have = array_column($pdo->query('PRAGMA table_info(sections)')->fetchAll(), 'name');
    if (!in_array('parent_id', $have, true)) {
        $pdo->exec('ALTER TABLE sections ADD COLUMN parent_id INTEGER NOT NULL DEFAULT 0');
    }
    $pdo->exec('CREATE TABLE IF NOT EXISTS items (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        section_id INTEGER NOT NULL REFERENCES sections(id),
        title TEXT NOT NULL DEFAULT "",
        caption TEXT NOT NULL DEFAULT "",
        filename TEXT NOT NULL,
        width INTEGER NOT NULL DEFAULT 0,
        height INTEGER NOT NULL DEFAULT 0,
        tags TEXT NOT NULL DEFAULT "",
        featured INTEGER NOT NULL DEFAULT 0,
        sort INTEGER NOT NULL DEFAULT 0,
        created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
    )');
    // dhash = 16-hex picture fingerprint of the uncropped picture, used by Admin > Duplicates ('' = not worked out yet)
    // cropping: crop = "x,y,w,h" fractions of the uncropped picture ('' = whole), crop_ratio = ratio chosen in the crop tool,
    // rotate = straightening in degrees (clockwise), ver = bumped on every re-crop so browsers fetch the new file; sections.aspect = default crop ratio for new uploads
    $have = array_column($pdo->query('PRAGMA table_info(items)')->fetchAll(), 'name');
    foreach (['crop' => 'TEXT NOT NULL DEFAULT ""', 'crop_ratio' => 'TEXT NOT NULL DEFAULT ""', 'ver' => 'INTEGER NOT NULL DEFAULT 0', 'rotate' => 'REAL NOT NULL DEFAULT 0', 'dhash' => 'TEXT NOT NULL DEFAULT ""'] as $col => $def) {
        if (!in_array($col, $have, true)) { $pdo->exec("ALTER TABLE items ADD COLUMN $col $def"); }
    }
    $have = array_column($pdo->query('PRAGMA table_info(sections)')->fetchAll(), 'name');
    if (!in_array('aspect', $have, true)) {
        $pdo->exec('ALTER TABLE sections ADD COLUMN aspect TEXT NOT NULL DEFAULT ""');
    }
    // page background: bg_item = one of the artworks, bg_file = an uploaded picture (uploads/backgrounds/...); neither = a subsection uses its main section's, else a random wide piece
    foreach (['bg_item' => 'INTEGER NOT NULL DEFAULT 0', 'bg_file' => 'TEXT NOT NULL DEFAULT ""'] as $col => $def) {
        if (!in_array($col, $have, true)) { $pdo->exec("ALTER TABLE sections ADD COLUMN $col $def"); }
    }
    $pdo->exec('CREATE INDEX IF NOT EXISTS idx_items_section ON items(section_id, sort, id)');

    // First run: starter sections so uploading works immediately
    if ((int)$pdo->query('SELECT COUNT(*) FROM sections')->fetchColumn() === 0) {
        // two main sections to start with; rename, add or remove them in Admin > Sections
        $pdo->exec("INSERT INTO sections (slug, title, sort) VALUES ('photography', 'Photography', 1), ('digital-imaging', 'Digital Imaging', 2)");
    }
}

function setting_defaults(): array
{
    return [
        'site_name'      => 'My Gallery',
        'tagline'        => 'Photography & Art',
        'contact_email'  => '',
        'about'          => '',
        'interval'       => '6',         // seconds between slides
        'autoplay'       => '1',
        'admin_user'     => '',
        'admin_hash'     => '',
        'fail_count'     => '0',
        'fail_last'      => '0',
    ];
}

function setting(string $key): string
{
    if (!isset($GLOBALS['__settings'])) {
        $s = setting_defaults();
        foreach (db()->query('SELECT k, v FROM settings') as $r) {
            $s[$r['k']] = (string)$r['v'];
        }
        $GLOBALS['__settings'] = $s;
    }
    return $GLOBALS['__settings'][$key] ?? '';
}

function set_setting(string $key, string $value): void
{
    db()->prepare('INSERT OR REPLACE INTO settings (k, v) VALUES (?, ?)')->execute([$key, $value]);
    unset($GLOBALS['__settings']);
}
