<?php

declare(strict_types=1);

namespace DockLingua\Settings;

defined('ABSPATH') || exit;

enum TranslationMode: string
{
    case None = 'none';
    case Translate = 'translate';
    case Fallback = 'fallback';

    public function isTranslatable(): bool
    {
        return $this !== self::None;
    }
}
