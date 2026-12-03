<?php
/**
 * Settings storage, defaults and sanitizing.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AIBA_Settings {

	const OPTION = 'aiba_settings';

	/** @var array|null */
	private static $cache = null;

	public static function defaults() {
		$defaults = array(
			'enabled'             => 1,
			'provider'            => 'gemini',
			'backup_provider'     => '',
			'gemini_key'          => '',
			'gemini_model'        => 'gemini-3.8-flash',
			'claude_key'          => '',
			'claude_model'        => 'claude-haiku-5-5',
			'openai_key'          => '',
			'openai_model'        => 'gpt-6-luna',
			'groq_key'            => '',
			'groq_model'          => 'llama-3.3-70b-versatile',
			'business_type'       => 'auto', // 'auto' = found from the website (AIBA_Profile).
			'assistant_name'      => 'Assistant',
			'business_info'       => '',
			'custom_instructions' => '',
			'welcome_message'     => 'Hi! How can I help you today? You can type, or tap the mic and speak — in any language.',
			'suggestions'         => '', // No longer shown (suggestion buttons were removed in 1.0.10).
			'content_auto'        => 1, // Read every public content type (pages, posts, services, team, events…).
			'post_types'          => array( 'page', 'post' ), // Used when content_auto is off.
			'exclude_ids'         => '',
			'max_knowledge_chars' => 60000,
			'voice_input'         => 1,
			'voice_continuous'    => 1,
			'voice_bargein'       => 1,
			'show_products'       => 1,
			'products_source'     => 'auto',
			'products_title'      => 'Popular right now',
			'show_related'        => 1,
			'sales_skills'        => 1,  // Suggestions, comparisons, cheaper alternatives, a cart reminder.
			'launcher_text'       => class_exists( 'WooCommerce' ) ? "Looking for a deal?\nShop best sellers\nNeed help choosing?" : "Have a question?\nWe are here to help",
			'stt_engine'          => 'auto',
			'stt_model_groq'      => 'whisper-large-v3-turbo',
			'stt_model_openai'    => 'gpt-transcribe',
			'speak_replies'       => 'voice',
			'voice_lang'          => '',
			'chat_languages'      => array( 'en', 'hi' ), // Offered in the chat (AIBA_Languages); the owner can choose any of them.
			'allow_open_pages'    => 1,
			'forms_enabled'       => 1, // The assistant knows the website's forms and sends visitors to the right one.
			'booking_enabled'     => 1, // The assistant sends visitors to the website's booking page or booking link.
			'page_hello'          => 1, // A short line on the chat button that fits the page ("Want to book an appointment?").
			'quick_actions'       => 1, // Buttons under the welcome message: Book an appointment, Send us a message…
			'color'               => '#242424',
			'color_auto'          => 1, // The chat takes the website's own colour (AIBA_Theme_Color); 'color' when it is off.
			'position'            => 'right',
			'ui_style'            => 'stage', // How the chat looks when it opens (ui_styles()). The chat button is the same in all.
			'show_credit'         => 0,  // "Powered by" with the BI logo under the chat. Off by default (opt-in).
			'limit_per_hour'      => 30,
			'limit_per_day'       => 500,
			'trust_proxy_ip'      => 0,
			'log_enabled'         => 0,
		);
		/**
		 * Filters the default settings, so an add-on can add the defaults of its own settings.
		 *
		 * @param array $defaults
		 */
		return (array) apply_filters( 'aiba_settings_defaults', $defaults ) + $defaults;
	}

	/**
	 * The on/off settings (shown as switches). An unticked switch sends nothing, so saving needs this list. An add-on
	 * adds its own switches with the aiba_settings_checkboxes filter.
	 */
	public static function checkboxes() {
		$boxes = array( 'enabled', 'voice_input', 'voice_continuous', 'voice_bargein', 'show_products', 'show_related', 'sales_skills', 'allow_open_pages', 'log_enabled', 'trust_proxy_ip', 'content_auto', 'forms_enabled', 'booking_enabled', 'page_hello', 'quick_actions', 'color_auto', 'show_credit' );
		return array_values( array_unique( array_map( 'sanitize_key', (array) apply_filters( 'aiba_settings_checkboxes', $boxes ) ) ) );
	}

	public static function get( $key = null ) {
		if ( null === self::$cache ) {
			$saved       = get_option( self::OPTION, array() );
			self::$cache = wp_parse_args( is_array( $saved ) ? $saved : array(), self::defaults() );
		}
		if ( null === $key ) {
			return self::$cache;
		}
		return isset( self::$cache[ $key ] ) ? self::$cache[ $key ] : null;
	}

	public static function reset_cache() {
		self::$cache = null;
	}

	/** A look the chat can have on this website (ui_styles()). */
	public static function ui_style_available( $ui ) {
		return is_string( $ui ) && array_key_exists( $ui, self::ui_styles() );
	}

	/**
	 * The looks the chat can have when a customer opens it: name and a short description. This plugin has the classic
	 * stage (widget.css, .ui-stage); an add-on that brings its own looks adds them with the aiba_ui_styles filter.
	 */
	public static function ui_styles() {
		$styles = array(
			'stage' => array( __( 'Classic stage', 'puchkoo-ai' ), __( 'A full-height panel in your colour on the side of the page. The latest answer is shown in large type.', 'puchkoo-ai' ) ),
		);
		return (array) apply_filters( 'aiba_ui_styles', $styles ) + $styles;
	}

	/**
	 * "Match my website" (the chat takes the website's own colour). Sites set up before it existed: on,
	 * unless the owner had picked a colour of their own.
	 */
	public static function color_auto() {
		$saved = get_option( self::OPTION, array() );
		if ( is_array( $saved ) && isset( $saved['color_auto'] ) ) {
			return ! empty( $saved['color_auto'] );
		}
		$c = ( is_array( $saved ) && ! empty( $saved['color'] ) ) ? strtolower( (string) $saved['color'] ) : '';
		return '' === $c || '#242424' === $c;
	}

	/** The chat's colour: the website's own when "Match my website" is on and one was found, else the one picked. */
	public static function color() {
		if ( self::color_auto() && class_exists( 'AIBA_Theme_Color' ) ) {
			$d = AIBA_Theme_Color::get();
			if ( ! empty( $d['color'] ) ) {
				return (string) $d['color'];
			}
		}
		$c = (string) self::get( 'color' );
		return $c ? $c : '#242424';
	}

	/** Provider ids => labels. */
	public static function providers() {
		return array(
			'gemini' => __( 'Google Gemini (has a free tier)', 'puchkoo-ai' ),
			'claude' => __( 'Anthropic Claude (paid)', 'puchkoo-ai' ),
			'openai' => __( 'OpenAI GPT (paid)', 'puchkoo-ai' ),
			'groq'   => __( 'Groq — open-source models (has a free tier)', 'puchkoo-ai' ),
		);
	}

	/** Short provider name for messages, e.g. "Gemini". */
	public static function provider_name( $id ) {
		$names = array(
			'gemini' => 'Google Gemini',
			'claude' => 'Claude',
			'openai' => 'OpenAI',
			'groq'   => 'Groq',
		);
		return isset( $names[ $id ] ) ? $names[ $id ] : (string) $id;
	}

	/**
	 * API key for a provider. A constant in wp-config.php wins over the saved setting,
	 * e.g. define( 'AIBA_GEMINI_KEY', '...' );
	 */
	public static function get_key( $provider ) {
		$const = 'AIBA_' . strtoupper( $provider ) . '_KEY';
		if ( defined( $const ) && constant( $const ) ) {
			return (string) constant( $const );
		}
		$key = self::get( $provider . '_key' );
		return is_string( $key ) ? trim( $key ) : '';
	}

	public static function key_from_constant( $provider ) {
		$const = 'AIBA_' . strtoupper( $provider ) . '_KEY';
		return defined( $const ) && constant( $const );
	}

	public static function business_types() {
		return array(
			'auto'          => __( 'Automatic (found from your website)', 'puchkoo-ai' ),
			'general'       => __( 'General business', 'puchkoo-ai' ),
			'ecommerce'     => __( 'Online store (e-commerce)', 'puchkoo-ai' ),
			'dental'        => __( 'Dental clinic', 'puchkoo-ai' ),
			'medical'       => __( 'Doctor / surgeon / medical clinic', 'puchkoo-ai' ),
			'home_services' => __( 'Flooring / construction / home services', 'puchkoo-ai' ),
			'restaurant'    => __( 'Restaurant / cafe', 'puchkoo-ai' ),
			'professional'  => __( 'Professional services (legal, finance, consulting)', 'puchkoo-ai' ),
			'salon'         => __( 'Salon / spa / beauty', 'puchkoo-ai' ),
			'fitness'       => __( 'Gym / fitness / yoga studio', 'puchkoo-ai' ),
			'education'     => __( 'School / courses / coaching', 'puchkoo-ai' ),
			'hotel'         => __( 'Hotel / travel / holiday rentals', 'puchkoo-ai' ),
			'real_estate'   => __( 'Real estate / property', 'puchkoo-ai' ),
			'automotive'    => __( 'Car / bike sales and service', 'puchkoo-ai' ),
			'other'         => __( 'Other', 'puchkoo-ai' ),
		);
	}

	/** Languages offered for voice input (BCP-47 => label). '' = visitor's browser language. */
	public static function voice_languages() {
		return array(
			''      => __( 'Automatic (visitor\'s browser language)', 'puchkoo-ai' ),
			'en-IN' => 'English (India)',
			'en-US' => 'English (US)',
			'en-GB' => 'English (UK)',
			'hi-IN' => 'हिन्दी (Hindi)',
			'bn-IN' => 'বাংলা (Bengali)',
			'ta-IN' => 'தமிழ் (Tamil)',
			'te-IN' => 'తెలుగు (Telugu)',
			'mr-IN' => 'मराठी (Marathi)',
			'gu-IN' => 'ગુજરાતી (Gujarati)',
			'kn-IN' => 'ಕನ್ನಡ (Kannada)',
			'ml-IN' => 'മലയാളം (Malayalam)',
			'pa-IN' => 'ਪੰਜਾਬੀ (Punjabi)',
			'ur-IN' => 'اردو (Urdu)',
			'es-ES' => 'Español (Spanish)',
			'fr-FR' => 'Français (French)',
			'de-DE' => 'Deutsch (German)',
			'pt-BR' => 'Português (Portuguese)',
			'ar-SA' => 'العربية (Arabic)',
			'zh-CN' => '中文 (Chinese)',
			'ja-JP' => '日本語 (Japanese)',
		);
	}

	/**
	 * Languages the visitor chooses from when the chat opens (BCP-47 => label).
	 * The assistant then answers only in that language until the visitor asks to change it.
	 * English uses the region set on the Voice tab (e.g. en-GB), so the same voice accent is kept.
	 */
	public static function primary_languages() {
		$voice = (string) self::get( 'voice_lang' );
		$en    = ( 0 === strpos( $voice, 'en-' ) ) ? $voice : 'en-IN';
		$list = array();
		if ( class_exists( 'AIBA_Languages' ) ) {
			// The languages chosen in Settings → Chat languages.
			foreach ( AIBA_Languages::selected() as $base ) {
				$l = AIBA_Languages::get( $base );
				if ( $l ) {
					$list[ 'en' === $base ? $en : $l['code'] ] = $l['label'];
				}
			}
		}
		if ( ! $list ) {
			$list = array(
				$en     => 'English',
				'hi-IN' => 'हिन्दी (Hindi)',
			);
		}
		return (array) apply_filters( 'aiba_primary_languages', $list );
	}

	/** The offered primary-language code for any code of the same language (e.g. 'hi' => 'hi-IN'), or ''. */
	public static function primary_code( $code ) {
		$base = strtolower( substr( (string) $code, 0, 2 ) );
		if ( '' === $base ) {
			// Only one language offered: the chat always uses it, nobody is asked to choose.
			$all = self::primary_languages();
			return 1 === count( $all ) ? (string) key( $all ) : '';
		}
		foreach ( array_keys( self::primary_languages() ) as $c ) {
			if ( strtolower( substr( (string) $c, 0, 2 ) ) === $base ) {
				return (string) $c;
			}
		}
		return '';
	}

	/** English name of a language code, e.g. 'hi-IN' => 'Hindi'. */
	public static function language_name( $code ) {
		if ( class_exists( 'AIBA_Languages' ) && ( $l = AIBA_Languages::get( $code ) ) ) {
			return $l['name'];
		}
		$names = array(
			'en' => 'English', 'hi' => 'Hindi', 'bn' => 'Bengali', 'ta' => 'Tamil', 'te' => 'Telugu', 'mr' => 'Marathi',
			'gu' => 'Gujarati', 'kn' => 'Kannada', 'ml' => 'Malayalam', 'pa' => 'Punjabi', 'ur' => 'Urdu', 'or' => 'Odia',
			'es' => 'Spanish', 'fr' => 'French', 'de' => 'German', 'pt' => 'Portuguese', 'ar' => 'Arabic',
			'zh' => 'Chinese', 'ja' => 'Japanese', 'ko' => 'Korean', 'he' => 'Hebrew', 'ru' => 'Russian', 'it' => 'Italian', 'ne' => 'Nepali',
		);
		$base = strtolower( substr( (string) $code, 0, 2 ) );
		return isset( $names[ $base ] ) ? $names[ $base ] : '';
	}

	/** Public content types the owner can include in the assistant's knowledge. */
	public static function content_post_types() {
		$types = get_post_types( array( 'public' => true ), 'objects' );
		$out   = array();
		$skip  = class_exists( 'AIBA_Knowledge' ) ? AIBA_Knowledge::internal_types() : array( 'attachment', 'product', 'elementor_library' );
		foreach ( $types as $name => $obj ) {
			if ( in_array( $name, $skip, true ) ) {
				continue;
			}
			$out[ $name ] = $obj->labels->name;
		}
		return $out;
	}

	public static function sanitize( $in ) {
		$in  = is_array( $in ) ? wp_unslash( $in ) : array();
		$old = self::get();
		$def = self::defaults();
		$out = $old;

		// Checkboxes: an unticked box sends nothing, so only boxes the submitted form really had are changed.
		// A settings page opened before an update doesn't have the newer boxes; those keep their value.
		$boxes   = self::checkboxes();
		$on_form = isset( $in['_cb'] ) ? array_map( 'sanitize_key', explode( ',', (string) $in['_cb'] ) ) : array( 'enabled', 'voice_input', 'allow_open_pages', 'log_enabled', 'trust_proxy_ip' );
		foreach ( $boxes as $k ) {
			if ( in_array( $k, $on_form, true ) ) {
				$out[ $k ] = empty( $in[ $k ] ) ? 0 : 1;
			}
		}

		$providers       = array_keys( self::providers() );
		$out['provider'] = ( isset( $in['provider'] ) && in_array( $in['provider'], $providers, true ) ) ? $in['provider'] : $def['provider'];
		$backup          = isset( $in['backup_provider'] ) ? $in['backup_provider'] : '';
		$out['backup_provider'] = ( in_array( $backup, $providers, true ) && $backup !== $out['provider'] ) ? $backup : '';

		foreach ( $providers as $p ) {
			// Keys are never printed back into the form, so an empty field means "keep the saved key".
			if ( ! empty( $in[ $p . '_key_remove' ] ) ) {
				$out[ $p . '_key' ] = '';
			} elseif ( isset( $in[ $p . '_key' ] ) && '' !== trim( $in[ $p . '_key' ] ) ) {
				$out[ $p . '_key' ] = sanitize_text_field( trim( $in[ $p . '_key' ] ) );
				self::check_key_box( $p, $out[ $p . '_key' ] );
			}
			$model = isset( $in[ $p . '_model' ] ) ? sanitize_text_field( trim( $in[ $p . '_model' ] ) ) : '';
			$out[ $p . '_model' ] = '' !== $model ? preg_replace( '#^models/#', '', $model ) : $def[ $p . '_model' ];
		}

		$types                = array_keys( self::business_types() );
		$out['business_type'] = ( isset( $in['business_type'] ) && in_array( $in['business_type'], $types, true ) ) ? $in['business_type'] : 'auto';

		$name                  = isset( $in['assistant_name'] ) ? sanitize_text_field( $in['assistant_name'] ) : '';
		$out['assistant_name'] = '' !== $name ? $name : $def['assistant_name'];

		foreach ( array( 'business_info', 'custom_instructions', 'welcome_message', 'suggestions' ) as $k ) {
			$out[ $k ] = isset( $in[ $k ] ) ? sanitize_textarea_field( $in[ $k ] ) : '';
		}

		$allowed_types     = array_keys( self::content_post_types() );
		$pts               = isset( $in['post_types'] ) && is_array( $in['post_types'] ) ? array_map( 'sanitize_key', $in['post_types'] ) : array();
		$out['post_types'] = array_values( array_intersect( $pts, $allowed_types ) );

		$ids                = isset( $in['exclude_ids'] ) ? preg_split( '/[\s,]+/', (string) $in['exclude_ids'] ) : array();
		$ids                = array_filter( array_map( 'absint', $ids ) );
		$out['exclude_ids'] = implode( ', ', array_unique( $ids ) );

		$out['max_knowledge_chars'] = self::int_between( $in, 'max_knowledge_chars', 5000, 400000, $def['max_knowledge_chars'] );
		$out['limit_per_hour']      = self::int_between( $in, 'limit_per_hour', 1, 1000, $def['limit_per_hour'] );
		$out['limit_per_day']       = self::int_between( $in, 'limit_per_day', 1, 100000, $def['limit_per_day'] );

		$out['stt_engine']    = ( isset( $in['stt_engine'] ) && in_array( $in['stt_engine'], array( 'auto', 'browser', 'gemini', 'groq', 'openai' ), true ) ) ? $in['stt_engine'] : 'auto';
		$out['speak_replies'] = ( isset( $in['speak_replies'] ) && in_array( $in['speak_replies'], array( 'off', 'voice', 'always' ), true ) ) ? $in['speak_replies'] : 'voice';
		$langs                = self::voice_languages();
		$out['voice_lang']    = ( isset( $in['voice_lang'] ) && isset( $langs[ $in['voice_lang'] ] ) ) ? $in['voice_lang'] : '';
		// Chat languages: only when the settings page had the boxes (an older page keeps the saved ones).
		if ( isset( $in['chat_languages_form'] ) && class_exists( 'AIBA_Languages' ) ) {
			$out['chat_languages'] = AIBA_Languages::clean( isset( $in['chat_languages'] ) && is_array( $in['chat_languages'] ) ? $in['chat_languages'] : array() );
		}
		foreach ( array( 'stt_model_groq', 'stt_model_openai' ) as $k ) {
			$v         = isset( $in[ $k ] ) ? sanitize_text_field( trim( $in[ $k ] ) ) : '';
			$out[ $k ] = '' !== $v ? $v : $def[ $k ];
		}

		$out['products_source'] = ( isset( $in['products_source'] ) && in_array( $in['products_source'], array( 'auto', 'trending', 'bestsellers', 'featured', 'rated', 'newest' ), true ) ) ? $in['products_source'] : 'auto';
		$out['products_title']  = isset( $in['products_title'] ) ? sanitize_text_field( $in['products_title'] ) : $def['products_title'];
		$out['launcher_text']   = isset( $in['launcher_text'] ) ? sanitize_textarea_field( $in['launcher_text'] ) : $def['launcher_text'];

		$color           = isset( $in['color'] ) ? sanitize_hex_color( $in['color'] ) : '';
		$out['color']    = $color ? $color : $def['color'];
		// A settings page from before "Match my website" existed: the colour stays as the owner had it.
		if ( ! in_array( 'color_auto', $on_form, true ) ) {
			$out['color_auto'] = self::color_auto() ? 1 : 0;
		}
		$out['position'] = ( isset( $in['position'] ) && 'left' === $in['position'] ) ? 'left' : 'right';
		// The chat's look: only when the form has the choice (an add-on that brings more looks adds it).
		if ( isset( $in['ui_style'] ) ) {
			$out['ui_style'] = self::ui_style_available( $in['ui_style'] ) ? $in['ui_style'] : 'stage';
		}

		/**
		 * Filters the settings about to be saved, so an add-on can check and keep its own settings.
		 *
		 * @param array $out The settings to save.
		 * @param array $in  What the settings form sent (unslashed).
		 * @param array $old The settings saved before.
		 */
		$out = (array) apply_filters( 'aiba_sanitize_settings', $out, $in, $old );

		self::reset_cache();
		return $out;
	}

	/**
	 * Warn when a key looks like it belongs to a different provider (e.g. a Gemini key pasted in the Claude box).
	 */
	private static function check_key_box( $box, $key ) {
		$patterns = array(
			'gemini' => '/^AIza/',
			'claude' => '/^sk-ant-/',
			'openai' => '/^sk-(?!ant-)/',
			'groq'   => '/^gsk_/',
		);
		if ( preg_match( $patterns[ $box ], $key ) || ! function_exists( 'add_settings_error' ) ) {
			return;
		}
		foreach ( $patterns as $other => $re ) {
			if ( $other !== $box && preg_match( $re, $key ) ) {
				add_settings_error(
					self::OPTION,
					'aiba_key_' . $box,
					sprintf(
						/* translators: 1: provider the key looks like, 2: box it was pasted in */
						__( 'The key you pasted in the %2$s box looks like a %1$s key. Please check it is in the right box.', 'puchkoo-ai' ),
						self::provider_name( $other ),
						self::provider_name( $box )
					),
					'warning'
				);
				return;
			}
		}
	}

	private static function int_between( $in, $key, $min, $max, $default ) {
		if ( ! isset( $in[ $key ] ) || '' === $in[ $key ] ) {
			return $default;
		}
		return max( $min, min( $max, absint( $in[ $key ] ) ) );
	}
}
