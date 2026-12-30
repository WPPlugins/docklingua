<?php

declare(strict_types=1);

namespace DockLingua\Content;

defined('ABSPATH') || exit;

final class ElementMeta
{
    /**
     * Id of the post a translation is an automatically refreshed copy of.
     */
    public const DUPLICATE_OF = '_docklingua_duplicate_of';
}
