<?php
/**
 * Polylang integration.
 *
 * @package AAT\Integrations\Classes
 */

namespace AAT\Integrations;

defined( 'ABSPATH' ) || exit;

/**
 * Polylang Class.
 */
class Polylang {

	/**
	 * Flag to prevent recursive alt generation when creating attachment translations.
	 *
	 * @var bool
	 */
	public static $creating_translation = false;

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
		add_action( 'init', array( $this, 'register_strings' ) );
	}

	/**
	 * Register strings for translation.
	 *
	 * @return void
	 */
	public function register_strings() {
		if ( ! function_exists( 'pll_register_string' ) ) {
			return;
		}
	}

	/**
	 * Check if Polylang is active.
	 *
	 * @return bool
	 */
	public static function is_active() {
		return function_exists( 'pll_languages_list' ) && function_exists( 'pll_get_post' );
	}

	/**
	 * Get all registered language slugs.
	 *
	 * @return array
	 */
	public static function get_lang_slugs() {
		return self::is_active() ? (array) pll_languages_list( array( 'fields' => 'slug' ) ) : array();
	}

	/**
	 * Get the translation post ID for a given language.
	 *
	 * @param int    $post_id   Original post ID.
	 * @param string $lang_slug Language slug.
	 *
	 * @return int|false Translation post ID, or false if not found.
	 */
	public static function get_translation( $post_id, $lang_slug ) {
		return self::is_active() ? pll_get_post( $post_id, $lang_slug ) : $post_id;
	}

	/**
	 * Ensure an attachment translation exists for the given language.
	 * Creates a new attachment record pointing to the same physical file if needed.
	 *
	 * @param int    $attachment_id Original attachment post ID.
	 * @param string $lang_slug     Target language slug.
	 *
	 * @return int New or existing attachment ID, 0 on failure.
	 */
	public static function ensure_translation( $attachment_id, $lang_slug ) {
		if ( ! self::is_active() ) {
			return $attachment_id;
		}

		$existing = self::get_translation( $attachment_id, $lang_slug );
		if ( $existing ) {
			return $existing;
		}

		$src = get_post( $attachment_id );
		if ( ! $src || 'attachment' !== $src->post_type ) {
			return 0;
		}

		$file = get_attached_file( $attachment_id );
		if ( ! $file || ! file_exists( $file ) ) {
			return 0;
		}

		$postarr = array(
			'post_author'    => $src->post_author,
			'post_date'      => current_time( 'mysql' ),
			'post_title'     => $src->post_title,
			'post_content'   => $src->post_content,
			'post_excerpt'   => $src->post_excerpt,
			'post_status'    => 'inherit',
			'post_mime_type' => $src->post_mime_type,
			'post_type'      => 'attachment',
			// Unique GUID to avoid duplicates.
			'guid'           => $src->guid . '#pll-' . sanitize_key( $lang_slug ),
			'post_parent'    => $src->post_parent,
		);

		self::$creating_translation = true;
		try {
			$new_id = wp_insert_attachment( $postarr, $file, $src->post_parent );
		} finally {
			self::$creating_translation = false;
		}

		if ( is_wp_error( $new_id ) || ! $new_id ) {
			return 0;
		}

		$meta = wp_generate_attachment_metadata( $new_id, $file );
		if ( ! is_wp_error( $meta ) && ! empty( $meta ) ) {
			wp_update_attachment_metadata( $new_id, $meta );
		}

		if ( function_exists( 'pll_set_post_language' ) ) {
			pll_set_post_language( $new_id, $lang_slug );
		}

		if ( function_exists( 'pll_get_post_translations' ) && function_exists( 'pll_save_post_translations' ) ) {
			$translations               = pll_get_post_translations( $attachment_id );
			$translations[ $lang_slug ] = $new_id;
			pll_save_post_translations( $translations );
		}

		return $new_id;
	}
}
