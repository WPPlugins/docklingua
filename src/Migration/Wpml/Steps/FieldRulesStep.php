<?php

declare(strict_types=1);

namespace DockLingua\Migration\Wpml\Steps;

use DockLingua\Migration\SingleStep;
use DockLingua\Migration\Wpml\WpmlData;
use DockLingua\Settings\FieldPolicy;
use DockLingua\Settings\FieldRule;

defined('ABSPATH') || exit;

final class FieldRulesStep extends SingleStep
{
    private const RULES = [
        0 => FieldRule::Ignore,
        1 => FieldRule::Copy,
        2 => FieldRule::Translate,
        3 => FieldRule::CopyOnce,
    ];

    public function __construct(
        private readonly WpmlData $data,
        private readonly FieldPolicy $policy,
    ) {
    }

    public function id(): string
    {
        return 'field_rules';
    }

    public function label(): string
    {
        return __('Custom field rules', 'docklingua');
    }

    public function description(): string
    {
        return __('Which custom fields are translated, copied to translations or left alone.', 'docklingua');
    }

    public function total(): int
    {
        return count($this->source('custom_fields_translation')) + count($this->source('custom_term_fields_translation'));
    }

    protected function import(): void
    {
        $this->policy->save(FieldPolicy::POST_FIELDS_OPTION, $this->convert($this->source('custom_fields_translation')));
        $this->policy->save(FieldPolicy::TERM_FIELDS_OPTION, $this->convert($this->source('custom_term_fields_translation')));
    }

    /**
     * @return array<string, mixed>
     */
    private function source(string $key): array
    {
        $management = (array) $this->data->setting('translation-management', []);

        return (array) ($management[$key] ?? []);
    }

    /**
     * @param array<string, mixed> $rules
     * @return array<string, string>
     */
    private function convert(array $rules): array
    {
        return array_map(static fn (mixed $rule): string => (self::RULES[(int) $rule] ?? FieldRule::Ignore)->value, $rules);
    }
}
