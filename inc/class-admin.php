<?php
/**
 * Admin area handler.
 *
 * @package AAT\Classes
 */

namespace AAT;

defined( 'ABSPATH' ) || exit;

/**
 * Admin class.
 * Handles the settings page, admin notices, progress bar, and admin scripts.
 */
class Admin {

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
		add_action( 'admin_menu', array( $this, 'add_settings_page' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_init', array( $this, 'handle_hide_progress' ) );
		add_action( 'admin_init', array( $this, 'cleanup_completed_progress' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_scripts' ) );
		add_action( 'admin_notices', array( $this, 'show_admin_notices' ) );
		add_action( 'admin_post_aat_generate_missing', array( $this, 'handle_generate_missing' ) );
	}

	/**
	 * Register the plugin settings page under Settings menu.
	 *
	 * @return void
	 */
	public function add_settings_page() {
		add_options_page(
			__( 'AI Alt Text', 'ai-alt-text' ),
			__( 'AI Alt Text', 'ai-alt-text' ),
			'manage_options',
			Ai_Alt_Text::PAGE_SLUG,
			array( $this, 'render_settings_page' )
		);
	}

	/**
	 * Register settings fields and sections.
	 *
	 * @return void
	 */
	public function register_settings() {
		register_setting(
			Ai_Alt_Text::OPT_KEY,
			Ai_Alt_Text::OPT_KEY,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( 'AAT\Ai_Alt_Text', 'sanitize_options' ),
				'default'           => Ai_Alt_Text::default_options(),
			)
		);

		add_settings_section( 'aat_main_section', __( 'Main Settings', 'ai-alt-text' ), '__return_false', Ai_Alt_Text::PAGE_SLUG );

		add_settings_field(
			'api_key',
			__( 'OpenAI API Key', 'ai-alt-text' ),
			array( $this, 'render_field_api_key' ),
			Ai_Alt_Text::PAGE_SLUG,
			'aat_main_section'
		);

		add_settings_field(
			'model',
			__( 'Model', 'ai-alt-text' ),
			array( $this, 'render_field_model' ),
			Ai_Alt_Text::PAGE_SLUG,
			'aat_main_section'
		);

		add_settings_field(
			'max_chars',
			__( 'Character Limit', 'ai-alt-text' ),
			array( $this, 'render_field_max_chars' ),
			Ai_Alt_Text::PAGE_SLUG,
			'aat_main_section'
		);

		add_settings_field(
			'image_detail',
			__( 'Image Analysis Detail Level', 'ai-alt-text' ),
			array( $this, 'render_field_image_detail' ),
			Ai_Alt_Text::PAGE_SLUG,
			'aat_main_section'
		);

		add_settings_field(
			'auto_on_upload',
			__( 'Auto-generation on Upload', 'ai-alt-text' ),
			array( $this, 'render_field_auto_on_upload' ),
			Ai_Alt_Text::PAGE_SLUG,
			'aat_main_section'
		);

		add_settings_field(
			'create_translations',
			__( 'Language Versions Creation (Polylang)', 'ai-alt-text' ),
			array( $this, 'render_field_create_translations' ),
			Ai_Alt_Text::PAGE_SLUG,
			'aat_main_section'
		);

		add_settings_field(
			'retry_attempts',
			__( 'Retry Attempts on Errors', 'ai-alt-text' ),
			array( $this, 'render_field_retry_attempts' ),
			Ai_Alt_Text::PAGE_SLUG,
			'aat_main_section'
		);
	}

	/**
	 * Render the API key field.
	 *
	 * @return void
	 */
	public function render_field_api_key() {
		$o = Ai_Alt_Text::get_options();
		printf(
			'<input type="password" style="width:420px" name="%s[api_key]" value="%s" placeholder="sk-..."/>
			<p class="description">%s</p>',
			esc_attr( Ai_Alt_Text::OPT_KEY ),
			esc_attr( $o['api_key'] ),
			esc_html__( 'Stored in wp_options. Your server needs internet access permissions.', 'ai-alt-text' )
		);
	}

	/**
	 * Render the model selection field.
	 *
	 * @return void
	 */
	public function render_field_model() {
		$o = Ai_Alt_Text::get_options();

		$models = array(
			'gpt-4o'       => 'gpt-4o',
			'gpt-4o-mini'  => __( 'gpt-4o-mini (recommended: fast and cheap)', 'ai-alt-text' ),
			'gpt-4.1-mini' => 'gpt-4.1-mini',
		);

		echo '<select name="' . esc_attr( Ai_Alt_Text::OPT_KEY ) . '[model]">';
		foreach ( $models as $val => $label ) {
			printf(
				'<option value="%s" %s>%s</option>',
				esc_attr( $val ),
				selected( $o['model'], $val, false ),
				esc_html( $label )
			);
		}
		echo '</select>';
	}

	/**
	 * Render the character limit field.
	 *
	 * @return void
	 */
	public function render_field_max_chars() {
		$o = Ai_Alt_Text::get_options();
		printf(
			'<input type="number" min="30" max="500" name="%s[max_chars]" value="%s"/>
			<p class="description">%s</p>',
			esc_attr( Ai_Alt_Text::OPT_KEY ),
			esc_attr( $o['max_chars'] ),
			esc_html__( 'Short, descriptive alt up to ~120 characters is optimal.', 'ai-alt-text' )
		);
	}

	/**
	 * Render the image detail level field.
	 *
	 * @return void
	 */
	public function render_field_image_detail() {
		$o = Ai_Alt_Text::get_options();
		?>
		<select name="<?php echo esc_attr( Ai_Alt_Text::OPT_KEY ); ?>[image_detail]">
			<option value="auto" <?php selected( $o['image_detail'], 'auto' ); ?>><?php esc_html_e( 'Auto (recommended)', 'ai-alt-text' ); ?></option>
			<option value="low" <?php selected( $o['image_detail'], 'low' ); ?>><?php esc_html_e( 'Low (faster/cheaper)', 'ai-alt-text' ); ?></option>
			<option value="high" <?php selected( $o['image_detail'], 'high' ); ?>><?php esc_html_e( 'High (better OCR/details)', 'ai-alt-text' ); ?></option>
		</select>
		<p class="description"><?php esc_html_e( 'Affects the quality of small text and fine detail recognition.', 'ai-alt-text' ); ?></p>
		<?php
	}

	/**
	 * Render the auto-generation on upload field.
	 *
	 * @return void
	 */
	public function render_field_auto_on_upload() {
		$o = Ai_Alt_Text::get_options();
		printf(
			'<label><input type="checkbox" name="%s[auto_on_upload]" value="1" %s> %s</label>',
			esc_attr( Ai_Alt_Text::OPT_KEY ),
			checked( $o['auto_on_upload'], 1, false ),
			esc_html__( 'Generate alt text immediately after image upload', 'ai-alt-text' )
		);
	}

	/**
	 * Render the create translations field.
	 *
	 * @return void
	 */
	public function render_field_create_translations() {
		$o = Ai_Alt_Text::get_options();
		printf(
			'<label><input type="checkbox" name="%s[create_translations]" value="1" %s> %s</label>
			<p class="description">%s</p>',
			esc_attr( Ai_Alt_Text::OPT_KEY ),
			checked( $o['create_translations'], 1, false ),
			esc_html__( 'Create new attachments for missing language versions', 'ai-alt-text' ),
			esc_html__( 'If enabled: creates new attachment records for languages that don\'t have an image version (referencing the same file). If disabled: processes only existing language versions.', 'ai-alt-text' )
		);
	}

	/**
	 * Render the retry attempts field.
	 *
	 * @return void
	 */
	public function render_field_retry_attempts() {
		$o = Ai_Alt_Text::get_options();
		printf(
			'<input type="number" min="1" max="5" name="%s[retry_attempts]" value="%s"/>
			<p class="description">%s</p>',
			esc_attr( Ai_Alt_Text::OPT_KEY ),
			esc_attr( $o['retry_attempts'] ),
			esc_html__( 'Number of retry attempts for rate limit or other temporary OpenAI API errors (1-5). Exponential backoff is applied for rate limits.', 'ai-alt-text' )
		);
	}

	/**
	 * Render the plugin settings page.
	 *
	 * @return void
	 */
	public function render_settings_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'AI Alt Text (OpenAI + Polylang)', 'ai-alt-text' ); ?></h1>
			<form method="post" action="options.php">
				<?php
				settings_fields( Ai_Alt_Text::OPT_KEY );
				do_settings_sections( Ai_Alt_Text::PAGE_SLUG );
				submit_button( __( 'Save Settings', 'ai-alt-text' ) );
				?>
			</form>

			<hr>
			<h2><?php esc_html_e( 'Bulk Generation via Cron', 'ai-alt-text' ); ?></h2>
			<p><?php esc_html_e( 'Generate alt texts for all images without alt text. The process runs via WordPress Cron in background mode (processes 20 images per cycle). Progress updates automatically every 3 seconds.', 'ai-alt-text' ); ?></p>

			<button id="aat-bulk-generate" class="button button-secondary"><?php esc_html_e( 'Start Generation via Cron', 'ai-alt-text' ); ?></button>
			<button id="aat-reset-progress" class="button" style="margin-left: 10px;"><?php esc_html_e( 'Stop and Reset', 'ai-alt-text' ); ?></button>
			<button id="aat-trigger-cron" class="button" style="margin-left: 10px;">&#x1F504; <?php esc_html_e( 'Run One Cycle', 'ai-alt-text' ); ?></button>
			<button id="aat-clear-errors" class="button" style="margin-left: 10px;"><?php esc_html_e( 'Clear Errors', 'ai-alt-text' ); ?></button>

			<div id="aat-progress-container" style="display: none;">
				<div id="aat-progress-bar-wrapper">
					<div id="aat-progress-bar" style="width: 0%;"></div>
				</div>
				<div class="aat-progress-text"><?php esc_html_e( 'Loading...', 'ai-alt-text' ); ?></div>
			</div>

			<?php
			$current_errors = get_transient( Ai_Alt_Text::ERROR_TRANSIENT );
			if ( is_array( $current_errors ) && ! empty( $current_errors ) ) :
				?>
				<hr>
				<h3><?php esc_html_e( 'Recent Errors:', 'ai-alt-text' ); ?></h3>
				<div style="background: #fff2f2; border: 1px solid #d63638; padding: 10px; border-radius: 4px; max-height: 300px; overflow-y: auto;">
					<?php foreach ( $current_errors as $error ) : ?>
						<?php $style = 'success' === $error['type'] ? 'color: #1a7f37;' : 'color: #d63638;'; ?>
						<p style="<?php echo esc_attr( $style ); ?>">
							<strong><?php echo esc_html( $error['type'] ); ?></strong>: <?php echo esc_html( $error['message'] ); ?>
							<em>(<?php echo esc_html( $error['time'] ); ?>)</em>
						</p>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Enqueue admin styles and scripts with inline bulk generation logic.
	 *
	 * @return void
	 */
	public function enqueue_scripts() {
		// Global progress bar styles (visible on all admin pages).
		wp_add_inline_style(
			'wp-admin',
			'
			.aat-progress-notice {
				position: relative;
				overflow: hidden;
			}
			.aat-progress-notice .aat-progress-bg {
				position: absolute;
				top: 0; left: 0;
				height: 100%;
				background: linear-gradient(90deg, rgba(0,115,170,0.1), rgba(0,115,170,0.05));
				transition: width 0.3s ease;
			}
			.aat-progress-notice .aat-progress-content {
				position: relative;
				z-index: 1;
			}
			.aat-progress-bar-mini {
				background: #f0f0f1;
				height: 8px;
				border-radius: 4px;
				margin: 8px 0;
				overflow: hidden;
			}
			.aat-progress-bar-mini .aat-progress-fill {
				background: #0073aa;
				height: 100%;
				transition: width 0.3s ease;
				border-radius: 4px;
			}
			#aat-progress-container {
				margin: 20px 0;
				padding: 15px;
				background: #f9f9f9;
				border: 1px solid #ddd;
				border-radius: 5px;
			}
			#aat-progress-bar-wrapper {
				width: 100%;
				height: 20px;
				background-color: #f1f1f1;
				border-radius: 10px;
				overflow: hidden;
				margin: 10px 0;
				box-shadow: inset 0 1px 3px rgba(0,0,0,0.1);
			}
			#aat-progress-bar {
				height: 100%;
				background: linear-gradient(90deg, #0073aa, #005a87);
				width: 0%;
				transition: width 0.5s ease;
				border-radius: 10px;
			}
			.aat-progress-text {
				font-weight: bold;
				color: #333;
				margin: 10px 0;
			}
			.aat-processing-indicator {
				animation: aat-pulse 2s infinite;
			}
			@keyframes aat-pulse {
				0%   { opacity: 1; }
				50%  { opacity: 0.7; }
				100% { opacity: 1; }
			}
		'
		);

		wp_enqueue_script( 'jquery' );

		$bulk_nonce = wp_create_nonce( Ai_Alt_Text::BULK_NONCE );

		wp_add_inline_script(
			'jquery',
			'jQuery(document).ready(function($) {
				var progressTimer = null;

				checkExistingProgress();

				function checkExistingProgress() {
					$.post(ajaxurl, { action: "aat_get_progress", nonce: "' . esc_js( $bulk_nonce ) . '" }, function(response) {
						if (response.success && response.data.exists) {
							updateProgressDisplay(response.data);
							if (!response.data.is_completed) {
								$("#aat-progress-container").show();
								startProgressPolling();
							}
						}
					});
				}

				function updateProgressDisplay(data) {
					var percentage = data.percentage || 0;
					$("#aat-progress-bar, .aat-progress-fill, .aat-progress-bg").css("width", percentage + "%");

					var statusText = "Processed: " + data.processed + "/" + data.total + " (" + percentage + "%) | Generated: " + data.generated;
					if (data.errors > 0) {
						statusText += " | Errors: " + data.errors;
					}

					if (data.is_completed) {
						statusText = "\u2705 Process completed! Generated: " + data.generated + " alt texts";
						$(".aat-progress-text").removeClass("aat-processing-indicator");
						$(".aat-progress-content__actions-btn--hide").show();
					} else {
						$(".aat-progress-text").addClass("aat-processing-indicator");
					}

					$(".aat-progress-text").text(statusText);

					var infoText = "Started: " + data.started_at;
					if (data.last_update) { infoText += " | Last change: " + data.last_update; }
					if (data.completed_at) { infoText += " | Completed: " + data.completed_at; }
					infoText += " | Status: " + data.status;
					$(".aat-progress-content__info").text(infoText);
				}

				function startProgressPolling() {
					if (progressTimer) return;
					progressTimer = setInterval(function() {
						$.post(ajaxurl, { action: "aat_get_progress", nonce: "' . esc_js( $bulk_nonce ) . '" }, function(response) {
							if (response.success && response.data.exists) {
								updateProgressDisplay(response.data);
								if (response.data.is_completed) {
									stopProgressPolling();
								}
							}
						});
					}, 3000);
				}

				function stopProgressPolling() {
					if (progressTimer) {
						clearInterval(progressTimer);
						progressTimer = null;
					}
				}

				$("#aat-bulk-generate").on("click", function(e) {
					e.preventDefault();
					var $btn = $(this);
					$btn.prop("disabled", true).text("Starting...");

					$.post(ajaxurl, { action: "aat_start_cron_generation", nonce: "' . esc_js( $bulk_nonce ) . '" }, function(response) {
						if (response.success) {
							var data = response.data;
							if (data.total === 0) {
								alert("No images need alt text generation.");
								$btn.prop("disabled", false).text("Start Generation via Cron");
								return;
							}
							$("#aat-progress-container").show();
							$(".aat-progress-text").text("Starting... Total: " + data.total);
							startProgressPolling();
							$btn.prop("disabled", false).text("Start Generation via Cron");
						} else {
							alert("Error: " + (response.data || "Unknown error"));
							$btn.prop("disabled", false).text("Start Generation via Cron");
						}
					}).fail(function() {
						alert("Request failed. Check server logs.");
						$btn.prop("disabled", false).text("Start Generation via Cron");
					});
				});

				$("#aat-reset-progress").on("click", function(e) {
					e.preventDefault();
					if (!confirm("Stop the current process and reset progress?")) return;
					stopProgressPolling();
					$.post(ajaxurl, { action: "aat_reset_progress", nonce: "' . esc_js( $bulk_nonce ) . '" }, function(response) {
						if (response.success) {
							$("#aat-progress-container").hide();
							$(".aat-progress-text").text("Loading...");
							$("#aat-progress-bar").css("width", "0%");
							alert("Progress reset.");
						}
					});
				});

				$("#aat-trigger-cron").on("click", function(e) {
					e.preventDefault();
					var $btn = $(this);
					$btn.prop("disabled", true).text("Running...");
					$.post(ajaxurl, { action: "aat_trigger_cron", nonce: "' . esc_js( $bulk_nonce ) . '" }, function(response) {
						alert(response.success ? "Cron cycle started manually." : "Error: " + (response.data || "Unknown"));
						$btn.prop("disabled", false).text("\uD83D\uDD04 Run One Cycle");
					});
				});

				$("#aat-clear-errors").on("click", function(e) {
					e.preventDefault();
					$.post(ajaxurl, { action: "aat_clear_errors", nonce: "' . esc_js( $bulk_nonce ) . '" }, function() {
						location.reload();
					});
				});
			});'
		);
	}

	/**
	 * Display stored admin notices and the progress bar.
	 *
	 * @return void
	 */
	public function show_admin_notices() {
		$progress = get_option( Ai_Alt_Text::PROGRESS_OPTION, null );

		if ( $progress && isset( $progress['total'], $progress['processed'] ) ) {
			$this->show_progress_notice( $progress );
		}

		$errors = get_transient( Ai_Alt_Text::ERROR_TRANSIENT );
		if ( ! is_array( $errors ) || empty( $errors ) ) {
			return;
		}

		// Clear errors only on the plugin's own settings page.
		$screen = get_current_screen();
		if ( $screen && 'settings_page_' . Ai_Alt_Text::PAGE_SLUG === $screen->id ) {
			delete_transient( Ai_Alt_Text::ERROR_TRANSIENT );
		}
	}

	/**
	 * Render the progress bar admin notice.
	 *
	 * @param array $progress Progress data from the database.
	 *
	 * @return void
	 */
	private function show_progress_notice( $progress ) {
		$total        = intval( $progress['total'] );
		$processed    = intval( $progress['processed'] );
		$generated    = intval( $progress['generated'] );
		$errors       = intval( $progress['errors'] ?? 0 );
		$is_completed = isset( $progress['status'] ) && 'completed' === $progress['status'];

		if ( 0 === $total ) {
			return;
		}

		$percentage = min( 100, round( ( $processed / $total ) * 100 ) );
		$status     = $is_completed ? 'completed' : 'in progress';
		$started_at = $progress['started_at'] ?? 'unknown';
		?>
		<div class="notice notice-info aat-progress-notice">
			<div class="aat-progress-bg" style="width: <?php echo esc_attr( $percentage ); ?>%;"></div>
			<div class="aat-progress-content">
				<p>
					<strong>
						&#x1F504; <?php echo esc_html( 'AI Alt Text — Cron generation ' . $status ); ?>
					</strong>
				</p>
				<p style="margin: 8px 0 4px 0;">
					<?php if ( $is_completed ) : ?>
						<span class="aat-progress-text" style="font-weight: bold;">
							&#x2705; 
							<?php
							// translators: %d: number of alt texts generated.
							echo esc_html( sprintf( __( 'Process completed! Generated: %d alt texts', 'ai-alt-text' ), $generated ) );
							?>
						</span>
					<?php else : ?>
						<span class="aat-progress-text" style="font-weight: bold;">
							<?php
							// translators: 1: processed count, 2: total count, 3: percentage.
							echo esc_html( sprintf( __( 'Processed: %1$d/%2$d (%3$d%%)', 'ai-alt-text' ), $processed, $total, $percentage ) );
							?>
							<?php if ( $errors > 0 ) : ?>
								| 
								<?php
								// translators: %d: number of errors.
								echo esc_html( sprintf( __( 'Errors: %d', 'ai-alt-text' ), $errors ) );
								?>
							<?php endif; ?>
						</span>
					<?php endif; ?>
				</p>

				<p class="aat-progress-content__info" style="font-size: 11px; color: #666; margin: 4px 0;">
					<?php echo esc_html( 'Started: ' . $started_at ); ?>
					<?php if ( isset( $progress['last_update'] ) ) : ?>
						| <?php echo esc_html( 'Last change: ' . $progress['last_update'] ); ?>
					<?php endif; ?>
					<?php if ( isset( $progress['completed_at'] ) ) : ?>
						| <?php echo esc_html( 'Completed: ' . $progress['completed_at'] ); ?>
					<?php endif; ?>
					| <?php echo esc_html( 'Status: ' . ( $progress['status'] ?? 'unknown' ) ); ?>
				</p>

				<div class="aat-progress-bar-mini">
					<div class="aat-progress-fill" style="width: <?php echo esc_attr( $percentage ); ?>%;"></div>
				</div>

				<div class="aat-progress-content__actions">
					<p class="aat-progress-content__actions-text" style="font-size: 12px; color: #646970; margin-top: 8px;">
						<?php esc_html_e( 'Cron process is running in background mode. Progress updates automatically.', 'ai-alt-text' ); ?>
					</p>
					<p style="margin-top: 8px;">
						<a href="<?php echo esc_url( admin_url( 'options-general.php?page=' . Ai_Alt_Text::PAGE_SLUG ) ); ?>" class="button button-primary button-small">
							<?php esc_html_e( 'Go to plugin settings', 'ai-alt-text' ); ?>
						</a>
						<a class="aat-progress-content__actions-btn aat-progress-content__actions-btn--hide button button-small"
							style="<?php echo $is_completed ? '' : 'display:none;'; ?>"
							href="<?php echo esc_url( add_query_arg( 'aat_hide_progress', '1' ) ); ?>">
							<?php esc_html_e( 'Hide this message', 'ai-alt-text' ); ?>
						</a>
					</p>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Handle the hide-progress query string action.
	 *
	 * @return void
	 */
	public function handle_hide_progress() {
		if ( isset( $_GET['aat_hide_progress'] ) && current_user_can( 'manage_options' ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			delete_option( Ai_Alt_Text::PROGRESS_OPTION );
			wp_safe_redirect( remove_query_arg( 'aat_hide_progress' ) );
			exit;
		}
	}

	/**
	 * Automatically clean up progress data once the process is completed.
	 *
	 * @return void
	 */
	public function cleanup_completed_progress() {
		$progress = get_option( Ai_Alt_Text::PROGRESS_OPTION, null );

		if ( $progress && isset( $progress['status'] ) && 'completed' === $progress['status'] ) {
			delete_option( Ai_Alt_Text::PROGRESS_OPTION );
		}
	}

	/**
	 * Handle the legacy form POST for bulk generation (non-AJAX fallback).
	 *
	 * @return void
	 */
	public function handle_generate_missing() {
		if ( ! current_user_can( 'upload_files' ) ) {
			wp_die( esc_html__( 'Insufficient permissions.', 'ai-alt-text' ) );
		}

		check_admin_referer( Ai_Alt_Text::NONCE_ACTION );

		$ids   = Generator::get_ids_needing_alt();
		$count = 0;

		foreach ( $ids as $id ) {
			if ( true === Generator::generate_for_attachment( $id ) ) {
				++$count;
			}
		}

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'          => Ai_Alt_Text::PAGE_SLUG,
					'aat_bulk_done' => $count,
				),
				admin_url( 'options-general.php' )
			)
		);
		exit;
	}
}
