/**
 * Mugvio admin helpers: color picker, color list previews and variation map toggles.
 * Plain script (no build step).
 */
( function () {
	'use strict';

	function ready( fn ) {
		if ( document.readyState === 'loading' ) {
			document.addEventListener( 'DOMContentLoaded', fn );
		} else {
			fn();
		}
	}

	ready( function () {
		// Accent color picker on the settings page.
		if ( window.jQuery && window.jQuery.fn.wpColorPicker ) {
			window.jQuery( '.mugvio-color' ).wpColorPicker();
		}

		// Live swatch previews under comma-separated color lists.
		document.querySelectorAll( '.mugvio-color-list' ).forEach( function ( input ) {
			var preview = document.createElement( 'span' );
			preview.className = 'mugvio-swatch-preview';
			preview.setAttribute( 'aria-hidden', 'true' );
			input.closest( '.form-field' ).appendChild( preview );
			function paint() {
				preview.innerHTML = '';
				input.value.split( /[\s,]+/ ).forEach( function ( c ) {
					if ( /^#[0-9a-f]{6}$/i.test( c ) ) {
						var dot = document.createElement( 'i' );
						dot.style.background = c;
						preview.appendChild( dot );
					}
				} );
			}
			input.addEventListener( 'input', paint );
			paint();
		} );

		// Show only the mapping rows of the chosen variation attribute.
		document.querySelectorAll( '.mugvio-attr-select' ).forEach( function ( select ) {
			function toggle() {
				document.querySelectorAll( '.mugvio-attr-map[data-for="' + select.id + '"]' ).forEach( function ( box ) {
					box.hidden = box.getAttribute( 'data-attr' ) !== select.value;
				} );
			}
			select.addEventListener( 'change', toggle );
			toggle();
		} );
	} );
}() );
