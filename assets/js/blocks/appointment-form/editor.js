/**
 * Editor registration for minpin/appointment-form.
 *
 * Plain script (no build step): the block is server-rendered via
 * AppointmentFormShortcode::render() (render_callback in block.json's PHP
 * registration), so the editor needs a live preview (preview.js) and a settings
 * panel — `save` returns null.
 *
 * The panel's option lists come from window.minpinBookingBlock, printed inline by
 * BookingBlockEditorData (PHP) when the block editor loads.
 */
( function ( wp ) {
	'use strict';

	if ( ! wp || ! wp.blocks || ! wp.element || ! wp.blockEditor || ! wp.components ) {
		return;
	}

	var el = wp.element.createElement;
	var Fragment = wp.element.Fragment;
	var __ = wp.i18n.__;
	var sprintf = wp.i18n.sprintf;
	var useBlockProps = wp.blockEditor.useBlockProps;
	var InspectorControls = wp.blockEditor.InspectorControls;
	var InspectorAdvanced = wp.blockEditor.InspectorAdvancedControls;
	var PanelBody = wp.components.PanelBody;
	var SelectControl = wp.components.SelectControl;
	var TextControl = wp.components.TextControl;
	var ToggleControl = wp.components.ToggleControl;
	var Button = wp.components.Button;
	var ColorPalette = wp.components.ColorPalette;
	var BaseControl = wp.components.BaseControl;

	var data = window.minpinBookingBlock || {};
	var lists = {
		presets: data.presets || [],
		categories: data.categories || [],
		services: data.services || [],
		employees: data.employees || [],
		locations: data.locations || [],
	};

	function findLabel( list, value ) {
		for ( var i = 0; i < list.length; i++ ) {
			if ( String( list[ i ].value ) === String( value ) ) {
				return list[ i ].label;
			}
		}
		return null;
	}

	/**
	 * Options for one select: an empty "any" choice first, then the list. A saved
	 * value that is no longer in the list (deleted or unpublished) stays visible as
	 * its own option instead of silently showing the empty choice.
	 */
	function optionsFor( list, emptyLabel, current, missingLabel ) {
		var options = [ { value: '', label: emptyLabel } ].concat(
			list.map( function ( item ) {
				return { value: String( item.value ), label: item.label };
			} )
		);
		if ( current !== undefined && current !== null && current !== '' && findLabel( list, current ) === null ) {
			options.push( { value: String( current ), label: sprintf( missingLabel, current ) } );
		}
		return options;
	}

	function idChange( setAttributes, key ) {
		return function ( value ) {
			var patch = {};
			patch[ key ] = value === '' ? undefined : parseInt( value, 10 );
			setAttributes( patch );
		};
	}

	/** The design the block starts from: that of its layout, or of the default one. */
	function presetDesign( slug ) {
		for ( var i = 0; i < lists.presets.length; i++ ) {
			if ( lists.presets[ i ].value === slug ) {
				return lists.presets[ i ].design || {};
			}
		}
		return slug ? {} : data.defaultDesign || {};
	}

	/** The looks, each with a small sample of its colors. */
	function lookControl( setting, current, pick ) {
		return el(
			BaseControl,
			{ key: setting.name, id: 'minpin-form-look', __nextHasNoMarginBottom: true, help: setting.help },
			el( BaseControl.VisualLabel, null, setting.label ),
			el(
				'div',
				{ role: 'group', 'aria-label': setting.label, style: { display: 'grid', gridTemplateColumns: '1fr 1fr', gap: '8px' } },
				setting.options.filter( function ( option ) {
					return ! option.retired || option.value === current;
				} ).map( function ( option ) {
					var isCurrent = option.value === current;
					var main = option.colors[ 2 ] || 'var(--wp-admin-theme-color)';
					return el(
						Button,
						{
							key: option.value,
							'aria-pressed': isCurrent,
							onClick: function () {
								pick( option.value );
							},
							style: {
								height: 'auto', padding: '6px', flexDirection: 'column', alignItems: 'stretch', gap: '6px', whiteSpace: 'normal', textAlign: 'start',
								boxShadow: 'inset 0 0 0 ' + ( isCurrent ? '2px var(--wp-admin-theme-color)' : '1px #ddd' ),
							},
						},
						el(
							'span',
							{ 'aria-hidden': true, style: { display: 'grid', gap: '4px', padding: '8px', background: option.colors[ 0 ], border: '1px solid #0002' } },
							el( 'span', { style: { width: '60%', height: '4px', background: option.colors[ 1 ] } } ),
							el( 'span', { style: { height: '3px', background: option.colors[ 1 ], opacity: 0.3 } } ),
							el( 'span', { style: { justifySelf: 'end', width: '35%', height: '9px', background: main } } )
						),
						option.label
					);
				} )
			)
		);
	}

	/** One setting of FormDesign::describe(). The block keeps only what differs from its layout. */
	function designControl( setting, own, preset, change ) {
		var value = own[ setting.name ];
		var usual = preset[ setting.name ];
		var common = { key: setting.name, __nextHasNoMarginBottom: true, label: setting.label, help: setting.help };

		if ( setting.type === 'list' ) {
			var chosen = value || usual || [];
			return el(
				Fragment,
				{ key: setting.name },
				setting.options.map( function ( option ) {
					return el( ToggleControl, {
						key: option.value,
						__nextHasNoMarginBottom: true,
						label: option.label,
						checked: chosen.indexOf( option.value ) >= 0,
						onChange: function ( on ) {
							var next = setting.options
								.map( function ( one ) {
									return one.value;
								} )
								.filter( function ( name ) {
									return name === option.value ? on : chosen.indexOf( name ) >= 0;
								} );
							change( setting.name, next.join() === ( usual || [] ).join() ? undefined : next );
						},
					} );
				} ),
				setting.help ? el( 'p', { style: { opacity: 0.7 } }, setting.help ) : null
			);
		}
		if ( setting.name === 'look' ) {
			return lookControl( setting, value || usual || setting.options[ 0 ].value, function ( next ) {
				change( setting.name, next === ( usual || setting.options[ 0 ].value ) ? undefined : next );
			} );
		}
		if ( setting.type === 'color' ) {
			return el(
				BaseControl,
				Object.assign( { id: 'minpin-form-' + setting.name }, common ),
				el( ColorPalette, {
					'aria-label': setting.label,
					value: value || usual,
					onChange: function ( next ) {
						change( setting.name, next || undefined );
					},
				} )
			);
		}
		common.__next40pxDefaultSize = true;
		common.value = value || '';
		common.onChange = function ( next ) {
			change( setting.name, next || undefined );
		};
		if ( setting.type === 'choice' ) {
			var usualLabel = usual ? findLabel( setting.options, usual ) : null;
			common.options = [
				{ value: '', label: usualLabel ? sprintf( __( 'As in the layout (%s)', 'minpin' ), usualLabel ) : __( 'As in the layout', 'minpin' ) },
			].concat( setting.options );
			return el( SelectControl, common );
		}
		common.placeholder = usual || setting.placeholder;
		return el( TextControl, common );
	}

	function designPanels( props ) {
		var own = props.attributes.design || {};
		var preset = presetDesign( props.attributes.preset );
		function change( name, value ) {
			var next = Object.assign( {}, own );
			if ( value === undefined ) {
				delete next[ name ];
			} else {
				next[ name ] = value;
			}
			props.setAttributes( { design: Object.keys( next ).length > 0 ? next : undefined } );
		}
		return [
			[ 'layout', __( 'Look and size', 'minpin' ) ],
			[ 'texts', __( 'Title and field names', 'minpin' ) ],
			[ 'fields', __( 'Hidden choices', 'minpin' ) ],
			[ 'look', __( 'Colors, font and buttons', 'minpin' ) ],
		].map( function ( group ) {
			return el(
				PanelBody,
				{ key: group[ 0 ], title: group[ 1 ], initialOpen: group[ 0 ] === 'layout' },
				( data.design || [] )
					.filter( function ( setting ) {
						return setting.group === group[ 0 ];
					} )
					.map( function ( setting ) {
						return designControl( setting, own, preset, change );
					} )
			);
		} );
	}

	wp.blocks.registerBlockType( 'minpin/appointment-form', {
		icon: 'calendar-alt',
		edit: function ( props ) {
			var attributes = props.attributes;
			var setAttributes = props.setAttributes;

			var blockProps = useBlockProps();

			var defaultPresetLabel = data.defaultPreset
				? sprintf( __( 'Site default (%s)', 'minpin' ), data.defaultPreset )
				: __( 'Site default', 'minpin' );

			var inspector = el(
				InspectorControls,
				{ key: 'inspector' },
				el(
					PanelBody,
					{ title: __( 'Form layout', 'minpin' ), initialOpen: true },
					el( SelectControl, {
						__nextHasNoMarginBottom: true,
						__next40pxDefaultSize: true,
						label: __( 'Layout preset', 'minpin' ),
						help: __( 'Which steps and fields the form shows.', 'minpin' ),
						value: attributes.preset || '',
						options: optionsFor(
							lists.presets,
							defaultPresetLabel,
							attributes.preset,
							__( '%s (not available)', 'minpin' )
						),
						onChange: function ( value ) {
							setAttributes( { preset: value } );
						},
					} )
				),
				designPanels( props ),
				el(
					PanelBody,
					{ title: __( 'Pre-selected choices', 'minpin' ), initialOpen: false },
					el(
						'p',
						{ style: { marginTop: 0 } },
						__( 'Choices made here are already picked when a visitor opens the form.', 'minpin' )
					),
					el( SelectControl, {
						__nextHasNoMarginBottom: true,
						__next40pxDefaultSize: true,
						label: __( 'Category', 'minpin' ),
						value: attributes.category_id !== undefined ? String( attributes.category_id ) : '',
						options: optionsFor(
							lists.categories,
							__( 'All services', 'minpin' ),
							attributes.category_id,
							__( '#%s (not available)', 'minpin' )
						),
						onChange: idChange( setAttributes, 'category_id' ),
					} ),
					el( SelectControl, {
						__nextHasNoMarginBottom: true,
						__next40pxDefaultSize: true,
						label: __( 'Service', 'minpin' ),
						value: attributes.service_id !== undefined ? String( attributes.service_id ) : '',
						options: optionsFor(
							lists.services,
							__( 'Visitor chooses', 'minpin' ),
							attributes.service_id,
							__( '#%s (not available)', 'minpin' )
						),
						onChange: idChange( setAttributes, 'service_id' ),
					} ),
					el( SelectControl, {
						__nextHasNoMarginBottom: true,
						__next40pxDefaultSize: true,
						label: __( 'Employee', 'minpin' ),
						value: attributes.employee_id !== undefined ? String( attributes.employee_id ) : '',
						options: optionsFor(
							lists.employees,
							__( 'Visitor chooses', 'minpin' ),
							attributes.employee_id,
							__( '#%s (not available)', 'minpin' )
						),
						onChange: idChange( setAttributes, 'employee_id' ),
					} ),
					el( SelectControl, {
						__nextHasNoMarginBottom: true,
						__next40pxDefaultSize: true,
						label: __( 'Location', 'minpin' ),
						value: attributes.location_id !== undefined ? String( attributes.location_id ) : '',
						options: optionsFor(
							lists.locations,
							__( 'Visitor chooses', 'minpin' ),
							attributes.location_id,
							__( '#%s (not available)', 'minpin' )
						),
						onChange: idChange( setAttributes, 'location_id' ),
					} )
				),
				el(
					InspectorAdvanced,
					{ key: 'advanced' },
					el( TextControl, {
						__nextHasNoMarginBottom: true,
						__next40pxDefaultSize: true,
						label: __( 'HTML id', 'minpin' ),
						help: __( 'For links to the form, like #book.', 'minpin' ),
						value: attributes.html_id || '',
						onChange: function ( value ) {
							setAttributes( { html_id: value || undefined } );
						},
					} )
				)
			);

			return el( Fragment, null, inspector, el( 'div', blockProps, el( window.minpinFormPreview, { attributes: attributes } ) ) );
		},
		save: function () {
			return null;
		},
	} );
} )( window.wp );
