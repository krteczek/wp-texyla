<?php

declare(strict_types=1);

/**
 * Bootstrap jednotkových testů.
 *
 * Testy běží bez WordPressu. Náhrady WP API a veřejného API wp-texy
 * jsou záměrně minimální a řídí se přes WpTexylaStubs.
 */

if (!defined('ABSPATH')) {
    define('ABSPATH', dirname(__DIR__) . '/');
}

if (!defined('WP_TEXYLA_VERSION')) {
    define('WP_TEXYLA_VERSION', '0.1.3');
}

if (!defined('WP_TEXYLA_FILE')) {
    define('WP_TEXYLA_FILE', dirname(__DIR__) . '/wp-texyla.php');
}

if (!defined('WP_TEXYLA_DIR')) {
    define('WP_TEXYLA_DIR', dirname(__DIR__) . '/');
}

if (!defined('WP_TEXY_API_VERSION')) {
    define('WP_TEXY_API_VERSION', 1);
}

require __DIR__ . '/FakePolicy.php';
require dirname(__DIR__) . '/vendor/autoload.php';

if (!class_exists('WP_Post')) {
    class WP_Post
    {
        public int $ID = 0;

        public int $post_author = 0;

        public string $post_type = 'post';

        public string $post_status = 'publish';
    }
}

final class WpTexylaStubs
{
    /** @var array<string, mixed> */
    public static array $config = [];

    /** @var array<string, \WpTexy\Policy> */
    public static array $policies = [];

    /** @var array<string, list<callable>> */
    public static array $filters = [];

    /** @var list<string> */
    public static array $enqueuedScripts = [];

    /** @var list<string> */
    public static array $inlineStyles = [];

    public static int $currentUserId = 2;

    public static bool $isAdmin = true;

    public static bool $canEditPost = true;

    public static bool $commentsOpen = true;

    public static bool $isSingular = true;

    public static bool $loggedIn = true;

    public static bool $commentRegistration = false;

    /** @var array<string, mixed> */
    public static array $transients = [];

    public static function reset(): void
    {
        self::$config = [
            'api_version' => 1,
            'profile_id' => 'author',
            'policy_version' => 3,
            'is_texy' => true,
            'allowed_syntax' => [],
            'locale' => 'cs_CZ',
            'render_config' => [
                'heading_top' => 2,
                'typography' => true,
                'hyphenation' => true,
            ],
            'post_types' => ['post'],
            'comments' => true,
            'guest_source_limit' => 16384,
        ];
        self::$policies = [
            'post' => new \WpTexy\Policy(
                'trusted',
                ['phrase/strong' => true, 'phrase/em' => true],
                true,
                true,
                true,
                '~https?:|mailto:|ftp:~A',
                '~https?:~A',
                3,
                false,
            ),
            'author' => new \WpTexy\Policy(
                'author',
                ['phrase/strong' => true],
                ['strong' => true],
                false,
                false,
                '~https?:|mailto:~A',
                '~https?:~A',
                3,
                true,
            ),
        ];
        self::$filters = [];
        self::$enqueuedScripts = [];
        self::$inlineStyles = [];
        self::$currentUserId = 2;
        self::$isAdmin = true;
        self::$canEditPost = true;
        self::$commentsOpen = true;
        self::$isSingular = true;
        self::$loggedIn = true;
        self::$commentRegistration = false;
        self::$transients = [];
        $GLOBALS['pagenow'] = 'post.php';
    }
}

WpTexylaStubs::reset();

function add_action(string $hook_name, mixed $callback, int $priority = 10, int $accepted_args = 1): void
{
}

function add_filter(string $hook_name, mixed $callback, int $priority = 10, int $accepted_args = 1): void
{
    WpTexylaStubs::$filters[$hook_name][] = $callback;
}

function apply_filters(string $hook_name, mixed $value, mixed ...$args): mixed
{
    foreach (WpTexylaStubs::$filters[$hook_name] ?? [] as $callback) {
        $value = $callback($value, ...$args);
    }

    return $value;
}

function get_post(int $post_id): ?WP_Post
{
    $post = $GLOBALS['post'] ?? null;

    return $post instanceof WP_Post && $post->ID === $post_id ? $post : null;
}

function current_user_can(string $capability, mixed ...$args): bool
{
    return WpTexylaStubs::$canEditPost;
}

function is_admin(): bool
{
    return WpTexylaStubs::$isAdmin;
}

function get_current_user_id(): int
{
    return WpTexylaStubs::$currentUserId;
}

function wp_create_nonce(string $action): string
{
    return 'nonce-' . $action;
}

function wp_verify_nonce(string $nonce, string $action): bool
{
    return $nonce === 'nonce-' . $action;
}

function admin_url(string $path = ''): string
{
    return 'https://example.test/wp-admin/' . ltrim($path, '/');
}

function plugins_url(string $path = '', string $plugin = ''): string
{
    return 'https://example.test/wp-content/plugins/wp-texyla/' . ltrim($path, '/');
}

function plugin_dir_path(string $file): string
{
    return dirname($file) . '/';
}

function wp_enqueue_script(
    string $handle,
    string $src,
    array $deps = [],
    string|false|null $version = false,
    bool $in_footer = false,
): void {
    WpTexylaStubs::$enqueuedScripts[] = $handle;
}

function get_user_locale(): string
{
    return 'cs_CZ';
}

/**
 * @param array<string, mixed> $context
 * @return array<string, mixed>
 */
function wp_texy_config(array $context = []): array
{
    return WpTexylaStubs::$config;
}

/**
 * @param array<string, mixed> $context
 */
function wp_texy_policy(array $context = []): \WpTexy\Policy
{
    return isset($context['post_id'])
        ? WpTexylaStubs::$policies['post']
        : WpTexylaStubs::$policies['author'];
}

function wp_texy_effective_policy(int $post_id, int $saver_id): \WpTexy\Policy
{
    return WpTexylaStubs::$policies['post']
        ->intersect(WpTexylaStubs::$policies['author']);
}


function comments_open(WP_Post $post): bool
{
    return WpTexylaStubs::$commentsOpen;
}

function is_singular(): bool
{
    return WpTexylaStubs::$isSingular;
}

function is_user_logged_in(): bool
{
    return WpTexylaStubs::$loggedIn;
}

function get_option(string $option): mixed
{
    return $option === 'comment_registration'
        ? WpTexylaStubs::$commentRegistration
        : false;
}

function get_transient(string $key): mixed
{
    return WpTexylaStubs::$transients[$key] ?? false;
}

function set_transient(string $key, mixed $value, int $expiration = 0): bool
{
    WpTexylaStubs::$transients[$key] = $value;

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
    WpTexylaStubs::$inlineStyles[] = $data;

    return true;
}
