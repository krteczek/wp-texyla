<?php

/**
 * Minimální náhrady WordPress API pro statickou analýzu.
 * Nejsou součástí produkčního balíčku a za běhu se nenačítají.
 */

class WP_Post
{
    public int $ID = 0;

    public int $post_author = 0;

    public string $post_type = 'post';

    public string $post_status = 'publish';
}

/**
 * @param callable $callback
 */
function add_action(string $hook_name, $callback, int $priority = 10, int $accepted_args = 1): void
{
}

/**
 * @param callable $callback
 */
function add_filter(string $hook_name, $callback, int $priority = 10, int $accepted_args = 1): void
{
}

function apply_filters(string $hook_name, mixed $value, mixed ...$args): mixed
{
    return $value;
}

function get_post(int $post_id): ?WP_Post
{
    return null;
}

function current_user_can(string $capability, mixed ...$args): bool
{
    return false;
}

function is_admin(): bool
{
    return false;
}

function get_current_user_id(): int
{
    return 0;
}

function wp_create_nonce(string $action): string
{
    return '';
}

function wp_verify_nonce(string $nonce, string $action): bool
{
    return false;
}

function admin_url(string $path = ''): string
{
    return $path;
}

function plugins_url(string $path = '', string $plugin = ''): string
{
    return $path;
}

function plugin_dir_path(string $file): string
{
    return dirname($file) . '/';
}

/**
 * @param list<string> $deps
 */
function wp_enqueue_script(
    string $handle,
    string $src,
    array $deps = [],
    string|false|null $version = false,
    bool $in_footer = false,
): void {
}

function get_user_locale(): string
{
    return 'cs_CZ';
}

function esc_html__(string $text, string $domain = 'default'): string
{
    return $text;
}

function esc_html(string $text): string
{
    return $text;
}


function comments_open(WP_Post $post): bool
{
    return false;
}

function is_singular(): bool
{
    return false;
}

function is_user_logged_in(): bool
{
    return false;
}

function get_option(string $option): mixed
{
    return false;
}

function get_transient(string $key): mixed
{
    return false;
}

function set_transient(string $key, mixed $value, int $expiration = 0): bool
{
    return true;
}

function wp_register_style(string $handle, string|false $src, array $deps = [], string|false|null $ver = false): bool
{
    return true;
}

function wp_enqueue_style(string $handle): void
{
}

function wp_add_inline_style(string $handle, string $data): bool
{
    return true;
}
