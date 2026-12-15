<?php
if (!defined('ABSPATH')) { exit; }

/**
 * Read-only V4 workspace. Uses the existing SBS session; never publishes private
 * model data in the plugin ZIP or adds credentials of its own.
 */
final class SBS_Mockups_V4
{
    private const TEMPLATES = array(
        'g5000_stocky', 'g64000_stocky', 'bc3001_stocky',
        'g5000_muscular', 'g64000_muscular', 'bc3001_muscular',
        'g5000_head_muscular', 'g5000_head_fuller', 'g5000_head_rugby',
        'candidate_black-athletic', 'candidate_mature-bear', 'candidate_mixed-rugby'
    );

    public static function boot()
    {
        add_action('template_redirect', array(__CLASS__, 'serve'), 0);
        add_action('rest_api_init', array('SBS_V4_Asset_Import', 'register'));
        add_action('rest_api_init', array(__CLASS__, 'register_export'));
    }

    public static function register_export()
    {
        register_rest_route(SBS_REST::NS, '/mockups-v4/drive-check', array(
            'methods' => 'GET',
            'callback' => array('SBS_Google_Drive', 'v4_connection_check'),
            'permission_callback' => array('SBS_REST', 'update_permission'),
        ));
        register_rest_route(SBS_REST::NS, '/mockups-v4/drive-intake', array(
            'methods' => 'POST',
            'callback' => array('SBS_Google_Drive', 'v4_set_intake'),
            'permission_callback' => array('SBS_REST', 'update_permission'),
        ));
        register_rest_route(SBS_REST::NS, '/mockups-v4/drive', array(
            'methods' => 'POST',
            'callback' => array(__CLASS__, 'export_drive'),
            'permission_callback' => array('SBS_REST', 'permission'),
        ));
    }

    public static function export_drive($request)
    {
        $files = $request->get_file_params();
        if (empty($files['preview']['tmp_name']) || !is_uploaded_file($files['preview']['tmp_name'])) {
            return new WP_Error('mockup_missing_file', 'Choose a rendered mock-up first.', array('status' => 400));
        }
        $f = $files['preview'];
        if (!empty($f['error']) || empty($f['size']) || $f['size'] > 20 * 1024 * 1024) {
            return new WP_Error('mockup_file_size', 'The PNG could not be uploaded or exceeds 20 MB.', array('status' => 400));
        }
        $info = @getimagesize($f['tmp_name']);
        if (!$info || ($info['mime'] ?? '') !== 'image/png' || $info[0] * $info[1] > 40000000) {
            return new WP_Error('mockup_invalid_png', 'The exported file is not a supported PNG.', array('status' => 400));
        }
        $name = sanitize_file_name((string) $request->get_param('name'));
        if (!$name || strtolower(substr($name, -4)) !== '.png') { $name = 'Smutty-Bear-mockup.png'; }
        return SBS_Google_Drive::save_v4_preview($f['tmp_name'], $name);
    }

    // A separately configured data directory is only needed if the existing
    // private directory is inside the web root. No additional sign-in.
    public static function directory()
    {
        $path = defined('SBS_V4_DATA_DIR') ? SBS_V4_DATA_DIR : SBS_Storage::base_dir() . '/mockups-v4';
        $dir = realpath($path);
        if ($dir === false || !is_dir($dir) || !is_readable($dir)) { return false; }
        $docroot = isset($_SERVER['DOCUMENT_ROOT']) ? realpath($_SERVER['DOCUMENT_ROOT']) : false;
        $wp = realpath(ABSPATH);
        // Fail closed if the web server's document root cannot be established.
        if (!$docroot || !$wp) { return false; }
        $normalized = rtrim(wp_normalize_path($dir), '/');
        foreach (array($docroot, $wp) as $root) {
            $root = rtrim(wp_normalize_path($root), '/');
            if ($normalized === $root || strpos($normalized . '/', $root . '/') === 0) { return false; }
        }
        return $normalized;
    }

    public static function mime($name)
    {
        if (!is_string($name)) { return false; }
        $fixed = array(
            'index.html' => 'text/html; charset=UTF-8',
            'studio.js' => 'application/javascript; charset=UTF-8',
            'artwork/grid.webp' => 'image/webp',
            'artwork/SB0005.webp' => 'image/webp',
            'artwork/SB0011.webp' => 'image/webp',
        );
        if (isset($fixed[$name])) { return $fixed[$name]; }
        foreach (self::TEMPLATES as $key) {
            if ($name === 'templates/' . $key . '.json') { return 'application/json; charset=UTF-8'; }
        }
        return false;
    }

    public static function file($name)
    {
        if (!self::mime($name)) { return false; }
        $dir = self::directory();
        if (!$dir) { return false; }
        $file = realpath($dir . '/' . $name);
        if (!$file || !is_file($file) || !is_readable($file)) { return false; }
        $file = wp_normalize_path($file);
        return strpos($file, $dir . '/') === 0 ? $file : false;
    }

    public static function serve()
    {
        if (!get_query_var('sbs_studio') || !array_key_exists('sbs_v4', $_GET)) { return; }
        nocache_headers();
        header('Cache-Control: private, no-store, max-age=0', true);
        header('X-Content-Type-Options: nosniff', true);
        header('X-Robots-Tag: noindex, nofollow, noarchive', true);
        header('Referrer-Policy: same-origin', true);
        header('X-Frame-Options: SAMEORIGIN', true);
        header("Content-Security-Policy: default-src 'none'; script-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self' data: blob:; connect-src 'self'; font-src 'self' data:; frame-ancestors 'self'; base-uri 'none'; object-src 'none'; form-action 'none'", true);
        if (!SBS_Auth::is_authenticated()) {
            status_header(401);
            header('Content-Type: text/plain; charset=UTF-8');
            echo 'Sign in to Smutty Studio again.';
            exit;
        }
        $method = isset($_SERVER['REQUEST_METHOD']) ? $_SERVER['REQUEST_METHOD'] : '';
        if ($method !== 'GET' && $method !== 'HEAD') {
            status_header(405);
            header('Allow: GET, HEAD');
            exit;
        }
        $name = is_string($_GET['sbs_v4']) ? wp_unslash($_GET['sbs_v4']) : false;
        $mime = self::mime($name);
        $encrypted = class_exists('SBS_V4_Asset_Import') && SBS_V4_Asset_Import::active();
        $bytes = $encrypted && $mime ? SBS_V4_Asset_Import::read($name) : false;
        $file = !$encrypted && $mime ? self::file($name) : false;
        if (!$mime || ($encrypted ? $bytes === false : !$file)) {
            status_header(404);
            header('Content-Type: text/plain; charset=UTF-8');
            echo 'V4 preview asset unavailable.';
            exit;
        }
        header('Content-Type: ' . $mime, true);
        if ($method === 'GET') {
            if ($encrypted) { echo $bytes; } else { readfile($file); }
        }
        exit;
    }

    public static function render()
    {
        echo '<section class="sbs-panel sbs-tools" data-panel="mockups" id="sbs-mockups-v4" aria-label="Mock-ups">';
        if (SBS_Auth::is_authenticated()) {
            $ready = (class_exists('SBS_V4_Asset_Import') && SBS_V4_Asset_Import::active()) || (self::file('index.html') && self::file('studio.js'));
            if ($ready) {
                $url = add_query_arg('sbs_v4', 'index.html', home_url('/' . SBS_Plugin::studio_slug() . '/'));
                echo '<iframe title="Smutty Bear layered mock-up studio" loading="lazy" src="' . esc_url($url) . '" style="display:block;width:100%;height:calc(100dvh - 140px);min-height:760px;border:0;" referrerpolicy="same-origin"></iframe>';
                echo '<div id="sbs-v4-drive-export" data-endpoint="' . esc_url(rest_url(SBS_REST::NS . '/mockups-v4/drive')) . '"><label for="sbs-v4-design-name">Artwork name or code</label> <input id="sbs-v4-design-name" type="text" maxlength="80" placeholder="For example, SB0005"> <button type="button" class="sbs-button" id="sbs-v4-download-button">Download mock-up to this device</button> <button type="button" class="sbs-button" id="sbs-v4-drive-button">Send mock-up to Google Drive intake</button><p id="sbs-v4-drive-status" role="status" aria-live="polite"></p></div>';
                if (SBS_Auth::is_update_authenticated()) {
                    echo '<details class="sbs-card"><summary>Google Drive setup and connection check</summary><div id="sbs-v4-drive-setup" data-check="' . esc_url(rest_url(SBS_REST::NS . '/mockups-v4/drive-check')) . '" data-intake="' . esc_url(rest_url(SBS_REST::NS . '/mockups-v4/drive-intake')) . '"><p>Uses the existing Finishing Google connection. No additional account or password is needed.</p><label for="sbs-v4-intake-id">Approved intake folder ID</label> <input id="sbs-v4-intake-id" type="text" maxlength="200" value="' . esc_attr((string) get_option('sbs_v4_intake_folder', '')) . '"><button type="button" class="sbs-button" id="sbs-v4-intake-save">Save intake folder</button> <button type="button" class="sbs-button" id="sbs-v4-drive-check">Check existing connection</button><p id="sbs-v4-setup-status" role="status" aria-live="polite"></p></div></details>';
                }
                echo '<script defer src="' . esc_url(SBS_PLUGIN_URL . 'assets/js/mockups-v4-drive.js?ver=' . SBS_VERSION) . '"></script>';
            } else {
                echo '<p role="status">The V4 mock-up workspace is awaiting its protected asset installation. Other Studio workspaces are unchanged.</p>';
            }
            if (class_exists('SBS_V4_Asset_Import') && SBS_Auth::is_update_authenticated()) {
                    echo '<details class="sbs-card"' . ($ready ? '' : ' open') . '><summary>Install or repair verified V4 assets</summary><div id="sbs-v4-import"><p>Extract the private backup package first. Select the supplied index, script, artwork and template files (individual files or several at once). Existing verified files can be skipped. Only the exact package is accepted.</p>';
                    echo '<label for="sbs-v4-files">Choose verified files</label> <input id="sbs-v4-files" type="file" multiple accept=".html,.js,.webp,.json">';
                    echo '<button type="button" class="sbs-button primary" id="sbs-v4-upload">Verify and import selected files</button> <button type="button" class="sbs-button" id="sbs-v4-refresh">Refresh verification</button> <button type="button" class="sbs-button" id="sbs-v4-activate" disabled>Activate complete verified set</button>';
                    echo '<p id="sbs-v4-import-status" role="status" aria-live="polite">Checking private assets.</p></div></details>';
                    echo '<script defer src="' . esc_url(SBS_PLUGIN_URL . 'assets/js/mockups-v4-import.js?ver=' . SBS_VERSION) . '"></script>';
            } elseif (!$ready) {
                echo '<p>Unlock software updates in Settings, then reload Studio and open Mock-ups to install the verified private assets.</p>';
            }
        }
        echo '</section>';
    }
}
