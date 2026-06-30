/* MavenDoc Proxy — admin settings page behavior. */
( function () {
	'use strict';

	var cfg  = window.MavenDocProxy || {};
	var btn  = document.getElementById( 'mavendoc-test' );
	var res  = document.getElementById( 'mavendoc-test-result' );
	var tgl  = document.getElementById( 'mavendoc-toggle-key' );
	var keyI = document.getElementById( 'mavendoc_api_key' );

	// Toggle API key visibility.
	if ( tgl && keyI ) {
		tgl.addEventListener( 'click', function () {
			keyI.type = ( keyI.type === 'password' ) ? 'text' : 'password';
			tgl.textContent = ( keyI.type === 'password' ) ? cfg.show : cfg.hide;
		} );
	}

	// Test connection against the MavenDoc service.
	if ( btn && res ) {
		btn.addEventListener( 'click', function () {
			res.textContent = cfg.testing;
			res.className = 'mavendoc-result';

			var data = new FormData();
			data.append( 'action', 'mavendoc_test' );
			data.append( '_wpnonce', cfg.nonce );

			fetch( cfg.ajaxUrl, { method: 'POST', body: data, credentials: 'same-origin' } )
				.then( function ( r ) { return r.json(); } )
				.then( function ( j ) {
					res.textContent = ( j.data && j.data.message ) ? j.data.message : ( j.success ? 'OK' : 'Erro' );
					res.className = 'mavendoc-result ' + ( j.success ? 'ok' : 'err' );
				} )
				.catch( function () {
					res.textContent = cfg.requestFailed;
					res.className = 'mavendoc-result err';
				} );
		} );
	}
} )();
