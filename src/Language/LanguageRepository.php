<?php

declare(strict_types=1);

namespace DockLingua\Language;

use DockLingua\Settings\Settings;

defined('ABSPATH') || exit;

final class LanguageRepository
{
    /** @var array<string, Language>|null */
    private ?array $languages = null;
    private bool $hasHidden = false;
    private bool $findingUser = false;

    public function __construct(private readonly Settings $settings)
    {
        add_action('docklingua_settings_updated', function (): void {
            $this->languages = null;
        });
    }

    /**
     * Languages in display order, keyed by code. Hidden ones are left out unless the user works on the content.
     *
     * @return array<string, Language>
     */
    public function all(): array
    {
        if ($this->languages === null) {
            $this->languages = [];

            foreach ((array) $this->settings->get('languages') as $code => $data) {
                $this->languages[(string) $code] = Language::fromArray((string) $code, (array) $data);
            }

            $this->hasHidden = array_filter($this->languages, static fn (Language $language): bool => $language->hidden) !== [];
        }

        if (!$this->hasHidden || $this->seesHidden()) {
            return $this->languages;
        }

        return array_filter($this->languages, static fn (Language $language): bool => !$language->hidden);
    }

    /**
     * @return list<string>
     */
    public function codes(): array
    {
        return array_map('strval', array_keys($this->all()));
    }

    public function has(string $code): bool
    {
        return isset($this->all()[$code]);
    }

    public function get(string $code): ?Language
    {
        return $this->all()[$code] ?? null;
    }

    public function default(): string
    {
        return (string) $this->settings->get('default_language');
    }

    public function byLocale(string $locale): ?Language
    {
        foreach ($this->all() as $language) {
            if ($language->locale === $locale) {
                return $language;
            }
        }

        $prefix = strtok($locale, '_');

        foreach ($this->all() as $language) {
            if (strtok($language->locale, '_') === $prefix) {
                return $language;
            }
        }

        return null;
    }

    /**
     * Staff see hidden languages, and so do commands run without a user. Finding the user may build URLs, which ask
     * for the languages again; until the user is known, hidden languages stay hidden.
     */
    public function seesHidden(): bool
    {
        if (!function_exists('wp_get_current_user') || $this->findingUser) {
            return !function_exists('wp_get_current_user') && defined('WP_CLI') && WP_CLI;
        }

        $this->findingUser = true;

        try {
            return current_user_can('edit_posts') || (defined('WP_CLI') && WP_CLI && !is_user_logged_in());
        } finally {
            $this->findingUser = false;
        }
    }

    /**
     * @return array<string, array<string, mixed>> Languages that can be added, keyed by code.
     */
    public function catalogue(): array
    {
        return array_column(require DOCKLINGUA_DIR . 'data/languages.php', null, 'code');
    }
}
