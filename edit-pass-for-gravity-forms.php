<?php
/**
 * Plugin Name:       Edit Pass for Gravity Forms
 * Plugin URI:        https://github.com/ledgerbylokesh/edit-pass-for-gravity-forms
 * Description:       Give every Gravity Forms submitter a private edit pass: a secret link to reopen their entry, fix their answers and save. Same entry updated, every change logged. Inspired by how CampTix lets WordCamp attendees edit their tickets.
 * Version:           1.1.0
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Author:            ledgerbylokesh
 * Author URI:        https://github.com/ledgerbylokesh
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       edit-pass-for-gravity-forms
 *
 * @package GF_Editable_Entries
 */

defined( 'ABSPATH' ) || exit;

register_activation_hook( __FILE__, 'gfee_ep_activate' );

/**
 * On activation, deactivate the 1.0 copy ("GF Editable Entries", main file gf-editable-entries.php).
 *
 * Both copies declare the same functions, so they cannot run together. Deactivating keeps its files,
 * and its uninstall routine does not run, so edit links and settings are kept.
 */
function gfee_ep_activate() {
	$old_copies = gfee_ep_old_copies();
	if ( $old_copies ) {
		deactivate_plugins( $old_copies );
	}
}

/**
 * Active plugins that are the 1.0 copy of this plugin.
 *
 * @return string[] Plugin basenames.
 */
function gfee_ep_old_copies() {
	$active = (array) get_option( 'active_plugins', array() );
	if ( is_multisite() ) {
		$active = array_merge( $active, array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
	}
	$self = plugin_basename( __FILE__ );

	$old_copies = array();
	foreach ( array_unique( $active ) as $plugin ) {
		if ( is_string( $plugin ) && $plugin !== $self && 'gf-editable-entries.php' === basename( $plugin ) ) {
			$old_copies[] = $plugin;
		}
	}

	return $old_copies;
}

/**
 * Shown when another copy of the plugin loaded first, so this one stays idle.
 */
function gfee_ep_duplicate_notice() {
	if ( ! current_user_can( 'activate_plugins' ) ) {
		return;
	}
	printf(
		'<div class="notice notice-error"><p>%s</p></div>',
		esc_html__( 'Edit Pass for Gravity Forms is paused because an older copy of the plugin (GF Editable Entries 1.0) is active. Deactivate the older copy. Your edit links and settings are kept.', 'edit-pass-for-gravity-forms' )
	);
}

if ( defined( 'GFEE_VERSION' ) ) {
	add_action( 'admin_notices', 'gfee_ep_duplicate_notice' );
	return;
}

define( 'GFEE_VERSION', '1.1.0' );
define( 'GFEE_FILE', __FILE__ );
define( 'GFEE_BASENAME', plugin_basename( __FILE__ ) );
define( 'GFEE_DIR', plugin_dir_path( __FILE__ ) );
define( 'GFEE_URL', plugin_dir_url( __FILE__ ) );
define( 'GFEE_MIN_GF_VERSION', '2.7' );

require_once GFEE_DIR . 'includes/functions.php';
require_once GFEE_DIR . 'includes/class-gfee-legacy.php';

GFEE_Legacy::hooks();
add_action( 'gform_loaded', 'gfee_load', 5 );
add_action( 'admin_notices', 'gfee_missing_gf_notice' );
