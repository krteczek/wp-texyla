<?php

declare(strict_types=1);

/**
 * Bootstrap integračních testů.
 *
 * Spouští se proti reálnému WordPressu přes proměnnou WP_LOAD_PATH.
 * Pluginy wp-texy i wp-texyla musí být aktivované.
 */

$wpLoad = getenv('WP_LOAD_PATH');
$required = getenv('WP_TEXYLA_REQUIRE_INTEGRATION') === '1';

if (!is_string($wpLoad) || $wpLoad === '' || !is_file($wpLoad)) {
    if ($required) {
        throw new RuntimeException('WP_LOAD_PATH is missing or does not point to wp-load.php.');
    }

    define('WP_TEXYLA_INTEGRATION_AVAILABLE', false);

    return;
}

if (!defined('WP_USE_THEMES')) {
    define('WP_USE_THEMES', false);
}

require_once $wpLoad;

if (!function_exists('wp_texy_policy') || !class_exists(\WpTexyla\WpTexyla::class)) {
    if ($required) {
        throw new RuntimeException('WP Texy! and WP Texyla must be active in the WP_LOAD_PATH installation.');
    }

    define('WP_TEXYLA_INTEGRATION_AVAILABLE', false);

    return;
}

define('WP_TEXYLA_INTEGRATION_AVAILABLE', true);
