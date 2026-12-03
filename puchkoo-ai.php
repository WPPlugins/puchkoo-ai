<?php
/**
 * Plugin Name:       Puchkoo AI
 * Description:       Voice-first AI assistant that learns your business from your own site and sends visitors to the right form, booking page or product. Works with Google Gemini (free tier), Anthropic Claude, OpenAI (GPT) or Groq.
 * Version:           2.9.2
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            Backup Infotech
 * Author URI:        https://backupinfotech.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       puchkoo-ai
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'AIBA_VERSION', '2.9.2' );
define( 'AIBA_FILE', __FILE__ );
define( 'AIBA_DIR', plugin_dir_path( __FILE__ ) );
define( 'AIBA_URL', plugin_dir_url( __FILE__ ) );

/*
 * Safe mode: if this plugin ever breaks the website with a PHP error, it switches itself off (the website keeps
 * working), tells the admin why, and stays off until it is updated or the admin turns it on again. An error while the
 * chat answers a question only affects that answer, so it doesn't switch the plugin off.
 */
if ( ! function_exists( 'aiba_safe_mode_catch' ) ) {
	function aiba_safe_mode_catch() {
		$e = error_get_last();
		if ( ! $e || ! in_array( $e['type'], array( E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_RECOVERABLE_ERROR ), true ) ) {
			return;
		}
		$aiba_err_file = wp_normalize_path( (string) $e['file'] );
		$aiba_ours     = false;
		// This plugin's folder, and the folders of add-ons that load with it (the aiba_safe_mode_dirs filter).
		foreach ( (array) apply_filters( 'aiba_safe_mode_dirs', array( AIBA_DIR ) ) as $aiba_dir ) {
			if ( '' !== (string) $aiba_dir && 0 === strpos( $aiba_err_file, wp_normalize_path( (string) $aiba_dir ) ) ) {
				$aiba_ours = true;
				break;
			}
		}
		if ( ! $aiba_ours ) {
			return; // Not this plugin's code.
		}
		if ( preg_match( '/Maximum execution time|Allowed memory size/i', (string) $e['message'] ) ) {
			return; // The server's limits, not a bug.
		}
		$uri = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		if ( false !== strpos( $uri, 'aiba/v1' ) || false !== strpos( $uri, 'aiba%2Fv1' ) ) {
			if ( function_exists( 'update_option' ) ) {
				update_option( 'aiba_last_error', array( 'time' => time(), 'provider' => 'php', 'message' => $e['message'] . ' (' . basename( $e['file'] ) . ':' . $e['line'] . ')' ), false );
			}
			return;
		}
		if ( function_exists( 'update_option' ) ) {
			update_option(
				'aiba_safe_mode',
				array(
					'version' => AIBA_VERSION,
					'time'    => time(),
					'message' => (string) $e['message'],
					'where'   => str_replace( wp_normalize_path( AIBA_DIR ), '', wp_normalize_path( (string) $e['file'] ) ) . ':' . (int) $e['line'],
				),
				false
			);
		}
	}
}

/** Admin notice while safe mode is on, with a button to turn the plugin on again. */
function aiba_safe_mode_notice() {
	if ( ! current_user_can( 'activate_plugins' ) ) {
		return;
	}
	$s   = get_option( 'aiba_safe_mode' );
	$url = wp_nonce_url( admin_url( 'admin-post.php?action=aiba_safe_mode_off' ), 'aiba_safe_mode_off' );
	echo '<div class="notice notice-error"><p><strong>' . esc_html__( 'Puchkoo AI switched itself off to keep your website working.', 'puchkoo-ai' ) . '</strong> '
		. esc_html__( 'It ran into an error:', 'puchkoo-ai' ) . ' <code>' . esc_html( isset( $s['message'] ) ? wp_trim_words( $s['message'], 40 ) : '' ) . '</code> ' . ( isset( $s['where'] ) ? '<code>' . esc_html( $s['where'] ) . '</code>' : '' ) . '</p><p>'
		. '<a class="button button-primary" href="' . esc_url( $url ) . '">' . esc_html__( 'Turn it on again', 'puchkoo-ai' ) . '</a> '
		. esc_html__( 'If the error comes back, the plugin switches itself off again. Updating the plugin also turns it back on.', 'puchkoo-ai' ) . '</p></div>';
}

function aiba_safe_mode_off() {
	if ( ! current_user_can( 'activate_plugins' ) || ! check_admin_referer( 'aiba_safe_mode_off' ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'puchkoo-ai' ) );
	}
	delete_option( 'aiba_safe_mode' );
	wp_safe_redirect( admin_url( 'options-general.php?page=puchkoo-ai' ) );
	exit;
}

$aiba_safe = get_option( 'aiba_safe_mode' );
if ( is_array( $aiba_safe ) && isset( $aiba_safe['version'] ) && AIBA_VERSION === $aiba_safe['version'] ) {
	add_action( 'admin_notices', 'aiba_safe_mode_notice' );
	add_action( 'admin_post_aiba_safe_mode_off', 'aiba_safe_mode_off' );
	return;
}
if ( is_array( $aiba_safe ) ) {
	delete_option( 'aiba_safe_mode' ); // An older version switched itself off; this one gets a fresh start.
}
register_shutdown_function( 'aiba_safe_mode_catch' );

try {
	foreach (
		array(
			'class-aiba-settings.php',
			'class-aiba-languages.php',
			'class-aiba-theme-color.php',
			'class-aiba-knowledge.php',
			'class-aiba-profile.php',
			'class-aiba-forms.php',
			'class-aiba-booking.php',
			'class-aiba-tools.php',
			'class-aiba-products.php',
			'class-aiba-cart.php',
			'providers/class-aiba-provider.php',
			'providers/class-aiba-provider-gemini.php',
			'providers/class-aiba-provider-claude.php',
			'providers/class-aiba-provider-openai.php',
			'class-aiba-speech.php',
			'class-aiba-agent.php',
			'class-aiba-rest.php',
			'class-aiba-frontend.php',
			'class-aiba-admin.php',
		) as $aiba_file
	) {
		if ( file_exists( AIBA_DIR . 'includes/' . $aiba_file ) ) {
			require_once AIBA_DIR . 'includes/' . $aiba_file;
		}
	}
	// Add-ons load their files here, while this plugin loads, so they start exactly like its own parts.
	do_action( 'aiba_load_modules' );
} catch ( \Throwable $aiba_error ) {
	update_option( 'aiba_safe_mode', array( 'version' => AIBA_VERSION, 'time' => time(), 'message' => $aiba_error->getMessage(), 'where' => basename( $aiba_error->getFile() ) . ':' . $aiba_error->getLine() ), false );
	add_action( 'admin_notices', 'aiba_safe_mode_notice' );
	add_action( 'admin_post_aiba_safe_mode_off', 'aiba_safe_mode_off' );
	return;
}

add_action( 'plugins_loaded', function () {
	$installed = (string) get_option( 'aiba_version', '1.0.0' );
	if ( AIBA_VERSION !== $installed ) {
		$s = get_option( AIBA_Settings::OPTION );
		if ( is_array( $s ) ) {
			// One-time upgrade: sites set up with v1.0.0/1.0.1 used browser-only voice. "Auto" detects Hindi etc. by itself.
			if ( version_compare( $installed, '1.0.2', '<' ) && ( ! isset( $s['stt_engine'] ) || 'browser' === $s['stt_engine'] ) ) {
				$s['stt_engine'] = 'auto';
			}
			// 1.7.0: the type of business is found from the website unless the owner picked a specific one.
			if ( version_compare( $installed, '1.7.0', '<' ) && ( ! isset( $s['business_type'] ) || 'general' === $s['business_type'] ) ) {
				$s['business_type'] = 'auto';
			}
			update_option( AIBA_Settings::OPTION, $s );
			AIBA_Settings::reset_cache();
		}
		update_option( 'aiba_version', AIBA_VERSION );
		AIBA_Knowledge::flush();
		delete_transient( 'aiba_knowledge_v1' ); // What older versions read from the website.
	}
	try {
		AIBA_Knowledge::init();
		AIBA_Products::init();
		// Add-ons start their parts at these points (aiba_modules_init), so everything starts in a fixed order.
		do_action( 'aiba_modules_init', 'after_products' );
		do_action( 'aiba_modules_init', 'after_forms' );
		if ( class_exists( 'AIBA_Booking' ) ) {
			AIBA_Booking::init();
		}
		do_action( 'aiba_modules_init', 'after_booking' );
		AIBA_Rest::init();
		do_action( 'aiba_modules_init', 'after_rest' );
		AIBA_Speech::init();
		if ( class_exists( 'AIBA_Theme_Color' ) ) {
			AIBA_Theme_Color::init();
		}
		AIBA_Frontend::init();
		do_action( 'aiba_modules_init', 'after_frontend' );
		if ( is_admin() ) {
			AIBA_Admin::init();
		}
	} catch ( \Throwable $e ) {
		update_option( 'aiba_safe_mode', array( 'version' => AIBA_VERSION, 'time' => time(), 'message' => $e->getMessage(), 'where' => basename( $e->getFile() ) . ':' . $e->getLine() ), false );
	}
	// Reads the website in the background right after the plugin is turned on or updated.
	add_action( 'aiba_build_knowledge', array( 'AIBA_Knowledge', 'get_data' ) );
} );

register_activation_hook( __FILE__, function () {
	if ( false === get_option( AIBA_Settings::OPTION, false ) ) {
		add_option( AIBA_Settings::OPTION, AIBA_Settings::defaults() );
	}
	delete_option( 'aiba_safe_mode' );
	AIBA_Knowledge::flush();
	// The website's own colour for the chat (Settings → Appearance → Colour → Match my website). Activation only reads
	// the theme's own settings (no HTTP request); looking at the home page itself is left to the background check.
	if ( class_exists( 'AIBA_Theme_Color' ) ) {
		AIBA_Theme_Color::refresh( false );
		AIBA_Theme_Color::soon();
	}
	// Learn the website right away, so the first visitor gets answers about this business. This only reads this
	// website's own content from its database; no outside service is contacted.
	if ( ! wp_next_scheduled( 'aiba_build_knowledge' ) ) {
		wp_schedule_single_event( time() + 5, 'aiba_build_knowledge' );
	}
} );

register_deactivation_hook( __FILE__, function () {
	AIBA_Knowledge::flush();
	wp_clear_scheduled_hook( 'aiba_build_knowledge' );
	wp_clear_scheduled_hook( 'aiba_theme_color_refresh' );
} );