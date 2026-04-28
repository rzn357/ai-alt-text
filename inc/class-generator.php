<?php
/**
 * Alt text generator.
 *
 * @package AAT\Classes
 */

namespace AAT;

use AAT\Integrations\Polylang as Polylang_Integration;
use AAT\Utils\OpenAI;

defined( 'ABSPATH' ) || exit;

/**
 * Generator class.
 * Orchestrates alt text generation for attachments across all active languages.
 */
class Generator {

	/**
	 * Generate alt text for an attachment across all active languages.
	 *
	 * @param int $attachment_id Attachment post ID.
	 *
	 * @return true|string True on success, error message string on failure.
	 */
	public static function generate_for_attachment( $attachment_id ) {
		try {
			$options = Ai_Alt_Text::get_options();

			if ( empty( $options['api_key'] ) ) {
				Ai_Alt_Text::add_error( "OpenAI API key not set for image ID: {$attachment_id}" );
				return 'Missing API key';
			}

			$image_url = wp_get_attachment_url( $attachment_id );
			if ( ! $image_url ) {
				Ai_Alt_Text::add_error( "Failed to get image URL for ID: {$attachment_id}" );
				return 'Invalid image URL';
			}

			$site_name = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );

			if ( Polylang_Integration::is_active() ) {
				return self::generate_for_all_languages( $attachment_id, $image_url, $site_name, $options );
			}

			return self::generate_single( $attachment_id, $image_url, $site_name, $options );

		} catch ( \Exception $e ) {
			$error = 'Critical error: ' . $e->getMessage();
			Ai_Alt_Text::add_error( "ID {$attachment_id}: {$error}" );
			return $error;
		}
	}

	/**
	 * Check whether an attachment is missing alt text in any active language.
	 *
	 * @param int $attachment_id Attachment post ID.
	 *
	 * @return bool True if at least one language version is missing alt text.
	 */
	public static function needs_alt( $attachment_id ) {
		if ( Polylang_Integration::is_active() ) {
			$options = Ai_Alt_Text::get_options();

			foreach ( Polylang_Integration::get_lang_slugs() as $slug ) {
				$tr_id = Polylang_Integration::get_translation( $attachment_id, $slug );

				if ( $tr_id ) {
					$alt = get_post_meta( $tr_id, '_wp_attachment_image_alt', true );
					if ( empty( $alt ) ) {
						return true;
					}
				} elseif ( ! empty( $options['create_translations'] ) ) {
					return true;
				}
			}

			return false;
		}

		$alt = get_post_meta( $attachment_id, '_wp_attachment_image_alt', true );
		return empty( $alt );
	}

	/**
	 * Handle automatic alt text generation triggered on image upload.
	 *
	 * @param int $attachment_id Newly uploaded attachment ID.
	 *
	 * @return void
	 */
	public static function maybe_generate_on_upload( $attachment_id ) {
		if ( Polylang_Integration::$creating_translation ) {
			return;
		}

		try {
			$options = Ai_Alt_Text::get_options();

			if ( empty( $options['auto_on_upload'] ) ) {
				return;
			}

			$post = get_post( $attachment_id );
			if ( ! $post || 'attachment' !== $post->post_type ) {
				return;
			}

			$mime = get_post_mime_type( $attachment_id );
			if ( 0 !== strpos( $mime, 'image/' ) ) {
				return;
			}

			$current_alt = get_post_meta( $attachment_id, '_wp_attachment_image_alt', true );
			if ( ! empty( $current_alt ) ) {
				return;
			}

			$result = self::generate_for_attachment( $attachment_id );

			if ( true === $result ) {
				Ai_Alt_Text::add_success( "Automatically generated alt text for image ID: {$attachment_id}" );
			} elseif ( is_string( $result ) ) {
				Ai_Alt_Text::add_error( "Failed to auto-generate alt text for ID {$attachment_id}: {$result}" );
			}
		} catch ( \Exception $e ) {
			Ai_Alt_Text::add_error( "Critical error during auto-generation for ID {$attachment_id}: " . $e->getMessage() );
		}
	}

	/**
	 * Get all image attachment IDs that need alt text in at least one language.
	 *
	 * @return int[] Array of attachment IDs.
	 */
	public static function get_ids_needing_alt() {
		$all_ids = get_posts(
			array(
				'post_type'      => 'attachment',
				'post_status'    => 'inherit',
				'posts_per_page' => -1,
				'post_mime_type' => 'image',
				'fields'         => 'ids',
			)
		);

		if ( ! is_array( $all_ids ) ) {
			return array();
		}

		return array_values(
			array_filter(
				$all_ids,
				function ( $id ) {
					return self::needs_alt( $id );
				}
			)
		);
	}

	/**
	 * Generate alt text for all Polylang language versions of an attachment.
	 *
	 * @param int    $attachment_id Attachment post ID.
	 * @param string $image_url     Image URL.
	 * @param string $site_name     Site name for prompt context.
	 * @param array  $options       Plugin options.
	 *
	 * @return true|string True if at least one language succeeded, error string otherwise.
	 */
	private static function generate_for_all_languages( $attachment_id, $image_url, $site_name, $options ) {
		$ok_any      = false;
		$base_locale = '';
		$base_alt    = '';
		$errors      = array();

		foreach ( Polylang_Integration::get_lang_slugs() as $i => $slug ) {
			$tr_id = Polylang_Integration::get_translation( $attachment_id, $slug );

			if ( ! $tr_id && ! empty( $options['create_translations'] ) ) {
				$tr_id = Polylang_Integration::ensure_translation( $attachment_id, $slug );
			}

			if ( ! $tr_id ) {
				continue;
			}

			$current_alt = get_post_meta( $tr_id, '_wp_attachment_image_alt', true );
			if ( ! empty( $current_alt ) ) {
				continue;
			}

			$locale = function_exists( 'pll_get_post_language' )
				? pll_get_post_language( $tr_id, 'locale' )
				: $slug;

			if ( 0 === $i || empty( $base_alt ) ) {
				$alt = OpenAI::generate_alt(
					$image_url,
					$locale,
					$options['max_chars'],
					$options['model'],
					$options['api_key'],
					$site_name,
					$options['image_detail'],
					intval( $options['retry_attempts'] )
				);

				if ( $alt ) {
					$base_locale = $locale;
					$base_alt    = $alt;
				}
			} else {
				$alt = OpenAI::translate(
					$base_alt,
					$base_locale,
					$locale,
					$options['model'],
					$options['api_key'],
					$options['max_chars'],
					intval( $options['retry_attempts'] )
				);
			}

			if ( $alt ) {
				update_post_meta( $tr_id, '_wp_attachment_image_alt', $alt );
				$ok_any = true;
			} else {
				$errors[] = "Failed for language {$slug}";
			}
		}

		if ( ! empty( $errors ) ) {
			Ai_Alt_Text::add_error( "Some languages failed for ID {$attachment_id}: " . implode( ', ', $errors ) );
		}

		return $ok_any ? true : implode( '; ', $errors );
	}

	/**
	 * Generate alt text for a single attachment (no Polylang active).
	 *
	 * @param int    $attachment_id Attachment post ID.
	 * @param string $image_url     Image URL.
	 * @param string $site_name     Site name for prompt context.
	 * @param array  $options       Plugin options.
	 *
	 * @return true|string True on success, error string on failure.
	 */
	private static function generate_single( $attachment_id, $image_url, $site_name, $options ) {
		$alt = OpenAI::generate_alt(
			$image_url,
			get_locale(),
			$options['max_chars'],
			$options['model'],
			$options['api_key'],
			$site_name,
			$options['image_detail'],
			intval( $options['retry_attempts'] )
		);

		if ( $alt ) {
			update_post_meta( $attachment_id, '_wp_attachment_image_alt', $alt );
			return true;
		}

		Ai_Alt_Text::add_error( "OpenAI returned empty result for ID {$attachment_id}" );
		return 'OpenAI returned empty result';
	}
}
