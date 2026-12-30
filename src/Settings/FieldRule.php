<?php

declare(strict_types=1);

namespace DockLingua\Settings;

defined('ABSPATH') || exit;

enum FieldRule: string
{
    case Ignore = 'ignore';
    case Copy = 'copy';
    case CopyOnce = 'copy_once';
    case Translate = 'translate';
}
