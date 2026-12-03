<?php
/**
 * What the assistant knows about the business without anyone typing it in: the name, the type of business, phone
 * numbers, email, address, opening hours, social links, the website's menu and its key pages (contact, booking,
 * about, services, prices…). Found on the website itself: header and footer templates, contact pages, widgets,
 * the theme's settings, SEO plugins and WooCommerce. It is part of the website knowledge (AIBA_Knowledge), so it is
 * found again by itself whenever the website changes.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AIBA_Profile {

	/** @var array|null */
	private static $cache = null;

	/** The profile found on the website (built together with the website knowledge, so once per change). */
	public static function get() {
		if ( null === self::$cache ) {
			$data        = AIBA_Knowledge::get_data();
			self::$cache = ( is_array( $data ) && isset( $data['profile'] ) && is_array( $data['profile'] ) ) ? $data['profile'] : self::detect();
		}
		return self::$cache;
	}

	public static function reset() {
		self::$cache = null;
	}

	/** The type of business: the owner's choice, or the one found on the website when the setting is Automatic. */
	public static function type() {
		$set = (string) AIBA_Settings::get( 'business_type' );
		if ( '' !== $set && 'auto' !== $set ) {
			return $set;
		}
		$p = self::get();
		return ! empty( $p['type'] ) ? (string) $p['type'] : 'general';
	}

	/** Label of the business type, e.g. "Doctor / surgeon / medical clinic". */
	public static function type_label( $type = null ) {
		$types = AIBA_Settings::business_types();
		$type  = null === $type ? self::type() : $type;
		return isset( $types[ $type ] ) ? $types[ $type ] : $types['general'];
	}

	/**
	 * True when the website is mainly an online shop, so popular products, shop buttons and shop words make sense.
	 * A clinic or a salon that also sells a few products is not a shop: its products can still be searched.
	 */
	public static function sells_online() {
		if ( ! AIBA_Knowledge::has_woocommerce() ) {
			return false;
		}
		return self::sells_online_for( self::get() );
	}

	/** sells_online() for a profile that was just found (while the knowledge is being built). */
	public static function sells_online_for( array $p ) {
		if ( ! AIBA_Knowledge::has_woocommerce() ) {
			return false;
		}
		$set  = (string) AIBA_Settings::get( 'business_type' );
		$type = ( '' !== $set && 'auto' !== $set ) ? $set : ( ! empty( $p['type'] ) ? $p['type'] : 'general' );
		if ( empty( $p['products'] ) && 'ecommerce' !== $type ) {
			$shop = false;
		} elseif ( 'ecommerce' === $type || ! empty( $p['shop_first'] ) || (int) $p['products'] >= 20 ) {
			$shop = true;
		} else {
			// A few products on a website that is clearly about something else (a clinic, a salon…) is not a shop.
			$shop = in_array( $type, array( 'general', 'other' ), true );
		}
		return (bool) apply_filters( 'aiba_sells_online', $shop, $p );
	}

	/** The business name: the site title, or the name set in an SEO plugin when the title looks like a placeholder. */
	public static function name() {
		$p = self::get();
		return ! empty( $p['name'] ) ? (string) $p['name'] : html_entity_decode( get_bloginfo( 'name' ), ENT_QUOTES, 'UTF-8' );
	}

	/* ------------------------------------------------------------------ */
	/* Finding it                                                          */
	/* ------------------------------------------------------------------ */

	public static function detect() {
		$title   = trim( html_entity_decode( get_bloginfo( 'name' ), ENT_QUOTES, 'UTF-8' ) );
		$tagline = trim( html_entity_decode( get_bloginfo( 'description' ), ENT_QUOTES, 'UTF-8' ) );
		$seo     = self::seo_details();
		$name    = $title;
		if ( ( '' === $name || self::placeholder_title( $name ) ) && ! empty( $seo['name'] ) ) {
			$name = $seo['name'];
		}

		$profile = array(
			'name'       => $name,
			'site_title' => $title,
			'tagline'    => self::placeholder_tagline( $tagline ) ? '' : $tagline,
			'phones'     => array(),
			'whatsapp'   => '',
			'emails'     => array(),
			'address'    => '',
			'hours'      => array(),
			'map'        => '',
			'social'     => array(),
			'pages'      => array(),
			'menu'       => array(),
			'type'       => 'general',
			'type_score' => array(),
			'products'   => 0,
			'shop_first' => false,
			'built'      => time(),
		);

		try {
			$sources = self::sources();
			$found   = self::scan( $sources );

			// Structured details (SEO plugins, WooCommerce store address) come first: the owner typed them in on purpose.
			$profile['phones']   = self::merge_phones( isset( $seo['phones'] ) ? $seo['phones'] : array(), $found['phones'] );
			$profile['emails']   = array_slice( array_values( array_unique( array_merge( isset( $seo['emails'] ) ? $seo['emails'] : array(), $found['emails'] ) ) ), 0, 3 );
			$profile['address']  = ! empty( $seo['address'] ) ? $seo['address'] : ( '' !== self::store_address() ? self::store_address() : $found['address'] );
			$profile['hours']    = ! empty( $seo['hours'] ) ? $seo['hours'] : $found['hours'];
			$profile['whatsapp'] = $found['whatsapp'];
			$profile['map']      = $found['map'];
			$profile['social']   = $found['social'];
			$profile['menu']     = self::main_menu();
			$profile['pages']    = self::key_pages();

			if ( AIBA_Knowledge::has_woocommerce() ) {
				$c                   = wp_count_posts( 'product' );
				$profile['products'] = isset( $c->publish ) ? (int) $c->publish : 0;
				$shop                = function_exists( 'wc_get_page_id' ) ? (int) wc_get_page_id( 'shop' ) : 0;
				$front               = 'page' === get_option( 'show_on_front' ) ? (int) get_option( 'page_on_front' ) : 0;
				$profile['shop_first'] = $profile['products'] > 0 && ( ( $shop > 0 && $shop === $front ) || 'posts' === get_option( 'show_on_front' ) && $profile['products'] >= 20 );
			}

			list( $type, $scores )  = self::guess_type( $profile, $sources );
			$profile['type']       = $type;
			$profile['type_score'] = $scores;
			if ( 'ecommerce' === $type ) {
				$profile['shop_first'] = true;
			}
		} catch ( \Throwable $e ) {
			$profile['error'] = $e->getMessage();
		}

		return apply_filters( 'aiba_profile', $profile );
	}

	/** "Shopping", "My WordPress Website", "Site Title"… say nothing about the business. */
	private static function placeholder_title( $t ) {
		return (bool) preg_match( '/^(my (wordpress )?(site|website|blog)|wordpress|site title|just another wordpress site|test( site)?|demo|staging|untitled)$/i', trim( $t ) );
	}

	private static function placeholder_tagline( $t ) {
		return '' === trim( $t ) || (bool) preg_match( '/^just another wordpress site$/i', trim( $t ) );
	}

	/**
	 * Where contact details usually are, most reliable first. Each source: array( 'kind', 'title', 'texts' => pieces of
	 * text in reading order, 'links' => URLs, tel: and mailto: links ).
	 */
	private static function sources() {
		global $wpdb;
		$out  = array();
		$seen = array();

		// 1. Header and footer templates: Elementor (Pro theme builder, UAE), block themes' template parts.
		$tpl_ids = $wpdb->get_col( "SELECT p.ID FROM {$wpdb->posts} p JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = '_elementor_template_type' WHERE p.post_type = 'elementor_library' AND p.post_status = 'publish' AND m.meta_value IN ('header','footer') ORDER BY p.post_modified_gmt DESC LIMIT 12" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$named   = $wpdb->get_col( "SELECT ID FROM {$wpdb->posts} WHERE post_type IN ('elementor_library','elementor-hf') AND post_status = 'publish' AND post_title REGEXP '(header|footer|top ?bar|topbar|contact)' ORDER BY post_modified_gmt DESC LIMIT 12" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		foreach ( array_merge( (array) $tpl_ids, (array) $named ) as $id ) {
			self::add_post_source( $out, $seen, (int) $id, 'template' );
		}
		if ( post_type_exists( 'wp_template_part' ) ) {
			foreach ( get_posts( array( 'post_type' => 'wp_template_part', 'post_status' => 'publish', 'posts_per_page' => 10, 'suppress_filters' => false ) ) as $p ) {
				if ( preg_match( '/header|footer/i', $p->post_name . ' ' . $p->post_title ) ) {
					self::add_post_source( $out, $seen, $p->ID, 'template' );
				}
			}
		}

		// 2. Contact pages.
		foreach ( self::pages_matching( '/contact|location|find[\s\-]?us|reach[\s\-]?us|visit[\s\-]?us|get[\s\-]?in[\s\-]?touch|address|directions/i', 4 ) as $p ) {
			self::add_post_source( $out, $seen, $p->ID, 'contact' );
		}

		// 3. Widgets in the theme's sidebars and footer areas.
		$widgets = self::widget_html();
		if ( '' !== $widgets ) {
			$out[] = self::html_source( $widgets, 'widgets', 'Widgets' );
		}

		// 4. Theme settings (many themes keep the phone, email and address in the Customizer).
		$mods = get_theme_mods();
		if ( is_array( $mods ) ) {
			$texts = array();
			array_walk_recursive(
				$mods,
				function ( $v, $k ) use ( &$texts ) {
					if ( is_string( $v ) && '' !== trim( $v ) && strlen( $v ) < 2000 && ! is_numeric( $v ) && ! preg_match( '/css|color|font|_id$|image|logo/i', (string) $k ) ) {
						$texts[] = $v;
					}
				}
			);
			if ( $texts ) {
				$out[] = self::html_source( implode( "\n", $texts ), 'theme', 'Theme settings' );
			}
		}

		// 5. The front page.
		$front = 'page' === get_option( 'show_on_front' ) ? (int) get_option( 'page_on_front' ) : 0;
		if ( $front ) {
			self::add_post_source( $out, $seen, $front, 'front' );
		}
		// 6. About pages (the story, sometimes the address).
		foreach ( self::pages_matching( '/about|our[\s\-]?(story|practice|clinic|team|company)|who[\s\-]?we[\s\-]?are/i', 2 ) as $p ) {
			self::add_post_source( $out, $seen, $p->ID, 'about' );
		}
		return $out;
	}

	private static function pages_matching( $re, $max ) {
		$out = array();
		foreach ( get_pages( array( 'post_status' => 'publish', 'number' => 300 ) ) as $p ) {
			if ( preg_match( $re, $p->post_name . ' ' . $p->post_title ) && ! post_password_required( $p ) ) {
				$out[] = $p;
				if ( count( $out ) >= $max ) {
					break;
				}
			}
		}
		return $out;
	}

	/** A post as a source: its Elementor data (all text and links), or its HTML content. */
	private static function add_post_source( array &$out, array &$seen, $id, $kind ) {
		if ( ! $id || isset( $seen[ $id ] ) ) {
			return;
		}
		$seen[ $id ] = true;
		$post        = get_post( $id );
		if ( ! $post ) {
			return;
		}
		$json = get_post_meta( $id, '_elementor_data', true );
		$data = ( is_string( $json ) && '' !== $json ) ? json_decode( $json, true ) : null;
		if ( is_array( $data ) ) {
			$texts = array();
			$links = array();
			$addr  = array();
			self::walk( $data, $texts, $links, $addr );
			$out[] = array(
				'kind'    => $kind,
				'title'   => $post->post_title,
				'texts'   => $texts,
				'links'   => $links,
				'address' => $addr,
			);
			return;
		}
		$out[] = self::html_source( (string) $post->post_content, $kind, $post->post_title );
	}

	/** Every text and link in Elementor data, in reading order. Map widgets' addresses are kept apart. */
	private static function walk( $nodes, array &$texts, array &$links, array &$addr ) {
		if ( ! is_array( $nodes ) ) {
			return;
		}
		if ( isset( $nodes['widgetType'], $nodes['settings']['address'] ) && 'google_maps' === $nodes['widgetType'] && is_string( $nodes['settings']['address'] ) ) {
			$addr[] = trim( $nodes['settings']['address'] );
		}
		foreach ( $nodes as $key => $value ) {
			if ( is_array( $value ) ) {
				self::walk( $value, $texts, $links, $addr );
			} elseif ( is_string( $value ) && '' !== trim( $value ) ) {
				$v = trim( $value );
				if ( preg_match( '#^(tel:|mailto:|https?://|//)#i', $v ) ) {
					$links[] = $v;
				} elseif ( is_string( $key ) && preg_match( '/^(title|editor|text|description|content|heading|sub_heading|caption|address|html|title_text|description_text|item_description|tab_content|text_content|link_text|button_text|footer_additional_info|inner_text|before_text|after_text|highlighted_text|label|subtitle|header|prefix|suffix)$/', $key ) && preg_match( '/[\p{L}\p{N}]/u', $v ) ) {
					if ( false !== strpos( $v, '<' ) ) {
						if ( preg_match_all( '#href=["\']([^"\']+)["\']#i', $v, $m ) ) {
							foreach ( $m[1] as $u ) {
								$links[] = html_entity_decode( $u, ENT_QUOTES, 'UTF-8' );
							}
						}
						foreach ( preg_split( '/\n+/', AIBA_Knowledge::clean( $v ) ) as $line ) {
							if ( '' !== trim( $line ) ) {
								$texts[] = trim( $line );
							}
						}
					} else {
						$texts[] = html_entity_decode( $v, ENT_QUOTES, 'UTF-8' );
					}
				}
			}
		}
	}

	private static function html_source( $html, $kind, $title ) {
		$links = array();
		if ( preg_match_all( '#href=["\']([^"\']+)["\']#i', (string) $html, $m ) ) {
			foreach ( $m[1] as $u ) {
				$links[] = html_entity_decode( $u, ENT_QUOTES, 'UTF-8' );
			}
		}
		$addr = array();
		if ( preg_match_all( '#<address[^>]*>(.*?)</address>#is', (string) $html, $m ) ) {
			foreach ( $m[1] as $a ) {
				$addr[] = trim( preg_replace( '/\s*\n\s*/', ', ', AIBA_Knowledge::clean( $a ) ) );
			}
		}
		$texts = array_values( array_filter( array_map( 'trim', preg_split( '/\n+/', AIBA_Knowledge::clean( (string) $html ) ) ) ) );
		return array(
			'kind'    => $kind,
			'title'   => $title,
			'texts'   => $texts,
			'links'   => $links,
			'address' => $addr,
		);
	}

	/** HTML of the widgets in the active sidebars (text, custom HTML and block widgets). */
	private static function widget_html() {
		$areas = get_option( 'sidebars_widgets' );
		if ( ! is_array( $areas ) ) {
			return '';
		}
		$html = '';
		foreach ( $areas as $area => $ids ) {
			if ( 'wp_inactive_widgets' === $area || ! is_array( $ids ) ) {
				continue;
			}
			foreach ( $ids as $wid ) {
				if ( ! preg_match( '/^(.+)-(\d+)$/', (string) $wid, $m ) ) {
					continue;
				}
				$opt = get_option( 'widget_' . $m[1] );
				if ( ! is_array( $opt ) || ! isset( $opt[ $m[2] ] ) || ! is_array( $opt[ $m[2] ] ) ) {
					continue;
				}
				foreach ( array( 'title', 'text', 'content' ) as $k ) {
					if ( isset( $opt[ $m[2] ][ $k ] ) && is_string( $opt[ $m[2] ][ $k ] ) ) {
						$html .= "\n" . $opt[ $m[2] ][ $k ];
					}
				}
			}
		}
		return strlen( $html ) > 200000 ? substr( $html, 0, 200000 ) : $html;
	}

	/**
	 * Phone numbers, emails, WhatsApp, address, opening hours, map and social links from the sources.
	 * Links (tel:, mailto:, wa.me) are trusted more than numbers that only appear in text.
	 */
	private static function scan( array $sources ) {
		$phones  = array();
		$emails  = array();
		$social  = array();
		$address = '';
		$hours   = array();
		$map     = '';
		$wa      = '';
		$weight  = array( 'template' => 5, 'contact' => 4, 'widgets' => 3, 'theme' => 3, 'front' => 2, 'about' => 1 );

		foreach ( $sources as $src ) {
			$w = isset( $weight[ $src['kind'] ] ) ? $weight[ $src['kind'] ] : 1;
			foreach ( $src['links'] as $link ) {
				$l = trim( (string) $link );
				if ( preg_match( '/^tel:(.+)$/i', $l, $m ) ) {
					self::add_phone( $phones, rawurldecode( $m[1] ), $w + 5 );
				} elseif ( preg_match( '/^mailto:([^?]+)/i', $l, $m ) ) {
					$e = strtolower( trim( rawurldecode( $m[1] ) ) );
					if ( is_email( $e ) && ! self::fake_email( $e ) ) {
						$emails[ $e ] = ( isset( $emails[ $e ] ) ? $emails[ $e ] : 0 ) + $w + 5;
					}
				} elseif ( preg_match( '#^(?:https?:)?//(?:www\.)?(?:wa\.me|api\.whatsapp\.com|whatsapp\.com|web\.whatsapp\.com)/(?:send\?phone=)?\+?(\d{8,15})#i', $l, $m ) ) {
					if ( '' === $wa ) {
						$wa = '+' . $m[1];
					}
				} elseif ( preg_match( '#^(?:https?:)?//(?:www\.)?(?:google\.[a-z.]+/maps|maps\.google\.[a-z.]+|maps\.app\.goo\.gl|goo\.gl/maps)#i', $l ) ) {
					if ( '' === $map ) {
						$map = esc_url_raw( $l );
					}
				} else {
					$net = self::social_network( $l );
					if ( $net && ! isset( $social[ $net ] ) ) {
						$social[ $net ] = esc_url_raw( $l );
					}
				}
			}
			if ( '' === $address && ! empty( $src['address'] ) ) {
				foreach ( $src['address'] as $a ) {
					if ( strlen( $a ) >= 8 && strlen( $a ) <= 200 && ! preg_match( '/^(london|new york|paris|eiffel tower|your address)/i', $a ) ) {
						$address = $a;
						break;
					}
				}
			}
			$texts = array_slice( $src['texts'], 0, 1500 );
			foreach ( $texts as $i => $text ) {
				$t = (string) $text;
				if ( strlen( $t ) > 600 ) {
					$t = substr( $t, 0, 600 );
				}
				// Emails written as text.
				if ( preg_match_all( '/[A-Za-z0-9._%+\-]+@[A-Za-z0-9.\-]+\.[A-Za-z]{2,}/', $t, $m ) ) {
					foreach ( $m[0] as $e ) {
						$e = strtolower( rtrim( $e, '.' ) );
						if ( is_email( $e ) && ! self::fake_email( $e ) ) {
							$emails[ $e ] = ( isset( $emails[ $e ] ) ? $emails[ $e ] : 0 ) + $w;
						}
					}
				}
				// Phone numbers written as text: only next to a phone word, or alone on a short line.
				if ( preg_match_all( '/\+?\s?\(?\d[\d\s().\-\/]{6,20}\d/', $t, $m ) ) {
					$phone_word = (bool) preg_match( '/phone|call|tel\b|mobile|cell|whats\s?app|contact|fax|helpline|hotline|☎|📞|फ़ोन|फोन|संपर्क/iu', $t . ' ' . ( isset( $texts[ $i - 1 ] ) ? $texts[ $i - 1 ] : '' ) );
					foreach ( $m[0] as $cand ) {
						$short = strlen( trim( $t ) ) <= strlen( trim( $cand ) ) + 18;
						if ( $phone_word || $short ) {
							self::add_phone( $phones, $cand, $w );
						}
					}
				}
				// An address line.
				if ( '' === $address && in_array( $src['kind'], array( 'template', 'contact', 'widgets', 'theme' ), true ) && self::looks_like_address( $t ) ) {
					$address = trim( preg_replace( '/^(address|location|visit us|find us|our address|office)\s*[:\-]?\s*/i', '', $t ) );
					// The rest of the address is often on the next line ("Suite 100, Los Angeles, CA 90025").
					$next = isset( $texts[ $i + 1 ] ) ? trim( (string) $texts[ $i + 1 ] ) : '';
					if ( '' !== $next && strlen( $next ) <= 90 && ! self::has_day( $next ) && ! preg_match( '/@|https?:|phone|call|email/i', $next ) && ( preg_match( '/,|\b[A-Z]{2}\s\d{5}\b|\b\d{5,6}\b|\b[A-Z]{1,2}\d[A-Z\d]?\s?\d[A-Z]{2}\b/', $next ) || preg_match( '/\b(suite|floor|unit|apt|building)\s*$/i', $address ) ) ) {
						$address = preg_match( '/\b(suite|floor|unit|apt|building)\s*$/i', $address ) ? $address . ' ' . $next : rtrim( $address, ', ' ) . ', ' . $next;
					}
				}
				// Opening hours: a line with a day and a time (or the time on the next line).
				if ( count( $hours ) < 8 && self::has_day( $t ) ) {
					$line = $t;
					if ( ! self::has_time( $t ) && isset( $texts[ $i + 1 ] ) && self::has_time( (string) $texts[ $i + 1 ] ) && strlen( (string) $texts[ $i + 1 ] ) < 60 ) {
						$line = rtrim( $t, ': ' ) . ': ' . $texts[ $i + 1 ];
					}
					if ( self::has_time( $line ) && strlen( $line ) <= 120 ) {
						$line = trim( preg_replace( '/\s+/', ' ', $line ) );
						if ( ! in_array( $line, $hours, true ) ) {
							$hours[] = $line;
						}
					}
				} elseif ( count( $hours ) < 8 && strlen( $t ) <= 60 && preg_match( '/^\s*(we\s+are\s+)?(open\s+)?(24\s*\/\s*7|24\s*hours(\s*a\s*day)?|24\s*x\s*7)(\s+(open|service|support|available|emergency))?\s*[.!]?\s*$|\bopen\s+24\s*(\/\s*7|hours)/i', $t ) ) {
					$hours[] = trim( $t );
				}
			}
		}

		arsort( $emails );
		return array(
			'phones'   => $phones,
			'emails'   => array_slice( array_keys( $emails ), 0, 3 ),
			'social'   => $social,
			'address'  => $address,
			'hours'    => array_slice( $hours, 0, 8 ),
			'map'      => $map,
			'whatsapp' => $wa,
		);
	}

	/** Adds a phone number found on the site (digits decide what counts as the same number). */
	private static function add_phone( array &$phones, $raw, $score ) {
		$raw    = (string) preg_replace( '/[\x{200B}-\x{200D}\x{2060}\x{FEFF}]/u', '', html_entity_decode( (string) $raw, ENT_QUOTES, 'UTF-8' ) );
		$raw    = trim( preg_replace( '/[\s\x{00A0}]+/u', ' ', $raw ), " \t\n\r\0\x0B.,;:-/\\\"'" );
		$digits = preg_replace( '/\D/', '', $raw );
		$len    = strlen( $digits );
		if ( $len < 7 || $len > 15 ) {
			return;
		}
		// Placeholders (555-000-000, 000 000 0000) and numbers written without any separator in plain text (ids, codes).
		if ( preg_match( '/0{5,}|(\d)\1{5,}/', $digits ) || ( $score < 6 && ! preg_match( '/^\+|[\s\-().]/', $raw ) ) ) {
			return;
		}
		// Not a phone: dates, year ranges (1998-2026), the same digit repeated, sequences like 1234567.
		if ( preg_match( '/^(19|20)\d\d\s*[\-\/–]\s*(19|20)?\d\d$/', $raw ) || preg_match( '/^\d{1,4}[.\/\-]\d{1,2}[.\/\-]\d{1,4}$/', $raw ) || preg_match( '/^(\d)\1+$/', $digits ) || false !== strpos( '01234567890123456789', $digits ) || preg_match( '/^\d+\.\d+$/', $raw ) ) {
			return;
		}
		$key = substr( $digits, -9 );
		$raw = preg_replace( '/^\+\s+/', '+', $raw );
		if ( isset( $phones[ $key ] ) ) {
			$phones[ $key ]['score'] += $score;
			// Keep the nicest way of writing it (with spaces or dashes, with the country code).
			if ( strlen( $raw ) > strlen( $phones[ $key ]['number'] ) && preg_match( '/[\s\-]/', $raw ) ) {
				$phones[ $key ]['number'] = $raw;
			}
			return;
		}
		$phones[ $key ] = array(
			'number' => $raw,
			'score'  => $score,
		);
	}

	/** Phone numbers in order of how sure we are, written nicely. */
	private static function merge_phones( array $structured, array $found ) {
		foreach ( $structured as $n ) {
			self::add_phone( $found, $n, 50 );
		}
		uasort(
			$found,
			function ( $a, $b ) {
				return $b['score'] - $a['score'];
			}
		);
		$out = array();
		foreach ( $found as $p ) {
			if ( $p['score'] >= 4 ) {
				$out[] = $p['number'];
			}
		}
		return array_slice( $out, 0, 3 );
	}

	private static function fake_email( $e ) {
		return (bool) preg_match( '/\.(png|jpe?g|gif|svg|webp|avif|css|js)$|@(example|domain|yourdomain|yoursite|website|company|email|mail|test|sentry|wixpress|sentry-next)\.|^(name|your|you|user|username|someone|email|info@example)@|@2x/i', $e );
	}

	private static function social_network( $url ) {
		if ( ! preg_match( '#^(?:https?:)?//(?:www\.|m\.|[a-z]{2}\.)?([a-z0-9.\-]+)(/[^?\#]*)?#i', $url, $m ) ) {
			return '';
		}
		$host = strtolower( $m[1] );
		$path = isset( $m[2] ) ? trim( $m[2], '/' ) : '';
		// A bare network address (a theme's demo placeholder) or a share button is not the business's own page.
		if ( '' === $path || preg_match( '#^(sharer|share|intent|shareArticle|dialog|plugins|home\.php)#i', $path ) ) {
			return '';
		}
		$map = array(
			'facebook.com'  => 'Facebook',
			'fb.com'        => 'Facebook',
			'instagram.com' => 'Instagram',
			'twitter.com'   => 'X (Twitter)',
			'x.com'         => 'X (Twitter)',
			'linkedin.com'  => 'LinkedIn',
			'youtube.com'   => 'YouTube',
			'youtu.be'      => 'YouTube',
			'tiktok.com'    => 'TikTok',
			'pinterest.com' => 'Pinterest',
			'threads.net'   => 'Threads',
			'yelp.com'      => 'Yelp',
			't.me'          => 'Telegram',
		);
		return isset( $map[ $host ] ) ? $map[ $host ] : '';
	}

	private static function looks_like_address( $t ) {
		$t = trim( (string) $t );
		if ( strlen( $t ) < 10 || strlen( $t ) > 180 || preg_match( '/@|https?:/', $t ) ) {
			return false;
		}
		$street = '/\b\d{1,5}[a-z]?,?\s+[\p{L}0-9.\'\- ]{2,40}\b(street|st\.?|avenue|ave\.?|road|rd\.?|boulevard|blvd\.?|lane|ln\.?|drive|dr\.?|way|court|ct\.?|place|pl\.?|square|sq\.?|highway|hwy|parkway|pkwy|suite|floor|marg|nagar|colony|sector|chowk|bazaar|plaza|strasse|straße|calle|rue|via)\b/iu';
		$label  = '/^(address|location|our address|visit us|find us|office)\s*[:\-]/i';
		$postal = '/\b[A-Z]{2}\s\d{5}(-\d{4})?\b|\b\d{6}\b|\b[A-Z]{1,2}\d[A-Z\d]?\s?\d[A-Z]{2}\b/';
		return (bool) ( preg_match( $street, $t ) || ( preg_match( $label, $t ) && strlen( $t ) > 18 ) || ( preg_match( $postal, $t ) && preg_match( '/,/', $t ) && preg_match( '/\p{L}{3,}/u', $t ) ) );
	}

	private static function has_day( $t ) {
		return (bool) preg_match( '/\b(mon|tue|tues|wed|thu|thur|thurs|fri|sat|sun)(day|sday|nesday|rsday|urday)?\b|\bweekdays?\b|\bweekends?\b|\bdaily\b|\bevery\s?day\b|सोमवार|मंगलवार|बुधवार|गुरुवार|शुक्रवार|शनिवार|रविवार/iu', $t );
	}

	private static function has_time( $t ) {
		return (bool) preg_match( '/\d{1,2}(:\d{2})?\s*(am|pm|a\.m\.|p\.m\.)|\b\d{1,2}[:.]\d{2}\b|\bclosed\b|\b24\s*hours\b|बंद/iu', $t );
	}

	/** The WooCommerce store address, when the shop filled it in. */
	private static function store_address() {
		if ( ! AIBA_Knowledge::has_woocommerce() ) {
			return '';
		}
		$street = trim( (string) get_option( 'woocommerce_store_address' ) );
		if ( '' === $street ) {
			return '';
		}
		$parts   = array( $street, trim( (string) get_option( 'woocommerce_store_address_2' ) ), trim( (string) get_option( 'woocommerce_store_city' ) ), trim( (string) get_option( 'woocommerce_store_postcode' ) ) );
		$country = (string) get_option( 'woocommerce_default_country' );
		if ( '' !== $country && function_exists( 'WC' ) && WC()->countries ) {
			$code = explode( ':', $country );
			$list = WC()->countries->get_countries();
			if ( isset( $list[ $code[0] ] ) ) {
				$parts[] = html_entity_decode( $list[ $code[0] ], ENT_QUOTES, 'UTF-8' );
			}
		}
		return implode( ', ', array_filter( $parts ) );
	}

	/** Name, phones, email, address and opening hours typed into Rank Math or Yoast (local business details). */
	private static function seo_details() {
		$out = array();
		$rm  = get_option( 'rank-math-options-titles' );
		if ( is_array( $rm ) ) {
			if ( ! empty( $rm['knowledgegraph_name'] ) && is_string( $rm['knowledgegraph_name'] ) ) {
				$out['name'] = trim( $rm['knowledgegraph_name'] );
			}
			if ( ! empty( $rm['phone_numbers'] ) && is_array( $rm['phone_numbers'] ) ) {
				foreach ( $rm['phone_numbers'] as $p ) {
					if ( is_array( $p ) && ! empty( $p['number'] ) ) {
						$out['phones'][] = (string) $p['number'];
					}
				}
			}
			if ( ! empty( $rm['email'] ) && is_email( $rm['email'] ) ) {
				$out['emails'][] = strtolower( $rm['email'] );
			}
			if ( ! empty( $rm['local_address'] ) && is_array( $rm['local_address'] ) ) {
				$a = array_filter( array_map( 'trim', array_map( 'strval', $rm['local_address'] ) ) );
				if ( $a ) {
					$out['address'] = implode( ', ', $a );
				}
			}
			if ( ! empty( $rm['opening_hours'] ) && is_array( $rm['opening_hours'] ) ) {
				foreach ( $rm['opening_hours'] as $h ) {
					if ( is_array( $h ) && ! empty( $h['day'] ) && ! empty( $h['time'] ) ) {
						$out['hours'][] = $h['day'] . ': ' . $h['time'];
					}
				}
			}
		}
		$yo = get_option( 'wpseo_titles' );
		if ( empty( $out['name'] ) && is_array( $yo ) && ! empty( $yo['company_name'] ) && is_string( $yo['company_name'] ) ) {
			$out['name'] = trim( $yo['company_name'] );
		}
		return $out;
	}

	/**
	 * The website's main menu as a tree (title, url, children), so the assistant knows how the site is organised and
	 * which services are offered. The menu in the main location is used, otherwise the biggest one.
	 */
	public static function main_menu() {
		$locations = get_nav_menu_locations();
		$menu_id   = 0;
		foreach ( (array) $locations as $loc => $id ) {
			if ( $id && preg_match( '/primary|main|header|top/i', (string) $loc ) ) {
				$menu_id = (int) $id;
				break;
			}
		}
		if ( ! $menu_id ) {
			$best = 0;
			foreach ( wp_get_nav_menus() as $m ) {
				if ( (int) $m->count > $best && ( in_array( (int) $m->term_id, array_map( 'intval', (array) $locations ), true ) || ! $locations ) ) {
					$best    = (int) $m->count;
					$menu_id = (int) $m->term_id;
				}
			}
		}
		if ( ! $menu_id ) {
			return array();
		}
		$items = wp_get_nav_menu_items( $menu_id, array( 'update_post_term_cache' => false ) );
		if ( ! is_array( $items ) ) {
			return array();
		}
		$by_parent = array();
		foreach ( array_slice( $items, 0, 120 ) as $it ) {
			$by_parent[ (int) $it->menu_item_parent ][] = $it;
		}
		$build = function ( $parent, $depth ) use ( &$build, $by_parent ) {
			$out = array();
			if ( empty( $by_parent[ $parent ] ) || $depth > 2 ) {
				return $out;
			}
			foreach ( $by_parent[ $parent ] as $it ) {
				$title = trim( html_entity_decode( wp_strip_all_tags( (string) $it->title ), ENT_QUOTES, 'UTF-8' ) );
				if ( '' === $title ) {
					continue;
				}
				$url = (string) $it->url;
				if ( '' === $url || '#' === $url[0] || preg_match( '/^javascript:/i', $url ) ) {
					$url = '';
				}
				$out[] = array(
					'title'    => $title,
					'url'      => $url,
					'children' => $build( (int) $it->ID, $depth + 1 ),
				);
			}
			return $out;
		};
		return $build( 0, 0 );
	}

	/**
	 * The pages visitors ask for most: contact, booking, about, services, prices, FAQ, careers, shop, privacy, terms.
	 * kind => array( array( 'title', 'url' ), … ).
	 */
	public static function key_pages() {
		$kinds = array(
			'booking'  => '/\b(book|booking|appointment|appointments|schedule|reserv|reservation|reserve|request[\s\-]an?[\s\-]appointment|consultation)/i',
			'contact'  => '/\b(contact|location|find[\s\-]?us|reach[\s\-]?us|get[\s\-]?in[\s\-]?touch)/i',
			'about'    => '/\b(about|our[\s\-]?(story|practice|clinic|team|company)|who[\s\-]?we[\s\-]?are)/i',
			'services' => '/\b(services|what[\s\-]?we[\s\-]?do|treatments|our[\s\-]?care|specialt|departments|solutions)/i',
			'pricing'  => '/\b(pricing|prices|price[\s\-]?list|fees|rates|plans|packages|tariff|menu)\b/i',
			'faq'      => '/\b(faq|faqs|questions|help[\s\-]?center)\b/i',
			'careers'  => '/\b(careers|jobs|join[\s\-]?us|vacancies|hiring)\b/i',
		);
		$out   = array();
		$pages = get_pages( array( 'post_status' => 'publish', 'number' => 300, 'sort_column' => 'menu_order,post_title' ) );
		foreach ( $pages as $p ) {
			if ( post_password_required( $p ) ) {
				continue;
			}
			$hay = $p->post_title . ' ' . str_replace( '-', ' ', $p->post_name );
			foreach ( $kinds as $kind => $re ) {
				if ( preg_match( $re, $hay ) && ( ! isset( $out[ $kind ] ) || count( $out[ $kind ] ) < 3 ) ) {
					$out[ $kind ][] = array(
						'title' => html_entity_decode( get_the_title( $p ), ENT_QUOTES, 'UTF-8' ),
						'url'   => get_permalink( $p ),
					);
					break;
				}
			}
		}
		if ( AIBA_Knowledge::has_woocommerce() && function_exists( 'wc_get_page_id' ) && wc_get_page_id( 'shop' ) > 0 ) {
			$out['shop'][] = array(
				'title' => html_entity_decode( get_the_title( wc_get_page_id( 'shop' ) ), ENT_QUOTES, 'UTF-8' ),
				'url'   => get_permalink( wc_get_page_id( 'shop' ) ),
			);
		}
		$privacy = (int) get_option( 'wp_page_for_privacy_policy' );
		if ( $privacy && 'publish' === get_post_status( $privacy ) ) {
			$out['privacy'][] = array(
				'title' => html_entity_decode( get_the_title( $privacy ), ENT_QUOTES, 'UTF-8' ),
				'url'   => get_permalink( $privacy ),
			);
		}
		if ( function_exists( 'wc_terms_and_conditions_page_id' ) && wc_terms_and_conditions_page_id() ) {
			$out['terms'][] = array(
				'title' => html_entity_decode( get_the_title( wc_terms_and_conditions_page_id() ), ENT_QUOTES, 'UTF-8' ),
				'url'   => get_permalink( wc_terms_and_conditions_page_id() ),
			);
		}
		return $out;
	}

	/**
	 * The type of business, from the words on the website (name, tagline, menu, page titles, the front page, product
	 * categories) and whether it sells online. 'general' when nothing stands out.
	 *
	 * @return array array( type, scores of the best three )
	 */
	private static function guess_type( array $profile, array $sources ) {
		$words = array(
			'dental'        => array( 'dental' => 4, 'dentist' => 5, 'dentistry' => 5, 'teeth' => 3, 'tooth' => 3, 'orthodont' => 4, 'implant' => 1, 'root canal' => 4, 'braces' => 2, 'invisalign' => 4, 'whitening' => 2, 'gum' => 1, 'hygienist' => 3, 'smile' => 1 ),
			'medical'       => array( 'doctor' => 4, 'physician' => 4, 'clinic' => 3, 'medical' => 3, 'patient' => 3, 'hospital' => 4, 'health' => 1, 'healthcare' => 3, 'surgery' => 3, 'surgeon' => 4, 'pediatric' => 3, 'paediatric' => 3, 'gynec' => 3, 'gynaec' => 3, 'cardio' => 3, 'dermatolog' => 3, 'psychiatr' => 3, 'therapy' => 2, 'therapist' => 3, 'physio' => 3, 'urgent care' => 4, 'primary care' => 4, 'lab test' => 3, 'diagnos' => 2, 'treatment' => 2, 'insurance' => 1, 'vaccin' => 3, 'pharmacy' => 3, 'nurse' => 3, 'appointment' => 1, 'veterinar' => 4, 'vet ' => 2 ),
			'restaurant'    => array( 'restaurant' => 5, 'cafe' => 4, 'café' => 4, 'menu' => 1, 'cuisine' => 4, 'dine' => 3, 'dining' => 3, 'chef' => 3, 'reservation' => 2, 'book a table' => 5, 'table booking' => 5, 'takeaway' => 4, 'delivery' => 1, 'brunch' => 4, 'dinner' => 3, 'lunch' => 2, 'bakery' => 4, 'pizza' => 4, 'coffee' => 2, 'bar' => 1, 'catering' => 3 ),
			'salon'         => array( 'salon' => 5, 'spa' => 4, 'beauty' => 3, 'hair' => 3, 'haircut' => 4, 'barber' => 5, 'nail' => 3, 'manicure' => 4, 'pedicure' => 4, 'massage' => 3, 'facial' => 3, 'makeup' => 3, 'bridal' => 2, 'waxing' => 4, 'lashes' => 3, 'skin care' => 2, 'stylist' => 3 ),
			'fitness'       => array( 'gym' => 5, 'fitness' => 4, 'workout' => 4, 'yoga' => 4, 'pilates' => 4, 'personal trainer' => 5, 'trainer' => 2, 'membership' => 2, 'classes' => 2, 'crossfit' => 5, 'zumba' => 4, 'martial arts' => 4, 'boxing' => 3, 'dance class' => 3 ),
			'education'     => array( 'school' => 3, 'course' => 3, 'courses' => 3, 'tuition' => 4, 'coaching' => 3, 'academy' => 3, 'students' => 3, 'student' => 2, 'enroll' => 4, 'enrol' => 4, 'admission' => 4, 'curriculum' => 4, 'teacher' => 3, 'tutor' => 4, 'learning' => 2, 'classes' => 1, 'exam' => 2, 'certificate' => 2, 'university' => 4, 'college' => 4 ),
			'hotel'         => array( 'hotel' => 5, 'resort' => 5, 'rooms' => 2, 'suite' => 2, 'check-in' => 3, 'check in' => 2, 'stay' => 1, 'guest house' => 5, 'homestay' => 5, 'villa' => 3, 'tour' => 2, 'travel' => 3, 'holiday' => 2, 'booking' => 1, 'b&b' => 4, 'hostel' => 5, 'rental' => 2 ),
			'real_estate'   => array( 'real estate' => 5, 'property' => 3, 'properties' => 4, 'realtor' => 5, 'apartment' => 3, 'apartments' => 3, 'for sale' => 3, 'for rent' => 4, 'listing' => 3, 'listings' => 4, 'mortgage' => 3, 'plots' => 3, 'villa' => 1, 'brokerage' => 4, 'builder' => 2 ),
			'automotive'    => array( 'car' => 2, 'cars' => 3, 'auto' => 2, 'vehicle' => 3, 'garage' => 4, 'mechanic' => 5, 'tyre' => 4, 'tire' => 3, 'car wash' => 5, 'dealership' => 5, 'test drive' => 5, 'servicing' => 3, 'bike' => 2, 'motorcycle' => 4, 'detailing' => 3 ),
			'home_services' => array( 'plumb' => 5, 'electrician' => 5, 'roofing' => 5, 'flooring' => 5, 'renovation' => 4, 'contractor' => 4, 'construction' => 4, 'cleaning' => 3, 'pest control' => 5, 'hvac' => 5, 'air condition' => 3, 'painting' => 3, 'carpent' => 4, 'landscap' => 4, 'moving' => 2, 'movers' => 4, 'handyman' => 5, 'repair' => 2, 'installation' => 2, 'interior design' => 4, 'free quote' => 3, 'estimate' => 2 ),
			'professional'  => array( 'law' => 2, 'lawyer' => 5, 'attorney' => 5, 'legal' => 4, 'advocate' => 4, 'accountant' => 5, 'accounting' => 4, 'tax' => 3, 'audit' => 3, 'consulting' => 4, 'consultant' => 3, 'finance' => 3, 'financial' => 3, 'insurance agent' => 4, 'chartered' => 4, 'agency' => 2, 'marketing' => 2, 'architect' => 4, 'notary' => 5 ),
			'ecommerce'     => array( 'shop' => 2, 'store' => 2, 'cart' => 2, 'add to cart' => 4, 'free shipping' => 4, 'buy now' => 3, 'sale' => 1, 'discount' => 2, 'checkout' => 2, 'new arrivals' => 4, 'best sellers' => 3, 'collection' => 2, 'order online' => 3 ),
		);

		// What the business calls itself counts most, then the menu and page titles, then the front page text.
		$strong = strtolower( $profile['name'] . ' ' . $profile['tagline'] );
		$menu   = array();
		$walk   = function ( $items ) use ( &$walk, &$menu ) {
			foreach ( $items as $it ) {
				$menu[] = $it['title'];
				if ( ! empty( $it['children'] ) ) {
					$walk( $it['children'] );
				}
			}
		};
		$walk( $profile['menu'] );
		$titles = array();
		foreach ( get_pages( array( 'post_status' => 'publish', 'number' => 200 ) ) as $p ) {
			$titles[] = $p->post_title;
		}
		$medium = strtolower( implode( ' | ', $menu ) . ' | ' . implode( ' | ', $titles ) );
		$weak   = '';
		foreach ( $sources as $src ) {
			if ( in_array( $src['kind'], array( 'front', 'about', 'template' ), true ) ) {
				$weak .= ' ' . implode( ' ', array_slice( $src['texts'], 0, 400 ) );
			}
		}
		$weak = strtolower( substr( $weak, 0, 30000 ) );

		$scores = array();
		foreach ( $words as $type => $list ) {
			$score = 0.0;
			foreach ( $list as $w => $pts ) {
				$re     = '/(?<![a-z])' . preg_quote( $w, '/' ) . '/u';
				$score += 3 * $pts * min( 2, preg_match_all( $re, $strong ) );
				$score += 1 * $pts * min( 4, preg_match_all( $re, $medium ) );
				$score += 0.25 * $pts * min( 6, preg_match_all( $re, $weak ) );
			}
			$scores[ $type ] = $score;
		}
		// Selling online: lots of products, or the shop as the front page.
		$n = (int) $profile['products'];
		if ( $n > 0 ) {
			$scores['ecommerce'] += $n >= 50 ? 40 : ( $n >= 20 ? 25 : ( $n >= 8 ? 8 : 2 ) );
			if ( ! empty( $profile['shop_first'] ) ) {
				$scores['ecommerce'] += 60;
			}
		} else {
			$scores['ecommerce'] = 0;
		}
		// Dental words also count as medical: a dental clinic is told the dental rules only when they clearly lead.
		arsort( $scores );
		$top  = array_slice( $scores, 0, 3, true );
		$keys = array_keys( $top );
		$best = $keys[0];
		$s1   = $top[ $best ];
		$s2   = isset( $keys[1] ) ? $top[ $keys[1] ] : 0;
		if ( $s1 < 12 || $s1 < 1.25 * $s2 ) {
			// Not clear. A shop with products still counts as a shop when it has nothing else to say.
			$best = ( $n >= 8 && 'ecommerce' === $best ) ? 'ecommerce' : 'general';
		}
		return array( $best, array_map( 'round', $top ) );
	}
}