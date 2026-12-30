<?php

declare(strict_types=1);

namespace DockLingua\Language;

use DockLingua\Settings\Settings;
use DockLingua\Support\Module;

defined('ABSPATH') || exit;

/**
 * Remembers the language of the last visited page for AJAX and REST calls that carry no language of their own.
 * The cookie is written by JavaScript, so pages stay cacheable.
 */
final class LanguageCookie implements Module
{
    public function __construct(
        private readonly LanguageContext $context,
        private readonly LanguageRepository $languages,
        private readonly Settings $settings,
    ) {
    }

    public function register(): void
    {
        if ($this->settings->enabled('browser_language_cookie')) {
            add_action('wp_enqueue_scripts', $this->enqueue(...));
        }

        add_action('admin_init', $this->rememberAdminLanguage(...));
    }

    public function enqueue(): void
    {
        wp_register_script('docklingua-cookie', false, [], DOCKLINGUA_VERSION, ['in_footer' => true]);
        wp_enqueue_script('docklingua-cookie');
        wp_add_inline_script('docklingua-cookie', sprintf(
            'document.cookie=%s+";path="+%s+";SameSite=Lax"+(location.protocol==="https:"?";Secure":"");',
            wp_json_encode(LanguageResolver::FRONT_COOKIE . '=' . $this->context->current()),
            wp_json_encode(COOKIEPATH ?: '/')
        ));
    }

    /**
     * Remembers the language chosen in the admin bar for the lists of content. Only people who work on the content see
     * that menu, and the cookie changes nothing but which language the lists show.
     */
    public function rememberAdminLanguage(): void
    {
        if (!current_user_can('edit_posts')) {
            return;
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display preference only.
        $requested = isset($_GET['lang']) && is_string($_GET['lang']) ? sanitize_key(wp_unslash($_GET['lang'])) : '';

        if (wp_doing_ajax() || headers_sent() || ($requested !== LanguageContext::ALL && !$this->languages->has($requested))) {
            return;
        }

        setcookie(LanguageResolver::ADMIN_COOKIE, $requested, [
            'expires' => time() + MONTH_IN_SECONDS,
            'path' => ADMIN_COOKIE_PATH,
            'domain' => (string) COOKIE_DOMAIN,
            'secure' => is_ssl(),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }
}
