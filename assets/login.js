( function () {
	'use strict';
	var body = document.body;
	if ( ! body || ! /(^|\s)qbls-remember-default(\s|$)/.test( body.className ) ) {
		return;
	}
	var box = document.getElementById( 'rememberme' );
	if ( box && ! box.defaultChecked ) {
		box.checked = true;
	}
} )();
