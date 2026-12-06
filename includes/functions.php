<?php
/**
 * Bootstrap functions. Kept out of the main file so that file can stop early, without redeclaring
 * anything, when the 1.0 copy of the plugin is already loaded.
 *
 * @package GF_Editable_Entries
 */

defined( 'ABSPATH' ) || exit;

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

/**
 * Tells admins on the Plugins screen when Gravity Forms is missing.
 */
function gfee_missing_gf_notice() {
	if ( class_exists( 'GFForms' ) || ! gfee_ep_is_plugins_screen() || ! current_user_can( 'activate_plugins' ) ) {
		return;
	}
	printf(
		'<div class="notice notice-warning is-dismissible"><p>%s</p></div>',
		esc_html__( 'Edit Pass for Gravity Forms needs Gravity Forms to be installed and active.', 'edit-pass-for-gravity-forms' )
	);
}
