/**
 * NoticePulse Admin JS v2.0.0
 *
 * Handles: tab switching, live preview, confirm dialogs,
 * visibility toggle, color pickers, form validation.
 *
 * Fix v2.0.0: initColorPickers() now uses .each() and passes
 * defaultColor per-input from data-default-color attribute.
 * Without defaultColor, WordPress iris initialises the swatch
 * as blank ("Select Color") even when the input has a value.
 *
 * @package NoticePulse
 * @since   2.0.0
 */
/* global noticepulseAdmin, jQuery */

( function ( $ ) {
	'use strict';

	// ── Color pickers ──────────────────────────────────────────────────────────
	//
	// FIX: Previously called wpColorPicker() on all inputs at once without
	// passing defaultColor. WordPress iris uses defaultColor to initialise
	// the colored swatch button. Without it, the button shows "Select Color"
	// with no swatch background regardless of the input's value.
	//
	// Fix: iterate each input individually so we can read its own
	// data-default-color attribute and pass it as defaultColor.
	//
	function initColorPickers() {
		$( '.np-color-picker' ).each( function () {
			var $input       = $( this );
			var defaultColor = $input.data( 'defaultColor' ) || '#ffffff';

			$input.wpColorPicker( {
				defaultColor : defaultColor,
				change       : function () {
					setTimeout( updatePreview, 50 );
					if ( window.npRefreshPreview ) { window.npRefreshPreview(); }
				},
				clear        : function () {
					setTimeout( updatePreview, 50 );
					if ( window.npRefreshPreview ) { window.npRefreshPreview(); }
				},
			} );
		} );
	}

	// ── Live preview ───────────────────────────────────────────────────────────
	function updatePreview() {
		var $preview = $( '#np-live-preview' );
		if ( ! $preview.length ) { return; }

		var bgColor     = $( '[name="bg_color"]' ).val()     || '#1a73e8';
		var textColor   = $( '[name="text_color"]' ).val()   || '#ffffff';
		var btnBgColor  = $( '[name="btn_bg_color"]' ).val() || '#ffffff';
		var btnTxtColor = $( '[name="btn_txt_color"]' ).val()|| '#1a73e8';
		var message     = $( '#np-message' ).val()           || 'Your bar message appears here.';
		var ctaLabel    = $( '[name="cta_label"]' ).val()    || '';
		var btnRadius   = $( '#np-btn-radius' ).val()        || 'rounded';
		var gradEnabled = $( '#np-gradient-toggle' ).is( ':checked' );
		var gradC1      = $( '[name="gradient_color1"]' ).val() || '#6d28d9';
		var gradC2      = $( '[name="gradient_color2"]' ).val() || '#4f46e5';
		var gradAngle   = $( '#np-gradient-angle' ).val()    || 135;
		var gradType    = $( '[name="gradient_type"]:checked' ).val() || 'linear';
		var position    = $( '[name="position"]:checked' ).val() || 'top';

		var radiusMap = { sharp: '0px', rounded: '4px', pill: '50px' };
		var radius    = radiusMap[ btnRadius ] || '4px';
		var plainMsg  = message.replace( /<[^>]+>/g, '' );

		// Background.
		if ( gradEnabled ) {
			var bg = 'radial' === gradType
				? 'radial-gradient(circle,' + gradC1 + ',' + gradC2 + ')'
				: 'linear-gradient(' + gradAngle + 'deg,' + gradC1 + ',' + gradC2 + ')';
			$preview.css( { 'background': bg, 'background-color': '', 'color': textColor } );
		} else {
			$preview.css( { 'background': '', 'background-color': bgColor, 'color': textColor } );
		}

		$( '#np-preview-message' ).text( plainMsg );
		$( '.np-preview-bar__close' ).css( 'color', textColor );
		$( '#np-preview-pos' ).text( 'bottom' === position ? '↓ Bottom' : '↑ Top' );

		if ( ctaLabel ) {
			$( '#np-preview-cta' ).text( ctaLabel ).css( {
				'background-color': btnBgColor,
				'color':            btnTxtColor,
				'border-radius':    radius,
				'display':          'inline-block',
			} );
		} else {
			$( '#np-preview-cta' ).hide();
		}
	}

	// ── Tab switching ──────────────────────────────────────────────────────────
	function initTabs() {
		$( document ).on( 'click', '.np-tab-btn', function () {
			var tab = $( this ).data( 'tab' );

			$( '.np-tab-btn' ).removeClass( 'np-tab-btn--active' );
			$( this ).addClass( 'np-tab-btn--active' );

			$( '.np-tab-panel' ).removeClass( 'np-tab-panel--active' );
			$( '#np-tab-' + tab ).addClass( 'np-tab-panel--active' );
		} );
	}

	// ── Visibility toggle ──────────────────────────────────────────────────────
	function initVisibilityToggle() {
		$( '[name="visibility"]' ).on( 'change', function () {
			var mode  = $( this ).val();
			var $hint = $( '.np-page-picker__hint' );
			if ( 'specific' === mode || 'exclude' === mode ) {
				$hint.text( $hint.data( 'exclude' === mode ? 'hint-exclude' : 'hint-specific' ) );
				var $rules = $( '.np-page-rules__label' );
				$rules.text( $rules.data( 'exclude' === mode ? 'label-exclude' : 'label-specific' ) );
				$( '.np-specific-pages' ).slideDown( 200 );
			} else {
				$( '.np-specific-pages' ).slideUp( 200 );
			}
		} );
		initPagePicker();
	}

	// ── Page picker (Page Visibility) ──────────────────────────────────────────
	// Chips + type-ahead search. The hidden `page_ids` input (comma-separated
	// IDs) stays the single source of truth, so the save path is unchanged.
	function initPagePicker() {
		var $picker = $( '.np-page-picker' );
		if ( ! $picker.length ) {
			return;
		}
		var cfg      = window.noticepulseAdmin || {};
		var $chips   = $picker.find( '.np-page-picker__chips' );
		var $search  = $picker.find( '.np-page-picker__search' );
		var $results = $picker.find( '.np-page-picker__results' );
		var $hidden  = $( 'input[name="page_ids"]' );
		var timer    = null;
		var request  = null;
		var active   = -1;

		function selectedIds() {
			return $chips.children( '.np-page-chip' ).map( function () {
				return String( $( this ).data( 'id' ) );
			} ).get();
		}

		function sync() {
			$hidden.val( selectedIds().join( ',' ) ).trigger( 'change' );
		}

		function addChip( item ) {
			if ( -1 !== selectedIds().indexOf( String( item.id ) ) ) {
				return;
			}
			var $li = $( '<li class="np-page-chip"></li>' ).attr( 'data-id', item.id );
			$li.append( $( '<span class="np-page-chip__title"></span>' ).text( item.title ) );
			$li.append( $( '<span class="np-page-chip__type"></span>' ).text( item.type ) );
			$li.append(
				$( '<button type="button" class="np-page-chip__remove">&times;</button>' )
					.attr( 'aria-label', ( cfg.pickerRemove || 'Remove' ) + ' ' + item.title )
			);
			$chips.append( $li );
			sync();
		}

		function close() {
			$results.attr( 'hidden', true ).empty();
			$search.attr( 'aria-expanded', 'false' ).removeAttr( 'aria-activedescendant' );
			active = -1;
		}

		function message( text ) {
			$results.empty().append( $( '<li class="np-page-picker__msg"></li>' ).text( text ) ).removeAttr( 'hidden' );
			$search.attr( 'aria-expanded', 'true' );
		}

		function highlight( index ) {
			var $opts = $results.children( '.np-page-picker__opt' );
			if ( ! $opts.length ) {
				return;
			}
			active = ( index + $opts.length ) % $opts.length;
			$opts.removeClass( 'is-active' ).attr( 'aria-selected', 'false' );
			var $cur = $opts.eq( active ).addClass( 'is-active' ).attr( 'aria-selected', 'true' );
			$search.attr( 'aria-activedescendant', $cur.attr( 'id' ) );
			$cur[ 0 ].scrollIntoView( { block: 'nearest' } );
		}

		function render( items ) {
			var chosen = selectedIds();
			$results.empty();
			active = -1;
			if ( ! items.length ) {
				message( cfg.pickerNoResults || 'No matching pages found.' );
				return;
			}
			$.each( items, function ( i, item ) {
				var taken = -1 !== chosen.indexOf( String( item.id ) );
				var $opt  = $( '<li class="np-page-picker__opt" role="option"></li>' )
					.attr( 'id', 'np-page-opt-' + item.id )
					.attr( 'aria-selected', 'false' )
					.data( 'item', item )
					.toggleClass( 'is-taken', taken );
				$opt.append( $( '<span class="np-page-picker__opt-title"></span>' ).text( item.title ) );
				$opt.append( $( '<span class="np-page-picker__opt-type"></span>' ).text(
					taken ? ( cfg.pickerAdded || 'Added' ) : item.type + ' · #' + item.id
				) );
				$results.append( $opt );
			} );
			$results.removeAttr( 'hidden' );
			$search.attr( 'aria-expanded', 'true' );
		}

		function search() {
			if ( request ) {
				request.abort();
			}
			message( cfg.pickerSearching || 'Searching…' );
			request = $.post( cfg.ajaxUrl, {
				action: 'noticepulse_search_pages',
				nonce:  cfg.nonce,
				term:   $.trim( $search.val() )
			} ).done( function ( res ) {
				render( res && res.success ? res.data : [] );
			} ).fail( function ( xhr, status ) {
				if ( 'abort' !== status ) {
					render( [] );
				}
			} );
		}

		function choose( $opt ) {
			var item = $opt.data( 'item' );
			if ( item && ! $opt.hasClass( 'is-taken' ) ) {
				addChip( item );
			}
			$search.val( '' ).trigger( 'focus' );
			close();
		}

		$search.on( 'focus', function () {
			if ( $results.attr( 'hidden' ) ) {
				search();
			}
		} ).on( 'input', function () {
			clearTimeout( timer );
			timer = setTimeout( search, 250 );
		} ).on( 'keydown', function ( e ) {
			if ( 'ArrowDown' === e.key || 'ArrowUp' === e.key ) {
				e.preventDefault();
				if ( $results.attr( 'hidden' ) ) {
					search();
					return;
				}
				highlight( active + ( 'ArrowDown' === e.key ? 1 : -1 ) );
			} else if ( 'Enter' === e.key ) {
				e.preventDefault(); // Never submit the bar form from the picker.
				var $cur = $results.children( '.np-page-picker__opt' ).eq( active );
				if ( active > -1 && $cur.length ) {
					choose( $cur );
				}
			} else if ( 'Escape' === e.key ) {
				close();
			} else if ( 'Backspace' === e.key && '' === $search.val() ) {
				$chips.children( '.np-page-chip' ).last().remove();
				sync();
			}
		} );

		$results.on( 'mousedown', '.np-page-picker__opt', function ( e ) {
			e.preventDefault(); // Keep focus in the search box.
			choose( $( this ) );
		} );

		$chips.on( 'click', '.np-page-chip__remove', function () {
			$( this ).closest( '.np-page-chip' ).remove();
			sync();
			$search.trigger( 'focus' );
		} );

		$( document ).on( 'mousedown', function ( e ) {
			if ( ! $( e.target ).closest( '.np-page-picker' ).length ) {
				close();
			}
		} );
	}

	// ── Confirm dialogs ────────────────────────────────────────────────────────
	function initConfirmDialogs() {
		$( document ).on( 'click', '.np-confirm-delete', function ( e ) {
			if ( ! window.confirm( noticepulseAdmin.confirmDelete ) ) {
				e.preventDefault(); return false;
			}
		} );

		$( document ).on( 'click', '.np-confirm-reset', function ( e ) {
			if ( ! window.confirm( noticepulseAdmin.confirmResetStats ) ) {
				e.preventDefault(); return false;
			}
		} );
	}

	// ── Form validation ────────────────────────────────────────────────────────
	function initFormValidation() {
		$( '#np-bar-form' ).on( 'submit', function ( e ) {
			var name = $.trim( $( '#np-name' ).val() );
			if ( ! name ) {
				e.preventDefault();
				$( '#np-name' ).addClass( 'np-field-error' ).focus();

				$( '.np-tab-btn[data-tab="content"]' ).trigger( 'click' );

				setTimeout( function () {
					$( '#np-name' ).addClass( 'np-field-error' ).focus();
				}, 50 );

				return false;
			}
		} );

		$( '#np-name' ).on( 'input', function () {
			$( this ).removeClass( 'np-field-error' );
		} );
	}

	// ── Live preview listeners ──────────────────────────────────────────────────
	function initPreviewListeners() {
		$( '#np-message, [name="cta_label"]' ).on( 'input', updatePreview );
		$( '#np-btn-radius' ).on( 'change', updatePreview );
		$( '[name="position"]' ).on( 'change', updatePreview );
		$( '#np-gradient-toggle, [name="gradient_type"]' ).on( 'change', updatePreview );
		$( '#np-gradient-angle' ).on( 'input', function () {
			$( '#np-gradient-angle-val' ).text( $( this ).val() );
			updateGradientPreview();
			updatePreview();
		} );
		$( '[name="gradient_color1"], [name="gradient_color2"]' ).on( 'change', function () {
			updateGradientPreview();
			updatePreview();
		} );
		$( '#np-gradient-toggle' ).on( 'change', function () {
			$( '#np-gradient-fields' ).toggle( $( this ).is( ':checked' ) );
			updatePreview();
		} );
	}

	function updateGradientPreview() {
		var c1    = $( '[name="gradient_color1"]' ).val() || '#6d28d9';
		var c2    = $( '[name="gradient_color2"]' ).val() || '#4f46e5';
		var angle = $( '#np-gradient-angle' ).val() || 135;
		var type  = $( '[name="gradient_type"]:checked' ).val() || 'linear';

		var bg = 'radial' === type
			? 'radial-gradient(circle,' + c1 + ',' + c2 + ')'
			: 'linear-gradient(' + angle + 'deg,' + c1 + ',' + c2 + ')';

		$( '#np-gradient-preview' ).css( 'background', bg );
		$( '#np-gradient-angle-row' ).toggle( 'radial' !== type );
	}

	// ── Reset all confirm ──────────────────────────────────────────────────────
	function initResetAll() {
		var resetAll = document.querySelector( '.np-confirm-reset-all' );
		if ( resetAll ) {
			resetAll.addEventListener( 'click', function ( e ) {
				if ( ! window.confirm( 'This permanently deletes ALL bars and analytics. Cannot be undone. Proceed?' ) ) {
					e.preventDefault();
				}
			} );
		}
	}

	// ── List page: AJAX active toggle (no reload, bottom-right toast) ───────────
	function initListToggles() {
		if ( ! $( '.np2-toggle-switch[data-bar-id]' ).length || typeof noticepulseAdmin === 'undefined' ) { return; }
		$( document ).on( 'click', '.np2-toggle-switch[data-bar-id]', function ( e ) {
			e.preventDefault();
			var $t = $( this );
			if ( $t.data( 'busy' ) ) { return; }
			$t.data( 'busy', true );
			$.post( noticepulseAdmin.ajaxUrl, {
				action: 'noticepulse_toggle_bar_ajax',
				nonce:  noticepulseAdmin.nonce,
				bar_id: $t.data( 'bar-id' )
			} ).done( function ( resp ) {
				if ( resp && resp.success && resp.data ) {
					var on = !! resp.data.active;
					$t.toggleClass( 'np2-toggle-switch--on', on );
					$t.closest( '.np2-bar-card' )
						.toggleClass( 'np2-bar-card--active', on )
						.toggleClass( 'np2-bar-card--inactive', ! on );
					npToast( resp.data.message || '', 'success' );
				} else {
					npToast( ( resp && resp.data && resp.data.message ) || 'Could not update.', 'error' );
				}
			} ).fail( function () {
				npToast( 'Network error. Please try again.', 'error' );
			} ).always( function () {
				$t.data( 'busy', false );
			} );
		} );
	}

	// ── Toasts ─────────────────────────────────────────────────────────────────
	// The single notification UI for every NoticePulse screen (list, editor,
	// templates, settings). Other admin scripts call window.npToast().
	var TOAST_ICONS = {
		success: '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6 9 17l-5-5"/></svg>',
		error:   '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 8v5"/><path d="M12 17h.01"/></svg>'
	};

	function npToast( message, type ) {
		type = ( 'error' === type ) ? 'error' : 'success';
		if ( ! message ) {
			return;
		}
		var $stack = $( '.np-toasts' );
		if ( ! $stack.length ) {
			$stack = $( '<div class="np-toasts"></div>' ).appendTo( 'body' );
		}
		var life = 'error' === type ? 6000 : 3500;
		var $t   = $( '<div class="np-toast np-toast--' + type + '"></div>' )
			.attr( 'role', 'error' === type ? 'alert' : 'status' )
			.css( '--np-toast-life', life + 'ms' );
		$t.append( $( '<span class="np-toast__icon"></span>' ).html( TOAST_ICONS[ type ] ) );
		$t.append( $( '<span class="np-toast__msg"></span>' ).text( message ) );
		$t.append(
			$( '<button type="button" class="np-toast__close">&times;</button>' )
				.attr( 'aria-label', ( window.noticepulseAdmin && noticepulseAdmin.dismiss ) || 'Dismiss' )
		);
		$t.append( '<span class="np-toast__timer" aria-hidden="true"></span>' );
		$stack.append( $t );

		var timer;
		function dismiss() {
			clearTimeout( timer );
			$t.removeClass( 'np-toast--visible' );
			setTimeout( function () { $t.remove(); }, 250 );
		}
		function arm( ms ) {
			clearTimeout( timer );
			timer = setTimeout( dismiss, ms );
		}
		$t.on( 'click', '.np-toast__close', dismiss );
		// Hovering pauses the countdown so long messages can be read.
		$t.on( 'mouseenter', function () { clearTimeout( timer ); $t.addClass( 'np-toast--paused' ); } );
		$t.on( 'mouseleave', function () { $t.removeClass( 'np-toast--paused' ); arm( 1500 ); } );

		setTimeout( function () { $t.addClass( 'np-toast--visible' ); }, 10 );
		arm( life );
	}
	window.npToast = npToast;

	// Server-side notices (after a redirect) arrive as .np-flash markup; show
	// them as toasts and drop np_notice from the URL so a refresh is quiet.
	function initFlash() {
		var $flash = $( '.np-flash' );
		if ( ! $flash.length ) {
			return;
		}
		$flash.each( function () {
			npToast( $( this ).text(), $( this ).data( 'type' ) );
		} ).remove();
		if ( window.URL && window.history && window.history.replaceState ) {
			var url = new URL( window.location.href );
			url.searchParams.delete( 'np_notice' );
			window.history.replaceState( window.history.state, '', url.toString() );
		}
	}

	// ── Boot ───────────────────────────────────────────────────────────────────
	$( function () {
		initFlash();
		initColorPickers();
		initTabs();
		initVisibilityToggle();
		initConfirmDialogs();
		initPreviewListeners();
		initFormValidation();
		initResetAll();
		initListToggles();
		updatePreview();
		updateGradientPreview();
	} );

} )( jQuery );