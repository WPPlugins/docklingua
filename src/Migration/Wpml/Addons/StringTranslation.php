<?php

declare(strict_types=1);

namespace DockLingua\Migration\Wpml\Addons;

use DockLingua\Migration\Wpml\Steps\GeneratedFilesStep;
use DockLingua\Migration\Wpml\Steps\OptionStringsStep;
use DockLingua\Migration\Wpml\Steps\StringsStep;
use DockLingua\Migration\Wpml\Steps\StringTranslationsStep;
use DockLingua\Migration\Wpml\WpmlAddon;
use DockLingua\Migration\Wpml\WpmlData;

defined('ABSPATH') || exit;

final class StringTranslation implements WpmlAddon
{
    public function __construct(
        private readonly WpmlData $data,
        private readonly StringsStep $strings,
        private readonly StringTranslationsStep $translations,
        private readonly GeneratedFilesStep $generatedFiles,
        private readonly OptionStringsStep $options,
    ) {
    }

    public function slug(): string
    {
        return 'wpml-string-translation';
    }

    public function purpose(): string
    {
        return __('Translations of theme, plugin, email and settings texts, and of URL slugs.', 'docklingua');
    }

    public function steps(): array
    {
        return $this->data->hasTable('strings') && $this->data->hasTable('string_translations')
            ? [$this->strings, $this->translations, $this->generatedFiles, $this->options]
            : [];
    }
}
