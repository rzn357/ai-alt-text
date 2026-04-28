<?php
/**
 * Plugin Name: AI Alt Text
 * Description: Generates alt texts for images using OpenAI. Supports Polylang: can configure creation of new language versions or processing only existing ones. Has built-in rate limit handling with automatic retries.
 * Version: 1.0.0
 * Author: Nazar356
 *
 * Text Domain: ai-alt-text
 * Domain Path: /languages
 *
 * Requires Plugins:
 *
 * @package AAT
 */

defined( 'ABSPATH' ) || exit;

define( 'AAT_VERSION', '1.0.0' );
define( 'AAT_TEXT_DOMAIN', 'ai-alt-text' );
define( 'AAT_PLUGIN_FILE', __FILE__ );
define( 'AAT_PLUGIN_DIR_PATH', plugin_dir_path( __FILE__ ) );
define( 'AAT_PLUGIN_DIR_URL', plugin_dir_url( __FILE__ ) );

require_once 'inc/class-autoloader.php';
require_once 'vendor/autoload.php';

use AAT\Autoloader;
use AAT\Ai_Alt_Text;

// Init classes autoloader.
new Autoloader();

// Run plugin.
$GLOBALS[ Ai_Alt_Text::$plugin_prefix_lowercase ] = new Ai_Alt_Text(); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
