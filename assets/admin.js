/**
 * Checkout Test Lab admin screen.
 * Phase 1: minimal Test checkout form (auto-picked product, result, options, Start).
 * Vanilla JavaScript; all dynamic text goes in through textContent.
 */
( function () {
	'use strict';

	var data = window.CTLAB;
	var apiFetch = window.wp && window.wp.apiFetch;
	var i18n = window.wp && window.wp.i18n;
	var app = document.getElementById( 'ctlab-app' );

	if ( ! data || ! apiFetch || ! i18n || ! app ) {
		return;
	}

	var __ = i18n.__;
	var sprintf = i18n.sprintf;
	var GENERIC_ERROR = __( 'Something went wrong. Try again. If it keeps happening, turn on WP_DEBUG and check the log.', 'checkout-test-lab-for-woocommerce' );

	var state = {
		items: ( data.items && data.items.list ) ? data.items.list.slice() : [],
		result: data.settings.result || 'processing',
		keepStock: !! data.settings.keep_stock,
		sendEmails: !! data.settings.send_emails,
		busy: false
	};

	/* ---------- Small DOM helpers ---------- */

	function el( tag, attrs, children ) {
		var node = document.createElement( tag );
		Object.keys( attrs || {} ).forEach( function ( key ) {
			var value = attrs[ key ];
			if ( 'text' === key ) {
				node.textContent = value;
			} else if ( 'className' === key ) {
				node.className = value;
			} else if ( 0 === key.indexOf( 'on' ) && 'function' === typeof value ) {
				node.addEventListener( key.slice( 2 ).toLowerCase(), value );
			} else if ( true === value ) {
				node.setAttribute( key, '' );
			} else if ( false !== value && null !== value && undefined !== value ) {
				node.setAttribute( key, String( value ) );
			}
		} );
		( children || [] ).forEach( function ( child ) {
			if ( child ) {
				node.appendChild( 'string' === typeof child ? document.createTextNode( child ) : child );
			}
		} );
		return node;
	}

	var live = el( 'div', { className: 'screen-reader-text', 'aria-live': 'polite', role: 'status' } );

	function announce( message ) {
		live.textContent = '';
		window.setTimeout( function () {
			live.textContent = message;
		}, 50 );
	}

	function errorMessage( error ) {
		return ( error && error.message ) ? error.message : GENERIC_ERROR;
	}

	/* ---------- Notices from redirects ---------- */

	var NOTICES = {
		link_used: [ 'warning', __( 'That start link was already used. Start a new test below.', 'checkout-test-lab-for-woocommerce' ) ],
		link_expired: [ 'warning', __( 'That start link has expired. Start a new test below.', 'checkout-test-lab-for-woocommerce' ) ],
		link_invalid: [ 'error', __( 'That start link is not valid. Start a new test below.', 'checkout-test-lab-for-woocommerce' ) ],
		link_no_session: [ 'warning', __( 'That test has ended. Start a new test below.', 'checkout-test-lab-for-woocommerce' ) ],
		start_failed: [ 'error', __( 'The test could not start because the WooCommerce cart was not available. Reload and try again.', 'checkout-test-lab-for-woocommerce' ) ],
		ended: [ 'success', __( 'Test ended.', 'checkout-test-lab-for-woocommerce' ) ],
		order_deleted: [ 'success', __( 'Test order deleted.', 'checkout-test-lab-for-woocommerce' ) ],
		not_test_order: [ 'error', __( 'That order is not a test order, so it was not deleted.', 'checkout-test-lab-for-woocommerce' ) ]
	};

	function noticeBox( type, message ) {
		return el( 'div', { className: 'notice notice-' + type + ' inline ctlab-message' }, [ el( 'p', { text: message } ) ] );
	}

	/* ---------- Session chip ---------- */

	function sessionChip() {
		if ( ! data.session ) {
			return null;
		}
		var minutes = Math.max( 1, Math.ceil( ( data.session.expires - data.now ) / 60 ) );
		var endButton = el( 'button', {
			type: 'button',
			className: 'button-link ctlab-chip__end',
			text: __( 'End test', 'checkout-test-lab-for-woocommerce' ),
			onClick: function () {
				endButton.disabled = true;
				apiFetch( { path: '/ctlab/v1/session/end', method: 'POST' } ).then( function () {
					data.session = null;
					announce( __( 'Test ended.', 'checkout-test-lab-for-woocommerce' ) );
					render();
				} ).catch( function ( error ) {
					endButton.disabled = false;
					announce( errorMessage( error ) );
				} );
			}
		} );
		return el( 'p', { className: 'ctlab-chip' }, [
			/* translators: %d: minutes left in the test. */
			el( 'span', { text: sprintf( __( 'Test mode on, ends in %d min', 'checkout-test-lab-for-woocommerce' ), minutes ) + '. ' } ),
			endButton
		] );
	}

	/* ---------- Step 1: product ---------- */

	function stepProduct() {
		var body;
		if ( ! state.items.length ) {
			body = el( 'p', {}, [
				__( 'Add a product first.', 'checkout-test-lab-for-woocommerce' ) + ' ',
				el( 'a', { href: data.newProductUrl, text: __( 'Products > Add New', 'checkout-test-lab-for-woocommerce' ) } )
			] );
		} else {
			body = el( 'ul', { className: 'ctlab-items' }, state.items.map( function ( item, index ) {
				var qtyId = 'ctlab-qty-' + index;
				var label = data.items.auto
					/* translators: %s: product name. */
					? sprintf( __( 'Auto-picked: "%s"', 'checkout-test-lab-for-woocommerce' ), item.name )
					: item.name;
				var stock = item.in_stock ? __( '(in stock)', 'checkout-test-lab-for-woocommerce' ) : __( '(out of stock)', 'checkout-test-lab-for-woocommerce' );
				return el( 'li', {}, [
					el( 'span', { className: 'ctlab-items__name', text: label + ' ' + stock + ' ' + item.price_text } ),
					el( 'label', { 'for': qtyId, text: __( 'Quantity', 'checkout-test-lab-for-woocommerce' ) } ),
					el( 'input', {
						id: qtyId,
						type: 'number',
						min: 1,
						max: 99,
						step: 1,
						value: item.qty,
						className: 'small-text',
						onChange: function ( event ) {
							var qty = parseInt( event.target.value, 10 );
							item.qty = ( qty >= 1 && qty <= 99 ) ? qty : 1;
							event.target.value = item.qty;
						}
					} )
				] );
			} ) );
		}
		return step( 1, __( 'What should the customer buy?', 'checkout-test-lab-for-woocommerce' ), [ body ] );
	}

	/* ---------- Step 2: customer (Phase 1: "Me" only) ---------- */

	function stepCustomer() {
		/* translators: %s: the current user's name. */
		var text = sprintf( __( 'Me: %s', 'checkout-test-lab-for-woocommerce' ), data.me.label );
		return step( 2, __( 'Who is buying?', 'checkout-test-lab-for-woocommerce' ), [ el( 'p', { text: text } ) ] );
	}

	/* ---------- Step 3: result ---------- */

	function stepResult() {
		var help = el( 'p', { className: 'ctlab-help', id: 'ctlab-result-help' } );
		var groups = Object.keys( data.groups ).map( function ( groupKey ) {
			var options = data.results.filter( function ( result ) {
				return result.group === groupKey;
			} ).map( function ( result ) {
				var id = 'ctlab-result-' + result.slug;
				var input = el( 'input', {
					type: 'radio',
					name: 'ctlab-result',
					id: id,
					value: result.slug,
					checked: state.result === result.slug,
					'aria-describedby': 'ctlab-result-help',
					onChange: function () {
						state.result = result.slug;
						help.textContent = result.help;
					}
				} );
				return el( 'div', { className: 'ctlab-card-option' }, [ input, el( 'label', { 'for': id, text: result.label } ) ] );
			} );
			return el( 'fieldset', { className: 'ctlab-group' }, [ el( 'legend', { text: data.groups[ groupKey ] } ) ].concat( options ) );
		} );

		data.results.forEach( function ( result ) {
			if ( result.slug === state.result ) {
				help.textContent = result.help;
			}
		} );

		var options = el( 'details', { className: 'ctlab-more' }, [
			el( 'summary', { text: __( 'More options', 'checkout-test-lab-for-woocommerce' ) } ),
			checkbox( 'ctlab-keep-stock', __( 'Leave stock unchanged', 'checkout-test-lab-for-woocommerce' ), state.keepStock, function ( checked ) {
				state.keepStock = checked;
			} ),
			checkbox( 'ctlab-send-emails', __( 'Send order emails', 'checkout-test-lab-for-woocommerce' ), state.sendEmails, function ( checked ) {
				state.sendEmails = checked;
			} )
		] );

		return step( 3, __( 'What should the payment do?', 'checkout-test-lab-for-woocommerce' ), [
			el( 'div', { className: 'ctlab-groups', role: 'radiogroup', 'aria-label': __( 'What should the payment do?', 'checkout-test-lab-for-woocommerce' ) }, groups ),
			help,
			options
		] );
	}

	function checkbox( id, label, checked, onChange ) {
		return el( 'p', {}, [
			el( 'input', {
				type: 'checkbox',
				id: id,
				checked: checked,
				onChange: function ( event ) {
					onChange( event.target.checked );
				}
			} ),
			el( 'label', { 'for': id, text: label } )
		] );
	}

	function step( number, title, children ) {
		return el( 'section', { className: 'ctlab-step' }, [
			el( 'h2', {}, [ el( 'span', { className: 'ctlab-step__num', text: String( number ) } ), title ] )
		].concat( children ) );
	}

	/* ---------- Start ---------- */

	function startArea() {
		var message = el( 'div', { className: 'ctlab-start-message' } );
		var button = el( 'button', {
			type: 'button',
			className: 'button button-primary button-hero',
			text: __( 'Start test checkout', 'checkout-test-lab-for-woocommerce' ),
			disabled: ! state.items.length,
			onClick: function () {
				if ( state.busy ) {
					return;
				}
				state.busy = true;
				button.disabled = true;
				message.textContent = '';
				announce( __( 'Starting the test…', 'checkout-test-lab-for-woocommerce' ) );
				apiFetch( {
					path: '/ctlab/v1/session',
					method: 'POST',
					data: {
						items: state.items.map( function ( item ) {
							return { product_id: item.product_id, variation_id: item.variation_id, qty: item.qty };
						} ),
						coupon: '',
						customer: {},
						result: state.result,
						keep_stock: state.keepStock,
						send_emails: state.sendEmails
					}
				} ).then( function ( response ) {
					announce( __( 'Opening the checkout…', 'checkout-test-lab-for-woocommerce' ) );
					window.location.assign( response.start_url );
				} ).catch( function ( error ) {
					state.busy = false;
					button.disabled = false;
					message.appendChild( noticeBox( 'error', errorMessage( error ) ) );
					announce( errorMessage( error ) );
				} );
			}
		} );
		return el( 'div', { className: 'ctlab-actions' }, [
			button,
			el( 'p', { className: 'description', text: __( 'Starting a test replaces your own cart. A test lasts for one order or 30 minutes.', 'checkout-test-lab-for-woocommerce' ) } ),
			message
		] );
	}

	function footer() {
		if ( ! data.showHelpLink ) {
			return null;
		}
		return el( 'p', { className: 'ctlab-footer' }, [
			el( 'a', { href: data.supportUrl, target: '_blank', rel: 'noopener noreferrer', text: __( 'Stuck? Ask the developer', 'checkout-test-lab-for-woocommerce' ) } )
		] );
	}

	/* ---------- Render ---------- */

	function render() {
		var heading = app.querySelector( 'h1' );
		while ( app.lastChild && app.lastChild !== heading ) {
			app.removeChild( app.lastChild );
		}

		var notice = NOTICES[ data.notice ];
		if ( notice ) {
			app.appendChild( noticeBox( notice[ 0 ], notice[ 1 ] ) );
			data.notice = '';
		}

		var form = el( 'div', { className: 'ctlab-form' }, [
			sessionChip(),
			stepProduct(),
			stepCustomer(),
			stepResult(),
			startArea()
		] );

		app.appendChild( form );
		var foot = footer();
		if ( foot ) {
			app.appendChild( foot );
		}
		app.appendChild( live );
	}

	render();
}() );
