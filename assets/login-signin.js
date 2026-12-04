( function () {
	'use strict';

	function each( selector, fn ) {
		Array.prototype.forEach.call( document.querySelectorAll( selector ), fn );
	}

	function moveBlocks() {
		each( '[data-qbls-move="after-form"]', function ( block ) {
			var form = block.closest( 'form' );
			if ( form && form.parentNode ) {
				form.parentNode.insertBefore( block, form.nextSibling );
				block.classList.add( 'is-moved' );
			}
		} );
	}

	function send( form, by ) {
		if ( typeof form.requestSubmit === 'function' ) {
			if ( by && by.form === form ) {
				form.requestSubmit( by );
			} else {
				form.requestSubmit();
			}
			return;
		}
		if ( by && by.name ) {
			var extra = document.createElement( 'input' );
			extra.type = 'hidden';
			extra.name = by.name;
			extra.value = by.value || '';
			form.appendChild( extra );
		}
		form.submit();
	}

	function whenReady( done ) {
		var waited = 0;
		( function check() {
			if ( window.grecaptcha && typeof window.grecaptcha.ready === 'function' ) {
				window.grecaptcha.ready( function () { done( true ); } );
				return;
			}
			waited += 100;
			if ( waited > 8000 ) {
				done( false );
				return;
			}
			setTimeout( check, 100 );
		}() );
	}

	function bindV3( box ) {
		var form = box.closest( 'form' );
		var key = box.getAttribute( 'data-qbls-v3' );
		var action = box.getAttribute( 'data-action' ) || 'login';
		var field = box.querySelector( 'input[name="g-recaptcha-response"]' );
		if ( ! form || ! key || ! field || form.hasAttribute( 'data-qbls-v3-bound' ) ) {
			return;
		}
		form.setAttribute( 'data-qbls-v3-bound', '1' );
		var pass = false;
		var waiting = false;
		var clicked = null;

		form.addEventListener( 'click', function ( e ) {
			var b = e.target.closest( 'button, input[type="submit"], input[type="image"]' );
			if ( b && b.form === form ) {
				clicked = b;
			}
		} );

		form.addEventListener( 'submit', function ( e ) {
			if ( pass ) {
				pass = false;
				return;
			}
			e.preventDefault();
			if ( waiting ) {
				return;
			}
			waiting = true;
			var by = e.submitter || clicked;
			function go( token ) {
				field.value = token || '';
				waiting = false;
				pass = true;
				send( form, by );
				setTimeout( function () { pass = false; }, 0 );
			}
			whenReady( function ( ok ) {
				if ( ! ok ) {
					go( '' );
					return;
				}
				try {
					window.grecaptcha.execute( key, { action: action } ).then( go, function () { go( '' ); } );
				} catch ( err ) {
					go( '' );
				}
			} );
		} );
	}

	function start() {
		moveBlocks();
		each( '.qbls-captcha--v3[data-qbls-v3]', bindV3 );
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', start );
	} else {
		start();
	}
}() );
