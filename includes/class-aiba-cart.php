<?php
/**
 * The visitor's WooCommerce cart as the chat sees it: loaded in REST requests, and a short summary for the AI.
 * Used by add to cart, changing the cart and the cart reminder (and by add-ons, with the same functions).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AIBA_Cart {

	/** @var bool|null Whether the visitor's cart could be loaded in this request. */
	private static $cart_ok = null;

	/**
	 * Loads the visitor's cart in this request (WordPress REST requests don't load it by default).
	 * A logged-in shopper's cart is left alone when the request isn't logged in (an expired login nonce):
	 * WooCommerce would otherwise start that shopper a new, empty session.
	 */
	public static function load_cart() {
		if ( null !== self::$cart_ok ) {
			return self::$cart_ok;
		}
		self::$cart_ok = false;
		if ( ! function_exists( 'WC' ) || ! function_exists( 'wc_load_cart' ) ) {
			return false;
		}
		$cookie = apply_filters( 'woocommerce_cookie', 'wp_woocommerce_session_' . COOKIEHASH ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own filter for its session cookie name.
		if ( ! is_user_logged_in() && ! empty( $_COOKIE[ $cookie ] ) ) {
			$parts = explode( '||', sanitize_text_field( wp_unslash( $_COOKIE[ $cookie ] ) ) );
			if ( isset( $parts[0] ) && ctype_digit( (string) $parts[0] ) ) {
				return false;
			}
		}
		try {
			if ( null === WC()->cart ) {
				wc_load_cart();
			}
			if ( WC()->cart ) {
				WC()->cart->get_cart();
				self::$cart_ok = true;
			}
		} catch ( \Throwable $e ) {
			self::$cart_ok = false;
		}
		return self::$cart_ok;
	}

	/** Options chosen in the chat for a cart line, e.g. " [Size: M]" (a variation's own name already has them). */
	private static function item_options( $item ) {
		if ( empty( $item['aiba_options'] ) || ! is_array( $item['aiba_options'] ) ) {
			return '';
		}
		$out = array();
		foreach ( $item['aiba_options'] as $label => $value ) {
			$out[] = $label . ': ' . $value;
		}
		return ' [' . implode( ', ', $out ) . ']';
	}

	/** The cart in a few lines for the AI: array( 'count', 'items', 'subtotal' ), or null. */
	public static function cart_summary() {
		if ( ! self::load_cart() ) {
			return null;
		}
		$items = array();
		$count = 0;
		$sub   = 0.0;
		foreach ( WC()->cart->get_cart() as $item ) {
			$p = isset( $item['data'] ) ? $item['data'] : null;
			if ( ! $p instanceof WC_Product ) {
				continue;
			}
			$qty    = (int) $item['quantity'];
			$line   = isset( $item['line_subtotal'] ) ? (float) $item['line_subtotal'] : 0.0;
			$line   = $line > 0 ? $line : (float) $p->get_price() * $qty;
			$count += $qty;
			$sub   += $line;
			$items[] = html_entity_decode( wp_strip_all_tags( $p->get_name() ), ENT_QUOTES, 'UTF-8' ) . self::item_options( $item ) . ' (quantity ' . $qty . '): ' . self::money( $line );
		}
		return array(
			'count'    => $count,
			'items'    => array_slice( $items, 0, 10 ),
			'subtotal' => self::money( $sub ),
		);
	}

	private static function money( $amount ) {
		return trim( html_entity_decode( wp_strip_all_tags( wc_price( $amount ) ), ENT_QUOTES, 'UTF-8' ) );
	}
}
