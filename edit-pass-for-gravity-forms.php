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

define( 'GFEE_VERSION', '1.1.0' );
define( 'GFEE_FILE', __FILE__ );
define( 'GFEE_BASENAME', plugin_basename( __FILE__ ) );
define( 'GFEE_DIR', plugin_dir_path( __FILE__ ) );
define( 'GFEE_URL', plugin_dir_url( __FILE__ ) );
define( 'GFEE_MIN_GF_VERSION', '2.7' );

add_action( 'gform_loaded', 'gfee_load', 5 );

/**
 * Boot the add-on once Gravity Forms has loaded.
 */
function gfee_load() {
	if ( ! method_exists( 'GFForms', 'include_addon_framework' ) ) {
		return;
	}

	GFForms::include_addon_framework();

	require_once GFEE_DIR . 'includes/class-gfee-tokens.php';
	require_once GFEE_DIR . 'includes/class-gfee-addon.php';
	require_once GFEE_DIR . 'includes/class-gfee-editor.php';
	require_once GFEE_DIR . 'includes/class-gfee-changelog.php';
	require_once GFEE_DIR . 'includes/class-gfee-notifications.php';
	require_once GFEE_DIR . 'includes/class-gfee-lost-link.php';
	require_once GFEE_DIR . 'includes/class-gfee-admin.php';
	require_once GFEE_DIR . 'includes/class-gfee-abilities.php';

	GFAddOn::register( 'GFEE_Addon' );
	GFEE_Abilities::hooks();
}

/**
 * Returns the add-on instance.
 *
 * @return GFEE_Addon|null
 */
function gfee() {
	return class_exists( 'GFEE_Addon' ) ? GFEE_Addon::get_instance() : null;
}

add_action( 'admin_notices', 'gfee_missing_gf_notice' );

/**
 * Tell admins when Gravity Forms is missing.
 */
function gfee_missing_gf_notice() {
	if ( class_exists( 'GFForms' ) || ! current_user_can( 'activate_plugins' ) ) {
		return;
	}
	printf(
		'<div class="notice notice-warning"><p>%s</p></div>',
		esc_html__( 'Edit Pass for Gravity Forms needs Gravity Forms to be installed and active.', 'edit-pass-for-gravity-forms' )
	);
}
