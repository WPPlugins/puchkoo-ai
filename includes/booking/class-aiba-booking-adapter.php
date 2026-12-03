<?php
/**
 * Base class for booking-system adapters.
 *
 * One adapter per booking plugin. The core (AIBA_Booking) talks only to this
 * interface, so a new booking plugin is one small file.
 *
 * All times are site-local ("Y-m-d H:i", wp_timezone()).
 *
 * @package AI_Business_Assistant
 */

defined( 'ABSPATH' ) || exit;

abstract class AIBA_Booking_Adapter {

	/** Short id, e.g. 'ssa'. */
	public $id = '';

	/** Human name of the booking plugin. */
	public $label = '';

	/** True when the booking plugin is installed and loaded. */
	abstract public function active();

	/**
	 * Bookable services.
	 *
	 * @return array[] Each: array(
	 *   'id'          => string,
	 *   'name'        => string,
	 *   'duration'    => int minutes,
	 *   'price'       => string ('' when free / unknown, otherwise plain text like "50.00 USD"),
	 *   'description' => string (plain text, short),
	 *   'staff'       => array( array( 'id' => string, 'name' => string ) ),  // empty when the plugin has no staff
	 *   'fields'      => array( array( 'key' => 'name|first_name|last_name|email|phone|notes|<custom>', 'label' => string, 'required' => bool, 'type' => 'text|email|tel|textarea|select', 'options' => array() ) ),
	 *   'url'         => string (page with this plugin's booking form, '' if unknown),
	 * )
	 */
	abstract public function services();

	/**
	 * Free start times.
	 *
	 * @param string $service_id Service id from services().
	 * @param string $from       First day, Y-m-d (site-local).
	 * @param string $to         Last day, Y-m-d (site-local, inclusive).
	 * @param string $staff_id   Optional staff id ('' = any).
	 * @return array[] Each: array( 'start' => 'Y-m-d H:i', 'end' => 'Y-m-d H:i', 'staff' => string ), sorted by start.
	 */
	abstract public function times( $service_id, $from, $to, $staff_id = '' );

	/**
	 * Create the booking in the booking plugin, exactly like its own form does
	 * (its notifications, statuses and rules apply).
	 *
	 * @param string $service_id Service id.
	 * @param string $start      'Y-m-d H:i' site-local, one of times().
	 * @param array  $customer   name, first_name, last_name, email, phone, notes, extra => array( label => value ).
	 * @param string $staff_id   Optional staff id.
	 * @return array array( 'ok' => bool, 'id' => string, 'status' => 'booked|pending', 'message' => string, 'error' => string )
	 */
	abstract public function book( $service_id, $start, array $customer, $staff_id = '' );

	/** Cheap string that changes when services / staff / hours change. */
	public function signature() {
		return '';
	}

	/* ---------- helpers for adapters ---------- */

	protected function tz() {
		return wp_timezone();
	}

	/** 'Y-m-d H:i' site-local → DateTimeImmutable (site tz). */
	protected function local( $ymd_hi ) {
		try {
			return new DateTimeImmutable( $ymd_hi, $this->tz() );
		} catch ( Exception $e ) {
			return null;
		}
	}

	/** Any timestamp / UTC string → 'Y-m-d H:i' site-local. */
	protected function to_local( $value, $utc = true ) {
		try {
			$d = is_numeric( $value ) ? ( new DateTimeImmutable( '@' . (int) $value ) ) : new DateTimeImmutable( $value, $utc ? new DateTimeZone( 'UTC' ) : $this->tz() );
			return $d->setTimezone( $this->tz() )->format( 'Y-m-d H:i' );
		} catch ( Exception $e ) {
			return '';
		}
	}

	/** Split a full name into first / last. */
	protected function split_name( array $c ) {
		$first = isset( $c['first_name'] ) ? trim( $c['first_name'] ) : '';
		$last  = isset( $c['last_name'] ) ? trim( $c['last_name'] ) : '';
		if ( '' === $first && ! empty( $c['name'] ) ) {
			$parts = preg_split( '/\s+/', trim( $c['name'] ), 2 );
			$first = $parts[0];
			$last  = isset( $parts[1] ) ? $parts[1] : $last;
		}
		return array( $first, $last );
	}

	protected function full_name( array $c ) {
		if ( ! empty( $c['name'] ) ) {
			return trim( $c['name'] );
		}
		list( $f, $l ) = $this->split_name( $c );
		return trim( $f . ' ' . $l );
	}

	protected function plain( $html, $max = 220 ) {
		$t = trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( (string) $html ) ) );
		return function_exists( 'mb_substr' ) && mb_strlen( $t ) > $max ? rtrim( mb_substr( $t, 0, $max - 1 ) ) . '…' : $t;
	}

	protected function money( $amount ) {
		$amount = (float) $amount;
		if ( $amount <= 0 ) {
			return '';
		}
		if ( function_exists( 'wc_price' ) ) {
			return html_entity_decode( wp_strip_all_tags( wc_price( $amount ) ), ENT_QUOTES, 'UTF-8' );
		}
		return number_format_i18n( $amount, 2 );
	}

	/** First published page whose content holds one of the given shortcodes / blocks / strings. */
	protected function page_with( array $needles ) {
		global $wpdb;
		$like = array();
		foreach ( $needles as $n ) {
			$like[] = $wpdb->prepare( 'post_content LIKE %s', '%' . $wpdb->esc_like( $n ) . '%' );
		}
		$id = $wpdb->get_var( "SELECT ID FROM {$wpdb->posts} WHERE post_status='publish' AND post_type IN ('page','post') AND (" . implode( ' OR ', $like ) . ') ORDER BY post_type=\'page\' DESC, ID ASC LIMIT 1' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- each LIKE condition above is built with $wpdb->prepare().
		if ( ! $id ) {
			$meta = array();
			foreach ( $needles as $n ) {
				$meta[] = $wpdb->prepare( 'pm.meta_value LIKE %s', '%' . $wpdb->esc_like( str_replace( '"', '\\"', $n ) ) . '%' );
			}
			$id = $wpdb->get_var( "SELECT p.ID FROM {$wpdb->postmeta} pm JOIN {$wpdb->posts} p ON p.ID=pm.post_id WHERE pm.meta_key='_elementor_data' AND p.post_status='publish' AND (" . implode( ' OR ', $meta ) . ') LIMIT 1' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- each LIKE condition above is built with $wpdb->prepare().
		}
		return $id ? get_permalink( $id ) : '';
	}

	/** Standard customer fields: name + email + phone (+ notes). */
	protected function default_fields( $phone_required = false, $split = false ) {
		$f = array();
		if ( $split ) {
			$f[] = array( 'key' => 'first_name', 'label' => __( 'First name', 'puchkoo-ai' ), 'required' => true, 'type' => 'text', 'options' => array() );
			$f[] = array( 'key' => 'last_name', 'label' => __( 'Last name', 'puchkoo-ai' ), 'required' => false, 'type' => 'text', 'options' => array() );
		} else {
			$f[] = array( 'key' => 'name', 'label' => __( 'Name', 'puchkoo-ai' ), 'required' => true, 'type' => 'text', 'options' => array() );
		}
		$f[] = array( 'key' => 'email', 'label' => __( 'Email', 'puchkoo-ai' ), 'required' => true, 'type' => 'email', 'options' => array() );
		$f[] = array( 'key' => 'phone', 'label' => __( 'Phone', 'puchkoo-ai' ), 'required' => (bool) $phone_required, 'type' => 'tel', 'options' => array() );
		return $f;
	}

	protected function fail( $error ) {
		return array( 'ok' => false, 'id' => '', 'status' => '', 'message' => '', 'error' => (string) $error );
	}

	protected function done( $id, $status = 'booked', $message = '' ) {
		return array( 'ok' => true, 'id' => (string) $id, 'status' => $status, 'message' => (string) $message, 'error' => '' );
	}
}
