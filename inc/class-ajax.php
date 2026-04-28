<?php
/**
 * Ajax handler class.
 *
 * @package AAT\Classes
 */

namespace AAT;

defined( 'ABSPATH' ) || exit;

/**
 * This class is used to handle AJAX requests.
 */
class Ajax {

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->init_hooks();
	}

	/**
	 * Initialize hooks.
	 *
	 * @return void
	 */
	private function init_hooks() {
		add_action( 'wp_ajax_aat_start_cron_generation', array( $this, 'start_cron_generation' ) );
		add_action( 'wp_ajax_aat_count_images', array( $this, 'count_images' ) );
		add_action( 'wp_ajax_aat_get_progress', array( $this, 'get_progress' ) );
		add_action( 'wp_ajax_aat_reset_progress', array( $this, 'reset_progress' ) );
		add_action( 'wp_ajax_aat_clear_errors', array( $this, 'clear_errors' ) );
		add_action( 'wp_ajax_aat_trigger_cron', array( $this, 'trigger_cron' ) );
	}

	/**
	 * Start the cron-based bulk generation process.
	 *
	 * @return void
	 */
	public function start_cron_generation() {
		try {
			check_ajax_referer( Ai_Alt_Text::BULK_NONCE, 'nonce' );

			$options = Ai_Alt_Text::get_options();
			if ( empty( $options['api_key'] ) ) {
				wp_send_json_error( __( 'OpenAI API key not set. Please configure the plugin.', 'ai-alt-text' ) );
				return;
			}

			$progress = get_option( Ai_Alt_Text::PROGRESS_OPTION, null );
			if ( $progress && isset( $progress['status'] ) && 'processing' === $progress['status'] ) {
				wp_send_json_success(
					array(
						'message'  => __( 'Process already active', 'ai-alt-text' ),
						'resuming' => true,
						'progress' => $progress,
					)
				);
				return;
			}

			$image_ids = Generator::get_ids_needing_alt();
			$count     = count( $image_ids );

			if ( 0 === $count ) {
				wp_send_json_success(
					array(
						'message' => __( 'No images to process', 'ai-alt-text' ),
						'total'   => 0,
					)
				);
				return;
			}

			$initial_progress = array(
				'total'            => $count,
				'processed'        => 0,
				'generated'        => 0,
				'errors'           => 0,
				'started_at'       => current_time( 'mysql' ),
				'last_update'      => current_time( 'mysql' ),
				'status'           => 'processing',
				'image_ids'        => $image_ids,
				'current_offset'   => 0,
				'batch_processing' => false,
			);

			update_option( Ai_Alt_Text::PROGRESS_OPTION, $initial_progress );
			wp_schedule_single_event( time() + 2, Ai_Alt_Text::CRON_HOOK );

			wp_send_json_success(
				array(
					'message'  => __( 'Cron generation started', 'ai-alt-text' ),
					'total'    => $count,
					'resuming' => false,
				)
			);
		} catch ( \Exception $e ) {
			wp_send_json_error( 'Critical error: ' . $e->getMessage() );
		}
	}

	/**
	 * Count images that need alt text generation.
	 *
	 * @return void
	 */
	public function count_images() {
		try {
			check_ajax_referer( Ai_Alt_Text::BULK_NONCE, 'nonce' );

			$options = Ai_Alt_Text::get_options();
			if ( empty( $options['api_key'] ) ) {
				wp_send_json_error( __( 'OpenAI API key not set. Please configure the plugin.', 'ai-alt-text' ) );
				return;
			}

			$progress = get_option( Ai_Alt_Text::PROGRESS_OPTION, null );
			if ( $progress && isset( $progress['status'] ) && 'processing' === $progress['status'] ) {
				wp_send_json_success(
					array(
						'message'   => __( 'Process already active', 'ai-alt-text' ),
						'total'     => intval( $progress['total'] ),
						'processed' => intval( $progress['processed'] ),
						'resuming'  => true,
					)
				);
				return;
			}

			$count = count( Generator::get_ids_needing_alt() );

			wp_send_json_success(
				array(
					'total'    => $count,
					'resuming' => false,
				)
			);
		} catch ( \Exception $e ) {
			wp_send_json_error( 'Critical error: ' . $e->getMessage() );
		}
	}

	/**
	 * Return the current generation progress.
	 *
	 * @return void
	 */
	public function get_progress() {
		check_ajax_referer( Ai_Alt_Text::BULK_NONCE, 'nonce' );

		$progress = get_option( Ai_Alt_Text::PROGRESS_OPTION, null );

		if ( ! $progress ) {
			wp_send_json_success( array( 'exists' => false ) );
			return;
		}

		$total        = intval( $progress['total'] );
		$processed    = intval( $progress['processed'] );
		$generated    = intval( $progress['generated'] );
		$errors       = intval( $progress['errors'] ?? 0 );
		$status       = $progress['status'] ?? 'unknown';
		$percentage   = $total > 0 ? min( 100, round( ( $processed / $total ) * 100 ) ) : 0;
		$is_completed = 'completed' === $status;

		wp_send_json_success(
			array(
				'exists'       => true,
				'total'        => $total,
				'processed'    => $processed,
				'generated'    => $generated,
				'errors'       => $errors,
				'percentage'   => $percentage,
				'status'       => $status,
				'is_completed' => $is_completed,
				'started_at'   => $progress['started_at'] ?? null,
				'last_update'  => $progress['last_update'] ?? null,
				'completed_at' => $progress['completed_at'] ?? null,
				'server_time'  => current_time( 'mysql' ),
			)
		);
	}

	/**
	 * Stop cron and reset all progress data.
	 *
	 * @return void
	 */
	public function reset_progress() {
		check_ajax_referer( Ai_Alt_Text::BULK_NONCE, 'nonce' );

		Cron::cleanup();

		wp_send_json_success( array( 'message' => __( 'Progress reset and all cron tasks stopped', 'ai-alt-text' ) ) );
	}

	/**
	 * Clear stored error messages from the transient.
	 *
	 * @return void
	 */
	public function clear_errors() {
		check_ajax_referer( Ai_Alt_Text::BULK_NONCE, 'nonce' );

		delete_transient( Ai_Alt_Text::ERROR_TRANSIENT );

		wp_send_json_success( array( 'message' => __( 'Errors cleared', 'ai-alt-text' ) ) );
	}

	/**
	 * Manually trigger one cron processing cycle.
	 *
	 * @return void
	 */
	public function trigger_cron() {
		check_ajax_referer( Ai_Alt_Text::BULK_NONCE, 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( __( 'Insufficient permissions', 'ai-alt-text' ) );
			return;
		}

		do_action( Ai_Alt_Text::CRON_HOOK ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound

		wp_send_json_success( array( 'message' => __( 'Cron cycle started manually', 'ai-alt-text' ) ) );
	}
}
