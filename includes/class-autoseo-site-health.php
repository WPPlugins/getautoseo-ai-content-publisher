<?php
/**
 * Site Health report for AutoSEO's weekly technical check.
 *
 * Answers from inside WordPress the questions an outside scanner could only answer by probing for private files,
 * which looks like an attack to firewalls. The report holds version numbers and yes/no answers only: no file
 * contents, no user names, no settings values.
 *
 * @package AutoSEO
 */

if (!defined('ABSPATH')) {
    exit;
}

class AutoSEO_Site_Health {

    /** Files that must never be downloadable, relative to the WordPress folder. */
    const PRIVATE_FILES = array(
        '.env',
        '.git/HEAD',
        'wp-config.php.bak',
        'wp-config.php~',
        'wp-config.php.old',
        'wp-config.php.save',
        'wp-config.php.orig',
        'wp-config.bak',
        'wp-config.txt',
        'phpinfo.php',
        'info.php',
        'backup.zip',
        'backup.tar.gz',
        'backup.sql',
        'dump.sql',
        'database.sql',
    );

    /** At most this many files are checked over HTTP (only files that exist on disk are). */
    const MAX_LOOPBACKS = 8;

    /** Seconds per loopback request. */
    const LOOPBACK_TIMEOUT = 5;

    /**
     * @return array
     */
    public function report() {
        if (!function_exists('get_plugins')) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }

        return array(
            'plugin_version' => defined('AUTOSEO_VERSION') ? AUTOSEO_VERSION : null,
            'wp_version' => get_bloginfo('version'),
            'php_version' => PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION . '.' . PHP_RELEASE_VERSION,
            'plugins' => $this->active_plugins(),
            'exposed' => $this->exposed_files(),
            'users_public' => $this->users_public(),
            'xmlrpc' => $this->xmlrpc_open(),
        );
    }

    /**
     * Active plugins (also network-activated ones) as folder name => version.
     *
     * @return array
     */
    private function active_plugins() {
        $all = get_plugins();
        $active = (array) get_option('active_plugins', array());
        if (is_multisite()) {
            $active = array_merge($active, array_keys((array) get_site_option('active_sitewide_plugins', array())));
        }
        $out = array();
        foreach (array_unique($active) as $file) {
            if (!isset($all[$file]) || empty($all[$file]['Version'])) {
                continue;
            }
            $slug = strpos($file, '/') !== false ? dirname($file) : basename($file, '.php');
            $out[$slug] = (string) $all[$file]['Version'];
        }

        return $out;
    }

    /**
     * Private files that exist on disk AND that the web server hands out. The second part is asked from this
     * server itself (a loopback request, like WordPress's own Site Health tool makes), and only for files that
     * exist. What a file contains is only compared with a signature here and never sent anywhere.
     *
     * @return array|null addresses relative to the site root; null when this server cannot reach itself
     */
    private function exposed_files() {
        $candidates = array();
        foreach (self::PRIVATE_FILES as $relative) {
            if (@is_file(ABSPATH . $relative)) {
                $candidates[$relative] = site_url('/' . $relative);
            }
        }
        foreach ((array) @glob(ABSPATH . '*.sql') as $sql) {
            if (count($candidates) >= self::MAX_LOOPBACKS * 2) {
                break;
            }
            $relative = basename($sql);
            $candidates[$relative] = site_url('/' . $relative);
        }
        $log = $this->debug_log_path();
        if ($log !== null && @is_file($log)) {
            $content_relative = ltrim(substr($log, strlen(wp_normalize_path(WP_CONTENT_DIR))), '/');
            $candidates['debug.log'] = content_url('/' . $content_relative);
        }
        if ($candidates === array()) {
            return array();
        }

        $exposed = array();
        $reachable = false;
        foreach (array_slice($candidates, 0, self::MAX_LOOPBACKS, true) as $relative => $url) {
            $response = wp_remote_get($url, array(
                'timeout' => self::LOOPBACK_TIMEOUT,
                'redirection' => 0,
                'limit_response_size' => 4096,
                'sslverify' => false,
                'headers' => array('Range' => 'bytes=0-4095'),
            ));
            if (is_wp_error($response)) {
                continue;
            }
            $reachable = true;
            $code = (int) wp_remote_retrieve_response_code($response);
            if ($code !== 200 && $code !== 206) {
                continue;
            }
            if ($this->looks_like($relative, (string) wp_remote_retrieve_body($response))) {
                $exposed[] = '/' . ltrim(wp_make_link_relative($url), '/');
            }
        }

        return $reachable ? $exposed : null;
    }

    /**
     * Whether a served body is really that file and not a "not found" page with status 200.
     */
    private function looks_like($relative, $body) {
        if ($body === '') {
            return false;
        }
        $html = (bool) preg_match('/<html|<body/i', $body);
        if ($relative === '.env') {
            return !$html && preg_match_all('/^[A-Z][A-Z0-9_]{2,}=/m', $body) >= 3;
        }
        if ($relative === '.git/HEAD') {
            return (bool) preg_match('#^(ref: refs/|[0-9a-f]{40}\s*$)#', $body);
        }
        if (strpos($relative, 'wp-config') === 0) {
            return !$html && strpos($body, 'DB_PASSWORD') !== false;
        }
        if ($relative === 'phpinfo.php' || $relative === 'info.php') {
            return strpos($body, 'phpinfo()') !== false || (strpos($body, 'PHP Version') !== false && strpos($body, 'php.ini') !== false);
        }
        if ($relative === 'debug.log') {
            return !$html && (bool) preg_match('/PHP (Warning|Fatal error|Notice|Deprecated|Parse error)/', $body);
        }
        if (substr($relative, -4) === '.sql') {
            return !$html && (bool) preg_match('/CREATE TABLE|INSERT INTO|-- (MySQL|MariaDB) dump|PostgreSQL database dump/i', $body);
        }
        // Archives: binary, so anything that is not an HTML page
        return !$html;
    }

    /**
     * The debug log WordPress writes to, when it is inside wp-content (elsewhere it cannot be downloaded).
     */
    private function debug_log_path() {
        if (!defined('WP_DEBUG_LOG') || !WP_DEBUG_LOG) {
            $default = wp_normalize_path(WP_CONTENT_DIR . '/debug.log');

            return @is_file($default) ? $default : null;
        }
        $path = is_string(WP_DEBUG_LOG) && WP_DEBUG_LOG !== '1' ? wp_normalize_path(WP_DEBUG_LOG) : wp_normalize_path(WP_CONTENT_DIR . '/debug.log');
        $content = wp_normalize_path(WP_CONTENT_DIR);

        return strpos($path, $content . '/') === 0 ? $path : null;
    }

    /**
     * Whether an anonymous visitor gets user names from /wp-json/wp/v2/users. Asked inside WordPress, so the
     * filters security plugins use to hide the list apply.
     *
     * @return bool|null
     */
    private function users_public() {
        if (!function_exists('rest_do_request') || !class_exists('WP_REST_Request')) {
            return null;
        }
        $previous = get_current_user_id();
        wp_set_current_user(0);
        try {
            $auth = apply_filters('rest_authentication_errors', null);
            if (is_wp_error($auth)) {
                return false;
            }
            $request = new WP_REST_Request('GET', '/wp/v2/users');
            $request->set_param('per_page', 1);
            $response = rest_do_request($request);
            if ($response->is_error() || $response->get_status() !== 200) {
                return false;
            }
            $data = $response->get_data();

            return is_array($data) && $data !== array();
        } catch (\Throwable $e) {
            return null;
        } finally {
            wp_set_current_user($previous);
        }
    }

    /**
     * Whether XML-RPC is switched on and the server hands out xmlrpc.php (a plain GET, as any browser would).
     *
     * @return bool|null
     */
    private function xmlrpc_open() {
        if (!apply_filters('xmlrpc_enabled', true) || !@is_file(ABSPATH . 'xmlrpc.php')) {
            return false;
        }
        $response = wp_remote_get(site_url('/xmlrpc.php'), array(
            'timeout' => self::LOOPBACK_TIMEOUT,
            'redirection' => 0,
            'limit_response_size' => 1024,
            'sslverify' => false,
        ));
        if (is_wp_error($response)) {
            return null;
        }

        return strpos((string) wp_remote_retrieve_body($response), 'XML-RPC server accepts POST requests only') !== false;
    }
}
