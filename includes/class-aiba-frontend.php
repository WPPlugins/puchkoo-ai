<?php
/**
 * Loads the chat widget on the public website.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AIBA_Frontend {

	/** @var bool|null Cached result of should_show() for this page. */
	private static $show = null;

	public static function init() {
		add_action( 'wp_head', array( __CLASS__, 'print_key_guard' ), -1000 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
	}

	/** Whether the chat widget appears on the current page. */
	public static function should_show() {
		if ( null !== self::$show ) {
			return self::$show;
		}
		$s = AIBA_Settings::get();
		if ( ! $s['enabled'] || is_admin() ) {
			self::$show = false;
		} elseif ( ! self::is_configured() && ! current_user_can( 'manage_options' ) ) {
			// Visitors only see the widget once an API key is saved; admins see it with a setup hint.
			self::$show = false;
		} else {
			self::$show = (bool) apply_filters( 'aiba_show_widget', true );
		}
		return self::$show;
	}

	/**
	 * Prints assets/key-guard.js at the very top of <head>, before the theme's and other plugins' scripts,
	 * so their keyboard shortcuts can't swallow spaces or other keys typed in the chat.
	 * The data-* attributes keep caching/optimisation plugins (LiteSpeed, WP Rocket, Autoptimize,
	 * Cloudflare Rocket Loader) from delaying or moving it, which would defeat its purpose.
	 */
	public static function print_key_guard() {
		if ( ! self::should_show() ) {
			return;
		}
		$js = file_get_contents( AIBA_DIR . 'assets/key-guard.js' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		if ( ! $js ) {
			return;
		}
		$js = trim( preg_replace( '#^\s*/\*.*?\*/#s', '', $js ) ); // Drop the explanatory header comment.
		wp_print_inline_script_tag(
			$js,
			array(
				'id'                      => 'aiba-key-guard',
				'data-no-optimize'        => '1',
				'data-no-defer'           => '1',
				'data-noptimize'          => '1',
				'data-cfasync'            => 'false',
				'data-pagespeed-no-defer' => true,
				'nowprocket'              => true,
			)
		);
	}

	public static function is_configured() {
		$s = AIBA_Settings::get();
		foreach ( array_filter( array( $s['provider'], $s['backup_provider'] ) ) as $p ) {
			if ( AIBA_Settings::get_key( $p ) ) {
				return true;
			}
		}
		return false;
	}

	/** Admin-only hint shown in the chat when no key is saved for the chosen provider. */
	public static function setup_hint( $s ) {
		$main   = AIBA_Settings::provider_name( $s['provider'] );
		$others = array();
		foreach ( array_keys( AIBA_Settings::providers() ) as $id ) {
			if ( $id !== $s['provider'] && AIBA_Settings::get_key( $id ) ) {
				$others[] = AIBA_Settings::provider_name( $id );
			}
		}
		$hint = sprintf(
			/* translators: %s: provider name */
			__( 'Admin note: no API key is saved for your main AI provider (%s). Go to Settings → Puchkoo AI, paste the key into that box and click “Save settings”. Visitors can\'t see this chat yet.', 'puchkoo-ai' ),
			$main
		);
		if ( $others ) {
			$hint .= ' ' . sprintf(
				/* translators: %s: provider names */
				__( 'You did save a key for: %s — either change “Main AI” to it, or paste the right key.', 'puchkoo-ai' ),
				implode( ', ', $others )
			);
		}
		return $hint;
	}

	/**
	 * Lines shown on the chat button, taking turns. The shop lines a new install starts with are swapped for
	 * service lines on websites that are not mainly a shop.
	 */
	public static function launcher_lines( $s ) {
		$text  = (string) $s['launcher_text'];
		$front = AIBA_Knowledge::front();
		if ( "Looking for a deal?\nShop best sellers\nNeed help choosing?" === str_replace( "\r", '', $text ) && $front && empty( $front['shop'] ) ) {
			$text = __( "Have a question?\nWe are here to help", 'puchkoo-ai' );
		}
		return array_slice( array_values( array_filter( array_map( 'trim', explode( "\n", $text ) ) ) ), 0, 5 );
	}

	/** What visitors want on a page with a form of this kind: the line on the chat button and what to ask. */
	private static function purpose_texts( $purpose, $type = '' ) {
		$reserve = in_array( $type, array( 'restaurant', 'hotel' ), true );
		$t       = array(
			'booking'      => $reserve
				? array( __( 'Want to make a reservation?', 'puchkoo-ai' ), 'रिज़र्वेशन करना चाहते हैं?', __( 'I would like to make a reservation.', 'puchkoo-ai' ), 'मुझे रिज़र्वेशन करना है।', __( 'Make a reservation', 'puchkoo-ai' ), 'रिज़र्वेशन करें' )
				: array( __( 'Want to book an appointment?', 'puchkoo-ai' ), 'अपॉइंटमेंट बुक करना चाहते हैं?', __( 'I would like to book an appointment.', 'puchkoo-ai' ), 'मुझे अपॉइंटमेंट बुक करना है।', __( 'Book an appointment', 'puchkoo-ai' ), 'अपॉइंटमेंट बुक करें' ),
			'contact'      => array( __( 'Want to send us a message?', 'puchkoo-ai' ), 'हमें संदेश भेजना चाहते हैं?', __( 'I would like to send you a message.', 'puchkoo-ai' ), 'मुझे आपको एक संदेश भेजना है।', __( 'Send us a message', 'puchkoo-ai' ), 'संदेश भेजें' ),
			'quote'        => array( __( 'Want a quote?', 'puchkoo-ai' ), 'कोटेशन चाहिए?', __( 'I would like to get a quote.', 'puchkoo-ai' ), 'मुझे कोटेशन चाहिए।', __( 'Get a quote', 'puchkoo-ai' ), 'कोटेशन पाएँ' ),
			'callback'     => array( __( 'Want a call back?', 'puchkoo-ai' ), 'कॉल बैक चाहिए?', __( 'Please call me back.', 'puchkoo-ai' ), 'कृपया मुझे कॉल कीजिए।', __( 'Request a call back', 'puchkoo-ai' ), 'कॉल बैक माँगें' ),
			'application'  => array( __( 'Want to apply?', 'puchkoo-ai' ), 'आवेदन करना चाहते हैं?', __( 'I would like to apply.', 'puchkoo-ai' ), 'मुझे आवेदन करना है।', __( 'Apply', 'puchkoo-ai' ), 'आवेदन करें' ),
			'registration' => array( __( 'Want to sign up?', 'puchkoo-ai' ), 'रजिस्ट्रेशन करना चाहते हैं?', __( 'I would like to register.', 'puchkoo-ai' ), 'मुझे रजिस्ट्रेशन करना है।', __( 'Register', 'puchkoo-ai' ), 'रजिस्ट्रेशन करें' ),
			'newsletter'   => array( __( 'Want our updates?', 'puchkoo-ai' ), 'हमारे अपडेट चाहिए?', __( 'Please sign me up for your newsletter.', 'puchkoo-ai' ), 'मुझे न्यूज़लेटर के लिए जोड़ दीजिए।', __( 'Get our newsletter', 'puchkoo-ai' ), 'न्यूज़लेटर' ),
			'feedback'     => array( __( 'Want to share feedback?', 'puchkoo-ai' ), 'अपनी राय देना चाहेंगे?', __( 'I would like to give feedback.', 'puchkoo-ai' ), 'मुझे अपनी राय देनी है।', __( 'Give feedback', 'puchkoo-ai' ), 'राय दें' ),
		);
		$row = isset( $t[ $purpose ] ) ? $t[ $purpose ] : $t['contact'];
		$texts = array(
			'line'  => array( 'en' => $row[0], 'hi' => $row[1] ),
			'ask'   => array( 'en' => $row[2], 'hi' => $row[3] ),
			'label' => array( 'en' => $row[4], 'hi' => $row[5] ),
		);
		// An add-on that fills in forms or books for the visitor offers that in the line ("Want me to book this for you?").
		return (array) apply_filters( 'aiba_purpose_texts', $texts, $purpose, $type );
	}

	/**
	 * The line the chat button shows after a few seconds on this page, and what tapping "Yes" asks:
	 * a page with a booking form: "Want to book an appointment?"; a contact form: "Want to send us a message?";
	 * a product: "Questions about <product>?"; any other page: "Questions about <page>?". None on the home page.
	 */
	public static function page_hello( array $front ) {
		$id    = (int) get_queried_object_id();
		$hello = null;
		if ( function_exists( 'is_product' ) && is_product() ) {
			$name  = html_entity_decode( get_the_title( $id ), ENT_QUOTES, 'UTF-8' );
			$hello = array(
				'line' => array( 'en' => sprintf( /* translators: %s: product name */ __( 'Questions about %s?', 'puchkoo-ai' ), self::short( $name ) ), 'hi' => self::short( $name ) . ' के बारे में कोई सवाल?' ),
				'ask'  => array( 'en' => sprintf( /* translators: %s: product name */ __( 'Tell me more about %s.', 'puchkoo-ai' ), $name ), 'hi' => $name . ' के बारे में बताइए।' ),
			);
		} elseif ( ( function_exists( 'is_cart' ) && is_cart() ) || ( function_exists( 'is_checkout' ) && is_checkout() ) ) {
			$hello = array(
				'line' => array( 'en' => __( 'Need help with your order?', 'puchkoo-ai' ), 'hi' => 'ऑर्डर में मदद चाहिए?' ),
				'ask'  => array( 'en' => __( 'Can you help me with my order?', 'puchkoo-ai' ), 'hi' => 'क्या आप मेरे ऑर्डर में मदद कर सकती हैं?' ),
			);
		} elseif ( $id && ( is_page() || is_singular() ) && ! is_front_page() ) {
			$here = isset( $front['forms'][ $id ] ) ? $front['forms'][ $id ] : array();
			if ( ! empty( $front['systems'] ) ) {
				foreach ( $front['systems'] as $sys ) {
					if ( ! empty( $sys['pages'] ) && in_array( $id, array_map( 'intval', (array) $sys['pages'] ), true ) ) {
						array_unshift( $here, array( 'key' => '', 'purpose' => 'booking', 'title' => $sys['label'] ) );
					}
				}
			}
			if ( $here ) {
				$p     = self::purpose_texts( $here[0]['purpose'], isset( $front['type'] ) ? $front['type'] : '' );
				$hello = array( 'line' => $p['line'], 'ask' => $p['ask'] );
			} elseif ( ! empty( $front['booking'] ) && untrailingslashit( (string) $front['booking'] ) === untrailingslashit( (string) get_permalink( $id ) ) ) {
				$p     = self::purpose_texts( 'booking', isset( $front['type'] ) ? $front['type'] : '' );
				$hello = array( 'line' => $p['line'], 'ask' => $p['ask'] );
			} else {
				$title = html_entity_decode( wp_strip_all_tags( get_the_title( $id ) ), ENT_QUOTES, 'UTF-8' );
				if ( '' !== trim( $title ) ) {
					$post  = is_singular( 'post' );
					$hello = array(
						'line' => $post
							? array( 'en' => __( 'Questions about this article?', 'puchkoo-ai' ), 'hi' => 'इस लेख के बारे में कोई सवाल?' )
							: array( 'en' => sprintf( /* translators: %s: page title */ __( 'Questions about %s?', 'puchkoo-ai' ), self::short( $title ) ), 'hi' => self::short( $title ) . ' के बारे में कोई सवाल?' ),
						'ask'  => array( 'en' => sprintf( /* translators: %s: page title */ __( 'Tell me about %s.', 'puchkoo-ai' ), $title ), 'hi' => $title . ' के बारे में बताइए।' ),
					);
				}
			}
		}
		$hello = apply_filters( 'aiba_page_hello', $hello, $id, $front );
		if ( ! is_array( $hello ) || empty( $hello['line']['en'] ) ) {
			return null;
		}
		$hello['page'] = $id;
		$hello['yes']  = array( 'en' => __( 'Yes, please', 'puchkoo-ai' ), 'hi' => 'हाँ, कृपया' );
		$hello['no']   = array( 'en' => __( 'I have another question', 'puchkoo-ai' ), 'hi' => 'मेरा कोई और सवाल है' );
		return $hello;
	}

	private static function short( $t ) {
		$t = trim( (string) $t );
		return ( function_exists( 'mb_strlen' ) && mb_strlen( $t ) > 28 ) ? rtrim( mb_substr( $t, 0, 26 ) ) . '…' : $t;
	}

	/**
	 * Buttons under the welcome message on websites that are not mainly a shop: what visitors come for most
	 * (book, send a message, get a quote, opening hours, services, call).
	 */
	public static function quick_actions( array $front ) {
		if ( ! $front ) {
			return array();
		}
		$type    = isset( $front['type'] ) ? $front['type'] : '';
		$out     = array();
		$seen    = array();
		$all     = array_merge( isset( $front['anywhere'] ) ? $front['anywhere'] : array(), call_user_func_array( 'array_merge', array_merge( array( array() ), array_values( isset( $front['forms'] ) ? $front['forms'] : array() ) ) ) );
		$booking = ! empty( $front['systems'] ) || ! empty( $front['booking'] );
		foreach ( $all as $f ) {
			if ( 'booking' === $f['purpose'] ) {
				$booking = true;
			}
		}
		if ( $booking ) {
			$p     = self::purpose_texts( 'booking', $type );
			$out[] = array( 'label' => $p['label'], 'ask' => $p['ask'] );
			$seen['booking'] = 1;
		}
		foreach ( array( 'quote', 'callback', 'contact', 'registration' ) as $purpose ) {
			foreach ( $all as $f ) {
				if ( $purpose === $f['purpose'] && empty( $seen[ $purpose ] ) && count( $out ) < 3 ) {
					$p                = self::purpose_texts( $purpose, $type );
					$out[]            = array( 'label' => $p['label'], 'ask' => $p['ask'] );
					$seen[ $purpose ] = 1;
				}
			}
		}
		if ( ! empty( $front['menu'] ) && count( $out ) < 4 ) {
			$out[] = array( 'label' => array( 'en' => __( 'Our services', 'puchkoo-ai' ), 'hi' => 'हमारी सेवाएँ' ), 'ask' => array( 'en' => __( 'What services do you offer?', 'puchkoo-ai' ), 'hi' => 'आप कौन-कौन सी सेवाएँ देते हैं?' ) );
		}
		if ( ! empty( $front['hours'] ) && count( $out ) < 4 ) {
			$out[] = array( 'label' => array( 'en' => __( 'Opening hours', 'puchkoo-ai' ), 'hi' => 'खुलने का समय' ), 'ask' => array( 'en' => __( 'What are your opening hours?', 'puchkoo-ai' ), 'hi' => 'आपका समय क्या है?' ) );
		}
		if ( ! empty( $front['phone'] ) && count( $out ) < 4 ) {
			$out[] = array( 'label' => array( 'en' => __( 'Call us', 'puchkoo-ai' ), 'hi' => 'कॉल करें' ), 'tel' => preg_replace( '/[^\d+]/', '', $front['phone'] ) );
		}
		return array_slice( apply_filters( 'aiba_quick_actions', $out, $front ), 0, 4 );
	}

	/**
	 * The chat's look (AIBA_Settings::ui_styles()). Admins can try another look on the website before saving it,
	 * with ?aiba_ui=KEY in the address; customers always get the saved one.
	 */
	public static function ui_style( $s ) {
		$styles = AIBA_Settings::ui_styles();
		$ui     = ( isset( $s['ui_style'] ) && is_string( $s['ui_style'] ) && isset( $styles[ $s['ui_style'] ] ) ) ? $s['ui_style'] : 'stage';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a read-only preview, for admins only.
		$try = ( isset( $_GET['aiba_ui'] ) && is_string( $_GET['aiba_ui'] ) ) ? sanitize_key( wp_unslash( $_GET['aiba_ui'] ) ) : '';
		if ( '' !== $try && isset( $styles[ $try ] ) && current_user_can( 'manage_options' ) ) {
			$ui = $try;
		}
		return $ui;
	}

	public static function enqueue() {
		if ( ! self::should_show() ) {
			return;
		}
		$s          = AIBA_Settings::get();
		$configured = self::is_configured();
		$front      = AIBA_Knowledge::front();

		// The file's change time is part of the version, so browsers never keep an old copy after an update.
		// An add-on can bring its own build of the chat's script.
		$script = (array) apply_filters( 'aiba_widget_script', array( 'src' => AIBA_URL . 'assets/widget.js', 'ver' => AIBA_VERSION . '.' . (int) @filemtime( AIBA_DIR . 'assets/widget.js' ) ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		wp_enqueue_script( 'aiba-widget', $script['src'], array(), $script['ver'], true );

		$credit      = ! empty( $s['show_credit'] ); // Appearance & limits > Show "Powered by" (off by default).
		$config      = array(
			'version'    => AIBA_VERSION,
			'rest'       => esc_url_raw( rest_url( AIBA_Rest::NS . '/' ) ),
			'nonce'      => is_user_logged_in() ? wp_create_nonce( 'wp_rest' ) : '',
			'css'        => AIBA_URL . 'assets/widget.css?ver=' . AIBA_VERSION . '.' . (int) @filemtime( AIBA_DIR . 'assets/widget.css' ), // phpcs:ignore WordPress.PHP.NoSilencedErrors
			'name'       => $s['assistant_name'],
			'brandLogo'  => $credit ? AIBA_URL . 'assets/bi-logo.png?ver=' . AIBA_VERSION : '', // "Powered by" under the message box, only when turned on.
			'brandName'  => 'BI',
			'brandUrl'   => $credit ? 'https://backupinfotech.com/' : '',
			'site'       => html_entity_decode( get_bloginfo( 'name' ), ENT_QUOTES, 'UTF-8' ),
			'welcome'    => $s['welcome_message'],
			'color'      => AIBA_Settings::color(), // the website's own colour when "Match my website" is on
			// Lines shown on the chat button, taking turns (e.g. "Looking for a deal?").
			'launcher'   => self::launcher_lines( $s ),
			'position'   => $s['position'],
			// How the chat looks when it opens: 'stage', or a look an add-on adds (AIBA_Settings::ui_styles()).
			'ui'         => self::ui_style( $s ),
			'home'       => home_url( '/' ),
			'configured' => $configured,
			'adminHint'  => $configured ? '' : self::setup_hint( $s ),
			// WooCommerce: 3 popular products shown when the chat opens, and the add-to-cart URLs.
			// Only on websites that are mainly a shop: a clinic that sells a few products gets its services first.
			'products'   => ( AIBA_Products::enabled() && ! empty( $front['shop'] ) ) ? array(
				'title' => $s['products_title'],
				'items' => AIBA_Products::popular(),
			) : null,
			'cart'       => ( AIBA_Knowledge::has_woocommerce() && function_exists( 'wc_get_cart_url' ) ) ? AIBA_Products::cart_config() : null,
			// Mainly a shop? If not, the cart icon only shows once something is in the cart.
			'shop'       => $front ? ! empty( $front['shop'] ) : true,
			// The forms on the page the visitor is looking at are sent with each question (see AIBA_Forms).
			'forms'      => class_exists( 'AIBA_Forms' ) && AIBA_Forms::enabled(),
			// A short line on the chat button that fits this page, and buttons under the welcome message.
			'hello'      => ! empty( $s['page_hello'] ) ? self::page_hello( $front ) : null,
			'quick'      => ( ! empty( $s['quick_actions'] ) && empty( $front['shop'] ) ) ? self::quick_actions( $front ) : array(),
			// The languages the visitor picks from when the chat opens; replies stay in the chosen one.
			'primary'    => AIBA_Settings::primary_languages(),
			// Their own few lines (the language question, the confirmation, the switch button) and their names.
			'primaryText' => class_exists( 'AIBA_Languages' ) ? AIBA_Languages::front_texts( AIBA_Settings::primary_languages() ) : array(),
			'voice'      => array(
				'input'  => (bool) $s['voice_input'],
				'engine' => $s['stt_engine'],
				'server' => $s['voice_input'] ? AIBA_Speech::server_engine() : '',
				'speak'  => $s['speak_replies'],
				'lang'   => $s['voice_lang'],
				'langs'  => AIBA_Settings::voice_languages(),
				// Continuous voice chat: after each reply the chat listens again until the visitor ends it.
				'continuous' => (bool) ( $s['voice_input'] && $s['voice_continuous'] ),
				// Talking while an answer is read out stops it and starts the next question.
				'bargeIn'    => (bool) ( $s['voice_input'] && $s['voice_continuous'] && $s['voice_bargein'] ),
				// Voice chat pauses after this many seconds without speech.
				'idle'   => max( 15, (int) apply_filters( 'aiba_voice_idle_seconds', 60 ) ),
			),
			'i18n'       => array(
				'open'        => __( 'Chat with us', 'puchkoo-ai' ),
				'close'       => __( 'Close chat', 'puchkoo-ai' ),
				'subtitle'    => class_exists( 'AIBA_Languages' ) ? AIBA_Languages::subtitle( AIBA_Settings::primary_languages() ) : __( 'Chat in English or Hindi', 'puchkoo-ai' ),
				'placeholder' => __( 'Type your question…', 'puchkoo-ai' ),
				'listening'   => __( 'Listening… speak now', 'puchkoo-ai' ),
				'recording'   => __( 'Recording… tap the mic to stop', 'puchkoo-ai' ),
				'transcribing'=> __( 'Understanding your voice…', 'puchkoo-ai' ),
				'send'        => __( 'Send', 'puchkoo-ai' ),
				'mic'         => __( 'Speak your question', 'puchkoo-ai' ),
				'stopMic'     => __( 'Stop recording', 'puchkoo-ai' ),
				'speakOn'     => __( 'Read answers aloud: on', 'puchkoo-ai' ),
				'speakOff'    => __( 'Read answers aloud: off', 'puchkoo-ai' ),
				'voiceLang'   => __( 'Your language (for speaking and replies)', 'puchkoo-ai' ),
				'auto'        => __( 'Auto', 'puchkoo-ai' ),
				'error'       => __( 'Sorry, something went wrong. Please try again.', 'puchkoo-ai' ),
				'offline'     => __( 'You seem to be offline. Please check your connection.', 'puchkoo-ai' ),
				'micBlocked'  => __( 'Microphone access is blocked. Please allow it in your browser settings, or type your question.', 'puchkoo-ai' ),
				'micBusy'     => __( 'Your microphone is being used by another app (for example a call). Close it, then tap the mic again.', 'puchkoo-ai' ),
				'micMissing'  => __( 'No microphone was found on this device. Please type your question.', 'puchkoo-ai' ),
				'micInApp'    => __( 'Voice doesn\'t work inside this app\'s browser. Open this page in Chrome or Safari to talk, or type your question.', 'puchkoo-ai' ),
				'sttMissed'   => __( 'Sorry, I didn\'t catch that. Please say it again.', 'puchkoo-ai' ),
				'noSpeech'    => __( 'I didn\'t catch that. Please tap the mic and try again.', 'puchkoo-ai' ),
				'noVoice'     => __( 'Voice input isn\'t supported in this browser. Please type your question, or try Chrome, Edge or Safari.', 'puchkoo-ai' ),
				'opening'     => __( 'Opening', 'puchkoo-ai' ),
				'disclaimer'  => __( 'AI assistant — please confirm important details with us.', 'puchkoo-ai' ),
				'poweredBy'   => __( 'Powered by', 'puchkoo-ai' ),
				'newTab'      => __( 'opens in a new tab', 'puchkoo-ai' ),
				'restart'     => __( 'New conversation', 'puchkoo-ai' ),
				'endVoice'    => __( 'End voice chat', 'puchkoo-ai' ),
				'vbListening' => __( 'Voice chat on: listening…', 'puchkoo-ai' ),
				'vbThinking'  => __( 'Voice chat on: thinking…', 'puchkoo-ai' ),
				'vbSpeaking'  => __( 'Speaking… tap the mic to interrupt', 'puchkoo-ai' ),
				'vbSpeakingTap' => __( 'Speaking… tap here to ask', 'puchkoo-ai' ),
				'voiceBusy'   => __( 'The voice is busy for a moment, so this answer is on screen only.', 'puchkoo-ai' ),
				'vbSpeakingTalk' => __( 'Speaking… just start talking to interrupt', 'puchkoo-ai' ),
				'voicePaused' => __( 'Voice chat paused. Tap the mic to talk again.', 'puchkoo-ai' ),
				'addToCart'   => __( 'Add to cart', 'puchkoo-ai' ),
				'addAsk'      => __( 'Please add {name} to my cart', 'puchkoo-ai' ),
				'adding'      => __( 'Adding…', 'puchkoo-ai' ),
				'added'       => __( 'Added to cart', 'puchkoo-ai' ),
				'viewOptions' => __( 'Choose options', 'puchkoo-ai' ),
				'viewProduct' => __( 'View product', 'puchkoo-ai' ),
				'viewCart'    => __( 'View cart', 'puchkoo-ai' ),
				'outOfStock'  => __( 'Out of stock', 'puchkoo-ai' ),
				'relatedTitle'=> __( 'You may also like', 'puchkoo-ai' ),
				'thinking'    => __( 'Thinking this through, just a moment…', 'puchkoo-ai' ),
				'language'    => __( 'Language', 'puchkoo-ai' ),
				'more'        => __( 'More options', 'puchkoo-ai' ),
				'hideLauncher'=> __( 'Hide', 'puchkoo-ai' ),
				/* translators: {n} is a number, e.g. 26% off. */
				'percentOff'  => __( '{n}% off', 'puchkoo-ai' ),
				'checkout'    => __( 'Checkout', 'puchkoo-ai' ),
				/* translators: {name} is the product name. */
				'picked'      => __( 'I am interested in {name}', 'puchkoo-ai' ),
				/* translators: {name} is the product name, {price} its price. */
				'offerCart'   => __( 'Great choice! **{name}** is {price}. Would you like to add it to your cart?', 'puchkoo-ai' ),
				/* translators: {name} is the product name, {price} its price. */
				'offerView'   => __( '**{name}** is {price}. Open the product page to choose your options and buy it.', 'puchkoo-ai' ),
				/* translators: {name} is the product name. */
				'addedToCart' => __( '**{name}** has been added to your cart.', 'puchkoo-ai' ),
				'cartError'   => __( 'Sorry, this product could not be added to the cart. Please open the product page and add it there.', 'puchkoo-ai' ),
			),
		);

		// Add-ons add their own settings and texts for the chat.
		$config = (array) apply_filters( 'aiba_widget_config', $config, $s );
		wp_add_inline_script( 'aiba-widget', 'window.AIBA_CONFIG = ' . wp_json_encode( $config ) . ';', 'before' );
	}
}
