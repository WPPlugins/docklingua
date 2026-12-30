<?php

declare(strict_types=1);

namespace DockLingua\Strings;

use DockLingua\Language\LocaleManager;
use DockLingua\Support\Module;
use DockLingua\Support\Request;

defined('ABSPATH') || exit;

/**
 * Translates texts kept in options, such as the site title, email subjects or button labels of plugins.
 */
final class OptionStrings implements Module
{
    /**
     * Map of option names to true, or to a nested list of translatable keys.
     */
    public const OPTION = 'docklingua_option_strings';

    private const DOMAIN_PREFIX = 'admin_texts_';
    private const SITE_DOMAIN = 'WP';
    private const SITE_STRINGS = ['blogname' => 'Blog Title', 'blogdescription' => 'Tagline'];

    private bool $paused = false;

    public function __construct(
        private readonly StringTranslator $translator,
        private readonly StringRepository $strings,
        private readonly LocaleManager $locales,
        private readonly Request $request,
    ) {
    }

    public static function domain(string $option): string
    {
        return self::DOMAIN_PREFIX . $option;
    }

    /**
     * Name of the string kept under the given keys of an option, e.g. "[option][group]key".
     *
     * @param list<string> $keys
     */
    public static function name(string $option, array $keys): string
    {
        $name = '';

        foreach ($keys as $key) {
            $name = self::childPath($name, $option, $key);
        }

        return $name === '' ? $option : $name;
    }

    /**
     * Site title and tagline have names of their own.
     *
     * @return array{0: string, 1: string}|null Domain and name.
     */
    public static function siteString(string $option): ?array
    {
        return isset(self::SITE_STRINGS[$option]) ? [self::SITE_DOMAIN, self::SITE_STRINGS[$option]] : null;
    }

    public function register(): void
    {
        foreach (self::SITE_STRINGS as $option => $name) {
            add_filter("option_{$option}", fn (mixed $value): mixed => $this->isActive() ? $this->translator->byName(self::SITE_DOMAIN, $name) ?? $value : $value);
            add_action("update_option_{$option}", fn (mixed $old, mixed $value): int => $this->strings->register(self::SITE_DOMAIN, $name, (string) $value), 10, 2);
        }

        foreach ($this->options() as $option => $keys) {
            add_filter("option_{$option}", fn (mixed $value): mixed => $this->isActive() ? $this->translate($value, $option) : $value);
            add_action("update_option_{$option}", fn (mixed $old, mixed $value) => $this->registerStrings($value, $keys, $option), 10, 2);
        }
    }

    /**
     * Value of an option as it was saved, before translation.
     */
    public function original(string $option): mixed
    {
        $this->paused = true;

        try {
            return get_option($option);
        } finally {
            $this->paused = false;
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function options(): array
    {
        $options = get_option(self::OPTION, []);

        return is_array($options) ? $options : [];
    }

    private function isActive(): bool
    {
        return !$this->paused && ($this->request->isVisitorFacing() || $this->locales->isSwitched());
    }

    private function translate(mixed $value, string $option, string $path = ''): mixed
    {
        if (is_array($value)) {
            foreach ($value as $key => $item) {
                $value[$key] = $this->translate($item, $option, self::childPath($path, $option, (string) $key));
            }

            return $value;
        }

        if (!is_string($value) || $value === '') {
            return $value;
        }

        return $this->translator->byName(self::domain($option), $path === '' ? $option : $path) ?? $value;
    }

    private function registerStrings(mixed $value, mixed $keys, string $option, string $path = ''): void
    {
        if (is_array($value) && is_array($keys)) {
            foreach (array_intersect_key($value, $keys) as $key => $item) {
                $this->registerStrings($item, $keys[$key], $option, self::childPath($path, $option, (string) $key));
            }

            return;
        }

        if (is_string($value) && $value !== '') {
            $this->strings->register(self::domain($option), $path === '' ? $option : $path, $value);
        }
    }

    /**
     * Builds names such as "[option][group]key".
     */
    private static function childPath(string $path, string $option, string $key): string
    {
        if ($path === '') {
            return "[{$option}]{$key}";
        }

        $position = (int) strrpos($path, ']') + 1;

        return substr($path, 0, $position) . '[' . substr($path, $position) . ']' . $key;
    }
}
