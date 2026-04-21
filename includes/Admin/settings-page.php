<?php
defined( 'ABSPATH' ) || exit;

function oevfe_admin_menu(): void {
	add_options_page(
		__( 'OTP Verification Settings', 'otp-email-verify-for-elementor' ),
		__( 'OTP Verification', 'otp-email-verify-for-elementor' ),
		'manage_options',
		'oevfe-settings',
		'oevfe_admin_page_render'
	);
}

function oevfe_admin_settings(): void {
	// OTP section.
	add_settings_section( 'oevfe_otp', __( 'OTP Settings', 'otp-email-verify-for-elementor' ), null, 'oevfe-settings' );

	foreach ( [
		'oevfe_otp_expiry'   => [ __( 'OTP Expiry (seconds)', 'otp-email-verify-for-elementor' ), 300,  60, 3600 ],
		'oevfe_otp_length'   => [ __( 'OTP Code Length',      'otp-email-verify-for-elementor' ),   6,   4,    8 ],
		'oevfe_max_attempts' => [ __( 'Max Wrong Attempts',   'otp-email-verify-for-elementor' ),   3,   1,   10 ],
	] as $key => [ $label, $default, $min, $max ] ) {
		register_setting( 'oevfe_options', $key, [ 'sanitize_callback' => 'absint' ] );
		add_settings_field(
			$key,
			$label,
			static function () use ( $key, $default, $min, $max ) {
				printf(
					'<input type="number" name="%s" value="%s" class="small-text" min="%d" max="%d">',
					esc_attr( $key ),
					esc_attr( (string) get_option( $key, $default ) ),
					absint( $min ),
					absint( $max )
				);
			},
			'oevfe-settings',
			'oevfe_otp'
		);
	}

	// Email section.
	add_settings_section(
		'oevfe_email',
		__( 'Email Template', 'otp-email-verify-for-elementor' ),
		static function () {
			echo '<p class="description">'
				. esc_html__( 'Placeholders: {{OTP}}, {{EXPIRY}}, {{SITE_NAME}}, {{EMAIL}}', 'otp-email-verify-for-elementor' )
				. '</p>';
		},
		'oevfe-settings'
	);

	register_setting( 'oevfe_options', 'oevfe_email_subject', [ 'sanitize_callback' => 'sanitize_text_field' ] );
	add_settings_field(
		'oevfe_email_subject',
		__( 'Email Subject', 'otp-email-verify-for-elementor' ),
		static function () {
			printf(
				'<input type="text" name="oevfe_email_subject" value="%s" class="regular-text">',
				esc_attr( (string) get_option( 'oevfe_email_subject', 'Your verification code' ) )
			);
		},
		'oevfe-settings',
		'oevfe_email'
	);

	register_setting( 'oevfe_options', 'oevfe_email_body', [ 'sanitize_callback' => 'wp_kses_post' ] );
	add_settings_field(
		'oevfe_email_body',
		__( 'Email Body', 'otp-email-verify-for-elementor' ),
		static function () {
			printf(
				'<textarea name="oevfe_email_body" rows="7" class="large-text">%s</textarea>',
				esc_textarea( (string) get_option( 'oevfe_email_body', '' ) )
			);
		},
		'oevfe-settings',
		'oevfe_email'
	);
}

function oevfe_admin_page_render(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	?>
	<div class="wrap">
		<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>

		<div class="notice notice-info" style="padding:12px 16px;">
			<strong><?php esc_html_e( 'How to use:', 'otp-email-verify-for-elementor' ); ?></strong>
			<?php esc_html_e( 'Edit any Elementor form → click the form widget → in the left panel under Form Fields click Add Item → set Field Type to "OTP Email Verify".', 'otp-email-verify-for-elementor' ); ?>
		</div>

		<?php if ( ! defined( 'ELEMENTOR_PRO_VERSION' ) ) : ?>
		<div class="notice notice-warning" style="padding:12px 16px;">
			<?php esc_html_e( 'Elementor Pro is not active. The OTP field will not appear in forms until Elementor Pro is installed and activated.', 'otp-email-verify-for-elementor' ); ?>
		</div>
		<?php endif; ?>

		<form method="post" action="options.php">
			<?php
			settings_fields( 'oevfe_options' );
			do_settings_sections( 'oevfe-settings' );
			submit_button();
			?>
		</form>
	</div>
	<?php
}
