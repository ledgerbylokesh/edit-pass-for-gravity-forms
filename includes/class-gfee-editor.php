<?php
/**
 * Front-end editing: verify the link, prefill the form, update the same entry.
 * Mirrors CampTix's form_edit_attendee() flow on top of Gravity Forms' own submission pipeline.
 *
 * @package GF_Editable_Entries
 */

defined( 'ABSPATH' ) || exit;

/**
 * Handles edit requests on the front end.
 */
class GFEE_Editor {

	const POST_ENTRY = 'gfee_entry';
	const POST_TOKEN = 'gfee_token';

	/**
	 * Failed attempts allowed per IP in the lockout window.
	 */
	const MAX_FAILURES   = 20;
	const FAILURE_WINDOW = 900;

	/**
	 * Singleton.
	 *
	 * @var GFEE_Editor|null
	 */
	private static $instance = null;

	/**
	 * Verified contexts keyed by form ID: array with entry, form config, or WP_Error.
	 *
	 * @var array
	 */
	private $contexts = array();

	/**
	 * Prefill values keyed by dynamic-population parameter name.
	 *
	 * @var array
	 */
	private $prefill = array();

	/**
	 * Whether the inline assets were already printed.
	 *
	 * @var bool
	 */
	private $assets_printed = false;

	/**
	 * Singleton accessor.
	 *
	 * @return GFEE_Editor
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Registers hooks.
	 */
	public function hooks() {
		add_action( 'template_redirect', array( $this, 'send_private_headers' ), 1 );
		add_filter( 'wp_robots', array( $this, 'robots' ) );

		add_filter( 'gform_pre_render', array( $this, 'prepare_form' ), 50, 3 );
		add_filter( 'gform_pre_validation', array( $this, 'prepare_form' ), 50 );
		add_filter( 'gform_pre_submission_filter', array( $this, 'prepare_form' ), 50 );
		add_filter( 'gform_field_value', array( $this, 'field_value' ), 10, 3 );
		add_filter( 'gform_form_tag', array( $this, 'form_tag' ), 10, 2 );
		add_filter( 'gform_get_form_filter', array( $this, 'form_markup' ), 10, 2 );

		add_filter( 'gform_validation', array( $this, 'validation' ), 5 );
		add_filter( 'gform_field_validation', array( $this, 'field_validation' ), 10, 4 );
		add_filter( 'gform_is_duplicate', array( $this, 'is_duplicate' ), 10, 4 );
		add_filter( 'gform_entry_is_spam', array( $this, 'not_spam' ), 999, 3 );

		add_filter( 'gform_entry_id_pre_save_lead', array( $this, 'entry_id_pre_save' ), 10, 2 );
		add_filter( 'gform_use_post_value_for_conditional_logic_save_entry', array( $this, 'use_post_for_logic' ), 10, 3 );
		add_filter( 'gform_save_field_value', array( $this, 'keep_locked_value' ), 10, 5 );
		add_filter( 'gform_entry_post_save', array( $this, 'after_save' ), 5, 2 );

		add_filter( 'gform_disable_notification', array( $this, 'disable_submission_notifications' ), 10, 4 );
		add_filter( 'gform_addon_pre_process_feeds', array( $this, 'skip_feeds' ), 999, 3 );
		add_filter( 'gform_disable_post_creation', array( $this, 'disable_post_creation' ), 999, 3 );
		add_filter( 'gform_confirmation', array( $this, 'confirmation' ), 999, 4 );
	}

	// ---------------------------------------------------------------------
	// Request context.
	// ---------------------------------------------------------------------

	/**
	 * Entry ID and token from the request (POST first, then the link's query string).
	 *
	 * @return array{0:int,1:string}
	 */
	private function request_credentials() {
		// phpcs:disable WordPress.Security.NonceVerification -- the secret token is the credential, like CampTix's edit token.
		$entry_id = isset( $_POST[ self::POST_ENTRY ] ) ? absint( $_POST[ self::POST_ENTRY ] ) : 0;
		$token    = isset( $_POST[ self::POST_TOKEN ] ) ? sanitize_text_field( wp_unslash( $_POST[ self::POST_TOKEN ] ) ) : '';
		if ( ! $entry_id ) {
			$entry_id = isset( $_GET[ GFEE_Tokens::QUERY_ENTRY ] ) ? absint( $_GET[ GFEE_Tokens::QUERY_ENTRY ] ) : 0;
			$token    = isset( $_GET[ GFEE_Tokens::QUERY_TOKEN ] ) ? sanitize_text_field( wp_unslash( $_GET[ GFEE_Tokens::QUERY_TOKEN ] ) ) : '';
		}
		// phpcs:enable

		return array( $entry_id, $token );
	}

	/**
	 * Whether the current request carries edit credentials at all.
	 *
	 * @return bool
	 */
	public function has_credentials() {
		list( $entry_id ) = $this->request_credentials();

		return $entry_id > 0;
	}

	/**
	 * Verified edit context for a form.
	 *
	 * @param int $form_id Form ID.
	 *
	 * @return array|WP_Error|null Null when the request is not an edit request for this form.
	 */
	public function get_context( $form_id ) {
		$form_id = (int) $form_id;
		if ( array_key_exists( $form_id, $this->contexts ) ) {
			return $this->contexts[ $form_id ];
		}

		list( $entry_id, $token ) = $this->request_credentials();
		if ( ! $entry_id ) {
			$this->contexts[ $form_id ] = null;

			return null;
		}

		$entry = GFAPI::get_entry( $entry_id );
		if ( ! is_wp_error( $entry ) && (int) $entry['form_id'] !== $form_id ) {
			// A link for another form on the same page: leave this form alone.
			$this->contexts[ $form_id ] = null;

			return null;
		}

		$this->contexts[ $form_id ] = $this->verify( $form_id, $entry, $token );

		return $this->contexts[ $form_id ];
	}

	/**
	 * Checks the link like CampTix checks tix_edit_token.
	 *
	 * @param int            $form_id Form ID.
	 * @param array|WP_Error $entry   Entry.
	 * @param string         $token   Token.
	 *
	 * @return array|WP_Error
	 */
	private function verify( $form_id, $entry, $token ) {
		$invalid = new WP_Error( 'gfee_invalid', __( 'This edit link is not valid. It may have been replaced by a newer link. Please use the most recent link you received, or ask for a new one.', 'gf-editable-entries' ) );

		if ( $this->is_rate_limited() ) {
			return new WP_Error( 'gfee_rate_limited', __( 'Too many attempts. Please wait a few minutes and try again.', 'gf-editable-entries' ) );
		}

		if ( is_wp_error( $entry ) || ! GFEE_Tokens::verify( (int) $entry['id'], $token ) ) {
			$this->record_failure();

			return $invalid;
		}

		if ( 'active' !== rgar( $entry, 'status' ) ) {
			return $invalid;
		}

		$form  = GFAPI::get_form( $form_id );
		$addon = gfee();
		if ( ! $form || ! $addon ) {
			return $invalid;
		}

		$config = $addon->get_config( $form );
		if ( ! $config['enabled'] ) {
			return new WP_Error( 'gfee_disabled', __( 'Editing is not available for this form.', 'gf-editable-entries' ) );
		}

		if ( ! $addon->is_within_window( $entry, $config ) ) {
			return new WP_Error( 'gfee_expired', __( 'The time for editing this submission has ended.', 'gf-editable-entries' ) );
		}

		return array(
			'entry'  => $entry,
			'config' => $config,
		);
	}

	/**
	 * Whether a verified edit is in progress for the form.
	 *
	 * @param int $form_id Form ID.
	 *
	 * @return bool
	 */
	public function is_editing( $form_id ) {
		$context = $this->get_context( $form_id );

		return is_array( $context );
	}

	/**
	 * Whether this request is a submission of the form.
	 *
	 * @param int $form_id Form ID.
	 *
	 * @return bool
	 */
	private function is_submission( $form_id ) {
		return ! empty( $_POST[ 'is_submit_' . (int) $form_id ] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
	}

	/**
	 * Visitor IP for rate limiting.
	 *
	 * @return string
	 */
	private function ip() {
		return class_exists( 'GFFormsModel' ) ? (string) GFFormsModel::get_ip() : '';
	}

	/**
	 * Whether this IP has failed too often.
	 *
	 * @return bool
	 */
	private function is_rate_limited() {
		return (int) get_transient( 'gfee_fail_' . md5( $this->ip() ) ) >= self::MAX_FAILURES;
	}

	/**
	 * Counts a failed token check.
	 */
	private function record_failure() {
		$key = 'gfee_fail_' . md5( $this->ip() );
		set_transient( $key, (int) get_transient( $key ) + 1, self::FAILURE_WINDOW );
	}

	// ---------------------------------------------------------------------
	// Page-level privacy.
	// ---------------------------------------------------------------------

	/**
	 * Keeps edit pages out of caches, logs of other sites, and search engines.
	 */
	public function send_private_headers() {
		if ( ! $this->has_credentials() ) {
			return;
		}
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- shared cache-plugin constant.
		}
		nocache_headers();
		if ( ! headers_sent() ) {
			header( 'Referrer-Policy: no-referrer' );
			header( 'X-Robots-Tag: noindex, nofollow' );
		}
	}

	/**
	 * Adds noindex to the robots meta tag on edit pages.
	 *
	 * @param array $robots Robots directives.
	 *
	 * @return array
	 */
	public function robots( $robots ) {
		if ( $this->has_credentials() ) {
			$robots['noindex']  = true;
			$robots['nofollow'] = true;
		}

		return $robots;
	}

	// ---------------------------------------------------------------------
	// Rendering.
	// ---------------------------------------------------------------------

	/**
	 * Marks locked fields and, on first load, prefills every field from the entry.
	 *
	 * @param array $form Form.
	 *
	 * @return array
	 */
	public function prepare_form( $form ) {
		if ( ! is_array( $form ) || empty( $form['id'] ) ) {
			return $form;
		}
		$context = $this->get_context( (int) $form['id'] );
		if ( ! is_array( $context ) ) {
			return $form;
		}

		$addon     = gfee();
		$entry     = $context['entry'];
		$config    = $context['config'];
		$first_run = ! $this->is_submission( (int) $form['id'] ) && 'gform_pre_render' === current_filter();

		foreach ( $form['fields'] as $field ) {
			if ( ! $field instanceof GF_Field || $field->displayOnly ) {
				continue;
			}

			if ( $addon->is_field_locked( $field, $config ) ) {
				if ( false === strpos( (string) $field->cssClass, 'gfee-locked' ) ) {
					$field->cssClass = trim( $field->cssClass . ' gfee-locked' );
				}
			}

			if ( $first_run ) {
				$this->add_prefill( $field, $entry );
			}
		}

		return $form;
	}

	/**
	 * Turns on dynamic population for a field and stores the entry value for it.
	 *
	 * @param GF_Field $field Field.
	 * @param array    $entry Entry.
	 */
	private function add_prefill( $field, $entry ) {
		$type = $field->get_input_type();
		$id   = (string) $field->id;

		if ( 'repeater' === $type || 'fileupload' === $type || 'post_image' === $type ) {
			return;
		}

		$field->allowsPrepopulate = true;
		$param                    = 'gfee_' . $field->formId . '_' . str_replace( '.', '_', $id );

		switch ( $type ) {
			case 'checkbox':
				$checked = array();
				foreach ( (array) $field->inputs as $input ) {
					$value = rgar( $entry, (string) $input['id'] );
					if ( ! rgblank( $value ) ) {
						$checked[] = $value;
					}
				}
				// Clear choices selected by default so only the stored answers show.
				if ( is_array( $field->choices ) ) {
					$choices = $field->choices;
					foreach ( $choices as &$choice ) {
						$choice['isSelected'] = false;
					}
					unset( $choice );
					$field->choices = $choices;
				}
				$field->inputName        = $param;
				$this->prefill[ $param ] = $checked;
				return;

			case 'multiselect':
				$field->inputName        = $param;
				$stored = rgar( $entry, $id );
				if ( method_exists( $field, 'to_array' ) ) {
					$stored = $field->to_array( $stored );
				} elseif ( is_string( $stored ) ) {
					$decoded = json_decode( $stored, true );
					$stored  = is_array( $decoded ) ? $decoded : array_filter( explode( ',', $stored ), 'strlen' );
				}
				$this->prefill[ $param ] = (array) $stored;
				return;

			case 'list':
				$field->inputName        = $param;
				$this->prefill[ $param ] = $this->list_value( $field, rgar( $entry, $id ) );
				return;

			case 'date':
				$field->inputName        = $param;
				$this->prefill[ $param ] = $this->date_value( $field, rgar( $entry, $id ) );
				return;

			case 'email':
				// With "confirm email" both boxes use the field-level parameter.
				$field->inputName        = $param;
				$this->prefill[ $param ] = rgar( $entry, $id );
				return;
		}

		$inputs = $field->get_entry_inputs();
		if ( is_array( $inputs ) ) {
			$new_inputs = $field->inputs;
			foreach ( $new_inputs as &$input ) {
				$input_param             = 'gfee_' . $field->formId . '_' . str_replace( '.', '_', (string) $input['id'] );
				$input['name']           = $input_param;
				$this->prefill[ $input_param ] = rgar( $entry, (string) $input['id'] );
			}
			unset( $input );
			$field->inputs = $new_inputs;

			return;
		}

		// Radio and select: drop default selections so the stored answer wins.
		if ( in_array( $type, array( 'radio', 'select' ), true ) && is_array( $field->choices ) ) {
			$choices = $field->choices;
			foreach ( $choices as &$choice ) {
				$choice['isSelected'] = false;
			}
			unset( $choice );
			$field->choices = $choices;
		}

		$field->inputName        = $param;
		$this->prefill[ $param ] = rgar( $entry, $id );
	}

	/**
	 * Flattens a stored list value into the cell array GF renders.
	 *
	 * @param GF_Field $field Field.
	 * @param mixed    $value Stored value.
	 *
	 * @return array
	 */
	private function list_value( $field, $value ) {
		$rows = maybe_unserialize( $value );
		if ( ! is_array( $rows ) ) {
			return array();
		}
		$cells = array();
		foreach ( $rows as $row ) {
			if ( is_array( $row ) ) {
				foreach ( $row as $cell ) {
					$cells[] = (string) $cell;
				}
			} else {
				$cells[] = (string) $row;
			}
		}

		return $cells;
	}

	/**
	 * Converts a stored Y-m-d date into the field's display format.
	 *
	 * @param GF_Field $field Field.
	 * @param string   $value Stored value.
	 *
	 * @return string
	 */
	private function date_value( $field, $value ) {
		if ( ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', (string) $value, $m ) ) {
			return (string) $value;
		}
		list( , $y, $mo, $d ) = $m;
		switch ( $field->dateFormat ) {
			case 'dmy':
				return "$d/$mo/$y";
			case 'dmy_dash':
				return "$d-$mo-$y";
			case 'dmy_dot':
				return "$d.$mo.$y";
			case 'ymd_slash':
				return "$y/$mo/$d";
			case 'ymd_dash':
				return "$y-$mo-$d";
			case 'ymd_dot':
				return "$y.$mo.$d";
			default:
				return "$mo/$d/$y";
		}
	}

	/**
	 * Supplies prefill values through Gravity Forms' dynamic population.
	 *
	 * @param mixed    $value Value.
	 * @param GF_Field $field Field.
	 * @param string   $name  Parameter name.
	 *
	 * @return mixed
	 */
	public function field_value( $value, $field, $name ) {
		if ( is_string( $name ) && array_key_exists( $name, $this->prefill ) ) {
			return $this->prefill[ $name ];
		}

		return $value;
	}

	/**
	 * Carries the credentials through page changes and the final submit.
	 *
	 * @param string $form_tag Opening form tag.
	 * @param array  $form     Form.
	 *
	 * @return string
	 */
	public function form_tag( $form_tag, $form ) {
		$context = $this->get_context( (int) $form['id'] );
		if ( ! is_array( $context ) ) {
			return $form_tag;
		}
		list( , $token ) = $this->request_credentials();

		return $form_tag . sprintf(
			'<input type="hidden" name="%1$s" value="%2$d" /><input type="hidden" name="%3$s" value="%4$s" />',
			esc_attr( self::POST_ENTRY ),
			(int) $context['entry']['id'],
			esc_attr( self::POST_TOKEN ),
			esc_attr( $token )
		);
	}

	/**
	 * Shows the editing banner, or an error in place of the form.
	 *
	 * @param string $form_string Form markup.
	 * @param array  $form        Form.
	 *
	 * @return string
	 */
	public function form_markup( $form_string, $form ) {
		$context = $this->get_context( (int) rgar( $form, 'id' ) );
		if ( null === $context ) {
			return $form_string;
		}

		if ( is_wp_error( $context ) ) {
			return sprintf(
				'<div class="gfee-message gfee-error" role="alert">%s</div>',
				esc_html( $context->get_error_message() )
			) . $this->styles();
		}

		// The confirmation replaces the form after saving; no banner there.
		if ( false !== strpos( $form_string, 'gform_confirmation_wrapper' ) ) {
			return $form_string;
		}

		$notice = $context['config']['notice_text'];
		$banner = '';
		if ( '' !== trim( $notice ) ) {
			$banner = sprintf( '<div class="gfee-message gfee-notice" role="status">%s</div>', esc_html( $notice ) );
		}

		return $banner . $form_string . $this->styles() . $this->script();
	}

	/**
	 * Inline styles for messages and locked fields.
	 *
	 * @return string
	 */
	private function styles() {
		if ( $this->assets_printed ) {
			return '';
		}

		return '<style id="gfee-styles">'
			. '.gfee-message{padding:12px 16px;margin:0 0 16px;border-left:4px solid #2271b1;background:#f0f6fc;color:#1d2327}'
			. '.gfee-error{border-left-color:#d63638;background:#fcf0f1}'
			. '.gfee-locked input,.gfee-locked select,.gfee-locked textarea{background:#f6f7f7;cursor:not-allowed}'
			. '.gfee-locked .ginput_container{pointer-events:none}'
			. '</style>';
	}

	/**
	 * Makes locked inputs read-only in the browser. The server keeps the stored value regardless.
	 *
	 * @return string
	 */
	private function script() {
		if ( $this->assets_printed ) {
			return '';
		}
		$this->assets_printed = true;

		return '<script id="gfee-script">(function(){function lock(){document.querySelectorAll(".gfee-locked input,.gfee-locked textarea,.gfee-locked select").forEach(function(el){el.setAttribute("readonly","readonly");el.setAttribute("aria-readonly","true");el.setAttribute("tabindex","-1");});}'
			. 'if(document.readyState==="loading"){document.addEventListener("DOMContentLoaded",lock);}else{lock();}'
			. 'document.addEventListener("gform/post_render",lock);if(window.jQuery){jQuery(document).on("gform_post_render",lock);}})();</script>';
	}

	// ---------------------------------------------------------------------
	// Validation.
	// ---------------------------------------------------------------------

	/**
	 * Refuses submissions with a bad link and keeps payment add-ons from charging again.
	 *
	 * @param array $result Validation result.
	 *
	 * @return array
	 */
	public function validation( $result ) {
		$form_id = (int) rgars( $result, 'form/id' );
		$context = $this->get_context( $form_id );

		if ( is_wp_error( $context ) ) {
			$result['is_valid'] = false;
			add_filter(
				'gform_validation_message_' . $form_id,
				static function () use ( $context ) {
					return sprintf( '<div class="gform_validation_errors"><h2 class="gform_submission_error">%s</h2></div>', esc_html( $context->get_error_message() ) );
				}
			);

			return $result;
		}

		if ( is_array( $context ) ) {
			// Payment add-ons skip a submission another gateway already claimed.
			$GLOBALS['gf_payment_gateway'] = 'gf-editable-entries'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		}

		return $result;
	}

	/**
	 * Locked fields always pass validation; their stored value is restored on save.
	 *
	 * @param array    $result Field validation result.
	 * @param mixed    $value  Value.
	 * @param array    $form   Form.
	 * @param GF_Field $field  Field.
	 *
	 * @return array
	 */
	public function field_validation( $result, $value, $form, $field ) {
		$context = $this->get_context( (int) rgar( $form, 'id' ) );
		if ( is_array( $context ) && gfee()->is_field_locked( $field, $context['config'] ) ) {
			$result['is_valid'] = true;
			$result['message']  = '';
		}

		return $result;
	}

	/**
	 * A "no duplicates" field may keep its own stored value.
	 *
	 * @param int      $count   Matching entries.
	 * @param int      $form_id Form ID.
	 * @param GF_Field $field   Field.
	 * @param mixed    $value   Submitted value.
	 *
	 * @return int
	 */
	public function is_duplicate( $count, $form_id, $field, $value ) {
		$context = $this->get_context( $form_id );
		if ( ! is_array( $context ) || ! $count ) {
			return $count;
		}

		$stored = rgar( $context['entry'], (string) $field->id );
		if ( is_array( $value ) ) {
			$value = rgar( $value, (string) $field->id, reset( $value ) );
		}
		if ( (string) $stored === (string) $value ) {
			return max( 0, (int) $count - 1 );
		}

		return $count;
	}

	/**
	 * The person holding a valid edit link is the original submitter: don't flag their edit as spam.
	 *
	 * @param bool  $is_spam Spam flag.
	 * @param array $form    Form.
	 * @param array $entry   Entry.
	 *
	 * @return bool
	 */
	public function not_spam( $is_spam, $form, $entry ) {
		return $this->is_editing( (int) rgar( $form, 'id' ) ) ? false : $is_spam;
	}

	// ---------------------------------------------------------------------
	// Saving.
	// ---------------------------------------------------------------------

	/**
	 * Tells Gravity Forms to update the existing entry instead of inserting a new one.
	 *
	 * @param int|null $entry_id Entry ID.
	 * @param array    $form     Form.
	 *
	 * @return int|null
	 */
	public function entry_id_pre_save( $entry_id, $form ) {
		$context = $this->get_context( (int) rgar( $form, 'id' ) );

		return is_array( $context ) ? (int) $context['entry']['id'] : $entry_id;
	}

	/**
	 * Evaluate conditional logic against what was just submitted, not the old entry.
	 *
	 * @param bool  $use_post Default.
	 * @param array $form     Form.
	 * @param array $entry    Entry.
	 *
	 * @return bool
	 */
	public function use_post_for_logic( $use_post, $form, $entry ) {
		return $this->is_editing( (int) rgar( $form, 'id' ) ) ? true : $use_post;
	}

	/**
	 * Locked fields keep their stored value even if the browser sent something else.
	 *
	 * @param mixed    $value    Value about to be saved.
	 * @param array    $entry    Entry.
	 * @param GF_Field $field    Field.
	 * @param array    $form     Form.
	 * @param string   $input_id Input ID.
	 *
	 * @return mixed
	 */
	public function keep_locked_value( $value, $entry, $field, $form, $input_id = '' ) {
		if ( ! $field instanceof GF_Field ) {
			return $value;
		}
		$context = $this->get_context( (int) rgar( $form, 'id' ) );
		if ( ! is_array( $context ) || ! gfee()->is_field_locked( $field, $context['config'] ) ) {
			return $value;
		}
		$key = '' !== (string) $input_id ? (string) $input_id : (string) $field->id;

		return rgar( $context['entry'], $key );
	}

	/**
	 * Rebuilds the entry from the original plus the editable answers, logs the changes and notifies.
	 *
	 * @param array $entry Entry as saved by Gravity Forms.
	 * @param array $form  Form.
	 *
	 * @return array
	 */
	public function after_save( $entry, $form ) {
		$form_id = (int) rgar( $form, 'id' );
		$context = $this->get_context( $form_id );
		if ( ! is_array( $context ) ) {
			return $entry;
		}

		$addon    = gfee();
		$original = $context['entry'];
		$final    = $original;

		foreach ( $form['fields'] as $field ) {
			if ( ! $field instanceof GF_Field || $field->displayOnly ) {
				continue;
			}

			$keys   = array();
			$inputs = $field->get_entry_inputs();
			if ( is_array( $inputs ) ) {
				foreach ( $inputs as $input ) {
					$keys[] = (string) $input['id'];
				}
			} else {
				$keys[] = (string) $field->id;
			}

			$locked = $addon->is_field_locked( $field, $context['config'] );
			$hidden = ! $locked && GFFormsModel::is_field_hidden( $form, $field, array(), null );

			foreach ( $keys as $key ) {
				if ( $locked ) {
					$final[ $key ] = rgar( $original, $key );
				} elseif ( $hidden ) {
					$final[ $key ] = '';
				} else {
					$final[ $key ] = rgar( $entry, $key );
				}
			}
		}

		$updated = GFAPI::update_entry( $final );
		if ( is_wp_error( $updated ) ) {
			GFCommon::log_error( __METHOD__ . '(): Edit Pass could not update entry #' . $original['id'] . ': ' . $updated->get_error_message() );

			return $entry;
		}

		$final = GFAPI::get_entry( (int) $original['id'] );
		if ( is_wp_error( $final ) ) {
			return $entry;
		}

		$changes = GFEE_Changelog::record( $form, $original, $final );

		// Keep the cached context in step so the confirmation and merge tags see the new values.
		$this->contexts[ $form_id ]['entry'] = $final;

		/**
		 * Fires after a submitter saved changes through their edit link.
		 *
		 * @param array $final    Updated entry.
		 * @param array $original Entry before the edit.
		 * @param array $form     Form.
		 * @param array $changes  Changed fields (label, old, new).
		 */
		do_action( 'gfee_after_entry_edit', $final, $original, $form, $changes );

		GFEE_Notifications::send_edited( $form, $final );

		return $final;
	}

	// ---------------------------------------------------------------------
	// Side effects.
	// ---------------------------------------------------------------------

	/**
	 * Stops the normal "form submission" emails from going out again on an edit.
	 *
	 * @param bool  $disabled     Disabled flag.
	 * @param array $notification Notification.
	 * @param array $form         Form.
	 * @param array $entry        Entry.
	 *
	 * @return bool
	 */
	public function disable_submission_notifications( $disabled, $notification, $form, $entry ) {
		if ( 'form_submission' === rgar( $notification, 'event', 'form_submission' ) && $this->is_editing( (int) rgar( $form, 'id' ) ) ) {
			return true;
		}

		return $disabled;
	}

	/**
	 * Add-on feeds (mailing lists, CRMs, payments) don't run again on an edit.
	 *
	 * @param array $feeds Feeds.
	 * @param array $entry Entry.
	 * @param array $form  Form.
	 *
	 * @return array
	 */
	public function skip_feeds( $feeds, $entry, $form ) {
		if ( $this->is_editing( (int) rgar( $form, 'id' ) ) ) {
			/**
			 * Filters whether add-on feeds are skipped when an entry is edited. Default true.
			 *
			 * @param bool  $skip  Skip feeds.
			 * @param array $entry Entry.
			 * @param array $form  Form.
			 */
			if ( apply_filters( 'gfee_skip_feeds_on_edit', true, $entry, $form ) ) {
				return array();
			}
		}

		return $feeds;
	}

	/**
	 * Forms that create a post don't create a second one on an edit.
	 *
	 * @param bool  $disabled Disabled flag.
	 * @param array $form     Form.
	 * @param array $entry    Entry.
	 *
	 * @return bool
	 */
	public function disable_post_creation( $disabled, $form, $entry ) {
		return $this->is_editing( (int) rgar( $form, 'id' ) ) ? true : $disabled;
	}

	/**
	 * Shows the "updated" message instead of the form's own confirmation.
	 *
	 * @param string|array $confirmation Confirmation.
	 * @param array        $form         Form.
	 * @param array        $entry        Entry.
	 * @param bool         $ajax         AJAX flag.
	 *
	 * @return string|array
	 */
	public function confirmation( $confirmation, $form, $entry, $ajax ) {
		$context = $this->get_context( (int) rgar( $form, 'id' ) );
		if ( ! is_array( $context ) ) {
			return $confirmation;
		}

		$message = GFCommon::replace_variables( $context['config']['updated_message'], $form, $entry, false, true, true );
		$url     = GFEE_Tokens::get_edit_url( $entry, $form );
		$again   = $url ? sprintf( ' <a href="%s">%s</a>', esc_url( $url ), esc_html__( 'Edit again', 'gf-editable-entries' ) ) : '';

		return sprintf(
			'<div id="gform_confirmation_wrapper_%1$d" class="gform_confirmation_wrapper"><div id="gform_confirmation_message_%1$d" class="gform_confirmation_message_%1$d gform_confirmation_message gfee-message">%2$s%3$s</div></div>',
			(int) $form['id'],
			wp_kses_post( $message ),
			$again
		) . $this->styles();
	}
}
