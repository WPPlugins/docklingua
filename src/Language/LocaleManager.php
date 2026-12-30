<?php

declare(strict_types=1);

namespace DockLingua\Language;

use DockLingua\Support\Module;
use DockLingua\Support\Request;

defined('ABSPATH') || exit;

/**
 * Keeps the WordPress locale in step with the current language.
 */
final class LocaleManager implements Module
{
    public function __construct(
        private readonly LanguageContext $context,
        private readonly LanguageRepository $languages,
        private readonly Request $request,
    ) {
    }

    public function register(): void
    {
        add_filter('locale', $this->filterLocale(...), 5);
        add_filter('login_display_language_dropdown', '__return_false');
    }

    /**
     * The admin area, WP-CLI and cron use the language chosen in WordPress, or the main language when there is none.
     * Accounts with their own language are not affected.
     */
    public function filterLocale(mixed $locale): mixed
    {
        $isBackground = $this->request->isBackground();

        if ($isBackground && get_option('WPLANG')) {
            return $locale;
        }

        return $this->languages->get($isBackground ? $this->context->default() : $this->context->currentOrDefault())?->locale ?? $locale;
    }

    /**
     * Whether interface texts are temporarily shown in a language other than the one of the request.
     */
    public function isSwitched(): bool
    {
        return isset($GLOBALS['wp_locale_switcher']) && is_locale_switched();
    }

    /**
     * Runs a callback with both the content language and the interface texts switched, e.g. to build an email.
     *
     * @template T
     * @param callable(): T $callback
     * @return T
     */
    public function within(string $code, callable $callback): mixed
    {
        return $this->context->within($code, function () use ($code, $callback): mixed {
            $switched = $this->push($code);

            try {
                return $callback();
            } finally {
                if ($switched) {
                    restore_previous_locale();
                }
            }
        });
    }

    /**
     * @return bool Whether restore_previous_locale() has to be called afterwards.
     */
    public function push(string $code): bool
    {
        $locale = $this->languages->get($code)?->locale;

        return $locale !== null && switch_to_locale($locale);
    }
}
