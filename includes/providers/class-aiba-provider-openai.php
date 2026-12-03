<?php
/**
 * OpenAI Chat Completions API. Also used for Groq, which offers the same API format.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AIBA_Provider_OpenAI extends AIBA_Provider {

	public $id = 'openai';

	public function __construct( $key, $model, $id = 'openai' ) {
		parent::__construct( $key, $model );
		$this->id = 'groq' === $id ? 'groq' : 'openai';
	}

	public function label() {
		return 'groq' === $this->id ? 'Groq' : 'OpenAI';
	}

	private function headers() {
		return array( 'Authorization' => 'Bearer ' . $this->key );
	}

	public function complete( array $system, array $messages, array $tools, $no_tools = false ) {
		$msgs = array_merge(
			array( array( 'role' => 'system', 'content' => $this->system_text( $system ) ) ),
			$this->convert( $messages )
		);
		$body = array(
			'model'                 => $this->model,
			'messages'              => $msgs,
			'max_completion_tokens' => 'groq' === $this->id ? 1200 : 2500, // Chat answers are short; Groq counts this towards its per-minute limit.
		);
		if ( $tools ) {
			$body['tools'] = array();
			foreach ( $tools as $t ) {
				$body['tools'][] = array(
					'type'     => 'function',
					'function' => array(
						'name'        => $t['name'],
						'description' => $t['description'],
						'parameters'  => self::nullable_optional( $t['parameters'] ),
					),
				);
			}
			$body['tool_choice'] = $no_tools ? 'none' : 'auto';
		}

		// Reasoning models think before answering; keep that short for a fast chat reply (retried without it if refused).
		$optional = array();
		if ( 'openai' === $this->id && preg_match( '/^(gpt-([5-9]|\d{2})|o\d)/', $this->model ) ) {
			$optional['reasoning_effort'] = 'low';
		} elseif ( 'groq' === $this->id && false !== strpos( $this->model, 'gpt-oss' ) ) {
			$optional['reasoning_effort'] = 'low';
		}
		$data = $this->post_with_optional( self::base_url( $this->id ) . '/chat/completions', $this->headers(), $body, $optional, 'reasoning' );
		if ( is_wp_error( $data ) ) {
			return $data;
		}
		if ( ! isset( $data['choices'][0]['message'] ) ) {
			return new WP_Error( 'aiba_empty', $this->label() . ' returned an empty answer.', array( 'status' => 0 ) );
		}
		$msg   = $data['choices'][0]['message'];
		$calls = array();
		if ( ! empty( $msg['tool_calls'] ) ) {
			foreach ( $msg['tool_calls'] as $c ) {
				if ( empty( $c['function']['name'] ) ) {
					continue;
				}
				$args    = json_decode( isset( $c['function']['arguments'] ) ? (string) $c['function']['arguments'] : '', true );
				$calls[] = array(
					'id'   => ! empty( $c['id'] ) ? $c['id'] : self::new_call_id(),
					'name' => $c['function']['name'],
					'args' => is_array( $args ) ? $args : array(),
				);
			}
		}
		return array(
			// Some open models put their thinking in <think>…</think>; visitors never see it.
			'text'       => isset( $msg['content'] ) && is_string( $msg['content'] ) ? trim( preg_replace( '#<think>.*?</think>#s', '', $msg['content'] ) ) : '',
			'tool_calls' => $calls,
		);
	}

	/**
	 * Some models (e.g. gpt-oss on Groq) send null for optional parameters, and the API then rejects the call
	 * ("expected number, but got null"). Allow null for every optional parameter; the tools treat null as "not given".
	 */
	private static function nullable_optional( $schema ) {
		if ( empty( $schema['properties'] ) || ! is_array( $schema['properties'] ) ) {
			return $schema;
		}
		$required = isset( $schema['required'] ) ? (array) $schema['required'] : array();
		foreach ( $schema['properties'] as $name => $prop ) {
			if ( in_array( $name, $required, true ) || empty( $prop['type'] ) || ! is_string( $prop['type'] ) ) {
				continue;
			}
			$schema['properties'][ $name ]['type'] = array( $prop['type'], 'null' );
		}
		return $schema;
	}

	private function convert( array $messages ) {
		$out = array();
		foreach ( $messages as $m ) {
			if ( 'user' === $m['role'] ) {
				$out[] = array( 'role' => 'user', 'content' => (string) $m['content'] );
			} elseif ( 'assistant' === $m['role'] ) {
				$entry = array(
					'role'    => 'assistant',
					'content' => (string) $m['content'],
				);
				if ( ! empty( $m['tool_calls'] ) ) {
					$entry['tool_calls'] = array();
					foreach ( $m['tool_calls'] as $c ) {
						$entry['tool_calls'][] = array(
							'id'       => $c['id'],
							'type'     => 'function',
							'function' => array(
								'name'      => $c['name'],
								'arguments' => wp_json_encode( self::obj( $c['args'] ) ),
							),
						);
					}
				}
				$out[] = $entry;
			} elseif ( 'tool' === $m['role'] ) {
				$out[] = array(
					'role'         => 'tool',
					'tool_call_id' => $m['tool_call_id'],
					'content'      => (string) $m['content'],
				);
			}
		}
		return $out;
	}

	public function list_models() {
		$data = $this->request( 'GET', self::base_url( $this->id ) . '/models', $this->headers() );
		if ( is_wp_error( $data ) ) {
			return $data;
		}
		$out = array();
		foreach ( isset( $data['data'] ) ? $data['data'] : array() as $m ) {
			$id = isset( $m['id'] ) ? $m['id'] : '';
			if ( '' === $id || preg_match( '/(whisper|tts|audio|realtime|transcribe|embedding|image|dall-e|moderation|guard|search|davinci|babbage|codex|computer-use|orpheus|playai)/i', $id ) ) {
				continue;
			}
			if ( 'openai' === $this->id && ! preg_match( '/^(gpt-|o\d|chatgpt)/', $id ) ) {
				continue;
			}
			$out[] = $id;
		}
		sort( $out );
		return $out;
	}
}
