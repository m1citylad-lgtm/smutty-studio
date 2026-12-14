<?php
// Runs without WordPress. Optional extracted verified payload directory is
// required for full real-package tests; private assets never enter public CI.
$base = sys_get_temp_dir() . '/sbs-v4-import-' . bin2hex(random_bytes(10));
mkdir($base, 0700, true);
define('ABSPATH', $base . '/wp/');
$GLOBALS['test_salt'] = 'isolated-test-only-secret';
$GLOBALS['test_options'] = array();
function wp_salt($scheme) { return $GLOBALS['test_salt'] . ':' . $scheme; }
function get_option($key, $default = false) { return $GLOBALS['test_options'][$key] ?? $default; }
function update_option($key, $value, $autoload = null) { $GLOBALS['test_options'][$key] = $value; }
function rest_ensure_response($value) { return $value; }
class WP_Error { public $code; public function __construct($code, $message, $details) { $this->code = $code; } }
class SBS_Storage {
    public static $base;
    public static function base_dir() { return self::$base; }
    public static function ensure_directories() { return is_dir(self::$base); }
}
SBS_Storage::$base = $base;
require dirname(__DIR__) . '/includes/class-sbs-v4-asset-import.php';
function check($condition, $message) { if (!$condition) { throw new RuntimeException($message); } }
function rm_tree($p) {
    if (is_link($p) || is_file($p)) { unlink($p); return; }
    foreach (array_diff(scandir($p), array('.', '..')) as $n) { rm_tree($p . '/' . $n); }
    rmdir($p);
}
try {
    $files = SBS_V4_Asset_Import::expected();
    check(count($files) === 17, 'exact asset count');
    check(array_sum(array_column($files, 0)) === 150865558, 'exact asset bytes');
    foreach ($files as $name => $spec) {
        check(preg_match('/^[a-f0-9]{64}$/', $spec[1]) === 1, 'valid pinned hash');
        check(!SBS_V4_Asset_Import::store($name, 'corrupted'), 'reject wrong data');
    }
    check(!SBS_V4_Asset_Import::store('../index.php', '<?php exit;'), 'reject arbitrary executable file');
    check(!SBS_V4_Asset_Import::active(), 'missing payload cannot activate');
    check(SBS_V4_Asset_Import::activate() instanceof WP_Error, 'incomplete activation rejected');
    $encrypt = new ReflectionMethod('SBS_V4_Asset_Import', 'encrypt');
    $decrypt = new ReflectionMethod('SBS_V4_Asset_Import', 'decrypt');
    $encrypt->setAccessible(true); $decrypt->setAccessible(true);
    $plain = random_bytes(256);
    $blob = $encrypt->invoke(null, 'fixture', $plain);
    $blob2 = $encrypt->invoke(null, 'fixture', $plain);
    check($blob !== $blob2, 'fresh nonce for every encryption');
    check($decrypt->invoke(null, 'fixture', $blob) === $plain, 'encryption round trip');
    check($decrypt->invoke(null, 'other-fixture', $blob) === false, 'reject swapped file identity');
    $bad = $blob; $bad[50] = chr(ord($bad[50]) ^ 1);
    check($decrypt->invoke(null, 'fixture', $bad) === false, 'reject altered ciphertext');
    $GLOBALS['test_salt'] = 'changed-test-secret';
    check($decrypt->invoke(null, 'fixture', $blob) === false, 'reject wrong storage key');
    $GLOBALS['test_salt'] = 'isolated-test-only-secret';
    if (!empty($argv[1])) {
        foreach ($files as $name => $details) {
            $bytes = file_get_contents(rtrim($argv[1], '/') . '/' . $name);
            check(SBS_V4_Asset_Import::store($name, $bytes), 'store ' . $name);
            check(SBS_V4_Asset_Import::read($name) === $bytes, 'exact round trip ' . $name);
            unset($bytes);
        }
        check(!SBS_V4_Asset_Import::active(), 'installation does not activate implicitly');
        check(SBS_V4_Asset_Import::activate() === array('active' => true), 'complete verified activation');
        $GLOBALS['test_salt'] = 'new-test-secret';
        check(!SBS_V4_Asset_Import::active(), 'key change invalidates activation');
        check(SBS_V4_Asset_Import::read('index.html') === false, 'old encrypted bytes denied under new key');
        $GLOBALS['test_salt'] = 'isolated-test-only-secret';
        check(SBS_V4_Asset_Import::active(), 'restored original key restores verified activation');
        echo "Real private package round trip passed for all 17 assets.\n";
    } else {
        echo "Private payload not available in public CI; real-package round trip is a separate gate.\n";
    }
    echo "V4 importer allowlist, incomplete activation, encryption, tamper and key-change checks passed.\n";
} finally { rm_tree($base); }
