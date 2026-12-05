<?php
/**
 * Gravity Forms add-on: per-form settings and wiring.
 *
 * @package GF_Editable_Entries
 */

defined( 'ABSPATH' ) || exit;

/**
 * Edit Pass for Gravity Forms add-on.
 */
class GFEE_Addon extends GFAddOn {

	protected $_version                    = GFEE_VERSION;
	protected $_min_gravityforms_version   = GFEE_MIN_GF_VERSION;
	// The add-on slug is also the key form settings are stored under; it is kept from 1.0 so saved settings carry over.
	protected $_slug                       = 'gf-editable-entries';
	protected $_path                       = GFEE_BASENAME;
	protected $_full_path                  = GFEE_FILE;
	protected $_title                      = 'Edit Pass for Gravity Forms';
	protected $_short_title                = 'Edit Pass';
	protected $_capabilities_form_settings = 'gravityforms_edit_forms';

	/**
	 * Field types the submitter can never change in this version.
	 * Payment-related values, uploads and nested repeaters are always kept as stored.
	 *
	 * @var string[]
	 */
	const ALWAYS_LOCKED_TYPES = array(
		'product',
		'option',
		'quantity',
		'shipping',
		'total',
		'singleproduct',
		'singleshipping',
		'calculation',
		'price',
		'hiddenproduct',
		'donation',
		'creditcard',
		'coupon',
		'subscription',
		'fileupload',
		'post_image',
		'signature',
		'password',
		'repeater',
		'hidden',
		'captcha',
		'honeypot',
		'post_title',
		'post_content',
		'post_excerpt',
		'post_tags',
		'post_category',
		'post_custom_field',
	);

	/**
	 * Singleton.
	 *
	 * @var GFEE_Addon|null
	 */
	private static $_instance = null;

	/**
	 * Per-request cache of normalized form configs.
	 *
	 * @var array
	 */
	private $config_cache = array();

	/**
	 * Returns the add-on instance.
	 *
	 * @return GFEE_Addon
	 */
	public static function get_instance() {
		if ( null === self::$_instance ) {
			self::$_instance = new self();
		}

		return self::$_instance;
	}

	/**
	 * Hooks for front end and admin.
	 */
	public function init() {
		parent::init();

		GFEE_Editor::instance()->hooks();
		GFEE_Notifications::hooks();
		GFEE_Lost_Link::hooks();
		GFEE_Admin::hooks();

		// Create the token as soon as a new entry exists, before notifications are sent.
		add_action( 'gform_entry_created', array( $this, 'maybe_create_token' ), 10, 2 );
	}

	/**
	 * Gives new entries on enabled forms a token.
	 *
	 * @param array $entry Entry.
	 * @param array $form  Form.
	 */
	public function maybe_create_token( $entry, $form ) {
		if ( GFEE_Editor::instance()->is_editing( (int) $form['id'] ) ) {
			return;
		}
		$config = $this->get_config( $form );
		if ( $config['enabled'] && ! empty( $entry['id'] ) ) {
			GFEE_Tokens::get( (int) $entry['id'] );
		}
	}

	/**
	 * Form settings tab.
	 *
	 * @param array $form Form.
	 *
	 * @return array
	 */
	public function form_settings_fields( $form ) {
		$lock_choices = array();
		$always       = array();

		foreach ( (array) rgar( $form, 'fields' ) as $field ) {
			if ( ! $field instanceof GF_Field || $field->displayOnly ) {
				continue;
			}
			$label = wp_strip_all_tags( GFCommon::get_label( $field ) );
			if ( $this->is_always_locked( $field ) ) {
				$always[] = $label;
				continue;
			}
			$lock_choices[] = array(
				'label' => $label,
				'name'  => 'lock_field_' . $field->id,
			);
		}

		$pages        = get_pages( array( 'post_status' => array( 'publish', 'private' ) ) );
		$page_choices = array(
			array(
				'label' => __( 'The page the entry was submitted from', 'edit-pass-for-gravity-forms' ),
				'value' => '',
			),
		);
		foreach ( $pages as $page ) {
			$page_choices[] = array(
				'label' => $page->post_title ? $page->post_title : '#' . $page->ID,
				'value' => (string) $page->ID,
			);
		}

		$lock_description = __( 'Tick the fields submitters may see but not change.', 'edit-pass-for-gravity-forms' );
		if ( $always ) {
			$lock_description .= ' ' . sprintf(
				/* translators: %s: comma-separated field labels. */
				__( 'Always locked (payment, upload, hidden, post and repeater fields): %s.', 'edit-pass-for-gravity-forms' ),
				implode( ', ', $always )
			);
		}

		$enabled_dependency = array(
			'live'   => true,
			'fields' => array( array( 'field' => 'enabled' ) ),
		);

		return array(
			array(
				'title'       => esc_html__( 'Edit Pass', 'edit-pass-for-gravity-forms' ),
				'description' => esc_html__( 'Give each entry a private edit link. Put the {gfee_edit_url} or {gfee_edit_link} merge tag in a notification or confirmation so the submitter receives it.', 'edit-pass-for-gravity-forms' ),
				'fields'      => array(
					array(
						'name'  => 'enabled',
						'type'  => 'toggle',
						'label' => esc_html__( 'Let submitters edit their entries', 'edit-pass-for-gravity-forms' ),
					),
					array(
						'name'          => 'window_type',
						'type'          => 'radio',
						'label'         => esc_html__( 'Edits allowed', 'edit-pass-for-gravity-forms' ),
						'default_value' => 'always',
						'horizontal'    => true,
						'dependency'    => $enabled_dependency,
						'choices'       => array(
							array(
								'label' => esc_html__( 'Any time', 'edit-pass-for-gravity-forms' ),
								'value' => 'always',
							),
							array(
								'label' => esc_html__( 'Until a date', 'edit-pass-for-gravity-forms' ),
								'value' => 'until_date',
							),
							array(
								'label' => esc_html__( 'For a number of days after submitting', 'edit-pass-for-gravity-forms' ),
								'value' => 'days',
							),
						),
					),
					array(
						'name'       => 'edit_until',
						'type'       => 'text',
						'input_type' => 'date',
						'label'      => esc_html__( 'Last day edits are allowed', 'edit-pass-for-gravity-forms' ),
						'dependency' => array(
							'live'   => true,
							'fields' => array(
								array( 'field' => 'enabled' ),
								array(
									'field'  => 'window_type',
									'values' => array( 'until_date' ),
								),
							),
						),
					),
					array(
						'name'          => 'edit_days',
						'type'          => 'text',
						'input_type'    => 'number',
						'label'         => esc_html__( 'Days after submitting', 'edit-pass-for-gravity-forms' ),
						'default_value' => '30',
						'dependency'    => array(
							'live'   => true,
							'fields' => array(
								array( 'field' => 'enabled' ),
								array(
									'field'  => 'window_type',
									'values' => array( 'days' ),
								),
							),
						),
					),
					array(
						'name'       => 'edit_page',
						'type'       => 'select',
						'label'      => esc_html__( 'Edit page', 'edit-pass-for-gravity-forms' ),
						'tooltip'    => esc_html__( 'The page the edit link opens. It must show this form.', 'edit-pass-for-gravity-forms' ),
						'choices'    => $page_choices,
						'dependency' => $enabled_dependency,
					),
					array(
						'name'        => 'locked_fields',
						'type'        => 'checkbox',
						'label'       => esc_html__( 'Locked fields', 'edit-pass-for-gravity-forms' ),
						'description' => esc_html( $lock_description ),
						'choices'     => $lock_choices,
						'dependency'  => $enabled_dependency,
					),
					array(
						'name'          => 'notice_text',
						'type'          => 'text',
						'class'         => 'large',
						'label'         => esc_html__( 'Message above the form while editing', 'edit-pass-for-gravity-forms' ),
						'default_value' => __( 'You are editing your earlier submission. Change what you need and submit to save.', 'edit-pass-for-gravity-forms' ),
						'dependency'    => $enabled_dependency,
					),
					array(
						'name'          => 'updated_message',
						'type'          => 'textarea',
						'class'         => 'medium',
						'label'         => esc_html__( 'Message after saving', 'edit-pass-for-gravity-forms' ),
						'default_value' => __( 'Your information has been updated.', 'edit-pass-for-gravity-forms' ),
						'dependency'    => $enabled_dependency,
					),
				),
			),
		);
	}

	/**
	 * Normalized settings for a form.
	 *
	 * @param array $form Form.
	 *
	 * @return array
	 */
	public function get_config( $form ) {
		$form_id = (int) rgar( $form, 'id' );
		if ( isset( $this->config_cache[ $form_id ] ) ) {
			return $this->config_cache[ $form_id ];
		}

		$settings = (array) $this->get_form_settings( $form );
		$locked   = array();
		foreach ( $settings as $key => $value ) {
			if ( 0 === strpos( $key, 'lock_field_' ) && '1' === (string) $value ) {
				$locked[] = (int) substr( $key, 11 );
			}
		}

		$window = rgar( $settings, 'window_type', 'always' );
		if ( ! in_array( $window, array( 'always', 'until_date', 'days' ), true ) ) {
			$window = 'always';
		}

		$config = array(
			'enabled'         => '1' === (string) rgar( $settings, 'enabled' ),
			'window_type'     => $window,
			'edit_until'      => preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) rgar( $settings, 'edit_until' ) ) ? $settings['edit_until'] : '',
			'edit_days'       => max( 0, (int) rgar( $settings, 'edit_days', 30 ) ),
			'edit_page'       => absint( rgar( $settings, 'edit_page' ) ),
			'locked_ids'      => $locked,
			'notice_text'     => (string) rgar( $settings, 'notice_text', __( 'You are editing your earlier submission. Change what you need and submit to save.', 'edit-pass-for-gravity-forms' ) ),
			'updated_message' => (string) rgar( $settings, 'updated_message', __( 'Your information has been updated.', 'edit-pass-for-gravity-forms' ) ),
		);

		/**
		 * Filters a form's Edit Pass configuration.
		 *
		 * @param array $config Config.
		 * @param array $form   Form.
		 */
		$config = apply_filters( 'gfee_form_config', $config, $form );

		$this->config_cache[ $form_id ] = $config;

		return $config;
	}

	/**
	 * Whether a field type can never be edited.
	 *
	 * @param GF_Field $field Field.
	 *
	 * @return bool
	 */
	public function is_always_locked( $field ) {
		if ( in_array( $field->type, self::ALWAYS_LOCKED_TYPES, true ) || in_array( $field->get_input_type(), self::ALWAYS_LOCKED_TYPES, true ) ) {
			return true;
		}
		if ( GFCommon::is_pricing_field( $field->type ) ) {
			return true;
		}
		// Admin-only fields are not shown to submitters, so their stored value must be kept.
		if ( $field->is_administrative() ) {
			return true;
		}

		return false;
	}

	/**
	 * Whether the submitter may change a field.
	 *
	 * @param GF_Field $field  Field.
	 * @param array    $config Form config.
	 *
	 * @return bool
	 */
	public function is_field_locked( $field, $config ) {
		$locked = $this->is_always_locked( $field ) || in_array( (int) $field->id, $config['locked_ids'], true );

		/**
		 * Filters whether a field is locked while editing.
		 *
		 * @param bool     $locked Locked.
		 * @param GF_Field $field  Field.
		 * @param array    $config Form config.
		 */
		return (bool) apply_filters( 'gfee_is_field_locked', $locked, $field, $config );
	}

	/**
	 * Whether the entry is still inside its edit window.
	 *
	 * @param array $entry  Entry.
	 * @param array $config Form config.
	 *
	 * @return bool
	 */
	public function is_within_window( $entry, $config ) {
		$now = time();

		if ( 'until_date' === $config['window_type'] && $config['edit_until'] ) {
			try {
				$end = new DateTimeImmutable( $config['edit_until'] . ' 23:59:59', wp_timezone() );
			} catch ( Exception $e ) {
				return true;
			}

			return $now <= $end->getTimestamp();
		}

		if ( 'days' === $config['window_type'] ) {
			$created = strtotime( rgar( $entry, 'date_created' ) . ' UTC' );

			return $created && $now <= $created + ( $config['edit_days'] * DAY_IN_SECONDS );
		}

		return true;
	}
}
