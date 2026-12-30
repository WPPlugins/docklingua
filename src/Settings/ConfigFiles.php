<?php

declare(strict_types=1);

namespace DockLingua\Settings;

use SimpleXMLElement;

defined('ABSPATH') || exit;

/**
 * Reads wpml-config.xml, the de facto standard file in which plugins and themes describe their translatable fields.
 */
final class ConfigFiles
{
    private const FILE = 'wpml-config.xml';
    public const CACHE = 'docklingua_config_files';

    private const ACTIONS = [
        'translate' => FieldRule::Translate,
        'copy' => FieldRule::Copy,
        'copy-once' => FieldRule::CopyOnce,
        'ignore' => FieldRule::Ignore,
    ];

    /**
     * @return array<string, string>
     */
    public function fieldRules(string $option): array
    {
        return $this->load()[$option] ?? [];
    }

    /**
     * @return array<string, array<string, string>>
     */
    private function load(): array
    {
        $files = $this->files();
        $signature = md5((string) wp_json_encode(array_map(static fn (string $file): array => [$file, filemtime($file)], $files)));
        $cached = get_transient(self::CACHE);

        if (is_array($cached) && ($cached['signature'] ?? '') === $signature) {
            return $cached['rules'];
        }

        $rules = [FieldPolicy::POST_FIELDS_OPTION => [], FieldPolicy::TERM_FIELDS_OPTION => []];

        foreach ($files as $file) {
            $xml = simplexml_load_file($file, SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);

            if ($xml === false) {
                continue;
            }

            $rules[FieldPolicy::POST_FIELDS_OPTION] += $this->parse($xml->{'custom-fields'}->{'custom-field'} ?? null);
            $rules[FieldPolicy::TERM_FIELDS_OPTION] += $this->parse($xml->{'custom-term-fields'}->{'custom-term-field'} ?? null);
        }

        set_transient(self::CACHE, ['signature' => $signature, 'rules' => $rules], WEEK_IN_SECONDS);

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    private function parse(?SimpleXMLElement $fields): array
    {
        $rules = [];

        foreach ($fields ?? [] as $field) {
            $rule = self::ACTIONS[(string) $field['action']] ?? null;

            if ($rule !== null) {
                $rules[trim((string) $field)] = $rule->value;
            }
        }

        return $rules;
    }

    /**
     * @return list<string>
     */
    private function files(): array
    {
        $directories = [get_stylesheet_directory(), get_template_directory()];

        foreach ((array) get_option('active_plugins', []) as $plugin) {
            $directories[] = WP_PLUGIN_DIR . '/' . dirname((string) $plugin);
        }

        $files = array_map(static fn (string $directory): string => $directory . '/' . self::FILE, array_unique($directories));

        return array_values(array_filter($files, 'is_readable'));
    }
}
