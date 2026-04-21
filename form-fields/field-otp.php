<?php
/**
 * Elementor Form Field — OTP Email Verification
 *
 * Extends Field_Base exactly as documented at:
 * https://developers.elementor.com/docs/form-fields/field-structure/
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class OEVFE_OTP_Email_Field extends \ElementorPro\Modules\Forms\Fields\Field_Base {

	// ── Required: unique slug shown in the Type dropdown ─────────────
	public function get_type(): string {
		return 'otp-email-verify';
	}

	// ── Required: label shown in the Type dropdown ────────────────────
	public function get_name(): string {
		return esc_html__( 'OTP Email Verify', 'otp-email-verify-for-elementor' );
	}

	// ── Tell Elementor which style handle this field needs ────────────
	public function get_style_depends(): array {
		return [ 'oevfe-styles' ];
	}

	// ── Tell Elementor which script handle this field needs ───────────
	public function get_script_depends(): array {
		return [ 'oevfe-script' ];
	}

	// ── Per-field controls in the Elementor panel ─────────────────────
	public function update_controls( $widget ): void {

		$elementor    = \ElementorPro\Plugin::elementor();
		$control_data = $elementor->controls_manager->get_control_from_stack(
			$widget->get_unique_name(),
			'form_fields'
		);

		if ( is_wp_error( $control_data ) ) {
			return;
		}

		// ── Email source ──────────────────────────────────────────────
		$control_data['fields']['oevfe_email_source'] = [
			'name'      => 'oevfe_email_source',
			'label'     => esc_html__( 'Email Source', 'otp-email-verify-for-elementor' ),
			'type'      => \Elementor\Controls_Manager::SELECT,
			'options'   => [
				'own'   => esc_html__( 'This field (own email input)', 'otp-email-verify-for-elementor' ),
				'other' => esc_html__( 'Use another Email field in this form', 'otp-email-verify-for-elementor' ),
			],
			'default'   => 'own',
			'tab'       => 'content',
			'condition' => [ 'field_type' => 'otp-email-verify' ],
		];

		$control_data['fields']['oevfe_email_field_id'] = [
			'name'        => 'oevfe_email_field_id',
			'label'       => esc_html__( 'Other Email Field ID', 'otp-email-verify-for-elementor' ),
			'type'        => \Elementor\Controls_Manager::TEXT,
			'placeholder' => 'email',
			'description' => esc_html__( 'Copy the Field ID from the Advanced tab of that field.', 'otp-email-verify-for-elementor' ),
			'tab'         => 'content',
			'condition'   => [ 'field_type' => 'otp-email-verify' ],
		];

		// ── Button labels ─────────────────────────────────────────────
		$control_data['fields']['oevfe_get_otp_label'] = [
			'name'      => 'oevfe_get_otp_label',
			'label'     => esc_html__( '"Get OTP" Button Label', 'otp-email-verify-for-elementor' ),
			'type'      => \Elementor\Controls_Manager::TEXT,
			'default'   => esc_html__( 'Get OTP', 'otp-email-verify-for-elementor' ),
			'tab'       => 'content',
			'condition' => [ 'field_type' => 'otp-email-verify' ],
		];

		$control_data['fields']['oevfe_verify_label'] = [
			'name'      => 'oevfe_verify_label',
			'label'     => esc_html__( '"Verify" Button Label', 'otp-email-verify-for-elementor' ),
			'type'      => \Elementor\Controls_Manager::TEXT,
			'default'   => esc_html__( 'Verify OTP', 'otp-email-verify-for-elementor' ),
			'tab'       => 'content',
			'condition' => [ 'field_type' => 'otp-email-verify' ],
		];

		$widget->update_control( 'form_fields', $control_data );
	}

	// ── Render the field HTML on the front end ────────────────────────
	public function render( $item, $item_index, $form ): void {
		$field_id     = $item['custom_id'] ?? ( 'otp_' . $item_index );
		$email_source = $item['oevfe_email_source']  ?? 'own';
		$email_fid    = $item['oevfe_email_field_id'] ?? '';
		$get_label    = ! empty( $item['oevfe_get_otp_label'] )
			? esc_html( $item['oevfe_get_otp_label'] )
			: esc_html__( 'Get OTP', 'otp-email-verify-for-elementor' );
		$verify_label = ! empty( $item['oevfe_verify_label'] )
			? esc_html( $item['oevfe_verify_label'] )
			: esc_html__( 'Verify OTP', 'otp-email-verify-for-elementor' );
		$otp_length   = (int) get_option( 'oevfe_otp_length', 6 );
		$placeholder  = str_repeat( '&#8226;', $otp_length );
		?>

		<div class="rh-oevfe-wrapper"
			 data-field-id="<?php echo esc_attr( $field_id ); ?>"
			 data-email-source="<?php echo esc_attr( $email_source ); ?>"
			 data-email-field="<?php echo esc_attr( $email_fid ); ?>">

			<?php if ( 'own' === $email_source ) : ?>
			<!-- Own email input -->
			<div class="rh-oevfe-email-row">
				<input
					type="email"
					class="rh-oevfe-email-input elementor-field-textual"
					name="form_fields[<?php echo esc_attr( $field_id ); ?>_email]"
					placeholder="<?php esc_attr_e( 'Enter your email address', 'otp-email-verify-for-elementor' ); ?>"
					autocomplete="email"
				>
			</div>
			<?php endif; ?>

			<!-- "Get OTP" button -->
			<button type="button" class="rh-oevfe-get-otp-btn rh-oevfe-btn rh-oevfe-btn-primary">
				<?php echo $get_label; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- already escaped above via esc_html() ?>
			</button>

			<!-- OTP entry panel (hidden until OTP is sent) -->
			<div class="rh-oevfe-otp-panel" style="display:none;" aria-live="polite">
				<p class="rh-oevfe-timer"></p>
				<label class="rh-oevfe-otp-label">
					<?php esc_html_e( 'Enter the code sent to your email', 'otp-email-verify-for-elementor' ); ?>
				</label>
				<div class="rh-oevfe-otp-row">
					<input
						type="text"
						class="rh-oevfe-otp-input"
						maxlength="<?php echo absint( $otp_length ); ?>"
						inputmode="numeric"
						autocomplete="one-time-code"
						placeholder="<?php echo esc_attr( $placeholder ); ?>"
					>
					<button type="button" class="rh-oevfe-verify-btn rh-oevfe-btn rh-oevfe-btn-success">
						<?php echo $verify_label; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- already escaped above via esc_html() ?>
					</button>
				</div>
			</div>

			<!-- Verified badge -->
			<div class="rh-oevfe-verified-badge" style="display:none;">
				<?php esc_html_e( 'Email verified', 'otp-email-verify-for-elementor' ); ?> &#10003;
			</div>

			<!-- Status message -->
			<p class="rh-oevfe-status" aria-live="assertive"></p>

			<!--
				Hidden verified flag.
				JS sets value="1" on successful verification.
				Server-side validation checks this before allowing form submission.
			-->
			<input
				type="hidden"
				class="rh-oevfe-verified-flag"
				name="oevfe_verified_<?php echo esc_attr( $field_id ); ?>"
				value="0"
			>

		</div>
		<?php
	}

	// ── Server-side validation before form submission ─────────────────
	public function validation( $field, $record, $ajax_handler ): void {
		// $field['id'] is the NUMERIC index Elementor assigns internally.
		// $field['custom_id'] is the slug the user set (e.g. "message").
		// The hidden input is named  oevfe_verified_{custom_id}  so we
		// must use custom_id here, with $field['id'] as the fallback.
		$custom_id = ! empty( $field['custom_id'] ) ? $field['custom_id'] : ( $field['id'] ?? '' );
		$field_id  = $field['id'] ?? $custom_id;

		// Nonce is verified upstream by Elementor Pro's form submission handler.
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$raw = isset( $_POST[ 'oevfe_verified_' . $custom_id ] )
			? sanitize_text_field( wp_unslash( $_POST[ 'oevfe_verified_' . $custom_id ] ) )
			: '';

		$verified = ( '1' === $raw );

		// ── Debug logging ─────────────────────────────────────────────────────
		if ( defined( 'OEVFE_DEBUG' ) && OEVFE_DEBUG ) {
			$log = [
				'time'       => current_time( 'mysql' ),
				'field_id'   => $field_id,
				'custom_id'  => $custom_id,
				'post_key'   => 'oevfe_verified_' . $custom_id,
				'post_value' => $raw,
				'verified'   => $verified,
				'post_keys'  => array_keys( $_POST ), // phpcs:ignore WordPress.Security.NonceVerification.Missing
			];
			error_log( '[OEVFE] validation() — ' . wp_json_encode( $log ) );
		}

		if ( $verified ) {
			// Write the verified email into the Elementor record with ALL keys that
			// Elementor expects (id, type, title, value, raw_value, required).
			// Missing keys cause PHP warnings in Save_To_Database and Email actions
			// which Elementor treats as a failure even though the form submitted OK.
			// phpcs:ignore WordPress.Security.NonceVerification.Missing
			$email_val = isset( $_POST['form_fields'][ $custom_id . '_email' ] )
				? sanitize_email( wp_unslash( $_POST['form_fields'][ $custom_id . '_email' ] ) ) // phpcs:ignore WordPress.Security.NonceVerification.Missing
				: '';

			if ( $email_val ) {
				$existing_fields = $record->get( 'fields' ) ?? [];
				$existing_fields[ $custom_id ] = [
					'id'        => $custom_id,
					'type'      => 'otp-email-verify',
					'title'     => $field['label'] ?? $custom_id,
					'value'     => $email_val,
					'raw_value' => $email_val,
					'required'  => ! empty( $field['required'] ),
				];
				$record->set( 'fields', $existing_fields );
			}
		} else {
			$ajax_handler->add_error(
				$field_id,
				esc_html__( 'Please verify your email address before submitting the form.', 'otp-email-verify-for-elementor' )
			);
		}
	}

	// ── Editor preview ────────────────────────────────────────────────
	public function __construct() {
		parent::__construct();
		add_action( 'elementor/preview/init', [ $this, 'editor_preview_footer' ] );
	}

	public function editor_preview_footer(): void {
		add_action( 'wp_footer', [ $this, 'content_template_script' ] );
	}

	public function content_template_script(): void {
		?>
		<script>
		jQuery( document ).ready( function() {
			if ( typeof elementor === 'undefined' ) return;
			elementor.hooks.addFilter(
				'elementor_pro/forms/content_template/field/<?php echo esc_js( $this->get_type() ); ?>',
				function ( inputField, item ) {
					return '<div class="rh-oevfe-wrapper rh-oevfe-editor-preview" style="padding:10px;border:1px dashed #aaa;border-radius:6px;">'
					     + '<input type="email" class="elementor-field-textual" placeholder="Email address" style="width:100%;margin-bottom:8px;">'
					     + '<button type="button" class="rh-oevfe-btn rh-oevfe-btn-primary" style="margin-bottom:0;">'
					     + ( item.oevfe_get_otp_label || 'Get OTP' )
					     + '</button>'
					     + '<p style="font-size:11px;color:#888;margin-top:6px;">OTP verification field — interacts on front end only</p>'
					     + '</div>';
				},
				10, 3
			);
		} );
		</script>
		<?php
	}
}
