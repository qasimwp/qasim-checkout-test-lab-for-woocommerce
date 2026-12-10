/**
 * Registers the Checkout Test Lab payment method with the block checkout.
 * Vanilla JavaScript, no build step.
 */
( function () {
	'use strict';

	var registry = window.wc && window.wc.wcBlocksRegistry;
	var settings = window.wc && window.wc.wcSettings;
	var element = window.wp && window.wp.element;
	var i18n = window.wp && window.wp.i18n;
	var entities = window.wp && window.wp.htmlEntities;

	if ( ! registry || ! settings || ! element || ! i18n ) {
		return;
	}

	var allData = settings.getSetting( 'paymentMethodData', {} ) || {};
	var data = allData.ctlab_test || {};
	var decode = entities && entities.decodeEntities ? entities.decodeEntities : function ( s ) {
		return s;
	};

	var title = decode( data.title || i18n.__( 'Test payment (no money moves)', 'qasim-checkout-test-lab-for-woocommerce' ) );
	var description = decode( data.description || i18n.__( 'No real payment is taken. The result you chose will be applied.', 'qasim-checkout-test-lab-for-woocommerce' ) );

	var Content = function () {
		return element.createElement( 'p', { className: 'ctlab-gateway-description' }, description );
	};

	var Label = function () {
		return element.createElement( 'span', { className: 'ctlab-gateway-label' }, title );
	};

	registry.registerPaymentMethod( {
		name: 'ctlab_test',
		label: element.createElement( Label ),
		content: element.createElement( Content ),
		edit: element.createElement( Content ),
		canMakePayment: function () {
			return true;
		},
		ariaLabel: title,
		supports: {
			features: data.supports || [ 'products' ]
		}
	} );
}() );
