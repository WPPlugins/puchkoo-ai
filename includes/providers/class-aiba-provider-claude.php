<?php
/**
 * Anthropic Claude (Messages API). Uses prompt caching for the website knowledge,
 * which makes repeated questions much cheaper.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AIBA_Provider_Claude extends AIBA_Provider {

	public $id = 'claude';

	public function label() {
		return 'Claude';
	}

	private function headers() {
		return array(
			'x-api-key'         => $this->key,
			'anthropic-version' => '2023-06-01',
		);
	}

	public function complete( array $system, array $messages, array $tools, $no_tools = false ) {
		$sys = array(
			array(
				'type'          => 'text',
				'text'          => $system['static'],
				'cache_control' => array( 'type' => 'ephemeral' ),
			),
		);
		if ( ! empty( $system['dynamic'] ) ) {
			$sys[] = array(
				'type' => 'text',
				'text' => $system['dynamic'],
			);
		}

		$body = array(
			'model'      => $this->model,
			'max_tokens' => 4096,
			'system'     => $sys,
			'messages'   => $this->convert( $messages ),
		);
		if ( $tools ) {
			$body['tools'] = array();
			foreach ( $tools as $t ) {
				$body['tools'][] = array(
					'name'         => $t['name'],
					'description'  => $t['description'],
					'input_schema' => $t['parameters'],
				);
			}
			if ( $no_tools ) {
				$body['tool_choice'] = array( 'type' => 'none' );
			}
		}

		// Newer Claude models think before answering by default. For short website answers,
		// switching that off makes replies faster and cheaper (retried without it if a model refuses).
		$optional = array();
		if ( preg_match( '/^claude-(haiku|sonnet|opus)-([5-9]|\d{2})/', $this->model ) ) {
			$optional['thinking'] = array( 'type' => 'disabled' );
		}
		$data = $this->post_with_optional( self::base_url( 'claude' ) . '/v1/messages', $this->headers(), $body, $optional, 'thinking' );
		if ( is_wp_error( $data ) ) {
			return $data;
		}

		$text  = '';
		$calls = array();
		foreach ( isset( $data['content'] ) ? (array) $data['content'] : array() as $block ) {
			if ( isset( $block['type'] ) && 'text' === $block['type'] ) {
				$text .= $block['text'];
			} elseif ( isset( $block['type'] ) && 'tool_use' === $block['type'] ) {
				$calls[] = array(
					'id'   => $block['id'],
					'name' => $block['name'],
					'args' => isset( $block['input'] ) && is_array( $block['input'] ) ? $block['input'] : array(),
				);
			}
		}
		// Keep Claude's own blocks (including any "thinking" blocks) to send back unchanged after tool calls.
		$raw = array();
		foreach ( isset( $data['content'] ) ? (array) $data['content'] : array() as $block ) {
			if ( isset( $block['type'] ) && 'tool_use' === $block['type'] ) {
				$block['input'] = self::obj( isset( $block['input'] ) ? $block['input'] : array() );
			}
			$raw[] = $block;
		}
		return array(
			'text'       => $text,
			'tool_calls' => $calls,
			'_raw'       => array( 'provider' => 'claude', 'content' => $raw ),
		);
	}

	private function convert( array $messages ) {
		$out = array();
		foreach ( $messages as $m ) {
			if ( 'user' === $m['role'] ) {
				$entry = array(
					'role'    => 'user',
					'content' => array( array( 'type' => 'text', 'text' => (string) $m['content'] ) ),
				);
			} elseif ( 'assistant' === $m['role'] && isset( $m['_raw']['provider'] ) && 'claude' === $m['_raw']['provider'] ) {
				$entry = array( 'role' => 'assistant', 'content' => $m['_raw']['content'] );
			} elseif ( 'assistant' === $m['role'] ) {
				$blocks = array();
				if ( '' !== trim( (string) $m['content'] ) ) {
					$blocks[] = array( 'type' => 'text', 'text' => (string) $m['content'] );
				}
				if ( ! empty( $m['tool_calls'] ) ) {
					foreach ( $m['tool_calls'] as $c ) {
						$blocks[] = array(
							'type'  => 'tool_use',
							'id'    => $c['id'],
							'name'  => $c['name'],
							'input' => self::obj( $c['args'] ),
						);
					}
				}
				if ( ! $blocks ) {
					continue;
				}
				$entry = array( 'role' => 'assistant', 'content' => $blocks );
			} elseif ( 'tool' === $m['role'] ) {
				$entry = array(
					'role'    => 'user',
					'content' => array(
						array(
							'type'        => 'tool_result',
							'tool_use_id' => $m['tool_call_id'],
							'content'     => (string) $m['content'],
						),
					),
				);
			} else {
				continue;
			}

			$last = count( $out ) - 1;
			if ( $last >= 0 && $out[ $last ]['role'] === $entry['role'] ) {
				$out[ $last ]['content'] = array_merge( $out[ $last ]['content'], $entry['content'] );
			} else {
				$out[] = $entry;
			}
		}
		return $out;
	}

	public function list_models() {
		$data = $this->request( 'GET', self::base_url( 'claude' ) . '/v1/models?limit=100', $this->headers() );
		if ( is_wp_error( $data ) ) {
			return $data;
		}
		$out = array();
		foreach ( isset( $data['data'] ) ? $data['data'] : array() as $m ) {
			if ( ! empty( $m['id'] ) ) {
				$out[] = $m['id'];
			}
		}
		return $out;
	}
}
