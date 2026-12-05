<?php
/**
 * Change log for submitter edits (the CampTix "Changed attendee data from frontend" log).
 *
 * @package GF_Editable_Entries
 */

defined( 'ABSPATH' ) || exit;

/**
 * Compares entries and records what changed.
 */
class GFEE_Changelog {

	const META_LAST_EDITED  = 'gfee_last_edited';
	const META_EDIT_COUNT   = 'gfee_edit_count';
	const META_LAST_CHANGES = 'gfee_last_changes';

	/**
	 * Field types whose values are never written into notes or emails.
	 *
	 * @var string[]
	 */
	const MASKED_TYPES = array( 'password', 'creditcard' );

	/**
	 * Works out the changes, adds an entry note and updates the edit meta.
	 *
	 * @param array $form     Form.
	 * @param array $original Entry before the edit.
	 * @param array $final    Entry after the edit.
	 *
	 * @return array List of changes: label, old, new.
	 */
	public static function record( $form, $original, $final ) {
		$changes  = self::diff( $form, $original, $final );
		$entry_id = (int) $final['id'];
		$form_id  = (int) $form['id'];

		gform_update_meta( $entry_id, self::META_LAST_EDITED, gmdate( 'Y-m-d H:i:s' ), $form_id );
		gform_update_meta( $entry_id, self::META_EDIT_COUNT, (int) gform_get_meta( $entry_id, self::META_EDIT_COUNT ) + 1, $form_id );
		gform_update_meta( $entry_id, self::META_LAST_CHANGES, $changes, $form_id );

		if ( $changes ) {
			$lines = array( __( 'Edited by the submitter using their edit link. Changes:', 'edit-pass-for-gravity-forms' ) );
			foreach ( $changes as $change ) {
				$lines[] = sprintf(
					/* translators: 1: field label, 2: old value, 3: new value. */
					__( '• %1$s: "%2$s" → "%3$s"', 'edit-pass-for-gravity-forms' ),
					$change['label'],
					'' === $change['old'] ? __( '(empty)', 'edit-pass-for-gravity-forms' ) : $change['old'],
					'' === $change['new'] ? __( '(empty)', 'edit-pass-for-gravity-forms' ) : $change['new']
				);
			}
			$note = implode( "\n", $lines );
		} else {
			$note = __( 'The submitter saved their entry through their edit link without changing anything.', 'edit-pass-for-gravity-forms' );
		}

		GFAPI::add_note( $entry_id, 0, __( 'Edit Pass', 'edit-pass-for-gravity-forms' ), $note, 'gfee', $changes ? 'success' : 'note' );

		return $changes;
	}

	/**
	 * Field-by-field differences in readable form.
	 *
	 * @param array $form     Form.
	 * @param array $original Entry before.
	 * @param array $final    Entry after.
	 *
	 * @return array
	 */
	public static function diff( $form, $original, $final ) {
		$changes = array();

		foreach ( $form['fields'] as $field ) {
			if ( ! $field instanceof GF_Field || $field->displayOnly ) {
				continue;
			}

			$old = self::display_value( $field, $original );
			$new = self::display_value( $field, $final );
			if ( $old === $new ) {
				continue;
			}

			if ( in_array( $field->type, self::MASKED_TYPES, true ) ) {
				$old = '••••';
				$new = '••••';
			}

			$changes[] = array(
				'field_id' => (int) $field->id,
				'label'    => wp_strip_all_tags( GFCommon::get_label( $field ) ),
				'old'      => $old,
				'new'      => $new,
			);
		}

		return $changes;
	}

	/**
	 * Plain-text value of a field in an entry.
	 *
	 * @param GF_Field $field Field.
	 * @param array    $entry Entry.
	 *
	 * @return string
	 */
	private static function display_value( $field, $entry ) {
		$value = $field->get_value_export( $entry, (string) $field->id, true );
		if ( is_array( $value ) ) {
			$value = implode( ', ', array_filter( array_map( 'strval', $value ), 'strlen' ) );
		}

		return trim( wp_strip_all_tags( (string) $value ) );
	}

	/**
	 * Changes as an HTML table or text list, for the {gfee_changes} merge tag.
	 *
	 * @param array  $changes Changes.
	 * @param string $format  "html" or "text".
	 *
	 * @return string
	 */
	public static function render( $changes, $format = 'html' ) {
		if ( empty( $changes ) || ! is_array( $changes ) ) {
			return __( 'No fields were changed.', 'edit-pass-for-gravity-forms' );
		}

		if ( 'html' !== $format ) {
			$lines = array();
			foreach ( $changes as $change ) {
				$lines[] = sprintf( '%s: "%s" → "%s"', $change['label'], $change['old'], $change['new'] );
			}

			return implode( "\n", $lines );
		}

		$rows = '';
		foreach ( $changes as $change ) {
			$rows .= sprintf(
				'<tr><td style="padding:6px;border:1px solid #ddd"><strong>%s</strong></td><td style="padding:6px;border:1px solid #ddd">%s</td><td style="padding:6px;border:1px solid #ddd">%s</td></tr>',
				esc_html( $change['label'] ),
				esc_html( $change['old'] ),
				esc_html( $change['new'] )
			);
		}

		return sprintf(
			'<table style="border-collapse:collapse" cellpadding="0" cellspacing="0"><thead><tr><th style="padding:6px;border:1px solid #ddd;text-align:left">%s</th><th style="padding:6px;border:1px solid #ddd;text-align:left">%s</th><th style="padding:6px;border:1px solid #ddd;text-align:left">%s</th></tr></thead><tbody>%s</tbody></table>',
			esc_html__( 'Field', 'edit-pass-for-gravity-forms' ),
			esc_html__( 'Before', 'edit-pass-for-gravity-forms' ),
			esc_html__( 'After', 'edit-pass-for-gravity-forms' ),
			$rows
		);
	}
}
