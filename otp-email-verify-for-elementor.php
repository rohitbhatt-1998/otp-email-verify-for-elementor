<?php
/**
 * Plugin Name:       OTP Email Verify for Elementor
 * Plugin URI:        https://github.com/rohitbhatt-1998/otp-email-verify-for-elementor
 * Description:       Adds a native "OTP Email Verification" field type to the Elementor Pro Form widget. Drag it into your form — no extra widgets needed.
 * Version:           1.0.0
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Author:            Rohit Bhatt
 * Author URI:        https://rohitbhatt.online
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       otp-email-verify-for-elementor
 * Domain Path:       /languages
 *
 * Requires Plugins:       elementor
 * Elementor tested up to: 3.25.0
 * Elementor Pro tested up to: 3.25.0
 */

defined( 'ABSPATH' ) || exit;

// ── Debug mode — set true to write detailed logs to WP debug.log ─────────────
// Requires WP_DEBUG and WP_DEBUG_LOG to be enabled in wp-config.php.
// Set to false (or remove) before going to production.
if ( ! defined( 'OEVFE_DEBUG' ) ) {
	define( 'OEVFE_DEBUG', true );
}

define( 'OEVFE_VERSION',     '4.0.0' );
define( 'OEVFE_PLUGIN_DIR',  plugin_dir_path( __FILE__ ) );
define( 'OEVFE_PLUGIN_URL',  plugin_dir_url( __FILE__ ) );
define( 'OEVFE_PLUGIN_FILE', __FILE__ );
define( 'OEVFE_TEXT_DOMAIN', 'otp-email-verify-for-elementor' );

// ── Activation / Deactivation ─────────────────────────────────────────────────
register_activation_hook( __FILE__, 'oevfe_activate' );
function oevfe_activate(): void {
	oevfe_create_table();
	oevfe_set_defaults();
	if ( ! wp_next_scheduled( 'oevfe_cleanup_expired_otps' ) ) {
		wp_schedule_event( time(), 'hourly', 'oevfe_cleanup_expired_otps' );
	}
}

register_deactivation_hook( __FILE__, 'oevfe_deactivate' );
function oevfe_deactivate(): void {
	wp_clear_scheduled_hook( 'oevfe_cleanup_expired_otps' );
}

function oevfe_create_table(): void {
	global $wpdb;
	$table   = $wpdb->prefix . 'oevfe_otp_codes';
	$charset = $wpdb->get_charset_collate();
	$sql     = "CREATE TABLE IF NOT EXISTS {$table} (
		id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
		email      VARCHAR(191)    NOT NULL,
		otp_hash   VARCHAR(255)    NOT NULL,
		expires_at DATETIME        NOT NULL,
		attempts   TINYINT         NOT NULL DEFAULT 0,
		verified   TINYINT(1)      NOT NULL DEFAULT 0,
		created_at DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
		PRIMARY KEY (id),
		KEY email   (email),
		KEY expires (expires_at)
	) {$charset};";
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	dbDelta( $sql );
	update_option( 'oevfe_db_version', OEVFE_VERSION );
}

function oevfe_set_defaults(): void {
	add_option( 'oevfe_otp_expiry',   300 );
	add_option( 'oevfe_otp_length',     6 );
	add_option( 'oevfe_max_attempts',   3 );
	add_option( 'oevfe_email_subject', 'Your verification code' );
	add_option( 'oevfe_email_body',    "Hello,\n\nYour OTP verification code is: {{OTP}}\n\nValid for {{EXPIRY}} minutes.\n\nIf you didn't request this, please ignore this email.\n\n— {{SITE_NAME}}" );
}

// Translations are loaded automatically by WordPress (no need for load_plugin_textdomain since WP 4.6).

// ── DB upgrade safety net ─────────────────────────────────────────────────────
// Runs on every request to catch cases where the activation hook was missed
// (e.g. plugin files replaced via FTP / zip without deactivate → reactivate).
add_action( 'plugins_loaded', 'oevfe_maybe_upgrade_db' );
function oevfe_maybe_upgrade_db(): void {
	if ( get_option( 'oevfe_db_version' ) !== OEVFE_VERSION ) {
		oevfe_create_table();
		oevfe_set_defaults();
	}
}

// ── AJAX (must always be registered, independent of Elementor) ────────────────
add_action( 'wp_ajax_nopriv_oevfe_send_otp',   'oevfe_ajax_send_otp'   );
add_action( 'wp_ajax_oevfe_send_otp',           'oevfe_ajax_send_otp'   );
add_action( 'wp_ajax_nopriv_oevfe_verify_otp',  'oevfe_ajax_verify_otp' );
add_action( 'wp_ajax_oevfe_verify_otp',          'oevfe_ajax_verify_otp' );
add_action( 'oevfe_cleanup_expired_otps',        'oevfe_cleanup'         );

// ── Register the custom form field with Elementor Pro ─────────────────────────
add_action( 'elementor_pro/forms/fields/register', 'oevfe_register_form_field' );
function oevfe_register_form_field( $form_fields_registrar ): void {
	require_once OEVFE_PLUGIN_DIR . 'form-fields/field-otp.php';
	$form_fields_registrar->register( new OEVFE_OTP_Email_Field() );
}

// ── Front-end assets ──────────────────────────────────────────────────────────
add_action( 'wp_enqueue_scripts', 'oevfe_enqueue_assets' );
function oevfe_enqueue_assets(): void {
	wp_enqueue_style(
		'oevfe-styles',
		OEVFE_PLUGIN_URL . 'assets/css/otp-form.css',
		[],
		OEVFE_VERSION
	);

	wp_enqueue_script(
		'oevfe-script',
		OEVFE_PLUGIN_URL . 'assets/js/otp-form.js',
		[ 'jquery' ],
		OEVFE_VERSION,
		true
	);

	wp_localize_script( 'oevfe-script', 'oevfeConfig', [
		'ajaxUrl'   => admin_url( 'admin-ajax.php' ),
		'nonce'     => wp_create_nonce( 'oevfe_nonce' ),
		'otpExpiry' => (int) get_option( 'oevfe_otp_expiry', 300 ),
		'otpLength' => (int) get_option( 'oevfe_otp_length', 6 ),
		'strings'   => [
			'sending'      => __( 'Sending…',                                                        'otp-email-verify-for-elementor' ),
			'resend'       => __( 'Resend OTP',                                                      'otp-email-verify-for-elementor' ),
			'getOtp'       => __( 'Get OTP',                                                         'otp-email-verify-for-elementor' ),
			'verifyOtp'    => __( 'Verify OTP',                                                      'otp-email-verify-for-elementor' ),
			'verifying'    => __( 'Verifying…',                                                      'otp-email-verify-for-elementor' ),
			'networkError' => __( 'Network error. Please try again.',                                'otp-email-verify-for-elementor' ),
			'enterEmail'   => __( 'Please enter a valid email address first.',                       'otp-email-verify-for-elementor' ),
			'enterOtp'     => __( 'Please enter the OTP.',                                           'otp-email-verify-for-elementor' ),
			'timerLabel'   => __( 'Expires in',                                                      'otp-email-verify-for-elementor' ),
			'timerExpired' => __( 'OTP expired. Request a new one.',                                 'otp-email-verify-for-elementor' ),
			'verifyFirst'  => __( 'Please verify your email address before proceeding.',             'otp-email-verify-for-elementor' ),
		],
	] );
}

// ── Deep debug: catch exactly where Elementor form submission fails ──────────
if ( defined( 'OEVFE_DEBUG' ) && OEVFE_DEBUG ) {

	// Hook into every Elementor form action to trace the pipeline
	add_action( 'elementor_pro/forms/validation', function( $record, $ajax_handler ) {
		$errors = $ajax_handler->errors ?? [];
		error_log( '[OEVFE] forms/validation fired — errors=' . wp_json_encode( $errors ) );
	}, 999, 2 );

	add_action( 'elementor_pro/forms/validation_error', function( $record, $ajax_handler ) {
		error_log( '[OEVFE] forms/validation_ERROR fired — errors=' . wp_json_encode( $ajax_handler->errors ?? [] ) );
	}, 999, 2 );

	add_action( 'elementor_pro/forms/process', function( $record, $ajax_handler ) {
		error_log( '[OEVFE] forms/process fired (validation passed, running actions)' );
	}, 1, 2 );

	add_action( 'elementor_pro/forms/new_record', function( $record, $ajax_handler ) {
		error_log( '[OEVFE] forms/new_record fired — form submitted OK' );
	}, 1, 2 );

	// Catch PHP errors/exceptions during form submission
	add_filter( 'elementor_pro/forms/process_message', function( $message, $record, $ajax_handler ) {
		error_log( '[OEVFE] forms/process_message — message=' . wp_json_encode( $message ) . ' errors=' . wp_json_encode( $ajax_handler->errors ?? [] ) );
		return $message;
	}, 999, 3 );

	// Log the raw response being sent back to the browser
	add_filter( 'elementor_pro/forms/ajax_login/response', function( $response ) {
		error_log( '[OEVFE] ajax_login/response — ' . wp_json_encode( $response ) );
		return $response;
	}, 999 );

	// Catch any wp_send_json calls (Elementor sends its final response this way)
	add_filter( 'wp_ajax_elementor_pro_forms_send_form', function() {
		error_log( '[OEVFE] wp_ajax send_form hook fired' );
	}, 1 );

	// Intercept ALL form actions to find the failing one
	foreach ( [ 'email', 'email-2', 'redirect', 'webhook', 'mailchimp', 'drip', 'activecampaign', 'getresponse', 'convertkit', 'mailerlite', 'discord', 'slack', 'hubspot', 'sendinblue', 'brevo' ] as $action_name ) {
		add_action( 'elementor_pro/forms/actions/' . $action_name . '/before_run', function( $action, $record, $ajax_handler ) {
			error_log( '[OEVFE] action BEFORE run: ' . get_class( $action ) );
		}, 1, 3 );
		add_action( 'elementor_pro/forms/actions/' . $action_name . '/after_run', function( $action, $record, $ajax_handler ) {
			error_log( '[OEVFE] action AFTER run: ' . get_class( $action ) );
		}, 1, 3 );
	}

	// Fatal: catch shutdown errors during AJAX
	add_action( 'wp_ajax_elementor_pro_forms_send_form', function() {
		register_shutdown_function( function() {
			$error = error_get_last();
			if ( $error && in_array( $error['type'], [ E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR ], true ) ) {
				error_log( '[OEVFE] FATAL during form submit — ' . wp_json_encode( $error ) );
			}
		} );
	}, 1 );
}

// ── Admin settings page ───────────────────────────────────────────────────────
if ( is_admin() ) {
	require_once OEVFE_PLUGIN_DIR . 'includes/Admin/settings-page.php';
	add_action( 'admin_menu',  'oevfe_admin_menu'     );
	add_action( 'admin_init',  'oevfe_admin_settings' );
}

// ── AJAX: Send OTP ────────────────────────────────────────────────────────────
function oevfe_ajax_send_otp(): void {
	if ( ! check_ajax_referer( 'oevfe_nonce', 'nonce', false ) ) {
		wp_send_json_error( [ 'message' => __( 'Security check failed. Please refresh the page.', 'otp-email-verify-for-elementor' ) ], 403 );
	}

	$email = sanitize_email( wp_unslash( $_POST['email'] ?? '' ) );
	if ( ! is_email( $email ) ) {
		wp_send_json_error( [ 'message' => __( 'Please enter a valid email address.', 'otp-email-verify-for-elementor' ) ] );
	}

	// Rate-limit: max 3 requests per email per 10 minutes.
	$rate_key = 'oevfe_rate_' . md5( $email );
	$hits     = (int) get_transient( $rate_key );
	if ( $hits >= 3 ) {
		wp_send_json_error( [ 'message' => __( 'Too many OTP requests. Please wait a few minutes.', 'otp-email-verify-for-elementor' ) ] );
	}
	set_transient( $rate_key, $hits + 1, 10 * MINUTE_IN_SECONDS );

	$otp  = oevfe_create_otp( $email );
	$sent = oevfe_send_otp_email( $email, $otp );

	if ( defined( 'OEVFE_DEBUG' ) && OEVFE_DEBUG ) {
		error_log( '[OEVFE] send_otp — email=' . $email . ' sent=' . ( $sent ? 'yes' : 'NO' ) );
	}

	if ( ! $sent ) {
		wp_send_json_error( [ 'message' => __( 'Failed to send the email. Please try again.', 'otp-email-verify-for-elementor' ) ] );
	}

	wp_send_json_success( [
		'message' => sprintf(
			/* translators: %s: email address the OTP was sent to */
			__( 'A verification code has been sent to %s. Please check your inbox (and spam folder).', 'otp-email-verify-for-elementor' ),
			esc_html( $email )
		),
	] );
}

// ── AJAX: Verify OTP ──────────────────────────────────────────────────────────
function oevfe_ajax_verify_otp(): void {
	if ( ! check_ajax_referer( 'oevfe_nonce', 'nonce', false ) ) {
		wp_send_json_error( [ 'message' => __( 'Security check failed.', 'otp-email-verify-for-elementor' ) ], 403 );
	}

	$email = sanitize_email( wp_unslash( $_POST['email'] ?? '' ) );
	$otp   = sanitize_text_field( wp_unslash( $_POST['otp'] ?? '' ) );

	if ( defined( 'OEVFE_DEBUG' ) && OEVFE_DEBUG ) {
		error_log( '[OEVFE] verify_otp called — email=' . $email . ' otp_length=' . strlen( $otp ) );
	}

	if ( ! is_email( $email ) || empty( $otp ) ) {
		wp_send_json_error( [ 'message' => __( 'Missing email or OTP.', 'otp-email-verify-for-elementor' ) ] );
	}

	$result = oevfe_verify_otp( $email, $otp );

	if ( is_wp_error( $result ) ) {
		wp_send_json_error( [ 'message' => $result->get_error_message() ] );
	}

	do_action( 'oevfe_email_verified', $email );
	wp_send_json_success( [ 'message' => __( 'Email verified successfully!', 'otp-email-verify-for-elementor' ) ] );
}

// ── OTP store helpers ─────────────────────────────────────────────────────────
function oevfe_create_otp( string $email ): string {
	global $wpdb;
	$table   = $wpdb->prefix . 'oevfe_otp_codes';
	$length  = (int) get_option( 'oevfe_otp_length', 6 );
	$max     = (int) str_repeat( '9', $length );
	$otp     = str_pad( (string) random_int( 0, $max ), $length, '0', STR_PAD_LEFT );
	$expiry  = (int) get_option( 'oevfe_otp_expiry', 300 );
	$expires = gmdate( 'Y-m-d H:i:s', time() + $expiry );

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$wpdb->delete( $table, [ 'email' => $email ], [ '%s' ] );

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$wpdb->insert(
		$table,
		[
			'email'      => $email,
			'otp_hash'   => wp_hash_password( $otp ),
			'expires_at' => $expires,
			'attempts'   => 0,
			'verified'   => 0,
		],
		[ '%s', '%s', '%s', '%d', '%d' ]
	);

	return $otp;
}

/**
 * Verify a submitted OTP against the stored hash.
 *
 * @param string $email The email address.
 * @param string $otp   The plain-text OTP submitted by the user.
 * @return true|\WP_Error
 */
function oevfe_verify_otp( string $email, string $otp ) {
	global $wpdb;
	$table        = $wpdb->prefix . 'oevfe_otp_codes';
	$max_attempts = (int) get_option( 'oevfe_max_attempts', 3 );

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$row = $wpdb->get_row(
		$wpdb->prepare(
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $table is always $wpdb->prefix . literal string, safe to interpolate.
			'SELECT * FROM `' . esc_sql( $table ) . '` WHERE email = %s AND verified = 0 ORDER BY created_at DESC LIMIT 1',
			$email
		)
	);

	if ( ! $row ) {
		return new WP_Error( 'no_otp', __( 'No OTP found. Please request a new one.', 'otp-email-verify-for-elementor' ) );
	}

	if ( strtotime( $row->expires_at ) < time() ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->delete( $table, [ 'id' => $row->id ], [ '%d' ] );
		return new WP_Error( 'otp_expired', __( 'OTP has expired. Please request a new one.', 'otp-email-verify-for-elementor' ) );
	}

	if ( (int) $row->attempts >= $max_attempts ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->delete( $table, [ 'id' => $row->id ], [ '%d' ] );
		return new WP_Error( 'too_many_attempts', __( 'Too many failed attempts. Please request a new OTP.', 'otp-email-verify-for-elementor' ) );
	}

	if ( ! wp_check_password( $otp, $row->otp_hash ) ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->update(
			$table,
			[ 'attempts' => (int) $row->attempts + 1 ],
			[ 'id' => $row->id ],
			[ '%d' ],
			[ '%d' ]
		);
		$remaining = $max_attempts - ( (int) $row->attempts + 1 );
		return new WP_Error(
			'wrong_otp',
			sprintf(
				/* translators: %d: number of verification attempts remaining */
				_n(
					'Incorrect OTP. %d attempt remaining.',
					'Incorrect OTP. %d attempts remaining.',
					max( 0, $remaining ),
					'otp-email-verify-for-elementor'
				),
				max( 0, $remaining )
			)
		);
	}

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$wpdb->update( $table, [ 'verified' => 1 ], [ 'id' => $row->id ], [ '%d' ], [ '%d' ] );
	return true;
}

function oevfe_send_otp_email( string $email, string $otp ): bool {
	$expiry_min = round( (int) get_option( 'oevfe_otp_expiry', 300 ) / 60 );
	$site_name  = get_bloginfo( 'name' );
	$site_url   = home_url();
	$admin_mail = get_option( 'admin_email' );
	$subject    = get_option( 'oevfe_email_subject', 'Your verification code' );
	$body_raw   = get_option( 'oevfe_email_body', 'Your OTP is: {{OTP}}' );

	$replacements = [
		'{{OTP}}'       => esc_html( $otp ),
		'{{EXPIRY}}'    => $expiry_min,
		'{{SITE_NAME}}' => esc_html( $site_name ),
		'{{EMAIL}}'     => esc_html( $email ),
	];

	// ── HTML body ─────────────────────────────────────────────────────────────
	$body_html = str_replace(
		array_keys( $replacements ),
		array_values( array_map(
			function( $v, $k ) { return $k === '{{OTP}}' ? '<strong style="font-size:1.4em;letter-spacing:3px;">' . $v . '</strong>' : $v; },
			$replacements,
			array_keys( $replacements )
		) ),
		$body_raw
	);
	if ( wp_strip_all_tags( $body_raw ) === $body_raw ) {
		$body_html = nl2br( $body_html );
	}

	// Wrap in a minimal, spam-filter-friendly HTML shell.
	$html_message = '<!DOCTYPE html>
<html lang="en">
<head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"></head>
<body style="margin:0;padding:0;background:#f4f4f4;font-family:Arial,sans-serif;">
<table width="100%" cellpadding="0" cellspacing="0" style="background:#f4f4f4;padding:30px 0;">
<tr><td align="center">
<table width="600" cellpadding="0" cellspacing="0" style="background:#ffffff;border-radius:6px;padding:40px;max-width:600px;">
<tr><td style="font-size:15px;line-height:1.6;color:#333333;">
' . $body_html . '
</td></tr>
<tr><td style="padding-top:30px;border-top:1px solid #eeeeee;font-size:12px;color:#999999;text-align:center;">
This email was sent by <a href="' . esc_url( $site_url ) . '" style="color:#999999;">' . esc_html( $site_name ) . '</a>.<br>
If you did not request this, please ignore this email.
</td></tr>
</table>
</td></tr>
</table>
</body></html>';

	// ── Plain-text fallback (reduces spam score significantly) ────────────────
	$plain_body = str_replace(
		array_keys( $replacements ),
		array_values( $replacements ),
		$body_raw
	);
	$plain_body .= "\n\n-- \n" . $site_name . "\n" . $site_url;

	// ── Headers ───────────────────────────────────────────────────────────────
	// Use a noreply@ address at the site domain so SPF/DKIM align properly.
	$site_domain   = wp_parse_url( $site_url, PHP_URL_HOST );
	$from_address  = 'noreply@' . $site_domain;
	$from_name     = $site_name;

	$headers = [
		'From: '         . $from_name . ' <' . $from_address . '>',
		'Reply-To: '     . $from_name . ' <' . $admin_mail . '>',
		'MIME-Version: 1.0',
		'Content-Type: multipart/alternative; boundary="oevfe_boundary"',
		'X-Mailer: WordPress/' . get_bloginfo( 'version' ),
		'X-Priority: 1',                 // mark as high-priority / important
		'Importance: High',
		'X-MSMail-Priority: High',
		'Precedence: transactional',     // tells Gmail/Outlook: not bulk mail
	];

	// ── Build multipart body (plain + HTML) ───────────────────────────────────
	$multipart_body  = "--oevfe_boundary\r\n";
	$multipart_body .= "Content-Type: text/plain; charset=UTF-8\r\n";
	$multipart_body .= "Content-Transfer-Encoding: quoted-printable\r\n\r\n";
	$multipart_body .= quoted_printable_encode( $plain_body ) . "\r\n\r\n";
	$multipart_body .= "--oevfe_boundary\r\n";
	$multipart_body .= "Content-Type: text/html; charset=UTF-8\r\n";
	$multipart_body .= "Content-Transfer-Encoding: quoted-printable\r\n\r\n";
	$multipart_body .= quoted_printable_encode( $html_message ) . "\r\n\r\n";
	$multipart_body .= "--oevfe_boundary--";

	$result = wp_mail( $email, $subject, $multipart_body, $headers );

	if ( defined( 'OEVFE_DEBUG' ) && OEVFE_DEBUG ) {
		global $phpmailer;
		$mail_error = '';
		if ( isset( $phpmailer ) && ! empty( $phpmailer->ErrorInfo ) ) {
			$mail_error = $phpmailer->ErrorInfo;
		}
		error_log( '[OEVFE] wp_mail — to=' . $email . ' result=' . ( $result ? 'OK' : 'FAILED' ) . ( $mail_error ? ' error=' . $mail_error : '' ) );
	}

	return $result;
}

function oevfe_cleanup(): void {
	global $wpdb;
	$table = $wpdb->prefix . 'oevfe_otp_codes';
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $table is always $wpdb->prefix . literal string.
	$wpdb->query( 'DELETE FROM `' . esc_sql( $table ) . '` WHERE expires_at < UTC_TIMESTAMP() OR verified = 1' );
}
