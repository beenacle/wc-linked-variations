<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WCLV_Activator {

	/** Bump whenever the table schema in create_table() changes. */
	const DB_VERSION        = '1';
	const DB_VERSION_OPTION = 'wclv_db_version';

	public static function activate() {
		self::install();
		flush_rewrite_rules();
	}

	/**
	 * Create or update the table for the current site and record the schema version.
	 */
	public static function install() {
		self::create_table();
		update_option( self::DB_VERSION_OPTION, self::DB_VERSION );
	}

	/**
	 * Install on any site whose schema is missing or outdated.
	 *
	 * Activation hooks don't run on updates (the GitHub updater replaces files
	 * in place) or per site on a network activation, so every request checks
	 * the stored version and installs lazily. The check is one autoloaded
	 * option read.
	 */
	public static function maybe_upgrade() {
		if ( self::DB_VERSION !== get_option( self::DB_VERSION_OPTION ) ) {
			self::install();
		}
	}

	/**
	 * Drop this plugin's table along with a site's own tables when it is deleted from a network.
	 *
	 * @param string[] $tables Tables WordPress will drop, already prefixed for the site.
	 * @return string[]
	 */
	public static function drop_site_table( $tables ) {
		global $wpdb;
		$tables[] = $wpdb->prefix . 'wclv_groups';
		return $tables;
	}

	private static function create_table() {
		global $wpdb;

		$table_name      = $wpdb->prefix . 'wclv_groups';
		$charset_collate = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE {$table_name} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			post_id bigint(20) unsigned NOT NULL,
			product_source varchar(20) NOT NULL DEFAULT 'manual',
			product_ids longtext,
			taxonomy varchar(100) DEFAULT '',
			taxonomy_terms longtext,
			attributes longtext,
			show_image tinyint(1) NOT NULL DEFAULT 0,
			style varchar(20) NOT NULL DEFAULT 'button',
			PRIMARY KEY  (id),
			KEY post_id (post_id)
		) {$charset_collate};";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql );
	}
}
