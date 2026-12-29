/**
 * NoticePulse Bar block — editor.
 *
 * Plain script (no build step): uses the wp.* globals listed in index.asset.php.
 * The block stores only which bar to show; the server draws it (render callback
 * in includes/class-np-blocks.php), so the editor preview is the real bar.
 *
 * @package NoticePulse
 * @since   2.4.0
 */
/* global window */
( function ( wp ) {
	'use strict';

	var el               = wp.element.createElement;
	var __               = wp.i18n.__;
	var useBlockProps    = wp.blockEditor.useBlockProps;
	var Inspector        = wp.blockEditor.InspectorControls;
	var PanelBody        = wp.components.PanelBody;
	var SelectControl    = wp.components.SelectControl;
	var Placeholder      = wp.components.Placeholder;
	var Button           = wp.components.Button;
	var Disabled         = wp.components.Disabled;
	var ServerSideRender = wp.serverSideRender;

	var cfg = window.noticepulseBlock || { bars: [], newUrl: '', listUrl: '', woo: false };

	var TYPE_LABELS = {
		countdown:         __( 'Countdown', 'noticepulse' ),
		marquee:           __( 'Marquee', 'noticepulse' ),
		woo_free_shipping: __( 'Free Shipping', 'noticepulse' )
	};

	function barsFor( type ) {
		return cfg.bars.filter( function ( b ) {
			return ! type || b.type === type;
		} );
	}

	function findBar( id ) {
		for ( var i = 0; i < cfg.bars.length; i++ ) {
			if ( cfg.bars[ i ].id === id ) {
				return cfg.bars[ i ];
			}
		}
		return null;
	}

	function picker( props, bars ) {
		var options = [ { value: 0, label: __( '— Choose a bar —', 'noticepulse' ) } ].concat(
			bars.map( function ( b ) {
				var label = b.name + ' (' + TYPE_LABELS[ b.type ] + ')';
				if ( ! b.active ) {
					/* translators: %s: bar name and type. */
					label = wp.i18n.sprintf( __( '%s — off site-wide', 'noticepulse' ), label );
				}
				return { value: b.id, label: label };
			} )
		);
		return el( SelectControl, {
			label: __( 'Bar to show', 'noticepulse' ),
			value: props.attributes.barId,
			options: options,
			onChange: function ( value ) {
				props.setAttributes( { barId: parseInt( value, 10 ) || 0 } );
			},
			__nextHasNoMarginBottom: true,
			__next40pxDefaultSize: true
		} );
	}

	function Edit( props ) {
		var blockProps = useBlockProps();
		var bars       = barsFor( props.attributes.barType );
		var bar        = findBar( props.attributes.barId );

		var inspector = el(
			Inspector,
			null,
			el(
				PanelBody,
				{ title: __( 'Bar', 'noticepulse' ) },
				picker( props, bars ),
				el( 'p', { className: 'components-base-control__help' },
					__( 'The bar shows here whether or not it is switched on site-wide. Edit its text and design under NoticePulse → All Bars.', 'noticepulse' )
				),
				cfg.listUrl ? el( Button, { variant: 'link', href: cfg.listUrl, target: '_blank' }, __( 'Open All Bars', 'noticepulse' ) ) : null
			)
		);

		if ( ! bar ) {
			return el(
				'div',
				blockProps,
				inspector,
				el(
					Placeholder,
					{
						icon: 'megaphone',
						label: __( 'NoticePulse Bar', 'noticepulse' ),
						instructions: bars.length
							? __( 'Choose which bar to show here.', 'noticepulse' )
							: __( 'You have no countdown, marquee or free-shipping bars yet. Create one in NoticePulse, then come back.', 'noticepulse' )
					},
					bars.length
						? picker( props, bars )
						: el( Button, { variant: 'primary', href: cfg.newUrl, target: '_blank' }, __( 'Create a bar', 'noticepulse' ) )
				)
			);
		}

		return el(
			'div',
			blockProps,
			inspector,
			el( Disabled, null,
				el( ServerSideRender, {
					block: 'noticepulse/bar',
					attributes: { barId: props.attributes.barId, barType: props.attributes.barType },
					skipBlockSupportAttributes: true
				} )
			)
		);
	}

	wp.blocks.registerBlockType( 'noticepulse/bar', {
		edit: Edit,
		save: function () {
			return null;
		}
	} );

	// The free-shipping variation needs WooCommerce.
	if ( ! cfg.woo ) {
		wp.blocks.unregisterBlockVariation( 'noticepulse/bar', 'free-shipping' );
	}
}( window.wp ) );
