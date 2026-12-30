<?php

declare(strict_types=1);

namespace DockLingua\Admin\Content;

use DockLingua\Language\LanguageContext;
use DockLingua\Language\LanguageRepository;
use DockLingua\Support\Module;
use WP_Admin_Bar;

defined('ABSPATH') || exit;

/**
 * Chooses the language of lists in the admin area, from the admin bar.
 */
final class LanguageMenu implements Module
{
    private const ID = 'docklingua-language';
    private const SCREENS_WITH_LINKS = ['edit', 'upload', 'edit-tags', 'post', 'term'];

    public function __construct(
        private readonly LanguageRepository $languages,
        private readonly LanguageContext $context,
    ) {
    }

    public function register(): void
    {
        add_action('admin_bar_menu', $this->addMenu(...), 90);
        add_action('admin_enqueue_scripts', $this->enqueue(...));
    }

    /**
     * The styles of the translation links are loaded only on the screens that show them: lists of posts, media and
     * terms, and the editors of a post and a term. Every other screen gets only the rule for the icon of this menu.
     */
    public function enqueue(): void
    {
        if (current_user_can('edit_posts')) {
            wp_add_inline_style('admin-bar', '#wpadminbar #wp-admin-bar-' . self::ID . ' .ab-icon{top:2px}');
        }

        if (in_array(get_current_screen()?->base, self::SCREENS_WITH_LINKS, true)) {
            wp_enqueue_style('docklingua-editor', plugins_url('assets/css/editor.css', DOCKLINGUA_FILE), ['dashicons'], DOCKLINGUA_VERSION);
        }
    }

    public function addMenu(WP_Admin_Bar $bar): void
    {
        if (!is_admin() || !current_user_can('edit_posts') || $this->isEditing()) {
            return;
        }

        $names = [];

        foreach ($this->languages->all() as $code => $language) {
            $names[(string) $code] = $language->nativeName;
        }

        $names[LanguageContext::ALL] = __('All languages', 'docklingua');
        $current = $names[$this->context->current()] ?? $this->context->current();

        $bar->add_node([
            'id' => self::ID,
            'title' => sprintf('<span class="ab-icon dashicons dashicons-translation" aria-hidden="true"></span><span class="ab-label"><span class="screen-reader-text">%s </span>%s</span>', esc_html__('Language of the content:', 'docklingua'), esc_html($current)),
            'href' => false,
        ]);

        foreach ($names as $code => $name) {
            $bar->add_node([
                'parent' => self::ID,
                'id' => self::ID . '-' . $code,
                'title' => esc_html($name),
                'href' => esc_url(add_query_arg('lang', $code, remove_query_arg(['paged', 'lang']))),
            ]);
        }
    }

    /**
     * An open post or term has its own language, so there is nothing to choose.
     */
    private function isEditing(): bool
    {
        return in_array(get_current_screen()?->base, ['post', 'term'], true);
    }
}
