( function () {
	'use strict';

	if (
		typeof window.wc === 'undefined' ||
		! window.wc.wcBlocksRegistry ||
		! window.wc.wcSettings ||
		typeof window.wp === 'undefined' ||
		! window.wp.element
	) {
		return;
	}

	var registerPaymentMethod = window.wc.wcBlocksRegistry.registerPaymentMethod;
	var getSetting            = window.wc.wcSettings.getSetting;
	var createElement         = window.wp.element.createElement;
	var decodeEntities        = window.wp.htmlEntities
		? window.wp.htmlEntities.decodeEntities
		: function ( str ) {
			return str;
		};
	var __                    = window.wp.i18n
		? window.wp.i18n.__
		: function ( text ) {
			return text;
		};

	var settings    = getSetting( 'cray_data', {} );
	var title       = decodeEntities( settings.title || __( 'Pay with Cray', 'cray-payment-gateway' ) );
	var description = decodeEntities( settings.description || '' );
	var iconUrl     = settings.icon || '';

	var CrayContent = function () {
		return createElement( 'div', null, description );
	};

	var CrayLabel = function ( props ) {
		var PaymentMethodLabel = props.components && props.components.PaymentMethodLabel;
		var iconElement        = iconUrl
			? createElement( 'img', {
				src: iconUrl,
				alt: title,
				style: {
					height: '24px',
					width: 'auto',
					marginRight: '8px',
					verticalAlign: 'middle',
					borderRadius: '4px',
				},
			} )
			: null;

		if ( PaymentMethodLabel ) {
			return createElement(
				'span',
				{
					style: {
						display: 'inline-flex',
						alignItems: 'center',
						gap: '8px',
					},
				},
				iconElement,
				createElement( PaymentMethodLabel, { text: title } )
			);
		}

		return createElement(
			'span',
			{
				style: {
					display: 'inline-flex',
					alignItems: 'center',
					gap: '8px',
				},
			},
			iconElement,
			title
		);
	};

	registerPaymentMethod( {
		name: 'cray',
		label: createElement( CrayLabel ),
		content: createElement( CrayContent ),
		edit: createElement( CrayContent ),
		canMakePayment: function () {
			return true;
		},
		ariaLabel: title,
		supports: {
			features: Array.isArray( settings.supports ) ? settings.supports : [ 'products' ],
		},
	} );
} )();
