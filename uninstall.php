<?php
/**
 * Removes the plugin's entry meta on uninstall. Form settings are removed by Gravity Forms' add-on framework.
 *
 * @package GF_Editable_Entries
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

global $wpdb;

$gfee_table = $wpdb->prefix . 'gf_entry_meta';

// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange
if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $gfee_table ) ) === $gfee_table ) {
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$wpdb->query(
		$wpdb->prepare(
			'DELETE FROM %i WHERE meta_key IN ( %s, %s, %s, %s, %s, %s, %s, %s )',
			$gfee_table,
			'gfee_token',
			'gfee_last_edited',
			'gfee_edit_count',
			'gfee_last_changes',
			'gfee_hold_gfee_token',
			'gfee_hold_gfee_last_edited',
			'gfee_hold_gfee_edit_count',
			'gfee_hold_gfee_last_changes'
		)
	);
}

delete_option( 'gfee_legacy_meta_held' );
