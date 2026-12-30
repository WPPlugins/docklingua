<?php

declare(strict_types=1);

namespace DockLingua\Url;

use DockLingua\Language\LanguageRepository;
use DockLingua\Settings\Settings;

defined('ABSPATH') || exit;

/**
 * Adds, replaces and reads the language directory of URLs that belong to this site.
 */
final class UrlConverter
{
    private const UNTRANSLATED_PATHS = ['/wp-content/', '/wp-includes/', '/wp-admin/', '/wp-login.php', '/wp-cron.php', '/xmlrpc.php'];

    public function __construct(
        private readonly LanguageRepository $languages,
        private readonly Settings $settings,
    ) {
    }

    public function root(): string
    {
        return untrailingslashit((string) get_option('home'));
    }

    public function home(string $code): string
    {
        return $this->root() . $this->directory($code) . '/';
    }

    /**
     * Path prefix of a language, empty when the default language lives in the root directory.
     */
    public function directory(string $code): string
    {
        $inRoot = $code === $this->languages->default() && !$this->settings->enabled('default_in_directory');

        return $inRoot ? '' : '/' . $code;
    }

    public function languageFromPath(string $relativePath): ?string
    {
        $segment = explode('/', ltrim($relativePath, '/'))[0];

        return $segment !== '' && $this->languages->has($segment) ? $segment : null;
    }

    public function languageFromUrl(string $url): ?string
    {
        $relative = $this->relative($url);

        return $relative === null ? null : $this->languageFromPath((string) strtok($relative, '?#'));
    }

    public function convert(string $url, string $code): string
    {
        $relative = $this->relative($url);

        if ($relative === null) {
            return $url;
        }

        $length = strcspn($relative, '?#');
        $path = $this->withoutDirectory(substr($relative, 0, $length));

        foreach (self::UNTRANSLATED_PATHS as $untranslated) {
            if (str_starts_with($path, $untranslated)) {
                return $url;
            }
        }

        $base = substr($url, 0, strlen($url) - strlen($relative));

        return $base . $this->withDirectory($path, $code) . substr($relative, $length);
    }

    /**
     * Converts an address without a host, such as the one home_url('/', 'relative') returns.
     */
    public function convertPath(string $path, string $code): string
    {
        $home = untrailingslashit((string) wp_parse_url($this->root(), PHP_URL_PATH));

        return $home . $this->withDirectory($this->withoutDirectory(substr($path, strlen($home))), $code);
    }

    /**
     * Part of the URL after the home address, or null for foreign URLs.
     */
    private function relative(string $url): ?string
    {
        $pattern = '#^(?:https?:)?//' . preg_quote((string) preg_replace('#^https?://#', '', $this->root()), '#') . '(?=[/?\#]|$)#i';

        return preg_match($pattern, $url, $match) === 1 ? substr($url, strlen($match[0])) : null;
    }

    private function withoutDirectory(string $path): string
    {
        $language = $this->languageFromPath($path);

        return $language === null ? $path : substr($path, strlen($language) + 1);
    }

    private function withDirectory(string $path, string $code): string
    {
        $directory = $this->directory($code);

        return $path === '' && $directory !== '' ? $directory . '/' : $directory . $path;
    }
}
