<?php

declare(strict_types=1);

namespace WpTexyla\Tests;

use PHPUnit\Framework\TestCase;
use WP_Post;
use WpTexyla\WpTexyla;
use WpTexylaStubs;

final class WpTexylaTest extends TestCase
{
    protected function setUp(): void
    {
        WpTexylaStubs::reset();
        unset($GLOBALS['post']);
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['post']);
    }

    public function testEligibilityRequiresTexyPostTypeAndFlagOrAutoDraft(): void
    {
        $config = ['post_types' => ['post'], 'is_texy' => true];

        self::assertTrue(WpTexyla::isEligibleConfig($config, 'post', 'publish'));
        self::assertFalse(WpTexyla::isEligibleConfig($config, 'page', 'publish'));
        self::assertFalse(WpTexyla::isEligibleConfig(
            ['post_types' => ['post'], 'is_texy' => false],
            'post',
            'publish',
        ));
        self::assertTrue(WpTexyla::isEligibleConfig(
            ['post_types' => ['post'], 'is_texy' => false],
            'post',
            'auto-draft',
        ));
    }

    public function testThemeAndLanguageFallbacks(): void
    {
        self::assertSame('classic', WpTexyla::normalizeTheme('classic'));
        self::assertSame('light', WpTexyla::normalizeTheme('light'));
        self::assertSame('classic', WpTexyla::normalizeTheme('../../etc'));
        self::assertSame('classic', WpTexyla::normalizeTheme(null));
        self::assertSame('cs', WpTexyla::languageCode('cs_CZ'));
        self::assertSame('en', WpTexyla::languageCode('en_US'));
        self::assertNull(WpTexyla::languageCode(''));
    }

    public function testInjectAttributesOnlyIntoSingleContentTextarea(): void
    {
        $html = '<textarea name="content" id="content">Text</textarea>';
        $result = WpTexyla::injectAttributes($html, [
            'data-texyla' => '1',
            'data-endpoint' => 'https://example.test/admin-ajax.php?a=1&amp;b=2',
        ]);

        self::assertStringContainsString('data-texyla="1"', $result);
        self::assertStringContainsString('a=1&amp;b=2', $result);
        self::assertSame($html . $html, WpTexyla::injectAttributes(
            $html . $html,
            ['data-texyla' => '1'],
        ));
        self::assertSame('<p>Bez textarey</p>', WpTexyla::injectAttributes(
            '<p>Bez textarey</p>',
            ['data-texyla' => '1'],
        ));
    }

    public function testInjectAttributesHandlesGreaterThanInAttributeValue(): void
    {
        $before = '<textarea data-note="a > b" id="content" data-x=\'c > d\'>Text</textarea>';
        $result = WpTexyla::injectAttributes($before, ['data-texyla' => '1']);

        self::assertSame(
            '<textarea data-note="a > b" id="content" data-x=\'c > d\' data-texyla="1">Text</textarea>',
            $result,
        );
    }

    public function testInjectAttributesIgnoresDataIdAttribute(): void
    {
        $onlyDataId = '<textarea data-id="content">Text</textarea>';
        self::assertSame($onlyDataId, WpTexyla::injectAttributes(
            $onlyDataId,
            ['data-texyla' => '1'],
        ));

        $both = '<textarea data-id="content">Cizí</textarea>'
            . '<textarea id="content">Text</textarea>';
        $result = WpTexyla::injectAttributes($both, ['data-texyla' => '1']);
        self::assertSame(
            '<textarea data-id="content">Cizí</textarea>'
            . '<textarea id="content" data-texyla="1">Text</textarea>',
            $result,
        );
    }

    public function testAdminCommentReplyTextareaIsRecognised(): void
    {
        self::assertTrue(WpTexyla::isTextarea(
            '<textarea name="content" id="replycontent"></textarea>',
            'replycontent',
        ));
        self::assertFalse(WpTexyla::isTextarea(
            '<textarea name="content" id="content"></textarea>',
            'replycontent',
        ));
        self::assertFalse(WpTexyla::isTextarea(
            '<textarea data-id="replycontent"></textarea>',
            'replycontent',
        ));

        $result = WpTexyla::injectAttributes(
            '<textarea name="content" id="replycontent"></textarea>',
            ['data-texyla' => '1'],
            'replycontent',
        );
        self::assertStringContainsString('data-texyla="1"', $result);
    }

    public function testRebuildBodyDiscardsClientConfiguration(): void
    {
        $raw = json_encode([
            'version' => 2,
            'text' => '**tučné**',
            'texyConfig' => [
                'allowedSyntax' => ['script'],
                'urlPolicy' => ['linkPattern' => null],
            ],
            'author_id' => 1,
        ], JSON_THROW_ON_ERROR);

        $body = WpTexyla::rebuildBody(
            $raw,
            ['allowedSyntax' => ['phrase/strong']],
            WpTexyla::MAX_REQUEST_SIZE,
        );
        $decoded = json_decode($body, true, flags: JSON_THROW_ON_ERROR);

        self::assertSame('**tučné**', $decoded['text']);
        self::assertSame(['phrase/strong'], $decoded['texyConfig']['allowedSyntax']);
        self::assertArrayNotHasKey('author_id', $decoded);
    }

    public function testPreviewRequestLimitMatchesStandaloneTexyla(): void
    {
        // 80 KiB kvůli paměti Texy, stejně jako samostatná Texyla.
        self::assertSame(81920, WpTexyla::MAX_REQUEST_SIZE);
    }

    public function testRebuildBodyLeavesInvalidAndOversizedRequestsToEndpoint(): void
    {
        self::assertSame('{', WpTexyla::rebuildBody('{', [], WpTexyla::MAX_REQUEST_SIZE));

        $oversized = str_repeat('a', WpTexyla::MAX_REQUEST_SIZE + 1);
        self::assertSame(
            $oversized,
            WpTexyla::rebuildBody($oversized, [], WpTexyla::MAX_REQUEST_SIZE),
        );
    }

    public function testEndpointConfigAndServerCapShapes(): void
    {
        $extracted = [
            'allowedSyntax' => ['phrase/strong'],
            'warnings' => [['code' => 'x']],
            'config' => [
                'typography' => true,
                'locale' => 'cs',
                'locales' => ['cs' => []],
                'headingTop' => 2,
            ],
            'htmlPolicy' => ['allowedTags' => false],
            'urlPolicy' => ['linkSchemes' => ['https'], 'imageSchemes' => ['https']],
            'htmlOutput' => ['linkNoFollow' => true],
        ];

        self::assertArrayNotHasKey('warnings', WpTexyla::endpointConfig($extracted));

        $cap = WpTexyla::serverCap($extracted);
        self::assertSame(['phrase/strong'], $cap['allowedSyntax']);
        self::assertArrayNotHasKey('locales', $cap['config']);
        self::assertSame('cs', $cap['config']['locale']);
        self::assertSame(['https'], $cap['urlPolicy']['linkSchemes']);
        self::assertArrayNotHasKey('htmlOutput', $cap);
    }

    public function testEditorAttributesUsePolicyNarrowedByCurrentUser(): void
    {
        $post = new WP_Post();
        $post->ID = 42;
        $post->post_author = 1;
        $GLOBALS['post'] = $post;

        $html = (new WpTexyla())->addEditorAttributes(
            '<textarea name="content" id="content">**tučné**</textarea>',
        );

        self::assertStringContainsString('data-texyla-config=', $html);
        self::assertStringContainsString('phrase/strong', $html);
        self::assertStringNotContainsString('phrase/em', $html);
        self::assertStringContainsString('data-theme="classic"', $html);
        self::assertStringContainsString('data-lang="cs"', $html);
        self::assertStringContainsString('action=wp_texyla_preview', $html);
        self::assertStringContainsString('post_id=42', $html);
        self::assertStringContainsString('_wpnonce=nonce-wp_texyla_preview_42', $html);
    }

    public function testEditorStaysPlainForNonTexyPost(): void
    {
        WpTexylaStubs::$config['is_texy'] = false;

        $post = new WP_Post();
        $post->ID = 42;
        $GLOBALS['post'] = $post;

        $html = '<textarea name="content" id="content">Text</textarea>';

        self::assertSame($html, (new WpTexyla())->addEditorAttributes($html));
    }

    public function testEditorStaysPlainOutsideAdminEditorScreen(): void
    {
        $post = new WP_Post();
        $post->ID = 42;
        $GLOBALS['post'] = $post;
        $html = '<textarea name="content" id="content">Text</textarea>';

        WpTexylaStubs::$isAdmin = false;
        self::assertSame($html, (new WpTexyla())->addEditorAttributes($html));

        WpTexylaStubs::$isAdmin = true;
        $GLOBALS['pagenow'] = 'index.php';
        self::assertSame($html, (new WpTexyla())->addEditorAttributes($html));

        $GLOBALS['pagenow'] = 'post.php';
        WpTexylaStubs::$canEditPost = false;
        self::assertSame($html, (new WpTexyla())->addEditorAttributes($html));

        $plugin = new WpTexyla();
        $plugin->enqueueEditor('post.php');
        self::assertSame([], WpTexylaStubs::$enqueuedScripts);
    }

    public function testScriptEnqueuesOnlyOnEligibleEditorScreen(): void
    {
        $post = new WP_Post();
        $post->ID = 42;
        $GLOBALS['post'] = $post;

        $plugin = new WpTexyla();
        $plugin->enqueueEditor('edit.php');
        self::assertSame([], WpTexylaStubs::$enqueuedScripts);

        $plugin->enqueueEditor('post.php');
        self::assertSame(['wp-texyla'], WpTexylaStubs::$enqueuedScripts);
    }

    public function testAdminCssHidesOnlyToolbarsOfTakenOverEditors(): void
    {
        $post = new WP_Post();
        $post->ID = 42;
        $GLOBALS['post'] = $post;
        $plugin = new WpTexyla();

        // Texy příspěvek i komentáře: Texyla přebírá obsah i odpověď.
        $plugin->enqueueEditor('post.php');
        self::assertCount(1, WpTexylaStubs::$inlineStyles);
        self::assertStringContainsString(
            '--texyla-editor-max-width: none',
            WpTexylaStubs::$inlineStyles[0],
        );
        self::assertStringContainsString(
            '#wp-content-editor-tools, #wp-replycontent-editor-tools { display: none; }',
            WpTexylaStubs::$inlineStyles[0],
        );

        // Ne-Texy příspěvek, komentáře zapnuté: obsah zůstává klasický,
        // skrývá se jen lišta odpovědi moderátora.
        WpTexylaStubs::reset();
        $GLOBALS['post'] = $post;
        WpTexylaStubs::$config['is_texy'] = false;
        $plugin->enqueueEditor('post.php');
        self::assertCount(1, WpTexylaStubs::$inlineStyles);
        self::assertStringContainsString(
            '#wp-replycontent-editor-tools { display: none; }',
            WpTexylaStubs::$inlineStyles[0],
        );
        self::assertStringNotContainsString(
            '#wp-content-editor-tools',
            WpTexylaStubs::$inlineStyles[0],
        );

        // Texy příspěvek, komentáře vypnuté: odpověď zůstává klasická,
        // skrývá se jen lišta obsahu.
        WpTexylaStubs::reset();
        $GLOBALS['post'] = $post;
        WpTexylaStubs::$config['comments'] = false;
        $plugin->enqueueEditor('post.php');
        self::assertCount(1, WpTexylaStubs::$inlineStyles);
        self::assertStringContainsString(
            '#wp-content-editor-tools { display: none; }',
            WpTexylaStubs::$inlineStyles[0],
        );
        self::assertStringNotContainsString(
            '#wp-replycontent-editor-tools',
            WpTexylaStubs::$inlineStyles[0],
        );

        // Seznam komentářů: Texyla přebírá jen odpověď moderátora.
        WpTexylaStubs::reset();
        $plugin->enqueueEditor('edit-comments.php');
        self::assertCount(1, WpTexylaStubs::$inlineStyles);
        self::assertStringContainsString(
            '#wp-replycontent-editor-tools { display: none; }',
            WpTexylaStubs::$inlineStyles[0],
        );
        self::assertStringNotContainsString(
            '#wp-content-editor-tools',
            WpTexylaStubs::$inlineStyles[0],
        );
    }

    public function testCommentEditorAttributesForGuest(): void
    {
        $post = new WP_Post();
        $post->ID = 42;
        $GLOBALS['post'] = $post;
        WpTexylaStubs::$loggedIn = false;
        WpTexylaStubs::$currentUserId = 0;

        $html = (new WpTexyla())->addCommentEditorAttributes(
            '<textarea name="comment" id="comment"></textarea>',
        );

        self::assertStringContainsString('data-texyla-config=', $html);
        self::assertStringContainsString('action=wp_texyla_comment_preview', $html);
        self::assertStringContainsString('_wpnonce=nonce-wp_texyla_comment_preview_42', $html);
        self::assertStringContainsString('data-texyla-max-bytes="16384"', $html);
    }

    public function testCommentEditorStaysPlainWhenNotEligible(): void
    {
        $post = new WP_Post();
        $post->ID = 42;
        $GLOBALS['post'] = $post;
        $html = '<textarea name="comment" id="comment"></textarea>';
        $plugin = new WpTexyla();

        WpTexylaStubs::$config['comments'] = false;
        self::assertSame($html, $plugin->addCommentEditorAttributes($html));

        WpTexylaStubs::$config['comments'] = true;
        unset(WpTexylaStubs::$config['guest_source_limit']);
        self::assertSame($html, $plugin->addCommentEditorAttributes($html));

        WpTexylaStubs::$config['guest_source_limit'] = 16384;
        WpTexylaStubs::$commentsOpen = false;
        self::assertSame($html, $plugin->addCommentEditorAttributes($html));

        WpTexylaStubs::$commentsOpen = true;
        WpTexylaStubs::$commentRegistration = true;
        WpTexylaStubs::$loggedIn = false;
        self::assertSame($html, $plugin->addCommentEditorAttributes($html));
    }

    public function testAdminReplyEditorWorksWithClosedComments(): void
    {
        $post = new WP_Post();
        $post->ID = 42;
        $GLOBALS['post'] = $post;
        WpTexylaStubs::$commentsOpen = false;

        $html = (new WpTexyla())->addEditorAttributes(
            '<textarea name="content" id="replycontent"></textarea>',
        );

        self::assertStringContainsString('data-texyla-config=', $html);
        self::assertStringContainsString('action=wp_texyla_admin_comment_preview', $html);
        self::assertStringContainsString('data-texyla-max-bytes="16384"', $html);
    }

    public function testGuestSourceLimitAndTextTooLong(): void
    {
        self::assertSame(16384, WpTexyla::guestSourceLimit(['guest_source_limit' => 16384]));
        self::assertNull(WpTexyla::guestSourceLimit([]));
        self::assertNull(WpTexyla::guestSourceLimit(['guest_source_limit' => '16384']));
        self::assertNull(WpTexyla::guestSourceLimit(['guest_source_limit' => 0]));

        $body = static fn (string $text): string => json_encode(
            ['version' => 2, 'text' => $text, 'texyConfig' => new \stdClass()],
            JSON_THROW_ON_ERROR,
        );
        self::assertFalse(WpTexyla::textTooLong($body(str_repeat('a', 16384)), 16384));
        self::assertTrue(WpTexyla::textTooLong($body(str_repeat('a', 16385)), 16384));
        self::assertTrue(WpTexyla::textTooLong($body('x'), null));
        self::assertFalse(WpTexyla::textTooLong('{', 16384));
    }

    public function testPreviewRequiresPostMethod(): void
    {
        $isPost = new \ReflectionMethod(WpTexyla::class, 'isPostRequest');

        $_SERVER['REQUEST_METHOD'] = 'POST';
        self::assertTrue($isPost->invoke(null));

        foreach (['GET', 'PUT', 'DELETE', ''] as $method) {
            $_SERVER['REQUEST_METHOD'] = $method;
            self::assertFalse($isPost->invoke(null), $method);
        }

        unset($_SERVER['REQUEST_METHOD']);
        self::assertFalse($isPost->invoke(null));
    }

    public function testThrowingSyntaxRegistrarDoesNotBreakPreview(): void
    {
        $called = false;
        WpTexylaStubs::$filters['wp_texy_syntaxes'][] =
            static function () use (&$called): array {
                return [
                    static function (): void {
                        throw new \RuntimeException('rozbitý registrátor');
                    },
                    static function () use (&$called): void {
                        $called = true;
                    },
                ];
            };

        $plugin = new WpTexyla();
        $build = new \ReflectionMethod($plugin, 'buildTexy');
        $texy = $build->invoke($plugin, [], WpTexylaStubs::$policies['author']);

        self::assertInstanceOf(\Texy\Texy::class, $texy);
        self::assertTrue($called);
    }

    public function testThrowingSyntaxFilterDoesNotBreakPreview(): void
    {
        WpTexylaStubs::$filters['wp_texy_syntaxes'][] =
            static function (): array {
                throw new \RuntimeException('rozbitý filtr');
            };

        $plugin = new WpTexyla();
        $build = new \ReflectionMethod($plugin, 'buildTexy');
        $texy = $build->invoke($plugin, [], WpTexylaStubs::$policies['author']);

        self::assertInstanceOf(\Texy\Texy::class, $texy);
    }

    public function testThrowingRateLimitFilterFallsBackToDefault(): void
    {
        WpTexylaStubs::$currentUserId = 7;
        WpTexylaStubs::$transients['wp_texyla_preview_u7'] = 30;
        WpTexylaStubs::$filters['wp_texyla_comment_preview_rate_limit'][] =
            static function (): int {
                throw new \RuntimeException('rozbitý filtr');
            };

        $plugin = new WpTexyla();
        $within = new \ReflectionMethod($plugin, 'withinRateLimit');

        self::assertFalse($within->invoke($plugin));
    }

    public function testCommentPreviewRateLimit(): void
    {
        $plugin = new WpTexyla();
        $within = new \ReflectionMethod($plugin, 'withinRateLimit');

        WpTexylaStubs::$currentUserId = 7;
        self::assertTrue($within->invoke($plugin));
        self::assertSame(1, WpTexylaStubs::$transients['wp_texyla_preview_u7']);

        WpTexylaStubs::$transients['wp_texyla_preview_u7'] = 30;
        self::assertFalse($within->invoke($plugin));

        // WordPress vrací transient z databáze jako řetězec.
        WpTexylaStubs::$transients['wp_texyla_preview_u7'] = '30';
        self::assertFalse($within->invoke($plugin));

        // Neplatná hodnota filtru limiter nevypne, platí výchozí třicítka.
        WpTexylaStubs::$filters['wp_texyla_comment_preview_rate_limit'][] =
            static fn (): string => 'vypnuto';
        self::assertFalse($within->invoke($plugin));
        WpTexylaStubs::$filters = [];

        // Vědomá nula limiter vypne.
        WpTexylaStubs::$filters['wp_texyla_comment_preview_rate_limit'][] =
            static fn (): int => 0;
        self::assertTrue($within->invoke($plugin));
        WpTexylaStubs::$filters = [];

        WpTexylaStubs::$currentUserId = 0;
        $_SERVER['REMOTE_ADDR'] = '203.0.113.9';
        self::assertTrue($within->invoke($plugin));
        $guestKey = 'wp_texyla_preview_' . hash('sha256', '203.0.113.9');
        self::assertSame(1, WpTexylaStubs::$transients[$guestKey]);
        unset($_SERVER['REMOTE_ADDR']);
    }
}
