<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WCLV_Ajax {

	public static function init() {
		add_action( 'wp_ajax_wclv_search_products', array( __CLASS__, 'search_products' ) );
		add_action( 'wp_ajax_wclv_get_taxonomy_terms', array( __CLASS__, 'get_taxonomy_terms' ) );
	}

	/**
	 * AJAX: Search WooCommerce products for Select2.
	 */
	public static function search_products() {
		check_ajax_referer( 'wclv_search_products', 'security' );

		if ( ! current_user_can( 'edit_products' ) ) {
			wp_send_json_error();
		}

		$term = isset( $_GET['term'] ) ? sanitize_text_field( wp_unslash( $_GET['term'] ) ) : '';

		/*
		 * Offer any editable product to the admin — including drafts, pending,
		 * scheduled and private — so groups can be assembled before everything
		 * is live. Only `trash` and `auto-draft` are excluded. The storefront
		 * still shows published products only (see WCLV_Frontend), so relaxing
		 * the selection here cannot leak unpublished products to visitors.
		 */
		$statuses = apply_filters(
			'wclv_search_product_statuses',
			array( 'publish', 'pending', 'draft', 'future', 'private' )
		);

		$limit = 30;
		$base  = array(
			'post_type'      => 'product',
			'post_status'    => $statuses,
			'posts_per_page' => $limit,
			'fields'         => 'ids',
		);

		// SKU matches first: product series often share near-identical names and differ only by SKU.
		$sku_ids = get_posts(
			$base + array(
				'meta_key'   => '_sku', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_query_meta_key
				'orderby'    => 'meta_value',
				'order'      => 'ASC',
				'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_query_meta_query
					array(
						'key'     => '_sku',
						'value'   => $term,
						'compare' => 'LIKE',
					),
				),
			)
		);

		$text_ids = get_posts( $base + array( 's' => $term ) );

		$ids     = array_slice( array_unique( array_merge( $sku_ids, $text_ids ) ), 0, $limit );
		$results = array();

		foreach ( $ids as $pid ) {
			$product = wc_get_product( $pid );
			if ( ! $product ) {
				continue;
			}

			$text   = self::product_label( $product );
			$status = get_post_status( $pid );
			if ( 'publish' !== $status ) {
				$status_obj = get_post_status_object( $status );
				$text      .= ' — ' . ( $status_obj ? $status_obj->label : $status );
			}

			$results[] = array(
				'id'   => $pid,
				'text' => $text,
			);
		}

		wp_send_json( array( 'results' => $results ) );
	}

	/**
	 * Selector label for a product: name, ID, and SKU when set.
	 *
	 * @param WC_Product $product Product.
	 * @return string
	 */
	public static function product_label( $product ) {
		$sku = $product->get_sku();

		return '' !== $sku
			? sprintf( '%s (#%d, SKU: %s)', $product->get_name(), $product->get_id(), $sku )
			: sprintf( '%s (#%d)', $product->get_name(), $product->get_id() );
	}

	/**
	 * AJAX: Get terms for a given taxonomy.
	 */
	public static function get_taxonomy_terms() {
		check_ajax_referer( 'wclv_get_taxonomy_terms', 'security' );

		if ( ! current_user_can( 'edit_products' ) ) {
			wp_send_json_error();
		}

		$taxonomy = isset( $_GET['taxonomy'] ) ? sanitize_text_field( wp_unslash( $_GET['taxonomy'] ) ) : '';

		if ( ! isset( WCLV_Admin_Meta::get_selectable_taxonomies()[ $taxonomy ] ) ) {
			wp_send_json( array( 'results' => array() ) );
		}

		$search = isset( $_GET['term'] ) ? sanitize_text_field( wp_unslash( $_GET['term'] ) ) : '';

		$terms = get_terms( array(
			'taxonomy'   => $taxonomy,
			'hide_empty' => false,
			'search'     => $search,
			'number'     => 50,
		) );

		$results = array();
		if ( ! is_wp_error( $terms ) ) {
			foreach ( $terms as $term ) {
				$results[] = array(
					'id'   => $term->term_id,
					'text' => $term->name,
				);
			}
		}

		wp_send_json( array( 'results' => $results ) );
	}
}
