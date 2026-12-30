<?php

declare(strict_types=1);

namespace DockLingua\Support;

defined('ABSPATH') || exit;

/**
 * Read-only view of the current HTTP request.
 */
final class Request
{
    private const REST_NAMESPACE = 'docklingua/v1';

    private ?bool $rest = null;

    /**
     * Path and query of the request, sanitized as a URL: percent-encoded characters of translated addresses are kept.
     */
    public function uri(): string
    {
        return isset($_SERVER['REQUEST_URI']) && is_string($_SERVER['REQUEST_URI']) ? esc_url_raw(wp_unslash($_SERVER['REQUEST_URI'])) : '';
    }

    public function path(): string
    {
        return strtok($this->uri(), '?#') ?: '';
    }

    public function referer(): string
    {
        return isset($_SERVER['HTTP_REFERER']) ? esc_url_raw(wp_unslash($_SERVER['HTTP_REFERER'])) : '';
    }

    /**
     * Language codes and element ids are only used to pick what to display, so no nonce is involved here.
     */
    public function param(string $name): string
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        return isset($_REQUEST[$name]) && is_scalar($_REQUEST[$name]) ? sanitize_text_field(wp_unslash((string) $_REQUEST[$name])) : '';
    }

    public function cookie(string $name): string
    {
        return isset($_COOKIE[$name]) && is_string($_COOKIE[$name]) ? sanitize_key(wp_unslash($_COOKIE[$name])) : '';
    }

    public function isRead(): bool
    {
        $method = isset($_SERVER['REQUEST_METHOD']) ? sanitize_key(wp_unslash($_SERVER['REQUEST_METHOD'])) : 'get';

        return in_array($method, ['get', 'head'], true);
    }

    public function isCli(): bool
    {
        return defined('WP_CLI') && WP_CLI;
    }

    public function isAjax(): bool
    {
        return wp_doing_ajax();
    }

    public function isFrontAjax(): bool
    {
        return $this->isAjax() && !str_contains($this->referer(), '/wp-admin/');
    }

    public function isAdminScreen(): bool
    {
        return is_admin() && !$this->isFrontAjax();
    }

    /**
     * Requests of the staff and of the server, which are not tied to the language of any page.
     */
    public function isBackground(): bool
    {
        return $this->isAdminScreen() || $this->isCli() || wp_doing_cron();
    }

    public function isRest(): bool
    {
        if ($this->rest === null) {
            $segments = explode('/', trim($this->relativePath(), '/'));
            $prefix = rest_get_url_prefix();
            $this->rest = (!is_admin() && $this->param('rest_route') !== '') || $segments[0] === $prefix || ($segments[1] ?? '') === $prefix;
        }

        return $this->rest;
    }

    /**
     * Requests that may load a plugin which was inactive when the request started.
     */
    public function isPluginManagement(): bool
    {
        if ($this->isCli()) {
            return in_array('plugin', (array) ($GLOBALS['argv'] ?? []), true);
        }

        if ($this->isRest()) {
            return (bool) preg_match('#/wp/v2/plugins|/' . self::REST_NAMESPACE . '/migration#', $this->param('rest_route') ?: $this->path());
        }

        return is_admin() && (
            in_array(basename($this->path()), ['plugins.php', 'plugin-install.php', 'update.php', 'update-core.php'], true)
            || ($this->isAjax() && in_array($this->param('action'), ['activate-plugin', 'install-plugin', 'update-plugin'], true))
        );
    }

    public function isFront(): bool
    {
        return !is_admin() && !$this->isRest() && !$this->isCli() && !wp_doing_cron();
    }

    /**
     * Pages and the AJAX calls they make, where visitors must get content in one language.
     */
    public function isVisitorFacing(): bool
    {
        return $this->isFront() || $this->isFrontAjax();
    }

    /**
     * Request path without the directory WordPress is installed in.
     */
    public function relativePath(): string
    {
        $home = rtrim((string) wp_parse_url((string) get_option('home'), PHP_URL_PATH), '/');
        $path = $this->path();

        return $home !== '' && str_starts_with($path, $home . '/') ? substr($path, strlen($home)) : $path;
    }
}
