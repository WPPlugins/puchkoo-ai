<?php
/**
 * Forms on the website (contact, booking, quote, enquiry, application…).
 *
 * Every published page, post and header/footer template is searched for forms of Contact Form 7, WPForms, Gravity
 * Forms, Fluent Forms, Ninja Forms, Formidable, Forminator, Elementor Pro and plain HTML forms. Each form's fields
 * (label, type, required, choices) are read from its own HTML, the same HTML visitors see. The assistant knows what
 * each form is for and on which page it is, and gives visitors the link to the right one, where they fill it in.
 * Add-ons can let the assistant fill the forms in (the aiba_forms_signature and aiba_forms_knowledge_text filters).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AIBA_Forms {

	/** @var array Forms on the page the visitor is looking at (sent by the chat widget). */
	private static $page = array();

	public static function enabled() {
		return (bool) AIBA_Settings::get( 'forms_enabled' );
	}

	/** The forms the assistant can fill in: key => form (see discover()). */
	public static function all() {
		$data  = AIBA_Knowledge::get_data();
		$forms = ( is_array( $data ) && isset( $data['forms'] ) && is_array( $data['forms'] ) ) ? $data['forms'] : array();
		foreach ( self::$page as $key => $form ) {
			if ( ! isset( $forms[ $key ] ) ) {
				$forms[ $key ] = $form;
			}
		}
		return $forms;
	}

	public static function get( $key ) {
		$key   = sanitize_key( (string) $key );
		$forms = self::all();
		if ( isset( $forms[ $key ] ) ) {
			return $forms[ $key ];
		}
		// The AI sometimes uses the form's title or its number instead of its key.
		foreach ( $forms as $k => $f ) {
			if ( (string) $f['id'] === $key || sanitize_key( $f['title'] ) === $key || false !== strpos( $k, $key ) ) {
				return $f;
			}
		}
		return null;
	}

	/* ------------------------------------------------------------------ */
	/* Finding the forms                                                   */
	/* ------------------------------------------------------------------ */

	/** Markers of forms in page content and page builder data. */
	private static $markers = array(
		'[contact-form-7', 'wp:contact-form-7', '[wpforms', 'wp:wpforms', '[gravityform', 'wp:gravityforms', '[fluentform', 'fluentfom/guten-block', 'fluentform/guten-block',
		'[ninja_form', 'wp:ninja-forms', '[formidable', 'wp:formidable', '[forminator_form', 'wp:forminator', '<form', '"widgetType":"form"', '"widgetType":"wpforms"',
		'"widgetType":"forminator', '"widgetType":"fluent', '"widgetType":"gravity', '"widgetType":"wpcf7', '"widgetType":"ninja', '"widgetType":"formidable', '\\u003cform',
	);

	/**
	 * Every form shown on a published page, post or header/footer template: key => form.
	 * form: key, plugin, id, title, purpose, pages[], fields[], captcha, upload, steps, submit, locator.
	 */
	public static function discover() {
		global $wpdb;
		$types = array_merge( AIBA_Knowledge::content_types(), array( 'elementor_library', 'elementor-hf', 'wp_template_part', 'wp_block' ) );
		$types = array_values( array_unique( $types ) );
		$args  = $types;
		foreach ( self::$markers as $m ) {
			$like   = '%' . $wpdb->esc_like( $m ) . '%';
			$args[] = $like;
			$args[] = $like;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- every value is a %s placeholder; the result is cached by the caller.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT p.ID, p.post_type, p.post_title, p.post_content, m.meta_value AS el FROM {$wpdb->posts} p LEFT JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = '_elementor_data' WHERE p.post_status = 'publish' AND p.post_password = '' AND p.post_type IN (" . implode( ',', array_fill( 0, count( $types ), '%s' ) ) . ') AND (' . implode( ' OR ', array_fill( 0, count( self::$markers ), 'p.post_content LIKE %s OR m.meta_value LIKE %s' ) ) . ') ORDER BY p.menu_order ASC, p.ID ASC LIMIT 400', $args ) );

		$found = array(); // key => array( 'plugin', 'id', 'html' (generic) , 'el' (elementor settings), 'pages' )
		$exclude = array_map( 'intval', AIBA_Knowledge::excluded_ids() );
		foreach ( (array) $rows as $row ) {
			if ( in_array( (int) $row->ID, $exclude, true ) ) {
				continue;
			}
			$page = self::page_of( $row );
			if ( ! $page ) {
				continue;
			}
			$text = (string) $row->post_content . "\n" . str_replace( array( '\\"', '\\/' ), array( '"', '/' ), (string) $row->el );
			foreach ( self::shortcode_forms( $text ) as $ref ) {
				self::add_ref( $found, $ref, $page );
			}
			// Elementor Pro's own form widget, and plain HTML forms in HTML widgets.
			if ( $row->el ) {
				$data = json_decode( (string) $row->el, true );
				if ( is_array( $data ) ) {
					$els = array();
					self::elementor_forms( $data, $els );
					foreach ( $els as $el ) {
						self::add_ref( $found, $el, $page );
					}
				}
			}
			if ( false !== stripos( (string) $row->post_content, '<form' ) ) {
				foreach ( self::html_forms_in( (string) $row->post_content ) as $ref ) {
					self::add_ref( $found, $ref, $page );
				}
			}
		}

		$forms = array();
		foreach ( $found as $key => $ref ) {
			if ( count( $forms ) >= 40 ) {
				break;
			}
			try {
				$form = self::resolve( $key, $ref );
			} catch ( \Throwable $e ) {
				$form = null;
			}
			if ( $form && $form['fields'] ) {
				$forms[ $key ] = $form;
			}
		}
		return apply_filters( 'aiba_forms', $forms );
	}

	/** The page a form is shown on: the post itself, or (headers and footers) every page: the home page stands for them. */
	private static function page_of( $row ) {
		if ( in_array( $row->post_type, array( 'elementor_library', 'elementor-hf', 'wp_template_part', 'wp_block' ), true ) ) {
			$kind = get_post_meta( $row->ID, '_elementor_template_type', true );
			if ( 'wp_template_part' === $row->post_type || 'elementor-hf' === $row->post_type || in_array( $kind, array( 'header', 'footer' ), true ) || preg_match( '/header|footer/i', (string) $row->post_title ) ) {
				return array( 'id' => 0, 'title' => __( 'every page (header or footer)', 'puchkoo-ai' ), 'url' => home_url( '/' ), 'everywhere' => true );
			}
			return null; // Popups, sections and reusable blocks: where they show is unknown.
		}
		return array(
			'id'    => (int) $row->ID,
			'title' => html_entity_decode( get_the_title( $row->ID ), ENT_QUOTES, 'UTF-8' ),
			'url'   => get_permalink( $row->ID ),
		);
	}

	private static function add_ref( array &$found, array $ref, array $page ) {
		$key = $ref['plugin'] . '-' . sanitize_key( (string) $ref['id'] );
		if ( ! isset( $found[ $key ] ) ) {
			$ref['pages']  = array();
			$found[ $key ] = $ref;
		}
		foreach ( $found[ $key ]['pages'] as $p ) {
			if ( $p['url'] === $page['url'] ) {
				return;
			}
		}
		// A form on its own page is the one to use; the header or footer copy is the fallback.
		if ( ! empty( $page['everywhere'] ) ) {
			$found[ $key ]['pages'][] = $page;
		} else {
			array_unshift( $found[ $key ]['pages'], $page );
		}
		$found[ $key ]['pages'] = array_slice( $found[ $key ]['pages'], 0, 4 );
	}

	/** Forms of form plugins in shortcodes and blocks: array( array( 'plugin', 'id' ), … ). */
	private static function shortcode_forms( $text ) {
		$out = array();
		$res = array(
			'cf7'        => array( '/\[contact-form-7\b[^\]]*?\bid=["\']?([A-Za-z0-9\-]+)/i', '/wp:contact-form-7\/contact-form-selector\s+\{[^}]*?"id":\s*"?(\d+)/i', '/wp:contact-form-7\/contact-form-selector\s+\{[^}]*?"hash":\s*"([A-Za-z0-9]+)/i' ),
			'wpforms'    => array( '/\[wpforms\b[^\]]*?\bid=["\']?(\d+)/i', '/wp:wpforms\/form-selector\s+\{[^}]*?"formId":\s*"?(\d+)/i', '/"widgetType":"wpforms".{0,400}?"form_id":"?(\d+)/is' ),
			'gravity'    => array( '/\[gravityforms?\b[^\]]*?\bid=["\']?(\d+)/i', '/wp:gravityforms\/form\s+\{[^}]*?"formId":\s*"?(\d+)/i' ),
			'fluent'     => array( '/\[fluentform\b[^\]]*?\bid=["\']?(\d+)/i', '/fluentfo?r?m\/guten-block\s+\{[^}]*?"formId":\s*"?(\d+)/i' ),
			'ninja'      => array( '/\[ninja_forms?(?:_display_form)?\b[^\]]*?\bid=["\']?(\d+)/i', '/wp:ninja-forms\/form\s+\{[^}]*?"formID":\s*"?(\d+)/i' ),
			'formidable' => array( '/\[formidable\b[^\]]*?\bid=["\']?([A-Za-z0-9_\-]+)/i', '/wp:formidable\/simple-form\s+\{[^}]*?"formId":\s*"?(\d+)/i' ),
			'forminator' => array( '/\[forminator_form\b[^\]]*?\bid=["\']?(\d+)/i', '/wp:forminator\/forms\s+\{[^}]*?"module_id":\s*"?(\d+)/i' ),
		);
		foreach ( $res as $plugin => $list ) {
			foreach ( $list as $re ) {
				if ( preg_match_all( $re, $text, $m ) ) {
					foreach ( $m[1] as $id ) {
						$out[ $plugin . '-' . $id ] = array( 'plugin' => $plugin, 'id' => (string) $id );
					}
				}
			}
		}
		return array_values( $out );
	}

	/** Elementor Pro form widgets and HTML widgets holding a plain form. */
	private static function elementor_forms( $nodes, array &$out ) {
		if ( ! is_array( $nodes ) ) {
			return;
		}
		if ( isset( $nodes['widgetType'], $nodes['id'] ) && 'form' === $nodes['widgetType'] && ! empty( $nodes['settings']['form_fields'] ) ) {
			$out[] = array(
				'plugin'   => 'elementor',
				'id'       => (string) $nodes['id'],
				'settings' => $nodes['settings'],
			);
		}
		if ( isset( $nodes['widgetType'], $nodes['settings']['html'] ) && 'html' === $nodes['widgetType'] && false !== stripos( (string) $nodes['settings']['html'], '<form' ) ) {
			foreach ( self::html_forms_in( (string) $nodes['settings']['html'] ) as $ref ) {
				$out[] = $ref;
			}
		}
		foreach ( $nodes as $v ) {
			if ( is_array( $v ) ) {
				self::elementor_forms( $v, $out );
			}
		}
	}

	/** Plain HTML forms written into page content (not search, login or newsletter-only boxes of the theme). */
	private static function html_forms_in( $html ) {
		$out = array();
		if ( ! preg_match_all( '#<form\b.*?</form>#is', $html, $m ) ) {
			return $out;
		}
		foreach ( $m[0] as $form ) {
			if ( preg_match( '/wpcf7|wpforms|gform_|fluentform|nf-form|frm_form|forminator|elementor-form|role=["\']search|name=["\']s["\']|type=["\']password/i', $form ) ) {
				continue; // Forms of form plugins are read through the plugin; search and login forms are not for the assistant.
			}
			$out[] = array(
				'plugin' => 'html',
				'id'     => substr( md5( preg_replace( '/\s+/', ' ', $form ) ), 0, 10 ),
				'html'   => $form,
			);
		}
		return $out;
	}

	/**
	 * A form's title and fields, read from the HTML the form plugin itself renders (the same HTML visitors see).
	 */
	private static function resolve( $key, array $ref ) {
		$plugin = $ref['plugin'];
		$id     = (string) $ref['id'];
		$title  = '';
		$html   = '';
		$fields = null;
		switch ( $plugin ) {
			case 'cf7':
				if ( ! class_exists( 'WPCF7_ContactForm' ) ) {
					return null;
				}
				$cf = ctype_digit( $id ) ? WPCF7_ContactForm::get_instance( (int) $id ) : ( function_exists( 'wpcf7_get_contact_form_by_hash' ) ? wpcf7_get_contact_form_by_hash( $id ) : null );
				if ( ! $cf ) {
					return null;
				}
				$id    = (string) $cf->id();
				$key   = 'cf7-' . $id;
				$title = $cf->title();
				$html  = self::render( '[contact-form-7 id="' . $id . '"]' );
				break;
			case 'wpforms':
				if ( ! function_exists( 'wpforms' ) || 'wpforms' !== get_post_type( (int) $id ) || 'publish' !== get_post_status( (int) $id ) ) {
					return null;
				}
				$title = get_the_title( (int) $id );
				$html  = self::render( '[wpforms id="' . (int) $id . '" title="false" description="false"]' );
				break;
			case 'gravity':
				if ( ! class_exists( 'GFAPI' ) ) {
					return null;
				}
				$gf = GFAPI::get_form( (int) $id );
				if ( ! $gf || empty( $gf['is_active'] ) || ! empty( $gf['is_trash'] ) ) {
					return null;
				}
				$title = (string) $gf['title'];
				$html  = self::render( '[gravityform id="' . (int) $id . '" title="false" description="false" ajax="true"]' );
				break;
			case 'fluent':
				if ( ! defined( 'FLUENTFORM' ) && ! function_exists( 'wpFluentForm' ) ) {
					return null;
				}
				global $wpdb;
				$row = $wpdb->get_row( $wpdb->prepare( "SELECT title, status FROM {$wpdb->prefix}fluentform_forms WHERE id = %d", (int) $id ) ); // phpcs:ignore WordPress.DB
				if ( ! $row || ( isset( $row->status ) && 'published' !== $row->status ) ) {
					return null;
				}
				$title = (string) $row->title;
				$html  = self::render( '[fluentform id="' . (int) $id . '"]' );
				break;
			case 'ninja':
				if ( ! function_exists( 'Ninja_Forms' ) ) {
					return null;
				}
				list( $title, $fields ) = self::ninja_fields( (int) $id );
				if ( null === $fields ) {
					return null;
				}
				break;
			case 'formidable':
				if ( ! class_exists( 'FrmForm' ) ) {
					return null;
				}
				$frm = FrmForm::getOne( $id );
				if ( ! $frm || ( isset( $frm->status ) && 'published' !== $frm->status ) ) {
					return null;
				}
				$id    = (string) $frm->id;
				$key   = 'formidable-' . $id;
				$title = (string) $frm->name;
				$html  = self::render( '[formidable id="' . (int) $id . '" title="false" description="false"]' );
				break;
			case 'forminator':
				if ( ! class_exists( 'Forminator_API' ) || 'publish' !== get_post_status( (int) $id ) ) {
					return null;
				}
				$fm    = Forminator_API::get_form( (int) $id );
				$title = ( ! is_wp_error( $fm ) && is_object( $fm ) && ! empty( $fm->settings['formName'] ) ) ? (string) $fm->settings['formName'] : get_the_title( (int) $id );
				$html  = self::render( '[forminator_form id="' . (int) $id . '"]' );
				break;
			case 'elementor':
				list( $title, $fields, $ref['captcha'], $ref['steps'], $ref['submit'] ) = self::elementor_fields( $ref['settings'] );
				$ref['names'] = array( 'form_id', 'post_id' );
				break;
			case 'html':
				$html = $ref['html'];
				break;
			default:
				return null;
		}

		$parsed = null;
		if ( null === $fields ) {
			$parsed = self::parse_html( $html );
			if ( ! $parsed ) {
				return null;
			}
			$fields = $parsed['fields'];
		}
		// WPForms adds a decoy field (a copy of another field's label) that only spam bots fill in: keep its real fields.
		if ( 'wpforms' === $plugin ) {
			$real = json_decode( (string) get_post_field( 'post_content', (int) $id ), true );
			if ( is_array( $real ) && ! empty( $real['fields'] ) && is_array( $real['fields'] ) ) {
				$ids    = array_map( 'strval', array_keys( $real['fields'] ) );
				$fields = array_values(
					array_filter(
						$fields,
						function ( $f ) use ( $ids ) {
							return ! preg_match( '/^wpforms\[fields\]\[(\d+)\]/', $f['name'], $m ) || in_array( $m[1], $ids, true );
						}
					)
				);
			}
		}
		if ( ! $fields ) {
			return null;
		}
		$title = trim( html_entity_decode( wp_strip_all_tags( (string) $title ), ENT_QUOTES, 'UTF-8' ) );
		if ( '' === $title ) {
			$title = $parsed && '' !== $parsed['title'] ? $parsed['title'] : sprintf( /* translators: %s: page title */ __( 'Form on %s', 'puchkoo-ai' ), $ref['pages'][0]['title'] );
		}
		$form = array(
			'key'     => $key,
			'plugin'  => $plugin,
			'id'      => $id,
			'title'   => $title,
			'pages'   => $ref['pages'],
			'fields'  => array_slice( $fields, 0, 40 ),
			'captcha' => $parsed ? $parsed['captcha'] : ( isset( $ref['captcha'] ) ? $ref['captcha'] : '' ),
			'steps'   => $parsed ? $parsed['steps'] : ( isset( $ref['steps'] ) ? (int) $ref['steps'] : 1 ),
			'submit'  => $parsed ? $parsed['submit'] : ( isset( $ref['submit'] ) ? $ref['submit'] : __( 'Send', 'puchkoo-ai' ) ),
			'names'   => $parsed ? $parsed['names'] : ( isset( $ref['names'] ) ? $ref['names'] : array() ),
		);
		$form['upload']  = (bool) array_filter( $form['fields'], function ( $f ) { return 'file' === $f['type'] && $f['required']; } );
		$form['purpose'] = self::purpose( $form );
		return $form;
	}

	/** The HTML a shortcode renders, with anything printed directly caught too. */
	private static function render( $shortcode ) {
		ob_start();
		try {
			$html = do_shortcode( $shortcode );
		} catch ( \Throwable $e ) {
			$html = '';
		}
		$printed = ob_get_clean();
		return (string) $html . (string) $printed;
	}
	/* ---------- reading a form's fields from its HTML ---------- */

	/**
	 * Fields of the first form in the HTML: array( 'fields', 'title', 'captcha', 'steps', 'submit', 'names' ) or null.
	 * field: name, label, type (text, email, tel, number, date, time, url, textarea, select, radio, checkbox, consent,
	 * file), required, options (value, label), multiple, placeholder, format (dates), max (length).
	 */
	public static function parse_html( $html ) {
		if ( '' === trim( (string) $html ) || ! class_exists( 'DOMDocument' ) ) {
			return null;
		}
		$doc  = new DOMDocument();
		$prev = libxml_use_internal_errors( true );
		$doc->loadHTML( '<?xml encoding="UTF-8"?><html><body><div id="aiba-wrap">' . $html . '</div></body></html>' );
		libxml_clear_errors();
		libxml_use_internal_errors( $prev );
		$xp   = new DOMXPath( $doc );
		$form = $xp->query( '//form' )->item( 0 );
		if ( ! $form ) {
			return null;
		}
		$raw = $doc->saveHTML( $form );

		// Labels pointing at fields with for="id".
		$for = array();
		foreach ( $xp->query( './/label[@for]', $form ) as $l ) {
			$text = self::node_text( $l );
			// A sub-label ("First", "Last" under "Name"): the field's own label goes in front.
			if ( preg_match( '/sublabel|sub-label|type-sub|label--sub|sub_label/i', $l->getAttribute( 'class' ) ) ) {
				for ( $p = $l->parentNode, $n = 0; $p && $n < 5; $p = $p->parentNode, $n++ ) {
					if ( XML_ELEMENT_NODE !== $p->nodeType || 'form' === strtolower( $p->nodeName ) ) {
						break;
					}
					$main = $xp->query( './legend | ./*[contains(@class,"wpforms-field-label") or contains(@class,"gfield_label") or contains(@class,"gform-field-label") and not(contains(@class,"sub"))]', $p )->item( 0 );
					if ( $main && $main !== $l ) {
						$mt = self::node_text( $main );
						if ( '' !== $mt ) {
							$text = self::clean_label( $mt ) . ( '' !== $text ? ' (' . $text . ')' : '' );
						}
						break;
					}
				}
			}
			$for[ $l->getAttribute( 'for' ) ] = $text;
		}

		$fields = array();
		$groups = array(); // radio / checkbox groups by name => index in $fields
		$names  = array();
		$submit = '';
		foreach ( $xp->query( './/input|.//select|.//textarea|.//button', $form ) as $node ) {
			$tag  = strtolower( $node->nodeName );
			$type = 'input' === $tag ? strtolower( $node->getAttribute( 'type' ) ? $node->getAttribute( 'type' ) : 'text' ) : $tag;
			$name = $node->getAttribute( 'name' );
			if ( 'button' === $tag ) {
				if ( '' === $submit && ( '' === $node->getAttribute( 'type' ) || 'submit' === strtolower( $node->getAttribute( 'type' ) ) ) ) {
					$submit = trim( self::node_text( $node ) );
				}
				continue;
			}
			if ( in_array( $type, array( 'submit', 'image' ), true ) ) {
				if ( '' === $submit ) {
					$submit = trim( $node->getAttribute( 'value' ) );
				}
				continue;
			}
			if ( '' === $name ) {
				continue;
			}
			if ( 'hidden' === $type ) {
				$names[] = $name;
				continue;
			}
			if ( in_array( $type, array( 'button', 'reset', 'password' ), true ) || self::is_honeypot( $node ) || $node->hasAttribute( 'disabled' ) ) {
				continue;
			}
			if ( preg_match( '/recaptcha|captcha|h-captcha|cf-turnstile|_wpcf7|_wpnonce|nonce|token|g-recaptcha-response/i', $name ) ) {
				continue;
			}
			$names[]  = $name;
			$required = self::is_required( $node );
			if ( 'radio' === $type || 'checkbox' === $type ) {
				$opt_label = self::label_for( $node, $xp, $for, false );
				$value     = $node->hasAttribute( 'value' ) ? $node->getAttribute( 'value' ) : 'on';
				if ( isset( $groups[ $name ] ) ) {
					$i                         = $groups[ $name ];
					$fields[ $i ]['options'][] = array( 'value' => $value, 'label' => '' !== $opt_label ? $opt_label : $value );
					$fields[ $i ]['required']  = $fields[ $i ]['required'] || $required;
					continue;
				}
				$fields[]        = array(
					'name'     => $name,
					'label'    => '',
					'type'     => $type,
					'required' => $required,
					'options'  => array( array( 'value' => $value, 'label' => '' !== $opt_label ? $opt_label : $value ) ),
					'multiple' => 'checkbox' === $type,
					'_node'    => $node,
				);
				$groups[ $name ] = count( $fields ) - 1;
				continue;
			}
			$field = array(
				'name'        => $name,
				'label'       => self::label_for( $node, $xp, $for, true ),
				'type'        => self::field_type( $node, $type ),
				'required'    => $required,
				'placeholder' => trim( $node->getAttribute( 'placeholder' ) ),
			);
			if ( 'select' === $tag ) {
				$field['type']     = 'select';
				$field['multiple'] = $node->hasAttribute( 'multiple' );
				$field['options']  = array();
				foreach ( $xp->query( './/option', $node ) as $i => $o ) {
					$v = $o->hasAttribute( 'value' ) ? $o->getAttribute( 'value' ) : trim( $o->textContent );
					$t = trim( preg_replace( '/\s+/u', ' ', $o->textContent ) );
					if ( '' === $v || $o->hasAttribute( 'disabled' ) && 0 === $i ) {
						if ( '' === $field['placeholder'] ) {
							$field['placeholder'] = $t;
						}
						continue;
					}
					$field['options'][] = array( 'value' => $v, 'label' => '' !== $t ? $t : $v );
				}
				if ( ! $field['options'] ) {
					continue;
				}
			}
			if ( 'date' === $field['type'] ) {
				$field['format'] = self::date_format( $node, $type );
			}
			if ( $node->getAttribute( 'maxlength' ) ) {
				$field['max'] = (int) $node->getAttribute( 'maxlength' );
			}
			foreach ( array( 'min', 'max' ) as $a ) {
				if ( '' !== $node->getAttribute( $a ) && in_array( $field['type'], array( 'number', 'date' ), true ) ) {
					$field[ 'r' . $a ] = $node->getAttribute( $a );
				}
			}
			$fields[] = $field;
		}

		// Radio and checkbox groups: the question is the group's own label (legend, the field's label, the text around it).
		foreach ( $fields as $i => $f ) {
			if ( isset( $f['_node'] ) ) {
				$label = self::group_label( $f['_node'], $f['options'] );
				if ( 'checkbox' === $f['type'] && 1 === count( $f['options'] ) ) {
					// One checkbox: "I accept the terms" (consent) or a yes/no question.
					$text = $f['options'][0]['label'];
					// A consent box whose words are in a separate description ("Yes, I agree with the privacy policy…").
					if ( $f['_node']->getAttribute( 'aria-describedby' ) ) {
						$desc = array();
						foreach ( preg_split( '/\s+/', $f['_node']->getAttribute( 'aria-describedby' ) ) as $did ) {
							$e = $xp->query( '//*[@id="' . str_replace( '"', '', $did ) . '"]' )->item( 0 );
							if ( $e ) {
								$desc[] = self::node_text( $e );
							}
						}
						$desc = trim( implode( ' ', $desc ) );
						if ( strlen( $desc ) > strlen( (string) $text ) ) {
							$text = $desc;
						}
					}
					$fields[ $i ]['label']    = '' !== $text && 'on' !== $text ? $text : $label;
					$fields[ $i ]['multiple'] = false;
					$fields[ $i ]['value']    = $f['options'][0]['value'];
					if ( preg_match( '/accept|agree|consent|terms|privacy|policy|gdpr|permission|i have read|i confirm|authori[sz]e|सहमत|स्वीकार/iu', $fields[ $i ]['label'] . ' ' . $label ) || preg_match( '/acceptance|consent|gdpr|privacy/i', $f['_node']->getAttribute( 'class' ) . ' ' . $f['name'] ) ) {
						$fields[ $i ]['type'] = 'consent';
					} else {
						$fields[ $i ]['type'] = 'yesno';
					}
					$fields[ $i ]['options'] = array();
				} else {
					$fields[ $i ]['label'] = $label;
				}
				unset( $fields[ $i ]['_node'] );
			}
			if ( '' === $fields[ $i ]['label'] ) {
				$fields[ $i ]['label'] = '' !== ( isset( $f['placeholder'] ) ? $f['placeholder'] : '' ) ? $f['placeholder'] : self::humanize( $f['name'] );
			}
			// "Which service? *": a star after the question means it must be answered.
			if ( preg_match( '/\*\s*$/', $fields[ $i ]['label'] ) ) {
				$fields[ $i ]['required'] = true;
			}
			$fields[ $i ]['label'] = self::clean_label( $fields[ $i ]['label'] );
		}

		$title = '';
		if ( $form->getAttribute( 'aria-label' ) && ! preg_match( '/^contact form$/i', $form->getAttribute( 'aria-label' ) ) ) {
			$title = $form->getAttribute( 'aria-label' );
		}
		return array(
			'fields'  => array_values( $fields ),
			'title'   => $title,
			'captcha' => self::captcha( (string) $html ),
			'steps'   => 1 + preg_match_all( '/wpforms-page-(?:[2-9]|\d\d)\b|gform_page\b(?!_)|fluentform-step\b|forminator-pagination\b|frm_page_break|elementor-field-type-step|ff-step-container/i', $raw ),
			'submit'  => '' !== $submit ? $submit : __( 'Send', 'puchkoo-ai' ),
			'names'   => array_values( array_unique( $names ) ),
		);
	}

	/** Visible text of a node, without the text of choices, fields and screen-reader helpers inside it. */
	private static function node_text( $node ) {
		$out = '';
		foreach ( $node->childNodes as $c ) {
			if ( XML_TEXT_NODE === $c->nodeType ) {
				$out .= $c->nodeValue;
			} elseif ( XML_ELEMENT_NODE === $c->nodeType ) {
				$tag = strtolower( $c->nodeName );
				if ( in_array( $tag, array( 'select', 'option', 'textarea', 'script', 'style', 'button', 'input' ), true ) ) {
					continue;
				}
				$cls = ' ' . $c->getAttribute( 'class' ) . ' ';
				if ( preg_match( '/ (screen-reader-text|wpcf7-not-valid-tip|wpforms-error|validation_message|gfield_required_text|sr-only|visually-hidden|wpcf7-list-item|description|gfield_description|wpforms-field-sublabel) /', $cls ) ) {
					continue;
				}
				$out .= ' ' . self::node_text( $c );
			}
		}
		return trim( preg_replace( '/\s+/u', ' ', html_entity_decode( $out, ENT_QUOTES, 'UTF-8' ) ) );
	}

	private static function label_for( $node, $xp, array $for, $look_around ) {
		$id = $node->getAttribute( 'id' );
		if ( '' !== $id && isset( $for[ $id ] ) && '' !== $for[ $id ] ) {
			return $for[ $id ];
		}
		// A label around the field.
		for ( $p = $node->parentNode, $n = 0; $p && $n < 6; $p = $p->parentNode, $n++ ) {
			if ( XML_ELEMENT_NODE === $p->nodeType && 'label' === strtolower( $p->nodeName ) ) {
				$t = self::node_text( $p );
				if ( '' !== $t ) {
					return $t;
				}
			}
			if ( XML_ELEMENT_NODE === $p->nodeType && 'form' === strtolower( $p->nodeName ) ) {
				break;
			}
		}
		if ( $node->getAttribute( 'aria-label' ) ) {
			return $node->getAttribute( 'aria-label' );
		}
		if ( $node->getAttribute( 'aria-labelledby' ) ) {
			$t = array();
			foreach ( preg_split( '/\s+/', $node->getAttribute( 'aria-labelledby' ) ) as $lid ) {
				$e = $xp->query( '//*[@id="' . str_replace( '"', '', $lid ) . '"]' )->item( 0 );
				if ( $e ) {
					$t[] = self::node_text( $e );
				}
			}
			if ( trim( implode( ' ', $t ) ) ) {
				return trim( implode( ' ', $t ) );
			}
		}
		if ( ! $look_around ) {
			return '';
		}
		// The field's label in the form plugin's field box (Gravity, WPForms, Fluent, Formidable, Forminator…).
		for ( $p = $node->parentNode, $n = 0; $p && $n < 4; $p = $p->parentNode, $n++ ) {
			if ( XML_ELEMENT_NODE !== $p->nodeType || 'form' === strtolower( $p->nodeName ) ) {
				break;
			}
			$l = $xp->query( './/label|.//legend|.//*[contains(concat(" ",normalize-space(@class)," ")," gfield_label ") or contains(@class,"field-label") or contains(@class,"__label") or contains(@class,"frm_primary_label") or contains(@class,"forminator-label") or contains(@class,"ff-el-input--label")]', $p )->item( 0 );
			if ( $l ) {
				$t = self::node_text( $l );
				if ( '' !== $t ) {
					return $t;
				}
			}
		}
		return '';
	}

	/** The question of a radio or checkbox group: its legend, label or the text in front of the choices. */
	private static function group_label( $node, array $options ) {
		$skip = array();
		foreach ( $options as $o ) {
			$skip[] = $o['label'];
		}
		for ( $p = $node->parentNode, $n = 0; $p && $n < 7; $p = $p->parentNode, $n++ ) {
			if ( XML_ELEMENT_NODE !== $p->nodeType || 'form' === strtolower( $p->nodeName ) ) {
				break;
			}
			foreach ( $p->childNodes as $c ) {
				if ( XML_ELEMENT_NODE === $c->nodeType && in_array( strtolower( $c->nodeName ), array( 'legend', 'label' ), true ) ) {
					$t = self::node_text( $c );
					if ( '' !== $t && ! in_array( $t, $skip, true ) ) {
						return $t;
					}
				}
				if ( XML_ELEMENT_NODE === $c->nodeType && preg_match( '/gfield_label|field-label|__label|frm_primary_label|forminator-label|ff-el-input--label/', $c->getAttribute( 'class' ) ) ) {
					$t = self::node_text( $c );
					if ( '' !== $t ) {
						return $t;
					}
				}
			}
			if ( in_array( strtolower( $p->nodeName ), array( 'p', 'fieldset', 'li', 'div' ), true ) ) {
				$t = self::node_text( $p );
				foreach ( $skip as $s ) {
					$t = trim( str_replace( $s, '', $t ) );
				}
				if ( '' !== $t && strlen( $t ) <= 160 ) {
					return $t;
				}
			}
		}
		return '';
	}

	private static function field_type( $node, $type ) {
		if ( 'textarea' === $type ) {
			return 'textarea';
		}
		$map = array( 'email' => 'email', 'tel' => 'tel', 'number' => 'number', 'date' => 'date', 'time' => 'time', 'datetime-local' => 'datetime', 'url' => 'url', 'file' => 'file', 'range' => 'number' );
		if ( isset( $map[ $type ] ) ) {
			return $map[ $type ];
		}
		$hint = strtolower( $node->getAttribute( 'class' ) . ' ' . $node->getAttribute( 'name' ) . ' ' . $node->getAttribute( 'id' ) . ' ' . $node->getAttribute( 'data-date-format' ) . ' ' . $node->getAttribute( 'autocomplete' ) );
		if ( preg_match( '/datepicker|flatpickr|date-picker|wpforms-datepicker|frm_date|forminator-datepicker|data-date-format|\bdate\b/', $hint ) || $node->getAttribute( 'data-date-format' ) ) {
			return 'date';
		}
		if ( preg_match( '/timepicker|wpforms-field-date-time-time|\btime\b/', $hint ) ) {
			return 'time';
		}
		if ( preg_match( '/\bemail\b|e-mail/', $hint ) ) {
			return 'email';
		}
		if ( preg_match( '/phone|\btel\b|mobile/', $hint ) ) {
			return 'tel';
		}
		return 'text';
	}

	/** How a date is typed into the field: Y-m-d for real date fields, else the picker's own format. */
	private static function date_format( $node, $type ) {
		if ( 'date' === $type ) {
			return 'Y-m-d';
		}
		$df = $node->getAttribute( 'data-date-format' );
		if ( '' !== $df ) {
			return strtr( $df, array( 'yyyy' => 'Y', 'yy' => 'y', 'mm' => 'm', 'dd' => 'd' ) );
		}
		$cls = ' ' . strtolower( $node->getAttribute( 'class' ) ) . ' ';
		foreach ( array( ' mdy ' => 'm/d/Y', ' dmy ' => 'd/m/Y', ' dmy_dash ' => 'd-m-Y', ' dmy_dot ' => 'd.m.Y', ' ymd_slash ' => 'Y/m/d', ' ymd_dash ' => 'Y-m-d', ' ymd_dot ' => 'Y.m.d' ) as $c => $fmt ) {
			if ( false !== strpos( $cls, $c ) ) {
				return $fmt;
			}
		}
		$ph = strtolower( $node->getAttribute( 'placeholder' ) );
		foreach ( array( 'mm/dd/yyyy' => 'm/d/Y', 'dd/mm/yyyy' => 'd/m/Y', 'yyyy-mm-dd' => 'Y-m-d', 'dd-mm-yyyy' => 'd-m-Y', 'dd.mm.yyyy' => 'd.m.Y', 'mm-dd-yyyy' => 'm-d-Y' ) as $p => $fmt ) {
			if ( false !== strpos( $ph, $p ) ) {
				return $fmt;
			}
		}
		return 'Y-m-d';
	}

	private static function is_required( $node ) {
		if ( $node->hasAttribute( 'required' ) || 'true' === strtolower( $node->getAttribute( 'aria-required' ) ) ) {
			return true;
		}
		for ( $p = $node, $n = 0; $p && $n < 4; $p = $p->parentNode, $n++ ) {
			if ( XML_ELEMENT_NODE === $p->nodeType && preg_match( '/validates-as-required|wpcf7-acceptance(?!.*optional)|gfield_contains_required|wpforms-field-required|ff-el-is-required|frm_required_field|forminator-is_required|elementor-field-required|is-required|\brequired\b/i', $p->getAttribute( 'class' ) ) ) {
				return true;
			}
		}
		return false;
	}

	/** Hidden "honeypot" fields that catch spam bots: never filled in. */
	private static function is_honeypot( $node ) {
		$self = strtolower( $node->getAttribute( 'name' ) . ' ' . $node->getAttribute( 'id' ) . ' ' . $node->getAttribute( 'class' ) );
		if ( preg_match( '/honeypot|honey_pot|\bhp\b|\[hp\]|_hp_|ak_hp|frm_verify|nf-field-hp|input_hp|hp-|-hp\b|fake-?field|leave this (empty|blank)/i', $self ) ) {
			return true;
		}
		if ( '-1' === $node->getAttribute( 'tabindex' ) && 'off' === strtolower( $node->getAttribute( 'autocomplete' ) ) ) {
			return true;
		}
		for ( $p = $node, $n = 0; $p && $n < 5; $p = $p->parentNode, $n++ ) {
			if ( XML_ELEMENT_NODE !== $p->nodeType || 'form' === strtolower( $p->nodeName ) ) {
				break; // A form plugin may hide the whole form until its script shows it (Forminator).
			}
			$style = strtolower( str_replace( ' ', '', $p->getAttribute( 'style' ) ) );
			if ( false !== strpos( $style, 'display:none' ) || false !== strpos( $style, 'visibility:hidden' ) || preg_match( '/left:-\d{3,}px|position:absolute;left:-/', $style ) || 'true' === $p->getAttribute( 'aria-hidden' ) ) {
				return true;
			}
			if ( preg_match( '/gform_validation_container|wpforms-field-hp|frm_verify|ff-hp|nf-field-hp|forminator-hp|hidden-fields-container|honeypot/i', $p->getAttribute( 'class' ) ) ) {
				return true;
			}
		}
		return false;
	}

	/** '' (none), 'invisible' (works by itself, e.g. reCAPTCHA v3) or 'visible' (the visitor has to solve it). */
	private static function captcha( $html ) {
		$h = strtolower( (string) $html );
		if ( preg_match( '/class="[^"]*\bg-recaptcha\b[^"]*"(?![^>]*data-size="invisible")|h-captcha(?![^>]*data-size="invisible")|cf-turnstile|wpforms-field-captcha|gfield_captcha|ginput_recaptcha|frm-g-recaptcha(?![^>]*data-size="invisible")|forminator-g-recaptcha(?![^>]*invisible)|forminator-hcaptcha|ff-el-recaptcha|ff-el-hcaptcha|ff-el-turnstile|elementor-field-type-recaptcha\b|math-captcha|captcha-question|really-simple-captcha|wpcf7-captchac/', $h ) ) {
			return 'visible';
		}
		if ( preg_match( '/recaptcha|hcaptcha|turnstile|captcha/', $h ) ) {
			return 'invisible';
		}
		return '';
	}

	private static function humanize( $name ) {
		$n = preg_replace( '/^(form_fields|wpforms\[fields\]|item_meta|input_|nf-field-|your-|field-|fld_)/i', '', (string) $name );
		$n = trim( preg_replace( '/[\[\]_\-]+/', ' ', $n ) );
		return '' !== $n && ! ctype_digit( str_replace( ' ', '', $n ) ) ? ucfirst( $n ) : __( 'Field', 'puchkoo-ai' );
	}

	private static function clean_label( $label ) {
		$l = trim( preg_replace( '/\s+/u', ' ', (string) $label ) );
		$l = trim( preg_replace( '/\s*(\*|\(required\)|\(optional\)|required)\s*$/i', '', $l ) );
		return function_exists( 'mb_substr' ) ? mb_substr( $l, 0, 140 ) : substr( $l, 0, 140 );
	}

	/** Ninja Forms draws its forms in the browser, so its fields come from its own API. */
	private static function ninja_fields( $id ) {
		$model = Ninja_Forms()->form( $id )->get();
		if ( ! $model || ! $model->get_id() ) {
			return array( '', null );
		}
		$title  = (string) $model->get_setting( 'title' );
		$fields = array();
		foreach ( (array) Ninja_Forms()->form( $id )->get_fields() as $field ) {
			$s    = (array) $field->get_settings();
			$type = isset( $s['type'] ) ? (string) $s['type'] : '';
			if ( in_array( $type, array( 'submit', 'html', 'hr', 'hidden', 'recaptcha', 'recaptcha_v3', 'spam', 'password', 'passwordconfirm', 'note', 'confirm', 'product', 'total', 'shipping', 'quantity', 'save' ), true ) ) {
				continue;
			}
			$map = array( 'textbox' => 'text', 'firstname' => 'text', 'lastname' => 'text', 'address' => 'text', 'city' => 'text', 'zip' => 'text', 'email' => 'email', 'phone' => 'tel', 'textarea' => 'textarea', 'number' => 'number', 'date' => 'date', 'listselect' => 'select', 'liststate' => 'select', 'listcountry' => 'select', 'listmultiselect' => 'select', 'listradio' => 'radio', 'listcheckbox' => 'checkbox', 'checkbox' => 'yesno', 'starrating' => 'select', 'listimage' => 'radio' );
			$t   = isset( $map[ $type ] ) ? $map[ $type ] : 'text';
			$f   = array(
				'name'     => 'nf-field-' . $field->get_id(),
				'label'    => self::clean_label( wp_strip_all_tags( isset( $s['label'] ) ? (string) $s['label'] : '' ) ),
				'type'     => $t,
				'required' => ! empty( $s['required'] ),
				'multiple' => in_array( $type, array( 'listcheckbox', 'listmultiselect' ), true ),
				'options'  => array(),
			);
			if ( 'checkbox' === $type && preg_match( '/accept|agree|consent|terms|privacy|gdpr/i', $f['label'] ) ) {
				$f['type'] = 'consent';
			}
			if ( 'date' === $t ) {
				$f['format'] = ! empty( $s['date_format'] ) && 'default' !== $s['date_format'] ? strtr( (string) $s['date_format'], array( 'YYYY' => 'Y', 'MM' => 'm', 'DD' => 'd' ) ) : 'm/d/Y';
			}
			if ( ! empty( $s['options'] ) && is_array( $s['options'] ) ) {
				foreach ( $s['options'] as $o ) {
					if ( is_array( $o ) && isset( $o['value'] ) ) {
						$f['options'][] = array( 'value' => (string) $o['value'], 'label' => isset( $o['label'] ) ? (string) $o['label'] : (string) $o['value'] );
					}
				}
			}
			if ( '' === $f['label'] ) {
				$f['label'] = self::humanize( isset( $s['key'] ) ? $s['key'] : $type );
			}
			$fields[] = $f;
		}
		return array( $title, $fields );
	}

	/** Elementor Pro's form widget: its fields come from the widget settings. */
	private static function elementor_fields( array $s ) {
		$fields = array();
		foreach ( (array) $s['form_fields'] as $f ) {
			if ( ! is_array( $f ) ) {
				continue;
			}
			$type = isset( $f['field_type'] ) ? (string) $f['field_type'] : 'text';
			if ( in_array( $type, array( 'html', 'hidden', 'step', 'recaptcha', 'recaptcha_v3', 'honeypot', 'password' ), true ) ) {
				continue;
			}
			$cid   = ! empty( $f['custom_id'] ) ? (string) $f['custom_id'] : ( isset( $f['_id'] ) ? (string) $f['_id'] : '' );
			$multi = 'checkbox' === $type || ( 'select' === $type && ! empty( $f['allow_multiple'] ) );
			$map   = array( 'text' => 'text', 'email' => 'email', 'textarea' => 'textarea', 'url' => 'url', 'tel' => 'tel', 'radio' => 'radio', 'select' => 'select', 'checkbox' => 'checkbox', 'acceptance' => 'consent', 'number' => 'number', 'date' => 'date', 'time' => 'time', 'upload' => 'file' );
			$field = array(
				'name'        => 'form_fields[' . $cid . ']' . ( $multi ? '[]' : '' ),
				'label'       => self::clean_label( ! empty( $f['field_label'] ) ? $f['field_label'] : ( 'acceptance' === $type && ! empty( $f['acceptance_text'] ) ? wp_strip_all_tags( $f['acceptance_text'] ) : ( ! empty( $f['placeholder'] ) ? $f['placeholder'] : self::humanize( $cid ) ) ) ),
				'type'        => isset( $map[ $type ] ) ? $map[ $type ] : 'text',
				'required'    => ! empty( $f['required'] ) && 'false' !== $f['required'],
				'multiple'    => $multi,
				'placeholder' => isset( $f['placeholder'] ) ? (string) $f['placeholder'] : '',
				'options'     => array(),
			);
			if ( 'date' === $field['type'] ) {
				$field['format'] = 'Y-m-d';
			}
			if ( ! empty( $f['field_options'] ) ) {
				foreach ( preg_split( '/\r?\n/', (string) $f['field_options'] ) as $line ) {
					$line = trim( $line );
					if ( '' === $line ) {
						continue;
					}
					$parts              = explode( '|', $line, 2 );
					$field['options'][] = array( 'value' => isset( $parts[1] ) ? trim( $parts[1] ) : $parts[0], 'label' => trim( $parts[0] ) );
				}
			}
			$fields[] = $field;
		}
		$captcha = '';
		foreach ( (array) $s['form_fields'] as $f ) {
			if ( is_array( $f ) && isset( $f['field_type'] ) && 'recaptcha' === $f['field_type'] ) {
				$captcha = 'visible';
			}
		}
		$steps = 1;
		foreach ( (array) $s['form_fields'] as $f ) {
			if ( is_array( $f ) && isset( $f['field_type'] ) && 'step' === $f['field_type'] ) {
				$steps++;
			}
		}
		return array(
			isset( $s['form_name'] ) ? (string) $s['form_name'] : '',
			$fields,
			$captcha,
			$steps > 1 ? $steps - 1 : 1,
			isset( $s['button_text'] ) ? (string) $s['button_text'] : __( 'Send', 'puchkoo-ai' ),
		);
	}

	/** What the form is for: booking, contact, quote, callback, application, registration, newsletter or feedback. */
	private static function purpose( array $form ) {
		$labels = array();
		$types  = array();
		foreach ( $form['fields'] as $f ) {
			$labels[] = $f['label'];
			$types[]  = $f['type'];
		}
		$t = strtolower( $form['title'] . ' | ' . $form['submit'] . ' | ' . ( isset( $form['pages'][0]['title'] ) ? $form['pages'][0]['title'] : '' ) . ' | ' . implode( ' | ', $labels ) );
		$checks = array(
			'booking'      => '/appointment|\bbook|booking|schedule|reserv|consultation|preferred (date|time)|\bslot\b|table for|check[\s\-]?in|test drive|अपॉइंटमेंट|बुक/u',
			'quote'        => '/\bquote|estimate|proposal|pricing request|get a price/',
			'application'  => '/\bapply|application|career|\bjob\b|resume|\bcv\b|vacanc/',
			'callback'     => '/call ?back|call me|request a call/',
			'registration' => '/register|registration|enrol|admission|sign ?up|join (us|now)|membership/',
			'newsletter'   => '/subscribe|newsletter|mailing list/',
			'feedback'     => '/feedback|review|survey|rate us|complaint/',
		);
		foreach ( $checks as $purpose => $re ) {
			if ( preg_match( $re, $t ) ) {
				return ( 'newsletter' === $purpose && count( $form['fields'] ) > 3 ) ? 'contact' : $purpose;
			}
		}
		if ( in_array( 'date', $types, true ) && ( in_array( 'time', $types, true ) || preg_match( '/time/', $t ) ) ) {
			return 'booking';
		}
		return 'contact';
	}

	public static function purpose_label( $purpose ) {
		$names = array(
			'booking'      => 'booking / appointment request',
			'contact'      => 'contact / enquiry',
			'quote'        => 'quote request',
			'callback'     => 'callback request',
			'application'  => 'job application',
			'registration' => 'registration / enrolment',
			'newsletter'   => 'newsletter sign-up',
			'feedback'     => 'feedback',
		);
		return isset( $names[ $purpose ] ) ? $names[ $purpose ] : $purpose;
	}

	/* ------------------------------------------------------------------ */
	/* The page the visitor is on                                          */
	/* ------------------------------------------------------------------ */

	/**
	 * The chat widget sends the page the visitor is looking at and the forms on it. Forms the discovery already knows
	 * are only noted; forms drawn in the browser (that the server can't see) are added for this request.
	 */
	public static function set_page( $page ) {
		self::$page = array();
		if ( ! is_array( $page ) || empty( $page['url'] ) ) {
			return array();
		}
		$url  = esc_url_raw( (string) $page['url'] );
		$home = wp_parse_url( home_url() );
		$dest = wp_parse_url( $url );
		if ( empty( $dest['host'] ) || empty( $home['host'] ) || strtolower( $dest['host'] ) !== strtolower( $home['host'] ) ) {
			return array();
		}
		$ctx = array(
			'url'   => $url,
			'title' => sanitize_text_field( function_exists( 'mb_substr' ) ? mb_substr( (string) ( isset( $page['title'] ) ? $page['title'] : '' ), 0, 120 ) : '' ),
			'forms' => array(),
		);
		$known = self::all();
		foreach ( array_slice( isset( $page['forms'] ) && is_array( $page['forms'] ) ? $page['forms'] : array(), 0, 4 ) as $pf ) {
			if ( ! is_array( $pf ) ) {
				continue;
			}
			$k = isset( $pf['key'] ) ? sanitize_key( (string) $pf['key'] ) : '';
			if ( '' !== $k && isset( $known[ $k ] ) ) {
				$ctx['forms'][] = $k;
				continue;
			}
			$fields = array();
			foreach ( array_slice( isset( $pf['fields'] ) && is_array( $pf['fields'] ) ? $pf['fields'] : array(), 0, 30 ) as $fl ) {
				if ( ! is_array( $fl ) || empty( $fl['name'] ) ) {
					continue;
				}
				$type = isset( $fl['type'] ) ? sanitize_key( (string) $fl['type'] ) : 'text';
				if ( ! in_array( $type, array( 'text', 'email', 'tel', 'number', 'date', 'time', 'datetime', 'url', 'textarea', 'select', 'radio', 'checkbox', 'consent', 'yesno', 'file' ), true ) ) {
					$type = 'text';
				}
				$opts = array();
				foreach ( array_slice( isset( $fl['options'] ) && is_array( $fl['options'] ) ? $fl['options'] : array(), 0, 60 ) as $o ) {
					if ( is_array( $o ) && isset( $o['value'] ) ) {
						$opts[] = array( 'value' => substr( sanitize_text_field( (string) $o['value'] ), 0, 200 ), 'label' => substr( sanitize_text_field( (string) ( isset( $o['label'] ) ? $o['label'] : $o['value'] ) ), 0, 200 ) );
					}
				}
				$fields[] = array(
					'name'     => substr( sanitize_text_field( (string) $fl['name'] ), 0, 120 ),
					'label'    => self::clean_label( sanitize_text_field( (string) ( isset( $fl['label'] ) ? $fl['label'] : $fl['name'] ) ) ),
					'type'     => $type,
					'required' => ! empty( $fl['required'] ),
					'multiple' => ! empty( $fl['multiple'] ),
					'options'  => $opts,
					'format'   => 'date' === $type ? 'Y-m-d' : '',
				);
			}
			if ( ! $fields ) {
				continue;
			}
			$names = wp_list_pluck( $fields, 'name' );
			$key   = 'page-' . substr( md5( strtok( $url, '?#' ) . '|' . implode( ',', $names ) ), 0, 10 );
			$form  = array(
				'key'     => $key,
				'plugin'  => 'page',
				'id'      => isset( $pf['id'] ) ? substr( sanitize_text_field( (string) $pf['id'] ), 0, 60 ) : '',
				'title'   => '' !== trim( (string) ( isset( $pf['title'] ) ? $pf['title'] : '' ) ) ? substr( sanitize_text_field( (string) $pf['title'] ), 0, 120 ) : sprintf( /* translators: %s: page title */ __( 'Form on %s', 'puchkoo-ai' ), $ctx['title'] ),
				'pages'   => array( array( 'id' => 0, 'title' => $ctx['title'], 'url' => $url ) ),
				'fields'  => $fields,
				'captcha' => isset( $pf['captcha'] ) && in_array( $pf['captcha'], array( 'visible', 'invisible' ), true ) ? $pf['captcha'] : '',
				'steps'   => 1,
				'submit'  => isset( $pf['submit'] ) ? substr( sanitize_text_field( (string) $pf['submit'] ), 0, 60 ) : __( 'Send', 'puchkoo-ai' ),
				'names'   => $names,
				'upload'  => (bool) array_filter( $fields, function ( $x ) { return 'file' === $x['type'] && $x['required']; } ),
			);
			$form['purpose']    = self::purpose( $form );
			self::$page[ $key ] = $form;
			$ctx['forms'][]     = $key;
		}
		return $ctx;
	}

	/** Forms the visitor has to finish on the page: a captcha to solve or a file to attach. */
	public static function guided( array $form ) {
		return 'visible' === $form['captcha'] || ! empty( $form['upload'] );
	}

	/* ------------------------------------------------------------------ */
	/* What the AI is told                                                 */
	/* ------------------------------------------------------------------ */

	/** A fingerprint of the form plugins' own forms (tables of Gravity, Fluent, Ninja and Formidable). */
	public static function signature() {
		global $wpdb;
		$out    = array();
		$tables = array(
			'gf_form_meta'     => 'display_meta',
			'fluentform_forms' => 'form_fields',
			'nf3_fields'       => 'label',
			'nf3_forms'        => 'title',
			'frm_fields'       => 'field_options',
			'frm_forms'        => 'options',
		);
		$have = get_transient( 'aiba_form_tables' );
		if ( ! is_array( $have ) ) {
			$have = array();
			foreach ( array_keys( $tables ) as $t ) {
				if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->prefix . $t ) ) ) { // phpcs:ignore WordPress.DB
					$have[] = $t;
				}
			}
			set_transient( 'aiba_form_tables', $have, HOUR_IN_SECONDS );
		}
		$quiet = $wpdb->suppress_errors( true );
		foreach ( $have as $t ) {
			$col       = $tables[ $t ];
			$out[ $t ] = $wpdb->get_row( $wpdb->prepare( 'SELECT COUNT(*) AS n, SUM(LENGTH(%i)) AS l FROM %i', $col, $wpdb->prefix . $t ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- a quick change check of form plugin tables.
		}
		$wpdb->suppress_errors( $quiet );
		// The forms are described as links ('|links'); an add-on that fills them in gives its own fingerprint.
		return (string) apply_filters( 'aiba_forms_signature', md5( wp_json_encode( $out ) . '|' . (int) self::enabled() . '|links' ) );
	}

	/** The forms for the AI's knowledge: what each is for and on which page it is (the assistant gives the link). */
	public static function knowledge_text( array $forms ) {
		if ( ! $forms || ! self::enabled() ) {
			return '';
		}
		$out = "\n## Forms on this website (the visitor fills them in on their page: give the link, see FORMS)\n";
		foreach ( $forms as $f ) {
			$where = array();
			foreach ( array_slice( $f['pages'], 0, 2 ) as $p ) {
				$where[] = $p['title'] . ' ' . $p['url'];
			}
			$out .= '- ' . $f['title'] . ' — ' . self::purpose_label( $f['purpose'] ) . '. On: ' . implode( '; ', $where ) . "\n";
		}
		// Add-ons that fill in the forms describe them with their questions.
		return (string) apply_filters( 'aiba_forms_knowledge_text', $out, $forms );
	}

	/** What the AI is told about the forms: it gives the link to the right page, the visitor fills the form in there. */
	public static function prompt_rules() {
		if ( ! self::enabled() || ! self::all() ) {
			return '';
		}
		return "\nFORMS (the forms listed under \"Forms on this website\")\n"
			. "- You can't fill in or send forms here in the chat. When the visitor wants to book, ask for something, get a quote, apply, register or contact the business, give them the link to the page with the right form (a markdown link with the page's URL from that list) and say they can fill it in there. If they are already on that page (see THE VISITOR IS LOOKING AT), tell them the form is right there on this page.\n"
			. "- Never ask for their details for a form, never offer to fill in or send a form for them, and never say that anything was sent or booked.\n";
	}

	/** The page the visitor is looking at and the forms on it, for the AI (changes with every message). */
	public static function prompt_state( $sid, $page = array() ) {
		if ( ! self::enabled() || ! is_array( $page ) || empty( $page['url'] ) ) {
			return '';
		}
		$out = "\nTHE VISITOR IS LOOKING AT: " . ( '' !== $page['title'] ? $page['title'] . ' ' : '' ) . $page['url'];
		if ( ! empty( $page['forms'] ) ) {
			$list = array();
			foreach ( $page['forms'] as $k ) {
				$fm     = self::get( $k );
				$list[] = $fm ? '"' . $fm['title'] . '"' : 'a form';
			}
			$out .= '. Forms on this page: ' . implode( ', ', array_unique( $list ) ) . '. "This form" means one of these: the visitor fills it in right here on this page.';
		}
		return $out;
	}
}
