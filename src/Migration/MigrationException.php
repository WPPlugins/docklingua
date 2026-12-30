<?php

declare(strict_types=1);

namespace DockLingua\Migration;

use RuntimeException;

defined('ABSPATH') || exit;

/**
 * Its message is shown to the administrator.
 */
final class MigrationException extends RuntimeException
{
}
