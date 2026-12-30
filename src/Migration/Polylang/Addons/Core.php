<?php

declare(strict_types=1);

namespace DockLingua\Migration\Polylang\Addons;

use DockLingua\Database\ElementType;
use DockLingua\Migration\Polylang\PolylangData;
use DockLingua\Migration\Polylang\Steps\ContentSettingsStep;
use DockLingua\Migration\Polylang\Steps\ElementsStep;
use DockLingua\Migration\Polylang\Steps\LanguagesStep;
use DockLingua\Migration\Polylang\Steps\MenusStep;
use DockLingua\Migration\Polylang\Steps\OptionStringsStep;
use DockLingua\Migration\Polylang\Steps\StringsStep;
use DockLingua\Migration\SourceAddon;

defined('ABSPATH') || exit;

final class Core implements SourceAddon
{
    public const SLUG = 'polylang';

    public function __construct(
        private readonly PolylangData $data,
        private readonly LanguagesStep $languages,
        private readonly ContentSettingsStep $contentSettings,
        private readonly MenusStep $menus,
        private readonly OptionStringsStep $options,
        private readonly StringsStep $strings,
    ) {
    }

    public function slug(): string
    {
        return self::SLUG;
    }

    public function purpose(): string
    {
        return __('Languages, translated content, menus, language URLs, string translations, hreflang tags and the language switcher.', 'docklingua');
    }

    public function steps(): array
    {
        if (!$this->data->isComplete()) {
            return [];
        }

        return [
            $this->languages,
            $this->contentSettings,
            new ElementsStep($this->data, ElementType::Post),
            new ElementsStep($this->data, ElementType::Term),
            $this->menus,
            $this->options,
            $this->strings,
        ];
    }
}
