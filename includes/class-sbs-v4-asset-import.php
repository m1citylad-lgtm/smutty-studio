<?php
if (!defined('ABSPATH')) { exit; }

/**
 * Optional authenticated importer for the exact verified V4 development asset
 * set. No model data or artwork is bundled into a public plugin release.
 * All stored bytes are encrypted, even if the private folder is under the web
 * root. The existing private-storage deny rules must still be verified live.
 */
final class SBS_V4_Asset_Import
{
    private const SET = '20261214-verified-v4';
    private const FILES = array(
        'index.html' => array(9074, 'e9a1fc0e6ee7273492dcacbeaa54f3aeae6e25d47d6a9e237d1c4de872d2ad54'),
        'studio.js' => array(14627, '0a05f7192f1129e3e5b3c5477ce77ddeb9346c1b763fb69fb5100f5e9f9a573b'),
        'artwork/grid.webp' => array(99934, '0f834f553f622f10ef1de45331b42f63bb65bef064a7975f163d07c38cdef2ba'),
        'artwork/SB0005.webp' => array(91402, '79402d3a343e02a701fbc29f04b9bf9a0891ca1019e729c902c6b9ce56fd3ba8'),
        'artwork/SB0011.webp' => array(91336, 'd6f2d5530ab67b0881b8b8875329400f2ae95e27ed1255ac46639992bfdee27d'),
        'templates/g5000_stocky.json' => array(15596166, 'dfd2706bef86303e809b7db5e4a567186e59e943bf4e2314f22ceabe2651ae4a'),
        'templates/g64000_stocky.json' => array(15916136, 'b0ca905c900756a36bd80527ab11e71c9f152a7398f57644d6580d57f137b031'),
        'templates/bc3001_stocky.json' => array(16119523, '0f53a7bd801a1a60e334cea745a94f78fda7b4489cdf2e93bcc33558ef304ad3'),
        'templates/g5000_muscular.json' => array(15429422, 'fb528596ff0ce9b5d1ea2e96c50fe6f472d1c7f4c85546a39be2a91b07a41900'),
        'templates/g64000_muscular.json' => array(16460184, 'af9b9b99d9fe8b52c301f2b66eca79e62dc27062c69dc2fd939d9e25b3239d91'),
        'templates/bc3001_muscular.json' => array(16463866, '08220550201d6a941e7866708e8b9e346179714a5553c0499fc17c4467da361e'),
        'templates/g5000_head_muscular.json' => array(3598545, '88e03a847ae3ad75827a22dfd726a585f3d8d9e1ca4635bc303c553ea044ef27'),
        'templates/g5000_head_fuller.json' => array(3839259, 'f837d45c8b63ed43705d9be08676a5a1f37bfa93f88e80ad87076071e14df0c1'),
        'templates/g5000_head_rugby.json' => array(3604507, '7ee33fe22b31da159f4e5634a1356b82e1f6661ac484692c5637e69af75cdb44'),
        'templates/candidate_black-athletic.json' => array(14739173, '309ff36f4d13be80b3cdd555dbc396c9be1ecb20d4c0130511b7c739f56f3df4'),
        'templates/candidate_mature-bear.json' => array(14651026, '9907ae7457277ae9d0d6e5398ec384c8865985d83f4dc3e593a31c77a6ed1be9'),
        'templates/candidate_mixed-rugby.json' => array(14141378, '9b11ba8ae51eb6c5a2fa950d7d98c3d043da11fe3920207efa51e56c2aa5e2fe'),
    );

    public static function expected() { return self::FILES; }

    private static function key()
    {
        // Key derived from existing WordPress secrets, not from a new password.
        // Changing salts makes old encrypted data unreadable; re-import the
        // verified Drive originals after a salt change.
        return hash_hkdf('sha256', wp_salt('auth') . "\0" . wp_salt('secure_auth'), 32, 'sbs-v4-assets-at-rest-v1');
    }

    public static function valid($name, $bytes)
    {
        return is_string($name) && is_string($bytes) && isset(self::FILES[$name])
            && strlen($bytes) === self::FILES[$name][0]
            && hash_equals(self::FILES[$name][1], hash('sha256', $bytes));
    }

    private static function encrypt($name, $bytes)
    {
        if (!function_exists('openssl_encrypt')) { return false; }
        $nonce = random_bytes(12);
        $tag = '';
        $cipher = openssl_encrypt($bytes, 'aes-256-gcm', self::key(), OPENSSL_RAW_DATA, $nonce, $tag, self::SET . ':' . $name, 16);
        return is_string($cipher) && strlen($tag) === 16 ? 'SBV4' . $nonce . $tag . $cipher : false;
    }

    private static function decrypt($name, $blob)
    {
        if (!is_string($blob) || strlen($blob) < 32 || substr($blob, 0, 4) !== 'SBV4' || !function_exists('openssl_decrypt')) { return false; }
        return openssl_decrypt(substr($blob, 32), 'aes-256-gcm', self::key(), OPENSSL_RAW_DATA,
            substr($blob, 4, 12), substr($blob, 16, 16), self::SET . ':' . $name);
    }

    public static function seal($name, $bytes)
    {
        return self::valid($name, $bytes) ? self::encrypt($name, $bytes) : false;
    }

    public static function unseal($name, $blob)
    {
        if (!is_string($name) || !isset(self::FILES[$name]) || !is_string($blob)
            || strlen($blob) !== self::FILES[$name][0] + 32) { return false; }
        $bytes = self::decrypt($name, $blob);
        return self::valid($name, $bytes) ? $bytes : false;
    }

    // Deterministic filenames, no path from the request is used directly.
    private static function directory($create = false)
    {
        if ($create && !SBS_Storage::ensure_directories()) { return false; }
        $base = realpath(SBS_Storage::base_dir());
        if (!$base || !is_dir($base)) { return false; }
        $path = $base . '/v4-encrypted-' . self::SET;
        if ($create && !is_dir($path) && !@mkdir($path, 0700)) { return false; }
        if (is_link($path)) { return false; }
        $real = realpath($path);
        return $real && $real === $path && is_dir($real) && is_readable($real) ? $real : false;
    }

    private static function path($name, $create = false)
    {
        if (!is_string($name) || !isset(self::FILES[$name])) { return false; }
        $dir = self::directory($create);
        if (!$dir) { return false; }
        $path = $dir . '/' . hash('sha256', $name) . '.bin';
        return is_link($path) || (file_exists($path) && !is_file($path)) ? false : $path;
    }

    public static function read($name)
    {
        $path = self::path($name);
        if (!$path || !is_file($path) || filesize($path) !== self::FILES[$name][0] + 32) { return false; }
        $blob = file_get_contents($path);
        return self::unseal($name, $blob);
    }

    // Reads only the expected file sizes. No archive extraction and no arbitrary
    // executable uploads. A failed write never replaces an existing good file.
    public static function store($name, $bytes)
    {
        if (!self::valid($name, $bytes)) { return false; }
        $path = self::path($name, true);
        if (!$path) { return false; }
        if (self::read($name) !== false) { return true; }
        $blob = self::seal($name, $bytes);
        if ($blob === false) { return false; }
        $free = @disk_free_space(dirname($path));
        if ($free !== false && $free < strlen($blob) + 20 * 1024 * 1024) { return false; }
        $temp = dirname($path) . '/stage-' . bin2hex(random_bytes(16)) . '.bin';
        $fp = @fopen($temp, 'xb');
        if (!$fp) { return false; }
        @chmod($temp, 0600);
        $written = fwrite($fp, $blob);
        fclose($fp);
        if ($written !== strlen($blob) || !@rename($temp, $path)) { @unlink($temp); return false; }
        unset($blob);
        clearstatcache(true, $path);
        return self::read($name) !== false;
    }

    public static function inventory($verify = false)
    {
        $files = array();
        foreach (self::FILES as $name => $details) {
            $path = self::path($name);
            $present = $path && is_file($path) && filesize($path) === $details[0] + 32;
            $files[$name] = array('bytes' => $details[0], 'present' => (bool) $present,
                'verified' => $verify ? ($present && self::read($name) !== false) : null);
        }
        return $files;
    }

    public static function complete()
    {
        foreach (self::inventory(false) as $file) {
            if (!$file['present']) { return false; }
        }
        return true;
    }

    private static function activation_marker()
    {
        return self::SET . ':' . hash_hmac('sha256', 'sbs-v4-verified-activation', self::key());
    }

    public static function active()
    {
        return get_option('sbs_v4_verified_asset_set', '') === self::activation_marker() && self::complete();
    }

    public static function activate()
    {
        foreach (self::inventory(true) as $file) {
            if (!$file['verified']) {
                return new WP_Error('v4_incomplete', 'Every asset must pass verification before activation.', array('status' => 409));
            }
        }
        update_option('sbs_v4_verified_asset_set', self::activation_marker(), false);
        return rest_ensure_response(array('active' => self::active()));
    }

    public static function register()
    {
        // Existing update privilege includes the same-origin request check.
        register_rest_route('smutty-bear/v1', '/mockups-v4/import-status', array(
            'methods' => 'GET', 'callback' => array(__CLASS__, 'status'),
            'permission_callback' => array('SBS_REST', 'update_permission')));
        register_rest_route('smutty-bear/v1', '/mockups-v4/activate', array(
            'methods' => 'POST', 'callback' => array(__CLASS__, 'activate'),
            'permission_callback' => array('SBS_REST', 'update_permission')));
        register_rest_route('smutty-bear/v1', '/mockups-v4/import-file', array(
            'methods' => 'POST', 'callback' => array(__CLASS__, 'upload'),
            'permission_callback' => array('SBS_REST', 'update_permission')));
    }

    public static function status()
    {
        $files = self::inventory(true);
        $verified = true;
        foreach ($files as $file) { if (!$file['verified']) { $verified = false; break; } }
        return rest_ensure_response(array('set' => self::SET, 'files' => $files, 'active' => $verified && self::active()));
    }

    public static function upload($request)
    {
        $name = $request->get_param('asset_name');
        $files = $request->get_file_params();
        $tmp = $files['file']['tmp_name'] ?? '';
        if (!is_string($name) || !isset(self::FILES[$name]) || !is_string($tmp)
            || !is_uploaded_file($tmp) || filesize($tmp) !== self::FILES[$name][0]) {
            return new WP_Error('v4_invalid_upload', 'Choose the exact verified V4 asset file.', array('status' => 400));
        }
        $bytes = file_get_contents($tmp);
        if (!self::valid($name, $bytes)) {
            return new WP_Error('v4_hash_mismatch', 'The file does not match the verified V4 package.', array('status' => 400));
        }
        if (!self::store($name, $bytes)) {
            return new WP_Error('v4_storage_failed', 'The private encrypted file could not be saved. Check storage and retry.', array('status' => 503));
        }
        return rest_ensure_response(array('asset_name' => $name, 'verified' => true, 'complete' => self::complete()));
    }
}
