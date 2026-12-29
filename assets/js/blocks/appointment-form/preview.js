/**
 * The booking form inside the block editor: the same HTML, styles and script as on the site, with
 * made-up free times, and a switch between its steps. Nothing is booked from here.
 */
( function ( wp ) {
	'use strict';

	if ( ! wp || ! wp.element || ! wp.apiFetch || ! wp.components ) {
		return;
	}

	var el = wp.element.createElement;
	var useState = wp.element.useState;
	var useEffect = wp.element.useEffect;
	var useRef = wp.element.useRef;
	var __ = wp.i18n.__;
	var Button = wp.components.Button;
	var SHARED = 'minpin-appointment-form-shared';

	/** Texts and settings of the form are read from the page, once. */
	function keepShared( html ) {
		var shared = new DOMParser().parseFromString( html, 'text/html' ).getElementById( SHARED );
		if ( shared && ! document.getElementById( SHARED ) ) {
			var script = document.createElement( 'script' );
			script.type = 'application/json';
			script.id = SHARED;
			script.textContent = shared.textContent;
			document.body.appendChild( script );
		}
	}

	function formOf( html ) {
		return new DOMParser().parseFromString( html, 'text/html' ).querySelector( '.minpin-appointment-form' );
	}

	window.minpinFormPreview = function ( props ) {
		var place = useRef( null );
		var stop = useRef( null );
		var drawn = useRef( null );
		var latest = useRef( 0 );
		var html = useState( null );
		var step = useState( 0 );
		var steps = useState( [] );
		var failed = useState( false );
		var key = JSON.stringify( props.attributes );

		useEffect( function () {
			var number = ( latest.current += 1 );
			var timer = setTimeout( function () {
				wp.apiFetch( {
					path: '/wp/v2/block-renderer/minpin/appointment-form?context=edit',
					method: 'POST',
					data: { attributes: props.attributes },
				} ).then( function ( answer ) {
					if ( number === latest.current ) {
						failed[ 1 ]( false );
						html[ 1 ]( answer.rendered );
					}
				} ).catch( function () {
					if ( number === latest.current ) {
						failed[ 1 ]( true );
					}
				} );
			}, html[ 0 ] === null ? 0 : 250 );
			return function () {
				clearTimeout( timer );
			};
		}, [ key ] );

		useEffect( function () {
			if ( html[ 0 ] === null || ! place.current ) {
				return undefined;
			}
			var gone = false;
			keepShared( html[ 0 ] );
			import( window.minpinBookingBlock.script ).then( function ( form ) {
				if ( gone || ! place.current ) {
					return;
				}
				var preview = { step: step[ 0 ], onSteps: steps[ 1 ] };
				if ( drawn.current && drawn.current.html === html[ 0 ] ) {
					form.showPreview( drawn.current.element, preview );
					return;
				}
				var element = formOf( html[ 0 ] );
				if ( ! element ) {
					return;
				}
				var doc = place.current.ownerDocument;
				var copy = doc.importNode( element, false );
				if ( stop.current ) {
					stop.current();
				}
				place.current.replaceChildren( copy );
				stop.current = form.showPreview( copy, preview );
				drawn.current = { html: html[ 0 ], element: copy };
			} ).catch( function () {
				failed[ 1 ]( true );
			} );
			return function () {
				gone = true;
			};
		}, [ html[ 0 ], step[ 0 ] ] );

		useEffect( function () {
			return function () {
				if ( stop.current ) {
					stop.current();
				}
			};
		}, [] );

		var tabs = steps[ 0 ].map( function ( title, i ) {
			return { step: i, label: title };
		} );
		if ( tabs.length > 0 ) {
			tabs.push( { step: 'done', label: __( 'After booking', 'minpin' ) } );
		}

		return el(
			'div',
			null,
			tabs.length > 0
				? el(
					'div',
					{
						role: 'group',
						'aria-label': __( 'Step shown in the editor', 'minpin' ),
						style: { display: 'flex', flexWrap: 'wrap', gap: '4px', justifyContent: 'center', marginBottom: '12px' },
					},
					tabs.map( function ( tab ) {
						return el(
							Button,
							{
								key: tab.step,
								size: 'compact',
								variant: tab.step === step[ 0 ] ? 'primary' : 'tertiary',
								'aria-pressed': tab.step === step[ 0 ],
								onClick: function () {
									step[ 1 ]( tab.step );
								},
							},
							tab.label
						);
					} )
				)
				: null,
			failed[ 0 ] ? el( 'p', { role: 'status' }, __( 'The preview could not be loaded. The form on the site is not affected.', 'minpin' ) ) : null,
			html[ 0 ] === null && ! failed[ 0 ] ? el( 'div', { style: { padding: '3em', textAlign: 'center' } }, el( wp.components.Spinner ) ) : null,
			el( 'div', { ref: place } )
		);
	};
} )( window.wp );
