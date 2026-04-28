<?php
/**
 * Yoast SEO integration.
 *
 * @package AAT\Integrations\Classes
 */

namespace AAT\Integrations;

defined( 'ABSPATH' ) || exit;

/**
 * Yoast SEO Class.
 */
class Yoast_SEO {

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->init_hooks();
	}

	/**
	 * Hook into actions and filters.
	 *
	 * @return void
	 */
	private function init_hooks() {
	}
}
