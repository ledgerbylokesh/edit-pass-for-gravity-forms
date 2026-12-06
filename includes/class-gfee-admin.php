<?php
/**
 * Entry detail meta box: see, copy and regenerate the edit link.
 *
 * @package GF_Editable_Entries
 */

defined( 'ABSPATH' ) || exit;

/**
 * Admin screens.
 */
class GFEE_Admin {

	/**
	 * Registers hooks.
	 */
	public static function hooks() {
		add_filter( 'gform_entry_detail_meta_boxes', array( __CLASS__, 'meta_boxes' ), 10, 3 );
		add_action( 'admin_init', array( __CLASS__, 'maybe_regenerate' ) );
		add_action( 'admin_notices', array( __CLASS__, 'notice' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
	}

	/**
	 * Loads the meta box script on the entry screen.
	 */
	public static function enqueue() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only decides whether to load a script.
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		if ( 'gf_entries' === $page ) {
			wp_enqueue_script( 'gfee-admin', GFEE_URL . 'assets/admin.js', array(), GFEE_VERSION, true );
		}
	}

	/**
	 * Adds the side meta box.
	 *
	 * @param array $meta_boxes Meta boxes.
	 * @param array $entry      Entry.
	 * @param array $form       Form.
	 *
	 * @return array
	 */
	public static function meta_boxes( $meta_boxes, $entry, $form ) {
		if ( ! GFCommon::current_user_can_any( 'gravityforms_edit_entries' ) ) {
			return $meta_boxes;
		}
		$meta_boxes['gfee'] = array(
			'title'    => esc_html__( 'Submitter edit link', 'edit-pass-for-gravity-forms' ),
			'callback' => array( __CLASS__, 'render_meta_box' ),
			'context'  => 'side',
		);

		return $meta_boxes;
	}

	/**
	 * Meta box content.
	 *
	 * @param array $args Arguments with form and entry.
	 */
	public static function render_meta_box( $args ) {
		$form   = $args['form'];
		$entry  = $args['entry'];
		$config = gfee()->get_config( $form );

		if ( ! $config['enabled'] ) {
			$settings_url = admin_url( 'admin.php?page=gf_edit_forms&view=settings&subview=' . gfee()->get_slug() . '&id=' . (int) $form['id'] );
			printf(
				'<p>%s <a href="%s">%s</a></p>',
				esc_html__( 'Edit links are off for this form.', 'edit-pass-for-gravity-forms' ),
				esc_url( $settings_url ),
				esc_html__( 'Turn them on', 'edit-pass-for-gravity-forms' )
			);

			return;
		}

		$url        = GFEE_Tokens::get_edit_url( $entry, $form );
		$count      = (int) gform_get_meta( (int) $entry['id'], GFEE_Changelog::META_EDIT_COUNT );
		$last       = (string) gform_get_meta( (int) $entry['id'], GFEE_Changelog::META_LAST_EDITED );
		$in_window  = gfee()->is_within_window( $entry, $config );
		$regen_url  = wp_nonce_url(
			add_query_arg( 'gfee_regenerate', (int) $entry['id'] ),
			'gfee_regenerate_' . (int) $entry['id']
		);
		$field_id   = 'gfee-edit-url-' . (int) $entry['id'];
		?>
		<p>
			<label for="<?php echo esc_attr( $field_id ); ?>" class="screen-reader-text"><?php esc_html_e( 'Edit link', 'edit-pass-for-gravity-forms' ); ?></label>
			<input type="text" readonly class="gfee-edit-url widefat" id="<?php echo esc_attr( $field_id ); ?>" value="<?php echo esc_attr( $url ); ?>" />
		</p>
		<p>
			<button type="button" class="button gfee-copy" data-target="<?php echo esc_attr( $field_id ); ?>" data-done="<?php echo esc_attr__( 'Copied', 'edit-pass-for-gravity-forms' ); ?>"><?php esc_html_e( 'Copy link', 'edit-pass-for-gravity-forms' ); ?></button>
			<a class="button gfee-regenerate" href="<?php echo esc_url( $regen_url ); ?>" data-confirm="<?php echo esc_attr__( 'Create a new link? The current link will stop working.', 'edit-pass-for-gravity-forms' ); ?>"><?php esc_html_e( 'New link', 'edit-pass-for-gravity-forms' ); ?></a>
		</p>
		<p>
			<?php
			if ( $count ) {
				printf(
					/* translators: 1: number of edits, 2: date. */
					esc_html( _n( 'Edited by the submitter %1$d time, last on %2$s.', 'Edited by the submitter %1$d times, last on %2$s.', $count, 'edit-pass-for-gravity-forms' ) ),
					(int) $count,
					esc_html( GFCommon::format_date( $last, false ) )
				);
			} else {
				esc_html_e( 'Not edited by the submitter yet.', 'edit-pass-for-gravity-forms' );
			}
			?>
		</p>
		<?php if ( ! $in_window ) : ?>
			<p><em><?php esc_html_e( 'The edit window for this entry has ended, so the link currently shows a "time has ended" message.', 'edit-pass-for-gravity-forms' ); ?></em></p>
		<?php endif; ?>
		<?php
	}

	/**
	 * Handles the "New link" button.
	 */
	public static function maybe_regenerate() {
		if ( empty( $_GET['gfee_regenerate'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- nonce checked below.
			return;
		}
		$entry_id = absint( $_GET['gfee_regenerate'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- nonce checked below.
		check_admin_referer( 'gfee_regenerate_' . $entry_id );

		if ( ! GFCommon::current_user_can_any( 'gravityforms_edit_entries' ) ) {
			wp_die( esc_html__( 'You are not allowed to change edit links.', 'edit-pass-for-gravity-forms' ) );
		}

		// The meta box script adds gfee_confirm after its confirm() dialog. Without it, ask here.
		if ( empty( $_GET['gfee_confirm'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- nonce checked above.
			$cancel_url = remove_query_arg( array( 'gfee_regenerate', '_wpnonce', 'gfee_confirm' ) );
			wp_die(
				sprintf(
					'<p>%s</p><p><a class="button button-primary" href="%s">%s</a> <a class="button" href="%s">%s</a></p>',
					esc_html__( 'Create a new link? The current link will stop working.', 'edit-pass-for-gravity-forms' ),
					esc_url( add_query_arg( 'gfee_confirm', '1' ) ),
					esc_html__( 'Create new link', 'edit-pass-for-gravity-forms' ),
					esc_url( $cancel_url ),
					esc_html__( 'Cancel', 'edit-pass-for-gravity-forms' )
				),
				esc_html__( 'Confirm new edit link', 'edit-pass-for-gravity-forms' ),
				array( 'response' => 200 )
			);
		}

		$ok = '' !== GFEE_Tokens::regenerate( $entry_id );
		if ( $ok ) {
			$user = wp_get_current_user();
			GFAPI::add_note( $entry_id, $user->ID, $user->display_name, __( 'A new submitter edit link was created. The previous link no longer works.', 'edit-pass-for-gravity-forms' ), 'gfee', 'note' );
		}

		wp_safe_redirect( add_query_arg( 'gfee_regenerated', $ok ? '1' : '0', remove_query_arg( array( 'gfee_regenerate', '_wpnonce', 'gfee_confirm' ) ) ) );
		exit;
	}

	/**
	 * Confirms the regeneration, only on the entry screen the "New link" action returns to.
	 */
	public static function notice() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only, on the entry screen it redirected back to.
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		if ( 'gf_entries' !== $page || ! isset( $_GET['gfee_regenerated'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}
		$ok = '1' === sanitize_key( wp_unslash( $_GET['gfee_regenerated'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
		printf(
			'<div class="notice notice-%s is-dismissible"><p>%s</p></div>',
			esc_attr( $ok ? 'success' : 'error' ),
			$ok ? esc_html__( 'A new edit link was created. The old link no longer works.', 'edit-pass-for-gravity-forms' ) : esc_html__( 'The edit link could not be changed.', 'edit-pass-for-gravity-forms' )
		);
	}
}
