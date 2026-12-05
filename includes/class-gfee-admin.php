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
			'title'    => esc_html__( 'Submitter edit link', 'gf-editable-entries' ),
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
			$settings_url = admin_url( 'admin.php?page=gf_edit_forms&view=settings&subview=gf-editable-entries&id=' . (int) $form['id'] );
			printf(
				'<p>%s <a href="%s">%s</a></p>',
				esc_html__( 'Edit links are off for this form.', 'gf-editable-entries' ),
				esc_url( $settings_url ),
				esc_html__( 'Turn them on', 'gf-editable-entries' )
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
			<label for="<?php echo esc_attr( $field_id ); ?>" class="screen-reader-text"><?php esc_html_e( 'Edit link', 'gf-editable-entries' ); ?></label>
			<input type="text" readonly id="<?php echo esc_attr( $field_id ); ?>" value="<?php echo esc_attr( $url ); ?>" style="width:100%" onfocus="this.select()" />
		</p>
		<p>
			<button type="button" class="button" onclick="var i=document.getElementById('<?php echo esc_js( $field_id ); ?>');i.select();if(navigator.clipboard){navigator.clipboard.writeText(i.value);}else{document.execCommand('copy');}this.textContent='<?php echo esc_js( __( 'Copied', 'gf-editable-entries' ) ); ?>';"><?php esc_html_e( 'Copy link', 'gf-editable-entries' ); ?></button>
			<a class="button" href="<?php echo esc_url( $regen_url ); ?>" onclick="return confirm('<?php echo esc_js( __( 'Create a new link? The current link will stop working.', 'gf-editable-entries' ) ); ?>');"><?php esc_html_e( 'New link', 'gf-editable-entries' ); ?></a>
		</p>
		<p>
			<?php
			if ( $count ) {
				printf(
					/* translators: 1: number of edits, 2: date. */
					esc_html( _n( 'Edited by the submitter %1$d time, last on %2$s.', 'Edited by the submitter %1$d times, last on %2$s.', $count, 'gf-editable-entries' ) ),
					(int) $count,
					esc_html( GFCommon::format_date( $last, false ) )
				);
			} else {
				esc_html_e( 'Not edited by the submitter yet.', 'gf-editable-entries' );
			}
			?>
		</p>
		<?php if ( ! $in_window ) : ?>
			<p><em><?php esc_html_e( 'The edit window for this entry has ended, so the link currently shows a "time has ended" message.', 'gf-editable-entries' ); ?></em></p>
		<?php endif; ?>
		<?php
	}

	/**
	 * Handles the "New link" button.
	 */
	public static function maybe_regenerate() {
		if ( empty( $_GET['gfee_regenerate'] ) ) {
			return;
		}
		$entry_id = absint( $_GET['gfee_regenerate'] );
		check_admin_referer( 'gfee_regenerate_' . $entry_id );

		if ( ! GFCommon::current_user_can_any( 'gravityforms_edit_entries' ) ) {
			wp_die( esc_html__( 'You are not allowed to change edit links.', 'gf-editable-entries' ) );
		}

		$ok = '' !== GFEE_Tokens::regenerate( $entry_id );
		if ( $ok ) {
			$user = wp_get_current_user();
			GFAPI::add_note( $entry_id, $user->ID, $user->display_name, __( 'A new submitter edit link was created. The previous link no longer works.', 'gf-editable-entries' ), 'gfee', 'note' );
		}

		wp_safe_redirect( add_query_arg( 'gfee_regenerated', $ok ? '1' : '0', remove_query_arg( array( 'gfee_regenerate', '_wpnonce' ) ) ) );
		exit;
	}

	/**
	 * Confirms the regeneration.
	 */
	public static function notice() {
		if ( ! isset( $_GET['gfee_regenerated'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}
		$ok = '1' === $_GET['gfee_regenerated']; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		printf(
			'<div class="notice notice-%s is-dismissible"><p>%s</p></div>',
			$ok ? 'success' : 'error',
			$ok ? esc_html__( 'A new edit link was created. The old link no longer works.', 'gf-editable-entries' ) : esc_html__( 'The edit link could not be changed.', 'gf-editable-entries' )
		);
	}
}
