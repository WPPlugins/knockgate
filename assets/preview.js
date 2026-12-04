( function () {
	'use strict';

	var body = document.body;
	var origin = window.location.origin;
	var KEEP = [ 'qbls-login', 'qbls-preview' ];
	var ALLOWED = { A: [ 'href', 'title' ], STRONG: [], B: [], EM: [], I: [], BR: [] };

	if ( ! body ) {
		return;
	}

	document.addEventListener( 'click', function ( e ) {
		var target = e.target && e.target.closest ? e.target.closest( 'a, input[type=submit], button[type=submit]' ) : null;
		if ( target ) {
			e.preventDefault();
		}
	}, true );

	document.addEventListener( 'submit', function ( e ) {
		e.preventDefault();
	}, true );

	function setClasses( list ) {
		var keep = body.className.split( /\s+/ ).filter( function ( c ) {
			return c && ( c.indexOf( 'qbls-' ) !== 0 || KEEP.indexOf( c ) !== -1 );
		} );
		body.className = keep.concat( list || [] ).join( ' ' );
	}

	function styleTag() {
		var el = document.getElementById( 'qbls-preview-css' );
		if ( ! el ) {
			el = document.createElement( 'style' );
			el.id = 'qbls-preview-css';
			document.head.appendChild( el );
		}
		return el;
	}

	function addText( to, text ) {
		String( text ).split( /\r?\n/ ).forEach( function ( part, i ) {
			if ( i > 0 ) {
				to.appendChild( document.createElement( 'br' ) );
			}
			if ( part ) {
				to.appendChild( document.createTextNode( part ) );
			}
		} );
	}

	function walk( from, to ) {
		Array.prototype.forEach.call( from.childNodes, function ( node ) {
			if ( node.nodeType === 3 ) {
				addText( to, node.nodeValue );
				return;
			}
			if ( node.nodeType !== 1 ) {
				return;
			}
			var allowed = ALLOWED[ node.nodeName ];
			if ( ! allowed ) {
				walk( node, to );
				return;
			}
			var el = document.createElement( node.nodeName.toLowerCase() );
			allowed.forEach( function ( name ) {
				var value = node.getAttribute( name );
				if ( value === null ) {
					return;
				}
				if ( name === 'href' && ! /^(https?:|mailto:|\/|#)/i.test( value.trim() ) ) {
					return;
				}
				el.setAttribute( name, value );
			} );
			walk( node, el );
			to.appendChild( el );
		} );
	}

	function rich( target, html ) {
		if ( ! target ) {
			return;
		}
		target.textContent = '';
		var doc = new DOMParser().parseFromString( '<div>' + String( html || '' ) + '</div>', 'text/html' );
		if ( doc.body && doc.body.firstChild ) {
			walk( doc.body.firstChild, target );
		}
	}

	function apply( d ) {
		var inline = document.getElementById( 'qbls-login-inline-css' );
		if ( inline ) {
			inline.parentNode.removeChild( inline );
		}
		setClasses( Array.isArray( d.classes ) ? d.classes : [] );
		styleTag().textContent = typeof d.css === 'string' ? d.css : '';
		var heading = document.querySelector( '#login .qbls-heading' );
		if ( heading ) {
			heading.textContent = d.heading || '';
		}
		rich( document.querySelector( '#login .qbls-welcome' ), d.message );
		rich( document.querySelector( '.qbls-footer' ), d.footer );
		var logo = document.querySelector( '#login .wp-login-logo a, #login h1 a' );
		if ( logo && d.siteName ) {
			logo.textContent = d.siteName;
		}
		var remember = document.getElementById( 'rememberme' );
		if ( remember ) {
			remember.checked = !! d.remember;
		}
	}

	window.addEventListener( 'message', function ( e ) {
		if ( e.origin !== origin || e.source !== window.parent ) {
			return;
		}
		var d = e.data;
		if ( d && d.type === 'qbls-design' ) {
			apply( d );
		}
	} );

	if ( window.parent && window.parent !== window ) {
		window.parent.postMessage( { type: 'qbls-preview-ready' }, origin );
	}
} )();
