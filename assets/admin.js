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
		if ( ! regenerate ) {
			return;
		}
		if ( ! window.confirm( regenerate.getAttribute( 'data-confirm' ) ) ) {
			event.preventDefault();
			return;
		}
		// Confirmed here, so the server can skip its own confirmation page.
		var url = new URL( regenerate.href, window.location.href );
		url.searchParams.set( 'gfee_confirm', '1' );
		regenerate.href = url.toString();
	} );

	document.addEventListener( 'focusin', function ( event ) {
		if ( event.target.classList && event.target.classList.contains( 'gfee-edit-url' ) ) {
			event.target.select();
		}
	} );
}() );
