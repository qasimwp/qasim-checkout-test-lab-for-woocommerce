/**
 * Checkout Test Lab admin screen: Test checkout, Checkout check, Test orders and Help tabs.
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
	var GENERIC_ERROR = __( 'That did not work. Reload the page and try again.', 'qasim-checkout-test-lab-for-woocommerce' );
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
		return el( 'p', { className: 'ctlab-checkbox' }, [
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
			announce( __( 'Saved.', 'qasim-checkout-test-lab-for-woocommerce' ) );
			return saved;
		} ).catch( function ( error ) {
			announce( errorMessage( error ) );
		} );
	}

	function storageGet( key, fallback ) {
		try {
			var value = window.localStorage.getItem( key );
			return null === value ? fallback : value;
		} catch ( e ) {
			return fallback;
		}
	}

	function storageSet( key, value ) {
		try {
			window.localStorage.setItem( key, value );
		} catch ( e ) {
			// Storage can be blocked; the choice is then simply not remembered.
		}
	}

	/* ---------- Notices from redirects ---------- */

	var NOTICES = {
		link_used: [ 'warning', __( 'That test link was already used. Start a new test below.', 'qasim-checkout-test-lab-for-woocommerce' ) ],
		link_expired: [ 'warning', __( 'That test link has expired. Start a new test below.', 'qasim-checkout-test-lab-for-woocommerce' ) ],
		link_invalid: [ 'error', __( 'That test link does not work. Start a new test below.', 'qasim-checkout-test-lab-for-woocommerce' ) ],
		link_no_session: [ 'warning', __( 'That test has ended. Start a new test below.', 'qasim-checkout-test-lab-for-woocommerce' ) ],
		start_failed: [ 'error', __( 'The test could not start because the cart did not load. Reload the page and try again.', 'qasim-checkout-test-lab-for-woocommerce' ) ],
		ended: [ 'success', __( 'Test ended.', 'qasim-checkout-test-lab-for-woocommerce' ) ],
		order_deleted: [ 'success', __( 'Test order deleted.', 'qasim-checkout-test-lab-for-woocommerce' ) ],
		not_test_order: [ 'error', __( 'That order is not a test order, so it was not deleted.', 'qasim-checkout-test-lab-for-woocommerce' ) ]
	};

	/* ---------- Status words (an icon and a word, never colour alone) ---------- */

	var STATUS = {
		fail: { icon: '✕', label: __( 'Fail', 'qasim-checkout-test-lab-for-woocommerce' ) },
		warn: { icon: '!', label: __( 'Warning', 'qasim-checkout-test-lab-for-woocommerce' ) },
		info: { icon: 'i', label: __( 'Info', 'qasim-checkout-test-lab-for-woocommerce' ) },
		pass: { icon: '✓', label: __( 'OK', 'qasim-checkout-test-lab-for-woocommerce' ) }
	};

	function badge( status ) {
		var info = STATUS[ status ] || STATUS.info;
		return el( 'span', { className: 'ctlab-badge ctlab-badge--' + status }, [
			el( 'span', { 'aria-hidden': 'true', text: info.icon + ' ' } ),
			info.label
		] );
	}

	/* ---------- Tabs ---------- */

	var TABS = [
		{ id: 'run', label: __( 'Test checkout', 'qasim-checkout-test-lab-for-woocommerce' ) },
		{ id: 'check', label: __( 'Checkout check', 'qasim-checkout-test-lab-for-woocommerce' ) },
		{ id: 'orders', label: __( 'Test orders', 'qasim-checkout-test-lab-for-woocommerce' ) },
		{ id: 'help', label: __( 'Help', 'qasim-checkout-test-lab-for-woocommerce' ) }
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
			text: __( 'Hide these tips', 'qasim-checkout-test-lab-for-woocommerce' ),
			onClick: function () {
				data.firstRun = false;
				panel.parentNode.removeChild( panel );
				saveSettings( { dismiss_first_run: true } );
			}
		} );
		replaceContent( panel, [
			el( 'ol', {}, [
				el( 'li', { text: __( 'Pick what to buy and who is buying.', 'qasim-checkout-test-lab-for-woocommerce' ) } ),
				el( 'li', { text: __( 'Choose what the payment should do.', 'qasim-checkout-test-lab-for-woocommerce' ) } ),
				el( 'li', { text: __( 'Press Start, or Preview first.', 'qasim-checkout-test-lab-for-woocommerce' ) } )
			] ),
			el( 'p', {}, [ dismiss ] )
		] );
		return panel;
	}

	var strip = el( 'p', { className: 'ctlab-strip' } );

	function drawStrip() {
		if ( ! data.lastCheck ) {
			strip.className = 'ctlab-strip';
			replaceContent( strip, [ el( 'a', { href: '#check', text: __( 'Run a quick check', 'qasim-checkout-test-lab-for-woocommerce' ) } ) ] );
			return;
		}
		strip.className = 'ctlab-strip ctlab-strip--' + data.lastCheck.status;
		replaceContent( strip, [
			badge( data.lastCheck.status ),
			document.createTextNode( ' ' + data.lastCheck.verdict + ' ' ),
			el( 'a', { href: '#check', text: __( 'Open Checkout check', 'qasim-checkout-test-lab-for-woocommerce' ) } )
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
				text: __( 'End test', 'qasim-checkout-test-lab-for-woocommerce' ),
				onClick: function () {
					endButton.disabled = true;
					apiFetch( { path: '/ctlab/v1/session/end', method: 'POST' } ).then( function () {
						data.session = null;
						announce( __( 'Test ended.', 'qasim-checkout-test-lab-for-woocommerce' ) );
						draw();
					} ).catch( function ( error ) {
						endButton.disabled = false;
						announce( errorMessage( error ) );
					} );
				}
			} );
			replaceContent( holder, [ el( 'p', { className: 'ctlab-chip' }, [
				/* translators: %d: minutes left in the test. */
				el( 'span', { text: sprintf( __( 'Test mode on, ends in %d min', 'qasim-checkout-test-lab-for-woocommerce' ), minutes ) + '. ' } ),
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

	function stockWord( product ) {
		return product.in_stock ? __( 'In stock', 'qasim-checkout-test-lab-for-woocommerce' ) : __( 'Out of stock', 'qasim-checkout-test-lab-for-woocommerce' );
	}

	function addItem( product ) {
		var existing = state.items.filter( function ( item ) {
			return item.id === product.id;
		} )[ 0 ];
		if ( existing ) {
			existing.qty = Math.min( 99, existing.qty + 1 );
		} else if ( state.items.length >= MAX_ITEMS ) {
			/* translators: %d: maximum number of products. */
			announce( sprintf( __( 'A test can have up to %d products.', 'qasim-checkout-test-lab-for-woocommerce' ), MAX_ITEMS ) );
			return;
		} else {
			state.items.push( Object.assign( {}, product, { qty: 1 } ) );
		}
		state.autoPicked = false;
		drawItems();
		/* translators: %s: product name. */
		announce( sprintf( __( 'Added %s.', 'qasim-checkout-test-lab-for-woocommerce' ), product.name ) );
	}

	function drawItems() {
		if ( ! state.items.length ) {
			replaceContent( itemsList, [ el( 'li', { className: 'ctlab-items__empty' }, [
				__( 'Add a product first.', 'qasim-checkout-test-lab-for-woocommerce' ) + ' ',
				el( 'a', { href: data.newProductUrl, text: __( 'Add a product', 'qasim-checkout-test-lab-for-woocommerce' ) } )
			] ) ] );
		} else {
			replaceContent( itemsList, state.items.map( function ( item, index ) {
				var qtyId = 'ctlab-qty-' + index;
				return el( 'li', { className: 'ctlab-item' }, [
					el( 'div', { className: 'ctlab-item__main' }, [
						el( 'strong', { className: 'ctlab-item__name', text: item.name } ),
						state.autoPicked ? el( 'span', { className: 'ctlab-pill', text: __( 'Auto-picked', 'qasim-checkout-test-lab-for-woocommerce' ) } ) : null,
						el( 'span', { className: 'ctlab-item__meta' }, [
							el( 'span', { className: 'ctlab-item__price', text: item.price_text } ),
							el( 'span', { className: 'ctlab-stock ctlab-stock--' + ( item.in_stock ? 'in' : 'out' ), text: stockWord( item ) } )
						] )
					] ),
					el( 'div', { className: 'ctlab-item__actions' }, [
						el( 'label', { 'for': qtyId, text: __( 'Quantity', 'qasim-checkout-test-lab-for-woocommerce' ) } ),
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
							className: 'button ctlab-item__remove',
							/* translators: %s: product name. */
							'aria-label': sprintf( __( 'Remove %s', 'qasim-checkout-test-lab-for-woocommerce' ), item.name ),
							text: __( 'Remove', 'qasim-checkout-test-lab-for-woocommerce' ),
							onClick: function () {
								state.items.splice( index, 1 );
								state.autoPicked = false;
								drawItems();
								/* translators: %s: product name. */
								announce( sprintf( __( 'Removed %s.', 'qasim-checkout-test-lab-for-woocommerce' ), item.name ) );
							}
						} )
					] )
				] );
			} ) );
		}
		if ( startButton ) {
			startButton.disabled = ! state.items.length;
		}
		if ( previewButton ) {
			previewButton.disabled = ! state.items.length;
		}
	}

	/**
	 * Product search: a combobox with a listbox of results.
	 * Arrow keys move, Enter picks, Escape closes.
	 */
	function productSearch() {
		var results = [];
		var active = -1;
		var timer = null;
		var searchSeq = 0;

		var list = el( 'ul', { className: 'ctlab-search__list', id: 'ctlab-search-list', role: 'listbox', 'aria-label': __( 'Products found', 'qasim-checkout-test-lab-for-woocommerce' ) } );
		var status = el( 'p', { className: 'ctlab-search__status' } );
		var panel = el( 'div', { className: 'ctlab-search__panel', hidden: true }, [ status, list ] );

		var input = el( 'input', {
			type: 'search',
			id: 'ctlab-search',
			className: 'ctlab-search__input',
			placeholder: __( 'Type a product name', 'qasim-checkout-test-lab-for-woocommerce' ),
			maxlength: 50,
			autocomplete: 'off',
			role: 'combobox',
			'aria-autocomplete': 'list',
			'aria-expanded': 'false',
			'aria-controls': 'ctlab-search-list',
			onInput: function () {
				var term = input.value.trim();
				window.clearTimeout( timer );
				if ( ! term ) {
					close();
					return;
				}
				open();
				results = [];
				active = -1;
				clear( list );
				status.textContent = __( 'Searching…', 'qasim-checkout-test-lab-for-woocommerce' );
				timer = window.setTimeout( function () {
					var seq = ++searchSeq;
					apiFetch( { path: '/ctlab/v1/products?search=' + encodeURIComponent( term ) } ).then( function ( products ) {
						if ( seq !== searchSeq ) {
							return;
						}
						results = products;
						drawResults();
						announce( products.length
							/* translators: %d: number of products found. */
							? sprintf( _n( '%d product found.', '%d products found.', products.length, 'qasim-checkout-test-lab-for-woocommerce' ), products.length )
							: __( 'No products found.', 'qasim-checkout-test-lab-for-woocommerce' ) );
					} ).catch( function ( error ) {
						status.textContent = errorMessage( error );
						announce( errorMessage( error ) );
					} );
				}, 300 );
			},
			onKeydown: function ( event ) {
				if ( 'ArrowDown' === event.key || 'ArrowUp' === event.key ) {
					if ( ! results.length ) {
						return;
					}
					event.preventDefault();
					open();
					move( 'ArrowDown' === event.key ? 1 : -1 );
				} else if ( 'Enter' === event.key ) {
					if ( active >= 0 ) {
						event.preventDefault();
						pick( active );
					}
				} else if ( 'Escape' === event.key ) {
					if ( ! panel.hidden ) {
						event.preventDefault();
						close();
					}
				}
			},
			onBlur: function () {
				// Let a click on a result finish first.
				window.setTimeout( close, 150 );
			}
		} );

		function open() {
			panel.hidden = false;
			input.setAttribute( 'aria-expanded', 'true' );
		}

		function close() {
			panel.hidden = true;
			input.setAttribute( 'aria-expanded', 'false' );
			input.removeAttribute( 'aria-activedescendant' );
			active = -1;
		}

		function move( delta ) {
			active = ( active + delta + results.length ) % results.length;
			Array.prototype.forEach.call( list.children, function ( option, index ) {
				option.className = 'ctlab-option' + ( results[ index ].available ? '' : ' is-disabled' ) + ( index === active ? ' is-active' : '' );
				option.setAttribute( 'aria-selected', index === active ? 'true' : 'false' );
			} );
			input.setAttribute( 'aria-activedescendant', 'ctlab-option-' + active );
			var product = results[ active ];
			if ( ! product.available ) {
				/* translators: 1: product name, 2: reason it cannot be picked. */
				announce( sprintf( __( '%1$s: %2$s', 'qasim-checkout-test-lab-for-woocommerce' ), product.name, product.reason ) );
			}
		}

		function pick( index ) {
			var product = results[ index ];
			if ( ! product || ! product.available ) {
				if ( product ) {
					/* translators: 1: product name, 2: reason it cannot be picked. */
					announce( sprintf( __( '%1$s cannot be picked: %2$s', 'qasim-checkout-test-lab-for-woocommerce' ), product.name, product.reason ) );
				}
				return;
			}
			addItem( product );
			input.value = '';
			results = [];
			clear( list );
			close();
			input.focus();
		}

		function drawResults() {
			if ( ! results.length ) {
				status.textContent = __( 'No products found. Try a different word.', 'qasim-checkout-test-lab-for-woocommerce' );
				clear( list );
				return;
			}
			status.textContent = '';
			replaceContent( list, results.map( function ( product, index ) {
				return el( 'li', {
					id: 'ctlab-option-' + index,
					className: 'ctlab-option' + ( product.available ? '' : ' is-disabled' ),
					role: 'option',
					'aria-selected': 'false',
					'aria-disabled': product.available ? 'false' : 'true',
					onMousedown: function ( event ) {
						event.preventDefault();
						pick( index );
					}
				}, [
					el( 'span', { className: 'ctlab-option__text' }, [
						el( 'strong', { className: 'ctlab-option__name', text: product.name } ),
						el( 'span', { className: 'ctlab-option__stock', text: product.available ? stockWord( product ) : product.reason } )
					] ),
					el( 'span', { className: 'ctlab-option__price', text: product.price_text } )
				] );
			} ) );
		}

		return el( 'div', { className: 'ctlab-search' }, [
			el( 'label', { className: 'ctlab-search__label', 'for': 'ctlab-search', text: __( 'Find a product', 'qasim-checkout-test-lab-for-woocommerce' ) } ),
			input,
			panel
		] );
	}

	function stepProducts() {
		var coupon = el( 'input', {
			type: 'text',
			id: 'ctlab-coupon',
			className: 'regular-text',
			maxlength: 50,
			value: state.coupon,
			onInput: function ( event ) {
				state.coupon = event.target.value.trim();
			}
		} );

		drawItems();

		return step( 1, __( 'What should the customer buy?', 'qasim-checkout-test-lab-for-woocommerce' ), [
			productSearch(),
			itemsList,
			field( 'ctlab-coupon', __( 'Coupon (optional)', 'qasim-checkout-test-lab-for-woocommerce' ), coupon )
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
				}, [ el( 'option', { value: '', text: __( 'Choose a state…', 'qasim-checkout-test-lab-for-woocommerce' ) } ) ].concat( Object.keys( list ).map( function ( code ) {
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
			replaceContent( stateHolder, [ field( 'ctlab-state', __( 'State', 'qasim-checkout-test-lab-for-woocommerce' ), control ) ] );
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

		return step( 2, __( 'Who is buying?', 'qasim-checkout-test-lab-for-woocommerce' ), [
			el( 'fieldset', { className: 'ctlab-who' }, [
				el( 'legend', { className: 'screen-reader-text', text: __( 'Test customer', 'qasim-checkout-test-lab-for-woocommerce' ) } ),
				el( 'p', {}, [
					el( 'input', { type: 'radio', id: 'ctlab-who-me', name: 'ctlab-who', value: 'me', checked: true } ),
					/* translators: %s: the current user's name. */
					el( 'label', { 'for': 'ctlab-who-me', text: sprintf( __( 'Me: %s', 'qasim-checkout-test-lab-for-woocommerce' ), data.me.label ) } )
				] )
			] ),
			el( 'div', { className: 'ctlab-address' }, [
				field( 'ctlab-country', __( 'Country', 'qasim-checkout-test-lab-for-woocommerce' ), country ),
				stateHolder,
				field( 'ctlab-postcode', __( 'Postcode', 'qasim-checkout-test-lab-for-woocommerce' ), postcode )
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
			el( 'summary', { text: __( 'More options', 'qasim-checkout-test-lab-for-woocommerce' ) } ),
			checkbox( 'ctlab-keep-stock', __( 'Leave stock unchanged', 'qasim-checkout-test-lab-for-woocommerce' ), state.keepStock, function ( checked ) {
				state.keepStock = checked;
				saveSettings( { keep_stock: checked } );
			} ),
			checkbox( 'ctlab-send-emails', __( 'Send order emails', 'qasim-checkout-test-lab-for-woocommerce' ), state.sendEmails, function ( checked ) {
				state.sendEmails = checked;
				saveSettings( { send_emails: checked } );
			} ),
			field( 'ctlab-auto-remove-run', __( 'Remove test orders after', 'qasim-checkout-test-lab-for-woocommerce' ), autoRemoveSelect( 'ctlab-auto-remove-run' ) ),
			checkbox( 'ctlab-help-link', __( 'Show developer links', 'qasim-checkout-test-lab-for-woocommerce' ), state.showHelpLink, function ( checked ) {
				state.showHelpLink = checked;
				drawFooter();
				developerCard.hidden = ! checked;
				saveSettings( { show_help_link: checked } );
			} )
		] );

		return step( 3, __( 'What should the payment do?', 'qasim-checkout-test-lab-for-woocommerce' ), [
			el( 'div', { className: 'ctlab-groups' }, groups ),
			help,
			more
		] );
	}

	/* ----- Buttons ----- */

	var startMessage = el( 'div', { className: 'ctlab-start-message' } );
	var previewHolder = el( 'div', { className: 'ctlab-preview-holder' } );

	function itemsPayload( items ) {
		return items.map( function ( item ) {
			return { product_id: item.product_id, variation_id: item.variation_id, qty: item.qty };
		} );
	}

	/**
	 * Create a test and open the checkout. Used by Start and by "Run this exact cart".
	 *
	 * @param {Object} choices items, coupon, customer.
	 * @param {Element} button Button to disable while working.
	 * @param {Element} messageArea Where an error is shown.
	 */
	function startTest( choices, button, messageArea ) {
		if ( state.busy ) {
			return;
		}
		if ( ! choices.items.length ) {
			announce( __( 'Add a product first.', 'qasim-checkout-test-lab-for-woocommerce' ) );
			return;
		}
		state.busy = true;
		button.disabled = true;
		clear( messageArea );
		announce( __( 'Starting the test…', 'qasim-checkout-test-lab-for-woocommerce' ) );
		apiFetch( {
			path: '/ctlab/v1/session',
			method: 'POST',
			data: {
				items: choices.items,
				coupon: choices.coupon,
				customer: choices.customer,
				result: state.result,
				keep_stock: state.keepStock,
				send_emails: state.sendEmails
			}
		} ).then( function ( response ) {
			announce( __( 'Opening the checkout…', 'qasim-checkout-test-lab-for-woocommerce' ) );
			window.location.assign( response.start_url );
		} ).catch( function ( error ) {
			state.busy = false;
			button.disabled = false;
			messageArea.appendChild( noticeBox( 'error', errorMessage( error ) ) );
			announce( errorMessage( error ) );
		} );
	}

	function currentChoices() {
		return {
			items: itemsPayload( state.items ),
			coupon: state.coupon,
			customer: { country: state.country, state: state.state, postcode: state.postcode }
		};
	}

	function actions() {
		previewButton = el( 'button', {
			type: 'button',
			className: 'button',
			text: __( 'Preview what the customer sees', 'qasim-checkout-test-lab-for-woocommerce' ),
			disabled: ! state.items.length,
			onClick: runPreview
		} );

		startButton = el( 'button', {
			type: 'button',
			className: 'button button-primary',
			text: __( 'Start test checkout', 'qasim-checkout-test-lab-for-woocommerce' ),
			disabled: ! state.items.length,
			onClick: function () {
				startTest( currentChoices(), startButton, startMessage );
			}
		} );

		return el( 'div', { className: 'ctlab-actions' }, [
			el( 'div', { className: 'ctlab-actions__buttons' }, [ previewButton, startButton ] ),
			el( 'p', { className: 'description', text: __( 'Starting a test replaces your own cart. A test lasts for one order or 30 minutes.', 'qasim-checkout-test-lab-for-woocommerce' ) } ),
			startMessage,
			previewHolder
		] );
	}

	/* ----- Preview ----- */

	var PREVIEW_STATUS = {
		shown: { icon: '✓', label: __( 'OK', 'qasim-checkout-test-lab-for-woocommerce' ), css: 'pass' },
		hidden: { icon: '✕', label: __( 'NO', 'qasim-checkout-test-lab-for-woocommerce' ), css: 'fail' }
	};

	function runPreview() {
		var choices = currentChoices();
		var request = {
			items: choices.items,
			coupon: choices.coupon,
			address: { country: state.country, state: state.state, postcode: state.postcode, city: '' }
		};
		if ( ! request.items.length ) {
			announce( __( 'Add a product first.', 'qasim-checkout-test-lab-for-woocommerce' ) );
			return;
		}
		previewButton.disabled = true;
		replaceContent( previewHolder, [ el( 'p', { className: 'ctlab-checking', text: __( 'Working out what your customer would see…', 'qasim-checkout-test-lab-for-woocommerce' ) } ) ] );
		announce( __( 'Working out what your customer would see…', 'qasim-checkout-test-lab-for-woocommerce' ) );
		apiFetch( { path: '/ctlab/v1/preview', method: 'POST', data: request } ).then( function ( response ) {
			previewButton.disabled = false;
			drawPreview( response, choices );
			var shown = response.shipping.methods.filter( function ( method ) {
				return 'shown' === method.status;
			} ).length;
			/* translators: 1: number of shipping methods shown, 2: total. */
			announce( sprintf( _n( 'Preview ready. %1$d shipping method shows. Total %2$s.', 'Preview ready. %1$d shipping methods show. Total %2$s.', shown, 'qasim-checkout-test-lab-for-woocommerce' ), shown, response.summary.total_amount ) );
		} ).catch( function ( error ) {
			previewButton.disabled = false;
			replaceContent( previewHolder, [ noticeBox( 'error', errorMessage( error ) ) ] );
			announce( errorMessage( error ) );
		} );
	}

	function previewRow( method, words ) {
		var info = PREVIEW_STATUS[ method.status ] || PREVIEW_STATUS.hidden;
		var detail = 'shown' === method.status ? ( method.rate_text || words.shown ) : ( method.reason || words.hidden );
		var children = [
			el( 'span', { className: 'ctlab-badge ctlab-badge--' + info.css }, [
				el( 'span', { 'aria-hidden': 'true', text: info.icon + ' ' } ),
				info.label
			] ),
			el( 'strong', { className: 'ctlab-row__title', text: method.title } ),
			el( 'span', { className: 'ctlab-row__detail', text: detail } )
		];
		if ( 'shown' === method.status && method.reason ) {
			// A shown method with a warning, such as Bank transfer without account details.
			children.push( el( 'span', { className: 'ctlab-row__warning', text: method.reason } ) );
		}
		if ( method.fix_url ) {
			children.push( el( 'a', {
				className: 'button button-small ctlab-row__fix',
				href: method.fix_url,
				/* translators: %s: shipping or payment method name. */
				'aria-label': sprintf( __( 'Fix: %s', 'qasim-checkout-test-lab-for-woocommerce' ), method.title ),
				text: method.fix_label || __( 'Fix', 'qasim-checkout-test-lab-for-woocommerce' )
			} ) );
		}
		return el( 'li', { className: 'ctlab-row ctlab-row--' + method.status }, children );
	}

	function zoneLine( zone ) {
		if ( ! zone ) {
			return null;
		}
		var text = zone.position
			/* translators: 1: shipping zone name, 2: its position in the zone list. */
			? sprintf( __( 'Shipping zone: "%1$s" (number %2$d in your zone list)', 'qasim-checkout-test-lab-for-woocommerce' ), zone.name, zone.position )
			/* translators: %s: shipping zone name. */
			: sprintf( __( 'Shipping zone: "%s"', 'qasim-checkout-test-lab-for-woocommerce' ), zone.name );
		return el( 'p', { className: 'description', text: text } );
	}

	function drawPreview( response, choices ) {
		var summary = response.summary;
		var shipping = response.shipping;
		var place = summary.state_text ? summary.country_text + ', ' + summary.state_text : summary.country_text;
		var runMessage = el( 'div', { className: 'ctlab-start-message' } );
		var copyArea = el( 'div', { className: 'ctlab-copy-area' } );
		var children = [
			el( 'h2', { text: __( 'What your customer would see', 'qasim-checkout-test-lab-for-woocommerce' ) } ),
			el( 'p', { className: 'ctlab-preview__summary', text: place + ' | ' + summary.items_text + ' | ' + summary.total_amount } )
		];

		if ( response.notes.length ) {
			children.push( el( 'div', { className: 'notice notice-info inline' }, response.notes.map( function ( note ) {
				return el( 'p', { text: note } );
			} ) ) );
		}

		// Shipping.
		children.push( el( 'h3', { text: __( 'Shipping', 'qasim-checkout-test-lab-for-woocommerce' ) } ) );
		children.push( zoneLine( shipping.zone ) );
		if ( shipping.reason ) {
			children.push( el( 'ul', { className: 'ctlab-rows' }, [ previewRow( {
				title: 'no_shipping_needed' === shipping.reason_code ? __( 'No shipping needed', 'qasim-checkout-test-lab-for-woocommerce' ) : __( 'No shipping method', 'qasim-checkout-test-lab-for-woocommerce' ),
				status: 'no_shipping_needed' === shipping.reason_code ? 'shown' : 'hidden',
				reason: shipping.reason,
				rate_text: shipping.reason,
				fix_url: shipping.fix_url,
				fix_label: shipping.fix_label
			}, {} ) ] ) );
		}
		if ( shipping.methods.length ) {
			children.push( el( 'ul', { className: 'ctlab-rows' }, shipping.methods.map( function ( method ) {
				return previewRow( method, { shown: '', hidden: '' } );
			} ) ) );
		}
		response.attribution.forEach( function ( item ) {
			/* translators: %s: plugin or theme folder names. */
			children.push( el( 'p', { className: 'description', text: sprintf( __( 'Code from these plugins or themes can change shipping methods: %s.', 'qasim-checkout-test-lab-for-woocommerce' ), item.sources.join( ', ' ) ) } ) );
		} );
		if ( summary.taxes_on ) {
			children.push( el( 'p', { className: 'description', text: __( 'Shipping prices are shown before tax.', 'qasim-checkout-test-lab-for-woocommerce' ) } ) );
		}

		// Payment (limited mode).
		children.push( el( 'h3', { text: __( 'Payment', 'qasim-checkout-test-lab-for-woocommerce' ) } ) );
		children.push( el( 'div', { className: 'notice notice-warning inline' }, [ el( 'p', { text: __( 'Preview cannot test payment methods, so it lists the ones that are switched on.', 'qasim-checkout-test-lab-for-woocommerce' ) } ) ] ) );
		children.push( el( 'ul', { className: 'ctlab-rows' }, response.payment.methods.map( function ( method ) {
			return previewRow( method, { shown: __( 'Switched on', 'qasim-checkout-test-lab-for-woocommerce' ), hidden: '' } );
		} ) ) );

		// Totals.
		children.push( el( 'p', { className: 'ctlab-preview__total', text: sprintf(
			/* translators: 1: items amount, 2: shipping amount, 3: tax amount, 4: total. */
			__( 'Total: items %1$s + shipping %2$s + tax %3$s = %4$s', 'qasim-checkout-test-lab-for-woocommerce' ),
			summary.items_amount, summary.shipping_amount, summary.tax_amount, summary.total_amount
		) } ) );
		if ( summary.taxes_on ) {
			children.push( el( 'p', { className: 'description', text: __( 'Tax on shipping, if any, is added at checkout.', 'qasim-checkout-test-lab-for-woocommerce' ) } ) );
		}

		var copyButton = el( 'button', {
			type: 'button',
			className: 'button',
			text: __( 'Copy report', 'qasim-checkout-test-lab-for-woocommerce' ),
			onClick: function () {
				copyReport( buildReport( response ), copyArea );
			}
		} );
		var runButton = el( 'button', {
			type: 'button',
			className: 'button',
			text: __( 'Run this exact cart as a test order', 'qasim-checkout-test-lab-for-woocommerce' ),
			onClick: function () {
				startTest( choices, runButton, runMessage );
			}
		} );
		children.push( el( 'div', { className: 'ctlab-actions__buttons' }, [ copyButton, runButton ] ) );
		children.push( copyArea );
		children.push( runMessage );

		replaceContent( previewHolder, [ el( 'section', { className: 'ctlab-preview', 'aria-label': __( 'Preview', 'qasim-checkout-test-lab-for-woocommerce' ) }, children ) ] );
	}

	/**
	 * Plain-text report with no personal data: versions, setup, country and state, methods.
	 *
	 * @param {Object} response Preview response.
	 * @return {string} Report.
	 */
	function buildReport( response ) {
		var env = data.env || {};
		var summary = response.summary;
		var lines = [
			'Checkout Test Lab report',
			'Plugin ' + env.plugin + ' | WordPress ' + env.wp + ' | WooCommerce ' + env.wc + ' | PHP ' + env.php,
			'Checkout: ' + data.checkoutType + ' | Order storage: ' + env.storage + ' | Theme: ' + env.theme,
			'Scenario: ' + summary.country_text + ( summary.state_text ? ', ' + summary.state_text : '' ),
			'',
			'Shipping' + ( response.shipping.zone ? ' (zone "' + response.shipping.zone.name + '")' : '' ) + ':'
		];
		if ( response.shipping.reason ) {
			lines.push( '- ' + response.shipping.reason_code + ': ' + response.shipping.reason );
		}
		response.shipping.methods.forEach( function ( method ) {
			lines.push( '- ' + ( 'shown' === method.status ? 'OK ' : 'NO ' ) + method.title + ': ' + ( 'shown' === method.status ? method.rate_text : method.reason_code + ' - ' + method.reason ) );
		} );
		response.attribution.forEach( function ( item ) {
			lines.push( '- code that can change shipping: ' + item.sources.join( ', ' ) );
		} );
		lines.push( '', 'Payment (not simulated; switched on or not):' );
		response.payment.methods.forEach( function ( method ) {
			lines.push( '- ' + ( 'shown' === method.status ? 'ON ' : 'NO ' ) + method.title + ( method.reason_code ? ': ' + method.reason_code + ' - ' + method.reason : '' ) );
		} );
		if ( response.notes.length ) {
			lines.push( '', 'Notes:' );
			response.notes.forEach( function ( note ) {
				lines.push( '- ' + note );
			} );
		}
		return lines.join( '\n' );
	}

	function copyReport( text, area ) {
		function showText() {
			var box = el( 'textarea', { className: 'large-text code', rows: 10, readonly: true, 'aria-label': __( 'Report text', 'qasim-checkout-test-lab-for-woocommerce' ) } );
			box.value = text;
			replaceContent( area, [ el( 'p', { text: __( 'Your browser blocked copying. Select this text and copy it.', 'qasim-checkout-test-lab-for-woocommerce' ) } ), box ] );
			box.focus();
			box.select();
		}
		try {
			if ( window.navigator && window.navigator.clipboard && window.navigator.clipboard.writeText ) {
				window.navigator.clipboard.writeText( text ).then( function () {
					replaceContent( area, [ el( 'p', { className: 'ctlab-copied', text: __( 'Report copied. It has no names, emails, addresses or postcodes.', 'qasim-checkout-test-lab-for-woocommerce' ) } ) ] );
					announce( __( 'Report copied.', 'qasim-checkout-test-lab-for-woocommerce' ) );
				} ).catch( showText );
				return;
			}
		} catch ( e ) {
			// Fall through to showing the text.
		}
		showText();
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
	var PASSED_KEY = 'ctlab.passedOpen';

	function runCheck() {
		checkLoaded = true;
		recheckButton.disabled = true;
		replaceContent( checkBody, [ el( 'p', { className: 'ctlab-checking', text: __( 'Checking…', 'qasim-checkout-test-lab-for-woocommerce' ) } ) ] );
		announce( __( 'Checking…', 'qasim-checkout-test-lab-for-woocommerce' ) );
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
		var parts = [
			el( 'p', { className: 'ctlab-check__head' }, [ badge( check.status ), ' ', el( 'strong', { text: check.title } ) ] )
		];
		if ( 'pass' === check.status ) {
			// Passed checks stay compact: one short line.
			if ( check.meaning ) {
				parts.push( el( 'p', { className: 'ctlab-check__text', text: check.meaning } ) );
			}
			return el( 'li', { className: 'ctlab-check ctlab-check--pass ctlab-check--compact' }, parts );
		}
		if ( check.meaning ) {
			parts.push( el( 'p', { className: 'ctlab-check__text' }, [ el( 'span', { className: 'ctlab-check__label', text: __( 'What it means:', 'qasim-checkout-test-lab-for-woocommerce' ) } ), ' ' + check.meaning ] ) );
		}
		if ( check.action ) {
			parts.push( el( 'p', { className: 'ctlab-check__text' }, [ el( 'span', { className: 'ctlab-check__label', text: __( 'What to do:', 'qasim-checkout-test-lab-for-woocommerce' ) } ), ' ' + check.action ] ) );
		}
		if ( check.fix_url ) {
			parts.push( el( 'p', {}, [ el( 'a', {
				className: 'button',
				href: check.fix_url,
				/* translators: %s: check title. */
				'aria-label': sprintf( __( 'Fix: %s', 'qasim-checkout-test-lab-for-woocommerce' ), check.title ),
				text: check.fix_label || __( 'Fix', 'qasim-checkout-test-lab-for-woocommerce' )
			} ) ] ) );
		}
		return el( 'li', { className: 'ctlab-check ctlab-check--' + check.status }, parts );
	}

	function passedGroup( passed ) {
		var open = 'closed' !== storageGet( PASSED_KEY, 'open' );
		var list = el( 'ul', { className: 'ctlab-checks', id: 'ctlab-passed-list', hidden: ! open }, passed.map( checkItem ) );
		var toggle = el( 'button', {
			type: 'button',
			className: 'button-link ctlab-passed__toggle',
			'aria-expanded': open ? 'true' : 'false',
			'aria-controls': 'ctlab-passed-list',
			text: open ? __( 'Hide passed checks', 'qasim-checkout-test-lab-for-woocommerce' ) : __( 'Show passed checks', 'qasim-checkout-test-lab-for-woocommerce' ),
			onClick: function () {
				open = list.hidden;
				list.hidden = ! open;
				toggle.setAttribute( 'aria-expanded', open ? 'true' : 'false' );
				toggle.textContent = open ? __( 'Hide passed checks', 'qasim-checkout-test-lab-for-woocommerce' ) : __( 'Show passed checks', 'qasim-checkout-test-lab-for-woocommerce' );
				storageSet( PASSED_KEY, open ? 'open' : 'closed' );
			}
		} );
		return el( 'section', { className: 'ctlab-passed' }, [
			el( 'div', { className: 'ctlab-passed__head' }, [
				/* translators: %d: number of checks that passed. */
				el( 'h3', { text: sprintf( __( 'Working well (%d)', 'qasim-checkout-test-lab-for-woocommerce' ), passed.length ) } ),
				toggle
			] ),
			list
		] );
	}

	function drawCheck( response ) {
		var byStatus = { fail: [], warn: [], info: [], pass: [] };
		response.checks.forEach( function ( check ) {
			( byStatus[ check.status ] || byStatus.info ).push( check );
		} );
		var problems = byStatus.fail.concat( byStatus.warn, byStatus.info );
		var children = [
			el( 'p', { className: 'ctlab-verdict ctlab-verdict--' + response.status }, [ badge( response.status ), ' ', el( 'strong', { text: response.verdict } ) ] ),
			/* translators: %s: date and time. */
			el( 'p', { className: 'description', text: sprintf( __( 'Last checked %s', 'qasim-checkout-test-lab-for-woocommerce' ), response.checked_at_text ) } )
		];
		if ( response.changed.length ) {
			children.push( el( 'p', { className: 'ctlab-changed', text: __( 'Changed since last check:', 'qasim-checkout-test-lab-for-woocommerce' ) + ' ' + response.changed.join( '; ' ) + '.' } ) );
		}
		if ( problems.length ) {
			children.push( el( 'ul', { className: 'ctlab-checks' }, problems.map( checkItem ) ) );
		}
		if ( byStatus.pass.length ) {
			children.push( passedGroup( byStatus.pass ) );
		}
		replaceContent( checkBody, children );
	}

	function checkPanel() {
		recheckButton = el( 'button', {
			type: 'button',
			className: 'button button-primary',
			text: __( 'Recheck', 'qasim-checkout-test-lab-for-woocommerce' ),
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
		replaceContent( ordersBody, [ el( 'p', { text: __( 'Loading test orders…', 'qasim-checkout-test-lab-for-woocommerce' ) } ) ] );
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
			children.push( el( 'p', { className: 'ctlab-empty', text: __( 'No test orders yet. Run your first test on the Test checkout tab.', 'qasim-checkout-test-lab-for-woocommerce' ) } ) );
		} else {
			children.push( deleteArea() );
			children.push( ordersTable() );
			if ( ordersState.pages > 1 ) {
				children.push( pager() );
			}
		}

		children.push( field( 'ctlab-auto-remove-orders', __( 'Remove test orders after', 'qasim-checkout-test-lab-for-woocommerce' ), autoRemoveSelect( 'ctlab-auto-remove-orders' ) ) );
		replaceContent( ordersBody, children );
	}

	// The order status each result normally ends in, when its name differs from the result's own label.
	var NORMAL_STATUS = {
		failed: __( 'Failed', 'qasim-checkout-test-lab-for-woocommerce' )
	};

	/**
	 * The chosen result, plus the real order status only when it is not the normal outcome of that result
	 * (for example a download-only order that WooCommerce completes).
	 *
	 * @param {Object} order Order row.
	 * @return {string} Text.
	 */
	function resultText( order ) {
		if ( ! order.result ) {
			return order.status;
		}
		var chosen = data.results.filter( function ( result ) {
			return result.label.toLocaleLowerCase() === order.result.toLocaleLowerCase();
		} )[ 0 ];
		var normal = ( chosen && NORMAL_STATUS[ chosen.slug ] ) || order.result;
		if ( normal.toLocaleLowerCase() === order.status.toLocaleLowerCase() ) {
			return order.result;
		}
		/* translators: 1: result chosen for the test, 2: order status name. */
		return sprintf( __( '%1$s (order status: %2$s)', 'qasim-checkout-test-lab-for-woocommerce' ), order.result, order.status );
	}

	function ordersTable() {
		var head = [
			__( 'Order', 'qasim-checkout-test-lab-for-woocommerce' ),
			__( 'Date', 'qasim-checkout-test-lab-for-woocommerce' ),
			__( 'Result', 'qasim-checkout-test-lab-for-woocommerce' ),
			__( 'Total', 'qasim-checkout-test-lab-for-woocommerce' ),
			__( 'Shipping method', 'qasim-checkout-test-lab-for-woocommerce' )
		];
		return el( 'table', { className: 'widefat striped ctlab-orders-table' }, [
			el( 'thead', {}, [ el( 'tr', {}, head.map( function ( label ) {
				return el( 'th', { scope: 'col', text: label } );
			} ) ) ] ),
			el( 'tbody', {}, ordersState.items.map( function ( order ) {
				return el( 'tr', {}, [
					el( 'td', { 'data-colname': head[ 0 ] }, [ el( 'a', { href: order.edit_url, text: '#' + order.number } ) ] ),
					el( 'td', { 'data-colname': head[ 1 ], text: order.date } ),
					el( 'td', { 'data-colname': head[ 2 ], text: resultText( order ) } ),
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
				text: __( 'Previous page', 'qasim-checkout-test-lab-for-woocommerce' ),
				disabled: ordersState.page <= 1,
				onClick: function () {
					loadOrders( ordersState.page - 1 );
				}
			} ),
			/* translators: 1: current page, 2: number of pages. */
			el( 'span', { text: ' ' + sprintf( __( 'Page %1$d of %2$d', 'qasim-checkout-test-lab-for-woocommerce' ), ordersState.page, ordersState.pages ) + ' ' } ),
			el( 'button', {
				type: 'button',
				className: 'button',
				text: __( 'Next page', 'qasim-checkout-test-lab-for-woocommerce' ),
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
				text: __( 'Delete all test orders', 'qasim-checkout-test-lab-for-woocommerce' ),
				onClick: drawConfirm
			} ) ] );
		}

		function drawConfirm() {
			var confirmButton = el( 'button', {
				type: 'button',
				className: 'button button-primary',
				text: __( 'Delete test orders', 'qasim-checkout-test-lab-for-woocommerce' ),
				onClick: function () {
					runDelete( area );
				}
			} );
			replaceContent( area, [ el( 'div', { className: 'ctlab-confirm', role: 'alertdialog', 'aria-labelledby': 'ctlab-confirm-text' }, [
				/* translators: %d: number of test orders. */
				el( 'p', { id: 'ctlab-confirm-text', text: sprintf( _n( 'Delete %d test order? Real orders are never touched.', 'Delete %d test orders? Real orders are never touched.', ordersState.total, 'qasim-checkout-test-lab-for-woocommerce' ), ordersState.total ) } ),
				el( 'p', {}, [
					confirmButton,
					' ',
					el( 'button', { type: 'button', className: 'button', text: __( 'Keep them', 'qasim-checkout-test-lab-for-woocommerce' ), onClick: drawButton } )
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
			text.textContent = sprintf( __( 'Deleted %1$d of %2$d', 'qasim-checkout-test-lab-for-woocommerce' ), deleted, total );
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
				announce( sprintf( _n( 'Deleted %d test order.', 'Deleted %d test orders.', deleted, 'qasim-checkout-test-lab-for-woocommerce' ), deleted ) );
				loadOrders( 1 );
			} ).catch( function ( error ) {
				area.appendChild( noticeBox( 'error', errorMessage( error ) ) );
				announce( errorMessage( error ) );
			} );
		}

		replaceContent( area, [ progress, text ] );
		update();
		announce( __( 'Deleting test orders…', 'qasim-checkout-test-lab-for-woocommerce' ) );
		next();
	}

	function ordersPanel() {
		return el( 'div', {}, [ ordersBody ] );
	}

	/* ======================= Tab 4: Help ======================= */

	// Static links only: nothing is fetched or saved here.
	var developerCard;

	function externalLink( href, text, className ) {
		var attrs = { href: href, target: '_blank', rel: 'noopener noreferrer' };
		if ( className ) {
			attrs.className = className;
		}
		return el( 'a', attrs, [
			text,
			el( 'span', { className: 'screen-reader-text', text: ' ' + __( '(opens in a new tab)', 'qasim-checkout-test-lab-for-woocommerce' ) } )
		] );
	}

	function helpCard( title, children, extraClass ) {
		return el( 'section', { className: 'ctlab-helptab__card' + ( extraClass ? ' ' + extraClass : '' ) }, [
			el( 'h3', { text: title } )
		].concat( children ) );
	}

	function helpButtons( links ) {
		return el( 'p', { className: 'ctlab-helptab__actions' }, links );
	}

	function helpPanel() {
		var docsCard = helpCard( __( 'Documentation', 'qasim-checkout-test-lab-for-woocommerce' ), [
			el( 'p', { text: __( 'How it works, installation steps and answers to common questions are on the plugin\'s page on WordPress.org.', 'qasim-checkout-test-lab-for-woocommerce' ) } ),
			helpButtons( [ externalLink( data.docsUrl, __( 'Read the documentation', 'qasim-checkout-test-lab-for-woocommerce' ), 'button button-primary' ) ] )
		] );

		var supportCard = helpCard( __( 'Get help', 'qasim-checkout-test-lab-for-woocommerce' ), [
			el( 'p', { text: __( 'Stuck? Check the FAQ on the plugin\'s page first. If that does not solve it, ask in the support forum and include the text from Preview > Copy report.', 'qasim-checkout-test-lab-for-woocommerce' ) } ),
			helpButtons( [
				externalLink( data.forumUrl, __( 'Open the support forum', 'qasim-checkout-test-lab-for-woocommerce' ), 'button button-primary' )
			] )
		] );

		var versionText = data.version || ( data.env && data.env.plugin ) || '';
		var devChildren = [
			el( 'div', { className: 'ctlab-dev__head' }, [
				el( 'span', { className: 'ctlab-dev__badge', 'aria-hidden': 'true', text: 'MQ' } ),
				el( 'div', { className: 'ctlab-dev__identity' }, [
					el( 'h3', { text: 'Muhammad Qasim' } ),
					el( 'p', { className: 'ctlab-dev__role', text: __( 'WordPress developer', 'qasim-checkout-test-lab-for-woocommerce' ) } )
				] )
			] ),
			el( 'p', { className: 'ctlab-dev__bio', text: __( 'I have built WordPress plugins, themes and WooCommerce integrations for over 10 years. I built Checkout Test Lab so store owners can place safe test orders and find checkout problems without guesswork.', 'qasim-checkout-test-lab-for-woocommerce' ) } ),
			helpButtons( [
				externalLink( data.developerUrl, __( 'View profile on WordPress.org', 'qasim-checkout-test-lab-for-woocommerce' ), 'button' )
			] ),
			el( 'div', { className: 'ctlab-dev__other' }, [
				el( 'p', { className: 'ctlab-dev__other-line' }, [
					__( 'My other free plugin:', 'qasim-checkout-test-lab-for-woocommerce' ) + ' ',
					el( 'strong', {}, [
						externalLink( data.otherPluginUrl, __( 'Qasim PHP Upgrade Check & Guard', 'qasim-checkout-test-lab-for-woocommerce' ) )
					] )
				] ),
				el( 'p', { className: 'ctlab-dev__other-desc', text: __( 'Check which plugins and themes may break before you upgrade PHP.', 'qasim-checkout-test-lab-for-woocommerce' ) } )
			] )
		];
		if ( versionText ) {
			devChildren.push(
				el( 'p', {
					className: 'ctlab-dev__version',
					/* translators: %s: plugin version number. */
					text: sprintf( __( 'Version %s', 'qasim-checkout-test-lab-for-woocommerce' ), versionText )
				} )
			);
		}
		developerCard = el( 'section', { className: 'ctlab-helptab__card ctlab-helptab__card--wide ctlab-dev' }, devChildren );
		developerCard.hidden = ! state.showHelpLink;

		return el( 'div', { className: 'ctlab-helptab' }, [
			el( 'h2', { text: __( 'Help and documentation', 'qasim-checkout-test-lab-for-woocommerce' ) } ),
			el( 'p', { text: __( 'Everything you need to use Checkout Test Lab.', 'qasim-checkout-test-lab-for-woocommerce' ) } ),
			el( 'div', { className: 'ctlab-helptab__grid' }, [ docsCard, supportCard, developerCard ] )
		] );
	}

	/* ======================= Footer and screen ======================= */

	var footerHolder = el( 'div', { className: 'ctlab-footer' } );

	function drawFooter() {
		if ( ! state.showHelpLink ) {
			clear( footerHolder );
			return;
		}
		replaceContent( footerHolder, [ el( 'p', {}, [
			el( 'a', { href: '#help', text: __( 'Stuck? Get help', 'qasim-checkout-test-lab-for-woocommerce' ) } )
		] ) ] );
	}

	function render() {
		// Keep the PHP header (heading, description line, notice marker); build everything after it.
		var heading = app.querySelector( '.wp-header-end' ) || app.querySelector( 'h1' );
		while ( app.lastChild && app.lastChild !== heading ) {
			app.removeChild( app.lastChild );
		}

		var notice = NOTICES[ data.notice ];
		if ( notice ) {
			app.appendChild( noticeBox( notice[ 0 ], notice[ 1 ] ) );
		}

		var nav = el( 'nav', { className: 'nav-tab-wrapper', 'aria-label': __( 'Checkout Test Lab sections', 'qasim-checkout-test-lab-for-woocommerce' ) } );
		TABS.forEach( function ( tab ) {
			tabLinks[ tab.id ] = el( 'a', { href: '#' + tab.id, className: 'nav-tab', text: tab.label } );
			nav.appendChild( tabLinks[ tab.id ] );
		} );
		app.appendChild( nav );

		panels.run = el( 'div', { className: 'ctlab-panel', id: 'ctlab-panel-run' }, [ runPanel() ] );
		panels.check = el( 'div', { className: 'ctlab-panel', id: 'ctlab-panel-check' }, [ checkPanel() ] );
		panels.orders = el( 'div', { className: 'ctlab-panel', id: 'ctlab-panel-orders' }, [ ordersPanel() ] );
		panels.help = el( 'div', { className: 'ctlab-panel', id: 'ctlab-panel-help' }, [ helpPanel() ] );
		app.appendChild( panels.run );
		app.appendChild( panels.check );
		app.appendChild( panels.orders );
		app.appendChild( panels.help );

		drawFooter();
		app.appendChild( footerHolder );
		app.appendChild( live );

		window.addEventListener( 'hashchange', function () {
			showTab( currentTab() );
		} );
		showTab( currentTab() );
	}

	render();

	// Tabs and loaded results change the page height without a reload. WordPress measures the page once to
	// decide whether to pin its admin menu, so tell it to measure again (the same 'wp-pin-menu' event core's
	// widgets screen sends). Without this a long menu can stay pinned on a short tab and the page stops scrolling.
	if ( 'ResizeObserver' in window ) {
		var pinQueued = false;
		new window.ResizeObserver( function () {
			if ( pinQueued ) {
				return;
			}
			pinQueued = true;
			window.requestAnimationFrame( function () {
				pinQueued = false;
				document.dispatchEvent( new window.Event( 'wp-pin-menu' ) );
			} );
		} ).observe( app );
	}
}() );
