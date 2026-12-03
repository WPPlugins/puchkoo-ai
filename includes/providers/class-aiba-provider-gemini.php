<?php
/**
 * Google Gemini (generateContent API).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AIBA_Provider_Gemini extends AIBA_Provider {

	public $id = 'gemini';

	public function label() {
		return 'Gemini';
	}

	public function complete( array $system, array $messages, array $tools, $no_tools = false ) {
		$model = preg_replace( '#^models/#', '', $this->model );
		$url   = self::base_url( 'gemini' ) . '/v1beta/models/' . rawurlencode( $model ) . ':generateContent';

		$body = array(
			'systemInstruction' => array( 'parts' => array( array( 'text' => $this->system_text( $system ) ) ) ),
			'contents'          => $this->convert( $messages ),
			'generationConfig'  => array( 'maxOutputTokens' => 4096 ),
		);
		if ( $tools ) {
			$decls = array();
			foreach ( $tools as $t ) {
				$decls[] = array(
					'name'        => $t['name'],
					'description' => $t['description'],
					'parameters'  => $t['parameters'],
				);
			}
			$body['tools'] = array( array( 'functionDeclarations' => $decls ) );
			if ( $no_tools ) {
				$body['toolConfig'] = array( 'functionCallingConfig' => array( 'mode' => 'NONE' ) );
			}
		}

		// Gemini 3 models think before answering; "low" keeps chat replies quick (retried without it if refused).
		$optional = array();
		if ( preg_match( '/^gemini-([3-9]|\d{2})/', $model ) ) {
			$optional['generationConfig'] = array( 'thinkingConfig' => array( 'thinkingLevel' => 'low' ) );
		}
		$data = $this->post_with_optional( $url, array( 'x-goog-api-key' => $this->key ), $body, $optional, 'think' );
		if ( is_wp_error( $data ) ) {
			return $data;
		}

		if ( empty( $data['candidates'][0]['content']['parts'] ) ) {
			if ( ! empty( $data['promptFeedback']['blockReason'] ) || ( isset( $data['candidates'][0]['finishReason'] ) && 'SAFETY' === $data['candidates'][0]['finishReason'] ) ) {
				return array(
					'text'       => 'Sorry, I can\'t help with that. Is there anything else about our business I can help you with?',
					'tool_calls' => array(),
				);
			}
			$reason = isset( $data['candidates'][0]['finishReason'] ) ? $data['candidates'][0]['finishReason'] : 'no content';
			return new WP_Error( 'aiba_empty', 'Gemini returned an empty answer (' . $reason . ').', array( 'status' => 0 ) );
		}

		$parts = $data['candidates'][0]['content']['parts'];
		$text  = '';
		$calls = array();
		foreach ( $parts as $i => $part ) {
			if ( ! empty( $part['thought'] ) ) {
				continue;
			}
			if ( isset( $part['text'] ) ) {
				$text .= $part['text'];
			}
			if ( isset( $part['functionCall']['name'] ) ) {
				$args    = isset( $part['functionCall']['args'] ) && is_array( $part['functionCall']['args'] ) ? $part['functionCall']['args'] : array();
				$calls[] = array(
					'id'   => isset( $part['functionCall']['id'] ) ? $part['functionCall']['id'] : self::new_call_id(),
					'name' => $part['functionCall']['name'],
					'args' => $args,
				);
				// Keep {} for empty args when this turn is sent back.
				$parts[ $i ]['functionCall']['args'] = self::obj( $args );
			}
		}

		return array(
			'text'       => $text,
			'tool_calls' => $calls,
			// Sent back unchanged on the next step (keeps Gemini's "thought signatures").
			'_raw'       => array( 'provider' => 'gemini', 'parts' => $parts ),
		);
	}

	private function convert( array $messages ) {
		$out = array();
		foreach ( $messages as $m ) {
			if ( 'user' === $m['role'] ) {
				$entry = array( 'role' => 'user', 'parts' => array( array( 'text' => (string) $m['content'] ) ) );
			} elseif ( 'assistant' === $m['role'] ) {
				if ( isset( $m['_raw']['provider'] ) && 'gemini' === $m['_raw']['provider'] ) {
					$parts = $m['_raw']['parts'];
				} else {
					$parts = array();
					if ( '' !== (string) $m['content'] ) {
						$parts[] = array( 'text' => (string) $m['content'] );
					}
					if ( ! empty( $m['tool_calls'] ) ) {
						foreach ( $m['tool_calls'] as $c ) {
							$parts[] = array(
								'functionCall' => array(
									'name' => $c['name'],
									'args' => self::obj( $c['args'] ),
								),
							);
						}
					}
				}
				if ( ! $parts ) {
					continue;
				}
				$entry = array( 'role' => 'model', 'parts' => $parts );
			} elseif ( 'tool' === $m['role'] ) {
				$result = json_decode( (string) $m['content'], true );
				$fr     = array(
					'name'     => $m['name'],
					'response' => array( 'result' => null === $result ? (string) $m['content'] : $result ),
				);
				if ( isset( $m['tool_call_id'] ) && 0 !== strpos( $m['tool_call_id'], 'call_' ) ) {
					$fr['id'] = $m['tool_call_id'];
				}
				$entry = array( 'role' => 'user', 'parts' => array( array( 'functionResponse' => $fr ) ) );
			} else {
				continue;
			}

			$last = count( $out ) - 1;
			if ( $last >= 0 && $out[ $last ]['role'] === $entry['role'] ) {
				$out[ $last ]['parts'] = array_merge( $out[ $last ]['parts'], $entry['parts'] );
			} else {
				$out[] = $entry;
			}
		}
		return $out;
	}

	/**
	 * Speech to text with Gemini. Detects the spoken language by itself and writes it in that language's own
	 * script (Hindi in Devanagari, Tamil in Tamil script, …).
	 *
	 * Gemini answers in JSON ({speech, text}) so a recording without clear speech (room noise, a TV, breathing)
	 * comes back empty. Asked for plain text, it sometimes "heard" a whole made-up question in noise (e.g.
	 * "मुझे एक सर्विस बुक करनी है"), which the assistant then answered.
	 *
	 * @param string $bytes   The recording.
	 * @param string $mime    Its type (audio/webm, audio/mp4, audio/wav …).
	 * @param string $lang    The language the visitor chose in the chat (a hint only).
	 * @param array  $context 'words' => names that may come up (products, brands, the business name).
	 * @return string|WP_Error The words, or '' when nothing was said.
	 */
	public function transcribe( $bytes, $mime, $lang = '', array $context = array() ) {
		$model = preg_replace( '#^models/#', '', $this->model );
		$url   = self::base_url( 'gemini' ) . '/v1beta/models/' . rawurlencode( $model ) . ':generateContent';
		$type  = strtolower( trim( preg_replace( '/;.*$/', '', (string) $mime ) ) );
		if ( '' === $type || 'application/octet-stream' === $type ) {
			$type = 'audio/webm';
		}
		$type = str_replace( array( 'video/', 'audio/x-m4a', 'audio/x-wav', 'audio/wave' ), array( 'audio/', 'audio/m4a', 'audio/wav', 'audio/wav' ), $type );

		$words = isset( $context['words'] ) ? trim( (string) $context['words'] ) : '';
		$lang  = preg_match( '/^[a-z]{2}(-[A-Za-z]{2})?$/', (string) $lang ) ? (string) $lang : '';

		// Settings a model may refuse (an older or a special model): left out from then on for that model.
		$think_key = 'aiba_noopt_' . md5( 'gemini|' . $model . '|stt' );
		$json_key  = 'aiba_nojson_' . md5( 'gemini|' . $model );
		$use_think = (bool) preg_match( '/^gemini-([3-9]|\d{2})/', $model ) && ! get_transient( $think_key );
		$use_json  = ! get_transient( $json_key );

		for ( $try = 0; $try < 3; $try++ ) {
			$none   = $use_json ? 'set speech to false and text to an empty string' : 'return nothing at all';
			$prompt = "You are the speech-to-text engine of a business website's voice assistant. Write down exactly the words spoken in this recording.\n"
				. "- Never invent, guess, complete or summarise words. If there is no clear human speech (only silence, background noise, hum, music, a TV, breathing, a cough or unintelligible sound), {$none}.\n"
				. "- Write each language in its own script: Hindi in Devanagari, Tamil in Tamil script, Bengali in Bengali script, Arabic in Arabic script, and so on. English stays in English. When Hindi and English are mixed, keep the English words (product names, brands, sizes, technical words) in English letters and the rest in Devanagari.\n"
				. "- Do not translate and do not answer the question. Write numbers, prices, quantities, phone numbers and PIN codes as digits.\n"
				. "- Email addresses: always write them the normal way in English letters, even when the rest is in another script. \"ankit at the rate gmail dot com\" or \"अंकित एट द रेट जीमेल डॉट कॉम\" becomes ankit@gmail.com. Spoken \"underscore\", \"dash\" or \"hyphen\", spoken digits and letters spelled one by one go into the address as _, -, digits and joined letters.";
			if ( '' !== $lang ) {
				$prompt .= "\n- The visitor chose " . $lang . ' in the chat. This is only a hint: write whatever language is actually spoken.';
			}
			// Choosing the language by voice: the names to expect, and the assistant's own voice to leave out.
			$pick = isset( $context['pick'] ) ? trim( (string) $context['pick'] ) : '';
			if ( '' !== $pick ) {
				$prompt .= "\n- The visitor was just asked which language they want to chat in. They will most likely say one of these, perhaps in a short sentence: " . $pick . '. Write a language name the way it was said (for example English, Hindi or हिंदी).'
					. "\n- The recording may also contain the assistant's own voice reading that question out: leave it out and write only what the visitor said. If the visitor said nothing, {$none}.";
			}
			if ( '' !== $words ) {
				$prompt .= "\n- Names that may be said (spell them like this when you hear them): " . $words;
			}
			if ( ! $use_json ) {
				$prompt .= "\n- Return only the words that were said, with no quotes or notes.";
			}

			$gen = array(
				'temperature'     => 0,
				'maxOutputTokens' => 2048,
			);
			if ( $use_think ) {
				$gen['thinkingConfig'] = array( 'thinkingLevel' => 'minimal' ); // Writing down words needs no thinking: the fastest answer.
			}
			if ( $use_json ) {
				$gen['responseMimeType'] = 'application/json';
				$gen['responseSchema']   = array(
					'type'             => 'OBJECT',
					'properties'       => array(
						'speech' => array( 'type' => 'BOOLEAN' ),
						'text'   => array( 'type' => 'STRING' ),
					),
					'required'         => array( 'speech', 'text' ),
					'propertyOrdering' => array( 'speech', 'text' ),
				);
			}
			$body = array(
				'contents'         => array(
					array(
						'role'  => 'user',
						'parts' => array(
							array( 'text' => $prompt ),
							array(
								'inlineData' => array(
									'mimeType' => $type,
									'data'     => base64_encode( $bytes ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
								),
							),
						),
					),
				),
				'generationConfig' => $gen,
			);

			$data = $this->request( 'POST', $url, array( 'x-goog-api-key' => $this->key ), $body );
			if ( ! is_wp_error( $data ) ) {
				break;
			}
			$err = $data->get_error_data();
			if ( ! is_array( $err ) || ! isset( $err['status'] ) || 400 !== (int) $err['status'] ) {
				return $data;
			}
			$msg = $data->get_error_message();
			if ( $use_think && false !== stripos( $msg, 'think' ) ) {
				set_transient( $think_key, 1, DAY_IN_SECONDS );
				$use_think = false;
				continue;
			}
			if ( $use_json && preg_match( '/schema|mime|json/i', $msg ) ) {
				set_transient( $json_key, 1, DAY_IN_SECONDS );
				$use_json = false;
				continue;
			}
			return $data;
		}
		if ( is_wp_error( $data ) ) {
			return $data;
		}

		$raw = '';
		foreach ( isset( $data['candidates'][0]['content']['parts'] ) ? $data['candidates'][0]['content']['parts'] : array() as $part ) {
			if ( empty( $part['thought'] ) && isset( $part['text'] ) ) {
				$raw .= $part['text'];
			}
		}
		$raw  = trim( preg_replace( '/^```(?:json)?|```$/m', '', $raw ) );
		$json = ( '' !== $raw && '{' === $raw[0] ) ? json_decode( $raw, true ) : null;
		if ( is_array( $json ) && array_key_exists( 'text', $json ) ) {
			if ( isset( $json['speech'] ) && false === $json['speech'] ) {
				return '';
			}
			$text = (string) $json['text'];
		} elseif ( '' !== $raw && '{' === $raw[0] ) {
			// Cut-off JSON: keep the words that are there.
			if ( preg_match( '/"speech"\s*:\s*false/', $raw ) ) {
				return '';
			}
			$text = preg_match( '/"text"\s*:\s*"((?:[^"\\\\]|\\\\.)*)/u', $raw, $m ) ? json_decode( '"' . rtrim( $m[1], '\\' ) . '"' ) : '';
			$text = is_string( $text ) ? $text : '';
		} else {
			$text = $raw; // The model ignored the JSON format: its words are still the transcription.
		}
		// Remove wrapping quotes (multibyte-safe; never strips the last letter of a Hindi word).
		return trim( preg_replace( '/^[\s"\'“”]+|[\s"\'“”]+$/u', '', $text ) );
	}

	public function list_models() {
		$data = $this->request( 'GET', self::base_url( 'gemini' ) . '/v1beta/models?pageSize=1000', array( 'x-goog-api-key' => $this->key ) );
		if ( is_wp_error( $data ) ) {
			return $data;
		}
		$out = array();
		foreach ( isset( $data['models'] ) ? $data['models'] : array() as $m ) {
			$methods = isset( $m['supportedGenerationMethods'] ) ? (array) $m['supportedGenerationMethods'] : array();
			$name    = preg_replace( '#^models/#', '', isset( $m['name'] ) ? $m['name'] : '' );
			if ( in_array( 'generateContent', $methods, true ) && 0 === strpos( $name, 'gemini' ) && false === strpos( $name, 'image' ) && false === strpos( $name, 'tts' ) ) {
				$out[] = $name;
			}
		}
		sort( $out );
		return $out;
	}
}
