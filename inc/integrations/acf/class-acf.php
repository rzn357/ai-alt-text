<?php
/**
 * ACF Helper Class
 *
 * @package AAT\Integrations\Acf\Classes
 */

namespace AAT\Integrations\Acf;

defined( 'ABSPATH' ) || exit;

/**
 * ACF Helper Class.
 */
class Acf {

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->init_hooks();
		$this->register_blocks();
	}

	/**
	 * Initialize hooks.
	 *
	 * @return void
	 */
	private function init_hooks() {
		add_action( 'acf/include_fields', array( $this, 'include_fields' ) );
	}

	/**
	 * Register Gutenberg Blocks.
	 *
	 * @return void
	 */
	private function register_blocks() {
	}

	/**
	 * Include ACF fields.
	 *
	 * @return void
	 */
	public function include_fields() {
	}
}
