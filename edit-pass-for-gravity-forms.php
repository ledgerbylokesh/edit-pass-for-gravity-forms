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
 * On activation, deactivate the 1.0 copy ("GF Editable Entries", main file gf-editable-entries.php)
 * within the scope of this activation.
 *
 * Both copies declare the same functions, so they cannot run together. Deactivating keeps its files,
 * and its uninstall routine does not run, so edit links and settings are kept.
 *
 * - Site activation removes only a site-level 1.0 copy. A network-active 1.0 copy is left alone; it
 *   loads first, so this plugin stays idle on that site and shows a notice until it is deactivated
 *   in Network Admin.
 * - Network activation removes a network-active 1.0 copy and the site-level copies on every site of
 *   that network, because a network-active plugin loads before site plugins.
 *
 * @param bool $network_wide Whether the plugin is being network-activated.
 */
function gfee_ep_activate( $network_wide = false ) {
	if ( is_multisite() && $network_wide ) {
		$network_copies = gfee_ep_old_copies( array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
		if ( $network_copies ) {
			deactivate_plugins( $network_copies, false, true );
		}
		foreach ( get_sites(
			array(
				'fields'     => 'ids',
				'number'     => 0,
				'network_id' => get_current_network_id(),
			)
		) as $site_id ) {
			switch_to_blog( $site_id );
			$site_copies = gfee_ep_old_copies( (array) get_option( 'active_plugins', array() ) );
			if ( $site_copies ) {
				deactivate_plugins( $site_copies, false, false );
			}
			restore_current_blog();
		}

		return;
	}

	$site_copies = gfee_ep_old_copies( (array) get_option( 'active_plugins', array() ) );
	if ( $site_copies ) {
		deactivate_plugins( $site_copies, false, false );
	}
}

/**
 * Picks the 1.0 copies of this plugin out of a list of plugin basenames.
 *
 * @param array $plugins Plugin basenames.
 *
 * @return string[] Basenames of 1.0 copies.
 */
function gfee_ep_old_copies( $plugins ) {
	$self       = plugin_basename( __FILE__ );
	$old_copies = array();
	foreach ( array_unique( $plugins ) as $plugin ) {
		if ( is_string( $plugin ) && $plugin !== $self && 'gf-editable-entries.php' === basename( $plugin ) ) {
			$old_copies[] = $plugin;
		}
	}

	return $old_copies;
}

/**
 * Whether the current admin screen is the Plugins screen. The plugin's admin notices are shown only
 * there, so they never take over other admin pages.
 *
 * @return bool
 */
function gfee_ep_is_plugins_screen() {
	if ( ! function_exists( 'get_current_screen' ) ) {
		return false;
	}
	$screen = get_current_screen();

	return $screen && in_array( $screen->id, array( 'plugins', 'plugins-network' ), true );
}

/**
 * Shown on the Plugins screen when another copy of the plugin loaded first, so this one stays idle.
 */
function gfee_ep_duplicate_notice() {
	if ( ! gfee_ep_is_plugins_screen() || ! current_user_can( 'activate_plugins' ) ) {
		return;
	}
	printf(
		'<div class="notice notice-error is-dismissible"><p>%s</p></div>',
		esc_html__( 'Edit Pass for Gravity Forms is paused because an older copy of the plugin (GF Editable Entries 1.0) is active. Deactivate the older copy (on a multisite network it may be active in Network Admin). Your edit links and settings are kept.', 'edit-pass-for-gravity-forms' )
	);
}

if ( defined( 'GFEE_VERSION' ) ) {
	add_action( 'admin_notices', 'gfee_ep_duplicate_notice' );
	add_action( 'network_admin_notices', 'gfee_ep_duplicate_notice' );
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
add_action( 'network_admin_notices', 'gfee_missing_gf_notice' );
