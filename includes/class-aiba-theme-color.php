<?php
/**
 * The website's own brand colour, found from its theme, so the chat matches the website without the owner
 * setting anything (Settings → Appearance → Colour → "Match my website").
 *
 * Looked for in this order, the first brand-like colour wins (a real colour, not white, black or grey):
 *  1. the Elementor site kit's global colours (Primary, Accent… or the theme's own, e.g. "Accent 1");
 *  2. the theme's colour palette and button colour (theme.json, block and newer classic themes);
 *  3. the colour settings of popular themes (Astra, GeneratePress, Kadence, Divi, OceanWP, Blocksy, Neve);
 *  4. the theme's Customizer colours ("primary colour", "accent colour"…);
 *  5. the theme's own options panel (Redux and similar panels: Avada, Enfold, Salient, Porto, Woodmart…);
 *  6. the website itself: the home page's "theme-color" and colour variables, then the styles of the theme and
 *     the ones the theme and page builders save in Uploads or print in the page (not those of WordPress or of
 *     other plugins): a colour named primary, brand or accent first, else the colour of the website's buttons,
 *     else the colour of its links.
 * Kept in an option; checked again when the plugin is turned on, the theme is switched or its colours change.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AIBA_Theme_Color {

	const OPTION = 'aiba_theme_color';

	/** Elementor's own starting colours: a kit nobody changed says nothing about the website. */
	const ELEMENTOR_DEFAULTS = array( '#6ec1e4', '#54595f', '#7a7a7a', '#61ce70' );

	/**
	 * Colours that come with WordPress, WooCommerce and CSS libraries rather than from the website's owner
	 * (Bootstrap's blue, the block editor's and the admin's colours, WooCommerce's purple, Swiper's blue).
	 * Only skipped when read from the website's styles: a colour picked in a settings screen is always used.
	 */
	const STYLE_DEFAULTS = array( '#0d6efd', '#007bff', '#337ab7', '#428bca', '#007aff', '#2271b1', '#007cba', '#3858e9', '#0073aa', '#135e96', '#720eec', '#7f54b3', '#96588a', '#a46497', '#0693e3', '#cf2e2e', '#ff6900', '#fcb900', '#7bdcb5', '#00d084', '#8ed1fc', '#9b51e0', '#f78da7' );

	/** Theme options panels kept under a name of their own (most are named after the theme, found by themselves). */
	const PANEL_OPTIONS = array( 'theme_options', 'fusion_options', 'avada_theme_options', 'option_tree', 'the7', 'qode_options_proya', 'mk_options' );

	/** CSS files of libraries a theme bundles (icons, sliders, Bootstrap…): their colours aren't the website's. */
	const VENDOR_CSS = '#(^|/)(vendors?|libs?|node_modules|bootstrap|font-?awesome|fontello|icons?|swiper|owl|slick|magnific|animate|fancybox|select2|flexslider|lightbox|photoswipe|splide|plyr|mediaelement)([./_-]|$)#i';

	/** How much CSS is read, in bytes: per file, and all together. */
	const CSS_FILE_MAX  = 800000;
	const CSS_TOTAL_MAX = 3000000;

	public static function init() {
		add_action( 'after_switch_theme', array( __CLASS__, 'soon' ) );
		add_action( 'customize_save_after', array( __CLASS__, 'soon' ) );
		add_action( 'updated_post_meta', array( __CLASS__, 'kit_changed' ), 10, 3 );
		add_action( 'added_post_meta', array( __CLASS__, 'kit_changed' ), 10, 3 );
		foreach ( array( 'astra-settings', 'generate_settings', 'kadence_global_palette', 'et_divi', 'elementor_active_kit' ) as $o ) {
			add_action( 'update_option_' . $o, array( __CLASS__, 'soon' ) );
		}
		// The theme's own options panel was saved (Redux and similar panels save from the admin).
		if ( is_admin() ) {
			add_action( 'updated_option', array( __CLASS__, 'panel_changed' ) );
			add_action( 'added_option', array( __CLASS__, 'panel_changed' ) );
		}
		add_action( 'aiba_theme_color_refresh', array( __CLASS__, 'refresh' ) );
	}

	/** A change was saved: checked again a few seconds later, once, however many settings were saved. */
	public static function soon() {
		if ( ! wp_next_scheduled( 'aiba_theme_color_refresh' ) ) {
			wp_schedule_single_event( time() + 10, 'aiba_theme_color_refresh' );
		}
	}

	public static function kit_changed( $meta_id, $post_id, $key ) {
		if ( '_elementor_page_settings' === $key && (int) get_option( 'elementor_active_kit' ) === (int) $post_id ) {
			self::soon();
		}
	}

	/** An option was saved in the admin: looked at again when it is the theme's options panel. */
	public static function panel_changed( $name ) {
		$name = strtolower( (string) $name );
		if ( in_array( $name, self::PANEL_OPTIONS, true ) ) {
			self::soon();
			return;
		}
		if ( false !== strpos( $name, 'transient' ) || ! preg_match( '/option|setting|redux|panel/', $name ) ) {
			return;
		}
		foreach ( self::theme_slugs() as $slug ) {
			if ( false !== strpos( $name, $slug ) ) {
				self::soon();
				return;
			}
		}
	}

	/**
	 * What was found: array( 'color' => '#132573', 'source' => 'Elementor global colour "Accent 1"', 'time' => … ).
	 * 'color' is '' when the website has no brand colour to find.
	 */
	public static function get() {
		$d = get_option( self::OPTION );
		if ( ! is_array( $d ) || ! isset( $d['time'] ) ) {
			$d = self::refresh( false ); // the first time without asking the home page, so no page waits for it
			self::soon();
		}
		return $d;
	}

	/** Looks again and keeps the result. `$fetch`: also read the website itself when nothing else had a colour. */
	public static function refresh( $fetch = true ) {
		$found = self::detect( false !== $fetch );
		$d     = array(
			'color'  => $found ? $found[0] : '',
			'source' => $found ? $found[1] : '',
			'time'   => time(),
		);
		update_option( self::OPTION, $d, false );
		return $d;
	}

	/** array( '#hex', 'where it was found' ) or null. */
	public static function detect( $fetch = true ) {
		foreach ( array( 'from_elementor', 'from_theme_json', 'from_theme_options', 'from_theme_mods', 'from_theme_panel' ) as $how ) {
			$c = self::$how();
			if ( $c ) {
				return $c;
			}
		}
		return $fetch ? self::from_website() : null;
	}

	private static function from_elementor() {
		$kit = (int) get_option( 'elementor_active_kit' );
		if ( ! $kit || ! defined( 'ELEMENTOR_VERSION' ) ) {
			return null;
		}
		$ps = get_post_meta( $kit, '_elementor_page_settings', true );
		if ( ! is_array( $ps ) ) {
			return null;
		}
		$sys = isset( $ps['system_colors'] ) && is_array( $ps['system_colors'] ) ? $ps['system_colors'] : array();
		$own = isset( $ps['custom_colors'] ) && is_array( $ps['custom_colors'] ) ? $ps['custom_colors'] : array();
		// Elementor's Primary first, then Accent and Secondary, then the kit's other colours in their order.
		$rank = array( 'primary' => 0, 'accent' => 1, 'secondary' => 2 );
		$list = array();
		foreach ( array_merge( $sys, $own ) as $i => $c ) {
			if ( ! is_array( $c ) || empty( $c['color'] ) ) {
				continue;
			}
			$hex = self::hex( $c['color'] );
			if ( ! $hex || in_array( $hex, self::ELEMENTOR_DEFAULTS, true ) ) {
				continue;
			}
			$id     = isset( $c['_id'] ) ? (string) $c['_id'] : '';
			$title  = isset( $c['title'] ) ? wp_strip_all_tags( (string) $c['title'] ) : $id;
			$list[] = array( $hex, sprintf( /* translators: %s: colour name */ __( 'Elementor global colour "%s"', 'puchkoo-ai' ), $title ), isset( $rank[ $id ] ) ? $rank[ $id ] : 10 + $i );
		}
		usort(
			$list,
			function ( $a, $b ) {
				return $a[2] - $b[2];
			}
		);
		return self::pick( $list );
	}

	private static function from_theme_json() {
		if ( ! function_exists( 'wp_get_global_settings' ) ) {
			return null;
		}
		$pal = wp_get_global_settings( array( 'color', 'palette', 'theme' ) );
		$pal = is_array( $pal ) ? $pal : array();
		$by  = array();
		foreach ( $pal as $p ) {
			if ( isset( $p['slug'], $p['color'] ) ) {
				$by[ (string) $p['slug'] ] = $p;
			}
		}
		$list = array();
		// The colour of the theme's buttons, when it is set in its styles.
		if ( function_exists( 'wp_get_global_styles' ) ) {
			$bg = wp_get_global_styles( array( 'elements', 'button', 'color', 'background' ) );
			if ( is_string( $bg ) ) {
				if ( preg_match( '/(?:var:preset\|color\||--wp--preset--color--)([a-z0-9-]+)/i', $bg, $m ) && isset( $by[ $m[1] ] ) ) {
					$bg = $by[ $m[1] ]['color'];
				}
				$list[] = array( $bg, __( 'the button colour of your theme', 'puchkoo-ai' ) );
			}
		}
		foreach ( array( 'primary', 'accent', 'brand', 'secondary', 'tertiary', 'contrast' ) as $slug ) {
			if ( isset( $by[ $slug ] ) ) {
				$list[] = array( $by[ $slug ]['color'], self::palette_label( $by[ $slug ] ) );
			}
		}
		foreach ( $by as $p ) {
			$list[] = array( $p['color'], self::palette_label( $p ) );
		}
		return self::pick( $list );
	}

	private static function palette_label( $p ) {
		$name = isset( $p['name'] ) ? wp_strip_all_tags( (string) $p['name'] ) : (string) $p['slug'];
		/* translators: %s: colour name */
		return sprintf( __( 'your theme\'s colour "%s"', 'puchkoo-ai' ), $name );
	}

	private static function from_theme_options() {
		$t    = strtolower( (string) get_template() );
		$list = array();
		if ( 'astra' === $t ) {
			$a = get_option( 'astra-settings' );
			if ( is_array( $a ) ) {
				if ( isset( $a['global-color-palette']['palette'][0] ) ) {
					$list[] = array( $a['global-color-palette']['palette'][0], __( 'Astra global colour 1', 'puchkoo-ai' ) );
				}
				if ( ! empty( $a['theme-color'] ) ) {
					$list[] = array( $a['theme-color'], __( 'Astra theme colour', 'puchkoo-ai' ) );
				}
			}
		} elseif ( 'generatepress' === $t ) {
			$g = get_option( 'generate_settings' );
			if ( is_array( $g ) && ! empty( $g['global_colors'] ) && is_array( $g['global_colors'] ) ) {
				foreach ( $g['global_colors'] as $c ) {
					if ( isset( $c['slug'], $c['color'] ) && 0 === strpos( (string) $c['slug'], 'accent' ) ) {
						$list[] = array( $c['color'], __( 'GeneratePress accent colour', 'puchkoo-ai' ) );
					}
				}
			}
		} elseif ( 'kadence' === $t ) {
			$k = json_decode( (string) get_option( 'kadence_global_palette' ), true );
			$p = is_array( $k ) && isset( $k['active'] ) ? $k['active'] : 'palette';
			if ( isset( $k[ $p ][0]['color'] ) ) {
				$list[] = array( $k[ $p ][0]['color'], __( 'Kadence palette colour 1', 'puchkoo-ai' ) );
			}
		} elseif ( 'divi' === $t ) {
			$d = get_option( 'et_divi' );
			if ( is_array( $d ) && ! empty( $d['accent_color'] ) ) {
				$list[] = array( $d['accent_color'], __( 'Divi accent colour', 'puchkoo-ai' ) );
			}
		} elseif ( 'oceanwp' === $t ) {
			$list[] = array( (string) get_theme_mod( 'ocean_primary_color' ), __( 'OceanWP primary colour', 'puchkoo-ai' ) );
		} elseif ( 'blocksy' === $t ) {
			$b = get_theme_mod( 'colorPalette' );
			if ( is_array( $b ) && isset( $b['color1']['color'] ) ) {
				$list[] = array( $b['color1']['color'], __( 'Blocksy colour 1', 'puchkoo-ai' ) );
			}
		} elseif ( 'neve' === $t ) {
			$n = get_theme_mod( 'neve_global_colors' );
			if ( is_array( $n ) && isset( $n['activePalette'], $n['palettes'][ $n['activePalette'] ]['colors']['nv-primary-accent'] ) ) {
				$list[] = array( $n['palettes'][ $n['activePalette'] ]['colors']['nv-primary-accent'], __( 'Neve primary accent', 'puchkoo-ai' ) );
			}
		}
		return self::pick( $list );
	}

	private static function from_theme_mods() {
		$mods = get_theme_mods();
		if ( ! is_array( $mods ) ) {
			return null;
		}
		$list = array();
		foreach ( $mods as $key => $v ) {
			if ( ! is_string( $v ) || ! self::hex( $v ) ) {
				continue;
			}
			$k = strtolower( (string) $key );
			if ( ! preg_match( '/(primary|accent|brand|main|theme|skin|highlight|link|button)[_-]?colou?r|colou?r[_-]?(primary|accent|brand|main|theme|scheme|1)/', $k ) ) {
				continue;
			}
			$rank   = preg_match( '/primary|brand|accent|main|theme|skin/', $k ) ? 0 : 1;
			$list[] = array( $v, __( 'your theme\'s Customizer colours', 'puchkoo-ai' ), $rank );
		}
		usort(
			$list,
			function ( $a, $b ) {
				return $a[2] - $b[2];
			}
		);
		return self::pick( $list );
	}

	/**
	 * The theme's own options panel. Redux and similar panels keep all of a theme's settings in one option, named
	 * after the theme (e.g. "salient_redux", "avia_options_enfold", "xts-woodmart-options") or a known name.
	 * A setting named like primary or brand colour wins, then accent, main or theme colour, then link or button colour.
	 */
	private static function from_theme_panel() {
		global $wpdb;
		$cond = array( 'option_name IN (' . implode( ',', array_fill( 0, count( self::PANEL_OPTIONS ), '%s' ) ) . ')' );
		$args = self::PANEL_OPTIONS;
		foreach ( self::theme_slugs() as $slug ) {
			$cond[] = 'option_name LIKE %s';
			$args[] = '%' . $wpdb->esc_like( $slug ) . '%';
		}
		$args[] = '%' . $wpdb->esc_like( 'transient' ) . '%';
		$args[] = $wpdb->esc_like( 'theme_mods_' ) . '%';
		$args[] = $wpdb->esc_like( 'aiba_' ) . '%';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $cond holds only fixed SQL with %s placeholders; every value goes through prepare().
		$names = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE ( " . implode( ' OR ', $cond ) . ' ) AND option_name NOT LIKE %s AND option_name NOT LIKE %s AND option_name NOT LIKE %s AND LENGTH( option_value ) BETWEEN 10 AND 1000000 ORDER BY option_id LIMIT 25', $args ) );
		$list  = array();
		foreach ( (array) $names as $name ) {
			// One at a time: some panels are large.
			$raw = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $name ) ); // phpcs:ignore WordPress.DB
			$v   = maybe_unserialize( $raw );
			if ( is_string( $v ) && '' !== $v && ( '{' === $v[0] || '[' === $v[0] ) ) {
				$json = json_decode( $v, true );
				$v    = is_array( $json ) ? $json : $v;
			}
			self::panel_colours( $v, $list, 0 );
			unset( $raw, $v );
		}
		usort(
			$list,
			function ( $a, $b ) {
				return $a[2] === $b[2] ? $a[3] - $b[3] : $a[2] - $b[2];
			}
		);
		return self::pick( $list );
	}

	/** Collects the colour settings of a panel: array( colour, where, rank, order ). */
	private static function panel_colours( $value, array &$list, $depth ) {
		if ( $depth > 5 || count( $list ) >= 100 ) {
			return;
		}
		if ( is_object( $value ) ) {
			$value = get_object_vars( $value );
		}
		if ( ! is_array( $value ) ) {
			return;
		}
		foreach ( $value as $key => $v ) {
			$rank = is_string( $key ) ? self::key_rank( $key ) : null;
			if ( null !== $rank ) {
				$c = self::value_colour( $v );
				if ( $c ) {
					/* translators: %s: the name of the theme's setting, e.g. "primary_color" */
					$list[] = array( $c, sprintf( __( 'your theme\'s settings ("%s")', 'puchkoo-ai' ), $key ), $rank, count( $list ) );
					continue;
				}
			}
			if ( is_array( $v ) || is_object( $v ) ) {
				self::panel_colours( $v, $list, $depth + 1 );
			}
		}
	}

	/** 0 for a primary or brand colour setting, 1 for accent/main/theme, 2 for link/button, null for anything else. */
	private static function key_rank( $key ) {
		$k = strtolower( $key );
		if ( strlen( $k ) > 60 || ! preg_match( '/colou?r|^(primary|accent|brand|main|skin)$/', $k ) ) {
			return null;
		}
		if ( preg_match( '/hover|active|focus|visited|text|font|head|title|bg|background|border|shadow|overlay|light|dark|secondary|opacity|alpha|gradient|footer|topbar|mobile/', $k ) ) {
			return null;
		}
		if ( preg_match( '/primary|brand/', $k ) ) {
			return 0;
		}
		if ( preg_match( '/accent|main|theme|skin|base|site/', $k ) ) {
			return 1;
		}
		return preg_match( '/link|button|btn|cta/', $k ) ? 2 : null;
	}

	/** A colour setting's value: '#hex', 'rgba(…)' or a panel's array( 'color' => …, 'alpha' => … ). */
	private static function value_colour( $v ) {
		if ( is_string( $v ) ) {
			return self::hex( $v );
		}
		if ( is_array( $v ) ) {
			foreach ( array( 'color', 'rgba', 'regular', 'value', 'hex' ) as $k ) {
				if ( isset( $v[ $k ] ) && is_string( $v[ $k ] ) && self::hex( $v[ $k ] ) ) {
					return self::hex( $v[ $k ] );
				}
			}
		}
		return '';
	}

	/** The theme's folder names, as option names use them (e.g. "astra", "hello-elementor" and "hello_elementor"). */
	private static function theme_slugs() {
		$out = array();
		foreach ( array( get_template(), get_stylesheet() ) as $s ) {
			$s = strtolower( preg_replace( '/[-_]?child$/i', '', (string) $s ) );
			if ( strlen( $s ) >= 3 ) {
				$out[] = $s;
				$out[] = str_replace( '-', '_', $s );
				$out[] = str_replace( '_', '-', $s );
			}
		}
		return array_values( array_unique( $out ) );
	}

	/** The website itself: the home page's own colour, else the styles of the theme (see the top of this file). */
	private static function from_website() {
		$html = self::home_html();
		$c    = '' !== $html ? self::from_home_page( $html ) : null;
		return $c ? $c : self::from_css( self::site_css( $html ) );
	}

	/** The home page as a visitor gets it, or '' (the website may be private, in maintenance or unreachable). */
	private static function home_html() {
		$res = wp_remote_get(
			home_url( '/' ),
			array(
				'timeout'     => 6,
				'redirection' => 3,
				'user-agent'  => 'Puchkoo AI (colour check)',
				// The website asks itself, like WordPress's own loopback checks.
				'sslverify'   => apply_filters( 'https_local_ssl_verify', false ), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
			)
		);
		if ( is_wp_error( $res ) || 200 !== (int) wp_remote_retrieve_response_code( $res ) ) {
			return '';
		}
		return substr( (string) wp_remote_retrieve_body( $res ), 0, 800000 );
	}

	private static function from_home_page( $html ) {
		$list = array();
		if ( preg_match( '/<meta[^>]+name=["\']theme-color["\'][^>]*content=["\']([^"\']+)/i', $html, $m )
			|| preg_match( '/<meta[^>]+content=["\']([^"\']+)["\'][^>]*name=["\']theme-color/i', $html, $m ) ) {
			$list[] = array( $m[1], __( 'your home page\'s theme colour', 'puchkoo-ai' ) );
		}
		$vars = array( '--e-global-color-primary', '--e-global-color-accent', '--wp--preset--color--primary', '--wp--preset--color--accent', '--ast-global-color-0', '--global-palette1', '--color-primary', '--primary-color', '--theme-color', '--brand-color', '--accent-color', '--primary', '--accent' );
		foreach ( $vars as $var ) {
			if ( preg_match( '/' . preg_quote( $var, '/' ) . '\s*:\s*(#[0-9a-f]{3,8})\b/i', $html, $m ) ) {
				$list[] = array( $m[1], __( 'the colours on your home page', 'puchkoo-ai' ) );
			}
		}
		return self::pick( $list );
	}

	/**
	 * The CSS the website's look comes from, in the order the browser reads it, as array( array( css, weight ) ).
	 * The theme's own files weigh 1. The CSS that the theme and page builders make from the owner's settings (saved
	 * in Uploads or printed in the page) weighs 2, so a colour the owner picked wins over the theme's demo colour.
	 * WordPress's, WooCommerce's and other plugins' CSS is left out: its colours aren't the website's.
	 */
	private static function site_css( $html ) {
		$roots = array();
		$up    = wp_upload_dir( null, false );
		foreach ( array( array( $up['basedir'], 2 ), array( get_stylesheet_directory(), 1 ), array( get_template_directory(), 1 ) ) as $r ) {
			$real = $r[0] ? realpath( $r[0] ) : false;
			if ( $real && ! isset( $roots[ trailingslashit( wp_normalize_path( $real ) ) ] ) ) {
				$roots[ trailingslashit( wp_normalize_path( $real ) ) ] = $r[1];
			}
		}
		$out   = array();
		$seen  = array();
		$total = 0;
		// The theme's main stylesheet, even when the home page couldn't be read: the parent's, then the child's.
		foreach ( array_unique( array( get_template_directory(), get_stylesheet_directory() ) ) as $dir ) {
			self::read_css( realpath( $dir . '/style.css' ), $roots, $out, $seen, $total );
		}
		if ( '' === $html || ! preg_match_all( '/<link\b[^>]*>|<style\b([^>]*)>(.*?)<\/style>/is', $html, $tags, PREG_SET_ORDER ) ) {
			return $out;
		}
		foreach ( $tags as $t ) {
			if ( 0 === stripos( $t[0], '<link' ) ) {
				if ( preg_match( '/\brel=["\']?stylesheet/i', $t[0] ) && preg_match( '/\bhref=["\']([^"\']+)/i', $t[0], $h ) ) {
					self::read_css( self::local_css( html_entity_decode( $h[1], ENT_QUOTES ) ), $roots, $out, $seen, $total );
				}
				continue;
			}
			// Styles printed in the page: the theme's and page builders', not WordPress's, WooCommerce's or this plugin's.
			$id = preg_match( '/\bid=["\']([^"\']+)/i', $t[1], $m ) ? strtolower( $m[1] ) : '';
			if ( ( $id && preg_match( '/^(global-styles|wp-|classic-theme|core-block|woocommerce|wc-|admin-bar|aiba|dashicons)|block-library/', $id ) ) || $total >= self::CSS_TOTAL_MAX ) {
				continue;
			}
			$out[]  = array( $t[2], 2 );
			$total += strlen( $t[2] );
		}
		return $out;
	}

	/**
	 * The file on this server behind a stylesheet URL of this website, or ''. Only the places whose CSS is read are
	 * mapped (Uploads, the child theme and the parent theme), with WordPress's own URL and path for each, so custom
	 * uploads or theme locations work too.
	 */
	private static function local_css( $url ) {
		$url = trim( (string) $url );
		if ( 0 === strpos( $url, '//' ) ) {
			$url = 'https:' . $url;
		} elseif ( 0 === strpos( $url, '/' ) ) {
			$home = wp_parse_url( home_url() );
			$url  = 'https://' . ( isset( $home['host'] ) ? $home['host'] : '' ) . ( isset( $home['port'] ) ? ':' . $home['port'] : '' ) . $url;
		}
		$url = preg_replace( '/[?#].*$/', '', $url );
		if ( '.css' !== strtolower( substr( $url, -4 ) ) ) {
			return '';
		}
		$bare = preg_replace( '#^https?://(www\.)?#i', '', $url );
		$up   = wp_upload_dir( null, false );
		$maps = array(
			array( get_stylesheet_directory_uri(), get_stylesheet_directory() ),
			array( get_template_directory_uri(), get_template_directory() ),
			array( isset( $up['baseurl'] ) ? $up['baseurl'] : '', isset( $up['basedir'] ) ? $up['basedir'] : '' ),
		);
		foreach ( $maps as $map ) {
			if ( '' === (string) $map[0] || '' === (string) $map[1] ) {
				continue;
			}
			$base = untrailingslashit( preg_replace( '#^https?://(www\.)?#i', '', $map[0] ) );
			if ( '' !== $base && 0 === stripos( $bare, $base . '/' ) ) {
				$path = realpath( untrailingslashit( $map[1] ) . '/' . ltrim( substr( $bare, strlen( $base ) ), '/' ) );
				return $path ? $path : '';
			}
		}
		return '';
	}

	/** Adds a CSS file of the theme or of Uploads (not of a library the theme bundles) to $out. */
	private static function read_css( $path, array $roots, array &$out, array &$seen, &$total ) {
		// At most 20 files are read; other plugins' files and libraries don't count towards that.
		if ( ! $path || isset( $seen[ $path ] ) || count( $seen ) >= 20 || $total >= self::CSS_TOTAL_MAX || ! is_file( $path ) ) {
			return;
		}
		$norm = wp_normalize_path( $path );
		foreach ( $roots as $root => $weight ) {
			if ( 0 !== strpos( $norm, $root ) ) {
				continue;
			}
			if ( preg_match( self::VENDOR_CSS, substr( $norm, strlen( $root ) ) ) ) {
				return;
			}
			$seen[ $path ] = true;
			$css           = @file_get_contents( $path, false, null, 0, self::CSS_FILE_MAX ); // phpcs:ignore WordPress.WP.AlternativeFunctions, WordPress.PHP.NoSilencedErrors
			if ( is_string( $css ) && '' !== $css ) {
				$out[]  = array( $css, $weight );
				$total += strlen( $css );
			}
			return;
		}
	}

	/**
	 * The brand colour in the website's CSS (see site_css()), as array( '#hex', 'where' ) or null:
	 *  1. a colour variable named primary, brand or accent (e.g. --primary-color, --e-global-color-accent);
	 *  2. else the colour used most for the website's buttons;
	 *  3. else the colour used most for its links.
	 */
	private static function from_css( array $chunks ) {
		$vars    = array(); // '--name' => array( value, weight, order ): what the browser ends up with.
		$buttons = array();
		$links   = array();
		$order   = 0;
		foreach ( $chunks as $chunk ) {
			$css = preg_replace( array( '#/\*.*?\*/#s', '/@(?:import|charset|namespace|layer)\b[^;{]*;/i' ), '', (string) $chunk[0] );
			if ( ! preg_match_all( '/([^{}]+)\{([^{}]*)\}/', (string) $css, $rules, PREG_SET_ORDER ) ) {
				continue;
			}
			foreach ( $rules as $r ) {
				++$order;
				$root   = null;
				$button = null;
				$link   = null;
				foreach ( explode( ';', $r[2] ) as $decl ) {
					$p = strpos( $decl, ':' );
					if ( false === $p ) {
						continue;
					}
					$prop = strtolower( trim( substr( $decl, 0, $p ) ) );
					$val  = trim( substr( $decl, $p + 1 ) );
					if ( 0 === strpos( $prop, '--' ) ) {
						$root = null === $root ? self::is_root( $r[1] ) : $root;
						if ( $root && ( ! isset( $vars[ $prop ] ) || $chunk[1] >= $vars[ $prop ][1] ) ) {
							$vars[ $prop ] = array( $val, $chunk[1], $order );
						}
					} elseif ( 'background-color' === $prop || 'background' === $prop ) {
						$button = null === $button ? self::is_button( $r[1] ) : $button;
						if ( $button ) {
							$buttons[] = array( $val, $chunk[1], $order );
						}
					} elseif ( 'color' === $prop ) {
						$link = null === $link ? self::is_link( $r[1] ) : $link;
						if ( $link ) {
							$links[] = array( $val, $chunk[1], $order );
						}
					}
				}
			}
		}
		$values = array();
		foreach ( $vars as $name => $v ) {
			$values[ $name ] = $v[0];
		}
		$named = array();
		foreach ( $vars as $name => $v ) {
			$rank = self::var_rank( $name );
			$hex  = null === $rank ? '' : self::css_colour( self::resolve( $v[0], $values ) );
			if ( $hex && self::is_site_colour( $hex ) ) {
				// accent_1 before accent_2: the number at the end of the name, then where it was set.
				$num     = preg_match( '/(\d+)$/', $name, $m ) ? (int) $m[1] : 0;
				$named[] = array( $hex, $name, $rank, $v[1], $num, $v[2] );
			}
		}
		if ( $named ) {
			usort(
				$named,
				function ( $a, $b ) {
					// Name first (primary, brand, accent…), then the owner's CSS before the theme's, then the number, then the order.
					foreach ( array( 2 => 1, 3 => -1, 4 => 1, 5 => 1 ) as $i => $dir ) {
						if ( $a[ $i ] !== $b[ $i ] ) {
							return $dir * ( $a[ $i ] < $b[ $i ] ? -1 : 1 );
						}
					}
					return 0;
				}
			);
			/* translators: %s: a CSS colour variable, e.g. "--primary-color" */
			return array( $named[0][0], sprintf( __( 'your website\'s styles (%s)', 'puchkoo-ai' ), $named[0][1] ) );
		}
		$best = self::most_used( $buttons, $values );
		if ( $best ) {
			return array( $best, __( 'the colour of your website\'s buttons', 'puchkoo-ai' ) );
		}
		$best = self::most_used( $links, $values );
		return $best ? array( $best, __( 'the colour of your website\'s links', 'puchkoo-ai' ) ) : null;
	}

	/** A rule for the whole page (:root, html, body, an Elementor kit): where websites set their colour variables. */
	private static function is_root( $selectors ) {
		foreach ( explode( ',', strtolower( $selectors ) ) as $s ) {
			if ( ! preg_match( '/^\s*(:root|html|body|:host|\*|\.elementor-kit-\d+)\s*$/', $s ) ) {
				return false;
			}
		}
		return true;
	}

	/** A rule for the website's main buttons (not their hover, outline or secondary look). */
	private static function is_button( $selectors ) {
		foreach ( explode( ',', strtolower( $selectors ) ) as $s ) {
			$s = trim( $s );
			if ( '' === $s || preg_match( '/:(hover|focus|active|disabled|visited)|disabled|outline|secondary|ghost|border|close|toggle|search/', $s ) ) {
				continue;
			}
			if ( preg_match( '/(^|[\s>+~.#\]])(button|button-primary|btn|btn-primary|wp-block-button__link|wp-element-button|elementor-button|more-link|read-more)(?![\w-])|input\[type=["\']?(submit|button)/', $s ) ) {
				return true;
			}
		}
		return false;
	}

	/** A rule for the website's links (a, body a, .entry-content a…), not their hover look. */
	private static function is_link( $selectors ) {
		foreach ( explode( ',', strtolower( $selectors ) ) as $s ) {
			$s = preg_replace( '/\s+/', ' ', trim( $s ) );
			if ( preg_match( '/^(?:(?:html|body|\.elementor-kit-\d+|\.entry-content|\.site-content|\.content|\.page-content|article|main|#content|#main|p) )?a(?::link|:visited)?$/', $s ) ) {
				return true;
			}
		}
		return false;
	}

	/** 0 for a colour variable named primary, 1 brand, 2 accent, 3 main/theme/skin/site, null for others. */
	private static function var_rank( $name ) {
		$n = strtolower( substr( (string) $name, 2 ) );
		if ( preg_match( '/^(wp--preset|wp-admin|wc-|woocommerce|swiper|bs-(?!primary))/', $n ) ) {
			return null;
		}
		if ( preg_match( '/text|fg|font|heading|bg|background|light|dark|hover|active|focus|contrast|border|shadow|rgb|hsl|alpha|opacity|muted|soft|pale|tint|shade|transparent|gradient|secondary|alt\b/', $n ) ) {
			return null;
		}
		if ( false !== strpos( $n, 'primary' ) ) {
			return 0;
		}
		if ( false !== strpos( $n, 'brand' ) ) {
			return 1;
		}
		if ( false !== strpos( $n, 'accent' ) ) {
			return 2;
		}
		return preg_match( '/(^|[-_])(main|theme|skin|site)([-_]colou?r)?$|colou?r[-_](main|theme|skin|site)$/', $n ) ? 3 : null;
	}

	/** A CSS value with its var(--…) replaced by what the variable holds (or by the fallback it gives). */
	private static function resolve( $value, array $vars, $depth = 0 ) {
		$value = trim( str_ireplace( '!important', '', (string) $value ) );
		if ( $depth < 5 && preg_match( '/var\(\s*(--[\w-]+)\s*(?:,\s*([^)]*))?\)/i', $value, $m ) ) {
			$name = strtolower( $m[1] );
			if ( isset( $vars[ $name ] ) ) {
				return self::resolve( $vars[ $name ], $vars, $depth + 1 );
			}
			return isset( $m[2] ) ? self::resolve( $m[2], $vars, $depth + 1 ) : '';
		}
		return $value;
	}

	/** The first colour in a CSS value as '#hex', or '' (none, or too see-through: an overlay or a shadow). */
	private static function css_colour( $value ) {
		if ( ! preg_match( '/#[0-9a-f]{3,8}\b|rgba?\([^)]*\)/i', (string) $value, $m ) ) {
			return '';
		}
		return self::alpha( $m[0] ) >= 0.6 ? self::hex( $m[0] ) : '';
	}

	/** How solid a colour is, from 0 (see-through) to 1. */
	private static function alpha( $c ) {
		$c = strtolower( trim( (string) $c ) );
		if ( preg_match( '/^#[0-9a-f]{6}([0-9a-f]{2})$/', $c, $m ) ) {
			return hexdec( $m[1] ) / 255;
		}
		if ( preg_match( '/^#[0-9a-f]{3}([0-9a-f])$/', $c, $m ) ) {
			return hexdec( $m[1] . $m[1] ) / 255;
		}
		if ( preg_match( '/^rgba?\(\s*[\d.]+%?[\s,]+[\d.]+%?[\s,]+[\d.]+%?\s*[,\/]\s*([\d.]+)(%?)\s*\)$/', $c, $m ) ) {
			return '%' === $m[2] ? (float) $m[1] / 100 : (float) $m[1];
		}
		return 1.0;
	}

	/** The brand colour used most often in a list of array( CSS value, weight, order ), or ''. Ties: the later one. */
	private static function most_used( array $found, array $vars ) {
		$score = array();
		$last  = array();
		foreach ( $found as $f ) {
			$hex = self::css_colour( self::resolve( $f[0], $vars ) );
			if ( $hex && self::is_site_colour( $hex ) ) {
				$score[ $hex ] = ( isset( $score[ $hex ] ) ? $score[ $hex ] : 0 ) + $f[1];
				$last[ $hex ]  = $f[2];
			}
		}
		$best = '';
		foreach ( $score as $hex => $n ) {
			if ( '' === $best || $n > $score[ $best ] || ( $n === $score[ $best ] && $last[ $hex ] > $last[ $best ] ) ) {
				$best = (string) $hex;
			}
		}
		return $best;
	}

	/** A brand-like colour that isn't one of the colours WordPress, plugins and CSS libraries come with. */
	private static function is_site_colour( $hex ) {
		return self::is_brand( $hex ) && ! in_array( $hex, self::STYLE_DEFAULTS, true ) && ! in_array( $hex, self::ELEMENTOR_DEFAULTS, true );
	}

	/** The first brand-like colour of a list of array( colour, where ), as array( '#hex', 'where' ), or null. */
	private static function pick( array $list ) {
		foreach ( $list as $c ) {
			$hex = self::hex( $c[0] );
			if ( $hex && self::is_brand( $hex ) ) {
				return array( $hex, $c[1] );
			}
		}
		return null;
	}

	/** '#AbC' / '#aabbcc' / '#aabbccdd' / 'rgb(…)' / 'rgba(…)' → '#aabbcc', anything else → ''. */
	public static function hex( $c ) {
		$c = strtolower( trim( (string) $c ) );
		if ( preg_match( '/^#([0-9a-f])([0-9a-f])([0-9a-f])[0-9a-f]?$/', $c, $m ) ) {
			return '#' . $m[1] . $m[1] . $m[2] . $m[2] . $m[3] . $m[3];
		}
		if ( preg_match( '/^#([0-9a-f]{6})(?:[0-9a-f]{2})?$/', $c, $m ) ) {
			return '#' . $m[1];
		}
		if ( preg_match( '/^rgba?\(\s*([\d.]+)(%?)[\s,]+([\d.]+)(%?)[\s,]+([\d.]+)(%?)\s*(?:[,\/][^)]*)?\)$/', $c, $m ) ) {
			$hex = '#';
			foreach ( array( 1, 3, 5 ) as $i ) {
				$n    = '%' === $m[ $i + 1 ] ? (float) $m[ $i ] * 2.55 : (float) $m[ $i ];
				$hex .= sprintf( '%02x', max( 0, min( 255, (int) round( $n ) ) ) );
			}
			return $hex;
		}
		return '';
	}

	/** A real colour that a chat can be made of: not white, black or grey, not too pale. */
	public static function is_brand( $hex ) {
		$hex = self::hex( $hex );
		if ( ! $hex ) {
			return false;
		}
		$r   = hexdec( substr( $hex, 1, 2 ) ) / 255;
		$g   = hexdec( substr( $hex, 3, 2 ) ) / 255;
		$b   = hexdec( substr( $hex, 5, 2 ) ) / 255;
		$max = max( $r, $g, $b );
		$min = min( $r, $g, $b );
		$l   = ( $max + $min ) / 2;
		$d   = $max - $min;
		$s   = ( 0.0 === (float) $d ) ? 0 : $d / ( 1 - abs( 2 * $l - 1 ) );
		return $s >= 0.25 && $l >= 0.12 && $l <= 0.78;
	}
}
