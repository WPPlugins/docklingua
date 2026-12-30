<?php

declare(strict_types=1);

namespace DockLingua\Database;

defined('ABSPATH') || exit;

enum ElementType: string
{
    case Post = 'post';
    case Term = 'term';
    case Comment = 'comment';
}
