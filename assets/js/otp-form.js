/**
 * OTP Email Verify for Elementor — Front-end JS v4.0.0
 * Author: Rohit Bhatt
 *
 * BLOCK STRATEGY (layered, most reliable first):
 * 1. window capture listener  — fires before document, before Elementor
 * 2. CSS pointer-events overlay — physical click shield on Next button
 * 3. Elementor submit filter   — last safety net
 */
( function ( $ ) {
	'use strict';

	if ( typeof oevfeConfig === 'undefined' ) return;

	var ajaxUrl   = oevfeConfig.ajaxUrl;
	var nonce     = oevfeConfig.nonce;
	var otpExpiry = oevfeConfig.otpExpiry;
	var otpLength = oevfeConfig.otpLength;
	var strings   = oevfeConfig.strings;

	// ── LAYER 0: window-level KEYDOWN capture ───────────────────────────────
	// Must be on window in CAPTURE phase so it fires before Elementor's own
	// keydown handlers that live on the form/document and advance the step.
	window.addEventListener( 'keydown', function ( e ) {
		if ( e.key !== 'Enter' ) return;

		var target = e.target;

		// If cursor is in the email input → fire Get OTP, never advance.
		if ( target.classList && target.classList.contains( 'rh-oevfe-email-input' ) ) {
			e.preventDefault();
			e.stopPropagation();
			e.stopImmediatePropagation();
			var wrap = target.closest( '.rh-oevfe-wrapper' );
			if ( wrap ) {
				var flag = wrap.querySelector( '.rh-oevfe-verified-flag' );
				if ( ! flag || flag.value !== '1' ) {
					wrap.querySelector( '.rh-oevfe-get-otp-btn' ).click();
				}
			}
			return;
		}

		// For any other input inside an Elementor form step, block Enter
		// if the step contains an unverified OTP widget.
		var step =
			target.closest( '.elementor-form-step' ) ||
			target.closest( '.e-form__step' );
		if ( ! step ) return;

		var wrappers = step.querySelectorAll( '.rh-oevfe-wrapper' );
		if ( ! wrappers.length ) return;

		var unverified = false;
		wrappers.forEach( function ( w ) {
			var f = w.querySelector( '.rh-oevfe-verified-flag' );
			if ( ! f || f.value !== '1' ) unverified = true;
		} );

		if ( unverified ) {
			e.preventDefault();
			e.stopPropagation();
			e.stopImmediatePropagation();
		}
	}, true ); // true = CAPTURE phase — runs before Elementor

	// ── LAYER 1: window-level capture interceptor ─────────────────────────────
	// Fires before ANY other handler — Elementor's jQuery listeners run later.
	window.addEventListener( 'click', function ( e ) {
		var target = e.target;

		// Walk up max 5 levels to find a Next button.
		for ( var i = 0; i < 5; i++ ) {
			if ( ! target || target === document.body ) break;

			if (
				target.classList &&
				(
					target.classList.contains( 'e-form__buttons__wrapper__button-next' ) ||
					target.classList.contains( 'elementor-next-button' )
				)
			) {
				var container =
					target.closest( '.elementor-form-step' ) ||
					target.closest( '.e-form__step' ) ||
					target.closest( '.elementor-form' );

				if ( ! container ) break;

				var wrappers = container.querySelectorAll( '.rh-oevfe-wrapper' );
				if ( ! wrappers.length ) break; // no OTP field in this step

				var blocked = false;
				wrappers.forEach( function ( wrapper ) {
					var flag = wrapper.querySelector( '.rh-oevfe-verified-flag' );
					if ( ! flag || flag.value !== '1' ) {
						blocked = true;
						var status = wrapper.querySelector( '.rh-oevfe-status' );
						if ( status ) {
							status.textContent = strings.verifyFirst;
							status.className   = 'rh-oevfe-status rh-oevfe-error';
						}
					}
				} );

				if ( blocked ) {
					e.preventDefault();
					e.stopPropagation();
					e.stopImmediatePropagation();
					return false;
				}
				break;
			}
			target = target.parentElement;
		}
	}, true ); // true = CAPTURE phase

	// ── LAYER 2: transparent overlay over the Next button ────────────────────

	function getNextBtnEl( wrapperEl ) {
		var container =
			wrapperEl.closest( '.elementor-form-step' ) ||
			wrapperEl.closest( '.e-form__step' ) ||
			wrapperEl.closest( '.elementor-form' );
		if ( ! container ) return null;
		return container.querySelector(
			'.e-form__buttons__wrapper__button-next, .elementor-next-button'
		);
	}

	function buildOverlay( wrapperEl ) {
		if ( wrapperEl._oevfeOverlay ) return;

		var btnEl = getNextBtnEl( wrapperEl );
		if ( ! btnEl ) return;

		var parent         = btnEl.parentElement;
		parent.style.position = 'relative';

		var overlay          = document.createElement( 'div' );
		overlay.className    = 'rh-oevfe-btn-overlay';
		overlay.style.cssText = 'position:absolute;inset:0;z-index:9999;cursor:not-allowed;background:transparent;';

		overlay.addEventListener( 'click', function ( e ) {
			e.preventDefault();
			e.stopImmediatePropagation();
			var container =
				wrapperEl.closest( '.elementor-form-step' ) ||
				wrapperEl.closest( '.e-form__step' ) ||
				wrapperEl.closest( '.elementor-form' );
			if ( container ) {
				container.querySelectorAll( '.rh-oevfe-wrapper' ).forEach( function ( w ) {
					var flag = w.querySelector( '.rh-oevfe-verified-flag' );
					if ( ! flag || flag.value !== '1' ) {
						var status = w.querySelector( '.rh-oevfe-status' );
						if ( status ) {
							status.textContent = strings.verifyFirst;
							status.className   = 'rh-oevfe-status rh-oevfe-error';
						}
					}
				} );
			}
		}, true );

		parent.appendChild( overlay );
		wrapperEl._oevfeOverlay  = overlay;
		btnEl.style.opacity = '0.55';
		btnEl.style.cursor  = 'not-allowed';
	}

	function removeOverlay( wrapperEl ) {
		if ( wrapperEl._oevfeOverlay ) {
			wrapperEl._oevfeOverlay.remove();
			delete wrapperEl._oevfeOverlay;
		}
		var btnEl = getNextBtnEl( wrapperEl );
		if ( btnEl ) {
			btnEl.style.opacity = '';
			btnEl.style.cursor  = '';
		}
	}

	function applyOverlays() {
		document.querySelectorAll( '.rh-oevfe-wrapper' ).forEach( function ( wrapper ) {
			var flag     = wrapper.querySelector( '.rh-oevfe-verified-flag' );
			var verified = flag && flag.value === '1';
			if ( ! verified ) {
				buildOverlay( wrapper );
			} else {
				removeOverlay( wrapper );
			}
		} );
	}

	// ── LAYER 3: Elementor submit hook ────────────────────────────────────────
	$( document ).on( 'elementor_pro/forms/submit', function ( e, form ) {
		var blocked = false;
		$( form ).find( '.rh-oevfe-wrapper' ).each( function () {
			if ( $( this ).find( '.rh-oevfe-verified-flag' ).val() !== '1' ) {
				blocked = true;
				setStatus( $( this ), strings.verifyFirst, 'error' );
			}
		} );
		if ( blocked ) e.preventDefault();
	} );

	// ── Init & MutationObserver ───────────────────────────────────────────────

	$( function () { applyOverlays(); } );
	$( window ).on( 'load', applyOverlays );

	var observer = new MutationObserver( function ( mutations ) {
		var relevant = mutations.some( function ( m ) {
			return Array.from( m.addedNodes ).some( function ( n ) {
				return n.nodeType === 1 && (
					( n.matches && n.matches(
						'.rh-oevfe-wrapper, .elementor-next-button, .e-form__buttons__wrapper__button-next, .elementor-form-step, .e-form__step'
					) ) ||
					( n.querySelector && n.querySelector(
						'.rh-oevfe-wrapper, .elementor-next-button, .e-form__buttons__wrapper__button-next'
					) )
				);
			} );
		} );
		if ( relevant ) { setTimeout( applyOverlays, 50 ); }
	} );

	if ( document.body ) {
		observer.observe( document.body, { childList: true, subtree: true } );
	} else {
		document.addEventListener( 'DOMContentLoaded', function () {
			observer.observe( document.body, { childList: true, subtree: true } );
		} );
	}

	// ── Shared helpers ────────────────────────────────────────────────────────

	function getEmail( $wrap ) {
		var source = $wrap.data( 'email-source' );
		var fid    = $wrap.data( 'email-field' );
		if ( source === 'other' && fid ) {
			return $( '[name="form_fields[' + fid + ']"]' ).first().val()?.trim() ?? '';
		}
		return $wrap.find( '.rh-oevfe-email-input' ).val()?.trim() ?? '';
	}

	function setStatus( $wrap, msg, type ) {
		$wrap.find( '.rh-oevfe-status' )
			.text( msg )
			.removeClass( 'rh-oevfe-success rh-oevfe-error' )
			.addClass( msg ? ( type === 'error' ? 'rh-oevfe-error' : 'rh-oevfe-success' ) : '' );
	}

	function btnLoad( $btn, on, label ) {
		if ( on ) {
			$btn.data( 'orig', $btn.html() ).prop( 'disabled', true )
				.html( '<span class="rh-oevfe-spinner"></span> ' + label );
		} else {
			$btn.prop( 'disabled', false ).html( $btn.data( 'orig' ) || label );
		}
	}

	// ── Timer ─────────────────────────────────────────────────────────────────

	function startTimer( $wrap, secs ) {
		clearInterval( $wrap.data( 'oevfe-timer' ) );
		var $t  = $wrap.find( '.rh-oevfe-timer' );
		var rem = secs;

		function tick() {
			rem--;
			if ( rem > 0 ) {
				var m = Math.floor( rem / 60 );
				var s = String( rem % 60 ).padStart( 2, '0' );
				$t.text( strings.timerLabel + ' ' + ( m > 0 ? m + ':' + s : rem + 's' ) )
				  .toggleClass( 'rh-oevfe-timer-warn', rem <= 60 )
				  .removeClass( 'rh-oevfe-timer-end' );
			} else {
				clearInterval( $wrap.data( 'oevfe-timer' ) );
				$t.text( strings.timerExpired )
				  .addClass( 'rh-oevfe-timer-end' )
				  .removeClass( 'rh-oevfe-timer-warn' );
				setStatus( $wrap, strings.timerExpired, 'error' );
				$wrap.find( '.rh-oevfe-otp-panel' ).slideUp( 200 );
				$wrap.find( '.rh-oevfe-verified-flag' ).val( '0' );
				applyOverlays(); // re-lock
			}
		}

		tick();
		$wrap.data( 'oevfe-timer', setInterval( tick, 1000 ) );
	}

	// ── Get OTP ───────────────────────────────────────────────────────────────

	$( document ).on( 'click', '.rh-oevfe-get-otp-btn', function () {
		var $btn  = $( this );
		var $wrap = $btn.closest( '.rh-oevfe-wrapper' );
		var email = getEmail( $wrap );

		if ( ! email || ! /\S+@\S+\.\S+/.test( email ) ) {
			setStatus( $wrap, strings.enterEmail, 'error' );
			return;
		}

		setStatus( $wrap, '', '' );
		btnLoad( $btn, true, strings.sending );

		$.post( ajaxUrl, { action: 'oevfe_send_otp', nonce: nonce, email: email } )
			.done( function ( res ) {
				btnLoad( $btn, false, strings.resend );
				if ( res.success ) {
					setStatus( $wrap, res.data.message, 'success' );
					$wrap.find( '.rh-oevfe-otp-panel' ).slideDown( 250, function () {
						$wrap.find( '.rh-oevfe-otp-input' ).val( '' ).focus();
					} );
					startTimer( $wrap, parseInt( otpExpiry, 10 ) || 300 );
				} else {
					setStatus( $wrap, res.data.message, 'error' );
				}
			} )
			.fail( function () {
				btnLoad( $btn, false, strings.getOtp );
				setStatus( $wrap, strings.networkError, 'error' );
			} );
	} );

	// ── Verify OTP ────────────────────────────────────────────────────────────

	$( document ).on( 'click', '.rh-oevfe-verify-btn', function () {
		var $btn  = $( this );
		var $wrap = $btn.closest( '.rh-oevfe-wrapper' );
		var email = getEmail( $wrap );
		var otp   = $wrap.find( '.rh-oevfe-otp-input' ).val().trim();

		if ( ! otp ) {
			setStatus( $wrap, strings.enterOtp, 'error' );
			return;
		}

		setStatus( $wrap, '', '' );
		btnLoad( $btn, true, strings.verifying );

		$.post( ajaxUrl, { action: 'oevfe_verify_otp', nonce: nonce, email: email, otp: otp } )
			.done( function ( res ) {
				btnLoad( $btn, false, strings.verifyOtp );
				if ( res.success ) {
					clearInterval( $wrap.data( 'oevfe-timer' ) );
					$wrap.find( '.rh-oevfe-timer' ).text( '' );
					$wrap.find( '.rh-oevfe-verified-flag' ).val( '1' );

					// Populate the main form_fields[fieldId] input with the verified
					// email so Elementor's own required-field check sees a non-empty
					// value and does not block submission with "This field is required."
					var fieldId = $wrap.data( 'field-id' );
					var $mainInput = $wrap.closest( 'form' ).find( '[name="form_fields[' + fieldId + ']"]' );
					if ( ! $mainInput.length ) {
						// No existing hidden input — create one and append to form.
						$mainInput = $( '<input>', {
							type  : 'hidden',
							name  : 'form_fields[' + fieldId + ']',
							value : email
						} );
						$wrap.append( $mainInput );
					} else {
						$mainInput.val( email );
					}
					$wrap.find( '.rh-oevfe-otp-panel' ).slideUp( 200 );
					$wrap.find( '.rh-oevfe-get-otp-btn' ).hide();
					$wrap.find( '.rh-oevfe-verified-badge' ).fadeIn( 300 );
					setStatus( $wrap, res.data.message, 'success' );

					// Remove overlay — Next button is now unlocked.
					removeOverlay( $wrap[ 0 ] );

					// Auto-advance to next step.
					setTimeout( function () {
						var container =
							$wrap[ 0 ].closest( '.elementor-form-step' ) ||
							$wrap[ 0 ].closest( '.e-form__step' ) ||
							$wrap[ 0 ].closest( '.elementor-form' );
						var $next = $( container ).find(
							'.e-form__buttons__wrapper__button-next, .elementor-next-button'
						).filter( ':visible' ).first();

						if ( $next.length ) {
							$next[ 0 ].click();
						} else {
							$( document ).trigger( 'oevfe:verified', { email: email } );
						}
					}, 700 );
				} else {
					setStatus( $wrap, res.data.message, 'error' );
					$wrap.find( '.rh-oevfe-otp-input' ).addClass( 'rh-oevfe-shake' );
					setTimeout( function () {
						$wrap.find( '.rh-oevfe-otp-input' ).removeClass( 'rh-oevfe-shake' );
					}, 450 );
				}
			} )
			.fail( function () {
				btnLoad( $btn, false, strings.verifyOtp );
				setStatus( $wrap, strings.networkError, 'error' );
			} );
	} );

	// ── Enter key in OTP input ─────────────────────────────────────────────────

	$( document ).on( 'keydown', '.rh-oevfe-otp-input', function ( e ) {
		if ( e.key === 'Enter' ) {
			e.preventDefault();
			$( this ).closest( '.rh-oevfe-wrapper' ).find( '.rh-oevfe-verify-btn' ).trigger( 'click' );
		}
	} );


	// ── Auto-verify when all digits typed ────────────────────────────────────

	$( document ).on( 'input', '.rh-oevfe-otp-input', function () {
		var $i = $( this );
		$i.val( $i.val().replace( /\D/g, '' ) );
		if ( $i.val().length === ( parseInt( otpLength, 10 ) || 6 ) ) {
			$i.closest( '.rh-oevfe-wrapper' ).find( '.rh-oevfe-verify-btn' ).trigger( 'click' );
		}
	} );

}( jQuery ) );
