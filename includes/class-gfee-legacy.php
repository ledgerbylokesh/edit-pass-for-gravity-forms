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
	const STALE_AFTER   = 600; // Seconds. A deletion request finishes long before this.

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
	 * If any key cannot be moved, the deletion is stopped here, before WordPress includes that
	 * uninstall.php, so no unprotected key can be deleted.
	 *
	 * @param string $plugin Plugin being uninstalled.
	 */
	public static function hold_meta( $plugin ) {
		if ( ! self::is_old_copy( $plugin ) ) {
			return;
		}
		update_option( self::HOLD_OPTION, time(), false );

		if ( self::rename_keys( '', self::HOLD_PREFIX ) ) {
			return;
		}

		self::release();
		wp_die(
			esc_html__( 'The old copy of Edit Pass for Gravity Forms (GF Editable Entries 1.0) was not deleted, because its edit links could not be protected first. Nothing was removed. Try again, or delete its folder without running its uninstall routine.', 'edit-pass-for-gravity-forms' ),
			esc_html__( 'Plugin not deleted', 'edit-pass-for-gravity-forms' ),
			array(
				'response'  => 500,
				'back_link' => true,
			)
		);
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
	 * Fallback when a deletion stopped part way: puts held meta back on a later admin page.
	 *
	 * It waits until the hold is older than STALE_AFTER, so a page loaded while the deletion is still
	 * running cannot put keys back before the 1.0 uninstall has finished.
	 */
	public static function release_if_held() {
		$held_at = (int) get_option( self::HOLD_OPTION );
		if ( $held_at && time() - $held_at > self::STALE_AFTER ) {
			self::release();
		}
	}

	/**
	 * Restores the original meta keys. The hold marker is removed only when every key was restored,
	 * so a failed restore is retried by the fallback.
	 */
	private static function release() {
		if ( self::rename_keys( self::HOLD_PREFIX, '' ) ) {
			delete_option( self::HOLD_OPTION );
		}
	}

	/**
	 * Renames the plugin's entry meta keys.
	 *
	 * @param string $from_prefix Current key prefix.
	 * @param string $to_prefix   New key prefix.
	 *
	 * @return bool True when every rename succeeded or there was nothing to rename.
	 */
	private static function rename_keys( $from_prefix, $to_prefix ) {
		global $wpdb;

		$table = $wpdb->prefix . 'gf_entry_meta';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) !== $table ) {
			return true;
		}

		$complete = true;
		foreach ( self::META_KEYS as $key ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.SlowDBQuery.slow_db_query_meta_key
			$result = $wpdb->update( $table, array( 'meta_key' => $to_prefix . $key ), array( 'meta_key' => $from_prefix . $key ) );
			if ( false === $result ) {
				$complete = false;
			}
		}

		return $complete;
	}
}
