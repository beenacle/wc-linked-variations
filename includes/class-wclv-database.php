<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WCLV_Database {

	private static function table_name() {
		global $wpdb;
		return $wpdb->prefix . 'wclv_groups';
	}

	public static function get_group_by_post_id( $post_id ) {
		global $wpdb;
		$table = self::table_name();

		return $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM {$table} WHERE post_id = %d LIMIT 1", $post_id )
		);
	}

	public static function save( $post_id, $data ) {
		global $wpdb;
		$table    = self::table_name();
		$existing = self::get_group_by_post_id( $post_id );

		$row = array(
			'post_id'        => $post_id,
			'product_source' => isset( $data['product_source'] ) ? sanitize_text_field( $data['product_source'] ) : 'manual',
			'product_ids'    => isset( $data['product_ids'] ) ? maybe_serialize( array_map( 'absint', (array) $data['product_ids'] ) ) : '',
			'taxonomy'       => isset( $data['taxonomy'] ) ? sanitize_text_field( $data['taxonomy'] ) : '',
			'taxonomy_terms' => isset( $data['taxonomy_terms'] ) ? maybe_serialize( array_map( 'absint', (array) $data['taxonomy_terms'] ) ) : '',
			'attributes'     => isset( $data['attributes'] ) ? maybe_serialize( array_map( 'sanitize_text_field', (array) $data['attributes'] ) ) : '',
			'show_image'     => ! empty( $data['show_image'] ) ? 1 : 0,
			'style'          => isset( $data['style'] ) ? sanitize_text_field( $data['style'] ) : 'button',
		);

		$format = array( '%d', '%s', '%s', '%s', '%s', '%s', '%d', '%s' );

		if ( $existing ) {
			$wpdb->update( $table, $row, array( 'post_id' => $post_id ), $format, array( '%d' ) );
		} else {
			$wpdb->insert( $table, $row, $format );
		}

		WCLV_Index::flush();
	}

	public static function delete( $post_id ) {
		global $wpdb;
		$table = self::table_name();
		$wpdb->delete( $table, array( 'post_id' => $post_id ), array( '%d' ) );
		WCLV_Index::flush();
	}

	/**
	 * Whether a group's post is published, so drafts, pending and trashed groups stay off the storefront.
	 */
	public static function is_group_published( $post_id ) {
		return WCLV_Post_Type::POST_TYPE === get_post_type( $post_id ) && 'publish' === get_post_status( $post_id );
	}

	/**
	 * All groups whose post is published, oldest first.
	 */
	public static function get_published_groups() {
		global $wpdb;
		$table = self::table_name();

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT g.* FROM {$table} g
				INNER JOIN {$wpdb->posts} p ON p.ID = g.post_id
				WHERE p.post_type = %s AND p.post_status = 'publish'
				ORDER BY g.id",
				WCLV_Post_Type::POST_TYPE
			)
		);

		return $rows ? $rows : array();
	}

	/**
	 * Find all published groups that contain a given product ID.
	 */
	public static function get_groups_for_product( $product_id ) {
		global $wpdb;
		$table = self::table_name();
		$index = WCLV_Index::get();

		$group_ids = isset( $index['products'][ (int) $product_id ] ) ? $index['products'][ (int) $product_id ] : array();
		if ( empty( $group_ids ) ) {
			return array();
		}

		$placeholders = implode( ',', array_fill( 0, count( $group_ids ), '%d' ) );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- placeholders are built above.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE post_id IN ({$placeholders}) ORDER BY id", $group_ids ) );

		$groups = array();
		foreach ( (array) $rows as $row ) {
			$row->resolved_product_ids = isset( $index['groups'][ (int) $row->post_id ] ) ? $index['groups'][ (int) $row->post_id ] : array();
			$groups[]                  = $row;
		}

		return $groups;
	}

	/**
	 * Resolve product IDs from taxonomy terms.
	 */
	public static function resolve_taxonomy_products( $group ) {
		$taxonomy = $group->taxonomy;
		$terms    = maybe_unserialize( $group->taxonomy_terms );

		if ( empty( $taxonomy ) || empty( $terms ) || ! is_array( $terms ) ) {
			return array();
		}

		$args = array(
			'post_type'      => 'product',
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'post_status'    => 'publish',
			'tax_query'      => array(
				array(
					'taxonomy' => $taxonomy,
					'field'    => 'term_id',
					'terms'    => $terms,
				),
			),
		);

		return get_posts( $args );
	}
}
