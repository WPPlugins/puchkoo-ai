<?php
/**
 * Booking appointments in the chat.
 *
 * 1. Booking plugins (Simply Schedule Appointments, Bookly, Amelia, LatePoint, WooCommerce Bookings: one small adapter
 *    each in includes/booking/): the assistant names the services, shows the real free times as buttons, asks for the
 *    details the booking plugin needs, shows a summary card and books the time the visitor confirms, through the
 *    booking plugin's own booking code (its rules, statuses and emails apply).
 * 2. Booking links on the website (Calendly, Cal.com, Acuity, HubSpot, Setmore, SimplyBook.me, Square, Google, Microsoft
 *    Bookings, Zoho, Fresha, Booksy, OpenTable…): those pages belong to another company and can't be filled in from
 *    here, so the chat opens them for the visitor, with name and email already filled in where the service allows it.
 * 3. Booking forms (Contact Form 7, WPForms…) are filled in by AIBA_Forms.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AIBA_Booking {

	/** @var array|null The booking card for the current reply (free times, summary, booked, link). */
	public static $view = null;

	/** @var AIBA_Booking_Adapter[]|null */
	private static $adapters = null;

	/**
	 * Adapter files in includes/booking/: id => file, class. Add-ons add adapters for booking plugins with the
	 * aiba_booking_adapters filter.
	 */
	private static $files = array();

	public static function init() {
		add_filter( 'aiba_tool_definitions', array( __CLASS__, 'tool_definitions' ), 22, 2 );
		add_filter( 'aiba_execute_tool', array( __CLASS__, 'execute_tool' ), 10, 4 );
	}

	public static function enabled() {
		return (bool) AIBA_Settings::get( 'booking_enabled' );
	}

	/* ------------------------------------------------------------------ */
	/* Booking plugins and booking links                                   */
	/* ------------------------------------------------------------------ */

	/** The booking plugins that are installed and running: id => adapter. */
	public static function adapters() {
		if ( null !== self::$adapters ) {
			return self::$adapters;
		}
		self::$adapters = array();
		$dir            = AIBA_DIR . 'includes/booking/';
		if ( ! class_exists( 'AIBA_Booking_Adapter' ) && file_exists( $dir . 'class-aiba-booking-adapter.php' ) ) {
			require_once $dir . 'class-aiba-booking-adapter.php';
		}
		if ( ! class_exists( 'AIBA_Booking_Adapter' ) ) {
			return self::$adapters;
		}
		$list = array();
		foreach ( self::$files as $f ) {
			try {
				if ( ! class_exists( $f[1] ) && file_exists( $dir . $f[0] ) ) {
					require_once $dir . $f[0];
				}
				if ( class_exists( $f[1] ) ) {
					$list[] = new $f[1]();
				}
			} catch ( \Throwable $e ) {
				continue;
			}
		}
		/**
		 * Filters the booking adapters: add an AIBA_Booking_Adapter object to support another booking plugin.
		 *
		 * @param AIBA_Booking_Adapter[] $list
		 */
		$list = apply_filters( 'aiba_booking_adapters', $list );
		foreach ( (array) $list as $a ) {
			try {
				if ( $a instanceof AIBA_Booking_Adapter && '' !== (string) $a->id && $a->active() ) {
					self::$adapters[ sanitize_key( $a->id ) ] = $a;
				}
			} catch ( \Throwable $e ) {
				continue;
			}
		}
		return self::$adapters;
	}

	public static function adapter( $id ) {
		$all = self::adapters();
		return isset( $all[ $id ] ) ? $all[ $id ] : null;
	}

	/**
	 * What the website offers for booking (run while the website is read, see AIBA_Knowledge::build()):
	 * array( 'systems' => id => booking plugin with its services, 'links' => key => booking link ).
	 */
	public static function discover() {
		$systems = array();
		foreach ( self::adapters() as $id => $a ) {
			try {
				$services = $a->services();
			} catch ( \Throwable $e ) {
				$services = array();
			}
			$list = array();
			foreach ( array_slice( (array) $services, 0, 60 ) as $s ) {
				if ( ! is_array( $s ) || ! isset( $s['id'] ) || '' === (string) $s['id'] || empty( $s['name'] ) ) {
					continue;
				}
				$key          = $id . ':' . $s['id'];
				$list[ $key ] = array(
					'key'         => $key,
					'system'      => $id,
					'id'          => (string) $s['id'],
					'name'        => self::clean( $s['name'], 120 ),
					'duration'    => isset( $s['duration'] ) ? max( 0, (int) $s['duration'] ) : 0,
					'price'       => isset( $s['price'] ) ? self::clean( $s['price'], 60 ) : '',
					'description' => isset( $s['description'] ) ? self::clean( $s['description'], 220 ) : '',
					'staff'       => self::staff_list( isset( $s['staff'] ) ? $s['staff'] : array() ),
					'fields'      => array_key_exists( 'fields', $s ) ? self::field_list( (array) $s['fields'] ) : self::field_list( array() , true ),
					'url'         => isset( $s['url'] ) ? esc_url_raw( (string) $s['url'] ) : '',
				);
			}
			if ( ! $list ) {
				continue;
			}
			$urls  = array_values( array_unique( array_filter( wp_list_pluck( $list, 'url' ) ) ) );
			$pages = array();
			foreach ( $urls as $u ) {
				$pid = url_to_postid( $u );
				if ( $pid ) {
					$pages[] = (int) $pid;
				}
			}
			$systems[ $id ] = array(
				'id'       => $id,
				'label'    => (string) $a->label,
				'services' => $list,
				'url'      => $urls ? $urls[0] : '',
				'pages'    => array_values( array_unique( $pages ) ),
			);
		}
		$links = self::find_links();
		return ( $systems || $links ) ? array( 'systems' => $systems, 'links' => $links ) : array();
	}

	private static function staff_list( $staff ) {
		$out = array();
		foreach ( array_slice( (array) $staff, 0, 30 ) as $p ) {
			if ( is_array( $p ) && isset( $p['id'] ) && '' !== (string) $p['id'] && ! empty( $p['name'] ) ) {
				$out[] = array( 'id' => (string) $p['id'], 'name' => self::clean( $p['name'], 80 ) );
			}
		}
		return $out;
	}

	/** The details a booking asks for. No list from the booking plugin: name, email and phone. */
	private static function field_list( array $fields, $defaults = false ) {
		if ( $defaults ) {
			$fields = array(
				array( 'key' => 'name', 'label' => __( 'Name', 'puchkoo-ai' ), 'required' => true, 'type' => 'text' ),
				array( 'key' => 'email', 'label' => __( 'Email', 'puchkoo-ai' ), 'required' => true, 'type' => 'email' ),
				array( 'key' => 'phone', 'label' => __( 'Phone', 'puchkoo-ai' ), 'required' => false, 'type' => 'tel' ),
			);
		}
		$out  = array();
		$seen = array();
		foreach ( array_slice( $fields, 0, 25 ) as $f ) {
			if ( ! is_array( $f ) || empty( $f['key'] ) ) {
				continue;
			}
			$key = sanitize_key( (string) $f['key'] );
			if ( '' === $key || isset( $seen[ $key ] ) || 'extra' === $key ) {
				continue;
			}
			$seen[ $key ] = 1;
			$type         = isset( $f['type'] ) && in_array( $f['type'], array( 'text', 'email', 'tel', 'textarea', 'select' ), true ) ? $f['type'] : 'text';
			$options      = array();
			foreach ( array_slice( isset( $f['options'] ) ? (array) $f['options'] : array(), 0, 40 ) as $o ) {
				$o = self::clean( is_array( $o ) ? ( isset( $o['label'] ) ? $o['label'] : reset( $o ) ) : $o, 80 );
				if ( '' !== $o ) {
					$options[] = $o;
				}
			}
			$out[] = array(
				'key'      => $key,
				'label'    => self::clean( isset( $f['label'] ) && '' !== trim( (string) $f['label'] ) ? $f['label'] : ucwords( str_replace( '_', ' ', $key ) ), 80 ),
				'required' => ! empty( $f['required'] ),
				'type'     => $options ? 'select' : $type,
				'options'  => $options,
			);
		}
		return $out;
	}

	/* ---------- booking links (other companies' booking pages) ---------- */

	/**
	 * Booking services whose pages are linked from websites: how to find them and which details their page can
	 * take from the link (visitor detail => URL parameter).
	 */
	private static function providers() {
		$tail = '[^\s"\'<>\\\\]';
		return array(
			'calendly'     => array( 'Calendly', array( 'calendly.com/' ), '~https?://(?:www\.)?calendly\.com/(?!pages/|blog|integrations|pricing|login|signup|resources|features|help|legal|privacy|terms|app/|assets/|event_types)[A-Za-z0-9_\-]+(?:/[A-Za-z0-9_\-]+)?~i', array( 'name' => 'name', 'email' => 'email', 'notes' => 'a1' ) ),
			'calcom'       => array( 'Cal.com', array( 'cal.com/' ), '~https?://(?:app\.)?cal\.com/(?!pricing|blog|docs|login|signup|embed|apps|enterprise|about|privacy|terms)[A-Za-z0-9_\-]+(?:/[A-Za-z0-9_\-]+)?~i', array( 'name' => 'name', 'email' => 'email', 'notes' => 'notes' ) ),
			'acuity'       => array( 'Acuity Scheduling', array( 'acuityscheduling.com', '.as.me' ), '~https?://(?:[a-z0-9\-]+\.as\.me|(?!www\.|help\.|embed\.)[a-z0-9\-]+\.acuityscheduling\.com)(?:/(?!js/|embed)' . $tail . '*)?~i', array( 'first_name' => 'firstName', 'last_name' => 'lastName', 'email' => 'email', 'phone' => 'phone' ) ),
			'hubspot'      => array( 'HubSpot Meetings', array( 'meetings.hubspot.com', 'meetings-' ), '~https?://meetings(?:-[a-z0-9]+)?\.hubspot\.com/[A-Za-z0-9_\-]+(?:/[A-Za-z0-9_\-]+)?~i', array( 'first_name' => 'firstName', 'last_name' => 'lastName', 'email' => 'email' ) ),
			'savvycal'     => array( 'SavvyCal', array( 'savvycal.com/' ), '~https?://savvycal\.com/(?!pricing|blog|login|signup|embed)[A-Za-z0-9_\-]+(?:/[A-Za-z0-9_\-]+)?~i', array( 'name' => 'display_name', 'email' => 'email' ) ),
			'tidycal'      => array( 'TidyCal', array( 'tidycal.com/' ), '~https?://tidycal\.com/(?!pricing|blog|login|signup|js/)[A-Za-z0-9_\-]+(?:/[A-Za-z0-9_\-]+)?~i', array() ),
			'youcanbookme' => array( 'YouCanBook.me', array( '.youcanbook.me' ), '~https?://(?!www\.|app\.)[a-z0-9\-]+\.youcanbook\.me/?~i', array( 'first_name' => 'FNAME', 'last_name' => 'LNAME', 'email' => 'EMAIL' ) ),
			'setmore'      => array( 'Setmore', array( '.setmore.com' ), '~https?://(?!www\.|my\.|support\.|go\.)[a-z0-9\-]+\.setmore\.com(?:/[A-Za-z0-9_\-/]*)?~i', array() ),
			'simplybook'   => array( 'SimplyBook.me', array( '.simplybook.' ), '~https?://(?!www\.|help\.|news\.)[a-z0-9\-]+\.simplybook\.(?:me|it|asia|net)(?:/' . $tail . '*)?~i', array() ),
			'square'       => array( 'Square Appointments', array( 'squareup.com/appointments', 'book.squareup.com', '.square.site/book' ), '~https?://(?:book\.squareup\.com/appointments/' . $tail . '+|squareup\.com/appointments/book/' . $tail . '+|[a-z0-9\-]+\.square\.site/book' . $tail . '*)~i', array() ),
			'google'       => array( 'Google Calendar', array( 'calendar.app.google', 'calendar.google.com/calendar/' ), '~https?://(?:calendar\.app\.google/[A-Za-z0-9]+|calendar\.google\.com/calendar/(?:u/\d+/)?appointments/' . $tail . '+)~i', array() ),
			'microsoft'    => array( 'Microsoft Bookings', array( 'outlook.office365.com/', 'outlook.office.com/', 'book.ms/' ), '~https?://(?:outlook\.office(?:365)?\.com/(?:owa/calendar|book)/' . $tail . '+|book\.ms/' . $tail . '+)~i', array() ),
			'zoho'         => array( 'Zoho Bookings', array( 'zohobookings.', 'bookings.zoho.' ), '~https?://(?:[a-z0-9\-]+\.zohobookings\.(?:com|in|eu|com\.au)|bookings\.zoho\.(?:com|in|eu|com\.au))(?:/' . $tail . '*)?~i', array() ),
			'fresha'       => array( 'Fresha', array( 'fresha.com/' ), '~https?://(?:www\.)?fresha\.com/(?:a|book-now|lvp|providers)/' . $tail . '+~i', array() ),
			'booksy'       => array( 'Booksy', array( 'booksy.com/' ), '~https?://(?:www\.)?booksy\.com/[a-z\-]+/\d+' . $tail . '*~i', array() ),
			'vagaro'       => array( 'Vagaro', array( 'vagaro.com/' ), '~https?://(?:www\.)?vagaro\.com/(?!pro|login|signup|blog|features|pricing|resources)[A-Za-z0-9_\-]+~i', array() ),
			'mindbody'     => array( 'Mindbody', array( 'mindbodyonline.com', 'mindbody.io/' ), '~https?://(?:clients\.mindbodyonline\.com/' . $tail . '+|(?:www\.)?mindbody\.io/locations/' . $tail . '+)~i', array() ),
			'opentable'    => array( 'OpenTable', array( 'opentable.' ), '~https?://(?:www\.)?opentable\.[a-z.]+/(?:r/|restref/|restaurant/profile/)' . $tail . '+~i', array() ),
			'resy'         => array( 'Resy', array( 'resy.com/' ), '~https?://(?:www\.)?resy\.com/cities/' . $tail . '+~i', array() ),
			'sevenrooms'   => array( 'SevenRooms', array( 'sevenrooms.com/' ), '~https?://(?:www\.)?sevenrooms\.com/(?:reservations|explore)/' . $tail . '+~i', array() ),
			'tock'         => array( 'Tock', array( 'exploretock.com/' ), '~https?://(?:www\.)?exploretock\.com/[A-Za-z0-9_\-]+~i', array() ),
			'thefork'      => array( 'TheFork', array( 'thefork.' ), '~https?://(?:www\.)?thefork\.[a-z.]+/restaurant/' . $tail . '+~i', array() ),
			'zocdoc'       => array( 'Zocdoc', array( 'zocdoc.com/' ), '~https?://(?:www\.)?zocdoc\.com/(?:doctor|practice)/' . $tail . '+~i', array() ),
			'practo'       => array( 'Practo', array( 'practo.com/' ), '~https?://(?:www\.)?practo\.com/[a-z\-]+/(?:doctor|clinic|hospital)/' . $tail . '+~i', array() ),
			'picktime'     => array( 'Picktime', array( 'picktime.com/' ), '~https?://(?:www\.)?picktime\.com/(?!login|signup|pricing|blog|features)[A-Za-z0-9_\-]+~i', array() ),
			'appointlet'   => array( 'Appointlet', array( '.appointlet.com' ), '~https?://(?!www\.)[a-z0-9\-]+\.appointlet\.com(?:/' . $tail . '*)?~i', array() ),
			'bookingcom'   => array( 'Booking.com', array( 'booking.com/hotel/' ), '~https?://(?:www\.)?booking\.com/hotel/' . $tail . '+~i', array() ),
			'airbnb'       => array( 'Airbnb', array( 'airbnb.' ), '~https?://(?:www\.)?airbnb\.[a-z.]+/rooms/\d+~i', array() ),
		);
	}

	/** Booking links found in pages, posts, header/footer templates, menus and widgets. */
	private static function find_links() {
		global $wpdb;
		$prov    = self::providers();
		$content = array();
		$meta    = array();
		foreach ( $prov as $p ) {
			foreach ( $p[1] as $n ) {
				$content[] = $wpdb->prepare( 'p.post_content LIKE %s', '%' . $wpdb->esc_like( $n ) . '%' );
				$meta[]    = $wpdb->prepare( 'pm.meta_value LIKE %s', '%' . $wpdb->esc_like( $n ) . '%' );
			}
		}
		$sources = array_merge(
			(array) $wpdb->get_results( "SELECT p.ID, p.post_type, p.post_content AS body FROM {$wpdb->posts} p WHERE p.post_status = 'publish' AND p.post_type NOT IN ('revision','attachment','wp_global_styles','customize_changeset','oembed_cache','user_request','shop_order','shop_order_refund','wpcf7_contact_form') AND (" . implode( ' OR ', $content ) . ') LIMIT 200', ARRAY_A ), // phpcs:ignore WordPress.DB
			(array) $wpdb->get_results( "SELECT p.ID, p.post_type, pm.meta_value AS body FROM {$wpdb->postmeta} pm JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE p.post_status = 'publish' AND pm.meta_key IN ('_elementor_data','_menu_item_url') AND (" . implode( ' OR ', $meta ) . ') LIMIT 200', ARRAY_A ) // phpcs:ignore WordPress.DB
		);
		foreach ( array( 'widget_text', 'widget_custom_html', 'widget_block', 'theme_mods_' . get_stylesheet() ) as $o ) {
			$v = get_option( $o );
			if ( $v ) {
				$sources[] = array( 'ID' => 0, 'post_type' => 'widget', 'body' => is_string( $v ) ? $v : wp_json_encode( $v ) );
			}
		}
		$everywhere = array( 'nav_menu_item', 'elementor_library', 'elementor-hf', 'wp_template_part', 'wp_template', 'wp_navigation', 'widget', 'wp_block' );
		$found      = array();
		foreach ( $sources as $row ) {
			$body = str_replace( array( '\\/', '&amp;', '\\u0026', '&#038;' ), array( '/', '&', '&', '&' ), (string) $row['body'] );
			foreach ( $prov as $pid => $p ) {
				if ( ! preg_match_all( $p[2], $body, $m ) ) {
					continue;
				}
				foreach ( array_unique( $m[0] ) as $url ) {
					$url  = rtrim( $url, '.,;:)\'"\\' );
					$url  = remove_query_arg( array( 'utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content', 'fbclid', 'gclid', 'embed_domain', 'embed_type', 'hide_gdpr_banner', 'embed' ), $url );
					$norm = strtolower( untrailingslashit( preg_replace( '~^https?://(?:www\.)?~i', '', preg_replace( '~#.*$~', '', $url ) ) ) );
					if ( ! isset( $found[ $norm ] ) ) {
						if ( count( $found ) >= 8 ) {
							break 3;
						}
						$found[ $norm ] = array(
							'key'      => 'link-' . substr( md5( $norm ), 0, 6 ),
							'provider' => $pid,
							'label'    => $p[0],
							'url'      => esc_url_raw( $url ),
							'title'    => self::anchor_text( $body, $url ),
							'pages'    => array(),
							'prefill'  => (bool) $p[3],
						);
					} elseif ( '' === $found[ $norm ]['title'] ) {
						$found[ $norm ]['title'] = self::anchor_text( $body, $url );
					}
					if ( ! empty( $row['ID'] ) && ! in_array( $row['post_type'], $everywhere, true ) ) {
						$found[ $norm ]['pages'][] = (int) $row['ID'];
					} else {
						$found[ $norm ]['everywhere'] = true;
					}
				}
			}
		}
		$out = array();
		foreach ( $found as $l ) {
			$l['pages']         = array_values( array_unique( $l['pages'] ) );
			$l['everywhere']    = ! empty( $l['everywhere'] );
			$out[ $l['key'] ] = $l;
		}
		return $out;
	}

	/** The words of the link or button that points to a booking link ("Book a call"), if they can be found. */
	private static function anchor_text( $body, $url ) {
		$q = preg_quote( preg_replace( '~^https?://(?:www\.)?~i', '', $url ), '~' );
		if ( preg_match( '~<a\b[^>]*href=["\']?https?://(?:www\.)?' . $q . '[^>]*>(.*?)</a>~is', $body, $m ) ) {
			return self::clean( $m[1], 60 );
		}
		// Elementor buttons: "text":"Book now" near the link.
		if ( preg_match( '~"text":"([^"]{2,60})".{0,300}?"url":"https?://(?:www\.)?' . $q . '|"url":"https?://(?:www\.)?' . $q . '.{0,300}?"text":"([^"]{2,60})"~is', $body, $m ) ) {
			return self::clean( '' !== $m[1] ? $m[1] : ( isset( $m[2] ) ? $m[2] : '' ), 60 );
		}
		return '';
	}

	/** A booking link with the visitor's details added, for services whose page can take them from the link. */
	public static function prefill( array $link, array $c ) {
		$prov = self::providers();
		$map  = isset( $prov[ $link['provider'] ] ) ? $prov[ $link['provider'] ][3] : array();
		$url  = $link['url'];
		if ( ! $map ) {
			return array( $url, false );
		}
		$name = isset( $c['name'] ) ? trim( sanitize_text_field( (string) $c['name'] ) ) : '';
		$bits = '' !== $name ? preg_split( '/\s+/', $name, 2 ) : array();
		$vals = array(
			'name'       => $name,
			'first_name' => isset( $bits[0] ) ? $bits[0] : '',
			'last_name'  => isset( $bits[1] ) ? $bits[1] : '',
			'email'      => isset( $c['email'] ) && is_email( trim( (string) $c['email'] ) ) ? trim( (string) $c['email'] ) : '',
			'phone'      => isset( $c['phone'] ) ? preg_replace( '/[^\d+\-\s()]/', '', (string) $c['phone'] ) : '',
			'notes'      => isset( $c['notes'] ) ? substr( sanitize_text_field( (string) $c['notes'] ), 0, 300 ) : '',
		);
		$args = array();
		foreach ( $map as $detail => $param ) {
			if ( '' !== $vals[ $detail ] ) {
				$args[ $param ] = rawurlencode( $vals[ $detail ] );
			}
		}
		return $args ? array( add_query_arg( $args, $url ), true ) : array( $url, false );
	}

	/* ---------- what was found ---------- */

	private static function data() {
		$d = AIBA_Knowledge::get_data();
		$b = ( is_array( $d ) && ! empty( $d['booking'] ) && is_array( $d['booking'] ) ) ? $d['booking'] : array();
		return array(
			'systems' => isset( $b['systems'] ) ? (array) $b['systems'] : array(),
			'links'   => isset( $b['links'] ) ? (array) $b['links'] : array(),
		);
	}

	/** All bookable services: key ("ssa:1") => service. */
	public static function services() {
		$out = array();
		foreach ( self::data()['systems'] as $sys ) {
			if ( self::adapter( $sys['id'] ) ) {
				foreach ( $sys['services'] as $k => $s ) {
					$out[ $k ] = $s;
				}
			}
		}
		return $out;
	}

	public static function links() {
		return self::data()['links'];
	}

	/** The booking systems found, for the settings page. */
	public static function systems() {
		$b   = self::data();
		$on  = self::enabled();
		$out = array();
		foreach ( $b['systems'] as $sys ) {
			$names = array_values( wp_list_pluck( $sys['services'], 'name' ) );
			$out[] = array(
				'label'  => $sys['label'],
				/* translators: 1: number of services, 2: service names */
				'detail' => sprintf( _n( '%1$d service: %2$s', '%1$d services: %2$s', count( $names ), 'puchkoo-ai' ), count( $names ), implode( ', ', array_slice( $names, 0, 4 ) ) . ( count( $names ) > 4 ? '…' : '' ) ),
				'does'   => $on ? __( 'Shows the real free times and books the time the customer confirms. Your booking plugin sends its usual emails.', 'puchkoo-ai' ) : __( 'Booking in the chat is off: the assistant gives the booking page link.', 'puchkoo-ai' ),
			);
		}
		foreach ( $b['links'] as $l ) {
			$out[] = array(
				/* translators: %s: booking service, e.g. Calendly */
				'label'  => sprintf( __( '%s booking link', 'puchkoo-ai' ), $l['label'] ),
				'detail' => $l['url'],
				'does'   => $l['prefill'] ? __( 'Opens the booking page for the customer, with their name and email already filled in.', 'puchkoo-ai' ) : __( 'Opens the booking page for the customer.', 'puchkoo-ai' ),
			);
		}
		return $out;
	}

	/** What the chat button needs: the booking systems and the pages they are on (see AIBA_Frontend::page_hello()). */
	public static function front( array $b ) {
		$out = array();
		foreach ( isset( $b['systems'] ) ? (array) $b['systems'] : array() as $sys ) {
			$out[] = array( 'label' => $sys['label'], 'pages' => $sys['pages'] );
		}
		foreach ( isset( $b['links'] ) ? (array) $b['links'] : array() as $l ) {
			$out[] = array( 'label' => $l['label'], 'pages' => $l['pages'] );
		}
		return $out;
	}

	/** Changes when services, staff or opening hours change in a booking plugin. */
	public static function signature() {
		$sig = array();
		foreach ( self::adapters() as $id => $a ) {
			try {
				$sig[ $id ] = (string) $a->signature();
			} catch ( \Throwable $e ) {
				$sig[ $id ] = 'x';
			}
		}
		return $sig ? md5( wp_json_encode( $sig ) ) : '';
	}

	/** The booking part of the business information the AI reads. */
	public static function knowledge_text( array $b ) {
		$on  = self::enabled();
		$out = '';
		if ( ! empty( $b['systems'] ) ) {
			$out .= $on ? "\n\nBOOKING ON THIS WEBSITE (online booking: the chat checks the real free times and books them, see booking_times)\n" : "\n\nONLINE BOOKING\n";
			foreach ( $b['systems'] as $sys ) {
				$out .= '- ' . $sys['label'] . ( '' !== $sys['url'] ? ' (booking page: ' . $sys['url'] . ')' : '' ) . ":\n";
				foreach ( $sys['services'] as $s ) {
					$out .= '  · ' . self::service_line( $s ) . ( $on ? ' [service "' . $s['key'] . '"]' : '' ) . ( '' !== $s['description'] ? ' — ' . $s['description'] : '' ) . "\n";
				}
			}
		}
		if ( ! empty( $b['links'] ) ) {
			$out .= "\nBOOKING LINKS (booking pages of other companies: the chat can't see or book times there" . ( $on ? ', it opens them for the visitor with open_booking_link' : '' ) . ")\n";
			foreach ( $b['links'] as $l ) {
				$out .= '- ' . $l['label'] . ( '' !== $l['title'] ? ' "' . $l['title'] . '"' : '' ) . ': ' . $l['url'] . "\n";
			}
		}
		return $out;
	}

	protected static function service_line( array $s ) {
		$bits = array();
		if ( $s['duration'] > 0 ) {
			$bits[] = self::duration_text( $s['duration'] );
		}
		if ( '' !== $s['price'] ) {
			$bits[] = $s['price'];
		}
		if ( $s['staff'] ) {
			$bits[] = 'with ' . implode( ' or ', array_slice( wp_list_pluck( $s['staff'], 'name' ), 0, 6 ) ) . ( count( $s['staff'] ) > 6 ? ' and others' : '' );
		}
		return $s['name'] . ( $bits ? ' (' . implode( ', ', $bits ) . ')' : '' );
	}

	protected static function duration_text( $min ) {
		$min = (int) $min;
		if ( $min < 60 || $min % 60 ) {
			return $min >= 60 ? floor( $min / 60 ) . ' h ' . ( $min % 60 ) . ' min' : $min . ' min';
		}
		return ( $min / 60 ) . ' h';
	}

	/* ------------------------------------------------------------------ */
	/* What the AI is told                                                 */
	/* ------------------------------------------------------------------ */

	public static function prompt_rules() {
		if ( ! self::links() ) {
			return '';
		}
		$p = "\nBOOKING APPOINTMENTS\n";
		$p .= "- The booking links (see \"BOOKING LINKS\") are other companies' booking pages: you can't see their free times or book there. When the visitor wants to book that way, call open_booking_link: the chat shows a button that opens the page (with their name and email filled in if they already gave them). Don't ask for details only for this.\n";
		return $p;
	}

	/* ------------------------------------------------------------------ */
	/* The AI's tools                                                      */
	/* ------------------------------------------------------------------ */

	public static function tool_definitions( $defs, $settings ) {
		if ( ! self::enabled() ) {
			return $defs;
		}
		if ( self::links() ) {
			$defs[] = array(
				'name'        => 'open_booking_link',
				'description' => 'Show the visitor a button that opens one of the website\'s booking links (BOOKING LINKS) in a new tab, with their name and email filled in where possible.',
				'parameters'  => array(
					'type'       => 'object',
					'properties' => array(
						'link'  => array(
							'type'        => 'string',
							'description' => 'The booking link URL (or the name of the booking service).',
						),
						'name'  => array( 'type' => 'string', 'description' => 'Only if the visitor already gave it.' ),
						'email' => array( 'type' => 'string', 'description' => 'Only if the visitor already gave it.' ),
						'phone' => array( 'type' => 'string', 'description' => 'Only if the visitor already gave it.' ),
						'notes' => array( 'type' => 'string', 'description' => 'Only if the visitor already said it.' ),
					),
					'required'   => array( 'link' ),
				),
			);
		}
		return $defs;
	}

	public static function execute_tool( $result, $name, $args, $tools ) {
		if ( null !== $result || 'open_booking_link' !== $name ) {
			return $result;
		}
		if ( ! self::enabled() ) {
			return array( 'error' => 'Booking in the chat is turned off. Give the visitor the booking page link.' );
		}
		$sid = is_object( $tools ) && isset( $tools->session ) ? (string) $tools->session : '';
		try {
			return self::tool_link( $sid, is_array( $args ) ? $args : array() );
		} catch ( \Throwable $e ) {
			return array( 'error' => 'The booking system had a problem. Give the visitor the booking page link or the business\'s phone number.' );
		}
	}

	/* ---------- free times ---------- */

	/* ---------- the visitor's choice and details ---------- */

	/* ---------- summary, booking ---------- */

	/* ---------- booking links ---------- */

	protected static function tool_link( $sid, array $args ) {
		$links = self::links();
		if ( ! $links ) {
			return array( 'error' => 'This website has no booking link.' );
		}
		$ref  = isset( $args['link'] ) ? trim( (string) $args['link'] ) : '';
		$pick = null;
		$n    = self::norm( $ref );
		foreach ( $links as $l ) {
			if ( '' !== $ref && ( untrailingslashit( $l['url'] ) === untrailingslashit( $ref ) || $l['key'] === $ref ) ) {
				$pick = $l;
				break;
			}
		}
		if ( ! $pick && '' !== $n ) {
			foreach ( $links as $l ) {
				if ( false !== strpos( self::norm( $l['url'] . ' ' . $l['label'] . ' ' . $l['title'] ), $n ) || false !== strpos( $n, self::norm( $l['label'] ) ) ) {
					$pick = $l;
					break;
				}
			}
		}
		if ( ! $pick && 1 === count( $links ) ) {
			$pick = reset( $links );
		}
		if ( ! $pick ) {
			return array( 'error' => 'Unknown booking link. The links are: ' . implode( ', ', wp_list_pluck( $links, 'url' ) ) . '.' );
		}
		$given = array();
		// Details the visitor already gave in this chat (e.g. for a booking an add-on is making), to fill in on the page.
		$known = '' !== $sid ? (array) apply_filters( 'aiba_booking_known_details', array(), $sid ) : array();
		foreach ( array( 'name', 'email', 'phone', 'notes' ) as $k ) {
			if ( isset( $args[ $k ] ) && '' !== trim( (string) $args[ $k ] ) ) {
				$given[ $k ] = (string) $args[ $k ];
			} elseif ( isset( $known[ $k ] ) ) {
				$given[ $k ] = (string) $known[ $k ];
			}
		}
		list( $url, $filled ) = self::prefill( $pick, $given );
		self::$view           = array(
			'mode'   => 'link',
			'url'    => $url,
			'label'  => $pick['label'],
			'title'  => '' !== $pick['title'] ? $pick['title'] : $pick['label'],
			'filled' => $filled,
		);
		return array(
			'ok'   => true,
			'note' => 'The chat shows a button that opens the ' . $pick['label'] . ' booking page in a new tab' . ( $filled ? ', with their details already filled in' : '' ) . '. Tell the visitor in one short sentence to tap it and pick a time there. You can\'t see or book times on that page yourself.',
		);
	}

	/* ---------- a plain "yes" to the summary, and the visitor's turns ---------- */

	/* ---------- helpers ---------- */

	protected static function norm( $t ) {
		$t = function_exists( 'mb_strtolower' ) ? mb_strtolower( (string) $t, 'UTF-8' ) : strtolower( (string) $t );
		return trim( preg_replace( '/[^\p{L}\p{N}]+/u', ' ', $t ) );
	}

	protected static function clean( $t, $max ) {
		$t = trim( preg_replace( '/\s+/u', ' ', html_entity_decode( wp_strip_all_tags( (string) $t ), ENT_QUOTES, 'UTF-8' ) ) );
		return ( function_exists( 'mb_strlen' ) && mb_strlen( $t ) > $max ) ? rtrim( mb_substr( $t, 0, $max - 1 ) ) . '…' : $t;
	}

	/* ---------- session state ---------- */

	/** The card for this reply (and clears it). */
	public static function take_view() {
		$v          = self::$view;
		self::$view = null;
		return $v;
	}

	/* ---------- REST: the Book button on the summary card ---------- */

}
