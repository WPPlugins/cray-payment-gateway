( function () {
	'use strict';

	document.addEventListener( 'DOMContentLoaded', function () {
		var config = window.crayPgAdmin || {};

		// Enhance the read-only Webhook URL field with a Copy button.
		var webhookInput = document.querySelector( '.cray-pg-webhook-input' );
		if ( webhookInput && webhookInput.parentNode ) {
			var copyBtn = document.createElement( 'button' );
			copyBtn.type = 'button';
			copyBtn.className = 'button button-secondary cray-pg-copy-btn';
			copyBtn.textContent = config.copyLabel || 'Copy URL';
			copyBtn.style.marginLeft = '8px';

			copyBtn.addEventListener( 'click', function () {
				var value = webhookInput.value || '';
				if ( navigator.clipboard && navigator.clipboard.writeText ) {
					navigator.clipboard.writeText( value ).then( function () {
						showCopied( copyBtn, config );
					} );
				} else {
					webhookInput.focus();
					webhookInput.select();
					try {
						document.execCommand( 'copy' );
						showCopied( copyBtn, config );
					} catch ( err ) {
						// Ignore clipboard fallback errors.
					}
				}
			} );

			webhookInput.insertAdjacentElement( 'afterend', copyBtn );
		}

		// Submit Connect with Cray via a detached POST form so unsaved consent & custom URLs are honored immediately.
		var connectBtn = document.getElementById( 'cray-pg-connect-btn' );
		if ( connectBtn && config.connectUrl && config.connectNonce ) {
			connectBtn.addEventListener( 'click', function ( event ) {
				var consentBox = document.getElementById( 'woocommerce_cray_data_transmission_consent' );
				if ( consentBox && ! consentBox.checked ) {
					event.preventDefault();
					window.alert( config.consentRequired || 'Please check "Data Transmission Consent" before connecting with Cray.' );
					consentBox.focus();
					return;
				}

				event.preventDefault();

				var apiBaseInput   = document.getElementById( 'woocommerce_cray_api_base_url' );
				var dashboardInput = document.getElementById( 'woocommerce_cray_dashboard_url' );

				var form = document.createElement( 'form' );
				form.method = 'POST';
				form.action = config.connectUrl;
				form.style.display = 'none';

				var fields = {
					action: config.connectAction || 'cray_pg_connect_start',
					_wpnonce: config.connectNonce,
					cray_pg_consent: consentBox && consentBox.checked ? 'yes' : 'no',
					cray_pg_api_base_url: apiBaseInput ? apiBaseInput.value : '',
					cray_pg_dashboard_url: dashboardInput ? dashboardInput.value : '',
				};

				Object.keys( fields ).forEach( function ( key ) {
					var input = document.createElement( 'input' );
					input.type = 'hidden';
					input.name = key;
					input.value = fields[ key ];
					form.appendChild( input );
				} );

				document.body.appendChild( form );
				form.submit();
			} );
		}

		// Confirm before disconnecting Cray credentials (submitted via POST to avoid nonce exposure in URLs).
		var disconnectBtn = document.getElementById( 'cray-pg-disconnect-btn' );
		if ( disconnectBtn && config.connectUrl && config.disconnectNonce ) {
			disconnectBtn.addEventListener( 'click', function ( event ) {
				event.preventDefault();
				var message = config.disconnectPrompt || 'Disconnect this store from Cray and remove saved API credentials?';
				if ( ! window.confirm( message ) ) {
					return;
				}

				var form = document.createElement( 'form' );
				form.method = 'POST';
				form.action = config.connectUrl;
				form.style.display = 'none';

				var fields = {
					action: config.disconnectAction || 'cray_pg_disconnect',
					_wpnonce: config.disconnectNonce,
				};

				Object.keys( fields ).forEach( function ( key ) {
					var input = document.createElement( 'input' );
					input.type = 'hidden';
					input.name = key;
					input.value = fields[ key ];
					form.appendChild( input );
				} );

				document.body.appendChild( form );
				form.submit();
			} );
		}
	} );

	function showCopied( button, config ) {
		var original = config.copyLabel || 'Copy URL';
		button.textContent = config.copiedLabel || 'Copied!';
		window.setTimeout( function () {
			button.textContent = original;
		}, 1800 );
	}
} )();
