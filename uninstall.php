<?php
/**
 * AI Alt Text Uninstall.
 *
 * @package AAT\Uninstaller
 */

defined( 'ABSPATH' ) || exit;

/**
 * If uninstall not called from WordPress, then exit.
 */
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

define( 'AAT_PLUGIN_FILE', __FILE__ );

require_once 'inc/class-autoloader.php';
require_once 'vendor/autoload.php';

use AAT\Ai_Alt_Text;

/**
 * Delete plugin options and data.
 */
delete_option( Ai_Alt_Text::$plugin_prefix_lowercase . '_' . Ai_Alt_Text::$plugin_option_name );
