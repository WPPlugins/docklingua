<?php

declare(strict_types=1);

namespace DockLingua\Compat\Polylang;

use DockLingua\Frontend\AlternateLinks;
use DockLingua\Language\LanguageContext;
use DockLingua\Language\LanguageRepository;
use DockLingua\Support\Module;
use Yoast\WP\SEO\Presenters\Open_Graph\Locale_Presenter;

defined('ABSPATH') || exit;

/**
 * What Polylang adds to Yoast SEO: addresses built for the language of the page, and the locales of its translations.
 */
final class PolylangYoast implements Module
{
    private const FACEBOOK_LOCALE = '/^[a-z]{2,3}_[A-Z]{2}/';

    public function __construct(
        private readonly AlternateLinks $links,
        private readonly LanguageRepository $languages,
        private readonly LanguageContext $context,
    ) {
    }

    public function register(): void
    {
        if (!defined('WPSEO_VERSION')) {
            return;
        }

        add_filter('wpseo_dynamic_permalinks_enabled', '__return_true', 999);
        add_filter('wpseo_frontend_presenters', $this->addLocaleAlternates(...));
    }

    /**
     * @param mixed $presenters
     * @return mixed
     */
    public function addLocaleAlternates(mixed $presenters): mixed
    {
        if (!is_array($presenters)) {
            return $presenters;
        }

        $result = [];

        foreach ($presenters as $presenter) {
            $result[] = $presenter;

            if ($presenter instanceof Locale_Presenter) {
                array_push($result, ...array_map(static fn (string $locale): LocaleAlternatePresenter => new LocaleAlternatePresenter($locale), $this->alternateLocales()));
            }
        }

        return $result;
    }

    /**
     * Facebook names a locale with a language and a country only, so a variant such as de_DE_formal becomes de_DE.
     *
     * @return list<string>
     */
    private function alternateLocales(): array
    {
        $locales = [];
        $current = $this->context->currentOrDefault();

        foreach ($this->links->all() as $code => $url) {
            $language = $this->languages->get($code);

            if ($url !== null && $code !== $current && $language !== null && preg_match(self::FACEBOOK_LOCALE, $language->locale, $match) === 1) {
                $locales[] = $match[0];
            }
        }

        return array_values(array_unique($locales));
    }
}
