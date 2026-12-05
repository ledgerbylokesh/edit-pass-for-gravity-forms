/**
 * Edit Pass for Gravity Forms: makes locked fields read-only in the browser.
 * The server keeps the stored value of locked fields regardless of what is posted.
 */
( function () {
	function lock() {
		document.querySelectorAll( '.gfee-locked input, .gfee-locked textarea, .gfee-locked select' ).forEach( function ( el ) {
			el.setAttribute( 'readonly', 'readonly' );
			el.setAttribute( 'aria-readonly', 'true' );
			el.setAttribute( 'tabindex', '-1' );
		} );
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', lock );
	} else {
		lock();
	}

	document.addEventListener( 'gform/post_render', lock );
	if ( window.jQuery ) {
		window.jQuery( document ).on( 'gform_post_render', lock );
	}
}() );
