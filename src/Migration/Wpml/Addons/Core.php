<?php

declare(strict_types=1);

namespace DockLingua\Migration\Wpml\Addons;

use DockLingua\Database\ElementType;
use DockLingua\Migration\Wpml\Steps\ContentSettingsStep;
use DockLingua\Migration\Wpml\Steps\DuplicatesStep;
use DockLingua\Migration\Wpml\Steps\ElementsStep;
use DockLingua\Migration\Wpml\Steps\FieldRulesStep;
use DockLingua\Migration\Wpml\Steps\LanguagesStep;
use DockLingua\Migration\Wpml\WpmlAddon;
use DockLingua\Migration\Wpml\WpmlData;

defined('ABSPATH') || exit;

final class Core implements WpmlAddon
{
    public const SLUG = 'sitepress-multilingual-cms';

    public function __construct(
        private readonly WpmlData $data,
        private readonly LanguagesStep $languages,
        private readonly ContentSettingsStep $contentSettings,
        private readonly FieldRulesStep $fieldRules,
        private readonly DuplicatesStep $duplicates,
    ) {
    }

    public function slug(): string
    {
        return self::SLUG;
    }

    public function purpose(): string
    {
        return __('Languages, translated content, menus, language URLs, redirects, hreflang tags and the language switcher.', 'docklingua');
    }

    public function steps(): array
    {
        if (!$this->data->isComplete()) {
            return [];
        }

        return [
            $this->languages,
            $this->contentSettings,
            $this->fieldRules,
            new ElementsStep($this->data, ElementType::Post),
            new ElementsStep($this->data, ElementType::Term),
            new ElementsStep($this->data, ElementType::Comment),
            $this->duplicates,
        ];
    }
}
