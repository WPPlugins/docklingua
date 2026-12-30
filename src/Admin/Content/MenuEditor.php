<?php

declare(strict_types=1);

namespace DockLingua\Admin\Content;

use DockLingua\Content\ElementTranslator;
use DockLingua\Language\LanguageContext;
use DockLingua\Settings\ContentPolicy;
use DockLingua\Support\Module;
use DockLingua\Support\Request;
use WP_Query;

defined('ABSPATH') || exit;

/**
 * Offers only the content in the language of the edited menu.
 */
final class MenuEditor implements Module
{
    private const REQUESTS = ['load-nav-menus.php', 'wp_ajax_menu-get-metabox', 'wp_ajax_menu-quick-search'];

    public function __construct(
        private readonly ElementTranslator $elements,
        private readonly LanguageContext $context,
        private readonly ContentPolicy $policy,
        private readonly Request $request,
    ) {
    }

    public function register(): void
    {
        foreach (self::REQUESTS as $hook) {
            add_action($hook, $this->followMenu(...), 0);
        }
    }

    public function followMenu(): void
    {
        $menuId = absint($this->request->param('menu') ?: get_user_option('nav_menu_recently_edited'));
        $language = $menuId > 0 ? $this->elements->termLanguage($menuId) : null;

        if ($language !== null) {
            $this->context->switchTo($language);
        }

        add_action('pre_get_posts', $this->allowFilters(...));
    }

    /**
     * WordPress turns query filters off for the lists of pages and posts that may be added to a menu.
     */
    public function allowFilters(WP_Query $query): void
    {
        if (array_intersect((array) $query->get('post_type'), $this->policy->postTypes()) !== []) {
            $query->set('suppress_filters', false);
        }
    }
}
