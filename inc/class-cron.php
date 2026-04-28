<?php
/**
 * Cron-based background batch processing.
 *
 * @package AAT\Classes
 */

namespace AAT;

defined( 'ABSPATH' ) || exit;

/**
 * Cron class.
 * Handles scheduling and executing background batch alt text generation.
 */
class Cron {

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
		add_action( 'init', array( $this, 'register_schedule' ) );
		add_action( 'init', array( $this, 'restore_event_if_needed' ) );
		add_action( Ai_Alt_Text::CRON_HOOK, array( $this, 'process_batch' ) );
	}

	/**
	 * Register a custom cron interval.
	 *
	 * @return void
	 */
	public function register_schedule() {

		add_filter(
			'cron_schedules', //phpcs:ignore WordPress.WP.CronInterval.CronSchedulesInterval
			function ( $schedules ) {
				$schedules['aat_every_90_seconds'] = array(
					'interval' => 90,
					'display'  => __( 'Every 90 seconds (AI Alt Text)', 'ai-alt-text' ),
				);
				return $schedules;
			}
		);
	}

	/**
	 * Restore the cron event after a server restart if a generation process was active.
	 *
	 * @return void
	 */
	public function restore_event_if_needed() {
		if ( ! is_admin() ) {
			return;
		}

		$progress = get_option( Ai_Alt_Text::PROGRESS_OPTION, null );

		if ( ! $progress || ! isset( $progress['status'] ) || 'processing' !== $progress['status'] ) {
			wp_clear_scheduled_hook( Ai_Alt_Text::CRON_HOOK );
			return;
		}

		$options = Ai_Alt_Text::get_options();
		if ( empty( $options['api_key'] ) ) {
			return;
		}

		if ( ! wp_next_scheduled( Ai_Alt_Text::CRON_HOOK ) ) {
			if ( ! isset( $progress['batch_processing'] ) || true !== $progress['batch_processing'] ) {
				wp_schedule_single_event( time() + 5, Ai_Alt_Text::CRON_HOOK );
			}
		}
	}

	/**
	 * Process a single batch of images in cron context.
	 *
	 * @return void
	 */
	public function process_batch() {
		$progress = get_option( Ai_Alt_Text::PROGRESS_OPTION, null );

		if ( ! $progress || ! isset( $progress['status'] ) || 'processing' !== $progress['status'] ) {
			wp_clear_scheduled_hook( Ai_Alt_Text::CRON_HOOK );
			return;
		}

		// Prevent concurrent batch execution. Check for a stuck batch (> 5 minutes).
		if ( isset( $progress['batch_processing'] ) && true === $progress['batch_processing'] ) {
			$last_update = strtotime( $progress['last_update'] ?? '' );

			if ( $last_update && ( time() - $last_update ) > 300 ) {
				$progress['batch_processing'] = false;
				update_option( Ai_Alt_Text::PROGRESS_OPTION, $progress );
			} else {
				return;
			}
		}

		$progress['batch_processing'] = true;
		$progress['batch_start_time'] = current_time( 'mysql' );
		update_option( Ai_Alt_Text::PROGRESS_OPTION, $progress );

		try {
			$total     = intval( $progress['total'] );
			$processed = intval( $progress['processed'] );
			$image_ids = $progress['image_ids'] ?? array();
			$offset    = intval( $progress['current_offset'] );

			if ( $processed >= $total || $offset >= count( $image_ids ) ) {
				$this->complete_process( $progress );
				return;
			}

			$this->run_batch( $progress, $image_ids, $offset, $total, $processed );

		} catch ( \Exception $e ) {
			$progress                     = get_option( Ai_Alt_Text::PROGRESS_OPTION, array() );
			$progress['batch_processing'] = false;
			$progress['last_update']      = current_time( 'mysql' );
			update_option( Ai_Alt_Text::PROGRESS_OPTION, $progress );

			Ai_Alt_Text::add_error( 'Critical error in cron processing: ' . $e->getMessage() );
		}
	}

	/**
	 * Stop cron and clean up all stored progress and options.
	 *
	 * @return void
	 */
	public static function cleanup() {
		wp_clear_scheduled_hook( Ai_Alt_Text::CRON_HOOK );
		delete_option( Ai_Alt_Text::PROGRESS_OPTION );
	}

	/**
	 * Mark the current process as completed.
	 *
	 * @param array $progress Current progress data.
	 *
	 * @return void
	 */
	private function complete_process( $progress ) {
		$progress['status']           = 'completed';
		$progress['completed_at']     = current_time( 'mysql' );
		$progress['last_update']      = current_time( 'mysql' );
		$progress['batch_processing'] = false;
		update_option( Ai_Alt_Text::PROGRESS_OPTION, $progress );

		wp_clear_scheduled_hook( Ai_Alt_Text::CRON_HOOK );

		if ( intval( $progress['errors'] ) > 0 ) {
			Ai_Alt_Text::add_error(
				sprintf(
					/* translators: 1: error count, 2: generated count */
					__( 'Process completed with %1$d errors. Generated: %2$d alt texts.', 'ai-alt-text' ),
					$progress['errors'],
					$progress['generated']
				)
			);
		} else {
			Ai_Alt_Text::add_success(
				sprintf(
					/* translators: %d: generated count */
					__( 'Process successfully completed! Generated: %d alt texts.', 'ai-alt-text' ),
					$progress['generated']
				)
			);
		}
	}

	/**
	 * Execute a batch of images and update progress after each one.
	 *
	 * @param array $progress  Current progress data.
	 * @param array $image_ids Full list of image IDs to process.
	 * @param int   $offset    Current position in the image IDs array.
	 * @param int   $total     Total number of images to process.
	 * @param int   $processed Number of images already processed.
	 *
	 * @return void
	 */
	private function run_batch( $progress, $image_ids, $offset, $total, $processed ) {
		$batch_size = 20;
		$error_log  = array();
		$total_ids  = count( $image_ids );

		for ( $i = 0; $i < $batch_size && ( $offset + $i ) < $total_ids && ( $processed + $i ) < $total; $i++ ) {
			$image_id  = $image_ids[ $offset + $i ];
			$generated = 0;
			$has_error = false;

			try {
				if ( Generator::needs_alt( $image_id ) ) {
					$result = Generator::generate_for_attachment( $image_id );

					if ( true === $result ) {
						$generated = 1;
					} else {
						$error_log[] = "ID {$image_id}: " . ( is_string( $result ) ? $result : 'Unknown error' );
						$has_error   = true;
					}
				}
			} catch ( \Exception $e ) {
				$error_log[] = "ID {$image_id}: " . $e->getMessage();
				$has_error   = true;
			}

			// Refresh progress from DB and update counters after each image.
			$progress                   = get_option( Ai_Alt_Text::PROGRESS_OPTION, array() );
			$progress['processed']     += 1;
			$progress['generated']     += $generated;
			$progress['errors']        += $has_error ? 1 : 0;
			$progress['current_offset'] = $offset + $i + 1;
			$progress['last_update']    = current_time( 'mysql' );
			update_option( Ai_Alt_Text::PROGRESS_OPTION, $progress );

			usleep( 100000 ); // 100ms pause between images.
		}

		// Persist any collected error messages (capped at 50 entries).
		if ( ! empty( $error_log ) ) {
			$progress = get_option( Ai_Alt_Text::PROGRESS_OPTION, array() );

			if ( ! isset( $progress['error_log'] ) ) {
				$progress['error_log'] = array();
			}

			$progress['error_log'] = array_slice(
				array_merge( $progress['error_log'], $error_log ),
				-50
			);
		}

		$progress['batch_processing'] = false;
		update_option( Ai_Alt_Text::PROGRESS_OPTION, $progress );

		// Schedule the next batch if the process is not yet finished.
		$progress = get_option( Ai_Alt_Text::PROGRESS_OPTION, array() );
		if (
			intval( $progress['processed'] ) < intval( $progress['total'] ) &&
			intval( $progress['current_offset'] ) < $total_ids
		) {
			if ( ! wp_next_scheduled( Ai_Alt_Text::CRON_HOOK ) ) {
				wp_schedule_single_event( time() + 5, Ai_Alt_Text::CRON_HOOK );
			}
		}
	}
}
