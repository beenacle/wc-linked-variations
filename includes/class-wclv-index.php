<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Cached map of which published groups each product belongs to.
 *
 * Resolving membership means reading every group and running a product query
 * per taxonomy-based group, which is too expensive to repeat on every product
 * page view. The map is built once, stored in a non-autoloaded option, and
 * dropped whenever something that affects membership changes; the next read
 * rebuilds it.
 */
class WCLV_Index {

	const OPTION  = 'wclv_product_group_index';
	const VERSION = 1;

	public static function init() {
		add_action( 'transition_post_status', array( __CLASS__, 'on_status_change' ), 10, 3 );
		add_action( 'before_delete_post', array( __CLASS__, 'on_delete_post' ) );
		add_action( 'set_object_terms', array( __CLASS__, 'on_object_terms' ), 10, 6 );
		add_action( 'edited_term', array( __CLASS__, 'on_term_change' ), 10, 3 );
		add_action( 'delete_term', array( __CLASS__, 'on_term_change' ), 10, 3 );
	}

	/**
	 * Get the index, rebuilding it if missing or outdated.
	 *
	 * @return array{v:int,products:array<int,int[]>,groups:array<int,int[]>,taxonomies:string[]}
	 */
	public static function get() {
		$index = get_option( self::OPTION );

		if ( ! is_array( $index ) || ! isset( $index['v'] ) || self::VERSION !== $index['v'] ) {
			$index = self::build();
			update_option( self::OPTION, $index, false );
		}

		return $index;
	}

	public static function flush() {
		delete_option( self::OPTION );
	}

	private static function build() {
		$index = array(
			'v'          => self::VERSION,
			'products'   => array(),
			'groups'     => array(),
			'taxonomies' => array(),
		);

		foreach ( WCLV_Database::get_published_groups() as $row ) {
			$group_id = (int) $row->post_id;

			if ( 'taxonomy' === $row->product_source ) {
				$product_ids = WCLV_Database::resolve_taxonomy_products( $row );
				if ( $row->taxonomy ) {
					$index['taxonomies'][ $row->taxonomy ] = true;
				}
			} else {
				$product_ids = maybe_unserialize( $row->product_ids );
			}

			$product_ids = is_array( $product_ids ) ? array_values( array_unique( array_map( 'intval', $product_ids ) ) ) : array();

			$index['groups'][ $group_id ] = $product_ids;
			foreach ( $product_ids as $product_id ) {
				$index['products'][ $product_id ][] = $group_id;
			}
		}

		$index['taxonomies'] = array_keys( $index['taxonomies'] );

		return $index;
	}

	/**
	 * The stored index without rebuilding it; null when there is nothing to invalidate.
	 */
	private static function stored() {
		$index = get_option( self::OPTION );
		return is_array( $index ) ? $index : null;
	}

	private static function uses_taxonomy( $taxonomy ) {
		$index = self::stored();
		return $index && in_array( $taxonomy, $index['taxonomies'], true );
	}

	/**
	 * Groups change membership when published or unpublished; products do too,
	 * because taxonomy-based groups only resolve published products.
	 */
	public static function on_status_change( $new_status, $old_status, $post ) {
		$index = self::stored();
		if ( ! $index || $new_status === $old_status ) {
			return;
		}

		if ( WCLV_Post_Type::POST_TYPE === $post->post_type ) {
			self::flush();
		} elseif ( 'product' === $post->post_type && ! empty( $index['taxonomies'] ) && ( 'publish' === $new_status || 'publish' === $old_status ) ) {
			self::flush();
		}
	}

	public static function on_delete_post( $post_id ) {
		$index = self::stored();
		if ( $index && 'product' === get_post_type( $post_id ) && isset( $index['products'][ (int) $post_id ] ) ) {
			self::flush();
		}
	}

	public static function on_object_terms( $object_id, $terms, $tt_ids, $taxonomy, $append, $old_tt_ids ) {
		if ( ! self::uses_taxonomy( $taxonomy ) || 'product' !== get_post_type( $object_id ) ) {
			return;
		}

		$new = array_map( 'intval', (array) $tt_ids );
		$old = array_map( 'intval', (array) $old_tt_ids );
		sort( $new );
		sort( $old );

		if ( $new !== $old ) {
			self::flush();
		}
	}

	/**
	 * Re-parenting or deleting a term changes which products a parent term covers.
	 */
	public static function on_term_change( $term_id, $tt_id, $taxonomy ) {
		if ( self::uses_taxonomy( $taxonomy ) ) {
			self::flush();
		}
	}
}
