/**
 * Checkout Test Lab admin screen: Test checkout, Checkout check and Test orders tabs.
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
	var _n = i18n._n;
	var sprintf = i18n.sprintf;
	var GENERIC_ERROR = __( 'Something went wrong. Try again. If it keeps happening, turn on WP_DEBUG and check the log.', 'checkout-test-lab-for-woocommerce' );
	var MAX_ITEMS = 20;
	var lastRun = data.settings.last_run || {};

	var state = {
		items: ( data.items && data.items.list ) ? data.items.list.slice() : [],
		autoPicked: !! ( data.items && data.items.auto ),
		coupon: lastRun.coupon || '',
		country: lastRun.country || data.me.country || data.baseCountry,
		state: lastRun.country ? ( lastRun.state || '' ) : ( data.me.state || '' ),
		postcode: lastRun.country ? ( lastRun.postcode || '' ) : ( data.me.postcode || '' ),
		result: data.settings.result || 'processing',
		keepStock: !! data.settings.keep_stock,
		sendEmails: !! data.settings.send_emails,
		autoRemove: Number( data.settings.auto_remove_days ),
		showHelpLink: !! data.showHelpLink,
		busy: false
	};

	/* ---------- DOM helpers ---------- */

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

	function clear( node ) {
		while ( node.firstChild ) {
			node.removeChild( node.firstChild );
		}
	}

	function replaceContent( node, children ) {
		clear( node );
		children.forEach( function ( child ) {
			if ( child ) {
				node.appendChild( child );
			}
		} );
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

	function noticeBox( type, message ) {
		return el( 'div', { className: 'notice notice-' + type + ' inline ctlab-message' }, [ el( 'p', { text: message } ) ] );
	}

	function field( id, label, control ) {
		return el( 'p', { className: 'ctlab-field' }, [ el( 'label', { 'for': id, text: label } ), control ] );
	}

	function checkbox( id, label, checked, onChange ) {
		return el( 'p', { className: 'ctlab-check' }, [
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

	function saveSettings( changes ) {
		return apiFetch( { path: '/ctlab/v1/settings', method: 'POST', data: changes } ).then( function ( saved ) {
			announce( __( 'Saved.', 'checkout-test-lab-for-woocommerce' ) );
			return saved;
		} ).catch( function ( error ) {
			announce( errorMessage( error ) );
		} );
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

	/* ---------- Status words (an icon and a word, never colour alone) ---------- */

	var STATUS = {
		fail: { icon: '✕', label: __( 'Fail', 'checkout-test-lab-for-woocommerce' ) },
		warn: { icon: '!', label: __( 'Warning', 'checkout-test-lab-for-woocommerce' ) },
		info: { icon: 'i', label: __( 'Info', 'checkout-test-lab-for-woocommerce' ) },
		pass: { icon: '✓', label: __( 'OK', 'checkout-test-lab-for-woocommerce' ) }
	};

	/* ---------- Tabs ---------- */

	var TABS = [
		{ id: 'run', label: __( 'Test checkout', 'checkout-test-lab-for-woocommerce' ) },
		{ id: 'check', label: __( 'Checkout check', 'checkout-test-lab-for-woocommerce' ) },
		{ id: 'orders', label: __( 'Test orders', 'checkout-test-lab-for-woocommerce' ) }
	];
	var tabLinks = {};
	var panels = {};
	var ordersLoaded = false;

	function currentTab() {
		var hash = window.location.hash.replace( '#', '' );
		return TABS.some( function ( tab ) {
			return tab.id === hash;
		} ) ? hash : 'run';
	}

	function showTab( id ) {
		TABS.forEach( function ( tab ) {
			var active = tab.id === id;
			tabLinks[ tab.id ].className = 'nav-tab' + ( active ? ' nav-tab-active' : '' );
			if ( active ) {
				tabLinks[ tab.id ].setAttribute( 'aria-current', 'page' );
			} else {
				tabLinks[ tab.id ].removeAttribute( 'aria-current' );
			}
			panels[ tab.id ].hidden = ! active;
		} );
		if ( 'check' === id && ! checkLoaded ) {
			runCheck();
		}
		if ( 'orders' === id && ! ordersLoaded ) {
			ordersLoaded = true;
			loadOrders( 1 );
		}
	}

	/* ======================= Tab 1: Test checkout ======================= */

	function firstRunPanel() {
		if ( ! data.firstRun ) {
			return null;
		}
		var panel = el( 'div', { className: 'ctlab-firstrun notice notice-info inline' } );
		var dismiss = el( 'button', {
			type: 'button',
			className: 'button-link',
			text: __( 'Dismiss', 'checkout-test-lab-for-woocommerce' ),
			onClick: function () {
				data.firstRun = false;
				panel.parentNode.removeChild( panel );
				saveSettings( { dismiss_first_run: true } );
			}
		} );
		replaceContent( panel, [
			el( 'ol', {}, [
				el( 'li', { text: __( 'Pick what to buy and who is buying.', 'checkout-test-lab-for-woocommerce' ) } ),
				el( 'li', { text: __( 'Choose what the payment should do.', 'checkout-test-lab-for-woocommerce' ) } ),
				el( 'li', { text: __( 'Press Start, or Preview first.', 'checkout-test-lab-for-woocommerce' ) } )
			] ),
			el( 'p', {}, [ dismiss ] )
		] );
		return panel;
	}

	var strip = el( 'p', { className: 'ctlab-strip' } );

	function drawStrip() {
		if ( ! data.lastCheck ) {
			replaceContent( strip, [ el( 'a', { href: '#check', text: __( 'Run a quick check', 'checkout-test-lab-for-woocommerce' ) } ) ] );
			return;
		}
		strip.className = 'ctlab-strip ctlab-strip--' + data.lastCheck.status;
		replaceContent( strip, [
			el( 'span', { className: 'ctlab-badge ctlab-badge--' + data.lastCheck.status }, [
				el( 'span', { 'aria-hidden': 'true', text: STATUS[ data.lastCheck.status ].icon + ' ' } ),
				STATUS[ data.lastCheck.status ].label
			] ),
			document.createTextNode( ' ' + data.lastCheck.verdict + ' ' ),
			el( 'a', { href: '#check', text: __( 'Checkout check', 'checkout-test-lab-for-woocommerce' ) } )
		] );
	}

	function statusStrip() {
		drawStrip();
		return strip;
	}

	function sessionChip() {
		var holder = el( 'div', { className: 'ctlab-chip-holder' } );
		function draw() {
			if ( ! data.session ) {
				clear( holder );
				return;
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
						draw();
					} ).catch( function ( error ) {
						endButton.disabled = false;
						announce( errorMessage( error ) );
					} );
				}
			} );
			replaceContent( holder, [ el( 'p', { className: 'ctlab-chip' }, [
				/* translators: %d: minutes left in the test. */
				el( 'span', { text: sprintf( __( 'Test mode on, ends in %d min', 'checkout-test-lab-for-woocommerce' ), minutes ) + '. ' } ),
				endButton
			] ) ] );
		}
		draw();
		return holder;
	}

	function step( number, title, children ) {
		return el( 'section', { className: 'ctlab-step', 'aria-labelledby': 'ctlab-step-' + number }, [
			el( 'h2', { id: 'ctlab-step-' + number }, [ el( 'span', { className: 'ctlab-step__num', 'aria-hidden': 'true', text: String( number ) } ), title ] )
		].concat( children ) );
	}

	/* ----- Step 1: products ----- */

	var itemsList = el( 'ul', { className: 'ctlab-items' } );
	var startButton;
	var previewButton;

	function addItem( product ) {
		var existing = state.items.filter( function ( item ) {
			return item.id === product.id;
		} )[ 0 ];
		if ( existing ) {
			existing.qty = Math.min( 99, existing.qty + 1 );
		} else if ( state.items.length >= MAX_ITEMS ) {
			/* translators: %d: maximum number of cart lines. */
			announce( sprintf( __( 'A test can have up to %d products.', 'checkout-test-lab-for-woocommerce' ), MAX_ITEMS ) );
			return;
		} else {
			state.items.push( Object.assign( {}, product, { qty: 1 } ) );
		}
		state.autoPicked = false;
		drawItems();
		/* translators: %s: product name. */
		announce( sprintf( __( 'Added %s.', 'checkout-test-lab-for-woocommerce' ), product.name ) );
	}

	function drawItems() {
		if ( ! state.items.length ) {
			replaceContent( itemsList, [ el( 'li', { className: 'ctlab-items__empty' }, [
				__( 'Add a product first.', 'checkout-test-lab-for-woocommerce' ) + ' ',
				el( 'a', { href: data.newProductUrl, text: __( 'Products > Add New', 'checkout-test-lab-for-woocommerce' ) } )
			] ) ] );
		} else {
			replaceContent( itemsList, state.items.map( function ( item, index ) {
				var qtyId = 'ctlab-qty-' + index;
				var name = state.autoPicked
					/* translators: %s: product name. */
					? sprintf( __( 'Auto-picked: "%s"', 'checkout-test-lab-for-woocommerce' ), item.name )
					: item.name;
				var stock = item.in_stock ? __( '(in stock)', 'checkout-test-lab-for-woocommerce' ) : __( '(out of stock)', 'checkout-test-lab-for-woocommerce' );
				return el( 'li', {}, [
					el( 'span', { className: 'ctlab-items__name', text: name + ' ' + stock } ),
					el( 'span', { className: 'ctlab-items__price', text: item.price_text } ),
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
					} ),
					el( 'button', {
						type: 'button',
						className: 'button-link ctlab-items__remove',
						/* translators: %s: product name. */
						'aria-label': sprintf( __( 'Remove %s', 'checkout-test-lab-for-woocommerce' ), item.name ),
						text: __( 'Remove', 'checkout-test-lab-for-woocommerce' ),
						onClick: function () {
							state.items.splice( index, 1 );
							state.autoPicked = false;
							drawItems();
							/* translators: %s: product name. */
							announce( sprintf( __( 'Removed %s.', 'checkout-test-lab-for-woocommerce' ), item.name ) );
						}
					} )
				] );
			} ) );
		}
		if ( startButton ) {
			startButton.disabled = ! state.items.length;
		}
	}

	function stepProducts() {
		var results = el( 'ul', { className: 'ctlab-search-results', id: 'ctlab-search-results' } );
		var timer = null;
		var searchSeq = 0;
		var search = el( 'input', {
			type: 'search',
			id: 'ctlab-search',
			className: 'regular-text',
			placeholder: __( 'Search products…', 'checkout-test-lab-for-woocommerce' ),
			maxlength: 50,
			'aria-controls': 'ctlab-search-results',
			onInput: function ( event ) {
				var term = event.target.value.trim();
				window.clearTimeout( timer );
				if ( ! term ) {
					clear( results );
					return;
				}
				timer = window.setTimeout( function () {
					var seq = ++searchSeq;
					apiFetch( { path: '/ctlab/v1/products?search=' + encodeURIComponent( term ) } ).then( function ( products ) {
						if ( seq !== searchSeq ) {
							return;
						}
						if ( ! products.length ) {
							replaceContent( results, [ el( 'li', { text: __( 'No matching products that can be bought.', 'checkout-test-lab-for-woocommerce' ) } ) ] );
						} else {
							replaceContent( results, products.map( function ( product ) {
								return el( 'li', {}, [ el( 'button', {
									type: 'button',
									className: 'button-link',
									text: product.name + ' (' + product.price_text + ')',
									onClick: function () {
										addItem( product );
									}
								} ) ] );
							} ) );
						}
						/* translators: %d: number of products found. */
						announce( sprintf( _n( '%d product found.', '%d products found.', products.length, 'checkout-test-lab-for-woocommerce' ), products.length ) );
					} ).catch( function ( error ) {
						replaceContent( results, [ el( 'li', { text: errorMessage( error ) } ) ] );
					} );
				}, 300 );
			}
		} );

		var coupon = el( 'input', {
			type: 'text',
			id: 'ctlab-coupon',
			className: 'regular-text',
			maxlength: 50,
			value: state.coupon,
			placeholder: __( 'optional', 'checkout-test-lab-for-woocommerce' ),
			onInput: function ( event ) {
				state.coupon = event.target.value.trim();
			}
		} );

		drawItems();

		return step( 1, __( 'What should the customer buy?', 'checkout-test-lab-for-woocommerce' ), [
			field( 'ctlab-search', __( 'Search products', 'checkout-test-lab-for-woocommerce' ), search ),
			results,
			itemsList,
			field( 'ctlab-coupon', __( 'Coupon', 'checkout-test-lab-for-woocommerce' ), coupon )
		] );
	}

	/* ----- Step 2: customer ----- */

	function stepCustomer() {
		var stateHolder = el( 'span', { className: 'ctlab-state-holder' } );

		function drawState() {
			var list = data.states[ state.country ];
			var control;
			if ( list && ! Object.keys( list ).length ) {
				state.state = '';
				clear( stateHolder );
				return;
			}
			if ( list ) {
				if ( state.state && ! list[ state.state ] ) {
					state.state = '';
				}
				control = el( 'select', {
					id: 'ctlab-state',
					onChange: function ( event ) {
						state.state = event.target.value;
					}
				}, [ el( 'option', { value: '', text: __( 'Choose a state…', 'checkout-test-lab-for-woocommerce' ) } ) ].concat( Object.keys( list ).map( function ( code ) {
					return el( 'option', { value: code, selected: code === state.state, text: list[ code ] } );
				} ) ) );
			} else {
				control = el( 'input', {
					type: 'text',
					id: 'ctlab-state',
					maxlength: 100,
					value: state.state,
					onInput: function ( event ) {
						state.state = event.target.value.trim();
					}
				} );
			}
			replaceContent( stateHolder, [ field( 'ctlab-state', __( 'State', 'checkout-test-lab-for-woocommerce' ), control ) ] );
		}

		var country = el( 'select', {
			id: 'ctlab-country',
			onChange: function ( event ) {
				state.country = event.target.value;
				state.state = '';
				drawState();
			}
		}, Object.keys( data.countries ).map( function ( code ) {
			return el( 'option', { value: code, selected: code === state.country, text: data.countries[ code ] } );
		} ) );

		var postcode = el( 'input', {
			type: 'text',
			id: 'ctlab-postcode',
			className: 'small-text ctlab-postcode',
			maxlength: 100,
			value: state.postcode,
			onInput: function ( event ) {
				state.postcode = event.target.value.trim();
			}
		} );

		drawState();

		return step( 2, __( 'Who is buying?', 'checkout-test-lab-for-woocommerce' ), [
			el( 'fieldset', { className: 'ctlab-who' }, [
				el( 'legend', { className: 'screen-reader-text', text: __( 'Test customer', 'checkout-test-lab-for-woocommerce' ) } ),
				el( 'p', {}, [
					el( 'input', { type: 'radio', id: 'ctlab-who-me', name: 'ctlab-who', value: 'me', checked: true } ),
					/* translators: %s: the current user's name. */
					el( 'label', { 'for': 'ctlab-who-me', text: sprintf( __( 'Me: %s', 'checkout-test-lab-for-woocommerce' ), data.me.label ) } )
				] )
			] ),
			el( 'div', { className: 'ctlab-address' }, [
				field( 'ctlab-country', __( 'Country', 'checkout-test-lab-for-woocommerce' ), country ),
				stateHolder,
				field( 'ctlab-postcode', __( 'Postcode', 'checkout-test-lab-for-woocommerce' ), postcode )
			] )
		] );
	}

	/* ----- Step 3: result and options ----- */

	function autoRemoveSelect( id ) {
		return el( 'select', {
			id: id,
			className: 'ctlab-auto-remove',
			onChange: function ( event ) {
				state.autoRemove = Number( event.target.value );
				syncAutoRemoveSelects();
				saveSettings( { auto_remove_days: state.autoRemove } );
			}
		}, data.autoRemove.map( function ( choice ) {
			return el( 'option', { value: choice.value, selected: choice.value === state.autoRemove, text: choice.label } );
		} ) );
	}

	function syncAutoRemoveSelects() {
		Array.prototype.forEach.call( app.querySelectorAll( 'select.ctlab-auto-remove' ), function ( select ) {
			select.value = String( state.autoRemove );
		} );
	}

	function stepResult() {
		var help = el( 'p', { className: 'ctlab-help', id: 'ctlab-result-help' } );
		var groups = Object.keys( data.groups ).map( function ( groupKey ) {
			var options = data.results.filter( function ( result ) {
				return result.group === groupKey;
			} ).map( function ( result ) {
				var id = 'ctlab-result-' + result.slug;
				return el( 'div', { className: 'ctlab-card-option' }, [
					el( 'input', {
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
					} ),
					el( 'label', { 'for': id, text: result.label } )
				] );
			} );
			return el( 'fieldset', { className: 'ctlab-group' }, [ el( 'legend', { text: data.groups[ groupKey ] } ) ].concat( options ) );
		} );

		data.results.forEach( function ( result ) {
			if ( result.slug === state.result ) {
				help.textContent = result.help;
			}
		} );

		var more = el( 'details', { className: 'ctlab-more' }, [
			el( 'summary', { text: __( 'More options', 'checkout-test-lab-for-woocommerce' ) } ),
			checkbox( 'ctlab-keep-stock', __( 'Leave stock unchanged', 'checkout-test-lab-for-woocommerce' ), state.keepStock, function ( checked ) {
				state.keepStock = checked;
				saveSettings( { keep_stock: checked } );
			} ),
			checkbox( 'ctlab-send-emails', __( 'Send order emails', 'checkout-test-lab-for-woocommerce' ), state.sendEmails, function ( checked ) {
				state.sendEmails = checked;
				saveSettings( { send_emails: checked } );
			} ),
			field( 'ctlab-auto-remove-run', __( 'Remove test orders after', 'checkout-test-lab-for-woocommerce' ), autoRemoveSelect( 'ctlab-auto-remove-run' ) ),
			checkbox( 'ctlab-help-link', __( 'Show the Ask the developer link', 'checkout-test-lab-for-woocommerce' ), state.showHelpLink, function ( checked ) {
				state.showHelpLink = checked;
				drawFooter();
				saveSettings( { show_help_link: checked } );
			} )
		] );

		return step( 3, __( 'What should the payment do?', 'checkout-test-lab-for-woocommerce' ), [
			el( 'div', { className: 'ctlab-groups' }, groups ),
			help,
			more
		] );
	}

	/* ----- Buttons ----- */

	function actions() {
		var message = el( 'div', { className: 'ctlab-start-message' } );

		previewButton = el( 'button', {
			type: 'button',
			className: 'button',
			text: __( 'Preview what the customer sees', 'checkout-test-lab-for-woocommerce' ),
			disabled: true,
			'aria-describedby': 'ctlab-preview-note'
		} );

		startButton = el( 'button', {
			type: 'button',
			className: 'button button-primary',
			text: __( 'Start test checkout', 'checkout-test-lab-for-woocommerce' ),
			disabled: ! state.items.length,
			onClick: function () {
				if ( state.busy ) {
					return;
				}
				if ( ! state.items.length ) {
					announce( __( 'Add a product first.', 'checkout-test-lab-for-woocommerce' ) );
					return;
				}
				state.busy = true;
				startButton.disabled = true;
				clear( message );
				announce( __( 'Starting the test…', 'checkout-test-lab-for-woocommerce' ) );
				apiFetch( {
					path: '/ctlab/v1/session',
					method: 'POST',
					data: {
						items: state.items.map( function ( item ) {
							return { product_id: item.product_id, variation_id: item.variation_id, qty: item.qty };
						} ),
						coupon: state.coupon,
						customer: { country: state.country, state: state.state, postcode: state.postcode },
						result: state.result,
						keep_stock: state.keepStock,
						send_emails: state.sendEmails
					}
				} ).then( function ( response ) {
					announce( __( 'Opening the checkout…', 'checkout-test-lab-for-woocommerce' ) );
					window.location.assign( response.start_url );
				} ).catch( function ( error ) {
					state.busy = false;
					startButton.disabled = false;
					message.appendChild( noticeBox( 'error', errorMessage( error ) ) );
					announce( errorMessage( error ) );
				} );
			}
		} );

		return el( 'div', { className: 'ctlab-actions' }, [
			el( 'div', { className: 'ctlab-actions__buttons' }, [ previewButton, startButton ] ),
			el( 'p', { className: 'description', id: 'ctlab-preview-note', text: __( 'Preview comes in the next build.', 'checkout-test-lab-for-woocommerce' ) } ),
			el( 'p', { className: 'description', text: __( 'Starting a test replaces your own cart. A test lasts for one order or 30 minutes.', 'checkout-test-lab-for-woocommerce' ) } ),
			message
		] );
	}

	function runPanel() {
		return el( 'div', { className: 'ctlab-form' }, [
			firstRunPanel(),
			statusStrip(),
			sessionChip(),
			stepProducts(),
			stepCustomer(),
			stepResult(),
			actions()
		] );
	}

	/* ======================= Tab 2: Checkout check ======================= */

	var checkBody = el( 'div', { className: 'ctlab-check-body' } );
	var checkLoaded = false;
	var recheckButton;

	function runCheck() {
		checkLoaded = true;
		recheckButton.disabled = true;
		replaceContent( checkBody, [ el( 'p', { className: 'ctlab-checking', text: __( 'Checking…', 'checkout-test-lab-for-woocommerce' ) } ) ] );
		announce( __( 'Checking…', 'checkout-test-lab-for-woocommerce' ) );
		apiFetch( { path: '/ctlab/v1/check', method: 'POST' } ).then( function ( response ) {
			recheckButton.disabled = false;
			data.lastCheck = { verdict: response.verdict, status: response.status, checked_at_text: response.checked_at_text };
			drawStrip();
			drawCheck( response );
			announce( response.verdict + ( response.changed.length ? ' ' + response.changed.join( ' ' ) : '' ) );
		} ).catch( function ( error ) {
			recheckButton.disabled = false;
			replaceContent( checkBody, [ noticeBox( 'error', errorMessage( error ) ) ] );
			announce( errorMessage( error ) );
		} );
	}

	function checkItem( check ) {
		var info = STATUS[ check.status ] || STATUS.info;
		var parts = [
			el( 'p', { className: 'ctlab-check__head' }, [
				el( 'span', { className: 'ctlab-badge ctlab-badge--' + check.status }, [
					el( 'span', { 'aria-hidden': 'true', text: info.icon + ' ' } ),
					info.label
				] ),
				' ',
				el( 'strong', { text: check.title } )
			] )
		];
		if ( check.meaning ) {
			parts.push( el( 'p', { className: 'ctlab-check__text', text: ( 'pass' === check.status ? '' : __( 'What it means:', 'checkout-test-lab-for-woocommerce' ) + ' ' ) + check.meaning } ) );
		}
		if ( check.action ) {
			parts.push( el( 'p', { className: 'ctlab-check__text', text: __( 'What to do:', 'checkout-test-lab-for-woocommerce' ) + ' ' + check.action } ) );
		}
		if ( check.fix_url ) {
			/* translators: %s: check title. */
			parts.push( el( 'p', {}, [ el( 'a', { className: 'button', href: check.fix_url, 'aria-label': sprintf( __( 'Fix: %s', 'checkout-test-lab-for-woocommerce' ), check.title ), text: __( 'Fix', 'checkout-test-lab-for-woocommerce' ) } ) ] ) );
		}
		return el( 'li', { className: 'ctlab-check ctlab-check--' + check.status }, parts );
	}

	function drawCheck( response ) {
		var byStatus = { fail: [], warn: [], info: [], pass: [] };
		response.checks.forEach( function ( check ) {
			( byStatus[ check.status ] || byStatus.info ).push( check );
		} );
		var problems = byStatus.fail.concat( byStatus.warn, byStatus.info );
		var children = [
			el( 'p', { className: 'ctlab-verdict ctlab-verdict--' + response.status }, [
				el( 'span', { className: 'ctlab-badge ctlab-badge--' + response.status }, [
					el( 'span', { 'aria-hidden': 'true', text: STATUS[ response.status ].icon + ' ' } ),
					STATUS[ response.status ].label
				] ),
				' ',
				el( 'strong', { text: response.verdict } )
			] ),
			/* translators: %s: date and time. */
			el( 'p', { className: 'description', text: sprintf( __( 'Last checked %s', 'checkout-test-lab-for-woocommerce' ), response.checked_at_text ) } )
		];
		if ( response.changed.length ) {
			children.push( el( 'p', { className: 'ctlab-changed', text: __( 'Changed since last check:', 'checkout-test-lab-for-woocommerce' ) + ' ' + response.changed.join( '; ' ) + '.' } ) );
		}
		if ( problems.length ) {
			children.push( el( 'ul', { className: 'ctlab-checks' }, problems.map( checkItem ) ) );
		}
		if ( byStatus.pass.length ) {
			children.push( el( 'details', { className: 'ctlab-passed' }, [
				/* translators: %d: number of checks. */
				el( 'summary', { text: sprintf( _n( '%d check passed (show or hide)', '%d checks passed (show or hide)', byStatus.pass.length, 'checkout-test-lab-for-woocommerce' ), byStatus.pass.length ) } ),
				el( 'ul', { className: 'ctlab-checks' }, byStatus.pass.map( checkItem ) )
			] ) );
		}
		replaceContent( checkBody, children );
	}

	function checkPanel() {
		recheckButton = el( 'button', {
			type: 'button',
			className: 'button button-primary',
			text: __( 'Recheck', 'checkout-test-lab-for-woocommerce' ),
			onClick: runCheck
		} );
		return el( 'div', { className: 'ctlab-check-panel' }, [
			el( 'p', { className: 'ctlab-check-actions' }, [ recheckButton ] ),
			checkBody
		] );
	}

	/* ======================= Tab 3: Test orders ======================= */

	var ordersBody = el( 'div', { className: 'ctlab-orders' } );
	var ordersState = { page: 1, pages: 1, total: 0, items: [] };

	function loadOrders( page ) {
		replaceContent( ordersBody, [ el( 'p', { text: __( 'Loading test orders…', 'checkout-test-lab-for-woocommerce' ) } ) ] );
		return apiFetch( { path: '/ctlab/v1/orders?page=' + page } ).then( function ( response ) {
			ordersState = { page: page, pages: response.pages, total: response.total, items: response.items };
			drawOrders();
		} ).catch( function ( error ) {
			replaceContent( ordersBody, [ noticeBox( 'error', errorMessage( error ) ) ] );
		} );
	}

	function drawOrders() {
		var children = [];

		if ( ! ordersState.total ) {
			children.push( el( 'p', { className: 'ctlab-empty', text: __( 'No test orders yet. Run your first test on the Test checkout tab.', 'checkout-test-lab-for-woocommerce' ) } ) );
		} else {
			children.push( deleteArea() );
			children.push( ordersTable() );
			if ( ordersState.pages > 1 ) {
				children.push( pager() );
			}
		}

		children.push( field( 'ctlab-auto-remove-orders', __( 'Remove test orders after', 'checkout-test-lab-for-woocommerce' ), autoRemoveSelect( 'ctlab-auto-remove-orders' ) ) );
		replaceContent( ordersBody, children );
	}

	function ordersTable() {
		var head = [
			__( 'Order', 'checkout-test-lab-for-woocommerce' ),
			__( 'Date', 'checkout-test-lab-for-woocommerce' ),
			__( 'Result', 'checkout-test-lab-for-woocommerce' ),
			__( 'Total', 'checkout-test-lab-for-woocommerce' ),
			__( 'Shipping method', 'checkout-test-lab-for-woocommerce' )
		];
		return el( 'table', { className: 'widefat striped ctlab-orders-table' }, [
			el( 'thead', {}, [ el( 'tr', {}, head.map( function ( label ) {
				return el( 'th', { scope: 'col', text: label } );
			} ) ) ] ),
			el( 'tbody', {}, ordersState.items.map( function ( order ) {
				return el( 'tr', {}, [
					el( 'td', { 'data-colname': head[ 0 ] }, [ el( 'a', { href: order.edit_url, text: '#' + order.number } ) ] ),
					el( 'td', { 'data-colname': head[ 1 ], text: order.date } ),
					el( 'td', { 'data-colname': head[ 2 ], text: order.result ? order.result + ' (' + order.status + ')' : order.status } ),
					el( 'td', { 'data-colname': head[ 3 ], text: order.total_text } ),
					el( 'td', { 'data-colname': head[ 4 ], text: order.shipping_text || '–' } )
				] );
			} ) )
		] );
	}

	function pager() {
		return el( 'p', { className: 'ctlab-pager' }, [
			el( 'button', {
				type: 'button',
				className: 'button',
				text: __( 'Previous', 'checkout-test-lab-for-woocommerce' ),
				disabled: ordersState.page <= 1,
				onClick: function () {
					loadOrders( ordersState.page - 1 );
				}
			} ),
			/* translators: 1: current page, 2: number of pages. */
			el( 'span', { text: ' ' + sprintf( __( 'Page %1$d of %2$d', 'checkout-test-lab-for-woocommerce' ), ordersState.page, ordersState.pages ) + ' ' } ),
			el( 'button', {
				type: 'button',
				className: 'button',
				text: __( 'Next', 'checkout-test-lab-for-woocommerce' ),
				disabled: ordersState.page >= ordersState.pages,
				onClick: function () {
					loadOrders( ordersState.page + 1 );
				}
			} )
		] );
	}

	function deleteArea() {
		var area = el( 'div', { className: 'ctlab-delete' } );

		function drawButton() {
			replaceContent( area, [ el( 'button', {
				type: 'button',
				className: 'button button-primary',
				text: __( 'Delete all test orders', 'checkout-test-lab-for-woocommerce' ),
				onClick: drawConfirm
			} ) ] );
		}

		function drawConfirm() {
			var confirmButton = el( 'button', {
				type: 'button',
				className: 'button button-primary',
				text: __( 'Delete', 'checkout-test-lab-for-woocommerce' ),
				onClick: function () {
					runDelete( area );
				}
			} );
			replaceContent( area, [ el( 'div', { className: 'ctlab-confirm', role: 'alertdialog', 'aria-labelledby': 'ctlab-confirm-text' }, [
				/* translators: %d: number of test orders. */
				el( 'p', { id: 'ctlab-confirm-text', text: sprintf( _n( 'Delete %d test order? Real orders are never touched.', 'Delete %d test orders? Real orders are never touched.', ordersState.total, 'checkout-test-lab-for-woocommerce' ), ordersState.total ) } ),
				el( 'p', {}, [
					confirmButton,
					' ',
					el( 'button', { type: 'button', className: 'button', text: __( 'Cancel', 'checkout-test-lab-for-woocommerce' ), onClick: drawButton } )
				] )
			] ) ] );
			confirmButton.focus();
		}

		drawButton();
		return area;
	}

	function runDelete( area ) {
		var deleted = 0;
		var total = ordersState.total;
		var progress = el( 'progress', { max: total, value: 0, 'aria-labelledby': 'ctlab-progress-text' } );
		var text = el( 'p', { id: 'ctlab-progress-text' } );

		function update() {
			progress.max = total;
			progress.value = deleted;
			/* translators: 1: orders deleted so far, 2: orders to delete. */
			text.textContent = sprintf( __( 'Deleted %1$d of %2$d', 'checkout-test-lab-for-woocommerce' ), deleted, total );
		}

		function next() {
			apiFetch( { path: '/ctlab/v1/cleanup', method: 'POST' } ).then( function ( response ) {
				deleted += response.deleted;
				total = Math.max( total, deleted + response.remaining );
				update();
				if ( response.remaining > 0 && response.deleted > 0 ) {
					next();
					return;
				}
				/* translators: %d: number of test orders deleted. */
				announce( sprintf( _n( 'Deleted %d test order.', 'Deleted %d test orders.', deleted, 'checkout-test-lab-for-woocommerce' ), deleted ) );
				loadOrders( 1 );
			} ).catch( function ( error ) {
				area.appendChild( noticeBox( 'error', errorMessage( error ) ) );
				announce( errorMessage( error ) );
			} );
		}

		replaceContent( area, [ progress, text ] );
		update();
		announce( __( 'Deleting test orders…', 'checkout-test-lab-for-woocommerce' ) );
		next();
	}

	function ordersPanel() {
		return el( 'div', {}, [ ordersBody ] );
	}

	/* ======================= Footer and screen ======================= */

	var footerHolder = el( 'div', { className: 'ctlab-footer' } );

	function drawFooter() {
		if ( ! state.showHelpLink ) {
			clear( footerHolder );
			return;
		}
		replaceContent( footerHolder, [ el( 'p', {}, [
			el( 'a', { href: data.supportUrl, target: '_blank', rel: 'noopener noreferrer', text: __( 'Stuck? Ask the developer', 'checkout-test-lab-for-woocommerce' ) } )
		] ) ] );
	}

	function render() {
		var heading = app.querySelector( 'h1' );
		while ( app.lastChild && app.lastChild !== heading ) {
			app.removeChild( app.lastChild );
		}

		var notice = NOTICES[ data.notice ];
		if ( notice ) {
			app.appendChild( noticeBox( notice[ 0 ], notice[ 1 ] ) );
		}

		var nav = el( 'nav', { className: 'nav-tab-wrapper', 'aria-label': __( 'Test Lab sections', 'checkout-test-lab-for-woocommerce' ) } );
		TABS.forEach( function ( tab ) {
			tabLinks[ tab.id ] = el( 'a', { href: '#' + tab.id, className: 'nav-tab', text: tab.label } );
			nav.appendChild( tabLinks[ tab.id ] );
		} );
		app.appendChild( nav );

		panels.run = el( 'div', { className: 'ctlab-panel', id: 'ctlab-panel-run' }, [ runPanel() ] );
		panels.check = el( 'div', { className: 'ctlab-panel', id: 'ctlab-panel-check' }, [ checkPanel() ] );
		panels.orders = el( 'div', { className: 'ctlab-panel', id: 'ctlab-panel-orders' }, [ ordersPanel() ] );
		app.appendChild( panels.run );
		app.appendChild( panels.check );
		app.appendChild( panels.orders );

		drawFooter();
		app.appendChild( footerHolder );
		app.appendChild( live );

		window.addEventListener( 'hashchange', function () {
			showTab( currentTab() );
		} );
		showTab( currentTab() );
	}

	render();
}() );
