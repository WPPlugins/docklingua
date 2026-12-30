<?php

declare(strict_types=1);

namespace DockLingua\Support;

defined('ABSPATH') || exit;

/**
 * Tags and attributes for wp_kses() where markup built by the plugin is printed.
 */
final class AllowedHtml
{
    /**
     * Language switchers, including the markup expected from WPML and Polylang.
     */
    public const SWITCHER = [
        'div' => ['class' => true],
        'ul' => ['class' => true],
        'li' => ['class' => true],
        'a' => ['href' => true, 'class' => true, 'lang' => true, 'hreflang' => true, 'aria-current' => true],
        'img' => ['src' => true, 'alt' => true, 'class' => true, 'width' => true, 'height' => true],
        'span' => ['class' => true, 'lang' => true, 'aria-hidden' => true, 'style' => true],
        'label' => ['class' => true, 'for' => true],
        'select' => ['name' => true, 'id' => true, 'class' => true],
        'option' => ['value' => true, 'lang' => true, 'selected' => true, 'data-lang' => true],
    ];

    /**
     * Links to the translations of a post or a term in the admin area.
     */
    public const TRANSLATION_LINKS = [
        'a' => ['href' => true, 'class' => true, 'title' => true],
        'span' => ['class' => true, 'aria-hidden' => true],
    ];
}
