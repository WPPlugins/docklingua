<?php

declare(strict_types=1);

namespace DockLingua\Strings;

defined('ABSPATH') || exit;

enum StringStatus: string
{
    case Complete = 'complete';

    /** The source text changed after it was translated. */
    case Outdated = 'outdated';

    case Pending = 'pending';

    /** Identical to the translation shipped in a language file, so it is never loaded separately. */
    case File = 'file';
}
