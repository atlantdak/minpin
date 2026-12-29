/**
 * Editor side of the catalogue blocks. Plain script, no build step. Every setting, its label and
 * its choices come from CatalogSchema (PHP) in window.minpinCatalog, so a new setting needs nothing
 * here; the preview is the HTML of the server.
 */
( function ( wp, catalog, formData ) {
	'use strict';

	if ( ! wp || ! wp.blocks || ! wp.blockEditor || ! wp.serverSideRender || ! catalog ) {
		return;
	}

	var el = wp.element.createElement;
	var ui = wp.components;
	var texts = catalog.texts;
	var lists = {
		services: formData.services || [],
		employees: formData.employees || [],
		locations: formData.locations || [],
		categories: catalog.categories,
	};

	function missing( id ) {
		return texts.missing.replace( '%s', id );
	}

	/** Records are chosen by name; two with one name get their id added. */
	function namesOf( list ) {
		var count = {};
		list.forEach( function ( item ) {
			count[ item.label ] = ( count[ item.label ] || 0 ) + 1;
		} );
		return list.map( function ( item ) {
			return { value: item.value, name: count[ item.label ] > 1 ? item.label + ' (#' + item.value + ')' : item.label };
		} );
	}

	function find( list, key, wanted ) {
		return list.filter( function ( item ) {
			return item[ key ] === wanted;
		} )[ 0 ];
	}

	function recordsControl( field, value, onChange ) {
		var names = namesOf( lists[ field.source ] );
		var chosen = value.map( function ( id ) {
			var item = find( names, 'value', id );
			return { id: id, name: item ? item.name : missing( id ) };
		} );
		return el( ui.FormTokenField, {
			__nextHasNoMarginBottom: true,
			__next40pxDefaultSize: true,
			__experimentalExpandOnFocus: true,
			__experimentalShowHowTo: false,
			label: field.label,
			value: chosen.map( function ( item ) {
				return item.name;
			} ),
			suggestions: names.map( function ( item ) {
				return item.name;
			} ),
			onChange: function ( tokens ) {
				onChange(
					tokens
						.map( function ( name ) {
							var item = find( chosen, 'name', name );
							var other = find( names, 'name', name );
							return item ? item.id : other && other.value;
						} )
						.filter( Boolean )
				);
			},
		} );
	}

	function recordControl( common, field, value, onChange ) {
		var options = [ { value: '0', label: texts.none } ].concat(
			namesOf( lists[ field.source ] ).map( function ( item ) {
				return { value: String( item.value ), label: item.name };
			} )
		);
		if ( value && ! find( options, 'value', String( value ) ) ) {
			options.push( { value: String( value ), label: missing( value ) } );
		}
		return el( ui.SelectControl, Object.assign( common, {
			__next40pxDefaultSize: true,
			value: String( value ),
			options: options,
			onChange: function ( next ) {
				onChange( parseInt( next, 10 ) );
			},
		} ) );
	}

	function control( field, value, onChange ) {
		var common = { __nextHasNoMarginBottom: true, label: field.label, help: field.help || undefined, onChange: onChange };
		switch ( field.type ) {
			case 'toggle':
				return el( ui.ToggleControl, Object.assign( common, { checked: value } ) );
			case 'select':
				return el( ui.SelectControl, Object.assign( common, { __next40pxDefaultSize: true, value: value, options: field.options } ) );
			case 'number':
				return el( ui.RangeControl, Object.assign( common, { __next40pxDefaultSize: true, value: value, min: field.min, max: field.max } ) );
			case 'record':
				return recordControl( common, field, value, onChange );
			case 'records':
				return el(
					'div',
					null,
					recordsControl( field, value, onChange ),
					el( 'p', { style: { margin: '4px 0 0', fontSize: '12px', color: '#757575' } }, field.help )
				);
			default:
				return el( ui.TextControl, Object.assign( common, { __next40pxDefaultSize: true, value: value } ) );
		}
	}

	function isShown( field, attributes ) {
		return Object.keys( field.when ).every( function ( name ) {
			return field.when[ name ].indexOf( attributes[ name ] ) >= 0;
		} );
	}

	function panels( fields, props ) {
		return Object.keys( catalog.panels ).map( function ( panel, i ) {
			var own = fields.filter( function ( field ) {
				return field.panel === panel && isShown( field, props.attributes );
			} );
			return el(
				ui.PanelBody,
				{ key: panel, title: catalog.panels[ panel ], initialOpen: i === 0 },
				own.map( function ( field ) {
					return el(
						ui.PanelRow,
						{ key: field.name, className: 'minpin-catalog-setting' },
						el(
							'div',
							{ style: { width: '100%' } },
							control( field, props.attributes[ field.name ], function ( value ) {
								var patch = {};
								patch[ field.name ] = value;
								props.setAttributes( patch );
							} )
						)
					);
				} )
			);
		} );
	}

	function Empty() {
		return el( ui.Placeholder, { icon: 'calendar-alt', label: catalog.brand, instructions: texts.empty } );
	}

	catalog.blocks.forEach( function ( block ) {
		wp.blocks.registerBlockType( block.name, {
			edit: function ( props ) {
				return el(
					'div',
					wp.blockEditor.useBlockProps(),
					el(
						wp.blockEditor.InspectorControls,
						null,
						! catalog.hasPage && props.attributes.show_button
							? el( ui.Notice, { status: 'warning', isDismissible: false }, texts.noPage )
							: null,
						panels( block.fields, props )
					),
					el(
						ui.Disabled,
						null,
						el( wp.serverSideRender, {
							block: block.name,
							attributes: props.attributes,
							skipBlockSupportAttributes: true,
							EmptyResponsePlaceholder: Empty,
						} )
					)
				);
			},
			save: function () {
				return null;
			},
		} );
	} );
} )( window.wp, window.minpinCatalog, window.minpinBookingBlock || {} );
