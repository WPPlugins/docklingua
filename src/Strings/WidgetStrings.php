<?php

declare(strict_types=1);

namespace DockLingua\Strings;

use DockLingua\Support\Module;

defined('ABSPATH') || exit;

/**
 * Translates titles and texts of classic widgets.
 */
final class WidgetStrings implements Module
{
    public const DOMAIN = 'Widgets';
    public const PREFIXES = ['title' => 'widget title - ', 'text' => 'widget body - '];

    public function __construct(
        private readonly StringTranslator $translator,
        private readonly StringRepository $strings,
    ) {
    }

    public function register(): void
    {
        add_filter('widget_title', $this->translate(...), 0);
        add_filter('widget_text', $this->translate(...), 0);
        add_filter('widget_update_callback', $this->registerStrings(...));
    }

    public function translate(mixed $text): mixed
    {
        return is_string($text) && $text !== '' ? $this->translator->byText(self::DOMAIN, $text) ?? $text : $text;
    }

    public function registerStrings(mixed $instance): mixed
    {
        foreach (self::PREFIXES as $field => $prefix) {
            if (is_array($instance) && !empty($instance[$field]) && is_string($instance[$field])) {
                $this->strings->register(self::DOMAIN, $prefix . md5($instance[$field]), $instance[$field]);
            }
        }

        return $instance;
    }
}
