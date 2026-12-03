<?php
/**
 * Safe "tools" the AI may call. The AI never touches the database directly —
 * it can only call these read-only functions, which return public information.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AIBA_Tools {

	/** @var array Actions for the browser, e.g. open a page. */
	public $actions = array();

	/** @var array Products the AI looked up: id => 'search' | 'details' (shown as cards when the answer names them). */
	public $found = array();

	/** @var string The chat's session id (used to know whether the visitor confirmed their email). */
	public $session = '';

	/** @var bool Shorter tool results, for providers with small token limits (Groq's free tier). */
	public $compact = false;

	/** @var bool The visitor gave order details in this turn (kept out of the conversation log). */
	public $private = false;

	/** @var array */
	protected $settings;

	public function __construct( $settings ) {
		$this->settings = $settings;
	}

	/**
	 * Tool definitions in a neutral format: name, description, parameters (JSON schema).
	 */
	public function definitions() {
		$defs = array(
			array(
				'name'        => 'search_site_content',
				'description' => 'Search this website\'s pages and posts when the answer is not in the business information.',
				'parameters'  => array(
					'type'       => 'object',
					'properties' => array(
						'query' => array(
							'type'        => 'string',
							'description' => 'A few keywords, usually in English, e.g. "warranty".',
						),
					),
					'required'   => array( 'query' ),
				),
			),
		);

		if ( AIBA_Knowledge::has_woocommerce() ) {
			$defs[] = array(
				'name'        => 'search_products',
				'description' => 'Search the store\'s products (name, price, stock, sizes, colours and other options, link). Use for any product, price, stock, size, colour or recommendation question.',
				'parameters'  => array(
					'type'       => 'object',
					'properties' => array(
						'query'         => array(
							'type'        => 'string',
							'description' => 'Keywords, usually in English, e.g. "dog shampoo". May be empty when filtering by category.',
						),
						'category'      => array(
							'type'        => 'string',
							'description' => 'Optional product category name.',
						),
						'min_price'     => array(
							'type'        => 'number',
							'description' => 'Minimum price.',
						),
						'max_price'     => array(
							'type'        => 'number',
							'description' => 'Maximum price.',
						),
						'in_stock_only' => array(
							'type'        => 'boolean',
							'description' => 'Only in-stock products.',
						),
					),
					'required'   => array( 'query' ),
				),
			);
			$defs[] = array(
				'name'        => 'get_product_details',
				'description' => 'Full details of one product: description, every size/colour option with its price and stock, SKU, weight.',
				'parameters'  => array(
					'type'       => 'object',
					'properties' => array(
						'product_id' => array(
							'type'        => 'integer',
							'description' => 'Product id from search_products.',
						),
					),
					'required'   => array( 'product_id' ),
				),
			);
			$defs[] = array(
				'name'        => 'add_to_cart',
				'description' => 'Add a product to the visitor\'s cart when they want to buy it or say yes to adding it. Only adds more: to change the quantity of a product already in the cart, or to remove it, use update_cart. For products with something to choose (size, colour…) give the visitor\'s choice in options; if a choice is missing nothing is added and it returns need_options with the values to ask about.',
				'parameters'  => array(
					'type'       => 'object',
					'properties' => array(
						'product_id'   => array(
							'type'        => 'integer',
							'description' => 'Product id, if known.',
						),
						'product_name' => array(
							'type'        => 'string',
							'description' => 'Exact product name, if the id is not known.',
						),
						'quantity'     => array(
							'type'        => 'integer',
							'description' => 'Default 1.',
						),
						'options'      => array(
							'type'        => 'string',
							'description' => 'The visitor\'s choices for a product with options, as "Name: value" pairs separated by semicolons, using the product\'s exact values, e.g. "Size: M; Color: Black".',
						),
						'variation_id' => array(
							'type'        => 'integer',
							'description' => 'Optional: a variation_id from get_product_details, instead of options.',
						),
					),
				),
			);
			// Changing or removing what is already in the cart (offered only when the cart has something in it).
			$cart = AIBA_Cart::cart_summary();
			if ( $cart && $cart['count'] > 0 ) {
				$defs[] = array(
					'name'        => 'update_cart',
					'description' => 'Change how many of a product are in the visitor\'s cart, or remove it from the cart. Always use this (never add_to_cart) when they ask to reduce, decrease, increase, change or set a quantity, or to delete or remove a product. Without quantity or change it only returns the cart. Cart now: ' . implode( '; ', $cart['items'] ) . '.',
					'parameters'  => array(
						'type'       => 'object',
						'properties' => array(
							'product_name' => array(
								'type'        => 'string',
								'description' => 'The product in the cart, as the visitor named it.',
							),
							'product_id'   => array(
								'type'        => 'integer',
								'description' => 'Product id, if known.',
							),
							'quantity'     => array(
								'type'        => 'integer',
								'description' => 'The NEW total quantity of this product in the cart. 0 removes it.',
							),
							'change'       => array(
								'type'        => 'integer',
								'description' => 'Instead of quantity: how many to add (positive) or take away (negative). "One less" is -1, "reduce by 2" is -2.',
							),
						),
					),
				);
			}
		}

		// Sales skills: what goes with a product, upgrades, cheaper and similar products.
		if ( AIBA_Knowledge::has_woocommerce() && ! empty( $this->settings['sales_skills'] ) ) {
			$defs[] = $this->recommend_definition();
		}

		if ( ! empty( $this->settings['allow_open_pages'] ) ) {
			$defs[] = array(
				'name'        => 'open_page',
				'description' => 'Open a page of this website, ONLY when the visitor asks to open or go to a page.',
				'parameters'  => array(
					'type'       => 'object',
					'properties' => array(
						'url'   => array(
							'type'        => 'string',
							'description' => 'A URL of this website from the business information or tool results.',
						),
						'label' => array(
							'type'        => 'string',
							'description' => 'Short page name, e.g. "Contact page".',
						),
					),
					'required'   => array( 'url', 'label' ),
				),
			);
		}

		return apply_filters( 'aiba_tool_definitions', $defs, $this->settings );
	}

	/**
	 * Run a tool. Always returns an array (sent back to the AI as JSON).
	 */
	public function execute( $name, $args ) {
		$args = is_array( $args ) ? $args : array();
		try {
			switch ( $name ) {
				case 'search_site_content':
					return $this->search_site_content( isset( $args['query'] ) ? (string) $args['query'] : '' );
				case 'search_products':
					return AIBA_Knowledge::has_woocommerce() ? $this->search_products( $args ) : array( 'error' => 'This site has no online store.' );
				case 'get_product_details':
					return AIBA_Knowledge::has_woocommerce() ? $this->product_details( isset( $args['product_id'] ) ? absint( $args['product_id'] ) : 0 ) : array( 'error' => 'This site has no online store.' );
				case 'add_to_cart':
					return AIBA_Knowledge::has_woocommerce() ? $this->add_to_cart( $args ) : array( 'error' => 'This site has no online store.' );
				case 'update_cart':
				return AIBA_Knowledge::has_woocommerce() ? $this->update_cart( $args ) : array( 'error' => 'This site has no online store.' );
				case 'recommend_products':
					return AIBA_Knowledge::has_woocommerce() ? $this->recommend_products( $args ) : array( 'error' => 'This site has no online store.' );
				case 'open_page':
					return $this->open_page( isset( $args['url'] ) ? (string) $args['url'] : '', isset( $args['label'] ) ? (string) $args['label'] : '' );
			}
			$custom = apply_filters( 'aiba_execute_tool', null, $name, $args, $this );
			if ( null !== $custom ) {
				return (array) $custom;
			}
			return array( 'error' => 'Unknown tool: ' . $name );
		} catch ( \Throwable $e ) {
			return array( 'error' => 'The tool failed. Answer without it.' );
		}
	}

	protected function search_site_content( $query ) {
		$query = trim( wp_strip_all_tags( $query ) );
		if ( '' === $query ) {
			return array( 'results' => array() );
		}
		$types = (array) $this->settings['post_types'];
		if ( ! $types ) {
			return array( 'results' => array() );
		}
		$base = array(
			'post_type'        => $types,
			'post_status'      => 'publish',
			'has_password'     => false,
			'posts_per_page'   => 5,
			'no_found_rows'    => true,
			'post__not_in'     => AIBA_Knowledge::excluded_ids(),
			'suppress_filters' => false,
		);
		$posts = get_posts( array_merge( $base, array( 's' => $query ) ) );

		// WordPress search needs every word to match; fall back to individual words.
		if ( ! $posts ) {
			$seen = array();
			foreach ( $this->keywords( $query ) as $word ) {
				foreach ( get_posts( array_merge( $base, array( 's' => $word ) ) ) as $p ) {
					$seen[ $p->ID ] = $p;
				}
				if ( count( $seen ) >= 5 ) {
					break;
				}
			}
			$posts = array_slice( array_values( $seen ), 0, 5 );
		}

		$posts   = array_slice( $posts, 0, $this->compact ? 3 : 5 );
		$results = array();
		foreach ( $posts as $post ) {
			$text      = AIBA_Knowledge::post_text( $post );
			$results[] = array(
				'title'   => html_entity_decode( get_the_title( $post ), ENT_QUOTES, 'UTF-8' ),
				'url'     => get_permalink( $post ),
				'excerpt' => $this->snippet( $text, $query, $this->compact ? 700 : 1500 ),
			);
		}
		return array(
			'results' => $results,
			'note'    => $results ? '' : 'Nothing found on the website for this search.',
		);
	}

	protected function search_products( $args ) {
		$query    = isset( $args['query'] ) ? trim( wp_strip_all_tags( (string) $args['query'] ) ) : '';
		$query    = trim( preg_replace( '/["\'\x{201C}\x{201D}\x{2033}\x{2018}\x{2019}\x{2032}]+/u', ' ', $query ) ); // 65" and 65” both become 65
		$category = isset( $args['category'] ) ? trim( wp_strip_all_tags( (string) $args['category'] ) ) : '';
		$min      = isset( $args['min_price'] ) && is_numeric( $args['min_price'] ) ? (float) $args['min_price'] : null;
		$max      = isset( $args['max_price'] ) && is_numeric( $args['max_price'] ) ? (float) $args['max_price'] : null;
		$in_stock = ! empty( $args['in_stock_only'] ) || 'yes' === get_option( 'woocommerce_hide_out_of_stock_items' );

		$base = array(
			'post_type'      => 'product',
			'post_status'    => 'publish',
			'has_password'   => false,
			'posts_per_page' => 6,
			'no_found_rows'  => true,
			'fields'         => 'ids',
		);

		$tax = array(
			array(
				'taxonomy' => 'product_visibility',
				'field'    => 'name',
				'terms'    => array( 'exclude-from-search' ),
				'operator' => 'NOT IN',
			),
		);
		if ( '' !== $category ) {
			$term_ids = $this->category_ids( $category );
			if ( $term_ids ) {
				$tax[] = array(
					'taxonomy' => 'product_cat',
					'field'    => 'term_id',
					'terms'    => $term_ids,
				);
			}
		}
		$base['tax_query'] = $tax; // phpcs:ignore WordPress.DB.SlowDBQuery

		$meta = array();
		if ( $in_stock ) {
			$meta[] = array(
				'key'     => '_stock_status',
				'value'   => array( 'instock', 'onbackorder' ),
				'compare' => 'IN',
			);
		}
		if ( null !== $min ) {
			$meta[] = array(
				'key'     => '_price',
				'value'   => $min,
				'compare' => '>=',
				'type'    => 'DECIMAL(12,2)',
			);
		}
		if ( null !== $max ) {
			$meta[] = array(
				'key'     => '_price',
				'value'   => $max,
				'compare' => '<=',
				'type'    => 'DECIMAL(12,2)',
			);
		}
		if ( $meta ) {
			$base['meta_query'] = $meta; // phpcs:ignore WordPress.DB.SlowDBQuery
		}

		$ids = array();
		if ( '' !== $query ) {
			// Candidates: products matching the whole query, plus products matching any of its words.
			$score = array();
			foreach ( get_posts( array_merge( $base, array( 's' => $query, 'posts_per_page' => 20 ) ) ) as $id ) {
				$score[ $id ] = 2;
			}
			$words = $this->keywords( $query );
			if ( count( $score ) < 6 ) {
				foreach ( $words as $word ) {
					foreach ( get_posts( array_merge( $base, array( 's' => $word, 'posts_per_page' => 30 ) ) ) as $id ) {
						$score[ $id ] = ( isset( $score[ $id ] ) ? $score[ $id ] : 0 ) + 0.5;
					}
				}
			}
			// Best match first: every query word found in the product name counts (S90C beats S95C for "S90C").
			foreach ( array_keys( $score ) as $id ) {
				$title = $this->lower( html_entity_decode( get_the_title( $id ), ENT_QUOTES, 'UTF-8' ) );
				foreach ( $words as $word ) {
					// Two-letter words must be a whole word in the name, so "tv" doesn't match inside other words.
					$hit = strlen( $word ) > 2 ? false !== strpos( $title, $word ) : (bool) preg_match( '/(^|[^\p{L}\p{N}])' . preg_quote( $word, '/' ) . '($|[^\p{L}\p{N}])/u', $title );
					if ( $hit ) {
						$score[ $id ] += 1;
					}
				}
			}
			arsort( $score );
			$ids = array_keys( $score );
		} else {
			$ids = get_posts( array_merge( $base, array( 'orderby' => 'menu_order title', 'order' => 'ASC' ) ) );
		}

		$products = array();
		foreach ( array_slice( $ids, 0, $this->compact ? 5 : 6 ) as $id ) {
			$p = wc_get_product( $id );
			if ( $p && $p->is_visible() ) {
				$products[] = $this->product_summary( $p );
				if ( ! isset( $this->found[ $p->get_id() ] ) ) {
					$this->found[ $p->get_id() ] = 'search';
				}
			}
		}

		$out = array( 'products' => $products );
		if ( ! $products ) {
			$out['note'] = 'No matching products found. Suggest browsing the shop or a related category, or try different keywords.';
		}
		return $out;
	}

	protected function category_ids( $category ) {
		$ids = array();
		$by  = get_term_by( 'slug', sanitize_title( $category ), 'product_cat' );
		if ( $by ) {
			$ids[] = (int) $by->term_id;
		}
		$terms = get_terms(
			array(
				'taxonomy'   => 'product_cat',
				'name__like' => $category,
				'hide_empty' => false,
				'number'     => 10,
				'fields'     => 'ids',
			)
		);
		if ( ! is_wp_error( $terms ) ) {
			$ids = array_merge( $ids, array_map( 'intval', $terms ) );
		}
		return array_values( array_unique( $ids ) );
	}

	protected function product_summary( $p ) {
		$short = AIBA_Knowledge::clean( $p->get_short_description() ? $p->get_short_description() : $p->get_description() );
		$data  = array(
			'id'          => $p->get_id(),
			'name'        => html_entity_decode( $p->get_name(), ENT_QUOTES, 'UTF-8' ),
			'price'       => $this->price_text( $p ),
			'in_stock'    => $p->is_in_stock(),
			'url'         => $p->get_permalink(),
			'categories'  => html_entity_decode( wp_strip_all_tags( wc_get_product_category_list( $p->get_id(), ', ' ) ), ENT_QUOTES, 'UTF-8' ),
			'description' => AIBA_Knowledge::cut( $short, $this->compact ? 150 : 300 ),
		);
		$rating = (float) $p->get_average_rating();
		if ( $rating > 0 ) {
			$data['rating'] = round( $rating, 1 ) . '/5 (' . (int) $p->get_review_count() . ' reviews)';
		}
		// Sizes, colours and other options come with every search result, so "what sizes?" needs no second lookup.
		$options = AIBA_Products::options( $p );
		if ( $options ) {
			$data['options'] = array_map( function ( $v ) { return implode( ', ', $v ); }, $options );
			$choices = AIBA_Products::choices( $p );
			if ( $choices && $p->is_in_stock() ) {
				$data['options_note'] = 'To buy it the visitor chooses ' . implode( ' and ', array_keys( $choices ) ) . ' in the chat: ask which one (only these values), then call add_to_cart with options.'
					. ( $p->is_type( 'variable' ) ? ' Only in-stock values are listed; get_product_details lists each variation with its price.' : '' );
			} elseif ( $p->is_type( 'variable' ) ) {
				$data['options_note'] = 'Only in-stock values are listed (get_product_details lists each variation with its price).';
			}
		} elseif ( $p->is_type( 'variable' ) ) {
			$data['options_note'] = 'No variation is in stock right now.';
		}
		return $data;
	}

	protected function product_details( $id ) {
		$p = $id ? wc_get_product( $id ) : null;
		if ( ! $p || 'publish' !== $p->get_status() || ! $p->is_visible() || post_password_required( $id ) ) {
			return array( 'error' => 'Product not found.' );
		}
		$this->found[ $id ]  = 'details';
		$data                = $this->product_summary( $p );
		$data['description'] = AIBA_Knowledge::cut( AIBA_Knowledge::clean( $p->get_description() ), $this->compact ? 900 : 2000 );
		$short               = AIBA_Knowledge::clean( $p->get_short_description() );
		if ( $short ) {
			$data['short_description'] = AIBA_Knowledge::cut( $short, $this->compact ? 300 : 600 );
		}
		if ( $p->get_sku() ) {
			$data['sku'] = $p->get_sku();
		}
		if ( $p->managing_stock() && null !== $p->get_stock_quantity() ) {
			$data['stock_quantity'] = (int) $p->get_stock_quantity();
		}
		// Every option (size, colour…) and, for products with variations, each variation's price and stock.
		$attrs = array();
		foreach ( $p->get_attributes() as $attr ) {
			if ( ! is_object( $attr ) || ( ! $attr->get_visible() && ! $attr->get_variation() ) ) {
				continue;
			}
			$label  = wc_attribute_label( $attr->get_name(), $p );
			$values = $attr->is_taxonomy()
				? wc_get_product_terms( $p->get_id(), $attr->get_name(), array( 'fields' => 'names' ) )
				: $attr->get_options();
			$attrs[ html_entity_decode( $label, ENT_QUOTES, 'UTF-8' ) ] = implode( ', ', array_map( 'strval', (array) $values ) );
		}
		if ( $attrs ) {
			$data['attributes'] = $attrs;
		}
		if ( $p->is_type( 'variable' ) ) {
			$list = array();
			foreach ( AIBA_Products::variations( $p, $this->compact ? 20 : 40 ) as $v ) {
				$parts = array();
				foreach ( $v['options'] as $k => $val ) {
					$parts[] = $k . ': ' . ( '' === $val ? 'any' : $val );
				}
				$row = array( 'variation_id' => $v['variation_id'], 'options' => implode( ', ', $parts ), 'price' => $v['price'], 'in_stock' => $v['in_stock'] );
				if ( isset( $v['stock_quantity'] ) ) {
					$row['stock_quantity'] = $v['stock_quantity'];
				}
				$list[] = $row;
			}
			$data['variations'] = $list;
		}
		if ( $p->get_weight() ) {
			$data['weight'] = $p->get_weight() . ' ' . get_option( 'woocommerce_weight_unit' );
		}
		if ( $p->has_dimensions() ) {
			$data['dimensions'] = html_entity_decode( wc_format_dimensions( $p->get_dimensions( false ) ), ENT_QUOTES, 'UTF-8' );
		}
		$choices = $p->is_in_stock() ? AIBA_Products::choices( $p ) : array();
		if ( $choices ) {
			$data['how_to_buy'] = 'Ask which ' . implode( ' and ', array_keys( $choices ) ) . ' the visitor wants (only the listed values), then call add_to_cart with options.';
		} elseif ( $p->is_type( 'simple' ) && $p->is_purchasable() && $p->is_in_stock() ) {
			$data['add_to_cart_url'] = add_query_arg( 'add-to-cart', $p->get_id(), wc_get_cart_url() );
		} else {
			$data['how_to_buy'] = 'Open the product page to buy it.';
		}
		return $data;
	}

	protected function price_text( $p ) {
		$symbol   = html_entity_decode( get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8' );
		$decimals = wc_get_price_decimals();
		$fmt      = function ( $v ) use ( $symbol, $decimals ) {
			return $symbol . number_format_i18n( (float) $v, $decimals );
		};
		if ( $p->is_type( 'variable' ) ) {
			$min = $p->get_variation_price( 'min', true );
			$max = $p->get_variation_price( 'max', true );
			if ( '' === $min ) {
				return 'See product page';
			}
			return $min === $max ? $fmt( $min ) : $fmt( $min ) . ' – ' . $fmt( $max );
		}
		if ( '' === $p->get_price() ) {
			return 'See product page';
		}
		if ( $p->is_on_sale() && '' !== $p->get_regular_price() ) {
			return $fmt( $p->get_price() ) . ' (on sale, regular ' . $fmt( $p->get_regular_price() ) . ')';
		}
		return $fmt( $p->get_price() );
	}

	/**
	 * Add a product to the visitor's cart.
	 * - Nothing to choose: the chat widget adds it with WooCommerce's own AJAX add-to-cart (session, mini-cart and
	 *   stock checks as usual).
	 * - Something to choose (variations, or several sizes / colours listed on a product without variations):
	 *   nothing is added until every choice is made (need_options tells the AI what to ask). Then it is added here,
	 *   to the visitor's own cart (the same WooCommerce session as the shop), as the matching variation or with the
	 *   chosen options, which show in the cart, at checkout and in the order.
	 */
	protected function add_to_cart( $args ) {
		$id = isset( $args['product_id'] ) ? absint( $args['product_id'] ) : 0;
		if ( ! $id && ! empty( $args['product_name'] ) ) {
			$id = $this->find_product_id( (string) $args['product_name'] );
		}
		$p   = $id ? wc_get_product( $id ) : null;
		$vid = isset( $args['variation_id'] ) ? absint( $args['variation_id'] ) : 0;
		if ( $p && $p->is_type( 'variation' ) ) { // A variation's id was given as the product.
			$vid = $p->get_id();
			$p   = wc_get_product( $p->get_parent_id() );
		}
		if ( ! $p || 'publish' !== $p->get_status() || ! $p->is_visible() || post_password_required( $p->get_id() ) ) {
			return array( 'error' => 'Product not found. Use search_products to find the right product first.' );
		}
		if ( ! $p->is_in_stock() ) {
			return array( 'error' => 'This product is out of stock. Tell the visitor and suggest similar products.' );
		}
		$qty     = isset( $args['quantity'] ) ? max( 1, min( 99, absint( $args['quantity'] ) ) ) : 1;
		$options = isset( $args['options'] ) ? trim( wp_strip_all_tags( (string) $args['options'] ) ) : '';
		if ( $p->is_type( 'variable' ) ) {
			return $this->add_variation( $p, $qty, $vid, $options );
		}
		if ( ! $p->is_type( 'simple' ) || ! $p->is_purchasable() ) {
			return array(
				'error' => 'This product cannot be added from the chat. Ask the visitor to open the product page to buy it.',
				'url'   => $p->get_permalink(),
			);
		}
		$choices = AIBA_Products::choices( $p );
		if ( $choices ) {
			$attrs = array();
			foreach ( $choices as $label => $values ) {
				$attrs[ $label ] = array( 'label' => (string) $label, 'values' => array_combine( $values, $values ) );
			}
			$picked = $this->pick_options( $attrs, $options );
			if ( isset( $picked['error'] ) && ! isset( $attrs['error'] ) ) {
				return $picked;
			}
			$text    = $this->options_text( $attrs, $picked );
			$missing = array_diff_key( $attrs, $picked );
			if ( $missing ) {
				$ask = array();
				foreach ( $missing as $a ) {
					$ask[ $a['label'] ] = implode( ', ', $a['values'] );
				}
				return $this->need_options( $p, $ask, $text, $qty );
			}
			$chosen = array();
			foreach ( $picked as $k => $val ) {
				$chosen[ $attrs[ $k ]['label'] ] = sanitize_text_field( $attrs[ $k ]['values'][ $val ] );
			}
			return $this->cart_add( $p, $qty, 0, array(), array( 'aiba_options' => $chosen ), $text );
		}
		// Nothing to choose.
		foreach ( $this->actions as $a ) {
			if ( isset( $a['type'], $a['product_id'] ) && 'add_to_cart' === $a['type'] && (int) $a['product_id'] === $p->get_id() ) {
				return array( 'ok' => true, 'note' => 'Already being added.' );
			}
		}
		$this->actions[] = array(
			'type'       => 'add_to_cart',
			'product_id' => $p->get_id(),
			'quantity'   => $qty,
			'name'       => html_entity_decode( wp_strip_all_tags( $p->get_name() ), ENT_QUOTES, 'UTF-8' ),
			'url'        => $p->get_permalink(),
		);
		return array(
			'ok'   => true,
			'note' => 'The chat adds ' . $qty . ' of this product to the visitor\'s cart right after your reply'
				. ' and shows View cart and Checkout buttons. Confirm briefly in one short sentence'
				. '; do not paste links.',
		);
	}

	/** A product with variations: the variation that matches the visitor's choices, added to their cart. */
	protected function add_variation( $p, $qty, $vid, $options ) {
		$attrs = array();
		foreach ( $p->get_variation_attributes() as $name => $vals ) {
			$map = array();
			foreach ( (array) $vals as $v ) {
				$disp = (string) $v;
				if ( taxonomy_exists( $name ) ) {
					$t    = get_term_by( 'slug', $v, $name );
					$disp = $t ? $t->name : $disp;
				}
				$map[ (string) $v ] = html_entity_decode( $disp, ENT_QUOTES, 'UTF-8' );
			}
			$attrs[ $name ] = array(
				'label'  => html_entity_decode( wc_attribute_label( $name, $p ), ENT_QUOTES, 'UTF-8' ),
				'values' => $map,
				'field'  => 'attribute_' . sanitize_title( $name ),
			);
		}
		if ( ! $attrs ) {
			return array( 'error' => 'This product cannot be added from the chat. Ask the visitor to open the product page.', 'url' => $p->get_permalink() );
		}
		// A variation the AI picked from get_product_details.
		$picked = array();
		$v      = $vid ? wc_get_product( $vid ) : null;
		if ( $v && (int) $v->get_parent_id() === $p->get_id() ) {
			$va = $v->get_variation_attributes();
			foreach ( $attrs as $name => $a ) {
				if ( isset( $va[ $a['field'] ] ) && '' !== (string) $va[ $a['field'] ] && isset( $a['values'][ $va[ $a['field'] ] ] ) ) {
					$picked[ $name ] = (string) $va[ $a['field'] ];
				}
			}
		}
		$more = $this->pick_options( $attrs, $options );
		if ( isset( $more['error'] ) && ! isset( $attrs['error'] ) ) {
			return $more;
		}
		$picked = $more + $picked; // The visitor's words win over the variation id.
		// What can be bought right now, given what has been chosen.
		$avail  = array_fill_keys( array_keys( $attrs ), array() );
		$combos = array();
		foreach ( $p->get_children() as $cid ) {
			$c = wc_get_product( $cid );
			if ( ! $c || 'publish' !== $c->get_status() || ! $c->is_in_stock() || ! $c->is_purchasable() ) {
				continue;
			}
			$ca   = $c->get_variation_attributes();
			$fits = true;
			foreach ( $picked as $name => $val ) {
				$have = isset( $ca[ $attrs[ $name ]['field'] ] ) ? (string) $ca[ $attrs[ $name ]['field'] ] : '';
				if ( '' !== $have && strtolower( $have ) !== strtolower( (string) $val ) ) {
					$fits = false;
					break;
				}
			}
			$desc = array();
			foreach ( $attrs as $name => $a ) {
				$have   = isset( $ca[ $a['field'] ] ) ? (string) $ca[ $a['field'] ] : '';
				$desc[] = $a['label'] . ': ' . ( '' === $have ? 'any' : ( isset( $a['values'][ $have ] ) ? $a['values'][ $have ] : $have ) );
				if ( $fits && ! isset( $picked[ $name ] ) ) {
					foreach ( ( '' === $have ? array_keys( $a['values'] ) : array( $have ) ) as $k ) {
						if ( isset( $a['values'][ $k ] ) && ! in_array( (string) $k, $avail[ $name ], true ) ) {
							$avail[ $name ][] = (string) $k;
						}
					}
				}
			}
			if ( count( $combos ) < 12 ) {
				$combos[] = implode( ', ', $desc );
			}
		}
		$text    = $this->options_text( $attrs, $picked );
		$instock = $combos ? implode( ' | ', $combos ) : 'nothing';
		$missing = array_diff_key( $attrs, $picked );
		if ( $missing ) {
			$ask = array();
			foreach ( $missing as $name => $a ) {
				if ( ! $avail[ $name ] ) {
					return array( 'error' => 'Nothing with ' . ( '' !== $text ? $text : 'these options' ) . ' is in stock. In stock: ' . $instock . '. Tell the visitor and offer what is in stock.' );
				}
				$vals = array();
				foreach ( $a['values'] as $k => $disp ) {
					if ( in_array( (string) $k, $avail[ $name ], true ) ) {
						$vals[] = $disp;
					}
				}
				if ( preg_match( '/size/i', $a['label'] ) ) {
					$vals = AIBA_Products::sort_sizes( $vals );
				}
				$ask[ $a['label'] ] = implode( ', ', $vals );
			}
			return $this->need_options( $p, $ask, $text, $qty );
		}
		$match = array();
		foreach ( $attrs as $name => $a ) {
			$match[ $a['field'] ] = $picked[ $name ];
		}
		$found = WC_Data_Store::load( 'product' )->find_matching_product_variation( $p, $match );
		$v     = $found ? wc_get_product( $found ) : null;
		if ( ! $v || ! $v->is_in_stock() || ! $v->is_purchasable() ) {
			return array( 'error' => $text . ' is not available' . ( $v ? ' (out of stock)' : '' ) . '. In stock: ' . $instock . '. Tell the visitor and ask whether they would like one of these.' );
		}
		return $this->cart_add( $p, $qty, $v->get_id(), $match, array(), $text );
	}

	/** Nothing added yet: what the AI has to ask the visitor. */
	protected function need_options( $p, array $ask, $chosen_text, $qty ) {
		$eg = array();
		foreach ( $ask as $label => $vals ) {
			$first = explode( ', ', $vals );
			$eg[]  = $label . ': ' . $first[0];
		}
		$out = array(
			'need_options' => true,
			'product'      => html_entity_decode( wp_strip_all_tags( $p->get_name() ), ENT_QUOTES, 'UTF-8' ),
			'product_id'   => $p->get_id(),
			'quantity'     => $qty,
			'choose'       => $ask,
		);
		if ( '' !== $chosen_text ) {
			$out['already_chosen'] = $chosen_text;
		}
		$out['note'] = 'Nothing was added yet. Ask the visitor which ' . implode( ' and ', array_keys( $ask ) ) . ' they want, in one short question that names only these values. When they answer, call add_to_cart again with this product_id, the quantity and options holding every choice'
			. ( '' !== $chosen_text ? ' (also ' . $chosen_text . ')' : '' ) . ', e.g. "' . implode( '; ', $eg ) . '". Never choose for them.';
		return $out;
	}

	/**
	 * The visitor's choices from "Size: M; Color: Black" (or just "M, Black"): attribute key => value key.
	 * array( 'error' => ... ) when a value isn't one of the product's.
	 */
	protected function pick_options( array $attrs, $text ) {
		$picked = array();
		if ( '' === trim( (string) $text ) ) {
			return $picked;
		}
		$parts = array();
		foreach ( preg_split( '/[;\n|]+/u', (string) $text ) as $chunk ) {
			foreach ( preg_split( '/,\s*(?=[^,:]+:)/u', $chunk ) as $piece ) {
				if ( '' !== trim( $piece ) ) {
					$parts[] = trim( $piece );
				}
			}
		}
		$loose = array();
		foreach ( $parts as $piece ) {
			if ( false !== strpos( $piece, ':' ) ) {
				list( $lab, $val ) = array_map( 'trim', explode( ':', $piece, 2 ) );
				$key = $this->match_attr( $attrs, $lab );
				if ( null === $key ) {
					$loose[] = $val; // An unknown name: try the value on its own.
					continue;
				}
				$hit = $this->match_value( $attrs[ $key ]['values'], $val );
				if ( null === $hit ) {
					return array( 'error' => '"' . $val . '" is not available for ' . $attrs[ $key ]['label'] . '. Available: ' . implode( ', ', $attrs[ $key ]['values'] ) . '. Nothing was added. Ask the visitor to choose one of these.' );
				}
				$picked[ $key ] = $hit;
			} else {
				foreach ( preg_split( '/\s*,\s*/u', $piece ) as $v ) {
					if ( '' !== $v ) {
						$loose[] = $v;
					}
				}
			}
		}
		foreach ( $loose as $val ) {
			$found = array();
			foreach ( $attrs as $key => $a ) {
				if ( isset( $picked[ $key ] ) ) {
					continue;
				}
				$hit = $this->match_value( $a['values'], $val );
				if ( null !== $hit ) {
					$found[ $key ] = $hit;
				}
			}
			if ( 1 === count( $found ) ) {
				$picked = $picked + $found;
			} elseif ( ! $found ) {
				$all = array();
				foreach ( $attrs as $a ) {
					$all[] = $a['label'] . ': ' . implode( ', ', $a['values'] );
				}
				return array( 'error' => '"' . $val . '" is not one of this product\'s options (' . implode( '; ', $all ) . '). Nothing was added. Ask the visitor to choose from these.' );
			}
		}
		return $picked;
	}

	protected function match_attr( array $attrs, $label ) {
		$n = str_replace( 'colour', 'color', $this->opt_norm( preg_replace( '/^(attribute_)?(pa_)?/i', '', (string) $label ), false ) );
		if ( '' === $n ) {
			return null;
		}
		foreach ( $attrs as $key => $a ) {
			foreach ( array( $a['label'], preg_replace( '/^pa_/', '', (string) $key ) ) as $cand ) {
				$c = str_replace( 'colour', 'color', $this->opt_norm( $cand, false ) );
				if ( '' !== $c && ( $c === $n || false !== strpos( $n, $c ) || false !== strpos( $c, $n ) ) ) {
					return $key;
				}
			}
		}
		return null;
	}

	/** The value key the visitor means (exact, a common way of saying a size, or one clear partial match). */
	protected function match_value( array $values, $want ) {
		$w = $this->opt_norm( $want );
		if ( '' === $w ) {
			return null;
		}
		foreach ( $values as $key => $disp ) {
			if ( $this->opt_norm( $disp ) === $w || $this->opt_norm( (string) $key ) === $w ) {
				return (string) $key;
			}
		}
		$hits = array();
		if ( strlen( $w ) >= 3 ) {
			foreach ( $values as $key => $disp ) {
				$d = $this->opt_norm( $disp );
				if ( strlen( $d ) >= 3 && ( false !== strpos( $d, $w ) || false !== strpos( $w, $d ) ) ) {
					$hits[] = (string) $key;
				}
			}
		}
		return 1 === count( $hits ) ? $hits[0] : null;
	}

	/** Lower case without spaces or dashes; "medium" / "मीडियम" = M, "extra large" = XL and so on. */
	protected function opt_norm( $text, $sizes = true ) {
		$t = $this->lower( html_entity_decode( (string) $text, ENT_QUOTES, 'UTF-8' ) );
		if ( $sizes ) {
			$t = preg_replace( '/^(size|colou?r)\s*/u', '', $t ); // "size M" is "M" (not for option names)
		}
		$t = (string) preg_replace( '/[\s\-_.\/]+/u', '', $t );
		if ( ! $sizes ) {
			return $t;
		}
		$same = array(
			'extrasmall' => 'xs', 'xsmall' => 'xs', 'small' => 's', 'medium' => 'm', 'med' => 'm', 'large' => 'l',
			'extralarge' => 'xl', 'xlarge' => 'xl', 'doubleextralarge' => 'xxl', 'doublexl' => 'xxl', '2xl' => 'xxl',
			'xxlarge' => 'xxl', 'tripleextralarge' => 'xxxl', '3xl' => 'xxxl', 'grey' => 'gray',
			'एक्सट्रास्मॉल' => 'xs', 'स्मॉल' => 's', 'मीडियम' => 'm', 'लार्ज' => 'l', 'एक्सट्रालार्ज' => 'xl', 'एक्सएल' => 'xl',
		);
		return isset( $same[ $t ] ) ? $same[ $t ] : $t;
	}

	/** "Size: M; Color: Black" */
	protected function options_text( array $attrs, array $picked ) {
		$out = array();
		foreach ( $attrs as $key => $a ) {
			if ( isset( $picked[ $key ] ) ) {
				$out[] = $a['label'] . ': ' . ( isset( $a['values'][ $picked[ $key ] ] ) ? $a['values'][ $picked[ $key ] ] : $picked[ $key ] );
			}
		}
		return implode( '; ', $out );
	}

	/** Adds to the visitor's own cart here (their WooCommerce session), so the AI gets the real result. */
	protected function cart_add( $p, $qty, $vid, array $variation, array $data, $chosen_text ) {
		$name  = html_entity_decode( wp_strip_all_tags( $p->get_name() ), ENT_QUOTES, 'UTF-8' );
		$label = $name . ( '' !== $chosen_text ? ' (' . $chosen_text . ')' : '' );
		foreach ( $this->actions as $a ) {
			if ( isset( $a['type'], $a['product_id'], $a['options'] ) && 'cart_added' === $a['type'] && (int) $a['product_id'] === $p->get_id() && $a['options'] === $chosen_text ) {
				return array( 'ok' => true, 'note' => 'Already added.' );
			}
		}
		if ( ! AIBA_Cart::load_cart() ) {
			return array( 'error' => 'The cart can\'t be changed from the chat right now. Ask the visitor to add it on the product page.', 'url' => $p->get_permalink() );
		}
		$before = function_exists( 'wc_get_notices' ) ? wc_get_notices() : array();
		if ( function_exists( 'wc_clear_notices' ) ) {
			wc_clear_notices();
		}
		$key = false;
		$why = '';
		try {
			$key = WC()->cart->add_to_cart( $p->get_id(), $qty, (int) $vid, $variation, $data );
		} catch ( \Throwable $e ) {
			$why = $e->getMessage();
		}
		if ( function_exists( 'wc_get_notices' ) ) {
			foreach ( (array) wc_get_notices( 'error' ) as $n ) {
				$why .= ' ' . ( is_array( $n ) && isset( $n['notice'] ) ? $n['notice'] : ( is_string( $n ) ? $n : '' ) );
			}
			wc_clear_notices();
			if ( $before && function_exists( 'wc_set_notices' ) ) {
				wc_set_notices( $before ); // The visitor's own messages on the shop pages stay as they were.
			}
		}
		if ( ! $key ) {
			$why = trim( html_entity_decode( wp_strip_all_tags( $why ), ENT_QUOTES, 'UTF-8' ) );
			return array( 'error' => 'It could not be added' . ( '' !== $why ? ': ' . $why : '' ) . '. Tell the visitor in one short sentence.' );
		}
		WC()->cart->calculate_totals(); // Also saves the cart in the visitor's session.
		$this->actions[] = array(
			'type'         => 'cart_added',
			'product_id'   => $p->get_id(),
			'variation_id' => (int) $vid,
			'quantity'     => $qty,
			'options'      => $chosen_text,
			'name'         => $label,
			'url'          => $p->get_permalink(),
		);
		return array(
			'ok'    => true,
			'added' => $qty . ' x ' . $label,
			'cart'  => $this->cart_lines(),
			'note'  => 'Added to the visitor\'s cart. Reply with only one short sentence confirming what was added, with the chosen options. The chat updates the cart on the page and right after your reply'
				. ' shows View cart and Checkout buttons, so do not ask about checkout'
				. '; do not paste links.',
		);
	}
	/**
	 * Change how many of a product are in the visitor's cart, or remove it (quantity 0). Done here with the
	 * visitor's own cart (the same WooCommerce session as the shop), so the AI gets the real result (stock
	 * limits included); the chat then refreshes the page's mini-cart.
	 */
	protected function update_cart( $args ) {
		if ( ! AIBA_Cart::load_cart() ) {
			return array(
				'error' => 'The cart can\'t be changed from the chat right now. Ask the visitor to change it on the cart page.',
				'url'   => wc_get_cart_url(),
			);
		}
		$items = WC()->cart->get_cart();
		if ( ! $items ) {
			return array( 'error' => 'The visitor\'s cart is empty.' );
		}
		$key = $this->find_cart_item( $items, $args );
		if ( is_array( $key ) ) {
			return $key; // Not found, or more than one product matches: what the cart has.
		}
		$item = $items[ $key ];
		$p    = $item['data'];
		$name = html_entity_decode( wp_strip_all_tags( $p->get_name() ), ENT_QUOTES, 'UTF-8' );
		$now  = (int) $item['quantity'];
		if ( isset( $args['quantity'] ) && is_numeric( $args['quantity'] ) ) {
			$want = (int) $args['quantity'];
		} elseif ( isset( $args['change'] ) && is_numeric( $args['change'] ) ) {
			$want = $now + (int) $args['change'];
		} else {
			return array( 'cart' => $this->cart_lines(), 'note' => 'Nothing changed. Give quantity (the new total, 0 removes) or change (+/-) to change it.' );
		}
		$want = max( 0, min( 99, $want ) );
		if ( $want > 0 ) {
			$max = (int) $p->get_max_purchase_quantity(); // -1: no limit.
			if ( $max > 0 && $want > $max ) {
				return array(
					'error' => 'Only ' . $max . ' of "' . $name . '" can be ordered (stock). The cart still has ' . $now . '. Ask whether to set it to ' . $max . '.',
					'cart'  => $this->cart_lines(),
				);
			}
		}
		if ( $want === $now ) {
			return array( 'ok' => true, 'product' => $name, 'quantity_now' => $now, 'cart' => $this->cart_lines(), 'note' => 'It already had that quantity. Say so in one short sentence.' );
		}
		$ok = 0 === $want ? WC()->cart->remove_cart_item( $key ) : WC()->cart->set_quantity( $key, $want, true );
		if ( ! $ok ) {
			return array( 'error' => 'The cart could not be changed. Ask the visitor to change it on the cart page.', 'url' => wc_get_cart_url() );
		}
		WC()->cart->calculate_totals(); // Also saves the cart in the visitor's session.
		$this->actions[] = array(
			'type'       => 'cart_changed',
			'product_id' => (int) $item['product_id'],
			'removed'    => 0 === $want,
		);
		return array(
			'ok'              => true,
			'product'         => $name,
			'quantity_before' => $now,
			'quantity_now'    => $want,
			'cart'            => $this->cart_lines(),
			'note'            => ( 0 === $want ? 'Removed from the cart.' : 'Quantity changed.' ) . ' The chat updates the cart on the page. Confirm in one short sentence; do not paste links.',
		);
	}

	/** The cart item the visitor means (product id or name), or an error array with what the cart has. */
	protected function find_cart_item( array $items, array $args ) {
		$id    = isset( $args['product_id'] ) ? absint( $args['product_id'] ) : 0;
		$name  = isset( $args['product_name'] ) ? $this->lower( trim( wp_strip_all_tags( (string) $args['product_name'] ) ) ) : '';
		$words = array_values( array_filter( preg_split( '/[^\p{L}\p{N}]+/u', $name ), function ( $w ) { return strlen( $w ) >= 2; } ) );
		$score = array();
		foreach ( $items as $key => $item ) {
			if ( ! isset( $item['data'] ) || ! $item['data'] instanceof WC_Product ) {
				continue;
			}
			if ( $id && ( $id === (int) $item['product_id'] || $id === (int) $item['variation_id'] ) ) {
				return $key;
			}
			if ( '' === $name ) {
				continue;
			}
			$n = $this->lower( html_entity_decode( wp_strip_all_tags( $item['data']->get_name() ), ENT_QUOTES, 'UTF-8' ) );
			if ( $n === $name ) {
				return $key;
			}
			if ( false !== strpos( $n, $name ) || false !== strpos( $name, $n ) ) {
				$score[ $key ] = 0.95;
				continue;
			}
			$hit = 0;
			foreach ( $words as $w ) {
				if ( false !== strpos( $n, $w ) ) {
					$hit++;
				}
			}
			$score[ $key ] = $words ? $hit / count( $words ) : 0;
		}
		arsort( $score );
		$keys = array_keys( $score );
		if ( ! $keys || $score[ $keys[0] ] < 0.5 ) {
			return array( 'error' => 'That product is not in the visitor\'s cart.', 'cart' => $this->cart_lines() );
		}
		if ( isset( $keys[1] ) && $score[ $keys[1] ] >= $score[ $keys[0] ] - 0.1 ) {
			return array( 'error' => 'More than one product in the cart matches. Ask the visitor which one they mean.', 'cart' => $this->cart_lines() );
		}
		return $keys[0];
	}

	/** The cart for the AI: "name (quantity n): price" lines and the subtotal. */
	protected function cart_lines() {
		$c = AIBA_Cart::cart_summary();
		return $c ? array( 'items' => $c['items'], 'subtotal' => $c['subtotal'] ) : array();
	}

	/* ---------- sales skills ---------- */

	protected function recommend_definition() {
		return array(
			'name'        => 'recommend_products',
			'description' => 'Suggestions like a good shop assistant. kind: goes_with = items that go well with a product or the cart (accessories, add-ons); upgrade = a better model in the same category; cheaper = cheaper alternatives (for "too expensive" or a budget); similar = similar products at a similar price.',
			'parameters'  => array(
				'type'       => 'object',
				'properties' => array(
					'kind'         => array(
						'type'        => 'string',
						'description' => 'goes_with, upgrade, cheaper or similar.',
					),
					'product_id'   => array(
						'type'        => 'integer',
						'description' => 'The product to start from (id from search_products).',
					),
					'product_name' => array(
						'type'        => 'string',
						'description' => 'Or its exact name. For goes_with, empty = the cart.',
					),
					'max_price'    => array(
						'type'        => 'number',
						'description' => 'cheaper: the visitor\'s budget, if they gave one.',
					),
				),
				'required'   => array( 'kind' ),
			),
		);
	}

	protected function recommend_products( $args ) {
		$kind = isset( $args['kind'] ) && is_scalar( $args['kind'] ) ? strtolower( trim( (string) $args['kind'] ) ) : '';
		$kind = in_array( $kind, array( 'goes_with', 'upgrade', 'cheaper', 'similar' ), true ) ? $kind : 'similar';
		$id   = isset( $args['product_id'] ) ? absint( $args['product_id'] ) : 0;
		if ( ! $id && ! empty( $args['product_name'] ) ) {
			$id = $this->find_product_id( (string) $args['product_name'] );
		}
		$base = $id ? wc_get_product( $id ) : null;
		if ( $base && $base->is_type( 'variation' ) ) {
			$base = wc_get_product( $base->get_parent_id() );
		}
		$in_cart = array();
		if ( function_exists( 'WC' ) && WC()->cart ) {
			foreach ( WC()->cart->get_cart() as $line ) {
				$in_cart[] = (int) $line['product_id'];
			}
		}
		if ( ! $base && 'goes_with' === $kind && $in_cart ) {
			$base = wc_get_product( end( $in_cart ) );
		}
		if ( ! $base ) {
			return array( 'error' => 'Which product? Give product_id or the exact product_name (use search_products first).' );
		}
		$price   = (float) $base->get_price();
		$cats    = $base->get_category_ids();
		$exclude = array_values( array_unique( array_merge( array( $base->get_id() ), $in_cart ) ) );
		$linked  = array_map( 'intval', $base->get_upsell_ids() ); // Linked by the shop: always the same kind.
		switch ( $kind ) {
			case 'goes_with':
				$ids = $base->get_cross_sell_ids();
				foreach ( $in_cart as $cid ) {
					$cp = wc_get_product( $cid );
					if ( $cp ) {
						$ids = array_merge( $ids, $cp->get_cross_sell_ids() );
					}
				}
				break;
			case 'upgrade':
				$ids = array_merge( $base->get_upsell_ids(), $this->ids_by_price( $cats, $price * 1.1, max( $price * 3, $price + 1 ), 'popular', $exclude ) );
				break;
			case 'cheaper':
				$max = $price > 0 ? $price * 0.95 : 0;
				if ( isset( $args['max_price'] ) && is_numeric( $args['max_price'] ) && (float) $args['max_price'] > 0 ) {
					$max = $max > 0 ? min( $max, (float) $args['max_price'] ) : (float) $args['max_price'];
				}
				$ids = $this->ids_by_price( $cats, 0, $max, 'price_desc', $exclude );
				break;
			default:
				$ids = $this->ids_by_price( $cats, $price * 0.7, $price * 1.3, 'popular', $exclude );
		}
		$picked = array();
		$seen   = array();
		foreach ( $ids as $pid ) {
			$pid = (int) $pid;
			if ( isset( $seen[ $pid ] ) || in_array( $pid, $exclude, true ) ) {
				continue;
			}
			$seen[ $pid ] = true;
			$p            = wc_get_product( $pid );
			if ( ! $p || 'publish' !== $p->get_status() || ! $p->is_visible() || ! $p->is_in_stock() || post_password_required( $pid ) ) {
				continue;
			}
			if ( 'upgrade' === $kind && (float) $p->get_price() <= $price ) {
				continue;
			}
			$score = ( 'goes_with' === $kind || in_array( $pid, $linked, true ) ) ? 3 : $this->kind_score( $base, $p );
			if ( ! $score ) {
				continue; // A dishwasher is no upgrade for a TV, even in the same category.
			}
			$picked[] = array( $score, count( $picked ), $p );
		}
		// The same kind of product first (a leash for a harness before puppy food), then in the order found.
		usort(
			$picked,
			function ( $a, $b ) {
				return $a[0] !== $b[0] ? $b[0] - $a[0] : $a[1] - $b[1];
			}
		);
		$out = array();
		foreach ( array_slice( $picked, 0, 3 ) as $c ) {
			$this->found[ $c[2]->get_id() ] = 'search';
			$out[]                          = $this->product_summary( $c[2] );
		}
		$from = html_entity_decode( wp_strip_all_tags( $base->get_name() ), ENT_QUOTES, 'UTF-8' ) . ' (' . $this->price_text( $base ) . ')';
		if ( ! $out ) {
			return array(
				'products' => array(),
				'note'     => 'goes_with' === $kind
					? 'The shop has not linked add-ons to ' . $from . '. If a typical companion item makes sense (e.g. a case for a phone, a soundbar for a TV, a leash for a dog collar), use search_products for it; otherwise don\'t push anything.'
					: 'Nothing suitable is in stock in the same category. Say so briefly, or try search_products with other words.',
			);
		}
		return array(
			'for'      => $from,
			'kind'     => $kind,
			'products' => $out,
			'note'     => 'Suggest one or two of these by exact name and price, each with a short reason (what it adds, or how it compares to ' . $from . '). The chat shows them as cards.',
		);
	}

	/**
	 * Whether two products are the same kind of thing (a TV and a TV, not a TV and a dishwasher): a shared product tag
	 * (not a general one like "on sale"), or a shared word at the end of the name ("Smart TV", "LED TV").
	 * Filter aiba_general_tags: tags that say nothing about the kind of product.
	 */
	protected function kind_score( $a, $b ) {
		// The last word names the thing ("Smart TV" / "LED TV"; a "Headphone Stand" is a stand, not headphones).
		$wa = $this->type_words( $a->get_name() );
		$wb = $this->type_words( $b->get_name() );
		if ( $wa && $wb && end( $wa ) === end( $wb ) ) {
			return 2;
		}
		return $this->same_tag( $a, $b ) ? 1 : 0;
	}

	protected function same_tag( $a, $b ) {
		$general = array_map( 'strtolower', (array) apply_filters( 'aiba_general_tags', array( 'on sale', 'sale', 'new', 'new arrival', 'featured', 'bestseller', 'best seller', 'popular', 'trending', 'gift', 'gifts', 'wireless', 'vegan', 'organic', 'waterproof', 'grain free' ) ) );
		$tags    = function ( $id ) use ( $general ) {
			$names = wp_get_post_terms( $id, 'product_tag', array( 'fields' => 'names' ) );
			return is_wp_error( $names ) ? array() : array_diff( array_map( 'strtolower', $names ), $general );
		};
		return (bool) array_intersect( $tags( $a->get_id() ), $tags( $b->get_id() ) );
	}

	/** The last two words of a product name, which usually say what it is ("Smart TV", "Dog Harness", "Earbuds with ANC" = earbud). */
	protected function type_words( $name ) {
		$t = $this->lower( html_entity_decode( wp_strip_all_tags( (string) $name ), ENT_QUOTES, 'UTF-8' ) );
		$t = preg_replace( '/\([^)]*\)|\[[^\]]*\]/u', ' ', $t ); // "Headphones (Wired)"
		$t = preg_replace( '/\s(with|and|for|in|by|incl|including|plus)\s.*$/u', '', $t );
		preg_match_all( '/(?<![\p{L}\p{N}])\p{L}[\p{L}\-]+/u', $t, $m );
		// Words that describe rather than say what it is, and units.
		$skip  = array( 'wireless', 'smart', 'portable', 'mini', 'pro', 'max', 'plus', 'premium', 'classic', 'digital', 'electric', 'automatic', 'adjustable', 'new', 'true', 'ready', 'full', 'hd', 'uhd', 'led', 'inch', 'large', 'small', 'medium', 'set', 'pack', 'kit', 'cu', 'ft', 'ml', 'kg', 'mm', 'cm', 'oz', 'lb' );
		$words = array_values( array_diff( $m[0], $skip ) );
		if ( count( $words ) > 1 ) {
			array_shift( $words ); // The first word is usually the brand.
		}
		$out = array();
		foreach ( array_slice( $words, -2 ) as $w ) {
			if ( preg_match( '/ies$/', $w ) ) {
				$w = substr( $w, 0, -3 ) . 'y';
			} elseif ( preg_match( '/(ses|xes|ches|shes)$/', $w ) ) {
				$w = substr( $w, 0, -2 );
			} elseif ( strlen( $w ) > 3 && preg_match( '/[^s]s$/', $w ) ) {
				$w = substr( $w, 0, -1 );
			}
			$out[] = $w;
		}
		return $out;
	}

	/** Products in the same categories within a price range: 'popular' (best sellers first) or 'price_desc'. */
	protected function ids_by_price( array $cats, $min, $max, $order, array $exclude ) {
		if ( ! $cats || $max <= 0 ) {
			return array();
		}
		$q = array(
			'post_type'        => 'product',
			'post_status'      => 'publish',
			'posts_per_page'   => 60,
			'fields'           => 'ids',
			'no_found_rows'    => true,
			'suppress_filters' => false,
			'post__not_in'     => array_map( 'intval', $exclude ),
			'tax_query'        => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
				'relation' => 'AND',
				array(
					'taxonomy' => 'product_cat',
					'field'    => 'term_id',
					'terms'    => array_map( 'intval', $cats ),
				),
				array(
					'taxonomy' => 'product_visibility',
					'field'    => 'name',
					'terms'    => array( 'exclude-from-catalog', 'outofstock' ),
					'operator' => 'NOT IN',
				),
			),
			'meta_query'       => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
				'price' => array(
					'key'     => '_price',
					'value'   => array( (float) $min, (float) $max ),
					'compare' => 'BETWEEN',
					'type'    => 'DECIMAL(12,2)',
				),
			),
		);
		if ( 'price_desc' === $order ) {
			$q['orderby'] = array( 'price' => 'DESC' );
		} else {
			$q['meta_query']['sales'] = array(
				'key'  => 'total_sales',
				'type' => 'NUMERIC',
			);
			$q['orderby'] = array(
				'sales' => 'DESC',
				'date'  => 'DESC',
			);
		}
		return get_posts( $q );
	}

	protected function find_product_id( $name ) {
		$name = trim( wp_strip_all_tags( $name ) );
		if ( '' === $name ) {
			return 0;
		}
		$ids = get_posts(
			array(
				'post_type'      => 'product',
				'post_status'    => 'publish',
				's'              => $name,
				'posts_per_page' => 5,
				'fields'         => 'ids',
				'no_found_rows'  => true,
			)
		);
		foreach ( $ids as $id ) {
			if ( 0 === strcasecmp( html_entity_decode( get_the_title( $id ), ENT_QUOTES, 'UTF-8' ), $name ) ) {
				return (int) $id;
			}
		}
		return $ids ? (int) $ids[0] : 0;
	}

	protected function open_page( $url, $label ) {
		$url  = esc_url_raw( trim( $url ) );
		$home = wp_parse_url( home_url() );
		$dest = wp_parse_url( $url );
		if ( ! $url || empty( $dest['host'] ) || empty( $home['host'] ) || strtolower( $dest['host'] ) !== strtolower( $home['host'] ) ) {
			return array( 'error' => 'Only pages on this website can be opened. Give the visitor a link instead.' );
		}
		$this->actions = array(
			array(
				'type'  => 'open',
				'url'   => $url,
				'label' => sanitize_text_field( $label ),
			),
		);
		return array( 'ok' => true, 'note' => 'The page will open for the visitor right after your reply. Tell them briefly that you are opening it.' );
	}

	protected function keywords( $query ) {
		$stop  = array( 'the', 'and', 'for', 'with', 'what', 'which', 'your', 'you', 'have', 'does', 'are', 'how', 'much', 'price', 'cost', 'any', 'can', 'get', 'show', 'need', 'want', 'from', 'under', 'below', 'above' );
		$words = preg_split( '/[^\p{L}\p{N}\-]+/u', function_exists( 'mb_strtolower' ) ? mb_strtolower( $query ) : strtolower( $query ) );
		$words = array_filter(
			(array) $words,
			function ( $w ) use ( $stop ) {
				// Short numbers count too when they carry meaning, e.g. a screen size like "65".
				// Two-letter product words count too (TV, PC, CD, AC), but common short words don't.
				static $short_stop = array( 'am', 'an', 'as', 'at', 'be', 'by', 'do', 'go', 'he', 'hi', 'if', 'in', 'is', 'it', 'me', 'my', 'no', 'of', 'ok', 'on', 'or', 'so', 'to', 'up', 'us', 'we', 'ab', 'ho', 'hu', 'ji', 'ka', 'ke', 'ki', 'ko', 'na', 'ne', 'se', 'ya' );
				if ( strlen( $w ) >= 3 ) {
					return ! in_array( $w, $stop, true );
				}
				return 2 === strlen( $w ) && ( preg_match( '/\d/', $w ) || ! in_array( $w, $short_stop, true ) );
			}
		);
		// Plurals: WordPress search finds "speakers" only in text that says "speakers". Searching the word stem
		// finds both forms (speakers > speaker, watches > watch, batteries > batter: battery and batteries).
		$words = array_map( array( $this, 'stem' ), $words );
		usort(
			$words,
			function ( $a, $b ) {
				return strlen( $b ) - strlen( $a );
			}
		);
		return array_slice( array_values( array_unique( $words ) ), 0, 4 );
	}

	protected function stem( $w ) {
		if ( ! preg_match( '/^[a-z]+$/', $w ) || strlen( $w ) < 4 ) {
			return $w;
		}
		if ( preg_match( '/ies$/', $w ) && strlen( $w ) > 5 ) {
			return substr( $w, 0, -3 );
		}
		if ( preg_match( '/(s|x|z|ch|sh)es$/', $w ) ) {
			return substr( $w, 0, -2 );
		}
		if ( preg_match( '/[^su]s$/', $w ) ) {
			return substr( $w, 0, -1 );
		}
		return $w;
	}

	protected function lower( $text ) {
		return function_exists( 'mb_strtolower' ) ? mb_strtolower( (string) $text, 'UTF-8' ) : strtolower( (string) $text );
	}

	protected function snippet( $text, $query, $len ) {
		if ( strlen( $text ) <= $len ) {
			return $text;
		}
		$pos = false;
		foreach ( array_merge( array( $query ), $this->keywords( $query ) ) as $w ) {
			$pos = stripos( $text, $w );
			if ( false !== $pos ) {
				break;
			}
		}
		$start = false === $pos ? 0 : max( 0, $pos - (int) ( $len / 3 ) );
		$chunk = function_exists( 'mb_strcut' ) ? mb_strcut( $text, $start, $len, 'UTF-8' ) : substr( $text, $start, $len );
		return ( $start > 0 ? '… ' : '' ) . $chunk . ' …';
	}
}
