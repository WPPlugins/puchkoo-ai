<?php
/**
 * Server-side speech-to-text. Detects the spoken language automatically (Hindi, Tamil, English…).
 * Works with Groq Whisper (free tier), OpenAI, or Gemini. If one service fails or is busy,
 * the next available one is tried, so a single hiccup doesn't lose the visitor's question.
 * Voice is kept separate from the chat AI, so switching the chat provider never breaks voice input.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AIBA_Speech {

	const MAX_BYTES = 5242880; // 5 MB ≈ several minutes of compressed speech.

	public static function init() {
		// The names Gemini is told to listen for are refreshed when products change.
		add_action( 'save_post_product', array( __CLASS__, 'flush_words' ) );
		add_action( 'deleted_post', array( __CLASS__, 'flush_words' ) );
		add_action( 'update_option_blogname', array( __CLASS__, 'flush_words' ) );
	}

	/**
	 * The preferred server engine: 'groq', 'openai', 'gemini' or '' (none available).
	 */
	public static function server_engine() {
		$order = self::engine_order();
		return $order ? $order[0] : '';
	}

	/**
	 * All usable engines, preferred first. Whisper (Groq/OpenAI) is built for speech and has its own
	 * limits, so it is preferred over Gemini — that also leaves Gemini's free quota for the chat.
	 */
	public static function engine_order() {
		$chosen = AIBA_Settings::get( 'stt_engine' );
		$order  = array();
		if ( in_array( $chosen, array( 'groq', 'openai', 'gemini' ), true ) ) {
			$order[] = $chosen;
		}
		foreach ( array( 'groq', 'openai', 'gemini' ) as $p ) {
			$order[] = $p;
		}
		$usable = array();
		foreach ( array_unique( $order ) as $p ) {
			if ( AIBA_Settings::get_key( $p ) ) {
				$usable[] = $p;
			}
		}
		return $usable;
	}

	/**
	 * @return string|WP_Error Transcribed text ('' when nothing was said).
	 */
	public static function transcribe( $file_path, $mime, $lang = '', $pick = '' ) {
		$engines = self::engine_order();
		if ( ! $engines ) {
			return new WP_Error( 'aiba_stt', 'Voice transcription is not set up.', array( 'status' => 400 ) );
		}
		$bytes = file_get_contents( $file_path ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		if ( false === $bytes || '' === $bytes ) {
			return new WP_Error( 'aiba_stt', 'Empty recording.', array( 'status' => 400 ) );
		}
		// A WAV recording (talking over a reply) that is silent all the way through: nothing to send.
		if ( self::is_silent_wav( $bytes ) ) {
			return '';
		}

		$errors = array();
		foreach ( $engines as $engine ) {
			$res = ( 'gemini' === $engine ) ? self::gemini( $bytes, $mime, $lang, $pick ) : self::whisper( $engine, $bytes, $mime, $lang, $pick );
			if ( ! is_wp_error( $res ) ) {
				return $res;
			}
			$errors[] = $res->get_error_message();
		}
		return new WP_Error( 'aiba_stt', implode( ' | ', $errors ), array( 'status' => 502 ) );
	}

	/**
	 * Gemini: the fast "lite" models first. Writing down a question takes them about a second, as accurately
	 * as the bigger models (tested with English, Hindi and Hinglish), and each model has its own free
	 * per-minute limit, so transcription doesn't use up the quota the chat model needs. A model that doesn't
	 * answer within 10 seconds is skipped for a few minutes and the next one is asked.
	 */
	private static function gemini( $bytes, $mime, $lang, $pick = '' ) {
		$chat_model = (string) AIBA_Settings::get( 'gemini_model' );
		$models     = apply_filters( 'aiba_gemini_stt_models', array( 'gemini-3.5-flash-lite', 'gemini-3.1-flash-lite', 'gemini-flash-lite-latest', 'gemini-2.5-flash-lite', 'gemini-3.5-flash', $chat_model ) );
		$context    = array( 'words' => self::words(), 'pick' => (string) $pick );
		$out        = AIBA_Agent::with_fallback(
			'gemini',
			function ( AIBA_Provider $p ) use ( $bytes, $mime, $lang, $context ) {
				$p->call_timeout = 10;
				return $p->transcribe( $bytes, $mime, $lang, $context );
			},
			microtime( true ) + 25,
			$models,
			false
		);
		if ( is_array( $out ) ) {
			return $out['result'];
		}
		return $out ? $out : new WP_Error( 'aiba_stt', 'No Gemini key.', array( 'status' => 400 ) );
	}

	/**
	 * Names that may be said in a question: the business name, product categories and the best-selling
	 * products. Gemini is told how they are spelled, so "Elessi Knit Coats" isn't written as "a lacy knit coat".
	 * Cached for 12 hours (refreshed when a product is saved).
	 */
	public static function words() {
		$cached = get_transient( 'aiba_stt_words' );
		if ( is_string( $cached ) ) {
			return $cached;
		}
		$names = array( get_bloginfo( 'name' ) );
		if ( post_type_exists( 'product' ) ) {
			$cats = get_terms(
				array(
					'taxonomy'   => 'product_cat',
					'hide_empty' => true,
					'number'     => 25,
					'orderby'    => 'count',
					'order'      => 'DESC',
					'fields'     => 'names',
				)
			);
			if ( is_array( $cats ) ) {
				$names = array_merge( $names, $cats );
			}
			$ids = get_posts(
				array(
					'post_type'        => 'product',
					'post_status'      => 'publish',
					'numberposts'      => 60,
					'fields'           => 'ids',
					'meta_key'         => 'total_sales', // phpcs:ignore WordPress.DB.SlowDBQuery
					'orderby'          => array(
						'meta_value_num' => 'DESC',
						'date'           => 'DESC',
					),
					'no_found_rows'    => true, // get_posts() already skips query filters by default.
				)
			);
			foreach ( $ids as $id ) {
				$names[] = get_the_title( $id );
			}
		}
		$out  = array();
		$len  = 0;
		$seen = array();
		foreach ( $names as $n ) {
			$n = trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( html_entity_decode( (string) $n, ENT_QUOTES, 'UTF-8' ) ) ) );
			$k = function_exists( 'mb_strtolower' ) ? mb_strtolower( $n, 'UTF-8' ) : strtolower( $n );
			if ( '' === $n || isset( $seen[ $k ] ) || in_array( $k, array( 'uncategorized', 'uncategorised' ), true ) ) {
				continue;
			}
			if ( $len + strlen( $n ) > 900 ) {
				break;
			}
			$seen[ $k ] = true;
			$out[]      = $n;
			$len       += strlen( $n ) + 2;
		}
		$words = (string) apply_filters( 'aiba_stt_words', implode( ', ', $out ) );
		set_transient( 'aiba_stt_words', $words, 12 * HOUR_IN_SECONDS );
		return $words;
	}

	public static function flush_words() {
		delete_transient( 'aiba_stt_words' );
	}

	/**
	 * True for a 16-bit PCM WAV file with no sound loud enough to be speech anywhere in it (its loudest
	 * 30 ms are below about -50 dB). Other formats can't be measured here and are always sent.
	 */
	public static function is_silent_wav( $bytes ) {
		if ( strlen( $bytes ) < 1000 || 'RIFF' !== substr( $bytes, 0, 4 ) || 'WAVE' !== substr( $bytes, 8, 4 ) ) {
			return false;
		}
		$fmt = strpos( $bytes, 'fmt ' );
		$pos = strpos( $bytes, 'data' );
		if ( false === $fmt || false === $pos || $fmt > 200 || $pos > 400 ) {
			return false;
		}
		$f = unpack( 'vformat/vchannels/Vrate/Vbyterate/vblock/vbits', substr( $bytes, $fmt + 8, 16 ) );
		if ( ! $f || 1 !== (int) $f['format'] || 16 !== (int) $f['bits'] || 1 !== (int) $f['channels'] || (int) $f['rate'] < 8000 ) {
			return false;
		}
		$pcm  = substr( $bytes, $pos + 8 );
		$n    = (int) floor( strlen( $pcm ) / 2 );
		$win  = max( 1, (int) ( $f['rate'] * 0.03 ) );
		$step = 2; // every second sample is plenty for loudness
		$loud = 0.0;
		for ( $start = 0; $start + $win <= $n; $start += $win ) {
			$sum = 0.0;
			$cnt = 0;
			for ( $i = $start; $i < $start + $win; $i += $step ) {
				$v    = unpack( 's', substr( $pcm, $i * 2, 2 ) );
				$x    = $v[1] / 32768;
				$sum += $x * $x;
				$cnt++;
			}
			$rms = $cnt ? sqrt( $sum / $cnt ) : 0;
			if ( $rms > $loud ) {
				$loud = $rms;
				if ( $loud >= 0.003 ) {
					return false;
				}
			}
		}
		return $loud < 0.003;
	}

	/**
	 * Groq / OpenAI Whisper-style transcription endpoint. Retries once if the service is busy.
	 */
	private static function whisper( $engine, $bytes, $mime, $lang, $pick = '' ) {
		$model   = AIBA_Settings::get( 'stt_model_' . $engine );
		$ext_map = array(
			'webm'  => 'webm',
			'ogg'   => 'ogg',
			'mp4'   => 'mp4',
			'm4a'   => 'm4a',
			'x-m4a' => 'm4a',
			'aac'   => 'm4a',
			'mpeg'  => 'mp3',
			'mp3'   => 'mp3',
			'wav'   => 'wav',
			'x-wav' => 'wav',
		);
		$sub  = strtolower( preg_replace( '#^[a-z]+/([a-z0-9\-]+).*$#i', '$1', (string) $mime ) );
		$ext  = isset( $ext_map[ $sub ] ) ? $ext_map[ $sub ] : 'webm';
		$type = preg_replace( '/;.*$/', '', (string) $mime );

		$fields = array(
			'model'           => $model,
			'response_format' => 'json',
		);
		$iso = strtolower( substr( (string) $lang, 0, 2 ) );
		if ( preg_match( '/^[a-z]{2}$/', $iso ) ) {
			$fields['language'] = $iso; // A hint improves accuracy; without it the language is auto-detected.
		}
		if ( '' !== (string) $pick ) {
			$fields['prompt'] = 'Language: ' . $pick . '.'; // Choosing the language: the names to expect.
		}

		$boundary = 'aiba' . wp_generate_password( 24, false );
		$body     = '';
		foreach ( $fields as $k => $v ) {
			$body .= "--{$boundary}\r\nContent-Disposition: form-data; name=\"{$k}\"\r\n\r\n{$v}\r\n";
		}
		$body .= "--{$boundary}\r\nContent-Disposition: form-data; name=\"file\"; filename=\"speech.{$ext}\"\r\nContent-Type: " . ( $type ? $type : 'audio/webm' ) . "\r\n\r\n" . $bytes . "\r\n";
		$body .= "--{$boundary}--\r\n";

		$args = array(
			'timeout' => 20,
			'headers' => array(
				'Authorization' => 'Bearer ' . AIBA_Settings::get_key( $engine ),
				'Content-Type'  => 'multipart/form-data; boundary=' . $boundary,
			),
			'body'    => $body,
		);
		$url  = AIBA_Provider::base_url( $engine ) . '/audio/transcriptions';

		for ( $attempt = 0; $attempt < 2; $attempt++ ) {
			$res = wp_remote_post( $url, $args );
			if ( is_wp_error( $res ) ) {
				return new WP_Error( 'aiba_stt', ucfirst( $engine ) . ' transcription: ' . $res->get_error_message(), array( 'status' => 502 ) );
			}
			$code = (int) wp_remote_retrieve_response_code( $res );
			$data = json_decode( wp_remote_retrieve_body( $res ), true );
			if ( $code >= 200 && $code < 300 && isset( $data['text'] ) ) {
				return trim( (string) $data['text'] );
			}
			if ( 0 === $attempt && ( 429 === $code || $code >= 500 ) ) {
				usleep( 900000 );
				continue;
			}
			break;
		}
		$msg = isset( $data['error']['message'] ) ? $data['error']['message'] : 'HTTP ' . $code;
		return new WP_Error( 'aiba_stt', ucfirst( $engine ) . ' transcription error ' . $code . ': ' . $msg, array( 'status' => $code ) );
	}
}
