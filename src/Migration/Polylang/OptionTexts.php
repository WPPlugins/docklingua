<?php

declare(strict_types=1);

namespace DockLingua\Migration\Polylang;

defined('ABSPATH') || exit;

/**
 * Finds the texts Polylang translates in an option, described by a tree of keys in which "*" matches any part of a key.
 */
final class OptionTexts
{
    /**
     * Value as saved, without the filters that translate it.
     */
    public function raw(string $option): mixed
    {
        global $wpdb;

        $value = $wpdb->get_var($wpdb->prepare('SELECT option_value FROM %i WHERE option_name = %s', $wpdb->options, $option)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Read once, without filters.

        return $value === null ? null : maybe_unserialize($value);
    }

    /**
     * @param mixed        $keys True, or a tree of keys.
     * @param list<string> $path
     * @return list<array{0: list<string>, 1: string}> Keys leading to each text, and the text.
     */
    public function texts(mixed $value, mixed $keys, array $path = []): array
    {
        if (is_object($value)) {
            $value = get_object_vars($value);
        }

        if (is_scalar($value)) {
            return (string) $value === '' ? [] : [[$path, (string) $value]];
        }

        if (!is_array($value)) {
            return [];
        }

        $texts = [];

        foreach ($value as $key => $item) {
            $child = is_array($keys) && $keys !== [] ? $this->childKeys($keys, (string) $key) : $keys;

            if ($child !== null) {
                $texts[] = $this->texts($item, $child, [...$path, (string) $key]);
            }
        }

        return array_merge([], ...$texts);
    }

    /**
     * Turns the keys of found texts into the tree DockLingua keeps for translated options.
     *
     * @param list<array{0: list<string>, 1: string}> $texts
     */
    public function tree(array $texts): mixed
    {
        $tree = [];

        foreach ($texts as [$path]) {
            if ($path === []) {
                return true;
            }

            $node = &$tree;

            foreach ($path as $key) {
                $node = &$node[$key];
            }

            $node = true;
            unset($node);
        }

        return $tree;
    }

    /**
     * @param array<mixed> $keys
     */
    private function childKeys(array $keys, string $key): mixed
    {
        if (array_key_exists($key, $keys)) {
            return $keys[$key];
        }

        foreach ($keys as $pattern => $child) {
            $pattern = (string) $pattern;

            if (str_contains($pattern, '*') && preg_match('/^' . str_replace('\*', '.*', preg_quote($pattern, '/')) . '$/', $key) === 1) {
                return $child;
            }
        }

        return null;
    }
}
