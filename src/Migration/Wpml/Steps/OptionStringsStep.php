<?php

declare(strict_types=1);

namespace DockLingua\Migration\Wpml\Steps;

use DockLingua\Migration\SingleStep;
use DockLingua\Strings\OptionStrings;

defined('ABSPATH') || exit;

final class OptionStringsStep extends SingleStep
{
    private const SOURCE_OPTION = '_icl_admin_option_names';

    public function id(): string
    {
        return 'option_strings';
    }

    public function label(): string
    {
        return __('Translatable settings', 'docklingua');
    }

    public function description(): string
    {
        return __('List of plugin and theme settings whose texts are translated, e.g. email subjects and button labels.', 'docklingua');
    }

    public function total(): int
    {
        return count((array) get_option(self::SOURCE_OPTION, []));
    }

    protected function import(): void
    {
        update_option(OptionStrings::OPTION, $this->normalize((array) get_option(self::SOURCE_OPTION, [])), true);
    }

    /**
     * @param array<mixed> $options
     * @return array<mixed>
     */
    private function normalize(array $options): array
    {
        return array_map(fn (mixed $keys): mixed => is_array($keys) ? $this->normalize($keys) : true, $options);
    }
}
