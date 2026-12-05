<?php
/**
 * Keeps edit links safe when the 1.0 copy of the plugin ("GF Editable Entries") is deleted.
 *
 * Both versions store the same entry meta, and 1.0's uninstall.php deletes it. When that copy is
 * deleted from the Plugins screen while this version is active, the meta is set aside under
 * temporary keys before its uninstall runs and put back afterwards.
 *
 * @package GF_Editable_Entries
 */

defined( 'ABSPATH' ) || exit;

/**
 * Protects shared entry meta from the 1.0 copy's uninstall routine.
 */
class GFEE_Legacy {

	const OLD_MAIN_FILE = 'gf-editable-entries.php';
	const HOLD_OPTION   = 'gfee_legacy_meta_held';
	const HOLD_PREFIX   = 'gfee_hold_';
	const META_KEYS     = array( 'gfee_token', 'gfee_last_edited', 'gfee_edit_count', 'gfee_last_changes' );

	/**
	 * Registers hooks.
	 */
	public static function hooks() {
		add_action( 'pre_uninstall_plugin', array( __CLASS__, 'hold_meta' ) );
		add_action( 'deleted_plugin', array( __CLASS__, 'release_meta' ) );
		add_action( 'admin_init', array( __CLASS__, 'release_if_held' ) );
	}

	/**
	 * Whether a plugin basename is the 1.0 copy (and not this plugin).
	 *
	 * @param string $plugin Plugin basename.
	 *
	 * @return bool
	 */
	public static function is_old_copy( $plugin ) {
		$plugin = plugin_basename( (string) $plugin );

		return GFEE_BASENAME !== $plugin && self::OLD_MAIN_FILE === basename( $plugin );
	}

	/**
	 * Before the 1.0 copy's uninstall.php runs, moves the meta out of its reach.
	 *
	 * @param string $plugin Plugin being uninstalled.
	 */
	public static function hold_meta( $plugin ) {
		if ( ! self::is_old_copy( $plugin ) ) {
			return;
		}
		update_option( self::HOLD_OPTION, 1, false );
		self::rename_keys( '', self::HOLD_PREFIX );
	}

	/**
	 * After the 1.0 copy is deleted, puts the meta back.
	 *
	 * @param string $plugin Plugin that was deleted.
	 */
	public static function release_meta( $plugin ) {
		if ( self::is_old_copy( $plugin ) ) {
			self::release();
		}
	}

	/**
	 * Fallback when a deletion stopped part way: puts held meta back on the next admin page.
	 */
	public static function release_if_held() {
		if ( get_option( self::HOLD_OPTION ) ) {
			self::release();
		}
	}

	/**
	 * Restores the original meta keys.
	 */
	private static function release() {
		self::rename_keys( self::HOLD_PREFIX, '' );
		delete_option( self::HOLD_OPTION );
	}

	/**
	 * Renames the plugin's entry meta keys.
	 *
	 * @param string $from_prefix Current key prefix.
	 * @param string $to_prefix   New key prefix.
	 */
	private static function rename_keys( $from_prefix, $to_prefix ) {
		global $wpdb;

		$table = $wpdb->prefix . 'gf_entry_meta';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) !== $table ) {
			return;
		}

		foreach ( self::META_KEYS as $key ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.SlowDBQuery.slow_db_query_meta_key
			$wpdb->update( $table, array( 'meta_key' => $to_prefix . $key ), array( 'meta_key' => $from_prefix . $key ) );
		}
	}
}
