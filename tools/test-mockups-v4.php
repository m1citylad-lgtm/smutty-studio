<?php
// Standalone checks of the V4 route's filename and storage boundaries.
// Actual WordPress session, HTTP and browser tests must also run on staging.
$root = sys_get_temp_dir() . '/sbs-v4-' . bin2hex(random_bytes(8));
mkdir($root . '/public/wp', 0700, true);
mkdir($root . '/private/templates', 0700, true);
mkdir($root . '/public/wp/mockups-v4', 0700, true);
file_put_contents($root . '/private/index.html', 'private');
file_put_contents($root . '/private/templates/g5000_stocky.json', '{}');
file_put_contents($root . '/public/wp/mockups-v4/index.html', 'public');
define('ABSPATH', $root . '/public/wp/');
$_SERVER['DOCUMENT_ROOT'] = $root . '/public';
class SBS_Storage {
    public static $dir;
    public static function base_dir() { return self::$dir; }
}
function wp_normalize_path($p) { return str_replace(chr(92), '/', $p); }
require dirname(__DIR__) . '/includes/class-sbs-mockups-v4.php';
function check($condition, $message) {
    if (!$condition) { throw new RuntimeException($message); }
}
function remove_tree($path) {
    if (is_link($path) || is_file($path)) { unlink($path); return; }
    foreach (array_diff(scandir($path), array('.', '..')) as $name) { remove_tree($path . '/' . $name); }
    rmdir($path);
}
try {
    SBS_Storage::$dir = $root . '/public/wp';
    check(SBS_Mockups_V4::directory() === false, 'reject web-root storage');
    define('SBS_V4_DATA_DIR', $root . '/private');
    check(SBS_Mockups_V4::directory() === $root . '/private', 'allow external private storage');
    check(SBS_Mockups_V4::file('index.html') === $root . '/private/index.html', 'index resolution');
    check(SBS_Mockups_V4::file('templates/g5000_stocky.json') === $root . '/private/templates/g5000_stocky.json', 'template resolution');
    foreach (array('../index.html', 'templates/../index.html', 'manifest.json', 'templates/unknown.json', array('index.html'), 'studio.php') as $bad) {
        check(SBS_Mockups_V4::file($bad) === false, 'reject non-allowlisted input');
    }
    if (function_exists('symlink') && @symlink($root . '/public/wp/mockups-v4/index.html', $root . '/private/studio.js')) {
        check(SBS_Mockups_V4::file('studio.js') === false, 'reject symlink escape');
    }
    echo "V4 storage and allowlist checks passed.\n";
} finally {
    remove_tree($root);
}
