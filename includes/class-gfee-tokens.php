<?php
/**
 * Edit tokens and edit URLs (the CampTix tix_edit_token equivalent).
 *
 * @package GF_Editable_Entries
 */

defined( 'ABSPATH' ) || exit;

/**
 * Creates, checks and rotates the secret token stored on each entry.
 */
class GFEE_Tokens {

	const META_KEY     = 'gfee_token';
	const QUERY_ENTRY  = 'gfee_entry';
	const QUERY_TOKEN  = 'gfee_token';
	const TOKEN_LENGTH = 32;

	/**
	 * Returns the entry's token, creating one if asked and none exists.
	 *
	 * @param int  $entry_id Entry ID.
	 * @param bool $create   Create a token when the entry has none.
	 *
	 * @return string Empty string when there is no token.
	 */
	public static function get( $entry_id, $create = true ) {
		$entry_id = absint( $entry_id );
		if ( ! $entry_id ) {
			return '';
		}

		$token = (string) gform_get_meta( $entry_id, self::META_KEY );
		// While a 1.0 copy is being deleted the stored tokens are set aside. An entry whose token is set
		// aside gets no new one (it would clash on restore); a new entry has none set aside and gets one.
		if ( '' === $token && $create && ! GFEE_Legacy::has_held_token( $entry_id ) ) {
			$entry = GFAPI::get_entry( $entry_id );
			if ( is_wp_error( $entry ) ) {
				return '';
			}
			$token = self::generate();
			gform_update_meta( $entry_id, self::META_KEY, $token, (int) $entry['form_id'] );
		}

		return $token;
	}

	/**
	 * Replaces the entry's token, which makes every earlier link stop working.
	 *
	 * @param int $entry_id Entry ID.
	 *
	 * @return string The new token, or an empty string on failure.
	 */
	public static function regenerate( $entry_id ) {
		// Refused while this entry's token is set aside: restoring it afterwards would revive the replaced link.
		if ( GFEE_Legacy::has_held_token( $entry_id ) ) {
			return '';
		}
		$entry = GFAPI::get_entry( absint( $entry_id ) );
		if ( is_wp_error( $entry ) ) {
			return '';
		}
		$token = self::generate();
		gform_update_meta( (int) $entry['id'], self::META_KEY, $token, (int) $entry['form_id'] );

		return $token;
	}

	/**
	 * Constant-time check of a token against the stored one.
	 *
	 * @param int    $entry_id Entry ID.
	 * @param string $token    Token from the request.
	 *
	 * @return bool
	 */
	public static function verify( $entry_id, $token ) {
		if ( ! is_string( $token ) || strlen( $token ) !== self::TOKEN_LENGTH || ! ctype_alnum( $token ) ) {
			return false;
		}
		$stored = self::get( $entry_id, false );

		return '' !== $stored && hash_equals( $stored, $token );
	}

	/**
	 * Builds the edit URL for an entry.
	 *
	 * @param array      $entry Entry.
	 * @param array|null $form  Form; fetched when omitted.
	 *
	 * @return string Empty string when edit links are off for the form.
	 */
	public static function get_edit_url( $entry, $form = null ) {
		if ( empty( $entry['id'] ) || ! is_numeric( $entry['id'] ) ) {
			return '';
		}
		if ( ! $form ) {
			$form = GFAPI::get_form( (int) $entry['form_id'] );
		}
		$addon = gfee();
		if ( ! $form || ! $addon ) {
			return '';
		}
		$config = $addon->get_config( $form );
		if ( ! $config['enabled'] ) {
			return '';
		}

		$token = self::get( (int) $entry['id'] );
		if ( '' === $token ) {
			return '';
		}

		$base = '';
		if ( $config['edit_page'] ) {
			$base = get_permalink( $config['edit_page'] );
		}
		if ( ! $base ) {
			$base = rgar( $entry, 'source_url' );
		}
		if ( ! $base ) {
			$base = home_url( '/' );
		}
		$base = remove_query_arg( array( self::QUERY_ENTRY, self::QUERY_TOKEN, 'gf_token' ), $base );

		$url = add_query_arg(
			array(
				self::QUERY_ENTRY => (int) $entry['id'],
				self::QUERY_TOKEN => $token,
			),
			$base
		);

		/**
		 * Filters the edit URL for an entry.
		 *
		 * @param string $url   Edit URL.
		 * @param array  $entry Entry.
		 * @param array  $form  Form.
		 */
		return (string) apply_filters( 'gfee_edit_url', $url, $entry, $form );
	}

	/**
	 * Random alphanumeric token.
	 *
	 * @return string
	 */
	private static function generate() {
		return wp_generate_password( self::TOKEN_LENGTH, false, false );
	}
}
