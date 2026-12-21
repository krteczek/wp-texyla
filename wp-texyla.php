<?php
/**
 * Plugin Name:       WP Texyla
 * Description:       Texyla editor for WP Texy!: toolbar and AJAX preview for Texy! content in WordPress.
 * Version:           0.1.0
 * Requires at least: 7.0
 * Requires PHP:      8.4
 * Requires Plugins:  wp-texy
 * Author:            Petr Vaněk
 * License:           GPL-2.0-or-later
 * Text Domain:       wp-texyla
 * Domain Path:       /languages
 */

declare(strict_types=1);

defined('ABSPATH') || exit;

define('WP_TEXYLA_VERSION', '0.1.0');
define('WP_TEXYLA_FILE', __FILE__);
define('WP_TEXYLA_DIR', plugin_dir_path(__FILE__));

spl_autoload_register(static function (string $class): void {
    $prefixes = [
        'WpTexyla\\' => WP_TEXYLA_DIR . 'includes/',
        'Texyla\\' => WP_TEXYLA_DIR . 'texyla/PHP/',
    ];

    foreach ($prefixes as $prefix => $directory) {
        if (!str_starts_with($class, $prefix)) {
            continue;
        }

        $relative = substr($class, strlen($prefix));

        // Jen platné segmenty názvu třídy; řetězec s .. nebo / odjinud
        // nesmí autoloader přimět includovat soubor mimo plugin.
        if (preg_match('/^[A-Za-z_][A-Za-z0-9_]*(\\\\[A-Za-z_][A-Za-z0-9_]*)*$/', $relative) !== 1) {
            return;
        }

        $path = $directory . str_replace('\\', '/', $relative) . '.php';

        if (is_file($path)) {
            require_once $path;
        }

        return;
    }
});

require_once WP_TEXYLA_DIR . 'texyla/PHP/functions.php';

add_action('plugins_loaded', static function (): void {
    WpTexyla\WpTexyla::boot();
});
