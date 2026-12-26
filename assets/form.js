( function () {
	var box = document.querySelector( '.wbis' );
	if ( ! box ) {
		return;
	}
	var form = box.querySelector( 'form' );
	var status = box.querySelector( '.wbis-status' );
	var button = form.querySelector( 'button' );

	form.addEventListener( 'submit', function ( event ) {
		event.preventDefault();
		button.disabled = true;
		fetch( window.wbisForm.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: new FormData( form ) } )
			.then( function ( response ) {
				return response.json();
			} )
			.then( function ( result ) {
				status.textContent = result.data.message;
				if ( result.success ) {
					form.querySelector( '[name="email"]' ).value = '';
				}
			} )
			.catch( function () {
				status.textContent = window.wbisForm.error;
			} )
			.then( function () {
				button.disabled = false;
			} );
	} );

	// Classic variation forms: show the alert form only for a sold-out choice.
	var select = box.querySelector( 'select[name="variation_id"]' );
	var variations = window.jQuery && window.jQuery( 'form.variations_form' );
	if ( select && variations && variations.find( 'select' ).length ) {
		box.hidden = true;
		variations
			.on( 'found_variation', function ( event, variation ) {
				box.hidden = variation.is_in_stock;
				if ( ! variation.is_in_stock ) {
					select.value = variation.variation_id;
					select.parentNode.hidden = true;
					status.textContent = '';
				}
			} )
			.on( 'reset_data', function () {
				box.hidden = true;
			} );
	}
}() );
