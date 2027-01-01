<?php

declare(strict_types=1);

namespace WpTexyla;

use Texy\Texy;
use Texyla\Config;
use Texyla\Editor;
use Texyla\Endpoint;
use Texyla\Http\RequestBodyReader;
use Throwable;
use WP_Post;

defined('ABSPATH') || exit;

/**
 * Jediný glue soubor WP Texyla.
 *
 * wp-texy dělá motor a bezpečnostní politiku, Texyla editor a náhled.
 * Tahle třída je jen propojuje: načte editor na editační obrazovce,
 * připraví atributy textarey ze serverové konfigurace a náhled předá
 * nezměněnému endpointu Texyly s konfigurací, kterou klient nemůže
 * ovlivnit.
 */
final class WpTexyla
{
    /**
     * Strop těla náhledového požadavku, stejně jako v samostatné Texyle.
     * Texy spotřebuje zhruba 1 MB paměti na 1 KB hustého značkování,
     * takže 80 KiB drží špičku pod běžným memory_limit=128M.
     */
    public const MAX_REQUEST_SIZE = 80 * 1024;

    /** @var list<string> */
    private const THEMES = ['classic', 'light', 'modern'];

    /**
     * Klíče bloku config, které smí vynutit serverový strop Texyly.
     *
     * @var list<string>
     */
    private const SERVER_CONFIG_KEYS = [
        'typography',
        'hyphenation',
        'headingIds',
        'mergeLines',
        'locale',
        'headingTop',
        'headingIdPrefix',
        'hyphenationWordLimit',
    ];

    private static bool $booted = false;

    public static function boot(): void
    {
        if (self::$booted) {
            return;
        }

        self::$booted = true;
        $plugin = new self();

        add_action('admin_enqueue_scripts', [$plugin, 'enqueueEditor']);
        add_filter('the_editor', [$plugin, 'addEditorAttributes']);
        add_action('wp_ajax_wp_texyla_preview', [$plugin, 'preview']);
        add_action('wp_enqueue_scripts', [$plugin, 'enqueueCommentEditor']);
        add_filter('comment_form_field_comment', [$plugin, 'addCommentEditorAttributes']);
        add_action('wp_ajax_wp_texyla_comment_preview', [$plugin, 'commentPreview']);
        add_action('wp_ajax_nopriv_wp_texyla_comment_preview', [$plugin, 'commentPreview']);
        add_action('wp_ajax_wp_texyla_admin_comment_preview', [$plugin, 'adminCommentPreview']);
    }

    public function enqueueEditor(string $hookSuffix): void
    {
        if ($hookSuffix === 'edit-comments.php') {
            if ($this->isAdminCommentReplyEligible()) {
                $this->enqueueAdminEditor(false, true);
            }

            return;
        }

        if ($hookSuffix !== 'post.php' && $hookSuffix !== 'post-new.php') {
            return;
        }

        $post = $this->currentPost();

        if (
            $post === null
            || !$this->isEditorScreen($post)
            || !$this->isAvailable()
        ) {
            return;
        }

        $contentEditor = $this->isEligible($post);
        $replyEditor = $this->isAdminCommentReplyEligible();

        if (!$contentEditor && !$replyEditor) {
            return;
        }

        $this->enqueueAdminEditor($contentEditor, $replyEditor);
    }

    /**
     * V administraci editor roztáhne na celou šířku boxu; strop
     * 48rem z tématu Texyly necháváme frontendu komentářů.
     * Nástrojovou lištu Classic Editoru skrýváme jen u textarey,
     * kterou Texyla skutečně převzala; druhá může zůstat klasická.
     */
    private function enqueueAdminEditor(bool $contentEditor, bool $replyEditor): void
    {
        wp_enqueue_script(
            'wp-texyla',
            plugins_url('texyla/Js/texyla.js', WP_TEXYLA_FILE),
            [],
            WP_TEXYLA_VERSION,
            true,
        );
        wp_register_style('wp-texyla-admin', false, [], WP_TEXYLA_VERSION);
        wp_enqueue_style('wp-texyla-admin');

        $css = 'body.wp-admin [class*="texyla-theme-"] { --texyla-editor-max-width: none; margin-top: 0; }';
        $toolbars = [];

        if ($contentEditor) {
            $toolbars[] = '#wp-content-editor-tools';
        }

        if ($replyEditor) {
            $toolbars[] = '#wp-replycontent-editor-tools';
        }

        if ($toolbars !== []) {
            $css .= ' ' . implode(', ', $toolbars) . ' { display: none; }';
        }

        wp_add_inline_style('wp-texyla-admin', $css);
    }

    public function addEditorAttributes(string $html): string
    {
        // Seznam komentářů: odpověď moderátora, příspěvek předem neznáme,
        // náhled proto běží přes admin variantu bez post_id.
        if (
            ($GLOBALS['pagenow'] ?? null) === 'edit-comments.php'
            && self::isTextarea($html, 'replycontent')
            && $this->isAdminCommentReplyEligible()
        ) {
            return $this->addCommentAttributes(
                $html,
                wp_texy_config(),
                $this->adminCommentPreviewUrl(),
                'replycontent',
            );
        }

        $post = $this->currentPost();

        if (
            $post === null
            || !$this->isEditorScreen($post)
            || !$this->isAvailable()
        ) {
            return $html;
        }

        // Admin box komentáře na editační obrazovce: odpověď moderátora
        // není vázaná na otevřené komentáře příspěvku, proto stejná
        // způsobilost a náhled jako v seznamu komentářů. Guest politika
        // a strop zůstávají, finální komentář se renderuje guest profilem.
        if (self::isTextarea($html, 'replycontent')) {
            return $this->isAdminCommentReplyEligible()
                ? $this->addCommentAttributes(
                    $html,
                    wp_texy_config(),
                    $this->adminCommentPreviewUrl(),
                    'replycontent',
                )
                : $html;
        }

        if (!$this->isEligible($post)) {
            return $html;
        }

        try {
            $attributes = (new Editor())->getAttributes(
                $this->texyFor($post),
                $this->previewUrl($post),
                self::normalizeTheme(apply_filters('wp_texyla_theme', 'classic')),
                rtrim(plugins_url('texyla/', WP_TEXYLA_FILE), '/'),
                WP_TEXYLA_VERSION,
                self::languageCode(get_user_locale()),
            );
        } catch (Throwable $error) {
            $this->log($error);

            return $html;
        }

        return self::injectAttributes($html, $attributes);
    }

    public function enqueueCommentEditor(): void
    {
        $post = $this->currentPost();

        if ($post === null || !is_singular() || !$this->isCommentEligible($post)) {
            return;
        }

        wp_enqueue_script(
            'wp-texyla',
            plugins_url('texyla/Js/texyla.js', WP_TEXYLA_FILE),
            [],
            WP_TEXYLA_VERSION,
            true,
        );
    }

    public function addCommentEditorAttributes(string $html): string
    {
        $post = $this->currentPost();

        if ($post === null || !$this->isCommentEligible($post)) {
            return $html;
        }

        return $this->addCommentAttributes(
            $html,
            wp_texy_config(['post_id' => $post->ID]),
            $this->commentPreviewUrl($post),
            'comment',
        );
    }

    /**
     * @param array<string, mixed> $config
     */
    private function addCommentAttributes(
        string $html,
        array $config,
        string $previewUrl,
        string $id,
    ): string {
        try {
            $attributes = (new Editor())->getAttributes(
                $this->texyForComment($config),
                $previewUrl,
                self::normalizeTheme(apply_filters('wp_texyla_theme', 'classic')),
                rtrim(plugins_url('texyla/', WP_TEXYLA_FILE), '/'),
                WP_TEXYLA_VERSION,
                self::languageCode(get_user_locale()),
                false,
                null,
                self::guestSourceLimit($config),
            );
        } catch (Throwable $error) {
            $this->log($error);

            return $html;
        }

        return self::injectAttributes($html, $attributes, $id);
    }

    /**
     * @internal
     */
    public static function isTextarea(string $html, string $id): bool
    {
        $quoted = '(?:[^>"\']|"[^"]*"|\'[^\']*\')';
        $pattern = '/<textarea\b' . $quoted . '*?(?<![-\w])id=(["\'])'
            . preg_quote($id, '/') . '\1' . $quoted . '*>/i';

        return preg_match($pattern, $html) === 1;
    }

    /**
     * Náhled komentáře, i pro hosty. Komentáře se finálně renderují
     * guest profilem, takže náhled nikdy nesmí být širší. Veřejný
     * endpoint proto hlídá rate limit a guest strop délky textu.
     */
    public function commentPreview(): void
    {
        $this->requirePostMethod();

        if (!$this->isAvailable() || !function_exists('wp_texy_policy')) {
            $this->failPreview(503, 'WP_TEXY_UNAVAILABLE', 'WP Texy! is not available.');
        }

        $postId = isset($_GET['post_id']) && is_string($_GET['post_id'])
            ? (int) $_GET['post_id']
            : 0;
        $nonce = isset($_GET['_wpnonce']) && is_string($_GET['_wpnonce'])
            ? $_GET['_wpnonce']
            : '';

        if (
            $postId <= 0
            || $nonce === ''
            || !wp_verify_nonce($nonce, 'wp_texyla_comment_preview_' . $postId)
        ) {
            $this->failPreview(403, 'FORBIDDEN', 'Preview is not allowed.');
        }

        $post = get_post($postId);

        if (!$post instanceof WP_Post || !$this->isCommentEligible($post)) {
            $this->failPreview(403, 'FORBIDDEN', 'Preview is not allowed.');
        }

        if (!$this->withinRateLimit()) {
            $this->failPreview(429, 'RATE_LIMITED', 'Too many preview requests.');
        }

        $config = wp_texy_config(['post_id' => $post->ID]);
        $limit = self::guestSourceLimit($config);
        $maxRequestSize = $this->maxRequestSize();
        $raw = $this->readBody($maxRequestSize);

        if (strlen($raw) > $maxRequestSize || self::textTooLong($raw, $limit)) {
            $this->failPreview(413, 'REQUEST_TOO_LARGE', 'Request body exceeds the allowed size.');
        }

        $this->runPreview($this->texyForComment($config), $raw, $maxRequestSize);
    }

    /**
     * Náhled odpovědi moderátora v seznamu komentářů. Příspěvek se
     * v tom formuláři určí až kliknutím, takže náhled nemá post_id;
     * místo něj hlídá přihlášení, capability a nonce. Renderuje se
     * guest profilem stejně jako finální komentář.
     */
    public function adminCommentPreview(): void
    {
        $this->requirePostMethod();

        if (!$this->isAdminCommentReplyEligible()) {
            $this->failPreview(403, 'FORBIDDEN', 'Preview is not allowed.');
        }

        $nonce = isset($_GET['_wpnonce']) && is_string($_GET['_wpnonce'])
            ? $_GET['_wpnonce']
            : '';

        if ($nonce === '' || !wp_verify_nonce($nonce, 'wp_texyla_admin_comment_preview')) {
            $this->failPreview(403, 'FORBIDDEN', 'Preview is not allowed.');
        }

        if (!$this->withinRateLimit()) {
            $this->failPreview(429, 'RATE_LIMITED', 'Too many preview requests.');
        }

        $config = wp_texy_config();
        $limit = self::guestSourceLimit($config);
        $maxRequestSize = $this->maxRequestSize();
        $raw = $this->readBody($maxRequestSize);

        if (strlen($raw) > $maxRequestSize || self::textTooLong($raw, $limit)) {
            $this->failPreview(413, 'REQUEST_TOO_LARGE', 'Request body exceeds the allowed size.');
        }

        $this->runPreview($this->texyForComment($config), $raw, $maxRequestSize);
    }

    public function preview(): void
    {
        $this->requirePostMethod();

        if (!$this->isAvailable()) {
            $this->failPreview(503, 'WP_TEXY_UNAVAILABLE', 'WP Texy! is not available.');
        }

        $postId = isset($_GET['post_id']) && is_string($_GET['post_id'])
            ? (int) $_GET['post_id']
            : 0;
        $nonce = isset($_GET['_wpnonce']) && is_string($_GET['_wpnonce'])
            ? $_GET['_wpnonce']
            : '';

        if (
            $postId <= 0
            || $nonce === ''
            || !wp_verify_nonce($nonce, 'wp_texyla_preview_' . $postId)
        ) {
            $this->failPreview(403, 'FORBIDDEN', 'Preview is not allowed.');
        }

        $post = get_post($postId);

        if (
            !$post instanceof WP_Post
            || !current_user_can('edit_post', $postId)
            || !$this->isEligible($post)
        ) {
            $this->failPreview(403, 'FORBIDDEN', 'Preview is not allowed.');
        }

        $maxRequestSize = $this->maxRequestSize();
        $raw = $this->readBody($maxRequestSize);

        if (strlen($raw) > $maxRequestSize) {
            $this->failPreview(413, 'REQUEST_TOO_LARGE', 'Request body exceeds the allowed size.');
        }

        $this->runPreview($this->texyFor($post), $raw, $maxRequestSize);
    }

    /**
     * Společný vnitřek náhledu: klientská konfigurace se zahodí, tělo se
     * přestaví se serverovou konfigurací a předá nezměněnému endpointu
     * Texyly s dynamickým serverovým stropem z téže politiky.
     */
    private function runPreview(Texy $texy, string $raw, int $maxRequestSize): never
    {
        try {
            $extracted = Config::extract($texy);
            $body = self::rebuildBody($raw, self::endpointConfig($extracted), $maxRequestSize);

            if (strlen($body) > $maxRequestSize) {
                $this->failPreview(
                    413,
                    'REQUEST_TOO_LARGE',
                    'Request body exceeds the allowed size.',
                );
            }

            $endpoint = new Endpoint(
                new class ($body) implements RequestBodyReader {
                    public function __construct(private readonly string $body)
                    {
                    }

                    public function read(int $maxBytes): string
                    {
                        return $this->body;
                    }
                },
                serverConfig: self::serverCap($extracted),
                // Mapa z téže instance Texy jako finální render wp-texy,
                // ne externí texyla-emoticons.json samostatné Texyly.
                emoticons: $texy->config->emoticons,
            );

            $endpoint->handle();
        } catch (Throwable $error) {
            $this->log($error);
            $this->failPreview(500, 'INTERNAL_ERROR', 'An internal error occurred.');
        }

        exit;
    }

    private function isAvailable(): bool
    {
        return function_exists('wp_texy_effective_policy')
            && function_exists('wp_texy_config')
            && defined('WP_TEXY_API_VERSION')
            && WP_TEXY_API_VERSION === 1
            && class_exists(Texy::class)
            && class_exists(Editor::class)
            && class_exists(Endpoint::class)
            && class_exists(Config::class);
    }

    private function currentPost(): ?WP_Post
    {
        $post = $GLOBALS['post'] ?? null;

        return $post instanceof WP_Post ? $post : null;
    }

    /**
     * Editor patří jen na editační obrazovku příspěvku v administraci
     * a jen uživateli, který příspěvek smí upravovat. Bez téhle kontroly
     * by filtr the_editor vložil atributy včetně nonce i do formuláře
     * na frontendu, kde globální příspěvek zrovna je Texy příspěvek.
     */
    private function isEditorScreen(WP_Post $post): bool
    {
        $pagenow = $GLOBALS['pagenow'] ?? null;

        return is_admin()
            && ($pagenow === 'post.php' || $pagenow === 'post-new.php')
            && current_user_can('edit_post', $post->ID);
    }

    private function isEligible(WP_Post $post): bool
    {
        return self::isEligibleConfig(
            wp_texy_config(['post_id' => $post->ID]),
            $post->post_type,
            $post->post_status,
        );
    }

    /**
     * @param array<string, mixed> $config Konfigurace z wp_texy_config().
     *
     * @internal
     */
    public static function isEligibleConfig(array $config, string $postType, string $postStatus): bool
    {
        $postTypes = $config['post_types'] ?? null;

        if (!is_array($postTypes) || !in_array($postType, $postTypes, true)) {
            return false;
        }

        return ($config['is_texy'] ?? null) === true || $postStatus === 'auto-draft';
    }

    private function texyFor(WP_Post $post): Texy
    {
        $config = wp_texy_config(['post_id' => $post->ID]);
        // Efektivní politika ukládajícího stejnou cestou jako při uložení,
        // včetně saver_id v kontextu filtru wp_texy_policy.
        return $this->buildTexy(
            $config,
            wp_texy_effective_policy($post->ID, get_current_user_id()),
        );
    }

    /**
     * Komentáře finálně renderuje wp-texy guest profilem přes
     * wp_texy_policy() bez kontextu; náhled používá tutéž cestu.
     *
     * @param array<string, mixed> $config
     */
    private function texyForComment(array $config): Texy
    {
        return $this->buildTexy($config, wp_texy_policy());
    }

    /**
     * @param array<string, mixed> $config
     */
    private function buildTexy(array $config, \WpTexy\Policy $policy): Texy
    {

        $texy = new Texy();

        $locale = is_string($config['locale'] ?? null) ? $config['locale'] : 'cs';
        $shortLocale = strtolower(substr($locale, 0, 2));
        $texy->config->locale = array_key_exists($shortLocale, $texy->config->locales)
            ? $shortLocale
            : 'cs';

        $renderConfig = is_array($config['render_config'] ?? null)
            ? $config['render_config']
            : [];

        $headingTop = $renderConfig['heading_top'] ?? null;
        $texy->config->headingTop = is_int($headingTop) && $headingTop >= 1 && $headingTop <= 6
            ? $headingTop
            : 2;
        $texy->config->typography = is_bool($renderConfig['typography'] ?? null)
            ? $renderConfig['typography']
            : true;
        $texy->config->hyphenation = is_bool($renderConfig['hyphenation'] ?? null)
            ? $renderConfig['hyphenation']
            : true;

        try {
            $registrars = function_exists('_wp_texy_syntax_registrars')
                ? _wp_texy_syntax_registrars()
                : apply_filters('wp_texy_syntaxes', []);
        } catch (Throwable $error) {
            // Rozbitý cizí filtr nesmí shodit náhled, vlastní syntaxe
            // prostě chybí a politika se aplikuje dál.
            $this->log($error);
            $registrars = [];
        }

        if (is_array($registrars)) {
            foreach ($registrars as $registrar) {
                if (!is_callable($registrar)) {
                    continue;
                }

                try {
                    $registrar($texy);
                } catch (Throwable $error) {
                    // Cizí registrátor nesmí shodit náhled; politika se
                    // aplikuje dál, jen vlastní syntaxe chybí.
                    $this->log($error);
                }
            }
        }

        $policy->applyTo($texy);

        return $texy;
    }

    private function previewUrl(WP_Post $post): string
    {
        return admin_url('admin-ajax.php') . '?' . http_build_query([
            'action' => 'wp_texyla_preview',
            'post_id' => $post->ID,
            '_wpnonce' => wp_create_nonce('wp_texyla_preview_' . $post->ID),
        ]);
    }

    private function commentPreviewUrl(WP_Post $post): string
    {
        return admin_url('admin-ajax.php') . '?' . http_build_query([
            'action' => 'wp_texyla_comment_preview',
            'post_id' => $post->ID,
            '_wpnonce' => wp_create_nonce('wp_texyla_comment_preview_' . $post->ID),
        ]);
    }

    private function adminCommentPreviewUrl(): string
    {
        return admin_url('admin-ajax.php') . '?' . http_build_query([
            'action' => 'wp_texyla_admin_comment_preview',
            '_wpnonce' => wp_create_nonce('wp_texyla_admin_comment_preview'),
        ]);
    }

    private function isAdminCommentReplyEligible(): bool
    {
        if (!$this->isAvailable() || !function_exists('wp_texy_policy')) {
            return false;
        }

        if (!current_user_can('moderate_comments')) {
            return false;
        }

        $config = wp_texy_config();

        return ($config['comments'] ?? null) === true
            && self::guestSourceLimit($config) !== null;
    }

    /**
     * Editor v komentářích jen když je majitel ve wp-texy vědomě zapnul,
     * příspěvek má komentáře povolené a host smí komentovat.
     */
    private function isCommentEligible(WP_Post $post): bool
    {
        if (!$this->isAvailable() || !function_exists('wp_texy_policy')) {
            return false;
        }

        if (!comments_open($post)) {
            return false;
        }

        if ((bool) get_option('comment_registration') && !is_user_logged_in()) {
            return false;
        }

        $config = wp_texy_config(['post_id' => $post->ID]);

        return ($config['comments'] ?? null) === true
            && self::guestSourceLimit($config) !== null;
    }

    /**
     * Guest strop délky zdroje z API wp-texy; bez něj se editor
     * v komentářích nenabídne, aby náhled nemohl slíbit víc,
     * než finální render dovolí.
     *
     * @param array<string, mixed> $config
     *
     * @internal
     */
    public static function guestSourceLimit(array $config): ?int
    {
        $limit = $config['guest_source_limit'] ?? null;

        return is_int($limit) && $limit > 0 ? $limit : null;
    }

    /**
     * @internal
     */
    public static function textTooLong(string $raw, ?int $limit): bool
    {
        if ($limit === null) {
            return true;
        }

        try {
            $decoded = json_decode($raw, false, flags: JSON_THROW_ON_ERROR);
        } catch (Throwable) {
            return false;
        }

        if (!$decoded instanceof \stdClass) {
            return false;
        }

        $text = get_object_vars($decoded)['text'] ?? null;

        return is_string($text) && strlen($text) > $limit;
    }

    /**
     * Pevné okno přes transient: přihlášený podle uživatele, host podle
     * hashe IP z REMOTE_ADDR. Čítač není atomický, pár požadavků nad
     * limit při souběhu projde; pro veřejný náhled to stačí.
     */
    private function withinRateLimit(): bool
    {
        try {
            $limit = apply_filters('wp_texyla_comment_preview_rate_limit', 30);
        } catch (Throwable $error) {
            // Rozbitý cizí filtr limiter nevypne ani neshodí náhled,
            // platí výchozí třicítka.
            $this->log($error);
            $limit = 30;
        }

        // Neplatná hodnota z filtru nesmí limiter vypnout, vrátí se
        // výchozí třicítka. Vypnutí je jen vědomá nula nebo záporné číslo.
        if (!is_int($limit)) {
            $limit = 30;
        }

        if ($limit <= 0) {
            return true;
        }

        $userId = get_current_user_id();
        $key = $userId > 0
            ? 'wp_texyla_preview_u' . $userId
            : 'wp_texyla_preview_' . hash(
                'sha256',
                is_string($_SERVER['REMOTE_ADDR'] ?? null) ? $_SERVER['REMOTE_ADDR'] : '',
            );

        $count = get_transient($key);
        // Transient z databáze vrací čítač jako řetězec, ne int.
        $count = is_numeric($count) ? (int) $count : 0;

        if ($count >= $limit) {
            return false;
        }

        set_transient($key, $count + 1, 60);

        return true;
    }

    /**
     * @internal
     */
    public static function normalizeTheme(mixed $theme): string
    {
        return is_string($theme) && in_array($theme, self::THEMES, true)
            ? $theme
            : 'classic';
    }

    /**
     * @internal
     */
    public static function languageCode(string $locale): ?string
    {
        $language = strtolower(substr(trim($locale), 0, 2));

        return preg_match('/^[a-z]{2}$/', $language) === 1 ? $language : null;
    }

    /**
     * Vloží atributy Texyly do textarey s daným id (#content, #comment).
     *
     * Hodnoty už escapoval Texyla\Editor pro HTML atributový kontext,
     * proto se tu znovu neescapují. Když textarea v HTML není přesně
     * jedna, stránka se nechá být.
     *
     * @param array<string, string> $attributes
     *
     * @internal
     */
    public static function injectAttributes(string $html, array $attributes, string $id = 'content'): string
    {
        // Hodnota atributu v uvozovkách smí obsahovat i >, proto se
        // uvozovkované úseky přeskakují celé, ne po prvním >.
        $quoted = '(?:[^>"\']|"[^"]*"|\'[^\']*\')';
        // Atribut id musí stát samostatně; \b by chytilo i data-id.
        $pattern = '/<textarea\b' . $quoted . '*?(?<![-\w])id=(["\'])' . preg_quote($id, '/') . '\1' . $quoted . '*>/i';

        if (preg_match_all($pattern, $html, $matches) !== 1) {
            return $html;
        }

        if (str_contains($matches[0][0], 'data-texyla-config')) {
            return $html;
        }

        $rendered = '';

        foreach ($attributes as $name => $value) {
            $rendered .= ' ' . $name . '="' . $value . '"';
        }

        $result = preg_replace_callback(
            $pattern,
            static fn (array $match): string => substr($match[0], 0, -1) . $rendered . '>',
            $html,
            1,
        );

        return $result ?? $html;
    }

    /**
     * Konfigurace pro endpoint: jen bloky kontraktu, bez varování editoru.
     *
     * @param array<string, mixed> $extracted Výstup Config::extract().
     * @return array<string, mixed>
     *
     * @internal
     */
    public static function endpointConfig(array $extracted): array
    {
        $config = [];

        foreach (['allowedSyntax', 'config', 'htmlPolicy', 'urlPolicy', 'htmlOutput'] as $key) {
            if (array_key_exists($key, $extracted)) {
                $config[$key] = $extracted[$key];
            }
        }

        return $config;
    }

    /**
     * Dynamický serverový strop z téže efektivní politiky.
     *
     * Druhá pojistka vedle nahrazení klientské konfigurace: strop kryje
     * allowedSyntax, část config, htmlPolicy a schémata URL.
     *
     * @param array<string, mixed> $extracted Výstup Config::extract().
     * @return array<string, mixed>
     *
     * @internal
     */
    public static function serverCap(array $extracted): array
    {
        $cap = [];

        if (array_key_exists('allowedSyntax', $extracted)) {
            $cap['allowedSyntax'] = $extracted['allowedSyntax'];
        }

        if (is_array($extracted['config'] ?? null)) {
            $config = [];

            foreach (self::SERVER_CONFIG_KEYS as $key) {
                if (array_key_exists($key, $extracted['config'])) {
                    $config[$key] = $extracted['config'][$key];
                }
            }

            $cap['config'] = $config;
        }

        if (array_key_exists('htmlPolicy', $extracted)) {
            $cap['htmlPolicy'] = $extracted['htmlPolicy'];
        }

        // Schémata URL jako seznamy; strop je druhá pojistka vedle
        // nahrazení klientské konfigurace.
        if (array_key_exists('urlPolicy', $extracted)) {
            $cap['urlPolicy'] = $extracted['urlPolicy'];
        }

        return $cap;
    }

    /**
     * Sestaví tělo náhledu jen z klientského textu a serverové konfigurace.
     *
     * Neplatný tvar požadavku se vrací beze změny, aby standardní chybu
     * kontraktu vrátil endpoint Texyly, ne glue soubor.
     *
     * @param array<string, mixed> $serverConfig
     *
     * @internal
     */
    public static function rebuildBody(string $raw, array $serverConfig, int $maxRequestSize): string
    {
        if (strlen($raw) > $maxRequestSize) {
            return $raw;
        }

        try {
            $decoded = json_decode($raw, false, flags: JSON_THROW_ON_ERROR);
        } catch (Throwable) {
            return $raw;
        }

        if (!$decoded instanceof \stdClass) {
            return $raw;
        }

        $data = get_object_vars($decoded);

        if (
            ($data['version'] ?? null) !== 2
            || !is_string($data['text'] ?? null)
            || !($data['texyConfig'] ?? null) instanceof \stdClass
        ) {
            return $raw;
        }

        return json_encode(
            [
                'version' => 2,
                'text' => $data['text'],
                'texyConfig' => $serverConfig,
            ],
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
        );
    }

    private function maxRequestSize(): int
    {
        if (!defined('TEXYLA_MAX_REQUEST_SIZE')) {
            define('TEXYLA_MAX_REQUEST_SIZE', self::MAX_REQUEST_SIZE);
        }

        if (!defined('TEXYLA_LOG_ERRORS')) {
            define('TEXYLA_LOG_ERRORS', defined('WP_DEBUG') && WP_DEBUG);
        }

        $maxRequestSize = constant('TEXYLA_MAX_REQUEST_SIZE');

        if (!is_int($maxRequestSize) || $maxRequestSize < 1 || $maxRequestSize >= PHP_INT_MAX) {
            $this->failPreview(500, 'INTERNAL_ERROR', 'An internal error occurred.');
        }

        if (!is_bool(constant('TEXYLA_LOG_ERRORS'))) {
            $this->failPreview(500, 'INTERNAL_ERROR', 'An internal error occurred.');
        }

        // Konstantu mohl předdefinovat wp-config, téma nebo samostatná
        // Texyla na témže webu. Limit náhledu se nad 80 KiB nezvedá;
        // menší hodnota platí dál jako přísnější strop. Totéž pro
        // TEXYLA_LOG_ERRORS udělat nejde, předdefinovanou konstantu
        // přepsat nelze, jen se ověří její typ.
        return min($maxRequestSize, self::MAX_REQUEST_SIZE);
    }

    private function readBody(int $maxRequestSize): string
    {
        $stream = fopen('php://input', 'rb');

        if ($stream === false) {
            $this->failPreview(500, 'INTERNAL_ERROR', 'An internal error occurred.');
        }

        try {
            $raw = stream_get_contents($stream, $maxRequestSize + 1);
        } finally {
            fclose($stream);
        }

        if ($raw === false) {
            $this->failPreview(500, 'INTERNAL_ERROR', 'An internal error occurred.');
        }

        return $raw;
    }

    /**
     * Náhled je jen POST. Jiná metoda se odmítne hned na dveřích,
     * aby nespotřebovala rate limit určený drahému renderování.
     */
    private function requirePostMethod(): void
    {
        if (!self::isPostRequest()) {
            $this->failPreview(405, 'METHOD_NOT_ALLOWED', 'Preview requires POST.');
        }
    }

    private static function isPostRequest(): bool
    {
        return ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST';
    }

    private function failPreview(int $status, string $code, string $message): never
    {
        if (!headers_sent()) {
            http_response_code($status);
            header('Content-Type: application/json; charset=utf-8');
            header('X-Content-Type-Options: nosniff');
            header('Cache-Control: no-store');
        }

        echo json_encode(
            [
                'version' => 2,
                'success' => false,
                'html' => null,
                'messages' => [
                    'error' => [
                        ['code' => $code, 'message' => $message],
                    ],
                    'warning' => [],
                ],
            ],
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
        );

        exit;
    }

    private function log(Throwable $error): void
    {
        if (defined('WP_DEBUG') && WP_DEBUG) {
            error_log(sprintf(
                'WP Texyla: %s: %s',
                $error::class,
                $error->getMessage(),
            ));
        }
    }
}
