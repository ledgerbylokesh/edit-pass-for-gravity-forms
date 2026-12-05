<?php
/**
 * Merge tags (the CampTix [ticket_url] equivalent) and the "Entry edited" notification event.
 *
 * @package GF_Editable_Entries
 */

defined( 'ABSPATH' ) || exit;

/**
 * Merge tags and notification event.
 */
class GFEE_Notifications {

	const EVENT = 'gfee_entry_edited';

	/**
	 * Changes from the edit being processed in this request.
	 *
	 * @var array|null
	 */
	private static $current_changes = null;

	/**
	 * Registers hooks.
	 */
	public static function hooks() {
		add_filter( 'gform_notification_events', array( __CLASS__, 'events' ), 10, 2 );
		add_filter( 'gform_custom_merge_tags', array( __CLASS__, 'custom_merge_tags' ), 10, 4 );
		add_filter( 'gform_replace_merge_tags', array( __CLASS__, 'replace_merge_tags' ), 10, 7 );
		add_action( 'gfee_after_entry_edit', array( __CLASS__, 'remember_changes' ), 1, 4 );
	}

	/**
	 * Adds the "Entry edited by submitter" event to the notification settings.
	 *
	 * @param array $events Events.
	 * @param array $form   Form.
	 *
	 * @return array
	 */
	public static function events( $events, $form = array() ) {
		$events[ self::EVENT ] = __( 'Entry edited by submitter', 'edit-pass-for-gravity-forms' );

		return $events;
	}

	/**
	 * Adds the merge tags to the merge tag picker.
	 *
	 * @param array  $tags       Custom merge tags.
	 * @param int    $form_id    Form ID.
	 * @param array  $fields     Fields.
	 * @param string $element_id Element ID.
	 *
	 * @return array
	 */
	public static function custom_merge_tags( $tags, $form_id = 0, $fields = array(), $element_id = '' ) {
		$tags[] = array(
			'label' => __( 'Edit Entry URL', 'edit-pass-for-gravity-forms' ),
			'tag'   => '{gfee_edit_url}',
		);
		$tags[] = array(
			'label' => __( 'Edit Entry Link', 'edit-pass-for-gravity-forms' ),
			'tag'   => '{gfee_edit_link}',
		);
		$tags[] = array(
			'label' => __( 'Edit Entry Changes', 'edit-pass-for-gravity-forms' ),
			'tag'   => '{gfee_changes}',
		);

		return $tags;
	}

	/**
	 * Replaces {gfee_edit_url}, {gfee_edit_link[:text]} and {gfee_changes}.
	 *
	 * @param string $text       Text.
	 * @param array  $form       Form.
	 * @param array  $entry      Entry.
	 * @param bool   $url_encode URL-encode values.
	 * @param bool   $esc_html   Escape HTML.
	 * @param bool   $nl2br      Convert new lines.
	 * @param string $format     "html" or "text".
	 *
	 * @return string
	 */
	public static function replace_merge_tags( $text, $form, $entry, $url_encode = false, $esc_html = false, $nl2br = false, $format = 'html' ) {
		if ( ! is_string( $text ) || false === strpos( $text, '{gfee_' ) ) {
			return $text;
		}

		$has_entry = is_array( $entry ) && ! empty( $entry['id'] ) && is_numeric( $entry['id'] );
		$url       = $has_entry ? GFEE_Tokens::get_edit_url( $entry, $form ) : '';

		$url_value = $url_encode ? rawurlencode( $url ) : $url;
		$text      = str_replace( '{gfee_edit_url}', 'html' === $format ? esc_url( $url_value ) : $url_value, $text );

		$text = preg_replace_callback(
			'/\{gfee_edit_link(?::([^}]*))?\}/',
			static function ( $matches ) use ( $url, $format ) {
				if ( '' === $url ) {
					return '';
				}
				$label = isset( $matches[1] ) && '' !== $matches[1] ? $matches[1] : __( 'Edit your submission', 'edit-pass-for-gravity-forms' );
				if ( 'html' !== $format ) {
					return $label . ': ' . $url;
				}

				return sprintf( '<a href="%s">%s</a>', esc_url( $url ), esc_html( $label ) );
			},
			$text
		);

		if ( false !== strpos( $text, '{gfee_changes}' ) ) {
			$changes = self::$current_changes;
			if ( null === $changes && $has_entry ) {
				$changes = gform_get_meta( (int) $entry['id'], GFEE_Changelog::META_LAST_CHANGES );
			}
			$text = str_replace( '{gfee_changes}', GFEE_Changelog::render( $changes, $format ), $text );
		}

		return $text;
	}

	/**
	 * Keeps this request's changes for the merge tag.
	 *
	 * @param array $final    Updated entry.
	 * @param array $original Original entry.
	 * @param array $form     Form.
	 * @param array $changes  Changes.
	 */
	public static function remember_changes( $final, $original, $form, $changes ) {
		self::$current_changes = $changes;
	}

	/**
	 * Sends the notifications set to the "Entry edited by submitter" event.
	 *
	 * @param array $form  Form.
	 * @param array $entry Entry.
	 */
	public static function send_edited( $form, $entry ) {
		GFAPI::send_notifications( $form, $entry, self::EVENT );
	}
}
