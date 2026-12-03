<?php
/**
 * Settings → Puchkoo AI page.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AIBA_Admin {

	const SLUG = 'puchkoo-ai';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_post_aiba_theme_color', array( __CLASS__, 'theme_color_again' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( AIBA_FILE ), array( __CLASS__, 'action_links' ) );
		foreach ( array( 'test_provider', 'list_models', 'rebuild', 'view_knowledge', 'ask', 'clear_log' ) as $a ) {
			add_action( 'wp_ajax_aiba_' . $a, array( __CLASS__, 'ajax_' . $a ) );
		}
	}

	/** "Check again" next to Match my website: looks for the website's colour once more. */
	public static function theme_color_again() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'puchkoo-ai' ) );
		}
		check_admin_referer( 'aiba_theme_color' );
		if ( class_exists( 'AIBA_Theme_Color' ) ) {
			AIBA_Theme_Color::refresh();
		}
		wp_safe_redirect( admin_url( 'options-general.php?page=' . self::SLUG . '#look' ) );
		exit;
	}

	public static function menu() {
		add_options_page( __( 'Puchkoo AI', 'puchkoo-ai' ), __( 'Puchkoo AI', 'puchkoo-ai' ), 'manage_options', self::SLUG, array( __CLASS__, 'page' ) );
	}

	public static function register() {
		register_setting(
			'aiba',
			AIBA_Settings::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( 'AIBA_Settings', 'sanitize' ),
				'show_in_rest'      => false,
			)
		);
	}

	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'options-general.php?page=' . self::SLUG ) ) . '">' . esc_html__( 'Settings', 'puchkoo-ai' ) . '</a>' );
		return $links;
	}

	public static function assets( $hook ) {
		if ( 'settings_page_' . self::SLUG !== $hook ) {
			return;
		}
		wp_enqueue_style( 'aiba-admin', AIBA_URL . 'assets/admin.css', array( 'dashicons' ), AIBA_VERSION . '.' . (int) @filemtime( AIBA_DIR . 'assets/admin.css' ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		wp_enqueue_script( 'aiba-admin', AIBA_URL . 'assets/admin.js', array(), AIBA_VERSION . '.' . (int) @filemtime( AIBA_DIR . 'assets/admin.js' ), true ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		wp_add_inline_script(
			'aiba-admin',
			'window.AIBA_ADMIN = ' . wp_json_encode(
				array(
					'ajax'  => admin_url( 'admin-ajax.php' ),
					'nonce' => wp_create_nonce( 'aiba_admin' ),
					'i18n'  => array(
						'working'       => __( 'Working…', 'puchkoo-ai' ),
						'thinking'      => __( 'Thinking…', 'puchkoo-ai' ),
						'ok'            => /* translators: 1: AI model name, 2: number of seconds */ __( 'Connected! %1$s answered in %2$d seconds.', 'puchkoo-ai' ),
						'saveFirst'     => __( 'Now click Save settings, otherwise the chat cannot use this key.', 'puchkoo-ai' ),
						'loadingModels' => __( 'Loading the models this key can use…', 'puchkoo-ai' ),
						'modelsLoaded'  => /* translators: %d: number of AI models */ __( '%d models loaded. Pick one from the list.', 'puchkoo-ai' ),
						'modelsCount'   => /* translators: %d: number of AI models */ __( '%d models available', 'puchkoo-ai' ),
						'chars'         => /* translators: %d: number of characters */ __( '%d characters', 'puchkoo-ai' ),
						'wouldOpen'     => __( 'would open', 'puchkoo-ai' ),
						'langNone'      => __( 'No language chosen: the chat will use English.', 'puchkoo-ai' ),
						'langOne'       => __( '1 language chosen. The chat uses it without asking.', 'puchkoo-ai' ),
						'langMany'      => /* translators: %d: number of languages */ __( '%d languages chosen. Customers pick one when the chat opens.', 'puchkoo-ai' ),
					),
				)
			) . ';',
			'before'
		);
	}

	/* ------------------------------------------------------------------ */
	/* Page                                                                */
	/* ------------------------------------------------------------------ */

	public static function page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$s         = AIBA_Settings::get();
		$providers = AIBA_Settings::providers();
		$opt       = AIBA_Settings::OPTION;
		$stats     = null;
		$primary   = AIBA_Provider::make( $s['provider'] );
		AIBA_Knowledge::get_text( $primary ? $primary->max_knowledge_chars() : 0, $stats );
		$last_err = get_option( 'aiba_last_error' );
		$has_main = (bool) AIBA_Settings::get_key( $s['provider'] );
		$has_shop = AIBA_Knowledge::has_woocommerce();
		$today    = (int) get_transient( 'aiba_daily_' . wp_date( 'Ymd' ) );
		$limit    = max( 1, (int) $s['limit_per_day'] );
		$names    = array();
		foreach ( array_keys( $providers ) as $pid ) {
			$info           = self::provider_info( $pid );
			$names[ $pid ] = $info[0];
		}
		// A provider with a saved key that could be the backup.
		$spare = '';
		foreach ( array_keys( $providers ) as $pid ) {
			if ( $pid !== $s['provider'] && AIBA_Settings::get_key( $pid ) ) {
				$spare = $pid;
				break;
			}
		}
		$panels = array(
			'overview' => array( 'dashicons-dashboard', __( 'Overview', 'puchkoo-ai' ), ! $has_main ),
			'models'   => array( 'dashicons-cloud', __( 'AI models', 'puchkoo-ai' ), ! $has_main || ! $s['backup_provider'] ),
			'business' => array( 'dashicons-store', __( 'Business', 'puchkoo-ai' ), '' === trim( (string) $s['business_info'] ) ),
			'forms'    => array( 'dashicons-feedback', __( 'Forms & booking', 'puchkoo-ai' ), false ),
			'shop'     => array( 'dashicons-cart', __( 'Shop features', 'puchkoo-ai' ), false ),
			'content'  => array( 'dashicons-media-text', __( 'Website content', 'puchkoo-ai' ), false ),
			'voice'    => array( 'dashicons-microphone', __( 'Voice', 'puchkoo-ai' ), false ),
			'look'     => array( 'dashicons-admin-appearance', __( 'Appearance & limits', 'puchkoo-ai' ), false ),
			'log'      => array( 'dashicons-format-chat', __( 'Conversations', 'puchkoo-ai' ), false ),
		);
		/**
		 * Filters the sections of the settings page: key => array( dashicon, label, needs attention ). An add-on that
		 * adds a section prints it with the aiba_admin_sections action.
		 *
		 * @param array $panels
		 * @param array $s      The saved settings.
		 */
		$panels = (array) apply_filters( 'aiba_admin_panels', $panels, $s );
		$live = $s['enabled'] && $has_main;
		?>
		<div class='wrap aiba-admin'>
			<div class='aiba-head'>
				<div class='aiba-logo' aria-hidden='true'><svg viewBox='0 0 24 24'><path fill='currentColor' d='M10 2.5l1.9 5.6 5.6 1.9-5.6 1.9L10 17.5l-1.9-5.6L2.5 10l5.6-1.9L10 2.5z'/><path fill='currentColor' d='M18 13l.9 2.6 2.6.9-2.6.9L18 20l-.9-2.6-2.6-.9 2.6-.9L18 13z'/></svg></div>
				<div class='aiba-head-text'>
					<h1><?php esc_html_e( 'Puchkoo AI', 'puchkoo-ai' ); ?></h1>
					<p><?php echo esc_html( self::text( 'intro', __( 'Learns your business from your website, answers customers by text and voice in the languages you choose, and sends them to the right form, booking page or product.', 'puchkoo-ai' ) ) ); ?></p>
				</div>
				<div class='aiba-head-actions'>
					<span class='aiba-pill <?php echo $live ? 'is-ok' : 'is-bad'; ?>'><span class='aiba-pill-dot'></span><?php echo esc_html( $live ? __( 'Chat is live', 'puchkoo-ai' ) : ( $s['enabled'] ? __( 'Needs an API key', 'puchkoo-ai' ) : __( 'Chat is turned off', 'puchkoo-ai' ) ) ); ?></span>
					<a class='button' href='<?php echo esc_url( home_url( '/' ) ); ?>' target='_blank' rel='noopener noreferrer'><?php esc_html_e( 'Open website', 'puchkoo-ai' ); ?> <span class='dashicons dashicons-external' aria-hidden='true'></span></a>
				</div>
			</div>
			<hr class='wp-header-end'>

			<form method='post' action='options.php' class='aiba-form' id='aiba-form'>
				<?php settings_fields( 'aiba' ); ?>
				<input type='hidden' name='<?php echo esc_attr( $opt ); ?>[_cb]' value='<?php echo esc_attr( self::form_boxes() ); ?>'>
				<div class='aiba-layout'>
					<nav class='aiba-nav' aria-label='<?php esc_attr_e( 'Settings sections', 'puchkoo-ai' ); ?>'>
						<?php foreach ( $panels as $key => $item ) : ?>
							<a href='#<?php echo esc_attr( $key ); ?>' class='aiba-nav-item' data-panel='<?php echo esc_attr( $key ); ?>'>
								<span class='dashicons <?php echo esc_attr( $item[0] ); ?>' aria-hidden='true'></span>
								<span class='aiba-nav-label'><?php echo esc_html( $item[1] ); ?></span>
								<?php if ( ! empty( $item[2] ) ) : ?>
									<span class='aiba-nav-flag' title='<?php esc_attr_e( 'Needs attention', 'puchkoo-ai' ); ?>'></span>
								<?php endif; ?>
							</a>
						<?php endforeach; ?>
					</nav>
					<div class='aiba-main'>

						<?php /* ---------- OVERVIEW ---------- */ ?>
						<section class='aiba-panel' data-panel='overview'>
							<?php self::panel_head( __( 'Overview', 'puchkoo-ai' ), __( 'How your assistant is doing right now.', 'puchkoo-ai' ) ); ?>
							<?php if ( ! $has_main ) : ?>
								<div class='aiba-alert is-bad'><span class='dashicons dashicons-warning' aria-hidden='true'></span><div><strong><?php esc_html_e( 'The chat cannot answer yet.', 'puchkoo-ai' ); ?></strong> <?php printf( /* translators: %s: AI provider name */ esc_html__( 'No API key is saved for your main AI (%s).', 'puchkoo-ai' ), esc_html( $names[ $s['provider'] ] ) ); ?> <a href='#models' data-goto='models'><?php esc_html_e( 'Add it in AI models', 'puchkoo-ai' ); ?></a></div></div>
							<?php endif; ?>
							<?php self::fields( 'overview', $s ); ?>
							<div class='aiba-stats'>
								<div class='aiba-stat'>
									<span class='aiba-stat-label'><?php esc_html_e( 'Main AI', 'puchkoo-ai' ); ?></span>
									<span class='aiba-stat-value'><?php echo esc_html( $names[ $s['provider'] ] ); ?></span>
									<span class='aiba-stat-sub'><?php echo esc_html( $s[ $s['provider'] . '_model' ] ); ?></span>
									<span class='aiba-stat-foot'>
										<?php if ( $s['backup_provider'] ) : ?>
											<span class='aiba-chip is-ok'><?php printf( /* translators: %s: AI provider name */ esc_html__( 'Backup: %s', 'puchkoo-ai' ), esc_html( $names[ $s['backup_provider'] ] ) ); ?></span>
										<?php else : ?>
											<a href='#models' data-goto='models' class='aiba-chip is-warn'><?php esc_html_e( 'No backup AI', 'puchkoo-ai' ); ?></a>
										<?php endif; ?>
										<?php if ( get_transient( 'aiba_cooldown_' . $s['provider'] ) ) : ?>
											<span class='aiba-chip is-warn'><?php esc_html_e( 'At its limit, backup is answering', 'puchkoo-ai' ); ?></span>
										<?php endif; ?>
									</span>
								</div>
								<div class='aiba-stat'>
									<span class='aiba-stat-label'><?php esc_html_e( 'Questions today', 'puchkoo-ai' ); ?></span>
									<span class='aiba-stat-value'><?php echo esc_html( number_format_i18n( $today ) ); ?> <small>/ <?php echo esc_html( number_format_i18n( $limit ) ); ?></small></span>
									<span class='aiba-meter'><span style='width:<?php echo esc_attr( (string) min( 100, round( $today * 100 / $limit ) ) ); ?>%'></span></span>
									<span class='aiba-stat-sub'><?php esc_html_e( 'Daily limit for the whole site. Your own tests are not counted.', 'puchkoo-ai' ); ?></span>
								</div>
								<div class='aiba-stat'>
									<span class='aiba-stat-label'><?php esc_html_e( 'Website knowledge', 'puchkoo-ai' ); ?></span>
									<span class='aiba-stat-value'><?php printf( /* translators: 1: pages the assistant read, 2: all pages */ esc_html__( '%1$d of %2$d pages', 'puchkoo-ai' ), (int) $stats['pages_included'], (int) $stats['pages_total'] ); ?></span>
									<span class='aiba-stat-sub' id='aiba-kstats'><?php printf( /* translators: %s: number of characters */ esc_html__( '%s characters loaded.', 'puchkoo-ai' ), esc_html( number_format_i18n( $stats['chars'] ) ) ); ?> <?php echo $has_shop ? esc_html__( 'Products are searched live.', 'puchkoo-ai' ) : ''; ?> <?php echo ! empty( $stats['built_at'] ) ? esc_html( sprintf( /* translators: %s: time ago */ __( 'Read %s ago; it updates by itself whenever your website changes.', 'puchkoo-ai' ), human_time_diff( (int) $stats['built_at'] ) ) ) : ''; ?></span>
									<span class='aiba-stat-foot'>
										<button type='button' class='button button-small' id='aiba-rebuild'><span class='dashicons dashicons-update' aria-hidden='true'></span> <?php esc_html_e( 'Re-read website', 'puchkoo-ai' ); ?></button>
										<button type='button' class='button button-small' id='aiba-view'><?php esc_html_e( 'View', 'puchkoo-ai' ); ?></button>
									</span>
								</div>
								<div class='aiba-stat'>
									<span class='aiba-stat-label'><?php esc_html_e( 'Last problem', 'puchkoo-ai' ); ?></span>
									<?php if ( is_array( $last_err ) && ! empty( $last_err['message'] ) ) : ?>
										<span class='aiba-stat-text is-bad'><?php echo esc_html( $last_err['message'] ); ?></span>
										<span class='aiba-stat-sub'><?php printf( /* translators: %s: how long ago, e.g. 5 mins */ esc_html__( '%s ago', 'puchkoo-ai' ), esc_html( human_time_diff( (int) $last_err['time'] ) ) ); ?></span>
									<?php else : ?>
										<span class='aiba-stat-value is-ok'><?php esc_html_e( 'All good', 'puchkoo-ai' ); ?></span>
										<span class='aiba-stat-sub'><?php esc_html_e( 'No problems so far.', 'puchkoo-ai' ); ?></span>
									<?php endif; ?>
								</div>
							</div>
							<pre id='aiba-knowledge' class='aiba-knowledge' hidden></pre>
							<div class='aiba-card'>
								<div class='aiba-card-head'>
									<h3><?php esc_html_e( 'Try it here', 'puchkoo-ai' ); ?></h3>
									<p><?php esc_html_e( 'Ask a question the way a customer would. This uses your saved settings.', 'puchkoo-ai' ); ?></p>
								</div>
								<div class='aiba-try-row' data-nosave='1'>
									<input type='text' id='aiba-q' class='aiba-input' placeholder='<?php esc_attr_e( 'e.g. Do you have wireless headphones?', 'puchkoo-ai' ); ?>'>
									<button type='button' class='button button-primary' id='aiba-ask'><?php esc_html_e( 'Ask', 'puchkoo-ai' ); ?></button>
								</div>
								<div id='aiba-answer' class='aiba-answer' hidden></div>
							</div>
						</section>

						<?php /* ---------- AI MODELS ---------- */ ?>
						<section class='aiba-panel' data-panel='models' hidden>
							<?php self::panel_head( __( 'AI models', 'puchkoo-ai' ), __( 'Choose which AI answers your customers. If the main one fails or reaches its free limit, the backup answers instead.', 'puchkoo-ai' ) ); ?>
							<div class='aiba-card'>
								<div class='aiba-route'>
									<div class='aiba-route-step'>
										<label for='aiba-provider'><?php esc_html_e( 'Main AI', 'puchkoo-ai' ); ?></label>
										<select id='aiba-provider' class='aiba-input' name='<?php echo esc_attr( $opt ); ?>[provider]'>
											<?php foreach ( array_keys( $providers ) as $id ) : ?>
												<option value='<?php echo esc_attr( $id ); ?>' <?php selected( $s['provider'], $id ); ?>><?php echo esc_html( $names[ $id ] ); ?></option>
											<?php endforeach; ?>
										</select>
										<p class='aiba-help'><?php esc_html_e( 'Answers every question.', 'puchkoo-ai' ); ?></p>
									</div>
									<span class='aiba-route-arrow dashicons dashicons-arrow-right-alt' aria-hidden='true'></span>
									<div class='aiba-route-step'>
										<label for='aiba-backup'><?php esc_html_e( 'Backup AI', 'puchkoo-ai' ); ?></label>
										<select id='aiba-backup' class='aiba-input' name='<?php echo esc_attr( $opt ); ?>[backup_provider]'>
											<option value=''><?php esc_html_e( 'None', 'puchkoo-ai' ); ?></option>
											<?php foreach ( array_keys( $providers ) as $id ) : ?>
												<option value='<?php echo esc_attr( $id ); ?>' <?php selected( $s['backup_provider'], $id ); ?>><?php echo esc_html( $names[ $id ] ); ?></option>
											<?php endforeach; ?>
										</select>
										<p class='aiba-help'><?php esc_html_e( 'Takes over automatically when the main AI fails or runs out of free quota.', 'puchkoo-ai' ); ?></p>
									</div>
								</div>
								<?php if ( ! $s['backup_provider'] && $spare ) : ?>
									<div class='aiba-alert is-info'><span class='dashicons dashicons-lightbulb' aria-hidden='true'></span><div><?php printf( /* translators: %s: AI provider name */ esc_html__( 'Tip: a %s key is already saved. Use it as the backup so customers still get answers when the main AI is busy.', 'puchkoo-ai' ), '<strong>' . esc_html( $names[ $spare ] ) . '</strong>' ); ?> <button type='button' class='button-link' data-set-backup='<?php echo esc_attr( $spare ); ?>'><?php esc_html_e( 'Use it as backup', 'puchkoo-ai' ); ?></button></div></div>
								<?php endif; ?>
							</div>
							<div class='aiba-providers'>
								<?php foreach ( array_keys( $providers ) as $id ) : ?>
									<?php self::provider_card( $id, $s ); ?>
								<?php endforeach; ?>
							</div>
						</section>

						<?php /* ---------- BUSINESS ---------- */ ?>
						<section class='aiba-panel' data-panel='business' hidden>
							<?php self::panel_head( __( 'Business', 'puchkoo-ai' ), __( 'What the assistant should know about your business, and how it introduces itself.', 'puchkoo-ai' ) ); ?>
							<?php self::found_card( $s ); ?>
							<div class='aiba-card'>
								<?php self::field_open( __( 'Key business details', 'puchkoo-ai' ), 'aiba-info', __( 'The most important box. Add opening hours, address, phone, delivery and return policies, prices and common questions. The assistant trusts this over anything else.', 'puchkoo-ai' ) ); ?>
									<?php if ( '' === trim( (string) $s['business_info'] ) ) : ?>
										<div class='aiba-alert is-warn is-compact'><span class='dashicons dashicons-warning' aria-hidden='true'></span><div><?php esc_html_e( 'Still empty, so the assistant only knows what is on your pages and products.', 'puchkoo-ai' ); ?></div></div>
									<?php endif; ?>
									<textarea id='aiba-info' rows='10' class='aiba-input' name='<?php echo esc_attr( $opt ); ?>[business_info]' placeholder='<?php echo esc_attr( self::info_placeholder() ); ?>'><?php echo esc_textarea( $s['business_info'] ); ?></textarea>
									<span class='aiba-count' data-count-for='aiba-info'></span>
								<?php self::field_close(); ?>
								<?php self::field_open( __( 'Extra instructions', 'puchkoo-ai' ), 'aiba-custom', __( 'Optional rules for how the assistant answers.', 'puchkoo-ai' ) ); ?>
									<textarea id='aiba-custom' rows='4' class='aiba-input' name='<?php echo esc_attr( $opt ); ?>[custom_instructions]' placeholder='<?php esc_attr_e( 'e.g. Always mention free delivery on orders above Rs 999. Never promise delivery dates.', 'puchkoo-ai' ); ?>'><?php echo esc_textarea( $s['custom_instructions'] ); ?></textarea>
								<?php self::field_close(); ?>
							</div>
							<div class='aiba-card'>
								<?php self::field_open( __( 'Type of business', 'puchkoo-ai' ), 'aiba-type', __( 'Adds sensible safety rules, for example medical assistants never diagnose.', 'puchkoo-ai' ) ); ?>
									<select id='aiba-type' class='aiba-input' name='<?php echo esc_attr( $opt ); ?>[business_type]'>
										<?php foreach ( AIBA_Settings::business_types() as $id => $label ) : ?>
											<option value='<?php echo esc_attr( $id ); ?>' <?php selected( $s['business_type'], $id ); ?>><?php echo esc_html( $label ); ?></option>
										<?php endforeach; ?>
									</select>
								<?php self::field_close(); ?>
								<?php self::field_open( __( 'Assistant name', 'puchkoo-ai' ), 'aiba-name', __( 'Shown at the top of the chat.', 'puchkoo-ai' ) ); ?>
									<input id='aiba-name' type='text' class='aiba-input' name='<?php echo esc_attr( $opt ); ?>[assistant_name]' value='<?php echo esc_attr( $s['assistant_name'] ); ?>'>
								<?php self::field_close(); ?>
								<?php self::field_open( __( 'Welcome message', 'puchkoo-ai' ), 'aiba-welcome', __( 'The first message customers see when they open the chat.', 'puchkoo-ai' ) ); ?>
									<textarea id='aiba-welcome' rows='2' class='aiba-input' name='<?php echo esc_attr( $opt ); ?>[welcome_message]'><?php echo esc_textarea( $s['welcome_message'] ); ?></textarea>
								<?php self::field_close(); ?>
								<?php self::field_open( __( 'Chat languages', 'puchkoo-ai' ), '', __( 'Choose as many as you like. When the chat opens, customers pick one of them and the assistant replies only in that language until they ask to change it. With one language, the chat simply uses it and doesn\'t ask.', 'puchkoo-ai' ) ); ?>
									<input type='hidden' name='<?php echo esc_attr( $opt ); ?>[chat_languages_form]' value='1'>
									<div class='aiba-chips aiba-lang-chips'>
										<?php $aiba_langs = class_exists( 'AIBA_Languages' ) ? AIBA_Languages::selected() : array( 'en', 'hi' ); ?>
										<?php foreach ( ( class_exists( 'AIBA_Languages' ) ? AIBA_Languages::choices() : array() ) as $aiba_code => $aiba_label ) : ?>
											<label class='aiba-chip-check'><input type='checkbox' name='<?php echo esc_attr( $opt ); ?>[chat_languages][]' value='<?php echo esc_attr( $aiba_code ); ?>' <?php checked( in_array( $aiba_code, $aiba_langs, true ) ); ?>><span><?php echo esc_html( $aiba_label ); ?></span></label>
										<?php endforeach; ?>
									</div>
									<p class='aiba-lang-count' aria-live='polite'></p>

								<?php self::field_close(); ?>
							</div>
						</section>

						<?php /* ---------- FORMS & BOOKING ---------- */ ?>
						<section class='aiba-panel' data-panel='forms' hidden>
							<?php self::panel_head( __( 'Forms & booking', 'puchkoo-ai' ), self::text( 'forms_head', __( 'The assistant gives customers the link to the right form or booking page.', 'puchkoo-ai' ) ) ); ?>
							<div class='aiba-card'>
								<?php self::toggle( $s, 'forms_enabled', self::text( 'forms_title', __( 'Send customers to your forms', 'puchkoo-ai' ) ), self::text( 'forms_desc', __( 'Contact, booking, quote, enquiry and other forms made with Contact Form 7, WPForms, Gravity Forms, Fluent Forms, Ninja Forms, Formidable, Forminator, Elementor Pro or plain HTML. The assistant knows what each form is for and gives customers the link to the page with the right one, where they fill it in.', 'puchkoo-ai' ) ) ); ?>
								<?php self::forms_table(); ?>
							</div>
							<div class='aiba-card'>
								<?php self::toggle( $s, 'booking_enabled', self::text( 'booking_title', __( 'Send customers to your booking page', 'puchkoo-ai' ) ), self::text( 'booking_desc', __( 'Booking links (Calendly, Cal.com, Acuity, Zocdoc, Fresha, OpenTable and many more) are opened for the customer in a new tab, with their name and email filled in where the booking service allows it.', 'puchkoo-ai' ) ) ); ?>
								<?php self::booking_table(); ?>
							</div>
							<?php self::fields( 'forms', $s ); ?>
						</section>

						<?php /* ---------- SHOP ---------- */ ?>
						<section class='aiba-panel' data-panel='shop' hidden>
							<?php self::panel_head( __( 'Shop features', 'puchkoo-ai' ), self::text( 'shop_head', __( 'Products and the cart inside the chat (WooCommerce).', 'puchkoo-ai' ) ) ); ?>
							<?php if ( ! $has_shop ) : ?>
								<div class='aiba-alert is-info'><span class='dashicons dashicons-info' aria-hidden='true'></span><div><?php esc_html_e( 'WooCommerce is not active on this site, so these features are not used.', 'puchkoo-ai' ); ?></div></div>
							<?php endif; ?>
							<div class='aiba-card'>
								<div class='aiba-card-head'><h3><?php esc_html_e( 'Products in the chat', 'puchkoo-ai' ); ?></h3></div>
								<?php self::toggle( $s, 'show_products', __( 'Show popular products when the chat opens', 'puchkoo-ai' ), __( 'Three products with a picture, price and Add to cart button. Hidden and out-of-stock products are skipped, and the list refreshes every hour.', 'puchkoo-ai' ) ); ?>
								<?php self::field_open( __( 'Which products', 'puchkoo-ai' ), 'aiba-psource' ); ?>
									<select id='aiba-psource' class='aiba-input' name='<?php echo esc_attr( $opt ); ?>[products_source]'>
										<?php foreach ( AIBA_Products::sources() as $key => $label ) : ?>
											<option value='<?php echo esc_attr( $key ); ?>' <?php selected( $s['products_source'], $key ); ?>><?php echo esc_html( $label ); ?></option>
										<?php endforeach; ?>
									</select>
								<?php self::field_close(); ?>
								<?php self::field_open( __( 'Heading above the products', 'puchkoo-ai' ), 'aiba-ptitle' ); ?>
									<input id='aiba-ptitle' type='text' class='aiba-input' name='<?php echo esc_attr( $opt ); ?>[products_title]' value='<?php echo esc_attr( $s['products_title'] ); ?>'>
								<?php self::field_close(); ?>
								<?php self::toggle( $s, 'show_related', __( 'Show related products', 'puchkoo-ai' ), __( 'When a customer asks about a product, two or three related products are shown under it (You may also like).', 'puchkoo-ai' ) ); ?>
								<?php self::toggle( $s, 'sales_skills', __( 'Sales skills', 'puchkoo-ai' ), __( 'The assistant suggests one matching item after something is added to the cart, compares products honestly, offers cheaper alternatives when the price is too high, and reminds customers once about their cart. It never invents discounts or pressure. Linked products (WooCommerce Cross-sells and Upsells) are suggested first.', 'puchkoo-ai' ) ); ?>
							</div>
							<?php self::fields( 'shop', $s ); ?>
						</section>

						<?php /* ---------- WEBSITE CONTENT ---------- */ ?>
						<section class='aiba-panel' data-panel='content' hidden>
							<?php self::panel_head( __( 'Website content', 'puchkoo-ai' ), __( 'Which parts of your website the assistant reads.', 'puchkoo-ai' ) ); ?>
							<div class='aiba-card'>
								<?php self::toggle( $s, 'content_auto', __( 'Read everything public automatically', 'puchkoo-ai' ), __( 'Pages, posts and every other public content type (services, team, events, courses, listings…), plus your menu, header, footer and forms. Turn off to choose the content types below.', 'puchkoo-ai' ) ); ?>
								<?php self::field_open( __( 'Read these content types', 'puchkoo-ai' ), '', __( 'Used when "Read everything public automatically" is off. Only published, public pages without a password are read. Products are searched live, so they do not need to be ticked.', 'puchkoo-ai' ) ); ?>
									<div class='aiba-chips'>
										<?php foreach ( AIBA_Settings::content_post_types() as $pt => $label ) : ?>
											<label class='aiba-chip-check'><input type='checkbox' name='<?php echo esc_attr( $opt ); ?>[post_types][]' value='<?php echo esc_attr( $pt ); ?>' <?php checked( in_array( $pt, (array) $s['post_types'], true ) ); ?>><span><?php echo esc_html( $label ); ?></span></label>
										<?php endforeach; ?>
									</div>
								<?php self::field_close(); ?>
								<?php self::field_open( __( 'Skip these page IDs', 'puchkoo-ai' ), 'aiba-exclude', __( 'Comma-separated. Pages the assistant should never talk about.', 'puchkoo-ai' ) ); ?>
									<input id='aiba-exclude' type='text' class='aiba-input' name='<?php echo esc_attr( $opt ); ?>[exclude_ids]' value='<?php echo esc_attr( $s['exclude_ids'] ); ?>' placeholder='12, 45'>
								<?php self::field_close(); ?>
								<?php self::field_open( __( 'Knowledge size', 'puchkoo-ai' ), 'aiba-max', __( 'How much website text is sent with each question. More knows more up front but costs more per question. 60,000 suits most sites; Groq is capped at 16,000.', 'puchkoo-ai' ) ); ?>
									<div class='aiba-input-suffix'><input id='aiba-max' type='number' min='5000' max='400000' step='1000' class='aiba-input' name='<?php echo esc_attr( $opt ); ?>[max_knowledge_chars]' value='<?php echo esc_attr( $s['max_knowledge_chars'] ); ?>'><span><?php esc_html_e( 'characters', 'puchkoo-ai' ); ?></span></div>
								<?php self::field_close(); ?>
							</div>
						</section>

						<?php /* ---------- VOICE ---------- */ ?>
						<section class='aiba-panel' data-panel='voice' hidden>
							<?php self::panel_head( __( 'Voice', 'puchkoo-ai' ), __( 'Customers can speak their questions and hear the answers in a female voice.', 'puchkoo-ai' ) ); ?>
							<div class='aiba-card'>
								<?php self::toggle( $s, 'voice_input', __( 'Voice questions', 'puchkoo-ai' ), __( 'Show a microphone button so customers can speak their question.', 'puchkoo-ai' ) ); ?>
								<?php self::toggle( $s, 'voice_continuous', __( 'Continuous voice chat', 'puchkoo-ai' ), __( 'Keeps listening after each answer, so customers tap the mic only once. It keeps going while the chat is minimized and on the next page of the site, and ends after 1 minute without a question.', 'puchkoo-ai' ) ); ?>
								<?php self::toggle( $s, 'voice_bargein', __( 'Interrupt by talking', 'puchkoo-ai' ), __( 'Stops reading an answer when the customer starts talking. Short sounds (a cough, a door, "hmm", "okay") don\'t stop it; a short "stop" or "wait" does, a moment later. With loud speakers customers may need to speak up; headphones work best.', 'puchkoo-ai' ) ); ?>
							</div>
							<div class='aiba-card'>
								<?php self::field_open( __( 'Read answers aloud', 'puchkoo-ai' ), 'aiba-speak', __( 'Customers can turn it off in the chat menu.', 'puchkoo-ai' ) ); ?>
									<select id='aiba-speak' class='aiba-input' name='<?php echo esc_attr( $opt ); ?>[speak_replies]'>
										<option value='voice' <?php selected( $s['speak_replies'], 'voice' ); ?>><?php esc_html_e( 'When the customer asked by voice', 'puchkoo-ai' ); ?></option>
										<option value='always' <?php selected( $s['speak_replies'], 'always' ); ?>><?php esc_html_e( 'Always', 'puchkoo-ai' ); ?></option>
										<option value='off' <?php selected( $s['speak_replies'], 'off' ); ?>><?php esc_html_e( 'Never', 'puchkoo-ai' ); ?></option>
									</select>
								<?php self::field_close(); ?>
								<?php self::fields( 'voice', $s ); ?>
								<?php self::field_open( __( 'English accent', 'puchkoo-ai' ), 'aiba-vlang', __( 'Used for listening and speaking when a customer chooses English.', 'puchkoo-ai' ) ); ?>
									<?php $accent = 0 === strpos( (string) $s['voice_lang'], 'en-' ) ? $s['voice_lang'] : 'en-IN'; ?>
									<select id='aiba-vlang' class='aiba-input' name='<?php echo esc_attr( $opt ); ?>[voice_lang]'>
										<?php foreach ( array( 'en-IN' => __( 'Indian English', 'puchkoo-ai' ), 'en-GB' => __( 'British English', 'puchkoo-ai' ), 'en-US' => __( 'American English', 'puchkoo-ai' ) ) as $code => $label ) : ?>
											<option value='<?php echo esc_attr( $code ); ?>' <?php selected( $accent, $code ); ?>><?php echo esc_html( $label ); ?></option>
										<?php endforeach; ?>
									</select>
								<?php self::field_close(); ?>
								<?php self::field_open( __( 'Speech recognition', 'puchkoo-ai' ), 'aiba-stt', __( 'How spoken questions become text. Automatic sends each spoken question to Groq, OpenAI or Gemini (whichever key you have), which understand Hindi, English and both mixed, wait for the end of the sentence and ignore background noise. Browser only uses the browser\'s own recognition: free, but it hears only the one chosen language and stops at the first pause. Recordings are sent to the AI service, so mention voice in your privacy policy.', 'puchkoo-ai' ) ); ?>
									<select id='aiba-stt' class='aiba-input' name='<?php echo esc_attr( $opt ); ?>[stt_engine]'>
										<?php
										$engines = array(
											'auto'    => __( 'Automatic (recommended)', 'puchkoo-ai' ),
											'browser' => __( 'Browser only (free and instant)', 'puchkoo-ai' ),
											'gemini'  => __( 'Gemini (uses your Gemini key)', 'puchkoo-ai' ),
											'groq'    => __( 'Groq Whisper (free tier, needs a Groq key)', 'puchkoo-ai' ),
											'openai'  => __( 'OpenAI (paid, needs an OpenAI key)', 'puchkoo-ai' ),
										);
										foreach ( $engines as $key => $label ) :
											?>
											<option value='<?php echo esc_attr( $key ); ?>' <?php selected( $s['stt_engine'], $key ); ?>><?php echo esc_html( $label ); ?></option>
										<?php endforeach; ?>
									</select>
								<?php self::field_close(); ?>
								<details class='aiba-details'>
									<summary><?php esc_html_e( 'Advanced: transcription models', 'puchkoo-ai' ); ?></summary>
									<?php self::field_open( 'Groq', 'aiba-stt-groq' ); ?>
										<input id='aiba-stt-groq' type='text' class='aiba-input' name='<?php echo esc_attr( $opt ); ?>[stt_model_groq]' value='<?php echo esc_attr( $s['stt_model_groq'] ); ?>'>
									<?php self::field_close(); ?>
									<?php self::field_open( 'OpenAI', 'aiba-stt-openai' ); ?>
										<input id='aiba-stt-openai' type='text' class='aiba-input' name='<?php echo esc_attr( $opt ); ?>[stt_model_openai]' value='<?php echo esc_attr( $s['stt_model_openai'] ); ?>'>
									<?php self::field_close(); ?>
								</details>
							</div>
						</section>

						<?php /* ---------- APPEARANCE & LIMITS ---------- */ ?>
						<section class='aiba-panel' data-panel='look' hidden>
							<?php self::panel_head( __( 'Appearance & limits', 'puchkoo-ai' ), __( 'How the chat looks on your website, and limits that protect your AI bill.', 'puchkoo-ai' ) ); ?>
							<div class='aiba-card'>
								<?php self::toggle( $s, 'enabled', __( 'Show the chat on the website', 'puchkoo-ai' ), __( 'Turn off to hide the chat from customers. You can still test it on the Overview.', 'puchkoo-ai' ) ); ?>
								<?php self::toggle( $s, 'allow_open_pages', __( 'Open pages on request', 'puchkoo-ai' ), __( 'Customers can say open the contact page, and the assistant opens it.', 'puchkoo-ai' ) ); ?>
								<?php self::toggle( $s, 'page_hello', __( 'Offer help that fits the page', 'puchkoo-ai' ), self::text( 'page_hello_desc', __( 'A few seconds after a page opens, the chat button shows one short line for that page, for example "Want to book an appointment?" on a booking page or "Questions about Primary Care?" on a service page. Not on the home page. Once per page per visit; customers can close it. To try it again on a page, open it in a private window, or add ?aiba_hello=1 to the page address to see it on every page load (?aiba_hello=0 turns that off).', 'puchkoo-ai' ) ) ); ?>
								<?php self::toggle( $s, 'quick_actions', __( 'Quick buttons under the welcome message', 'puchkoo-ai' ), __( 'Book an appointment, Send us a message, Opening hours, Call us… found from your website. Not on online shops, which show popular products there instead.', 'puchkoo-ai' ) ); ?>
								<?php self::toggle( $s, 'show_credit', __( 'Show “Powered by” under the chat', 'puchkoo-ai' ), __( 'Shows “Powered by” with the BI logo, linking to backupinfotech.com, under the message box of the chat. Off by default; nothing is shown unless you turn this on.', 'puchkoo-ai' ) ); ?>
								<?php self::fields( 'look', $s ); ?>
								<?php
								$aiba_tc    = class_exists( 'AIBA_Theme_Color' ) ? AIBA_Theme_Color::get() : array();
								$aiba_found = isset( $aiba_tc['color'] ) ? (string) $aiba_tc['color'] : '';
								$aiba_shown = AIBA_Settings::color();
								self::field_open( __( 'Colour', 'puchkoo-ai' ), 'aiba-color', __( 'The chat\'s background, the chat button\'s icon and the main buttons in the chat.', 'puchkoo-ai' ) );
								?>
									<label class='aiba-color-auto'>
										<input type='checkbox' id='aiba-color-auto' name='<?php echo esc_attr( $opt ); ?>[color_auto]' value='1' data-found='<?php echo esc_attr( $aiba_found ); ?>' <?php checked( AIBA_Settings::color_auto() ); ?>>
										<span><?php esc_html_e( 'Match my website', 'puchkoo-ai' ); ?></span>
									</label>
									<p class='aiba-help aiba-color-found'>
										<?php
										if ( $aiba_found ) {
											/* translators: 1: colour code, 2: where it was found */
											printf( esc_html__( 'Found on your website: %1$s, from %2$s.', 'puchkoo-ai' ), '<code>' . esc_html( $aiba_found ) . '</code>', esc_html( $aiba_tc['source'] ) );
										} else {
											esc_html_e( 'No brand colour found on your website, so the dark default is used. You can pick a colour below.', 'puchkoo-ai' );
										}
										?>
										<a href='<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=aiba_theme_color' ), 'aiba_theme_color' ) ); ?>'><?php esc_html_e( 'Check again', 'puchkoo-ai' ); ?></a>
									</p>
									<div class='aiba-color'>
										<input id='aiba-color' type='color' name='<?php echo esc_attr( $opt ); ?>[color]' value='<?php echo esc_attr( $aiba_shown ); ?>'>
										<code class='aiba-color-hex'><?php echo esc_html( $aiba_shown ); ?></code>
										<span class='aiba-color-preview' aria-hidden='true'><span class='aiba-color-dot'></span><span class='aiba-color-preview-text'></span></span>
									</div>
								<?php self::field_close(); ?>
								<?php self::field_open( __( 'Chat button text', 'puchkoo-ai' ), 'aiba-ltext', __( 'One line per message, up to 5. They take turns on the chat button. Leave empty to show only the round icon.', 'puchkoo-ai' ) ); ?>
									<textarea id='aiba-ltext' rows='3' class='aiba-input' name='<?php echo esc_attr( $opt ); ?>[launcher_text]'><?php echo esc_textarea( $s['launcher_text'] ); ?></textarea>
								<?php self::field_close(); ?>
								<?php self::field_open( __( 'Position', 'puchkoo-ai' ) ); ?>
									<div class='aiba-seg' role='radiogroup' aria-label='<?php esc_attr_e( 'Position', 'puchkoo-ai' ); ?>'>
										<label><input type='radio' name='<?php echo esc_attr( $opt ); ?>[position]' value='left' <?php checked( $s['position'], 'left' ); ?>><span><?php esc_html_e( 'Bottom left', 'puchkoo-ai' ); ?></span></label>
										<label><input type='radio' name='<?php echo esc_attr( $opt ); ?>[position]' value='right' <?php checked( $s['position'], 'right' ); ?>><span><?php esc_html_e( 'Bottom right', 'puchkoo-ai' ); ?></span></label>
									</div>
								<?php self::field_close(); ?>
							</div>
							<div class='aiba-card'>
								<div class='aiba-card-head'><h3><?php esc_html_e( 'Limits & privacy', 'puchkoo-ai' ); ?></h3></div>
								<?php self::field_open( __( 'Questions per customer per hour', 'puchkoo-ai' ), 'aiba-lph' ); ?>
									<input id='aiba-lph' type='number' min='1' max='1000' class='aiba-input' name='<?php echo esc_attr( $opt ); ?>[limit_per_hour]' value='<?php echo esc_attr( $s['limit_per_hour'] ); ?>'>
								<?php self::field_close(); ?>
								<?php self::field_open( __( 'Questions per day, whole site', 'puchkoo-ai' ), 'aiba-lpd', __( 'Protects your AI bill from spam bots. Logged-in admins are never limited.', 'puchkoo-ai' ) ); ?>
									<input id='aiba-lpd' type='number' min='1' max='100000' class='aiba-input' name='<?php echo esc_attr( $opt ); ?>[limit_per_day]' value='<?php echo esc_attr( $s['limit_per_day'] ); ?>'>
								<?php self::field_close(); ?>
								<?php self::toggle( $s, 'trust_proxy_ip', __( 'Behind Cloudflare or a proxy', 'puchkoo-ai' ), __( 'Use the visitor address sent by Cloudflare or your proxy for the per-customer limit.', 'puchkoo-ai' ) ); ?>
								<?php self::toggle( $s, 'log_enabled', __( 'Keep a conversation log', 'puchkoo-ai' ), __( 'Keeps the last 200 questions and answers, shown under Conversations. Mention it in your privacy policy. Chats with order details are never kept.', 'puchkoo-ai' ) ); ?>
							</div>
						</section>

						<?php
						/**
						 * Prints the sections an add-on adds with the aiba_admin_panels filter:
						 * <section class='aiba-panel' data-panel='KEY' hidden>…</section>.
						 *
						 * @param array $s The saved settings.
						 */
						do_action( 'aiba_admin_sections', $s );
						?>

						<?php /* ---------- CONVERSATIONS ---------- */ ?>
						<section class='aiba-panel' data-panel='log' hidden>
							<?php self::panel_head( __( 'Conversations', 'puchkoo-ai' ), __( 'The latest questions customers asked, with the answers they got.', 'puchkoo-ai' ) ); ?>
							<?php self::log_table( $s ); ?>
						</section>

						<div class='aiba-savebar' id='aiba-savebar'>
							<span class='aiba-savebar-text'><span class='aiba-savebar-dot' aria-hidden='true'></span><span class='aiba-savebar-msg' data-dirty='<?php esc_attr_e( 'You have unsaved changes', 'puchkoo-ai' ); ?>'><?php esc_html_e( 'Settings apply to the whole website.', 'puchkoo-ai' ); ?></span></span>
							<button type='submit' class='button button-primary aiba-save' id='submit'><?php esc_html_e( 'Save settings', 'puchkoo-ai' ); ?></button>
						</div>
					</div>
				</div>
			</form>
		</div>
		<?php
	}

	/** What the assistant found on the website by itself (AIBA_Profile), so the owner can check it. */
	private static function found_card( $s ) {
		$p     = AIBA_Profile::get();
		$types = AIBA_Settings::business_types();
		$rows  = array();
		$name  = isset( $p['name'] ) ? $p['name'] : '';
		$rows[ __( 'Business name', 'puchkoo-ai' ) ] = $name . ( isset( $p['site_title'] ) && $p['site_title'] === $name ? ' — ' . __( 'your Site Title (Settings → General)', 'puchkoo-ai' ) : '' );
		$type = isset( $p['type'] ) ? $p['type'] : 'general';
		$rows[ __( 'Type of business', 'puchkoo-ai' ) ] = ( isset( $types[ $type ] ) ? $types[ $type ] : $type ) . ( 'auto' !== $s['business_type'] && $s['business_type'] !== $type ? ' — ' . sprintf( /* translators: %s: business type */ __( 'you chose: %s', 'puchkoo-ai' ), isset( $types[ $s['business_type'] ] ) ? $types[ $s['business_type'] ] : $s['business_type'] ) : '' );
		if ( ! empty( $p['phones'] ) ) {
			$rows[ __( 'Phone', 'puchkoo-ai' ) ] = implode( ' / ', $p['phones'] );
		}
		if ( ! empty( $p['whatsapp'] ) ) {
			$rows['WhatsApp'] = $p['whatsapp'];
		}
		if ( ! empty( $p['emails'] ) ) {
			$rows[ __( 'Email', 'puchkoo-ai' ) ] = implode( ' / ', $p['emails'] );
		}
		if ( ! empty( $p['address'] ) ) {
			$rows[ __( 'Address', 'puchkoo-ai' ) ] = $p['address'];
		}
		if ( ! empty( $p['hours'] ) ) {
			$rows[ __( 'Opening hours', 'puchkoo-ai' ) ] = implode( "\n", $p['hours'] );
		}
		if ( ! empty( $p['social'] ) ) {
			$rows[ __( 'Social media', 'puchkoo-ai' ) ] = implode( ', ', array_keys( $p['social'] ) );
		}
		if ( ! empty( $p['pages'] ) ) {
			$list = array();
			foreach ( $p['pages'] as $kind => $pages ) {
				$list[] = ucfirst( $kind ) . ': ' . implode( ', ', wp_list_pluck( (array) $pages, 'title' ) );
			}
			$rows[ __( 'Key pages', 'puchkoo-ai' ) ] = implode( "\n", $list );
		}
		$forms = class_exists( 'AIBA_Forms' ) ? AIBA_Forms::all() : array();
		if ( $forms ) {
			$rows[ __( 'Forms', 'puchkoo-ai' ) ] = implode( "\n", array_map( function ( $f ) { return $f['title'] . ' (' . AIBA_Forms::purpose_label( $f['purpose'] ) . ')'; }, $forms ) );
		}
		if ( class_exists( 'AIBA_Booking' ) && method_exists( 'AIBA_Booking', 'systems' ) ) {
			$sys = AIBA_Booking::systems();
			if ( $sys ) {
				$rows[ __( 'Booking', 'puchkoo-ai' ) ] = implode( ', ', wp_list_pluck( $sys, 'label' ) );
			}
		}
		?>
		<div class='aiba-card'>
			<div class='aiba-card-head'>
				<h3><?php esc_html_e( 'What the assistant found on your website', 'puchkoo-ai' ); ?></h3>
				<p><?php esc_html_e( 'Found by itself, and found again whenever your website changes. If something is wrong or missing, write the right details in "Key business details" below: the assistant trusts those first.', 'puchkoo-ai' ); ?></p>
			</div>
			<dl class='aiba-found'>
				<?php foreach ( $rows as $label => $value ) : ?>
					<dt><?php echo esc_html( $label ); ?></dt>
					<dd><?php echo nl2br( esc_html( $value ) ); ?></dd>
				<?php endforeach; ?>
			</dl>
		</div>
		<?php
	}

	/** The forms the assistant knows and where they are. */
	private static function forms_table() {
		$forms = class_exists( 'AIBA_Forms' ) ? AIBA_Forms::all() : array();
		if ( ! $forms ) {
			echo '<p class="aiba-help">' . esc_html__( 'No forms found on your published pages yet. Add a form to a page (any of the form plugins above) and it shows up here by itself.', 'puchkoo-ai' ) . '</p>';
			return;
		}
		/**
		 * Filters extra columns of the forms table: column title => callable( $key, $form ) returning the cell's text.
		 *
		 * @param array $columns
		 */
		$extra = array_filter( (array) apply_filters( 'aiba_admin_forms_columns', array() ), 'is_callable' );
		?>
		<table class='aiba-table widefat striped'>
			<thead><tr><th><?php esc_html_e( 'Form', 'puchkoo-ai' ); ?></th><th><?php esc_html_e( 'For', 'puchkoo-ai' ); ?></th><th><?php esc_html_e( 'Page', 'puchkoo-ai' ); ?></th><th><?php esc_html_e( 'Questions', 'puchkoo-ai' ); ?></th><?php foreach ( array_keys( $extra ) as $aiba_col ) : ?><th><?php echo esc_html( $aiba_col ); ?></th><?php endforeach; ?></tr></thead>
			<tbody>
				<?php foreach ( $forms as $key => $f ) : ?>
					<tr>
						<td><strong><?php echo esc_html( $f['title'] ); ?></strong><br><code><?php echo esc_html( $key ); ?></code></td>
						<td><?php echo esc_html( AIBA_Forms::purpose_label( $f['purpose'] ) ); ?></td>
						<td><a href='<?php echo esc_url( $f['pages'][0]['url'] ); ?>' target='_blank' rel='noopener'><?php echo esc_html( $f['pages'][0]['title'] ); ?></a></td>
						<td><?php echo esc_html( count( $f['fields'] ) ); ?></td>
						<?php foreach ( $extra as $aiba_cell ) : ?>
							<td><?php echo esc_html( (string) call_user_func( $aiba_cell, $key, $f ) ); ?></td>
						<?php endforeach; ?>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<?php
	}

	/** The booking systems found (booking plugins and booking links). */
	private static function booking_table() {
		$sys = ( class_exists( 'AIBA_Booking' ) && method_exists( 'AIBA_Booking', 'systems' ) ) ? AIBA_Booking::systems() : array();
		if ( ! $sys ) {
			echo '<p class="aiba-help">' . esc_html( self::text( 'booking_none', __( 'No booking plugin or booking link found. If your customers book with a form, it is listed above and the assistant gives them its page link.', 'puchkoo-ai' ) ) ) . '</p>';
			return;
		}
		echo '<table class="aiba-table widefat striped"><thead><tr><th>' . esc_html__( 'Booking system', 'puchkoo-ai' ) . '</th><th>' . esc_html__( 'What the assistant does', 'puchkoo-ai' ) . '</th></tr></thead><tbody>';
		foreach ( $sys as $x ) {
			echo '<tr><td><strong>' . esc_html( $x['label'] ) . '</strong>' . ( ! empty( $x['detail'] ) ? '<br><span class="aiba-muted">' . esc_html( $x['detail'] ) . '</span>' : '' ) . '</td><td>' . esc_html( $x['does'] ) . '</td></tr>';
		}
		echo '</tbody></table>';
	}

	/* ---------- page building blocks (public, so an add-on's settings look the same) ---------- */

	/**
	 * Lets an add-on print its own settings at a place on this page (the aiba_admin_fields action).
	 *
	 * @param string $where overview, forms, shop, voice or look.
	 * @param array  $s     The saved settings.
	 */
	private static function fields( $where, $s ) {
		do_action( 'aiba_admin_fields', $where, $s );
	}

	/**
	 * A text on this page that an add-on can change to describe what it adds (the aiba_admin_text filter).
	 *
	 * @param string $key  intro, forms_head, forms_title, forms_desc, booking_title, booking_desc, booking_none,
	 *                     shop_head or page_hello_desc.
	 * @param string $text The text.
	 */
	private static function text( $key, $text ) {
		return (string) apply_filters( 'aiba_admin_text', $text, $key );
	}

	public static function panel_head( $title, $text ) {
		?>
		<div class='aiba-panel-head'>
			<h2><?php echo esc_html( $title ); ?></h2>
			<p><?php echo esc_html( $text ); ?></p>
		</div>
		<?php
	}

	/** Opens a setting row: label and help on the left, the control on the right. */
	public static function field_open( $label, $for = '', $help = '' ) {
		?>
		<div class='aiba-field'>
			<div class='aiba-field-label'>
				<?php if ( $for ) : ?>
					<label for='<?php echo esc_attr( $for ); ?>'><?php echo esc_html( $label ); ?></label>
				<?php else : ?>
					<span class='aiba-label'><?php echo esc_html( $label ); ?></span>
				<?php endif; ?>
				<?php if ( $help ) : ?>
					<p class='aiba-help'><?php echo esc_html( $help ); ?></p>
				<?php endif; ?>
			</div>
			<div class='aiba-field-control'>
		<?php
	}

	public static function field_close() {
		echo '</div></div>';
	}

	/**
	 * An on/off setting shown as a switch. The key must be one of AIBA_Settings::checkboxes() (an add-on adds its
	 * own with the aiba_settings_checkboxes filter).
	 */
	public static function toggle( $s, $key, $title, $desc = '' ) {
		$id = 'aiba-' . str_replace( '_', '-', $key );
		?>
		<div class='aiba-toggle'>
			<div class='aiba-toggle-text'>
				<label class='aiba-toggle-title' for='<?php echo esc_attr( $id ); ?>'><?php echo esc_html( $title ); ?></label>
				<?php if ( $desc ) : ?>
					<p class='aiba-help'><?php echo esc_html( $desc ); ?></p>
				<?php endif; ?>
			</div>
			<span class='aiba-switch'>
				<input type='checkbox' role='switch' id='<?php echo esc_attr( $id ); ?>' name='<?php echo esc_attr( AIBA_Settings::OPTION . '[' . $key . ']' ); ?>' value='1' <?php checked( ! empty( $s[ $key ] ) ); ?>>
				<span class='aiba-switch-ui' aria-hidden='true'></span>
			</span>
		</div>
		<?php
	}

	/** The switches on this form (an unticked switch sends nothing, so saving needs the list). */
	private static function form_boxes() {
		return implode( ',', AIBA_Settings::checkboxes() );
	}

	/** Name, logo letter, price tag, key page and a short note for each AI provider. */
	private static function provider_info( $id ) {
		$info = array(
			'gemini' => array( 'Google Gemini', 'G', __( 'Free tier', 'puchkoo-ai' ), 'https://aistudio.google.com/apikey', __( 'Free tier with daily limits. On the free tier Google may use conversations to improve its products, so use a paid plan or another AI for medical sites.', 'puchkoo-ai' ) ),
			'claude' => array( 'Anthropic Claude', 'C', __( 'Paid', 'puchkoo-ai' ), 'https://console.anthropic.com/settings/keys', __( 'Pay per use. Repeat questions cost less thanks to prompt caching, and Haiku models are the cheapest.', 'puchkoo-ai' ) ),
			'openai' => array( 'OpenAI GPT', 'O', __( 'Paid', 'puchkoo-ai' ), 'https://platform.openai.com/api-keys', __( 'Pay per use. Small models are the cheapest.', 'puchkoo-ai' ) ),
			'groq'   => array( 'Groq', 'Gq', __( 'Free tier', 'puchkoo-ai' ), 'https://console.groq.com/keys', __( 'Free tier with small per-minute limits, good as a backup. Its key also gives free voice transcription (Whisper).', 'puchkoo-ai' ) ),
		);
		if ( isset( $info[ $id ] ) ) {
			return $info[ $id ];
		}
		return array( AIBA_Settings::provider_name( $id ), strtoupper( substr( $id, 0, 1 ) ), '', '', '' );
	}

	private static function provider_card( $id, $s ) {
		$opt     = AIBA_Settings::OPTION;
		$key     = AIBA_Settings::get_key( $id );
		$const   = AIBA_Settings::key_from_constant( $id );
		$info    = self::provider_info( $id );
		$models  = self::model_choices( $id, $s );
		$current = (string) $s[ $id . '_model' ];
		?>
		<div class='aiba-prov' data-provider='<?php echo esc_attr( $id ); ?>'>
			<div class='aiba-prov-head'>
				<span class='aiba-prov-logo is-<?php echo esc_attr( $id ); ?>' aria-hidden='true'><?php echo esc_html( $info[1] ); ?></span>
				<div class='aiba-prov-title'>
					<h3><?php echo esc_html( $info[0] ); ?></h3>
					<span class='aiba-tag'><?php echo esc_html( $info[2] ); ?></span>
				</div>
				<span class='aiba-role is-main' hidden><?php esc_html_e( 'Main', 'puchkoo-ai' ); ?></span>
				<span class='aiba-role is-backup' hidden><?php esc_html_e( 'Backup', 'puchkoo-ai' ); ?></span>
			</div>
			<p class='aiba-help'><?php echo esc_html( $info[4] ); ?></p>
			<div class='aiba-prov-row'>
				<div class='aiba-prov-label'>
					<label for='aiba-key-<?php echo esc_attr( $id ); ?>'><?php esc_html_e( 'API key', 'puchkoo-ai' ); ?></label>
					<?php if ( $key ) : ?>
						<span class='aiba-chip is-ok'><?php printf( /* translators: %s: last 4 characters of the API key */ esc_html__( 'Saved, ends in %s', 'puchkoo-ai' ), esc_html( substr( $key, -4 ) ) ); ?></span>
					<?php else : ?>
						<span class='aiba-chip'><?php esc_html_e( 'Not added', 'puchkoo-ai' ); ?></span>
					<?php endif; ?>
					<?php if ( $info[3] ) : ?>
						<a class='aiba-link' href='<?php echo esc_url( $info[3] ); ?>' target='_blank' rel='noopener noreferrer'><?php esc_html_e( 'Get a key', 'puchkoo-ai' ); ?> <span class='dashicons dashicons-external' aria-hidden='true'></span></a>
					<?php endif; ?>
				</div>
				<?php if ( $const ) : ?>
					<input type='text' id='aiba-key-<?php echo esc_attr( $id ); ?>' class='aiba-input' disabled value='<?php esc_attr_e( 'Set in wp-config.php', 'puchkoo-ai' ); ?>'>
				<?php else : ?>
					<div class='aiba-input-group'>
						<input type='password' id='aiba-key-<?php echo esc_attr( $id ); ?>' autocomplete='new-password' spellcheck='false' class='aiba-input aiba-key' name='<?php echo esc_attr( $opt . '[' . $id . '_key]' ); ?>' value='' placeholder='<?php echo esc_attr( $key ? __( 'Leave empty to keep the saved key', 'puchkoo-ai' ) : __( 'Paste your API key', 'puchkoo-ai' ) ); ?>'>
						<button type='button' class='button aiba-icon-btn aiba-reveal' aria-label='<?php esc_attr_e( 'Show or hide the key', 'puchkoo-ai' ); ?>'><span class='dashicons dashicons-visibility' aria-hidden='true'></span></button>
					</div>
					<?php if ( $key ) : ?>
						<label class='aiba-remove-key'><input type='checkbox' name='<?php echo esc_attr( $opt . '[' . $id . '_key_remove]' ); ?>' value='1'> <?php esc_html_e( 'Remove the saved key', 'puchkoo-ai' ); ?></label>
					<?php endif; ?>
				<?php endif; ?>
			</div>
			<div class='aiba-prov-row'>
				<div class='aiba-prov-label'>
					<label for='aiba-model-<?php echo esc_attr( $id ); ?>'><?php esc_html_e( 'Model', 'puchkoo-ai' ); ?></label>
					<span class='aiba-model-count'><?php echo $key ? esc_html( sprintf( /* translators: %s: number of AI models */ _n( '%s model available', '%s models available', count( $models ), 'puchkoo-ai' ), number_format_i18n( count( $models ) ) ) ) : ''; ?></span>
				</div>
				<div class='aiba-input-group'>
					<select id='aiba-model-<?php echo esc_attr( $id ); ?>' class='aiba-input aiba-model-select'>
						<?php foreach ( $models as $m ) : ?>
							<option value='<?php echo esc_attr( $m ); ?>' <?php selected( $current, $m ); ?>><?php echo esc_html( $m ); ?></option>
						<?php endforeach; ?>
						<option value='__custom__'><?php esc_html_e( 'Other model (type its name)', 'puchkoo-ai' ); ?></option>
					</select>
					<button type='button' class='button aiba-icon-btn aiba-refresh' title='<?php esc_attr_e( 'Load the models this key can use', 'puchkoo-ai' ); ?>' aria-label='<?php esc_attr_e( 'Load the models this key can use', 'puchkoo-ai' ); ?>'><span class='dashicons dashicons-update' aria-hidden='true'></span></button>
				</div>
				<input type='text' class='aiba-input aiba-model-custom' name='<?php echo esc_attr( $opt . '[' . $id . '_model]' ); ?>' value='<?php echo esc_attr( $current ); ?>' placeholder='<?php esc_attr_e( 'Model name', 'puchkoo-ai' ); ?>' aria-label='<?php esc_attr_e( 'Model name', 'puchkoo-ai' ); ?>' hidden>
				<?php if ( ! $key ) : ?>
					<p class='aiba-help'><?php esc_html_e( 'Add your API key, then click the refresh button to load every model your account can use.', 'puchkoo-ai' ); ?></p>
				<?php endif; ?>
			</div>
			<div class='aiba-prov-actions'>
				<button type='button' class='button aiba-test'><?php esc_html_e( 'Test connection', 'puchkoo-ai' ); ?></button>
				<span class='aiba-result' aria-live='polite'></span>
			</div>
		</div>
		<?php
	}

	/** Models for the dropdown: the chat models this key can use (the provider list, cached), plus the saved one. */
	private static function model_choices( $id, $s ) {
		$list    = AIBA_Settings::get_key( $id ) ? self::chat_models( AIBA_Agent::available_models( $id ) ) : array();
		$current = (string) $s[ $id . '_model' ];
		if ( '' !== $current && ! in_array( $current, $list, true ) ) {
			array_unshift( $list, $current );
		}
		return $list;
	}

	/** Leaves out models that cannot chat: images, speech, embeddings, robotics, computer use and the like. */
	public static function chat_models( $list ) {
		return array_values(
			array_filter(
				(array) $list,
				function ( $m ) {
					return ! preg_match( '/(computer-use|transcribe|robotics|nano-banana|customtools|embedding|imagen|image|tts|native-audio|-live|aqa|guard|whisper|veo|lyria)/i', (string) $m );
				}
			)
		);
	}

	private static function info_placeholder() {
		return implode(
			PHP_EOL,
			array(
				'Opening hours: Mon to Sat 10am to 7pm, Sunday closed',
				'Address: 12 MG Road, Pune 411001',
				'Phone / WhatsApp: +91 98765 43210',
				'Delivery: free above Rs 999, 3 to 5 days',
				'Returns: within 7 days, unused, with the box',
				'FAQ: Do you offer cash on delivery? Yes, up to Rs 10,000.',
			)
		);
	}

	private static function log_table( $s ) {
		$log = get_option( 'aiba_log', array() );
		?>
		<div class='aiba-card'>
			<?php if ( ! $log ) : ?>
				<div class='aiba-empty'>
					<span class='dashicons dashicons-format-chat' aria-hidden='true'></span>
					<?php if ( $s['log_enabled'] ) : ?>
						<p><?php esc_html_e( 'No questions yet. They appear here as customers chat.', 'puchkoo-ai' ); ?></p>
					<?php else : ?>
						<p><strong><?php esc_html_e( 'The conversation log is turned off.', 'puchkoo-ai' ); ?></strong></p>
						<p class='aiba-help'><?php esc_html_e( 'Turn on Keep a conversation log under Appearance & limits to see what customers ask. Mention it in your privacy policy.', 'puchkoo-ai' ); ?></p>
						<p><a href='#look' class='button' data-goto='look'><?php esc_html_e( 'Go to Appearance & limits', 'puchkoo-ai' ); ?></a></p>
					<?php endif; ?>
				</div>
			<?php else : ?>
				<div class='aiba-card-head is-row'>
					<h3><?php printf( /* translators: %s: number of questions */ esc_html__( 'Latest %s questions', 'puchkoo-ai' ), esc_html( number_format_i18n( min( 100, count( $log ) ) ) ) ); ?></h3>
					<button type='button' class='button' id='aiba-clear-log'><?php esc_html_e( 'Clear log', 'puchkoo-ai' ); ?></button>
				</div>
				<div class='aiba-table-wrap'>
					<table class='aiba-table'>
						<thead><tr>
							<th><?php esc_html_e( 'When', 'puchkoo-ai' ); ?></th>
							<th><?php esc_html_e( 'Question', 'puchkoo-ai' ); ?></th>
							<th><?php esc_html_e( 'Answer', 'puchkoo-ai' ); ?></th>
							<th><?php esc_html_e( 'Details', 'puchkoo-ai' ); ?></th>
						</tr></thead>
						<tbody>
						<?php foreach ( array_slice( $log, 0, 100 ) as $row ) : ?>
							<tr>
								<td class='aiba-nowrap'><?php echo esc_html( wp_date( 'j M, H:i', (int) $row['time'] ) ); ?></td>
								<td><?php echo esc_html( $row['q'] ); ?></td>
								<td class='aiba-log-a'><?php echo esc_html( $row['a'] ); ?></td>
								<td class='aiba-muted'><?php echo esc_html( implode( ' · ', array_filter( array( $row['provider'], $row['lang'], ! empty( $row['voice'] ) ? __( 'voice', 'puchkoo-ai' ) : '', $row['secs'] . 's' ) ) ) ); ?></td>
							</tr>
						<?php endforeach; ?>
						</tbody>
					</table>
				</div>
			<?php endif; ?>
		</div>
		<?php
	}

	/* ------------------------------------------------------------------ */
	/* AJAX                                                                */
	/* ------------------------------------------------------------------ */

	private static function guard() {
		check_ajax_referer( 'aiba_admin', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Not allowed.', 'puchkoo-ai' ) ), 403 );
		}
	}

	private static function post( $key ) {
		return isset( $_POST[ $key ] ) ? sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
	}

	private static function provider_from_request() {
		$id = self::post( 'provider' );
		if ( ! array_key_exists( $id, AIBA_Settings::providers() ) ) {
			wp_send_json_error( array( 'message' => 'Unknown provider.' ) );
		}
		$p = AIBA_Provider::make( $id, trim( self::post( 'key' ) ), trim( self::post( 'model' ) ) );
		if ( ! $p ) {
			wp_send_json_error( array( 'message' => __( 'Paste an API key first.', 'puchkoo-ai' ) ) );
		}
		return $p;
	}

	public static function ajax_test_provider() {
		self::guard();
		$p     = self::provider_from_request();
		$start = microtime( true );
		$res   = $p->complete(
			array( 'static' => 'You are a connection test. Follow the instruction exactly.', 'dynamic' => '' ),
			array( array( 'role' => 'user', 'content' => 'Reply with only the word: OK' ) ),
			array()
		);
		if ( is_wp_error( $res ) ) {
			$msg = $res->get_error_message();
			if ( AIBA_Agent::is_busy_error( $res ) ) {
				$msg .= ' — ' . __( 'This is a temporary limit on the provider\'s side, not a problem with your key. The chat retries automatically and switches to another model of the same provider (and then to your backup provider).', 'puchkoo-ai' );
			}
			wp_send_json_error( array( 'message' => $msg ) );
		}
		wp_send_json_success(
			array(
				'reply' => AIBA_Agent::strip_lang_tags( trim( $res['text'] ) ),
				'secs'  => round( microtime( true ) - $start, 1 ),
				'model' => $p->model(),
			)
		);
	}

	public static function ajax_list_models() {
		self::guard();
		$p      = self::provider_from_request();
		$models = $p->list_models();
		if ( is_wp_error( $models ) ) {
			wp_send_json_error( array( 'message' => $models->get_error_message() ) );
		}
		wp_send_json_success( array( 'models' => self::chat_models( $models ) ) );
	}

	public static function ajax_rebuild() {
		self::guard();
		AIBA_Knowledge::flush();
		$p     = AIBA_Provider::make( AIBA_Settings::get( 'provider' ) );
		$stats = null;
		AIBA_Knowledge::get_text( $p ? $p->max_knowledge_chars() : 0, $stats );
		wp_send_json_success(
			array(
				'message' => sprintf(
					/* translators: 1: pages included, 2: total, 3: chars */
					__( '%1$d of %2$d pages loaded (%3$s characters).', 'puchkoo-ai' ),
					$stats['pages_included'],
					$stats['pages_total'],
					number_format_i18n( $stats['chars'] )
				),
			)
		);
	}

	public static function ajax_view_knowledge() {
		self::guard();
		$p = AIBA_Provider::make( AIBA_Settings::get( 'provider' ) );
		wp_send_json_success( array( 'text' => AIBA_Knowledge::get_text( $p ? $p->max_knowledge_chars() : 0 ) ) );
	}

	public static function ajax_ask() {
		self::guard();
		$q = isset( $_POST['q'] ) ? sanitize_textarea_field( wp_unslash( $_POST['q'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		if ( '' === trim( $q ) ) {
			wp_send_json_error( array( 'message' => __( 'Type a question.', 'puchkoo-ai' ) ) );
		}
		$start = microtime( true );
		$res   = call_user_func( array( AIBA_Agent::handler(), 'answer' ), $q );
		if ( is_wp_error( $res ) ) {
			wp_send_json_error( array( 'message' => $res->get_error_message() ) );
		}
		$res['secs'] = round( microtime( true ) - $start, 1 );
		wp_send_json_success( $res );
	}

	public static function ajax_clear_log() {
		self::guard();
		delete_option( 'aiba_log' );
		wp_send_json_success();
	}
}
