/**
 * Edit Pass for Gravity Forms: entry screen meta box (copy link, confirm new link).
 */
( function () {
	document.addEventListener( 'click', function ( event ) {
		var copy = event.target.closest( '.gfee-copy' );
		if ( copy ) {
			var input = document.getElementById( copy.getAttribute( 'data-target' ) );
			if ( ! input ) {
				return;
			}
			input.select();
			if ( navigator.clipboard ) {
				navigator.clipboard.writeText( input.value );
			} else {
				document.execCommand( 'copy' );
			}
			copy.textContent = copy.getAttribute( 'data-done' );
			return;
		}

		var regenerate = event.target.closest( '.gfee-regenerate' );
		if ( regenerate && ! window.confirm( regenerate.getAttribute( 'data-confirm' ) ) ) {
			event.preventDefault();
		}
	} );

	document.addEventListener( 'focusin', function ( event ) {
		if ( event.target.classList && event.target.classList.contains( 'gfee-edit-url' ) ) {
			event.target.select();
		}
	} );
}() );
