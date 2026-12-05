<?php
/**
 * WordPress Abilities API (and so MCP) support: read or replace an entry's edit link.
 *
 * @package GF_Editable_Entries
 */

defined( 'ABSPATH' ) || exit;

/**
 * Registers abilities when the Abilities API is available (WordPress 6.9+).
 */
class GFEE_Abilities {

	const CATEGORY = 'gf-editable-entries';

	/**
	 * Registers hooks.
	 */
	public static function hooks() {
		add_action( 'wp_abilities_api_categories_init', array( __CLASS__, 'register_category' ) );
		add_action( 'wp_abilities_api_init', array( __CLASS__, 'register_abilities' ) );
	}

	/**
	 * Ability category.
	 */
	public static function register_category() {
		if ( ! function_exists( 'wp_register_ability_category' ) ) {
			return;
		}
		wp_register_ability_category(
			self::CATEGORY,
			array(
				'label'       => __( 'Edit Pass', 'gf-editable-entries' ),
				'description' => __( 'Private edit links that let people update their own Gravity Forms entries.', 'gf-editable-entries' ),
			)
		);
	}

	/**
	 * Abilities.
	 */
	public static function register_abilities() {
		if ( ! function_exists( 'wp_register_ability' ) ) {
			return;
		}

		$input = array(
			'type'                 => 'object',
			'properties'           => array(
				'entry_id' => array(
					'type'        => 'integer',
					'description' => __( 'Gravity Forms entry ID.', 'gf-editable-entries' ),
					'minimum'     => 1,
				),
			),
			'required'             => array( 'entry_id' ),
			'additionalProperties' => false,
		);

		$output = array(
			'type'       => 'object',
			'properties' => array(
				'entry_id'    => array( 'type' => 'integer' ),
				'form_id'     => array( 'type' => 'integer' ),
				'enabled'     => array(
					'type'        => 'boolean',
					'description' => __( 'Whether edit links are switched on for the form.', 'gf-editable-entries' ),
				),
				'edit_url'    => array(
					'type'        => 'string',
					'description' => __( 'Private edit link. Empty when edit links are off for the form.', 'gf-editable-entries' ),
				),
				'in_window'   => array(
					'type'        => 'boolean',
					'description' => __( 'Whether the entry can still be edited now.', 'gf-editable-entries' ),
				),
				'edit_count'  => array( 'type' => 'integer' ),
				'last_edited' => array(
					'type'        => 'string',
					'description' => __( 'UTC date of the last submitter edit, or empty.', 'gf-editable-entries' ),
				),
			),
		);

		$permission = static function () {
			return class_exists( 'GFCommon' ) && GFCommon::current_user_can_any( 'gravityforms_edit_entries' );
		};

		wp_register_ability(
			'gf-editable-entries/get-edit-link',
			array(
				'label'               => __( 'Get entry edit link', 'gf-editable-entries' ),
				'description'         => __( 'Returns the private link a submitter uses to edit a Gravity Forms entry, with its edit status.', 'gf-editable-entries' ),
				'category'            => self::CATEGORY,
				'input_schema'        => $input,
				'output_schema'       => $output,
				'execute_callback'    => array( __CLASS__, 'get_edit_link' ),
				'permission_callback' => $permission,
				'meta'                => array(
					'show_in_rest' => true,
					'mcp'          => array( 'public' => true ),
					'annotations'  => array(
						'readonly'    => true,
						'destructive' => false,
						'idempotent'  => true,
					),
				),
			)
		);

		wp_register_ability(
			'gf-editable-entries/regenerate-edit-link',
			array(
				'label'               => __( 'Replace entry edit link', 'gf-editable-entries' ),
				'description'         => __( 'Creates a new private edit link for a Gravity Forms entry. The previous link stops working.', 'gf-editable-entries' ),
				'category'            => self::CATEGORY,
				'input_schema'        => $input,
				'output_schema'       => $output,
				'execute_callback'    => array( __CLASS__, 'regenerate_edit_link' ),
				'permission_callback' => $permission,
				'meta'                => array(
					'show_in_rest' => true,
					'mcp'          => array( 'public' => true ),
					'annotations'  => array(
						'readonly'    => false,
						'destructive' => false,
						'idempotent'  => false,
					),
				),
			)
		);
	}

	/**
	 * Execute: get link.
	 *
	 * @param array $input Input.
	 *
	 * @return array|WP_Error
	 */
	public static function get_edit_link( $input ) {
		return self::describe( absint( rgar( (array) $input, 'entry_id' ) ) );
	}

	/**
	 * Execute: regenerate link.
	 *
	 * @param array $input Input.
	 *
	 * @return array|WP_Error
	 */
	public static function regenerate_edit_link( $input ) {
		$entry_id = absint( rgar( (array) $input, 'entry_id' ) );
		$entry    = GFAPI::get_entry( $entry_id );
		if ( is_wp_error( $entry ) ) {
			return new WP_Error( 'gfee_not_found', __( 'Entry not found.', 'gf-editable-entries' ) );
		}
		if ( '' === GFEE_Tokens::regenerate( $entry_id ) ) {
			return new WP_Error( 'gfee_failed', __( 'The edit link could not be changed.', 'gf-editable-entries' ) );
		}
		$user = wp_get_current_user();
		GFAPI::add_note( $entry_id, $user->ID, $user->display_name, __( 'A new submitter edit link was created through the Abilities API. The previous link no longer works.', 'gf-editable-entries' ), 'gfee', 'note' );

		return self::describe( $entry_id );
	}

	/**
	 * Builds the response.
	 *
	 * @param int $entry_id Entry ID.
	 *
	 * @return array|WP_Error
	 */
	private static function describe( $entry_id ) {
		$entry = GFAPI::get_entry( $entry_id );
		if ( is_wp_error( $entry ) ) {
			return new WP_Error( 'gfee_not_found', __( 'Entry not found.', 'gf-editable-entries' ) );
		}
		$form = GFAPI::get_form( (int) $entry['form_id'] );
		if ( ! $form ) {
			return new WP_Error( 'gfee_not_found', __( 'Form not found.', 'gf-editable-entries' ) );
		}
		$config = gfee()->get_config( $form );

		return array(
			'entry_id'    => (int) $entry['id'],
			'form_id'     => (int) $form['id'],
			'enabled'     => (bool) $config['enabled'],
			'edit_url'    => GFEE_Tokens::get_edit_url( $entry, $form ),
			'in_window'   => gfee()->is_within_window( $entry, $config ),
			'edit_count'  => (int) gform_get_meta( (int) $entry['id'], GFEE_Changelog::META_EDIT_COUNT ),
			'last_edited' => (string) gform_get_meta( (int) $entry['id'], GFEE_Changelog::META_LAST_EDITED ),
		);
	}
}
