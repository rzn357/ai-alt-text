<?php
/**
 * OpenAI API service.
 *
 * @package AAT\Utils\Classes
 */

namespace AAT\Utils;

use AAT\Ai_Alt_Text;

defined( 'ABSPATH' ) || exit;

/**
 * Stateless OpenAI API utility class.
 * Handles vision (image analysis) and translation requests with retry logic.
 */
class OpenAI {

	/**
	 * Generate alt text for an image via the OpenAI Vision API.
	 *
	 * @param string $image_url    Image URL.
	 * @param string $language     Language locale (e.g. 'uk_UA', 'en').
	 * @param int    $max_chars    Maximum character limit for the alt text.
	 * @param string $model        OpenAI model identifier.
	 * @param string $api_key      OpenAI API key.
	 * @param string $site_name    Site name used for contextual prompt tailoring.
	 * @param string $image_detail Image detail level: auto|low|high.
	 * @param int    $max_retries  Number of retry attempts on failure.
	 *
	 * @return string|null Generated alt text or null on failure.
	 */
	public static function generate_alt( $image_url, $language, $max_chars, $model, $api_key, $site_name, $image_detail = 'auto', $max_retries = 3 ) {
		return self::request_with_retry(
			'vision',
			array(
				'image_url'    => $image_url,
				'language'     => $language,
				'max_chars'    => $max_chars,
				'model'        => $model,
				'api_key'      => $api_key,
				'site_name'    => $site_name,
				'image_detail' => $image_detail,
			),
			$max_retries
		);
	}

	/**
	 * Translate alt text from one language to another.
	 *
	 * @param string $base_text   Source alt text.
	 * @param string $from_lang   Source language locale.
	 * @param string $to_lang     Target language locale.
	 * @param string $model       OpenAI model identifier.
	 * @param string $api_key     OpenAI API key.
	 * @param int    $max_chars   Maximum character limit for the translated text.
	 * @param int    $max_retries Number of retry attempts on failure.
	 *
	 * @return string|null Translated alt text or null on failure.
	 */
	public static function translate( $base_text, $from_lang, $to_lang, $model, $api_key, $max_chars, $max_retries = 3 ) {
		return self::request_with_retry(
			'translate',
			array(
				'base_text' => $base_text,
				'from_lang' => $from_lang,
				'to_lang'   => $to_lang,
				'model'     => $model,
				'api_key'   => $api_key,
				'max_chars' => $max_chars,
			),
			$max_retries
		);
	}

	/**
	 * Convert a locale code to a human-readable language name for prompts.
	 *
	 * @param string $language Locale code (e.g. 'uk', 'uk_UA', 'en_US').
	 *
	 * @return string Human-readable language name.
	 */
	public static function lang_label( $language ) {
		$lang = strtolower( str_replace( '_', '-', $language ) );

		$map = array(
			'uk'    => 'Ukrainian',
			'uk-ua' => 'Ukrainian',
			'en'    => 'English',
			'en-us' => 'English (US)',
			'en-gb' => 'English (UK)',
			'pl'    => 'Polish',
			'lv'    => 'Latvian',
			'lt'    => 'Lithuanian',
			'ru'    => 'Russian',
			'de'    => 'German',
			'fr'    => 'French',
			'es'    => 'Spanish',
			'it'    => 'Italian',
		);

		return isset( $map[ $lang ] ) ? $map[ $lang ] : $language;
	}

	/**
	 * Execute a request with retry logic and exponential backoff.
	 *
	 * @param string $request_type Request type: 'vision' or 'translate'.
	 * @param array  $params       Request parameters.
	 * @param int    $max_retries  Maximum number of attempts.
	 *
	 * @return string|null Result string or null on failure.
	 */
	private static function request_with_retry( $request_type, $params, $max_retries = 3 ) {
		$last_error = null;

		for ( $attempt = 1; $attempt <= $max_retries; $attempt++ ) {
			try {
				if ( 'vision' === $request_type ) {
					$result = self::make_vision_request( $params );
				} elseif ( 'translate' === $request_type ) {
					$result = self::make_translate_request( $params );
				} else {
					Ai_Alt_Text::add_error( "Unknown request type: {$request_type}" );
					return null;
				}

				if ( null !== $result ) {
					return $result;
				}
			} catch ( \Exception $e ) {
				$last_error = $e->getMessage();
				if ( $attempt === $max_retries ) {
					break;
				}

				if (
					false !== strpos( $last_error, '429' ) ||
					false !== strpos( $last_error, 'rate limit' ) ||
					false !== strpos( $last_error, 'rate_limit_exceeded' )
				) {
					$total_delay = 30 * $attempt;

					sleep( $total_delay ); // phpcs:ignore WordPress.WP.AlternativeFunctions.rand_sleep
				} else {
					$delay = 2 * $attempt;

					sleep( $delay ); // phpcs:ignore WordPress.WP.AlternativeFunctions.rand_sleep
				}
			}
		}

		$final_error = ! empty( $last_error ) ? $last_error : "Unknown error after {$max_retries} attempts";
		Ai_Alt_Text::add_error( "OpenAI request failed after {$max_retries} attempts: {$final_error}" );

		return null;
	}

	/**
	 * Execute an OpenAI Vision (image analysis) API request.
	 *
	 * @param array $params Request parameters.
	 *
	 * @return string|null Alt text or null on empty response.
	 * @throws \Exception On HTTP or API error.
	 */
	private static function make_vision_request( $params ) {
		$image_url    = $params['image_url'];
		$language     = $params['language'];
		$max_chars    = $params['max_chars'];
		$model        = $params['model'];
		$api_key      = $params['api_key'];
		$site_name    = $params['site_name'];
		$image_detail = $params['image_detail'];

		$start_time = microtime( true );

		$lang_hint = self::lang_label( $language );
		$prompt    = "You are an accessibility assistant. Write a concise, factual image alt text in {$lang_hint}. " .
			"Keep it under {$max_chars} characters. No marketing, no hashtags, no quotes. " .
			"Tailor phrasing to a website named \"{$site_name}\" if relevant. If text is present in the image, mention the key words.";

		$body = array(
			'model'       => $model,
			'messages'    => array(
				array(
					'role'    => 'user',
					'content' => array(
						array(
							'type' => 'text',
							'text' => $prompt,
						),
						array(
							'type'      => 'image_url',
							'image_url' => array(
								'url'    => $image_url,
								'detail' => $image_detail,
							),
						),
					),
				),
			),
			'temperature' => 0.2,
		);

		$response = wp_remote_post(
			'https://api.openai.com/v1/chat/completions',
			array(
				'timeout' => 60,
				'headers' => array(
					'Authorization' => 'Bearer ' . $api_key,
					'Content-Type'  => 'application/json',
				),
				'body'    => wp_json_encode( $body ),
			)
		);

		$duration = round( ( microtime( true ) - $start_time ) * 1000, 2 );

		if ( is_wp_error( $response ) ) {
			$error_code = $response->get_error_code();
			$error_msg  = $response->get_error_message();
			$full_error = "HTTP error ({$error_code}): {$error_msg}";

			if ( 'http_request_failed' === $error_code && false !== strpos( $error_msg, 'timed out' ) ) {
				$full_error = 'OpenAI API timeout (60 sec) - remote server does not respond in time';
			}

			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			throw new \Exception( $full_error );
		}

		$code     = wp_remote_retrieve_response_code( $response );
		$body_raw = wp_remote_retrieve_body( $response );
		$json     = json_decode( $body_raw, true );

		if ( $code >= 200 && $code < 300 && isset( $json['choices'][0]['message']['content'] ) ) {
			$alt = trim( $json['choices'][0]['message']['content'] );
			$alt = trim( $alt, " \t\n\r\0\x0B\"'" );

			if ( mb_strlen( $alt ) > $max_chars ) {
				$alt = mb_substr( $alt, 0, $max_chars );
				$alt = preg_replace( '/\s+\S*$/u', '', $alt );
			}

			return $alt;
		}

		throw new \Exception( self::build_api_error_message( $code, $body_raw, $json, 'OpenAI API' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	/**
	 * Execute an OpenAI text translation request.
	 *
	 * @param array $params Request parameters.
	 *
	 * @return string|null Translated text or null on empty response.
	 * @throws \Exception On HTTP or API error.
	 */
	private static function make_translate_request( $params ) {
		$base_text = $params['base_text'];
		$from_lang = $params['from_lang'];
		$to_lang   = $params['to_lang'];
		$model     = $params['model'];
		$api_key   = $params['api_key'];
		$max_chars = $params['max_chars'];

		$from   = self::lang_label( $from_lang );
		$to     = self::lang_label( $to_lang );
		$prompt = "Translate the following image alt text from {$from} to {$to}. " .
			"Keep it concise, factual, and under {$max_chars} characters. " .
			"No quotes, no hashtags, no marketing. Keep proper names as in the source when appropriate.\n\n" .
			"ALT:\n{$base_text}";

		$body = array(
			'model'       => $model,
			'messages'    => array(
				array(
					'role'    => 'user',
					'content' => $prompt,
				),
			),
			'temperature' => 0.0,
		);

		$response = wp_remote_post(
			'https://api.openai.com/v1/chat/completions',
			array(
				'timeout' => 60,
				'headers' => array(
					'Authorization' => 'Bearer ' . $api_key,
					'Content-Type'  => 'application/json',
				),
				'body'    => wp_json_encode( $body ),
			)
		);

		if ( is_wp_error( $response ) ) {
			$error_code = $response->get_error_code();
			$error_msg  = $response->get_error_message();
			$full_error = "Translation HTTP error ({$error_code}): {$error_msg}";

			if ( 'http_request_failed' === $error_code && false !== strpos( $error_msg, 'timed out' ) ) {
				$full_error = 'Translation API timeout (60 sec) - remote server does not respond in time';
			}

			throw new \Exception( $full_error ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}

		$code     = wp_remote_retrieve_response_code( $response );
		$body_raw = wp_remote_retrieve_body( $response );
		$json     = json_decode( $body_raw, true );

		if ( $code >= 200 && $code < 300 && ! empty( $json['choices'][0]['message']['content'] ) ) {
			$text = trim( $json['choices'][0]['message']['content'] );
			$text = trim( $text, " \t\n\r\0\x0B\"'" );

			if ( mb_strlen( $text ) > $max_chars ) {
				$text = mb_substr( $text, 0, $max_chars );
				$text = preg_replace( '/\s+\S*$/u', '', $text );
			}

			return $text;
		}

		throw new \Exception( self::build_api_error_message( $code, $body_raw, $json, 'Translation API' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	/**
	 * Build a descriptive error message from an OpenAI API error response.
	 *
	 * @param int    $code    HTTP status code.
	 * @param string $body    Raw response body.
	 * @param array  $json    Decoded JSON response.
	 * @param string $context Context label for the error message.
	 *
	 * @return string Descriptive error message.
	 */
	private static function build_api_error_message( $code, $body, $json, $context ) {
		if ( isset( $json['error'] ) ) {
			$api_error = $json['error'];
			$msg       = "{$context} error ({$code}): ";
			$msg      .= isset( $api_error['message'] ) ? $api_error['message'] : 'Unknown error';

			if ( isset( $api_error['type'] ) ) {
				$msg .= " [type: {$api_error['type']}]";
			}
			if ( isset( $api_error['code'] ) ) {
				$msg .= " [code: {$api_error['code']}]";
			}

			return $msg;
		}

		return "{$context} error ({$code}): Invalid response - " . substr( $body, 0, 200 );
	}
}
