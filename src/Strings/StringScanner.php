<?php

declare(strict_types=1);

namespace DockLingua\Strings;

use FilesystemIterator;
use RecursiveCallbackFilterIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

defined('ABSPATH') || exit;

/**
 * Finds texts passed to WordPress translation functions in the code of themes and plugins.
 */
final class StringScanner
{
    /** How many texts come first, then the positions of the context and the domain among the arguments. */
    private const FUNCTIONS = [
        '__' => [1, null, 1],
        '_e' => [1, null, 1],
        'esc_html__' => [1, null, 1],
        'esc_html_e' => [1, null, 1],
        'esc_attr__' => [1, null, 1],
        'esc_attr_e' => [1, null, 1],
        '_x' => [1, 1, 2],
        '_ex' => [1, 1, 2],
        'esc_html_x' => [1, 1, 2],
        'esc_attr_x' => [1, 1, 2],
        '_n' => [2, null, 3],
        '_nx' => [2, 3, 4],
        '_n_noop' => [2, null, 2],
        '_nx_noop' => [2, 2, 3],
    ];

    private const SKIPPED_DIRECTORIES = ['vendor', 'node_modules', 'tests', 'languages', '.git'];

    /** Texts in the code do not belong to any of the site languages, so they can be translated into all of them. */
    private const CODE_LANGUAGE = '';

    public function __construct(private readonly StringRepository $strings)
    {
    }

    /**
     * @return array<string, array{label: string, path: string}>
     */
    public function targets(): array
    {
        $targets = [];

        foreach (array_unique([get_stylesheet(), get_template()]) as $slug) {
            $theme = wp_get_theme($slug);
            $targets['theme:' . $slug] = ['label' => (string) $theme->get('Name'), 'path' => $theme->get_stylesheet_directory()];
        }

        $active = (array) get_option('active_plugins', []);

        if (!function_exists('get_plugins')) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }

        foreach (array_intersect_key(get_plugins(), array_flip($active)) as $file => $header) {
            if ($file !== plugin_basename(DOCKLINGUA_FILE)) {
                $path = WP_PLUGIN_DIR . '/' . $file;
                $targets['plugin:' . $file] = ['label' => (string) $header['Name'], 'path' => dirname($file) === '.' ? $path : dirname($path)];
            }
        }

        return $targets;
    }

    /**
     * @return int Number of texts that were not known before.
     */
    public function scan(string $target): int
    {
        $before = array_sum($this->strings->domains());

        foreach ($this->files($this->targets()[$target]['path'] ?? '') as $file) {
            foreach ($this->extract((string) file_get_contents($file)) as [$text, $context, $domain]) {
                if ($this->strings->find($domain, md5($text), $context) === null) {
                    $this->strings->register($domain, md5($text), $text, self::CODE_LANGUAGE, $context);
                }
            }
        }

        return array_sum($this->strings->domains()) - $before;
    }

    /**
     * @return list<array{string, string, string}> Text, context and domain.
     */
    public function extract(string $code): array
    {
        $tokens = array_values(array_filter(token_get_all($code), static fn (array|string $token): bool => !is_array($token) || !in_array($token[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)));
        $found = [];

        foreach ($tokens as $index => $token) {
            $rule = is_array($token) && $token[0] === T_STRING ? self::FUNCTIONS[$token[1]] ?? null : null;

            if ($rule === null || ($tokens[$index + 1] ?? '') !== '(') {
                continue;
            }

            [$texts, $contextPosition, $domainPosition] = $rule;
            $arguments = $this->literalArguments($tokens, $index + 2);
            $context = $contextPosition === null ? '' : $arguments[$contextPosition] ?? null;

            for ($i = 0; $i < $texts && $context !== null; $i++) {
                if (($arguments[$i] ?? '') !== '') {
                    $found[] = [$arguments[$i], $context, $arguments[$domainPosition] ?? 'default'];
                }
            }
        }

        return $found;
    }

    /**
     * Arguments of a function call; null stands for anything that is not a plain string.
     *
     * @param list<array{int, string, int}|string> $tokens
     * @return list<string|null>
     */
    private function literalArguments(array $tokens, int $position): array
    {
        $arguments = [];
        $current = [];

        for ($depth = 1; isset($tokens[$position]); $position++) {
            $token = $tokens[$position];
            $depth += in_array($token, ['(', '['], true) ? 1 : (in_array($token, [')', ']'], true) ? -1 : 0);

            if ($depth === 0 || ($depth === 1 && $token === ',')) {
                $arguments[] = count($current) === 1 && is_array($current[0]) && $current[0][0] === T_CONSTANT_ENCAPSED_STRING ? $this->unquote($current[0][1]) : null;
                $current = [];
            } else {
                $current[] = $token;
            }

            if ($depth === 0) {
                break;
            }
        }

        return $arguments;
    }

    private function unquote(string $literal): string
    {
        $content = substr($literal, 1, -1);

        return $literal[0] === "'" ? str_replace(["\\'", '\\\\'], ["'", '\\'], $content) : stripcslashes($content);
    }

    /**
     * @return iterable<string>
     */
    private function files(string $path): iterable
    {
        if (is_file($path)) {
            yield $path;
        }

        if (!is_dir($path)) {
            return;
        }

        $directories = new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS);
        $filtered = new RecursiveCallbackFilterIterator($directories, static fn (SplFileInfo $file): bool => !in_array($file->getFilename(), self::SKIPPED_DIRECTORIES, true));

        foreach (new RecursiveIteratorIterator($filtered) as $file) {
            if ($file->getExtension() === 'php') {
                yield $file->getPathname();
            }
        }
    }
}
