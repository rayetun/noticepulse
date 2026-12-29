/**
 * NoticePulse — WooCommerce free-shipping bar (live cart updates).
 *
 * The bar's message is a WooCommerce cart fragment (registered server-side), so
 * add-to-cart refreshes it automatically. On the cart and checkout pages,
 * quantity/total changes fire their own events but not a fragment refresh — this
 * bridges those events to one, so the bar stays in sync everywhere.
 *
 * Since 2.4.0 it also applies the bar's per-state settings: hide on an empty
 * cart, and hide (at once or after a delay) when the goal is reached. The
 * current state comes from a hidden .np-woo-state marker that the same cart
 * fragments keep up to date.
 *
 * @package NoticePulse
 * @since   2.3.0
 */
/* global window */

( function () {
	'use strict';

	var $ = window.jQuery;
	if ( ! $ ) { return; }

	$( document.body ).on( 'updated_cart_totals updated_checkout', function () {
		$( document.body ).trigger( 'wc_fragment_refresh' );
	} );

	function setShown( bar, show ) {
		var was = ! bar.hasAttribute( 'data-woo-hidden' );
		if ( show ) {
			bar.removeAttribute( 'data-woo-hidden' );
		} else {
			bar.setAttribute( 'data-woo-hidden', '1' );
		}
		if ( was !== show ) {
			// Lets the core script recompute the page padding for sticky bars.
			window.dispatchEvent( new Event( 'resize' ) );
		}
	}

	function applyStates() {
		document.querySelectorAll( '.np-bar[data-woo-state]' ).forEach( function ( bar ) {
			var id      = bar.getAttribute( 'data-bar-id' );
			var marker  = document.querySelector( '.np-woo-state[data-bar-id="' + id + '"]' );
			var state   = marker ? marker.getAttribute( 'data-state' ) : bar.getAttribute( 'data-woo-state' );
			var empty   = bar.getAttribute( 'data-woo-empty' );
			var reached = bar.getAttribute( 'data-woo-reached' );
			var delay   = parseInt( bar.getAttribute( 'data-woo-delay' ), 10 ) || 5;

			// One timer per bar element: the same bar can be on the page twice
			// (site-wide and in a NoticePulse Bar block).
			if ( 'reached' !== state && bar.npWooTimer ) {
				clearTimeout( bar.npWooTimer );
				bar.npWooTimer = null;
			}

			if ( 'empty' === state && 'hide' === empty ) {
				setShown( bar, false );
			} else if ( 'reached' === state && 'hide' === reached ) {
				setShown( bar, false );
			} else if ( 'reached' === state && 'autohide' === reached ) {
				if ( ! bar.npWooTimer ) {
					setShown( bar, true );
					bar.npWooTimer = setTimeout( function () { setShown( bar, false ); }, delay * 1000 );
				}
			} else {
				setShown( bar, true );
			}
		} );
	}

	$( document.body ).on( 'wc_fragments_refreshed wc_fragments_loaded added_to_cart removed_from_cart', applyStates );
	$( applyStates );

} )();
