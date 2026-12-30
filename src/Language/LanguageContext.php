<?php

declare(strict_types=1);

namespace DockLingua\Language;

defined('ABSPATH') || exit;

/**
 * Holds the language the current request works in.
 */
final class LanguageContext
{
    public const ALL = 'all';

    private ?string $current = null;

    public function __construct(
        private readonly LanguageRepository $languages,
        private readonly LanguageResolver $resolver,
    ) {
    }

    public function current(): string
    {
        return $this->current ??= $this->resolver->resolve();
    }

    /**
     * Same as current(), with "all languages" narrowed down to the default one.
     */
    public function currentOrDefault(): string
    {
        return $this->isAll() ? $this->default() : $this->current();
    }

    public function default(): string
    {
        return $this->languages->default();
    }

    public function isDefault(): bool
    {
        return $this->current() === $this->default();
    }

    public function isAll(): bool
    {
        return $this->current() === self::ALL;
    }

    /**
     * @param string|null $code Null brings back the language of the request.
     */
    public function switchTo(?string $code): void
    {
        $previous = $this->current();
        $next = $code ?? $this->resolver->resolve();

        if ($next !== self::ALL && !$this->languages->has($next)) {
            $next = $this->default();
        }

        $this->current = $next;

        if ($next !== $previous) {
            do_action('docklingua_language_switched', $next, $previous);
        }
    }

    /**
     * @template T
     * @param callable(): T $callback
     * @return T
     */
    /**
     * Runs the callback in the given language, or in the current one when no language is given.
     */
    public function withinIfGiven(mixed $code, callable $callback): mixed
    {
        return is_string($code) && $code !== '' ? $this->within($code, $callback) : $callback();
    }

    public function within(string $code, callable $callback): mixed
    {
        $previous = $this->current();
        $this->switchTo($code);

        try {
            return $callback();
        } finally {
            $this->switchTo($previous);
        }
    }
}
