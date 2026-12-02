/**
 * Lumena Starter admin page: confirmation before import and removal, and a
 * busy state while the request runs.
 */
( function () {
	var l10n = window.lumenaStarter || {};
	document.querySelectorAll( '.lumena-starter form[data-confirm]' ).forEach( function ( form ) {
		form.addEventListener( 'submit', function ( event ) {
			var message = form.dataset.confirm === 'remove' ? l10n.confirmRemove : l10n.confirmImport;
			if ( message && ! window.confirm( message ) ) {
				event.preventDefault();
				return;
			}
			document.querySelectorAll( '.lumena-starter button[type="submit"]' ).forEach( function ( button ) {
				button.disabled = true;
			} );
			var button = form.querySelector( 'button[type="submit"]' );
			if ( button && l10n.working ) {
				button.textContent = l10n.working;
			}
		} );
	} );
} )();
