<?php

declare(strict_types=1);

use DockLingua\Autoloader;
use DockLingua\Uninstaller;

defined('WP_UNINSTALL_PLUGIN') || exit;

require_once __DIR__ . '/src/Autoloader.php';

Autoloader::register(__DIR__ . '/src/');
(new Uninstaller())->run();
