<?php
/**
 * Base class for AI providers. Each provider converts the plugin's neutral
 * conversation format to its own API format, so switching provider is just a setting.
 *
 * Neutral message format:
 *   array( 'role' => 'user',      'content' => 'text' )
 *   array( 'role' => 'assistant', 'content' => 'text', 'tool_calls' => array( array( 'id', 'name', 'args' ) ), '_raw' => provider-specific )
 *   array( 'role' => 'tool',      'tool_call_id' => '...', 'name' => 'tool_name', 'content' => 'json string' )
 *
 * complete() returns array( 'text' => string, 'tool_calls' => array, '_raw' => mixed ) or WP_Error.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

abstract class AIBA_Provider {

	/** @var string */
	public $id;
	/** @var string */
	protected $key;
	/** @var string */
	protected $model;

	/** @var float microtime() by which an answer is needed; requests never wait past it (0 = no limit). */
	public $deadline = 0.0;

	/** @var int Most seconds to wait for one request (0 = the default). A model that hangs under load is given up on in time to try another. */
	public $call_timeout = 0;

	public function __construct( $key, $model ) {
		$this->key   = (string) $key;
		$this->model = (string) $model;
	}

	/**
	 * @param array $system   array( 'static' => string (cacheable), 'dynamic' => string )
	 * @param array $messages Neutral messages.
	 * @param array $tools    Neutral tool definitions.
	 * @param bool  $no_tools Force a text answer (tools may still be declared).
	 */
	abstract public function complete( array $system, array $messages, array $tools, $no_tools = false );

	/** @return string[]|WP_Error */
	abstract public function list_models();

	abstract public function label();

	public function model() {
		return $this->model;
	}

	/**
	 * Most characters of website knowledge this provider should receive.
	 * Groq's free tier has small per-minute token limits, so it gets less.
	 */
	public function max_knowledge_chars() {
		$limit = (int) AIBA_Settings::get( 'max_knowledge_chars' );
		if ( 'groq' === $this->id ) {
			$limit = min( $limit, 3000 ); // Free tier: 8,000 tokens per minute and 200,000 per day per model; a product question takes two requests.
		}
		return (int) apply_filters( 'aiba_max_knowledge_chars', $limit, $this->id );
	}

	/**
	 * Send less with each request (a shorter conversation and shorter search results). Groq's free tier counts
	 * every token against small per-minute and daily limits, so it gets compact requests.
	 */
	public function compact() {
		return (bool) apply_filters( 'aiba_compact_requests', 'groq' === $this->id, $this->id );
	}

	/**
	 * Build a provider from saved settings. Returns null when it has no API key.
	 *
	 * @param string      $id
	 * @param string|null $key   Override key (used by the "Test" button before saving).
	 * @param string|null $model Override model.
	 * @return AIBA_Provider|null
	 */
	public static function make( $id, $key = null, $model = null ) {
		$key   = ( null !== $key && '' !== $key ) ? $key : AIBA_Settings::get_key( $id );
		$model = ( null !== $model && '' !== $model ) ? $model : AIBA_Settings::get( $id . '_model' );
		if ( ! $key ) {
			return null;
		}
		switch ( $id ) {
			case 'gemini':
				return new AIBA_Provider_Gemini( $key, $model );
			case 'claude':
				return new AIBA_Provider_Claude( $key, $model );
			case 'openai':
				return new AIBA_Provider_OpenAI( $key, $model, 'openai' );
			case 'groq':
				return new AIBA_Provider_OpenAI( $key, $model, 'groq' );
		}
		return null;
	}

	public static function base_url( $id ) {
		$defaults = array(
			'gemini' => 'https://generativelanguage.googleapis.com',
			'claude' => 'https://api.anthropic.com',
			'openai' => 'https://api.openai.com/v1',
			'groq'   => 'https://api.groq.com/openai/v1',
		);
		$url = isset( $defaults[ $id ] ) ? $defaults[ $id ] : '';
		return untrailingslashit( apply_filters( 'aiba_api_base_url', $url, $id ) );
	}

	/**
	 * HTTP helper. Returns decoded JSON array or WP_Error (error data contains the HTTP status).
	 */
	protected function request( $method, $url, array $headers, $body = null, $timeout = 45 ) {
		if ( $this->call_timeout > 0 ) {
			$timeout = min( $timeout, $this->call_timeout );
		}
		if ( $this->deadline > 0 ) {
			$timeout = min( $timeout, max( 5, (int) ceil( $this->deadline - microtime( true ) ) ) );
		}
		$args = array(
			'method'  => $method,
			'headers' => $headers,
			'timeout' => $timeout,
		);
		if ( null !== $body ) {
			$args['headers']['Content-Type'] = 'application/json';
			$args['body']                    = wp_json_encode( $body );
		}
		$res = wp_remote_request( $url, $args );
		if ( is_wp_error( $res ) ) {
			// No answer in time (e.g. a model overloaded at the provider): status 408, so another model is tried.
			$timed_out = (bool) preg_match( '/timed out|cURL error 28/i', $res->get_error_message() );
			return new WP_Error( 'aiba_http', $this->label() . ': ' . ( $timed_out ? sprintf( 'no answer within %d seconds (the model may be overloaded).', $timeout ) : $res->get_error_message() ), array( 'status' => $timed_out ? 408 : 0 ) );
		}
		$code = (int) wp_remote_retrieve_response_code( $res );
		$raw  = wp_remote_retrieve_body( $res );
		$data = json_decode( $raw, true );
		if ( $code < 200 || $code >= 300 ) {
			$msg = '';
			if ( is_array( $data ) ) {
				if ( isset( $data['error']['message'] ) ) {
					$msg = $data['error']['message'];
				} elseif ( isset( $data['error'] ) && is_string( $data['error'] ) ) {
					$msg = $data['error'];
				} elseif ( isset( $data['message'] ) ) {
					$msg = $data['message'];
				}
			}
			if ( '' === $msg ) {
				$msg = substr( wp_strip_all_tags( (string) $raw ), 0, 300 );
			}
			return new WP_Error( 'aiba_api', sprintf( '%s error %d: %s', $this->label(), $code, $msg ), array( 'status' => $code ) );
		}
		if ( ! is_array( $data ) ) {
			return new WP_Error( 'aiba_api', $this->label() . ': unexpected response from the API.', array( 'status' => $code ) );
		}
		return $data;
	}

	/**
	 * POST with optional "speed" settings (e.g. lower thinking effort). Newer models answer faster
	 * with them; if a model rejects them (HTTP 400 naming the field), retry once without them.
	 *
	 * @param array  $body     Request body without the optional settings.
	 * @param array  $optional Optional top-level fields to merge in (may be nested arrays).
	 * @param string $needle   Word that appears in the API's error message when the field is rejected.
	 */
	protected function post_with_optional( $url, array $headers, array $body, array $optional, $needle ) {
		$skip_key = 'aiba_noopt_' . md5( $this->id . '|' . $this->model );
		if ( ! $optional || get_transient( $skip_key ) ) {
			return $this->request( 'POST', $url, $headers, $body );
		}
		$data = $this->request( 'POST', $url, $headers, array_replace_recursive( $body, $optional ) );
		if ( is_wp_error( $data ) ) {
			$err = $data->get_error_data();
			if ( is_array( $err ) && isset( $err['status'] ) && 400 === (int) $err['status'] && false !== stripos( $data->get_error_message(), $needle ) ) {
				set_transient( $skip_key, 1, DAY_IN_SECONDS ); // Remember, so later questions don't pay for a failed attempt.
				return $this->request( 'POST', $url, $headers, $body );
			}
		}
		return $data;
	}

	/** Join the cacheable and per-request system prompt parts. */
	protected function system_text( array $system ) {
		$text = isset( $system['static'] ) ? $system['static'] : '';
		if ( ! empty( $system['dynamic'] ) ) {
			$text .= "\n\n" . $system['dynamic'];
		}
		return $text;
	}

	/** Make sure JSON-encoding produces {} rather than [] for empty argument objects. */
	protected static function obj( $value ) {
		if ( is_array( $value ) && ! $value ) {
			return new stdClass();
		}
		return $value;
	}

	protected static function new_call_id() {
		return 'call_' . wp_generate_password( 12, false );
	}
}
