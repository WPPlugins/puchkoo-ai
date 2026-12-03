<?php
/**
 * Public REST endpoints used by the chat widget:
 *   POST /wp-json/aiba/v1/chat        { message, history, voice }
 *   POST /wp-json/aiba/v1/transcribe  multipart: audio, lang
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AIBA_Rest {

	const NS = 'aiba/v1';

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	public static function routes() {
		register_rest_route(
			self::NS,
			'/chat',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'chat' ),
				'permission_callback' => '__return_true', // Public chat; protected by rate limits below.
			)
		);
		register_rest_route(
			self::NS,
			'/transcribe',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'transcribe' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	/** The chat's random id for this visit (made in the browser). */
	public static function session( $raw ) {
		$sid = preg_replace( '/[^A-Za-z0-9]/', '', substr( (string) $raw, 0, 64 ) );
		return strlen( $sid ) >= 16 ? $sid : '';
	}

	public static function chat( WP_REST_Request $request ) {
		if ( ! AIBA_Settings::get( 'enabled' ) ) {
			return self::error( 'disabled', __( 'The assistant is turned off.', 'puchkoo-ai' ), 403 );
		}

		$message = trim( wp_strip_all_tags( (string) $request->get_param( 'message' ) ) );
		if ( '' === $message ) {
			return self::error( 'empty', __( 'Please type a question.', 'puchkoo-ai' ), 400 );
		}
		if ( ( function_exists( 'mb_strlen' ) ? mb_strlen( $message ) : strlen( $message ) ) > 1000 ) {
			$message = function_exists( 'mb_substr' ) ? mb_substr( $message, 0, 1000 ) : substr( $message, 0, 1000 );
		}

		// Voice chat: the visitor chooses English or Hindi when it starts, and nothing spoken goes to the AI before
		// that. Typed questions don't need a choice: they are answered in the language they are written in.
		$chosen = AIBA_Settings::primary_code( preg_replace( '/[^A-Za-z\-]/', '', substr( (string) $request->get_param( 'lang' ), 0, 12 ) ) );
		if ( '' === $chosen && (bool) $request->get_param( 'voice' ) && AIBA_Settings::primary_languages() ) {
			return rest_ensure_response(
				array(
					'reply'    => AIBA_Agent::language_text( '', 'choose' ),
					'lang'     => '',
					'actions'  => array( array( 'type' => 'choose_language' ) ),
					'products' => array(),
					'related'  => array(),
				)
			);
		}

		$limited = self::rate_limit();
		if ( is_wp_error( $limited ) ) {
			return $limited;
		}

		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 120 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors -- leave time for a retry or backup model.
		}
		$history = $request->get_param( 'history' );
		$voice   = (bool) $request->get_param( 'voice' );
		$started = microtime( true );
		$lang    = preg_replace( '/[^A-Za-z\-]/', '', substr( (string) $request->get_param( 'lang' ), 0, 12 ) );
		// The page the visitor is looking at, and the forms on it (so "this form" and forms drawn in the browser work).
		$page    = class_exists( 'AIBA_Forms' ) ? AIBA_Forms::set_page( $request->get_param( 'page' ) ) : array();
		$result  = call_user_func( array( AIBA_Agent::handler(), 'answer' ), $message, is_array( $history ) ? $history : array(), array( 'voice' => $voice, 'lang' => $lang, 'session' => self::session( $request->get_param( 'session' ) ), 'page' => $page, 'held' => (bool) $request->get_param( 'held' ) ) );

		if ( is_wp_error( $result ) ) {
			$msg = __( 'Sorry, I\'m having trouble answering right now. Please try again in a moment, or contact us directly.', 'puchkoo-ai' );
			// Logged-in admins also see the real reason, so problems are easy to fix. Visitors never see it.
			if ( current_user_can( 'manage_options' ) ) {
				$msg .= "\n\n" . __( 'Admin only — reason:', 'puchkoo-ai' ) . ' ' . $result->get_error_message();
				if ( AIBA_Agent::is_busy_error( $result ) && ! AIBA_Settings::get( 'backup_provider' ) ) {
					$msg .= "\n\n" . sprintf(
						/* translators: %s: an example provider, e.g. "a free Google Gemini key" */
						__( 'Tip: this is a temporary limit on the AI provider\'s side. Add a second provider as “Backup provider” (for example %s) so visitors still get answers when this happens.', 'puchkoo-ai' ),
						'groq' === AIBA_Settings::get( 'provider' ) ? __( 'a free Google Gemini key', 'puchkoo-ai' ) : __( 'a free Groq key', 'puchkoo-ai' )
					);
				}
			}
			return self::error( 'unavailable', $msg, 503 );
		}

		self::log( $message, $result, $voice, microtime( true ) - $started );

		$response = array(
			'reply'    => $result['reply'],
			'lang'     => $result['lang'],
			'actions'  => $result['actions'],
			'products' => isset( $result['products'] ) ? $result['products'] : array(),
			'related'  => isset( $result['related'] ) ? $result['related'] : array(),
			'booking'  => class_exists( 'AIBA_Booking' ) ? AIBA_Booking::take_view() : null,
		);
		// Add-ons add what their own tools show in the chat (for example a summary card).
		return rest_ensure_response( apply_filters( 'aiba_chat_response', $response, $result ) );
	}

	public static function transcribe( WP_REST_Request $request ) {
		if ( ! AIBA_Settings::get( 'enabled' ) || ! AIBA_Settings::get( 'voice_input' ) ) {
			return self::error( 'disabled', __( 'Voice input is turned off.', 'puchkoo-ai' ), 403 );
		}
		// Recordings have their own, larger allowance. One spoken question is a recording plus a chat request,
		// and in voice chat pauses and noise are recorded too, so sharing the chat's limit blocked visitors
		// after about a dozen spoken questions.
		$limited = self::rate_limit( false, 'aiba_stt_rl_', max( 60, 3 * (int) AIBA_Settings::get( 'limit_per_hour' ) ) );
		if ( is_wp_error( $limited ) ) {
			return $limited;
		}
		$files = $request->get_file_params();
		$file  = isset( $files['audio'] ) ? $files['audio'] : null;
		if ( ! $file || ! empty( $file['error'] ) || empty( $file['tmp_name'] ) || ! is_uploaded_file( $file['tmp_name'] ) ) {
			return self::error( 'no_audio', __( 'No recording received.', 'puchkoo-ai' ), 400 );
		}
		if ( (int) $file['size'] > AIBA_Speech::MAX_BYTES ) {
			return self::error( 'too_big', __( 'The recording is too long. Please keep it under a minute.', 'puchkoo-ai' ), 413 );
		}
		$mime = isset( $file['type'] ) ? (string) $file['type'] : '';
		if ( '' !== $mime && ! preg_match( '#^(audio|video)/#i', $mime ) && 'application/octet-stream' !== $mime ) {
			return self::error( 'bad_type', __( 'Unsupported recording format.', 'puchkoo-ai' ), 415 );
		}

		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 120 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		}
		// Choosing the language by voice: the names offered, so the speech service knows what to expect.
		$pick = sanitize_text_field( (string) $request->get_param( 'pick' ) );
		$pick = function_exists( 'mb_substr' ) ? mb_substr( $pick, 0, 200, 'UTF-8' ) : substr( $pick, 0, 200 );
		$text = AIBA_Speech::transcribe( $file['tmp_name'], $mime, (string) $request->get_param( 'lang' ), $pick );
		if ( is_wp_error( $text ) ) {
			update_option(
				'aiba_last_error',
				array(
					'time'     => time(),
					'provider' => 'voice',
					'message'  => $text->get_error_message(),
				),
				false
			);
			$msg = __( 'Sorry, I couldn\'t understand the recording. Please try again or type your question.', 'puchkoo-ai' );
			if ( current_user_can( 'manage_options' ) ) {
				$msg .= "\n\n" . __( 'Admin only — reason:', 'puchkoo-ai' ) . ' ' . $text->get_error_message();
				if ( ! AIBA_Settings::get_key( 'groq' ) && ! AIBA_Settings::get_key( 'openai' ) ) {
					$msg .= "\n\n" . __( 'Tip: add a free Groq key in Settings → Puchkoo AI. Voice will then use Groq\'s speech recognition (Whisper), which has its own limits, so Gemini\'s free quota is left for answering.', 'puchkoo-ai' );
				}
			}
			return self::error( 'stt_failed', $msg, 502 );
		}
		return rest_ensure_response( array( 'text' => $text ) );
	}

	/**
	 * Limits per visitor (per hour) and for the whole site (per day) to protect your API bill.
	 * Logged-in admins are not limited.
	 */
	private static function rate_limit( $count_daily = true, $bucket = 'aiba_rl_', $per_hour = 0 ) {
		if ( current_user_can( 'manage_options' ) ) {
			return true;
		}
		$s    = AIBA_Settings::get();
		$ip   = self::client_ip();
		$hour = $bucket . md5( $ip . '|' . gmdate( 'YmdH' ) );
		$used = (int) get_transient( $hour );
		if ( $used >= ( $per_hour > 0 ? (int) $per_hour : (int) $s['limit_per_hour'] ) ) {
			return self::error( 'rate_limited', __( 'You\'ve asked a lot of questions in a short time. Please try again a little later, or contact us directly.', 'puchkoo-ai' ), 429 );
		}
		if ( $count_daily ) {
			$day   = 'aiba_daily_' . wp_date( 'Ymd' );
			$total = (int) get_transient( $day );
			if ( $total >= (int) $s['limit_per_day'] ) {
				return self::error( 'daily_limit', __( 'Our assistant is very busy today. Please contact us directly and we\'ll be happy to help.', 'puchkoo-ai' ), 429 );
			}
			set_transient( $day, $total + 1, 2 * DAY_IN_SECONDS );
		}
		set_transient( $hour, $used + 1, HOUR_IN_SECONDS );
		return true;
	}

	public static function client_ip() {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		if ( AIBA_Settings::get( 'trust_proxy_ip' ) ) {
			foreach ( array( 'HTTP_CF_CONNECTING_IP', 'HTTP_X_REAL_IP', 'HTTP_X_FORWARDED_FOR' ) as $h ) {
				if ( ! empty( $_SERVER[ $h ] ) ) {
					$parts = explode( ',', sanitize_text_field( wp_unslash( $_SERVER[ $h ] ) ) );
					$cand  = trim( $parts[0] );
					if ( filter_var( $cand, FILTER_VALIDATE_IP ) ) {
						$ip = $cand;
						break;
					}
				}
			}
		}
		return (string) apply_filters( 'aiba_client_ip', $ip );
	}

	private static function log( $question, $result, $voice, $seconds ) {
		if ( ! AIBA_Settings::get( 'log_enabled' ) ) {
			return;
		}
		$log = get_option( 'aiba_log', array() );
		$log = is_array( $log ) ? $log : array();
		array_unshift(
			$log,
			array(
				'time'     => time(),
				// Chats where a customer gives their address and phone for an order are not kept.
				'q'        => empty( $result['private'] ) ? $question : __( '(order details, hidden for privacy)', 'puchkoo-ai' ),
				'a'        => empty( $result['private'] ) ? $result['reply'] : __( '(hidden)', 'puchkoo-ai' ),
				'lang'     => $result['lang'],
				'provider' => $result['provider'],
				'voice'    => $voice ? 1 : 0,
				'secs'     => round( $seconds, 1 ),
			)
		);
		update_option( 'aiba_log', array_slice( $log, 0, 200 ), false );
	}

	private static function error( $code, $message, $status ) {
		return new WP_Error( 'aiba_' . $code, $message, array( 'status' => $status ) );
	}
}
