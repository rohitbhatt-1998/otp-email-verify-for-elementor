=== OTP Email Verify for Elementor ===
Contributors:      rohitbhatt1998
Tags:              elementor, otp, email verification, form, two-factor
Requires at least: 5.8
Tested up to:      6.9
Requires PHP:      7.4
Stable tag:        4.0.0
License:           GPLv2 or later
License URI:       https://www.gnu.org/licenses/gpl-2.0.html

Adds a native OTP Email Verification field to Elementor Pro forms. Verify users by email OTP before they can submit or advance to the next step.

== Description ==

**OTP Email Verify for Elementor** adds a drag-and-drop "OTP Email Verify" field type directly inside the Elementor Pro Form widget — no extra widgets or third-party services needed.

When this field is present on a multi-step form, the **Next** button is locked until the visitor successfully verifies their email address with a one-time password sent to their inbox.

= Key Features =

* Native Elementor Pro form field — works inside any Elementor form
* Multi-step form support — Next button is blocked until OTP is verified
* Works for both logged-in and logged-out users
* OTP sent via WordPress's built-in `wp_mail()` — no external API required
* Configurable OTP length (4–8 digits), expiry time, and max wrong attempts
* Rate limiting — prevents OTP spam (max 3 requests per email per 10 minutes)
* OTP codes are hashed in the database using `wp_hash_password()`
* Server-side validation on form submission as a hard safety net
* Customisable email subject and body with placeholders: `{{OTP}}`, `{{EXPIRY}}`, `{{SITE_NAME}}`, `{{EMAIL}}`
* Auto-advances to the next form step after successful verification
* Countdown timer with warnings when OTP is about to expire
* Auto-verifies when all OTP digits are typed

= How to Use =

1. Install and activate the plugin.
2. Open any page with an Elementor Pro form in the editor.
3. Click the **Form** widget → under **Form Fields** → click **Add Item**.
4. Set **Field Type** to **OTP Email Verify**.
5. Configure label, email source, and button labels in the panel.
6. Save and publish.

= Requirements =

* WordPress 5.8 or later
* Elementor (free) — latest version recommended
* Elementor Pro — required for the Form widget

== Installation ==

1. Upload the `otp-email-verify-for-elementor` folder to `/wp-content/plugins/`.
2. Activate the plugin through the **Plugins** menu in WordPress.
3. Go to **Settings → OTP Verification** to configure OTP length, expiry, and email template.

== Frequently Asked Questions ==

= Does this work without Elementor Pro? =

No. The Elementor Pro Form widget is required. The free version of Elementor does not include the Form widget.

= Can I use an email field from another step? =

Yes. Set **Email Source** to "Use another Email field in this form" and enter the Field ID of your email field (found in the Advanced tab of that field).

= Where are OTP codes stored? =

OTP codes are stored as bcrypt hashes in a custom database table (`wp_oevfe_otp_codes`). Plain-text OTPs are never stored.

= Can I change the OTP email content? =

Yes. Go to **Settings → OTP Verification → Email Template**. Use the placeholders `{{OTP}}`, `{{EXPIRY}}`, `{{SITE_NAME}}`, and `{{EMAIL}}` in the body.

= Does this work for logged-out users? =

Yes. The OTP block works for both logged-in and logged-out visitors.

= What happens if the OTP expires before the user enters it? =

The countdown timer shows the remaining time. When it reaches zero the OTP panel closes, the Next button is re-locked, and the user must request a new OTP.

== Screenshots ==

1. OTP Email Verify field in the Elementor form editor panel
2. Front-end: email input and Get OTP button
3. Front-end: OTP input with countdown timer
4. Front-end: verified badge after successful verification
5. Admin settings page

== Changelog ==

= 4.0.0 =
* Initial public release.
* Multi-layer Next button block (window capture + overlay shield).
* Works for logged-out users.
* All WordPress coding standards applied.
* CSS prefix changed to `rh-oevfe-` for namespace safety.

== Upgrade Notice ==

= 4.0.0 =
Initial release.
