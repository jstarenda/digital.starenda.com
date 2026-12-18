<?php
// Update site: pulls the latest code from GitHub (git pull) and then runs any one-off scripts in tools/
// that have not run yet, or that changed since they last ran. Each script's file hash is remembered in the
// settings table (key tools_run), so a script runs once per version. Scripts in tools/ must be safe to run
// again, must not call exit, and start with:
//   if (PHP_SAPI !== 'cli' && !defined('ADMIN_RUN')) { http_response_code(404); exit; }
//   require_once dirname(__DIR__) . '/inc/bootstrap.php';
require __DIR__ . '/inc/auth.php';
require_login();

const PULL_HINT = 'cd ~/digital.starenda.com && git pull';

function tools_run(): array
{
    $r = json_decode(setting('tools_run'), true);
    return is_array($r) ? $r : [];
}

/** tools/*.php that never ran or changed since they ran: name => sha1 */
function pending_tools(): array
{
    $done = tools_run();
    $out = [];
    foreach (glob(ROOT . '/tools/*.php') ?: [] as $f) {
        $name = basename($f);
        $hash = sha1_file($f);
        if (($done[$name]['hash'] ?? '') !== $hash) { $out[$name] = $hash; }
    }
    ksort($out, SORT_NATURAL);
    return $out;
}

function shell_ok(): bool
{
    if (!function_exists('proc_open')) { return false; }
    $off = array_map('trim', explode(',', (string)ini_get('disable_functions')));
    return !in_array('proc_open', $off, true);
}

/** Runs a git command in the site folder; returns [exit code, output]. */
function git(array $args): array
{
    $cmd = array_merge(['git', '-c', 'safe.directory=' . ROOT, '-C', ROOT], $args);
    $env = ['HOME' => getenv('HOME') ?: dirname(ROOT), 'PATH' => getenv('PATH') ?: '/usr/local/bin:/usr/bin:/bin', 'GIT_TERMINAL_PROMPT' => '0', 'LANG' => 'C'];
    $p = @proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['redirect', 1]], $pipes, ROOT, $env);
    if (!is_resource($p)) { return [127, 'Could not start git.']; }
    $out = stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    return [proc_close($p), trim((string)$out)];
}

function run_tool(string $name): array
{
    $file = ROOT . '/tools/' . $name;
    if (function_exists('opcache_invalidate')) { @opcache_invalidate($file, true); }
    ob_start();
    try {
        (static function (string $__file) { require $__file; })($file);
        return [true, trim((string)ob_get_clean())];
    } catch (Throwable $ex) {
        $out = trim((string)ob_get_clean());
        return [false, ($out !== '' ? $out . "\n" : '') . 'Error: ' . $ex->getMessage()];
    }
}

$log = [];   // [title, ok, text]
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    @set_time_limit(300);
    define('ADMIN_RUN', true);

    if (!shell_ok()) {
        $log[] = ['Get the latest code', false, "This server does not let the admin run git (proc_open is disabled).\nRun this once in the cPanel Terminal instead, then press Update site again for the scripts:\n" . PULL_HINT];
    } else {
        [, $before] = git(['rev-parse', 'HEAD']);
        [$code, $out] = git(['pull', '--ff-only']);
        $text = $out;
        if ($code === 0) {
            [, $after] = git(['rev-parse', 'HEAD']);
            if ($before !== $after && preg_match('/^[0-9a-f]{40}$/', $before)) {
                [, $news] = git(['log', '--no-merges', '--format=• %s', $before . '..' . $after]);
                if ($news !== '') { $text .= "\n\nNew:\n" . $news; }
            }
        } else {
            $text .= "\n\nIf this keeps failing, run this in the cPanel Terminal:\n" . PULL_HINT;
        }
        $log[] = ['Get the latest code', $code === 0, $text];
    }

    $done = tools_run();
    foreach (pending_tools() as $name => $hash) {
        [$ok, $out] = run_tool($name);
        if ($ok) {
            $done[$name] = ['hash' => $hash, 'at' => date('Y-m-d H:i')];
            set_setting('tools_run', json_encode($done));
        }
        $log[] = ['Script ' . $name, $ok, $out !== '' ? $out : 'Done.'];
    }
    if (count($log) === 1) { $log[] = ['Scripts', true, 'No new scripts to run.']; }
    $_SESSION['update_log'] = $log;
    redirect(admin_url('update.php'));
}

$log = $_SESSION['update_log'] ?? [];
unset($_SESSION['update_log']);
$current = shell_ok() ? git(['log', '-1', '--format=%h · %s · %cd', '--date=format:%Y-%m-%d %H:%M']) : [1, ''];
$pending = pending_tools();

admin_head('Update site', 'update');
?>
<?php if ($log): ?>
  <?php foreach ($log as [$title, $ok, $text]): ?>
    <div class="panel runlog <?= $ok ? 'ok' : 'err' ?>">
      <b><?= $ok ? '✓' : '✗' ?> <?= e($title) ?></b>
      <pre><?= e($text) ?></pre>
    </div>
  <?php endforeach; ?>
<?php endif; ?>

<form method="post" class="panel">
  <?= csrf_field() ?>
  <p>Gets the latest version of the site from GitHub, then runs any new one-off scripts (for example, ones that add place names to titles). Your pictures, titles and settings are kept.</p>
  <?php if ($current[0] === 0 && $current[1] !== ''): ?>
    <p class="muted">Now running: <?= e($current[1]) ?></p>
  <?php elseif (!shell_ok()): ?>
    <p class="muted">This server does not let the admin run git, so the code part has to be done in the cPanel Terminal: <code><?= e(PULL_HINT) ?></code>. The button still runs new scripts.</p>
  <?php endif; ?>
  <p class="muted"><?= $pending ? 'Scripts waiting to run: ' . e(implode(', ', array_keys($pending))) : 'No scripts waiting (new ones may arrive with the update).' ?></p>
  <button class="btn" type="submit" onclick="this.disabled=true;this.textContent='Updating…';this.form.submit()">Update site</button>
</form>
<?php admin_foot();
