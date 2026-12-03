<?php
/**
 * Shop features for WooCommerce sites:
 *  - 3 popular products shown as cards (image, price, short description, Add to cart) when the chat opens;
 *  - the data the chat needs to add products to the cart with WooCommerce's own AJAX add-to-cart.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AIBA_Products {

	const CACHE = 'aiba_popular_products';
	const COUNT = 3;

	public static function init() {
		// Refresh the list when products, stock, sales or the settings change.
		$hooks = array(
			'woocommerce_update_product',
			'woocommerce_new_product',
			'woocommerce_product_set_stock_status',
			'woocommerce_order_status_processing',
			'woocommerce_order_status_completed',
			'trashed_post',
			'deleted_post',
			'update_option_' . AIBA_Settings::OPTION,
		);
		foreach ( $hooks as $hook ) {
			add_action( $hook, array( __CLASS__, 'flush' ), 10, 0 );
		}
		// Options chosen in the chat (e.g. Size: M) for products without variations: shown in the cart, mini-cart,
		// checkout, emails and the order, so the shop knows what to send.
		add_filter( 'woocommerce_get_item_data', array( __CLASS__, 'cart_item_data' ), 10, 2 );
		add_action( 'woocommerce_checkout_create_order_line_item', array( __CLASS__, 'order_item_meta' ), 10, 3 );
	}

	/** The options chosen in the chat, under the product name in the cart and at checkout. */
	public static function cart_item_data( $data, $item ) {
		if ( ! empty( $item['aiba_options'] ) && is_array( $item['aiba_options'] ) ) {
			foreach ( $item['aiba_options'] as $label => $value ) {
				$data[] = array( 'key' => (string) $label, 'value' => (string) $value );
			}
		}
		return $data;
	}

	/** The options chosen in the chat, saved with the order line (order page, emails, admin). */
	public static function order_item_meta( $item, $cart_key, $values ) {
		if ( ! empty( $values['aiba_options'] ) && is_array( $values['aiba_options'] ) && is_object( $item ) ) {
			foreach ( $values['aiba_options'] as $label => $value ) {
				$item->add_meta_data( (string) $label, (string) $value, true );
			}
		}
	}

	/**
	 * What the customer has to choose before the product goes in the cart: label => values (in stock).
	 * - Products with variations: their variation attributes.
	 * - Products without variations that list several sizes or colours (on the product page they are only
	 *   information): those, so the chat asks which one and the order says it. Other attributes (material…)
	 *   are not choices. Filters: aiba_choice_attribute_pattern, aiba_product_choices.
	 */
	public static function choices( $p ) {
		if ( ! $p || ! is_a( $p, 'WC_Product' ) ) {
			return array();
		}
		$opts = self::options( $p );
		$out  = array();
		if ( $p->is_type( 'variable' ) ) {
			foreach ( array_keys( $p->get_variation_attributes() ) as $name ) {
				$label = html_entity_decode( wc_attribute_label( $name, $p ), ENT_QUOTES, 'UTF-8' );
				if ( ! empty( $opts[ $label ] ) ) {
					$out[ $label ] = $opts[ $label ];
				}
			}
		} elseif ( $p->is_type( 'simple' ) ) {
			$re = (string) apply_filters( 'aiba_choice_attribute_pattern', '/size|colou?r|साइज|रंग/iu' );
			foreach ( $p->get_attributes() as $attr ) {
				if ( ! is_object( $attr ) || ! $attr->get_visible() ) {
					continue;
				}
				$label = html_entity_decode( wc_attribute_label( $attr->get_name(), $p ), ENT_QUOTES, 'UTF-8' );
				if ( empty( $opts[ $label ] ) || count( $opts[ $label ] ) < 2 || ! preg_match( $re, $label . ' ' . $attr->get_name() ) ) {
					continue;
				}
				$out[ $label ] = $opts[ $label ];
			}
		}
		return (array) apply_filters( 'aiba_product_choices', $out, $p );
	}

	public static function flush() {
		delete_transient( self::CACHE );
	}

	/** Whether the chat shows product cards on this site. */
	public static function enabled() {
		return AIBA_Knowledge::has_woocommerce() && function_exists( 'wc_get_product' ) && (bool) AIBA_Settings::get( 'show_products' );
	}

	/** Where the products come from. "auto" tries each source in this order until 3 are found. */
	public static function sources() {
		return array(
			'auto'        => __( 'Automatic (recommended): trending, then best sellers, featured, top rated, newest', 'puchkoo-ai' ),
			'trending'    => __( 'Trending: most sold in the last 30 days', 'puchkoo-ai' ),
			'bestsellers' => __( 'Best sellers of all time', 'puchkoo-ai' ),
			'featured'    => __( 'Featured products (starred in Products)', 'puchkoo-ai' ),
			'rated'       => __( 'Top rated', 'puchkoo-ai' ),
			'newest'      => __( 'Newest', 'puchkoo-ai' ),
		);
	}

	/**
	 * Up to 3 product cards for the chat. The choice of products is cached for an hour;
	 * prices and stock are read fresh on every page.
	 */
	public static function popular() {
		if ( ! self::enabled() ) {
			return array();
		}
		$source = (string) AIBA_Settings::get( 'products_source' );
		$cache  = get_transient( self::CACHE );
		if ( is_array( $cache ) && isset( $cache['source'], $cache['ids'] ) && $cache['source'] === $source ) {
			$ids = (array) $cache['ids'];
		} else {
			$ids = self::pick_ids( $source );
			set_transient( self::CACHE, array( 'source' => $source, 'ids' => $ids ), HOUR_IN_SECONDS );
		}
		$cards = array();
		foreach ( $ids as $id ) {
			$card = self::card( wc_get_product( $id ) );
			if ( $card ) {
				$cards[] = $card;
			}
		}
		return (array) apply_filters( 'aiba_popular_products', array_slice( $cards, 0, self::COUNT ) );
	}

	private static function pick_ids( $source ) {
		$chain = array( 'trending', 'bestsellers', 'featured', 'rated', 'newest' );
		if ( in_array( $source, $chain, true ) ) {
			// The chosen source first; the others only fill empty places.
			$chain = array_values( array_merge( array( $source ), array_diff( $chain, array( $source ) ) ) );
		}
		$ids = array();
		foreach ( $chain as $src ) {
			foreach ( self::ids_from( $src, 12 ) as $id ) {
				if ( count( $ids ) >= self::COUNT ) {
					break 2;
				}
				if ( ! in_array( $id, $ids, true ) && self::card( wc_get_product( $id ) ) ) {
					$ids[] = $id;
				}
			}
		}
		return $ids;
	}

	private static function ids_from( $source, $limit ) {
		if ( 'trending' === $source ) {
			return self::trending_ids( $limit );
		}
		$q = array(
			'post_type'      => 'product',
			'post_status'    => 'publish',
			'has_password'   => false,
			'posts_per_page' => $limit,
			'fields'         => 'ids',
			'no_found_rows'  => true,
			'tax_query'      => array( // phpcs:ignore WordPress.DB.SlowDBQuery
				array(
					'taxonomy' => 'product_visibility',
					'field'    => 'name',
					'terms'    => array( 'exclude-from-catalog' ),
					'operator' => 'NOT IN',
				),
			),
		);
		switch ( $source ) {
			case 'bestsellers':
				$q['meta_key']   = 'total_sales'; // phpcs:ignore WordPress.DB.SlowDBQuery
				$q['meta_query'] = array( array( 'key' => 'total_sales', 'value' => 0, 'compare' => '>', 'type' => 'NUMERIC' ) ); // phpcs:ignore WordPress.DB.SlowDBQuery
				$q['orderby']    = array( 'meta_value_num' => 'DESC', 'date' => 'DESC' );
				break;
			case 'featured':
				$q['tax_query'][] = array(
					'taxonomy' => 'product_visibility',
					'field'    => 'name',
					'terms'    => array( 'featured' ),
				);
				$q['orderby'] = array( 'menu_order' => 'ASC', 'date' => 'DESC' );
				break;
			case 'rated':
				$q['meta_key']   = '_wc_average_rating'; // phpcs:ignore WordPress.DB.SlowDBQuery
				$q['meta_query'] = array( array( 'key' => '_wc_average_rating', 'value' => 0, 'compare' => '>', 'type' => 'DECIMAL(3,2)' ) ); // phpcs:ignore WordPress.DB.SlowDBQuery
				$q['orderby']    = array( 'meta_value_num' => 'DESC', 'comment_count' => 'DESC', 'date' => 'DESC' );
				break;
			default: // newest
				$q['orderby'] = array( 'date' => 'DESC' );
		}
		return array_map( 'intval', get_posts( $q ) );
	}

	/** Most sold in the last 30 days, counted from recent orders (a variation counts for its product). */
	private static function trending_ids( $limit ) {
		if ( ! function_exists( 'wc_get_orders' ) ) {
			return array();
		}
		$orders = wc_get_orders(
			array(
				'type'         => 'shop_order',
				'status'       => array( 'wc-processing', 'wc-completed', 'wc-on-hold' ),
				'date_created' => '>' . ( time() - 30 * DAY_IN_SECONDS ),
				'limit'        => 300,
				'return'       => 'objects',
			)
		);
		$qty = array();
		foreach ( (array) $orders as $order ) {
			if ( ! is_object( $order ) || ! method_exists( $order, 'get_items' ) ) {
				continue;
			}
			foreach ( $order->get_items() as $item ) {
				if ( ! is_callable( array( $item, 'get_product_id' ) ) ) {
					continue;
				}
				$pid = (int) $item->get_product_id();
				if ( $pid ) {
					$qty[ $pid ] = ( isset( $qty[ $pid ] ) ? $qty[ $pid ] : 0 ) + (int) $item->get_quantity();
				}
			}
		}
		arsort( $qty );
		return array_slice( array_keys( $qty ), 0, $limit );
	}

	/**
	 * Card data for the chat widget, or null when the product shouldn't be shown
	 * (hidden, out of stock, no price, password protected).
	 */
	public static function card( $p, $allow_oos = false ) {
		if ( ! $p || ! is_a( $p, 'WC_Product' ) || 'publish' !== $p->get_status() || ! $p->is_visible() || ( ! $allow_oos && ! $p->is_in_stock() )
			|| '' === (string) $p->get_price() || post_password_required( $p->get_id() ) ) {
			return null;
		}
		$text = AIBA_Knowledge::clean( $p->get_short_description() ? $p->get_short_description() : $p->get_description() );
		$img  = $p->get_image_id() ? wp_get_attachment_image_url( $p->get_image_id(), 'woocommerce_thumbnail' ) : '';
		if ( ! $img && function_exists( 'wc_placeholder_img_src' ) ) {
			$img = wc_placeholder_img_src( 'woocommerce_thumbnail' );
		}
		list( $price, $regular ) = self::prices( $p );
		$off = 0;
		if ( $p->is_on_sale() && ! $p->is_type( 'variable' ) ) {
			$reg  = (float) $p->get_regular_price();
			$sale = (float) $p->get_price();
			if ( $reg > 0 && $sale < $reg ) {
				$off = (int) round( ( 1 - $sale / $reg ) * 100 );
			}
		}
		$simple  = $p->is_type( 'simple' ) && $p->is_purchasable() && $p->is_in_stock();
		$choices = ( $simple || ( $p->is_type( 'variable' ) && $p->is_in_stock() ) ) ? self::choices( $p ) : array();
		$choose  = $choices || ( $p->is_type( 'variable' ) && $p->is_in_stock() );
		return array(
			'id'      => $p->get_id(),
			'name'    => html_entity_decode( wp_strip_all_tags( $p->get_name() ), ENT_QUOTES, 'UTF-8' ),
			'url'     => $p->get_permalink(),
			'image'   => (string) $img,
			'price'   => $price,
			'regular' => $regular,
			'off'     => $off, // % off when on sale (shown as a badge)
			'desc'    => AIBA_Knowledge::cut( $text, 110 ),
			// true = can be added straight from the chat; otherwise the visitor chooses options on the product page.
			'cart'    => $simple && ! $choose,
			'kind'    => ( $simple && ! $choose ) ? 'simple' : ( $choose || ( $p->is_type( 'grouped' ) && $p->is_in_stock() ) ? 'options' : 'link' ),
			// true = a size, colour… is chosen in the chat first (the chat asks), then it is added to the cart.
			'choose'  => $choose,
			'out'     => ! $p->is_in_stock(),
			// Size, colour and other options, shown on the card (in-stock values only for products with variations).
			'options' => self::options_text( $p ),
		);
	}

	/**
	 * The product's options: size, colour and other attributes, as label => list of values.
	 * For a product with selectable variations, only values that can be bought right now (in stock) are
	 * listed, so the chat never offers a size that is sold out. Invisible attributes are skipped unless they
	 * are used for variations.
	 */
	public static function options( $p ) {
		if ( ! $p || ! is_a( $p, 'WC_Product' ) ) {
			return array();
		}
		$out = array();
		foreach ( $p->get_attributes() as $attr ) {
			if ( ! is_object( $attr ) || ( ! $attr->get_visible() && ! $attr->get_variation() ) ) {
				continue;
			}
			$label  = html_entity_decode( wc_attribute_label( $attr->get_name(), $p ), ENT_QUOTES, 'UTF-8' );
			$values = $attr->is_taxonomy()
				? wc_get_product_terms( $p->get_id(), $attr->get_name(), array( 'fields' => 'names' ) )
				: $attr->get_options();
			$values = array_values( array_filter( array_map( 'trim', array_map( 'strval', (array) $values ) ) ) );
			if ( $values ) {
				$values = array_map( function ( $v ) { return html_entity_decode( $v, ENT_QUOTES, 'UTF-8' ); }, $values );
				// Clothing sizes in their natural order (XS, S, M, L, XL…) when the shop hasn't set an order itself.
				if ( preg_match( '/size/i', $label ) ) {
					$values = self::sort_sizes( $values );
				}
				$out[ $label ] = $values;
			}
		}
		if ( $p->is_type( 'variable' ) ) {
			// Only what is in stock: the values of the variations that can be bought.
			$avail = array();
			foreach ( self::variations( $p ) as $v ) {
				if ( ! $v['in_stock'] ) {
					continue;
				}
				foreach ( $v['options'] as $label => $value ) {
					if ( '' === $value ) { // "Any" value: every value of that attribute
						$avail[ $label ] = isset( $out[ $label ] ) ? $out[ $label ] : array();
					} elseif ( ! isset( $avail[ $label ] ) || ! in_array( $value, $avail[ $label ], true ) ) {
						$avail[ $label ][] = $value;
					}
				}
			}
			foreach ( $avail as $label => $values ) {
				if ( isset( $out[ $label ] ) ) {
					// Keep the shop's own order of the values.
					$out[ $label ] = array_values( array_filter( $out[ $label ], function ( $v ) use ( $values ) { return in_array( $v, $values, true ); } ) );
				} else {
					$out[ $label ] = $values;
				}
			}
		}
		return $out;
	}

	/**
	 * Every variation of a variable product: options (label => value, '' for "any"), price text, stock.
	 * Used by the AI for "do you have it in M?" and to say the price of a particular size or colour.
	 */
	public static function variations( $p, $limit = 40 ) {
		if ( ! $p || ! $p->is_type( 'variable' ) ) {
			return array();
		}
		$fmt = function ( $v ) {
			return trim( html_entity_decode( wp_strip_all_tags( wc_price( $v ) ), ENT_QUOTES, 'UTF-8' ) );
		};
		$out = array();
		foreach ( $p->get_children() as $vid ) {
			$v = wc_get_product( $vid );
			if ( ! $v || ! is_a( $v, 'WC_Product_Variation' ) || 'publish' !== $v->get_status() ) {
				continue;
			}
			$opts = array();
			foreach ( $v->get_attributes() as $name => $value ) {
				$label = html_entity_decode( wc_attribute_label( $name, $p ), ENT_QUOTES, 'UTF-8' );
				if ( '' !== (string) $value && taxonomy_exists( $name ) ) {
					$term  = get_term_by( 'slug', $value, $name );
					$value = $term ? $term->name : $value;
				}
				$opts[ $label ] = html_entity_decode( (string) $value, ENT_QUOTES, 'UTF-8' );
			}
			$row = array(
				'variation_id' => (int) $vid,
				'options'      => $opts,
				'price'        => '' !== (string) $v->get_price() ? $fmt( wc_get_price_to_display( $v ) ) : '',
				'in_stock'     => $v->is_in_stock() && $v->is_purchasable(),
			);
			if ( $v->managing_stock() && null !== $v->get_stock_quantity() ) {
				$row['stock_quantity'] = (int) $v->get_stock_quantity();
			}
			$out[] = $row;
			if ( count( $out ) >= $limit ) {
				break;
			}
		}
		return $out;
	}

	/** XS, S, M, L, XL, XXL, 3XL… and numbers in order; anything else keeps the shop's order after them. */
	public static function sort_sizes( array $values ) {
		$rank = function ( $v ) {
			$s = strtoupper( preg_replace( '/[^a-z0-9.]/i', '', (string) $v ) );
			if ( preg_match( '/^(\d*)X*S$/', $s ) || preg_match( '/^(\d+)XS$/', $s ) ) {
				$x = preg_match( '/^(\d+)XS$/', $s, $m ) ? (int) $m[1] : substr_count( $s, 'X' );
				return 100 - $x; // XS 99, XXS 98… then S 100
			}
			if ( 'M' === $s ) {
				return 101;
			}
			if ( preg_match( '/^(\d*)X*L$/', $s ) ) {
				$x = preg_match( '/^(\d+)XL$/', $s, $m ) ? (int) $m[1] : substr_count( $s, 'X' );
				return 102 + $x; // L 102, XL 103, XXL 104…
			}
			if ( is_numeric( $s ) ) {
				return 1000 + (float) $s;
			}
			return null;
		};
		$known = array();
		$other = array();
		foreach ( $values as $i => $v ) {
			$r = $rank( $v );
			if ( null === $r ) {
				$other[] = $v;
			} else {
				$known[] = array( $r, $i, $v );
			}
		}
		usort( $known, function ( $a, $b ) { return $a[0] === $b[0] ? $a[1] - $b[1] : ( $a[0] < $b[0] ? -1 : 1 ); } );
		return array_merge( array_map( function ( $k ) { return $k[2]; }, $known ), $other );
	}

	/** Short text of the options for a product card, e.g. array( 'Size: XS, S, M, L, XL', 'Colour: Blue, Black' ). */
	public static function options_text( $p, $max_values = 8 ) {
		$lines = array();
		foreach ( self::options( $p ) as $label => $values ) {
			$shown = array_slice( $values, 0, $max_values );
			$lines[] = array( 'label' => $label, 'values' => implode( ', ', $shown ) . ( count( $values ) > $max_values ? '…' : '' ) );
			if ( count( $lines ) >= 3 ) {
				break;
			}
		}
		return $lines;
	}

	/** array( current price text, regular price text when on sale or '' ), with tax shown as the shop shows it. */
	private static function prices( $p ) {
		$fmt = function ( $v ) {
			return trim( html_entity_decode( wp_strip_all_tags( wc_price( $v ) ), ENT_QUOTES, 'UTF-8' ) );
		};
		if ( $p->is_type( 'variable' ) ) {
			$min = $p->get_variation_price( 'min', true );
			$max = $p->get_variation_price( 'max', true );
			return array( (string) $min === (string) $max ? $fmt( $min ) : $fmt( $min ) . ' - ' . $fmt( $max ), '' );
		}
		$price   = wc_get_price_to_display( $p );
		$regular = '';
		if ( $p->is_on_sale() && '' !== (string) $p->get_regular_price() ) {
			$reg = wc_get_price_to_display( $p, array( 'price' => $p->get_regular_price() ) );
			if ( (float) $reg > (float) $price ) {
				$regular = $fmt( $reg );
			}
		}
		return array( $fmt( $price ), $regular );
	}

	/**
	 * Product cards to show under an AI answer: products the AI looked up (search or details) that the
	 * answer, or the visitor's question, refers to by name or model number (e.g. "S90C"). At most 3.
	 *
	 * @param array  $found    id => 'search' | 'details' (from AIBA_Tools).
	 * @param string $reply    The AI's answer.
	 * @param string $question The visitor's message.
	 */
	public static function for_reply( array $found, $reply, $question ) {
		if ( ! $found || ! AIBA_Knowledge::has_woocommerce() || ! function_exists( 'wc_get_product' ) ) {
			return array();
		}
		$picked = array();
		foreach ( array( self::norm( $reply ), self::norm( $question ) ) as $text ) {
			foreach ( array_keys( $found ) as $id ) {
				if ( isset( $picked[ $id ] ) ) {
					continue;
				}
				$p = wc_get_product( $id );
				if ( $p && self::mentions( $text, $p->get_name() ) ) {
					$picked[ $id ] = $p;
				}
			}
		}
		// A product the AI opened in detail is shown even when the answer doesn't name it exactly.
		if ( ! $picked ) {
			foreach ( $found as $id => $how ) {
				$p = 'details' === $how ? wc_get_product( $id ) : null;
				if ( $p ) {
					$picked[ $id ] = $p;
				}
			}
		}
		$cards = array();
		foreach ( $picked as $p ) {
			$card = self::card( $p, true );
			if ( $card ) {
				$cards[] = $card;
			}
			if ( count( $cards ) >= self::COUNT ) {
				break;
			}
		}
		return (array) apply_filters( 'aiba_reply_products', $cards, $reply, $question );
	}

	/**
	 * "You may also like" under an answer: products related to the answer's first product (WooCommerce's own
	 * related products: same category or tags), then other products the AI found. 3 when the answer shows one
	 * product, otherwise 2. Never repeats the answer's products; out-of-stock and hidden products are skipped.
	 */
	public static function related( array $cards, array $found ) {
		if ( ! $cards || ! AIBA_Settings::get( 'show_related' ) || ! function_exists( 'wc_get_related_products' ) ) {
			return array();
		}
		$want = 1 === count( $cards ) ? 3 : 2;
		$skip = array();
		foreach ( $cards as $c ) {
			$skip[] = (int) $c['id'];
		}
		$ids = array_map( 'intval', (array) wc_get_related_products( (int) $cards[0]['id'], 12, $skip ) );
		foreach ( array_keys( $found ) as $id ) {
			$ids[] = (int) $id;
		}
		$out = array();
		foreach ( array_unique( $ids ) as $id ) {
			if ( in_array( $id, $skip, true ) ) {
				continue;
			}
			$card = self::card( wc_get_product( $id ) );
			if ( $card ) {
				$out[]  = $card;
				$skip[] = $id;
			}
			if ( count( $out ) >= $want ) {
				break;
			}
		}
		return (array) apply_filters( 'aiba_related_products', $out, $cards );
	}

	/** Lower-case words separated by single spaces, with a space at each end (for whole-word matching). */
	private static function norm( $text ) {
		$text = html_entity_decode( wp_strip_all_tags( (string) $text ), ENT_QUOTES, 'UTF-8' );
		$text = function_exists( 'mb_strtolower' ) ? mb_strtolower( $text, 'UTF-8' ) : strtolower( $text );
		return ' ' . trim( preg_replace( '/[^\p{L}\p{N}]+/u', ' ', $text ) ) . ' ';
	}

	/**
	 * Does the text refer to this product? Uses the short name (before " — ", "," or "(").
	 * If the name has a model number (letters + digits, e.g. S90C, RV2300), that number decides;
	 * otherwise most of the name's words must appear.
	 */
	private static function mentions( $text, $name ) {
		$parts = preg_split( '/\s+[\x{2014}\x{2013}-]\s+|,|\(/u', html_entity_decode( (string) $name, ENT_QUOTES, 'UTF-8' ) );
		$stop  = array( 'the', 'and', 'with', 'for', 'of', 'in', 'by', 'to' );
		$words = array();
		foreach ( explode( ' ', trim( self::norm( $parts[0] ) ) ) as $w ) {
			if ( strlen( $w ) >= 2 && ! in_array( $w, $stop, true ) ) {
				$words[ $w ] = true;
			}
		}
		$words = array_keys( $words );
		if ( ! $words ) {
			return false;
		}
		$generic = '/^(\d+(k|g|p|hz|gb|tb|mp|w|mah|in|mm|cm|ml|l|kg)|usb.*|wifi)$/';
		$models  = array();
		foreach ( $words as $w ) {
			if ( strlen( $w ) >= 3 && preg_match( '/\p{L}/u', $w ) && preg_match( '/\d/', $w ) && ! preg_match( $generic, $w ) ) {
				$models[] = $w;
			}
		}
		if ( $models ) {
			foreach ( $models as $m ) {
				if ( false !== strpos( $text, ' ' . $m . ' ' ) ) {
					return true;
				}
			}
			return false;
		}
		$hit = 0;
		foreach ( $words as $w ) {
			if ( false !== strpos( $text, ' ' . $w . ' ' ) ) {
				$hit++;
			}
		}
		return $hit >= 2 && $hit / count( $words ) >= 0.6;
	}

	/** URLs the chat uses to add to the cart and to link to the cart / checkout. */
	public static function cart_config() {
		return array(
			'ajax'     => class_exists( 'WC_AJAX' ) ? WC_AJAX::get_endpoint( 'add_to_cart' ) : '',
			'cart'     => wc_get_cart_url(),
			'checkout' => wc_get_checkout_url(),
			'count'    => ( function_exists( 'WC' ) && WC()->cart ) ? (int) WC()->cart->get_cart_contents_count() : 0,
		);
	}
}