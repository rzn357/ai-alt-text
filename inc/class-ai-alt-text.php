<?php
/**
 * AI Alt Text setup.
 *
 * @package AAT\Classes
 */

namespace AAT;

use AAT\Integrations\Acf\Acf;
use AAT\Integrations\Polylang;
use AAT\Integrations\Yoast_SEO;

defined( 'ABSPATH' ) || exit;

/**
 * Main Class.
 */
class Ai_Alt_Text {

	/**
	 * Plugin prefix.
	 *
	 * @var string
	 */
	public static $plugin_prefix = 'AAT';

	/**
	 * Plugin prefix in lowercase.
	 *
	 * @var string
	 */
	public static $plugin_prefix_lowercase = 'aat';

	/**
	 * Plugin's options array name.
	 *
	 * @var string
	 */
	public static $plugin_option_name = 'settings';

	/**
	 * WordPress option key for plugin settings.
	 */
	const OPT_KEY = 'aat_settings';

	/**
	 * Nonce action for settings form.
	 */
	const NONCE_ACTION = 'aat_nonce';

	/**
	 * Nonce action for bulk AJAX operations.
	 */
	const BULK_NONCE = 'aat_bulk_nonce';

	/**
	 * Settings page slug.
	 */
	const PAGE_SLUG = 'aat-settings';

	/**
	 * Transient key for storing admin error/success messages.
	 */
	const ERROR_TRANSIENT = 'aat_errors';

	/**
	 * Option key for storing bulk generation progress.
	 */
	const PROGRESS_OPTION = 'aat_bulk_progress';

	/**
	 * WordPress cron hook name for batch processing.
	 */
	const CRON_HOOK = 'aat_process_batch';

	/**
	 * Enable/Disable debug mode.
	 *
	 * @var bool
	 */
	private $debug = false;

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->debug = false;
		$this->init_hooks();
		$this->load_components();
	}

	/**
	 * Hook into actions and filters.
	 *
	 * @return void
	 */
	private function init_hooks() {
		register_activation_hook( AAT_PLUGIN_FILE, array( $this, 'activate' ) );
		register_deactivation_hook( AAT_PLUGIN_FILE, array( $this, 'deactivate' ) );

		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_scripts' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_scripts' ) );
		add_action( 'add_attachment', array( 'AAT\Generator', 'maybe_generate_on_upload' ), 20 );
	}

	/**
	 * Load components.
	 *
	 * @return void
	 */
	private function load_components() {
		new Ajax();
		new Acf();
		new Polylang();
		new Yoast_SEO();
		new Admin();
		new Cron();
	}

	/**
	 * Return default plugin option values.
	 *
	 * @return array
	 */
	public static function default_options() {
		return array(
			'api_key'             => '',
			'model'               => 'gpt-4o-mini',
			'max_chars'           => 120,
			'auto_on_upload'      => 0,
			'image_detail'        => 'auto',
			'create_translations' => 0,
			'retry_attempts'      => 3,
		);
	}

	/**
	 * Get plugin settings merged with defaults.
	 *
	 * @return array
	 */
	public static function get_options() {
		return wp_parse_args( get_option( self::OPT_KEY, array() ), self::default_options() );
	}

	/**
	 * Sanitize plugin options on save.
	 *
	 * @param array $input Raw input values.
	 *
	 * @return array Sanitized values.
	 */
	public static function sanitize_options( $input ) {
		$defaults = self::default_options();

		$detail = isset( $input['image_detail'] ) ? $input['image_detail'] : 'auto';
		if ( ! in_array( $detail, array( 'auto', 'low', 'high' ), true ) ) {
			$detail = 'auto';
		}

		return array(
			'api_key'             => isset( $input['api_key'] ) ? trim( $input['api_key'] ) : '',
			'model'               => isset( $input['model'] ) ? sanitize_text_field( $input['model'] ) : $defaults['model'],
			'max_chars'           => isset( $input['max_chars'] ) ? max( 30, min( 500, intval( $input['max_chars'] ) ) ) : $defaults['max_chars'],
			'auto_on_upload'      => ! empty( $input['auto_on_upload'] ) ? 1 : 0,
			'image_detail'        => $detail,
			'create_translations' => ! empty( $input['create_translations'] ) ? 1 : 0,
			'retry_attempts'      => isset( $input['retry_attempts'] ) ? max( 1, min( 5, intval( $input['retry_attempts'] ) ) ) : $defaults['retry_attempts'],
		);
	}

	/**
	 * Store an error or success message for display in the admin area.
	 *
	 * @param string $message Message text.
	 * @param string $type    Message type: 'error' or 'success'.
	 *
	 * @return void
	 */
	public static function add_error( $message, $type = 'error' ) {
		$errors = get_transient( self::ERROR_TRANSIENT );

		if ( ! is_array( $errors ) ) {
			$errors = array();
		}

		$errors[] = array(
			'message' => $message,
			'type'    => $type,
			'time'    => current_time( 'mysql' ),
		);

		set_transient( self::ERROR_TRANSIENT, $errors, 5 * MINUTE_IN_SECONDS );
	}

	/**
	 * Store a success message for display in the admin area.
	 *
	 * @param string $message Message text.
	 *
	 * @return void
	 */
	public static function add_success( $message ) {
		self::add_error( $message, 'success' );
	}

	/**
	 * Get plugin settings.
	 *
	 * @return array
	 */
	private function get_plugin_settings() {
		return get_option( self::$plugin_prefix_lowercase . '_' . self::$plugin_option_name );
	}

	/**
	 * Update plugin settings.
	 *
	 * @param string $name - key.
	 * @param mixed  $value - value.
	 *
	 * @return void
	 */
	private function update_plugin_settings( $name, $value ) {

		if ( ! $name || ! $value ) {
			return;
		}

		$data = $this->get_plugin_settings();

		if ( ! $data || ! is_array( $data ) ) {
			$data = array();
		}

		$data[ $name ] = $value;

		update_option( self::$plugin_prefix_lowercase . '_' . self::$plugin_option_name, $data );
	}

	/**
	 * Run code during plugin activation.
	 *
	 * @return void
	 */
	public function activate() {
	}

	/**
	 * Run code during plugin deactivation.
	 *
	 * @return void
	 */
	public function deactivate() {
		Cron::cleanup();
	}

	/**
	 * Load client assets.
	 *
	 * @return void
	 */
	public function enqueue_scripts() {
		wp_enqueue_style( self::$plugin_prefix_lowercase . '-style', AAT_PLUGIN_DIR_URL . 'assets/css/style.min.css', array(), AAT_VERSION );
		wp_enqueue_script( self::$plugin_prefix_lowercase . '-scripts', AAT_PLUGIN_DIR_URL . 'assets/js/scripts.min.js', array( 'jquery' ), AAT_VERSION, true );
	}

	/**
	 * Load admin assets.
	 *
	 * @return void
	 */
	public function enqueue_admin_scripts() {
		wp_enqueue_style( self::$plugin_prefix_lowercase . '-style-admin', AAT_PLUGIN_DIR_URL . 'assets/css/style-admin.min.css', array(), AAT_VERSION );
		wp_enqueue_script( self::$plugin_prefix_lowercase . '-scripts-admin', AAT_PLUGIN_DIR_URL . 'assets/js/scripts-admin.min.js', array( 'jquery' ), AAT_VERSION, true );
	}

	/**
	 * Add log message.
	 *
	 * @param string $message - Text message.
	 * @param string $log_file_name - File name.
	 *
	 * @return void
	 */
	private function add_log_message( $message, $log_file_name = 'debug.log' ) {

		if ( $this->debug ) {
			// Create a timestamp for the log entry.
			$timestamp = gmdate( 'Y-m-d H:i:s' );

			// Format the log message.
			$log_entry = "[$timestamp] - $message" . PHP_EOL;

			// Append the log message to the log file using WP_Filesystem.
			if ( ! function_exists( 'WP_Filesystem' ) ) {
				require_once ABSPATH . 'wp-admin/includes/file.php';
			}

			WP_Filesystem();

			global $wp_filesystem;

			$log_file_path = trailingslashit( AAT_PLUGIN_DIR_PATH ) . $log_file_name;
			if ( $wp_filesystem->exists( $log_file_path ) ) {
				$current_content = $wp_filesystem->get_contents( $log_file_path );
			} else {
				$current_content = '';
			}

			$wp_filesystem->put_contents( $log_file_path, $current_content . $log_entry, FS_CHMOD_FILE );
		}
	}
}
