<?php
/**
 * Reads the website into a compact text "knowledge base" that is given to the AI with every question: the business
 * profile (name, type, phone, email, address, hours — see AIBA_Profile), the menu, the forms and booking systems the
 * assistant can use for visitors, and the text of the pages, posts and other public content.
 *
 * It is rebuilt by itself whenever the website changes: edits in WordPress or Elementor clear it at once, and before
 * it is used a quick check (at most once a minute) compares a fingerprint of the website's content with the one it
 * was built from, so even changes made outside WordPress's editors (imports, other plugins, direct database edits)
 * are picked up without anyone pressing "Re-read website".
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AIBA_Knowledge {

	const CACHE_KEY = 'aiba_knowledge_v2';

	/** Remembers for a minute that the knowledge still matches the website, so the check costs nothing on most questions. */
	const CHECKED_KEY = 'aiba_knowledge_checked';

	/** What the chat button needs on every page (see front()). */
	const FRONT_KEY = 'aiba_front';

	/** Longest text taken from a single page, so one huge page can't crowd out the rest. */
	const MAX_PER_PAGE = 8000;

	/** @var array|null The knowledge for this request. */
	private static $data = null;

	/** @var array|null The content types read (see content_types()). */
	private static $types = null;

	/** Post types that are never read as pages (internal, or read in their own way like products and templates). */
	private static $internal_types = array(
		'attachment', 'revision', 'nav_menu_item', 'custom_css', 'customize_changeset', 'oembed_cache', 'user_request',
		'wp_block', 'wp_template', 'wp_template_part', 'wp_navigation', 'wp_global_styles', 'wp_font_family', 'wp_font_face',
		'product', 'product_variation', 'shop_order', 'shop_order_refund', 'shop_coupon', 'shop_order_placehold',
		'elementor_library', 'elementor-hf', 'e-floating-buttons', 'elementor_snippet', 'elementor_font', 'elementor_icons',
		'wpcf7_contact_form', 'wpforms', 'wpforms_log', 'forminator_forms', 'forminator_polls', 'forminator_quizzes', 'frm_form_actions', 'frm_styles',
	);

	public static function init() {
		add_action( 'save_post', array( __CLASS__, 'maybe_flush_post' ), 10, 2 );
		foreach ( array( 'deleted_post', 'trashed_post', 'untrashed_post' ) as $h ) {
			add_action( $h, array( __CLASS__, 'maybe_flush_id' ) );
		}
		foreach ( array( AIBA_Settings::OPTION, 'blogname', 'blogdescription', 'sidebars_widgets', 'page_on_front', 'show_on_front', 'permalink_structure', 'wp_page_for_privacy_policy', 'woocommerce_store_address', 'rank-math-options-titles', 'wpseo_titles' ) as $opt ) {
			add_action( 'update_option_' . $opt, array( __CLASS__, 'flush' ) );
		}
		foreach ( array( 'wp_update_nav_menu', 'wp_delete_nav_menu', 'customize_save_after', 'switch_theme', 'activated_plugin', 'deactivated_plugin', 'elementor/document/after_save', 'created_product_cat', 'edited_product_cat', 'delete_product_cat', 'wpcf7_after_save' ) as $h ) {
			add_action( $h, array( __CLASS__, 'flush' ) );
		}
		// Page builders and imports often write content straight into post meta.
		foreach ( array( 'added_post_meta', 'updated_post_meta', 'deleted_post_meta' ) as $h ) {
			add_action( $h, array( __CLASS__, 'maybe_flush_meta' ), 10, 3 );
		}
		add_action( 'upgrader_process_complete', array( __CLASS__, 'flush' ) );
	}

	public static function maybe_flush_post( $post_id, $post ) {
		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}
		if ( is_object( $post ) && self::relevant_type( $post->post_type ) ) {
			self::flush();
		}
	}

	public static function maybe_flush_id( $post_id ) {
		$type = get_post_type( $post_id );
		if ( ! $type || self::relevant_type( $type ) ) {
			self::flush();
		}
	}

	public static function maybe_flush_meta( $meta_id, $object_id, $meta_key ) {
		if ( in_array( $meta_key, array( '_elementor_data', '_elementor_template_type', '_wp_page_template', '_form', '_mail' ), true ) && self::relevant_type( (string) get_post_type( $object_id ) ) ) {
			self::flush();
		}
	}

	/** Content the knowledge is made of (orders, revisions and other internal posts don't change it). */
	private static function relevant_type( $type ) {
		if ( in_array( $type, array( 'elementor_library', 'elementor-hf', 'wp_template_part', 'wp_navigation', 'nav_menu_item', 'product', 'wpcf7_contact_form', 'wpforms', 'forminator_forms' ), true ) ) {
			return true;
		}
		return in_array( $type, self::content_types(), true );
	}

	/**
	 * The little the chat button needs on every page view (is it a shop, which pages have which forms, a phone
	 * number…), kept apart from the big knowledge so page views stay fast. When the website just changed, the
	 * knowledge is rebuilt in the background and this is empty for a moment.
	 */
	public static function front() {
		$f = get_transient( self::FRONT_KEY );
		if ( is_array( $f ) ) {
			return $f;
		}
		if ( function_exists( 'wp_next_scheduled' ) && ! wp_next_scheduled( 'aiba_build_knowledge' ) ) {
			wp_schedule_single_event( time(), 'aiba_build_knowledge' );
		}
		return array();
	}

	public static function flush() {
		delete_transient( self::CACHE_KEY );
		delete_transient( self::FRONT_KEY );
		delete_transient( self::CHECKED_KEY );
		self::$data  = null;
		self::$types = null;
		if ( class_exists( 'AIBA_Profile' ) ) {
			AIBA_Profile::reset();
		}
	}

	/**
	 * @return array{header:string, blocks:array, profile:array, forms:array, booking:array, sig:string, stats:array}
	 */
	public static function get_data() {
		if ( null !== self::$data ) {
			return self::$data;
		}
		$data = get_transient( self::CACHE_KEY );
		if ( is_array( $data ) && ! empty( $data['header'] ) && self::still_current( $data ) ) {
			self::$data = $data;
			return $data;
		}
		// While building, AIBA_Profile::get() and friends must not start another build.
		self::$data = array( 'header' => '', 'blocks' => array(), 'forms' => array(), 'booking' => array(), 'sig' => '', 'stats' => array() );
		$data       = self::build();
		set_transient( self::CACHE_KEY, $data, DAY_IN_SECONDS );
		set_transient( self::FRONT_KEY, $data['front'], DAY_IN_SECONDS );
		set_transient( self::CHECKED_KEY, $data['sig'], MINUTE_IN_SECONDS );
		self::$data = $data;
		return $data;
	}

	/** True when nothing on the website changed since the knowledge was built (checked at most once a minute). */
	private static function still_current( array $data ) {
		if ( empty( $data['sig'] ) ) {
			return false;
		}
		if ( get_transient( self::CHECKED_KEY ) === $data['sig'] ) {
			return true;
		}
		$now = self::signature();
		if ( $now !== $data['sig'] ) {
			return false;
		}
		set_transient( self::CHECKED_KEY, $now, MINUTE_IN_SECONDS );
		return true;
	}

	/**
	 * A fingerprint of everything the knowledge is made of: published content (count and last change), page builder data,
	 * menus, widgets, the theme and its settings, the active plugins, the business details in SEO plugins and
	 * WooCommerce, and the forms and booking systems. Two quick queries; the options are already in memory.
	 */
	public static function signature() {
		global $wpdb;
		$types = array_merge( self::content_types(), array( 'elementor_library', 'elementor-hf', 'wp_template_part', 'wp_navigation', 'nav_menu_item', 'product', 'wpcf7_contact_form', 'wpforms', 'forminator_forms' ) );
		$types = array_values( array_unique( array_map( 'sanitize_key', $types ) ) );
		$posts = $wpdb->get_row( $wpdb->prepare( "SELECT COUNT(*) AS n, MAX(post_modified_gmt) AS m FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type IN (" . implode( ',', array_fill( 0, count( $types ), '%s' ) ) . ')', $types ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- a quick change check; the result is compared with a saved copy.
		$meta  = $wpdb->get_row( "SELECT COUNT(*) AS n, SUM(LENGTH(meta_value)) AS l FROM {$wpdb->postmeta} WHERE meta_key = '_elementor_data'", ARRAY_A ); // phpcs:ignore WordPress.DB
		$opts  = array();
		foreach ( array( 'blogname', 'blogdescription', 'sidebars_widgets', 'widget_text', 'widget_custom_html', 'widget_block', 'page_on_front', 'show_on_front', 'permalink_structure', 'active_plugins', 'template', 'stylesheet', 'woocommerce_store_address', 'woocommerce_store_city', 'woocommerce_default_country', 'woocommerce_currency', 'rank-math-options-titles', 'wpseo_titles', 'wp_page_for_privacy_policy', AIBA_Settings::OPTION ) as $o ) {
			$opts[ $o ] = get_option( $o );
		}
		$opts['mods'] = get_theme_mods();
		$extra        = array();
		if ( class_exists( 'AIBA_Forms' ) ) {
			$extra['forms'] = AIBA_Forms::signature();
		}
		if ( class_exists( 'AIBA_Booking' ) ) {
			$extra['booking'] = AIBA_Booking::signature();
		}
		return md5( AIBA_VERSION . '|' . wp_json_encode( $posts ) . '|' . wp_json_encode( $meta ) . '|' . md5( serialize( $opts ) ) . '|' . wp_json_encode( $extra ) . '|' . get_locale() ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
	}

	/** The content types that are read: every public type (pages, posts, services, team…) or the owner's choice. */
	public static function content_types() {
		if ( null !== self::$types ) {
			return self::$types;
		}
		$s = AIBA_Settings::get();
		if ( ! empty( $s['content_auto'] ) ) {
			$list = array_keys( AIBA_Settings::content_post_types() );
		} else {
			$list = (array) $s['post_types'];
		}
		self::$types = array_values( array_filter( array_diff( $list, self::$internal_types ), 'post_type_exists' ) );
		return self::$types;
	}

	public static function internal_types() {
		return self::$internal_types;
	}

	/**
	 * Knowledge text, trimmed to $max_chars (whole pages only).
	 */
	public static function get_text( $max_chars = 0, &$used_stats = null ) {
		$data = self::get_data();
		if ( $max_chars <= 0 ) {
			$max_chars = (int) AIBA_Settings::get( 'max_knowledge_chars' );
		}
		$text     = $data['header'];
		$included = 0;
		$skipped  = array();
		foreach ( $data['blocks'] as $block ) {
			if ( strlen( $text ) + strlen( $block['text'] ) > $max_chars ) {
				$skipped[] = $block['title'];
				continue;
			}
			$text .= "\n" . $block['text'];
			$included++;
		}
		if ( $skipped ) {
			$text .= "\n\n(Other pages exist but are not shown here: " . implode( ', ', array_slice( $skipped, 0, 60 ) ) . '. Use the search_site_content tool to look inside them.)';
		}
		$used_stats = array(
			'pages_included' => $included,
			'pages_total'    => count( $data['blocks'] ),
			'pages_skipped'  => $skipped,
			'chars'          => strlen( $text ),
			'built_at'       => isset( $data['stats']['built_at'] ) ? (int) $data['stats']['built_at'] : 0,
			'forms'          => isset( $data['forms'] ) ? count( $data['forms'] ) : 0,
		);
		return $text;
	}

	public static function build() {
		$s       = AIBA_Settings::get();
		$sig     = self::signature();
		$profile = AIBA_Profile::detect();
		$forms   = array();
		$booking = array();
		try {
			if ( class_exists( 'AIBA_Forms' ) ) {
				$forms = AIBA_Forms::discover();
			}
		} catch ( \Throwable $e ) {
			$forms = array();
		}
		try {
			if ( class_exists( 'AIBA_Booking' ) ) {
				$booking = AIBA_Booking::discover();
			}
		} catch ( \Throwable $e ) {
			$booking = array();
		}
		$header = self::build_header( $s, $profile, $forms, $booking );
		$blocks = array();

		$exclude = self::excluded_ids();
		$types   = self::content_types();

		// Pages first (usually the most important for service businesses), then other content types (services, team,
		// events…), then blog posts, newest first.
		$ordered = array();
		if ( in_array( 'page', $types, true ) ) {
			$ordered[] = 'page';
		}
		foreach ( $types as $t ) {
			if ( 'page' !== $t && 'post' !== $t ) {
				$ordered[] = $t;
			}
		}
		if ( in_array( 'post', $types, true ) ) {
			$ordered[] = 'post';
		}

		foreach ( $ordered as $type ) {
			$posts = get_posts(
				array(
					'post_type'        => $type,
					'post_status'      => 'publish',
					'has_password'     => false,
					'posts_per_page'   => 'page' === $type ? 300 : 150,
					'orderby'          => 'page' === $type ? array( 'menu_order' => 'ASC', 'title' => 'ASC' ) : 'date',
					'order'            => 'page' === $type ? 'ASC' : 'DESC',
					'post__not_in'     => $exclude,
					'suppress_filters' => false,
				)
			);
			if ( 'page' === $type ) {
				$posts = self::important_first( $posts, $profile );
			}
			$label = '';
			if ( ! in_array( $type, array( 'page', 'post' ), true ) ) {
				$obj   = get_post_type_object( $type );
				$label = $obj ? html_entity_decode( $obj->labels->singular_name, ENT_QUOTES, 'UTF-8' ) : '';
			}
			foreach ( $posts as $post ) {
				$text = self::post_text( $post );
				if ( '' === $text ) {
					continue;
				}
				if ( strlen( $text ) > self::MAX_PER_PAGE ) {
					$text = self::cut( $text, self::MAX_PER_PAGE ) . ' …';
				}
				$title    = html_entity_decode( get_the_title( $post ), ENT_QUOTES, 'UTF-8' );
				$blocks[] = array(
					'title' => $title,
					'text'  => '### ' . $title . ( '' !== $label ? ' (' . $label . ')' : '' ) . "\nURL: " . get_permalink( $post ) . "\n" . $text . "\n",
				);
			}
		}

		// What the chat button needs on every page view.
		$front = array(
			'shop'     => AIBA_Profile::sells_online_for( $profile ),
			'type'     => ( 'auto' === $s['business_type'] || '' === (string) $s['business_type'] ) ? $profile['type'] : $s['business_type'],
			'phone'    => ! empty( $profile['phones'][0] ) ? $profile['phones'][0] : '',
			'hours'    => ! empty( $profile['hours'] ),
			'menu'     => ! empty( $profile['menu'] ),
			'booking'  => ! empty( $profile['pages']['booking'][0]['url'] ) ? $profile['pages']['booking'][0]['url'] : '',
			'forms'    => array(),
			'anywhere' => array(),
			'systems'  => array(),
		);
		foreach ( $forms as $key => $f ) {
			foreach ( $f['pages'] as $pg ) {
				$row = array( 'key' => $key, 'purpose' => $f['purpose'], 'title' => $f['title'] );
				if ( ! empty( $pg['everywhere'] ) ) {
					$front['anywhere'][] = $row;
				} elseif ( ! empty( $pg['id'] ) ) {
					$front['forms'][ (int) $pg['id'] ][] = $row;
				}
			}
		}
		if ( $booking && class_exists( 'AIBA_Booking' ) && method_exists( 'AIBA_Booking', 'front' ) ) {
			$front['systems'] = AIBA_Booking::front( $booking );
		}

		return array(
			'header'  => $header,
			'blocks'  => $blocks,
			'front'   => $front,
			'profile' => $profile,
			'forms'   => $forms,
			'booking' => $booking,
			'sig'     => $sig,
			'stats'   => array(
				'built_at' => time(),
				'pages'    => count( $blocks ),
			),
		);
	}

	/**
	 * Pages in the order they matter to visitors: the key pages (booking, contact, about, services, prices, FAQ), then the
	 * pages in the main menu in menu order, then the rest. When the knowledge is too big for one question, the pages at
	 * the end are the ones left to the search tool.
	 */
	private static function important_first( array $posts, array $profile ) {
		$rank = array();
		$n    = 0;
		$norm = function ( $u ) {
			return untrailingslashit( strtolower( (string) preg_replace( '/[?#].*$/', '', (string) $u ) ) );
		};
		foreach ( array( 'booking', 'contact', 'about', 'services', 'pricing', 'faq' ) as $kind ) {
			if ( ! empty( $profile['pages'][ $kind ] ) ) {
				foreach ( $profile['pages'][ $kind ] as $pg ) {
					$k = $norm( $pg['url'] );
					if ( ! isset( $rank[ $k ] ) ) {
						$rank[ $k ] = $n++;
					}
				}
			}
		}
		$walk = function ( $items ) use ( &$walk, &$rank, &$n, $norm ) {
			foreach ( (array) $items as $it ) {
				if ( '' !== $it['url'] ) {
					$k = $norm( $it['url'] );
					if ( ! isset( $rank[ $k ] ) ) {
						$rank[ $k ] = $n++;
					}
				}
				if ( ! empty( $it['children'] ) ) {
					$walk( $it['children'] );
				}
			}
		};
		$walk( isset( $profile['menu'] ) ? $profile['menu'] : array() );
		$order = array();
		foreach ( $posts as $i => $post ) {
			$k           = $norm( get_permalink( $post ) );
			$order[ $i ] = isset( $rank[ $k ] ) ? $rank[ $k ] : 10000 + $i;
		}
		asort( $order );
		$out = array();
		foreach ( array_keys( $order ) as $i ) {
			$out[] = $posts[ $i ];
		}
		return $out;
	}

	private static function build_header( $s, array $p, array $forms, array $booking ) {
		$name  = ! empty( $p['name'] ) ? $p['name'] : html_entity_decode( get_bloginfo( 'name' ), ENT_QUOTES, 'UTF-8' );
		$types = AIBA_Settings::business_types();
		$type  = ( 'auto' === $s['business_type'] || '' === (string) $s['business_type'] ) ? ( isset( $p['type'] ) ? $p['type'] : 'general' ) : $s['business_type'];
		$out   = "## About the business\nName: {$name}\n";
		$out  .= ! empty( $p['tagline'] ) ? 'Tagline: ' . $p['tagline'] . "\n" : '';
		$out  .= 'Website: ' . home_url( '/' ) . "\n";
		if ( 'general' !== $type && isset( $types[ $type ] ) ) {
			$out .= 'Type of business: ' . $types[ $type ] . "\n";
		}

		// Contact details found on the website (header, footer, contact page…).
		$found = '';
		if ( ! empty( $p['phones'] ) ) {
			$found .= 'Phone: ' . implode( ' / ', $p['phones'] ) . "\n";
		}
		if ( ! empty( $p['whatsapp'] ) ) {
			$found .= 'WhatsApp: ' . $p['whatsapp'] . ' (https://wa.me/' . preg_replace( '/\D/', '', $p['whatsapp'] ) . ")\n";
		}
		if ( ! empty( $p['emails'] ) ) {
			$found .= 'Email: ' . implode( ' / ', $p['emails'] ) . "\n";
		}
		if ( ! empty( $p['address'] ) ) {
			$found .= 'Address: ' . $p['address'] . "\n";
		}
		if ( ! empty( $p['map'] ) ) {
			$found .= 'Map and directions: ' . $p['map'] . "\n";
		}
		if ( ! empty( $p['hours'] ) ) {
			$found .= 'Opening hours: ' . implode( '; ', $p['hours'] ) . "\n";
		}
		if ( ! empty( $p['social'] ) ) {
			$list = array();
			foreach ( $p['social'] as $net => $url ) {
				$list[] = $net . ': ' . $url;
			}
			$found .= 'Social media: ' . implode( '; ', $list ) . "\n";
		}
		if ( '' !== $found ) {
			$out .= "\n## Contact details (found on the website)\n" . $found;
		}
		if ( ! empty( $p['pages'] ) ) {
			$names = array(
				'booking'  => 'Booking / appointments',
				'contact'  => 'Contact',
				'about'    => 'About',
				'services' => 'Services',
				'pricing'  => 'Prices',
				'faq'      => 'FAQ',
				'careers'  => 'Careers',
				'shop'     => 'Shop',
				'privacy'  => 'Privacy policy',
				'terms'    => 'Terms and conditions',
			);
			$out .= "\n## Key pages\n";
			foreach ( $p['pages'] as $kind => $list ) {
				$links = array();
				foreach ( (array) $list as $pg ) {
					$links[] = $pg['title'] . ' ' . $pg['url'];
				}
				$out .= '- ' . ( isset( $names[ $kind ] ) ? $names[ $kind ] : ucfirst( $kind ) ) . ': ' . implode( '; ', $links ) . "\n";
			}
		}

		if ( '' !== trim( (string) $s['business_info'] ) ) {
			$out .= "\n## Details provided by the business owner (most reliable — prefer these if anything conflicts)\n" . trim( $s['business_info'] ) . "\n";
		}

		if ( self::has_woocommerce() ) {
			$out .= "\n## Online store\n";
			$out .= 'Shop page: ' . get_permalink( wc_get_page_id( 'shop' ) ) . "\n";
			$out .= 'Cart: ' . wc_get_cart_url() . "\n";
			$out .= 'Currency: ' . get_woocommerce_currency() . ' (' . html_entity_decode( get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8' ) . ")\n";
			$counts = wp_count_posts( 'product' );
			$out   .= 'Published products: ' . ( isset( $counts->publish ) ? (int) $counts->publish : 0 ) . " (use the search_products tool to look them up — never guess prices or stock)\n";
			$cats   = get_terms(
				array(
					'taxonomy'   => 'product_cat',
					'hide_empty' => true,
					'number'     => 80,
					'orderby'    => 'count',
					'order'      => 'DESC',
				)
			);
			if ( ! is_wp_error( $cats ) && $cats ) {
				$out .= "Product categories:\n";
				foreach ( $cats as $cat ) {
					$link = get_term_link( $cat );
					$out .= '- ' . html_entity_decode( $cat->name, ENT_QUOTES, 'UTF-8' ) . ' (' . (int) $cat->count . ' products)' . ( is_wp_error( $link ) ? '' : ' ' . $link ) . "\n";
				}
			}
		}

		if ( ! empty( $p['menu'] ) ) {
			$out  .= "\n## Website menu (how the website is organised)\n";
			$lines = 0;
			$walk  = function ( $items, $depth ) use ( &$walk, &$out, &$lines ) {
				foreach ( $items as $it ) {
					if ( $lines >= 90 ) {
						return;
					}
					$out .= str_repeat( '  ', $depth ) . '- ' . $it['title'] . ( '' !== $it['url'] ? ': ' . $it['url'] : '' ) . "\n";
					$lines++;
					if ( ! empty( $it['children'] ) ) {
						$walk( $it['children'], $depth + 1 );
					}
				}
			};
			$walk( $p['menu'], 0 );
		}

		if ( $forms && class_exists( 'AIBA_Forms' ) ) {
			$out .= AIBA_Forms::knowledge_text( $forms );
		}
		if ( $booking && class_exists( 'AIBA_Booking' ) ) {
			$out .= AIBA_Booking::knowledge_text( $booking );
		}

		$out .= "\n## Website pages\n";
		return $out;
	}

	public static function has_woocommerce() {
		return class_exists( 'WooCommerce' ) && function_exists( 'wc_get_product' );
	}

	public static function excluded_ids() {
		$ids = array_filter( array_map( 'absint', preg_split( '/[\s,]+/', (string) AIBA_Settings::get( 'exclude_ids' ) ) ) );
		if ( self::has_woocommerce() ) {
			foreach ( array( 'cart', 'checkout', 'myaccount' ) as $p ) {
				$id = wc_get_page_id( $p );
				if ( $id > 0 ) {
					$ids[] = $id;
				}
			}
		}
		return array_values( array_unique( $ids ) );
	}

	/**
	 * Plain text of a post, including content built with Elementor or shortcode-based builders.
	 */
	public static function post_text( $post ) {
		$raw = '';

		// Elementor keeps the real content in post meta.
		if ( 'builder' === get_post_meta( $post->ID, '_elementor_edit_mode', true ) ) {
			$json = get_post_meta( $post->ID, '_elementor_data', true );
			if ( is_string( $json ) && '' !== $json ) {
				$data = json_decode( $json, true );
				if ( is_array( $data ) ) {
					$pieces = array();
					self::walk_elementor( $data, $pieces );
					$raw = implode( "\n", $pieces );
				}
			}
		}

		if ( '' === trim( wp_strip_all_tags( $raw ) ) ) {
			$raw = $post->post_content;
		}
		if ( '' === trim( wp_strip_all_tags( $raw ) ) && '' !== $post->post_excerpt ) {
			$raw = $post->post_excerpt;
		}

		$text = self::clean( $raw );

		// Yoast / Rank Math meta descriptions are often a good one-line summary.
		foreach ( array( '_yoast_wpseo_metadesc', 'rank_math_description' ) as $meta ) {
			$d = get_post_meta( $post->ID, $meta, true );
			if ( is_string( $d ) && '' !== trim( $d ) && false === strpos( $d, '%%' ) ) {
				$text = 'Summary: ' . self::clean( $d ) . "\n" . $text;
				break;
			}
		}
		return trim( $text );
	}

	private static function walk_elementor( $nodes, &$pieces ) {
		static $keys = array(
			'title', 'editor', 'text', 'description', 'content', 'heading', 'sub_heading', 'caption',
			'tab_title', 'tab_content', 'item_description', 'title_text', 'description_text',
			'testimonial_content', 'testimonial_name', 'testimonial_job', 'price', 'period', 'address',
			'alert_title', 'alert_description', 'before_text', 'highlighted_text', 'rotating_text',
			'after_text', 'prefix', 'suffix', 'link_text', 'button_text', 'inner_text', 'html',
			'question', 'answer', 'name', 'job', 'label', 'subtitle', 'header', 'footer_additional_info',
			'shortcode', 'field_label', 'placeholder', 'menu_title', 'item_title',
		);
		foreach ( $nodes as $key => $value ) {
			if ( is_array( $value ) ) {
				self::walk_elementor( $value, $pieces );
			} elseif ( is_string( $key ) && is_string( $value ) && in_array( $key, $keys, true ) ) {
				$v = trim( $value );
				if ( 'shortcode' === $key ) {
					// A form or other shortcode: its own text (labels, options) is read through the forms list instead.
					continue;
				}
				if ( '' !== $v && preg_match( '/\p{L}{2,}/u', $v ) && ! preg_match( '#^(https?:)?//#', $v ) ) {
					$pieces[] = $v;
				}
			}
		}
	}

	public static function clean( $html ) {
		$t = (string) $html;
		$t = preg_replace( '#<(script|style|noscript|svg)[^>]*>.*?</\1>#si', ' ', $t );
		// Remove shortcode tags but keep the text between them (Divi, WPBakery, etc.).
		$t = preg_replace( '/\[\/?[A-Za-z][\w\-]*(?:\s[^\]]*)?\]/', ' ', $t );
		$t = preg_replace( '#<(br|/p|/div|/li|/h[1-6]|/tr|/section|/blockquote)[^>]*>#i', "\n", $t );
		$t = preg_replace( '#<li[^>]*>#i', "\n- ", $t );
		$t = wp_strip_all_tags( $t, false );
		$t = html_entity_decode( $t, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$t = preg_replace( '/[\x{200B}-\x{200D}\x{2060}\x{FEFF}]/u', '', $t );
		$t = preg_replace( '/[ \t\x{00A0}]+/u', ' ', $t );
		$t = preg_replace( '/ *\n */', "\n", $t );
		$t = preg_replace( "/\n{2,}/", "\n", $t );
		return trim( $t );
	}

	/** Cut text at a character budget without breaking a multi-byte character. */
	public static function cut( $text, $max ) {
		if ( strlen( $text ) <= $max ) {
			return $text;
		}
		$cut = substr( $text, 0, $max );
		if ( function_exists( 'mb_strcut' ) ) {
			$cut = mb_strcut( $text, 0, $max, 'UTF-8' );
		}
		$space = strrpos( $cut, ' ' );
		return $space > $max * 0.8 ? substr( $cut, 0, $space ) : $cut;
	}
}