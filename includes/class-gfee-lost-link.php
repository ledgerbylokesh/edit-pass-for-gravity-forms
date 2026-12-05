<?php
/**
 * [edit_pass_request form="1"]: lets a submitter get their edit link(s) emailed again.
 *
 * @package GF_Editable_Entries
 */

defined( 'ABSPATH' ) || exit;

/**
 * "Lost my edit link" form.
 */
class GFEE_Lost_Link {

	const SHORTCODE     = 'edit_pass_request';
	const MAX_PER_IP    = 5;
	const MAX_PER_EMAIL = 3;
	const WINDOW        = HOUR_IN_SECONDS;
	const MAX_ENTRIES   = 10;

	/**
	 * Registers the shortcode.
	 */
	public static function hooks() {
		add_shortcode( self::SHORTCODE, array( __CLASS__, 'render' ) );
		add_action( 'template_redirect', array( __CLASS__, 'maybe_send_nocache_headers' ) );
	}

	/**
	 * Sends no-cache headers on pages that contain the shortcode, so the form's nonce is never served stale.
	 */
	public static function maybe_send_nocache_headers() {
		if ( ! is_singular() ) {
			return;
		}
		$post = get_post();
		if ( ! $post || ! has_shortcode( (string) $post->post_content, self::SHORTCODE ) ) {
			return;
		}
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- shared cache-plugin constant.
		}
		nocache_headers();
	}

	/**
	 * Renders the form and handles its submission.
	 *
	 * @param array $atts Shortcode attributes.
	 *
	 * @return string
	 */
	public static function render( $atts ) {
		$atts    = shortcode_atts(
			array(
				'form'   => 0,
				'button' => __( 'Email me my edit link', 'edit-pass-for-gravity-forms' ),
				'label'  => __( 'The email address you used on the form', 'edit-pass-for-gravity-forms' ),
			),
			$atts,
			self::SHORTCODE
		);
		$form_id = absint( $atts['form'] );
		$form    = $form_id ? GFAPI::get_form( $form_id ) : false;
		$addon   = gfee();

		if ( ! $form || ! $addon || ! $addon->get_config( $form )['enabled'] ) {
			return current_user_can( 'gravityforms_edit_forms' )
				? '<p>' . esc_html__( 'Edit Pass: set form="ID" to a form that has Edit Pass switched on.', 'edit-pass-for-gravity-forms' ) . '</p>'
				: '';
		}

		// The nonce must not be served from a page cache.
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- shared cache-plugin constant.
		}

		GFEE_Editor::enqueue_assets();

		$message = '';
		$action  = 'gfee_lost_link_' . $form_id;

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified below.
		if ( isset( $_POST['gfee_lost_link_form'] ) && absint( $_POST['gfee_lost_link_form'] ) === $form_id ) {
			$message = self::handle( $form, $action );
		}

		$uid = 'gfee-lost-' . $form_id;
		ob_start();
		?>
		<form method="post" class="gfee-lost-link" id="<?php echo esc_attr( $uid ); ?>" action="<?php echo esc_url( '#' . $uid ); ?>">
			<?php if ( $message ) : ?>
				<div class="gfee-message" role="status"><?php echo esc_html( $message ); ?></div>
			<?php endif; ?>
			<p>
				<label for="<?php echo esc_attr( $uid ); ?>-email"><?php echo esc_html( $atts['label'] ); ?></label><br />
				<input type="email" required name="gfee_lost_link_email" id="<?php echo esc_attr( $uid ); ?>-email" autocomplete="email" />
			</p>
			<p class="gfee-hp" aria-hidden="true">
				<label for="<?php echo esc_attr( $uid ); ?>-website">Website</label>
				<input type="text" name="gfee_lost_link_website" id="<?php echo esc_attr( $uid ); ?>-website" tabindex="-1" autocomplete="off" />
			</p>
			<input type="hidden" name="gfee_lost_link_form" value="<?php echo (int) $form_id; ?>" />
			<?php wp_nonce_field( $action, 'gfee_lost_link_nonce' ); ?>
			<p><button type="submit"><?php echo esc_html( $atts['button'] ); ?></button></p>
		</form>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Processes a request. Always answers the same way so it cannot reveal who submitted.
	 *
	 * @param array  $form   Form.
	 * @param string $action Nonce action.
	 *
	 * @return string Message for the visitor.
	 */
	private static function handle( $form, $action ) {
		$generic = __( 'If we found a submission for that email address, we have emailed the edit link to it. Please check your inbox and spam folder.', 'edit-pass-for-gravity-forms' );

		$nonce = isset( $_POST['gfee_lost_link_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['gfee_lost_link_nonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, $action ) ) {
			return __( 'Your session expired. Please reload the page and try again.', 'edit-pass-for-gravity-forms' );
		}

		if ( ! empty( $_POST['gfee_lost_link_website'] ) ) {
			return $generic; // Honeypot filled in: a bot.
		}

		$email = isset( $_POST['gfee_lost_link_email'] ) ? sanitize_email( wp_unslash( $_POST['gfee_lost_link_email'] ) ) : '';
		if ( ! is_email( $email ) ) {
			return __( 'Please enter a valid email address.', 'edit-pass-for-gravity-forms' );
		}

		$ip_key    = 'gfee_ll_ip_' . md5( (string) GFFormsModel::get_ip() );
		$email_key = 'gfee_ll_em_' . md5( strtolower( $email ) . '|' . $form['id'] );
		if ( (int) get_transient( $ip_key ) >= self::MAX_PER_IP || (int) get_transient( $email_key ) >= self::MAX_PER_EMAIL ) {
			return __( 'Too many requests. Please try again in an hour.', 'edit-pass-for-gravity-forms' );
		}
		set_transient( $ip_key, (int) get_transient( $ip_key ) + 1, self::WINDOW );
		set_transient( $email_key, (int) get_transient( $email_key ) + 1, self::WINDOW );

		$entries = self::find_entries( $form, $email );
		if ( $entries ) {
			self::send( $form, $email, $entries );
		}

		return $generic;
	}

	/**
	 * Active entries on the form whose email field(s) match.
	 *
	 * @param array  $form  Form.
	 * @param string $email Email.
	 *
	 * @return array
	 */
	private static function find_entries( $form, $email ) {
		$filters = array( 'mode' => 'any' );
		foreach ( $form['fields'] as $field ) {
			if ( $field instanceof GF_Field && 'email' === $field->get_input_type() ) {
				$filters[] = array(
					'key'      => (string) $field->id,
					'operator' => 'is',
					'value'    => $email,
				);
			}
		}
		if ( count( $filters ) < 2 ) {
			return array();
		}

		$entries = GFAPI::get_entries(
			(int) $form['id'],
			array(
				'status'        => 'active',
				'field_filters' => $filters,
			),
			array(
				'key'       => 'date_created',
				'direction' => 'DESC',
			),
			array(
				'offset'    => 0,
				'page_size' => self::MAX_ENTRIES,
			)
		);

		return is_wp_error( $entries ) ? array() : $entries;
	}

	/**
	 * Emails the links.
	 *
	 * @param array  $form    Form.
	 * @param string $email   Recipient.
	 * @param array  $entries Entries.
	 */
	private static function send( $form, $email, $entries ) {
		$addon  = gfee();
		$config = $addon->get_config( $form );
		$lines  = array();

		foreach ( $entries as $entry ) {
			if ( ! $addon->is_within_window( $entry, $config ) ) {
				continue;
			}
			$url = GFEE_Tokens::get_edit_url( $entry, $form );
			if ( $url ) {
				$lines[] = sprintf(
					/* translators: 1: submission date, 2: edit URL. */
					__( 'Submitted %1$s: %2$s', 'edit-pass-for-gravity-forms' ),
					GFCommon::format_date( $entry['date_created'], false, '', false ),
					$url
				);
			}
		}
		if ( ! $lines ) {
			return;
		}

		$site    = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$subject = sprintf(
			/* translators: 1: form title, 2: site name. */
			__( 'Your edit link for "%1$s" on %2$s', 'edit-pass-for-gravity-forms' ),
			$form['title'],
			$site
		);
		$body = __( 'Hello,', 'edit-pass-for-gravity-forms' ) . "\n\n"
			. __( 'Someone (hopefully you) asked for the link to edit your submission. Use the link below to view and update your information:', 'edit-pass-for-gravity-forms' ) . "\n\n"
			. implode( "\n\n", $lines ) . "\n\n"
			. __( 'Keep this link private: anyone who has it can change your submission. If you did not ask for this email you can ignore it.', 'edit-pass-for-gravity-forms' ) . "\n";

		/**
		 * Filters the lost-link email before it is sent.
		 *
		 * @param array $mail    Keys: to, subject, body.
		 * @param array $form    Form.
		 * @param array $entries Entries.
		 */
		$mail = apply_filters(
			'gfee_lost_link_email',
			array(
				'to'      => $email,
				'subject' => $subject,
				'body'    => $body,
			),
			$form,
			$entries
		);

		wp_mail( $mail['to'], $mail['subject'], $mail['body'] );
	}
}
