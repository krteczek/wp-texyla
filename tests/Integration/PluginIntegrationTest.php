<?php

declare(strict_types=1);

namespace WpTexyla\Tests\Integration;

use PHPUnit\Framework\TestCase;

final class PluginIntegrationTest extends TestCase
{
    protected function setUp(): void
    {
        if (!WP_TEXYLA_INTEGRATION_AVAILABLE) {
            self::markTestSkipped('WordPress integration environment is not available.');
        }
    }

    public function testHooksAreRegistered(): void
    {
        self::assertNotFalse(has_action('admin_enqueue_scripts'));
        self::assertNotFalse(has_filter('the_editor'));
        self::assertNotFalse(has_action('wp_ajax_wp_texyla_preview'));
        self::assertFalse(has_action('wp_ajax_nopriv_wp_texyla_preview'));
        self::assertNotFalse(has_action('wp_enqueue_scripts'));
        self::assertNotFalse(has_filter('comment_form_field_comment'));
        self::assertNotFalse(has_action('wp_ajax_wp_texyla_comment_preview'));
        self::assertNotFalse(has_action('wp_ajax_nopriv_wp_texyla_comment_preview'));
    }

    public function testEditorAttributesForTexyPost(): void
    {
        $admins = get_users(['role' => 'administrator', 'number' => 1]);
        self::assertNotEmpty($admins);
        wp_set_current_user($admins[0]->ID);

        $postId = wp_insert_post([
            'post_title' => 'WP Texyla integration',
            'post_content' => '**tučné**',
            'post_status' => 'draft',
            'post_type' => 'post',
        ], true);

        self::assertIsInt($postId);
        update_post_meta($postId, '_wp_texy', 1);

        $post = get_post($postId);
        self::assertInstanceOf(\WP_Post::class, $post);
        $GLOBALS['post'] = $post;

        // Editor patří jen na editační obrazovku v administraci
        // (isEditorScreen v glue), integrační bootstrap ale načítá jen
        // wp-load.php mimo admin kontext. Obrazovku proto simulujeme:
        // is_admin() ve WordPressu stojí na konstantě WP_ADMIN.
        if (!defined('WP_ADMIN')) {
            define('WP_ADMIN', true);
        }
        $previousPagenow = $GLOBALS['pagenow'] ?? null;
        $GLOBALS['pagenow'] = 'post.php';

        try {
            $html = apply_filters(
                'the_editor',
                '<textarea name="content" id="content">**tučné**</textarea>',
            );

            self::assertIsString($html);
            self::assertStringContainsString('data-texyla-config=', $html);
            self::assertStringContainsString('action=wp_texyla_preview', $html);
            self::assertStringContainsString('post_id=' . $postId, $html);
        } finally {
            unset($GLOBALS['post']);
            if ($previousPagenow === null) {
                unset($GLOBALS['pagenow']);
            } else {
                $GLOBALS['pagenow'] = $previousPagenow;
            }
            wp_delete_post($postId, true);
        }
    }
}
