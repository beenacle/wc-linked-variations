<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WCLV_Frontend {

	public static function init() {
		$priority = apply_filters( 'wclv_display_priority', 25 );
		add_action( 'woocommerce_single_product_summary', array( __CLASS__, 'output' ), $priority );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
	}

	public static function enqueue_assets() {
		if ( ! is_product() ) {
			return;
		}

		wp_enqueue_style(
			'wclv-frontend',
			WCLV_PLUGIN_URL . 'assets/css/frontend.css',
			array(),
			WCLV_VERSION
		);

		wp_enqueue_script(
			'wclv-frontend',
			WCLV_PLUGIN_URL . 'assets/js/frontend.js',
			array( 'jquery' ),
			WCLV_VERSION,
			true
		);
	}

	/**
	 * Main output on the single product page.
	 */
	public static function output() {
		global $product;

		if ( ! $product instanceof WC_Product ) {
			return;
		}

		$product_id = $product->get_id();
		$groups     = WCLV_Database::get_groups_for_product( $product_id );

		if ( empty( $groups ) ) {
			return;
		}

		foreach ( $groups as $group ) {
			self::render_group( $group, $product );
		}
	}

	/**
	 * Render a single linked-variation group for the current product.
	 */
	public static function render_group( $group, $current_product ) {
		$attributes  = maybe_unserialize( $group->attributes );
		$product_ids = isset( $group->resolved_product_ids )
			? $group->resolved_product_ids
			: maybe_unserialize( $group->product_ids );

		if ( empty( $attributes ) || ! is_array( $attributes ) || empty( $product_ids ) ) {
			return;
		}

		// Load every product's post, meta and terms in a few queries instead of several per product.
		_prime_post_caches( array_map( 'intval', $product_ids ), true, true );

		$products = array();
		foreach ( $product_ids as $pid ) {
			$p = wc_get_product( $pid );
			if ( $p && self::is_displayable( $p ) ) {
				$products[ $pid ] = $p;
			}
		}

		if ( count( $products ) < 2 ) {
			return;
		}

		$current_id      = $current_product->get_id();
		$term_map        = self::get_term_map( array_merge( array_keys( $products ), array( $current_id ) ), $attributes );
		$current_attrs   = self::get_product_attribute_values( $current_id, $attributes, $term_map );
		$style           = $group->style ?: 'button';
		$show_image      = (bool) $group->show_image;

		do_action( 'wclv_before_render', $group, $current_product );

		echo '<div class="wclv-linked-variations">';

		foreach ( $attributes as $i => $attribute_slug ) {
			$taxonomy = get_taxonomy( $attribute_slug );
			$label    = $taxonomy ? $taxonomy->labels->singular_name : $attribute_slug;

			$options     = self::build_options( $attribute_slug, $attributes, $current_attrs, $products, $current_id, $term_map );
			$use_images  = $show_image && 0 === $i;

			if ( empty( $options ) ) {
				continue;
			}

			$label_id   = wp_unique_id( 'wclv-label-' );
			$control_id = wp_unique_id( 'wclv-select-' );

			echo '<div class="wclv-row">';
			if ( 'dropdown' === $style ) {
				echo '<label class="wclv-label" id="' . esc_attr( $label_id ) . '" for="' . esc_attr( $control_id ) . '">' . esc_html( $label ) . '</label>';
			} else {
				echo '<label class="wclv-label" id="' . esc_attr( $label_id ) . '">' . esc_html( $label ) . '</label>';
			}

			switch ( $style ) {
				case 'dropdown':
					self::render_dropdown( $options, $use_images, $control_id );
					break;
				case 'image':
					self::render_images( $options, $label_id );
					break;
				default:
					self::render_buttons( $options, $use_images, $label_id );
					break;
			}

			echo '</div>';
		}

		echo '</div>';

		do_action( 'wclv_after_render', $group, $current_product );
	}

	/**
	 * Build the array of selectable options for one attribute row.
	 *
	 * Each option:
	 *   term_name, term_slug, product_id, url, is_active, is_exact, in_stock, thumbnail_url, menu_order
	 *
	 * is_exact is false when no product has this value together with all of the
	 * current product's other values, and the option links to the closest match.
	 */
	private static function build_options( $attribute_slug, $all_attributes, $current_attrs, $products, $current_id, $term_map ) {
		$seen    = array();
		$options = array();

		foreach ( $products as $pid => $product ) {
			$terms = self::terms_for( $term_map, $pid, $attribute_slug );
			if ( empty( $terms ) ) {
				continue;
			}

			$term = $terms[0];

			if ( isset( $seen[ $term->slug ] ) ) {
				continue;
			}

			// The current product's own value is active regardless of which product in the group carries it first.
			$is_active = isset( $current_attrs[ $attribute_slug ] ) && $term->slug === $current_attrs[ $attribute_slug ];
			$is_exact  = true;

			if ( $is_active ) {
				$pid     = $current_id;
				$product = isset( $products[ $current_id ] ) ? $products[ $current_id ] : $product;
			} else {
				$match = self::find_matching_product( $attribute_slug, $term->slug, $all_attributes, $current_attrs, $products, $term_map );

				/**
				 * Filter whether a value with no exact match for the current product's
				 * other values is still offered, linking to the closest match. Return
				 * false to hide such values, as before 1.2.8.
				 *
				 * @param bool    $link           Whether to offer the closest match.
				 * @param string  $attribute_slug The attribute taxonomy.
				 * @param WP_Term $term           The value being offered.
				 */
				if ( ! $match || ( ! $match['exact'] && ! apply_filters( 'wclv_link_closest_match', true, $attribute_slug, $term ) ) ) {
					continue;
				}
				$pid      = $match['product']->get_id();
				$product  = $match['product'];
				$is_exact = $match['exact'];
			}

			$url       = apply_filters( 'wclv_product_link', get_permalink( $pid ), $pid, $attribute_slug );
			$in_stock  = $product->is_in_stock();
			$thumb_url = get_the_post_thumbnail_url( $pid, 'woocommerce_gallery_thumbnail' );

			$option_label = apply_filters( 'wclv_option_label', $term->name, $term, $attribute_slug );

			$options[] = array(
				'term_name'     => $option_label,
				'term_slug'     => $term->slug,
				'product_id'    => $pid,
				'url'           => $url,
				'is_active'     => $is_active,
				'is_exact'      => $is_exact,
				'in_stock'      => $in_stock,
				'thumbnail_url' => $thumb_url ?: '',
				'menu_order'    => self::get_term_menu_order( (int) $term->term_id, $attribute_slug ),
			);

			$seen[ $term->slug ] = true;
		}

		$options = self::sort_options_by_menu_order( $options, $attribute_slug );

		return apply_filters( 'wclv_group_products', $options, $attribute_slug );
	}

	/**
	 * Sort options by WooCommerce's custom term ordering (menu order).
	 *
	 * The sort is stable: options sharing a menu order (e.g. when no custom
	 * ordering has been configured and every term reports 0) keep the relative
	 * order in which they were discovered, preserving the previous behaviour.
	 *
	 * @param array  $options        Option rows, each carrying a 'menu_order' key.
	 * @param string $attribute_slug The attribute taxonomy the options belong to.
	 * @return array
	 */
	private static function sort_options_by_menu_order( $options, $attribute_slug ) {
		/**
		 * Filter whether linked options are ordered by WooCommerce's custom
		 * term ordering. Return false to keep the product-driven order.
		 *
		 * @param bool   $respect        Whether to sort by menu order.
		 * @param string $attribute_slug The attribute taxonomy.
		 */
		if ( count( $options ) < 2 || ! apply_filters( 'wclv_respect_menu_order', true, $attribute_slug ) ) {
			return $options;
		}

		$position = 0;
		foreach ( $options as &$option ) {
			$option['_position'] = $position++;
		}
		unset( $option );

		usort( $options, function ( $a, $b ) {
			if ( $a['menu_order'] === $b['menu_order'] ) {
				return $a['_position'] <=> $b['_position'];
			}
			return $a['menu_order'] <=> $b['menu_order'];
		} );

		foreach ( $options as &$option ) {
			unset( $option['_position'] );
		}
		unset( $option );

		return $options;
	}

	/**
	 * Read a term's ordering position, honouring both WooCommerce-native and
	 * plugin-driven term ordering.
	 *
	 * WooCommerce core saves product-attribute term ordering in the term meta
	 * "order_{taxonomy}" (see wc_set_term_order). Popular third-party term
	 * ordering plugins (e.g. Post Types Order / Taxonomy Terms Order) instead
	 * store the position under the generic "order" key — even for product
	 * attributes. We therefore prefer the WooCommerce-native key and fall back
	 * to "order" so custom ordering is respected regardless of who wrote it.
	 * Terms without any stored position sort as 0.
	 *
	 * @param int    $term_id  The term ID.
	 * @param string $taxonomy The taxonomy the term belongs to.
	 * @return int
	 */
	private static function get_term_menu_order( $term_id, $taxonomy ) {
		$is_product_attribute = function_exists( 'taxonomy_is_product_attribute' )
			&& taxonomy_is_product_attribute( $taxonomy );

		$order = '';
		if ( $is_product_attribute ) {
			$order = get_term_meta( $term_id, 'order_' . $taxonomy, true );
		}

		if ( ! is_numeric( $order ) ) {
			$order = get_term_meta( $term_id, 'order', true );
		}

		return is_numeric( $order ) ? (int) $order : 0;
	}

	/**
	 * Find the product to link to for a value of the attribute being switched.
	 *
	 * Prefers a product with the desired value that also has all of the current
	 * product's other values (an exact match, as a variable product would).
	 * Otherwise returns the closest match: the product sharing the most of those
	 * values, where earlier attributes in the group's order count for more than
	 * all later ones combined, then in-stock before out-of-stock, then group order.
	 *
	 * @return array{product:WC_Product,exact:bool}|null Null when no product has the value.
	 */
	private static function find_matching_product( $switching_attr, $desired_term_slug, $all_attributes, $current_attrs, $products, $term_map ) {
		$others = array_values( array_diff( $all_attributes, array( $switching_attr ) ) );
		$best   = null;

		foreach ( $products as $pid => $product ) {
			$p_slugs = wp_list_pluck( self::terms_for( $term_map, $pid, $switching_attr ), 'slug' );
			if ( ! in_array( $desired_term_slug, $p_slugs, true ) ) {
				continue;
			}

			$score   = 0;
			$matched = 0;
			foreach ( $others as $position => $attr_slug ) {
				$other_slugs = wp_list_pluck( self::terms_for( $term_map, $pid, $attr_slug ), 'slug' );
				if ( isset( $current_attrs[ $attr_slug ] ) && in_array( $current_attrs[ $attr_slug ], $other_slugs, true ) ) {
					$score += 1 << ( count( $others ) - $position );
					$matched++;
				}
			}

			if ( count( $others ) === $matched ) {
				return array(
					'product' => $product,
					'exact'   => true,
				);
			}

			$score += $product->is_in_stock() ? 1 : 0;
			if ( null === $best || $score > $best['score'] ) {
				$best = array(
					'product' => $product,
					'score'   => $score,
				);
			}
		}

		return $best ? array(
			'product' => $best['product'],
			'exact'   => false,
		) : null;
	}

	/**
	 * Whether a linked product may be surfaced on the storefront.
	 *
	 * Only published products are shown to visitors, matching the taxonomy
	 * resolver (WCLV_Database::resolve_taxonomy_products) which queries
	 * post_status => 'publish'. This keeps unpublished products — drafts,
	 * private, scheduled — out of the switcher even when an admin selected
	 * them in the backend, or when a previously-published product was later
	 * unpublished.
	 */
	private static function is_displayable( $product ) {
		$displayable = ( 'publish' === get_post_status( $product->get_id() ) );

		/**
		 * Filter whether a linked product is shown on the storefront.
		 *
		 * @param bool       $displayable Whether the product should render.
		 * @param WC_Product $product     The linked product.
		 */
		return (bool) apply_filters( 'wclv_is_product_displayable', $displayable, $product );
	}

	/**
	 * Get current product's term slug for each linked attribute.
	 */
	private static function get_product_attribute_values( $product_id, $attributes, $term_map ) {
		$values = array();
		foreach ( $attributes as $attr_slug ) {
			$terms = self::terms_for( $term_map, $product_id, $attr_slug );
			if ( ! empty( $terms ) ) {
				$values[ $attr_slug ] = $terms[0]->slug;
			}
		}
		return $values;
	}

	/**
	 * Load every product's terms for the linked attributes up front: one query
	 * per attribute instead of one per product, option and comparison.
	 *
	 * Queried per taxonomy, with wp_get_post_terms()' defaults, so terms come
	 * back in the same order as before (WooCommerce only applies its custom
	 * attribute ordering to single-taxonomy queries).
	 *
	 * @param int[]    $product_ids Product IDs.
	 * @param string[] $attributes  Attribute taxonomies.
	 * @return array<int, array<string, WP_Term[]>> Terms keyed by product ID, then taxonomy.
	 */
	private static function get_term_map( $product_ids, $attributes ) {
		$map         = array();
		$term_ids    = array();
		$product_ids = array_values( array_unique( array_map( 'intval', $product_ids ) ) );

		foreach ( $attributes as $attr_slug ) {
			$terms = wp_get_object_terms( $product_ids, $attr_slug, array( 'fields' => 'all_with_object_id' ) );
			if ( is_wp_error( $terms ) ) {
				continue;
			}
			foreach ( $terms as $term ) {
				$map[ (int) $term->object_id ][ $attr_slug ][] = $term;
				$term_ids[]                                     = (int) $term->term_id;
			}
		}

		// Term order is read per option from term meta; load it for all terms at once.
		if ( ! empty( $term_ids ) ) {
			update_termmeta_cache( array_unique( $term_ids ) );
		}

		return $map;
	}

	private static function terms_for( $term_map, $product_id, $attr_slug ) {
		return isset( $term_map[ (int) $product_id ][ $attr_slug ] ) ? $term_map[ (int) $product_id ][ $attr_slug ] : array();
	}

	/* ── Render helpers ────────────────────────────────────────── */

	/**
	 * Whether an out-of-stock option still links to its product, so shoppers can
	 * see it or sign up for back-in-stock alerts.
	 */
	private static function links_out_of_stock( $opt ) {
		/**
		 * Filter whether out-of-stock options link to their product. Return false
		 * to render them as non-clickable, as before 1.2.8.
		 *
		 * @param bool  $link Whether to link.
		 * @param array $opt  The option being rendered.
		 */
		return (bool) apply_filters( 'wclv_link_out_of_stock', true, $opt );
	}

	/**
	 * Modifier classes and link state shared by the button and image styles.
	 *
	 * @return array{classes:string[],linked:bool,active:bool}
	 */
	private static function option_state( $opt, $base ) {
		$classes = array( $base );
		$linked  = ! $opt['is_active'];

		if ( $opt['is_active'] ) {
			$classes[] = $base . '--active';
		}
		if ( ! $opt['in_stock'] ) {
			if ( ! $opt['is_active'] && self::links_out_of_stock( $opt ) ) {
				$classes[] = $base . '--out-of-stock';
			} else {
				$classes[] = $base . '--disabled';
				$linked    = false;
			}
		}
		if ( isset( $opt['is_exact'] ) && ! $opt['is_exact'] ) {
			$classes[] = $base . '--closest';
		}

		return array(
			'classes' => $classes,
			'linked'  => $linked,
			'active'  => (bool) $opt['is_active'],
		);
	}

	/**
	 * Screen-reader text for states shown only visually.
	 */
	private static function sr_state_text( $opt ) {
		return $opt['in_stock'] ? '' : '<span class="wclv-sr-only"> (' . esc_html__( 'Out of stock', 'wc-linked-variations' ) . ')</span>';
	}

	private static function open_tag( $state, $url, $extra = '' ) {
		$attrs = ' class="' . esc_attr( implode( ' ', $state['classes'] ) ) . '"' . $extra;
		if ( $state['linked'] ) {
			return '<a href="' . esc_url( $url ) . '"' . $attrs . '>';
		}
		return '<span' . $attrs . ( $state['active'] ? ' aria-current="true"' : '' ) . '>';
	}

	private static function render_buttons( $options, $use_images, $label_id ) {
		echo '<div class="wclv-options wclv-options--buttons" role="group" aria-labelledby="' . esc_attr( $label_id ) . '">';
		foreach ( $options as $opt ) {
			$state = self::option_state( $opt, 'wclv-btn' );
			$html  = self::open_tag( $state, $opt['url'] );

			if ( $use_images && $opt['thumbnail_url'] ) {
				$html .= '<img src="' . esc_url( $opt['thumbnail_url'] ) . '" alt="' . esc_attr( $opt['term_name'] ) . '" class="wclv-btn__img">';
			}

			$html .= '<span class="wclv-btn__label">' . esc_html( $opt['term_name'] ) . '</span>' . self::sr_state_text( $opt );

			$html .= $state['linked'] ? '</a>' : '</span>';

			echo wp_kses_post( apply_filters( 'wclv_option_html', $html, $opt ) );
		}
		echo '</div>';
	}

	private static function render_dropdown( $options, $use_images, $control_id ) {
		echo '<div class="wclv-options wclv-options--dropdown">';
		echo '<select class="wclv-select" id="' . esc_attr( $control_id ) . '">';
		foreach ( $options as $opt ) {
			$disabled = ( ! $opt['in_stock'] && ! self::links_out_of_stock( $opt ) ) ? ' disabled' : '';
			$selected = $opt['is_active'] ? ' selected' : '';
			$value    = $opt['is_active'] ? '' : esc_url( $opt['url'] );
			$label    = $opt['term_name'];
			if ( ! $opt['in_stock'] ) {
				$label .= ' (' . __( 'Out of stock', 'wc-linked-variations' ) . ')';
			}
			printf(
				'<option value="%s"%s%s>%s</option>',
				esc_attr( $value ),
				$selected,
				$disabled,
				esc_html( $label )
			);
		}
		echo '</select>';
		echo '</div>';
	}

	private static function render_images( $options, $label_id ) {
		echo '<div class="wclv-options wclv-options--images" role="group" aria-labelledby="' . esc_attr( $label_id ) . '">';
		foreach ( $options as $opt ) {
			$state = self::option_state( $opt, 'wclv-img-swatch' );
			$tag   = $state['linked'] ? 'a' : 'span';
			$html  = self::open_tag( $state, $opt['url'], ' title="' . esc_attr( $opt['term_name'] ) . '"' );
			if ( $opt['thumbnail_url'] ) {
				$html .= '<img src="' . esc_url( $opt['thumbnail_url'] ) . '" alt="' . esc_attr( $opt['term_name'] ) . '">';
			} else {
				$html .= '<span class="wclv-img-swatch__label">' . esc_html( $opt['term_name'] ) . '</span>';
			}
			$html .= self::sr_state_text( $opt );
			$html .= '</' . $tag . '>';

			echo wp_kses_post( apply_filters( 'wclv_option_html', $html, $opt ) );
		}
		echo '</div>';
	}
}
