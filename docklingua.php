<?php
/**
 * Plugin Name:       DockLingua
 * Description:       Multilingual content, strings, URLs and WooCommerce in one plugin, with a one-click migration from your current translation plugins.
 * Version:           1.0.0
 * Requires at least: 6.8
 * Requires PHP:      8.1
 * Author:            Dock
 * Author URI:        https://dock.eu
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       docklingua
 * Domain Path:       /languages
 */

defined('ABSPATH') || exit;

define('DOCKLINGUA_VERSION', '1.0.0');
define('DOCKLINGUA_FILE', __FILE__);
define('DOCKLINGUA_DIR', plugin_dir_path(__FILE__));

require_once DOCKLINGUA_DIR . 'src/Autoloader.php';

DockLingua\Autoloader::register(DOCKLINGUA_DIR . 'src/');
DockLingua\Plugin::instance()->boot();
