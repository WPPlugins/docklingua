<?php

declare(strict_types=1);

namespace DockLingua\Admin\Content;

use DockLingua\Content\TranslationFactory;
use DockLingua\Language\LanguageRepository;
use DockLingua\Settings\ContentPolicy;
use DockLingua\Support\Module;
use WP_Error;
use WP_Post;

defined('ABSPATH') || exit;

/**
 * Creates a translation after a click on "Add translation" and opens it in the editor.
 */
final class TranslatePostAction implements Module
{
    private const ACTION = 'docklingua_translate';

    public function __construct(
        private readonly TranslationFactory $factory,
        private readonly LanguageRepository $languages,
        private readonly ContentPolicy $policy,
    ) {
    }

    public static function url(int $postId, string $language): string
    {
        return wp_nonce_url(
            add_query_arg(['action' => self::ACTION, 'post' => $postId, 'language' => $language], admin_url('admin-post.php')),
            self::ACTION . "_{$postId}_{$language}"
        );
    }

    public function register(): void
    {
        add_action('admin_post_' . self::ACTION, $this->handle(...));
    }

    public function handle(): void
    {
        $postId = isset($_GET['post']) ? absint($_GET['post']) : 0;
        $language = isset($_GET['language']) ? sanitize_key(wp_unslash($_GET['language'])) : '';

        check_admin_referer(self::ACTION . "_{$postId}_{$language}");

        $post = get_post($postId);
        $type = $post instanceof WP_Post && $this->policy->isPostTypeTranslatable($post->post_type) ? get_post_type_object($post->post_type) : null;

        if ($type === null || !$this->languages->has($language) || !current_user_can('edit_post', $postId) || !current_user_can($type->cap->create_posts)) {
            wp_die(esc_html__('You are not allowed to translate this content.', 'docklingua'), '', ['response' => 403]);
        }

        $translation = $this->factory->post($post, $language);

        if ($translation instanceof WP_Error) {
            wp_die(esc_html($translation->get_error_message()));
        }

        wp_safe_redirect((string) get_edit_post_link($translation, 'raw'));
        exit;
    }
}
