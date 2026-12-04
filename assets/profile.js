( function () {
	'use strict';

	var root = document.getElementById( 'qbls-profile' );
	if ( ! root || typeof QBLS_PROFILE === 'undefined' ) {
		return;
	}
	var cfg = QBLS_PROFILE;
	var t = cfg.i18n;
	var body = root.querySelector( '.qbls-pbody' );
	var status = root.querySelector( '.qbls-pstatus' );
	var statusTimer = null;
	var handlers = {};
	var applyHooks = [];

	function say( text, type ) {
		status.textContent = text || '';
		status.className = 'qbls-pstatus' + ( text ? ' is-visible' : '' ) + ( type ? ' is-' + type : '' );
		clearTimeout( statusTimer );
		if ( text && type !== 'error' ) {
			statusTimer = setTimeout( function () { say( '' ); }, 6000 );
		}
	}

	function call( action, extra ) {
		var data = new URLSearchParams();
		data.append( 'action', 'qbls_profile' );
		data.append( 'do', action );
		data.append( 'user', root.getAttribute( 'data-user' ) );
		data.append( 'nonce', root.getAttribute( 'data-nonce' ) );
		Object.keys( extra || {} ).forEach( function ( k ) { data.append( k, extra[ k ] ); } );
		return fetch( cfg.ajax, { method: 'POST', credentials: 'same-origin', body: data } )
			.then( function ( r ) { return r.json(); } )
			.catch( function () { return { success: false, data: { message: t.error } }; } );
	}

	function busy( btn, on ) {
		if ( btn ) {
			btn.disabled = on;
			btn.classList.toggle( 'is-busy', on );
		}
	}

	function apply( r ) {
		if ( ! r || ! r.success ) {
			say( r && r.data && r.data.message ? r.data.message : t.error, 'error' );
			return false;
		}
		if ( r.data.html !== undefined ) {
			body.innerHTML = r.data.html;
		}
		applyHooks.forEach( function ( fn ) { fn( r ); } );
		if ( r.data.message ) {
			say( r.data.message, 'ok' );
		}
		return true;
	}

	function askInline( btn ) {
		return new Promise( function ( resolve ) {
			var holder = btn.closest( '.qbls-pactions' );
			var row = document.createElement( 'div' );
			row.className = 'qbls-pconfirm';
			row.setAttribute( 'role', 'alertdialog' );
			var text = document.createElement( 'p' );
			text.textContent = btn.getAttribute( 'data-confirm' );
			var yes = document.createElement( 'button' );
			yes.type = 'button';
			yes.className = 'button qbls-pbtn qbls-pbtn-danger';
			yes.textContent = btn.textContent;
			var no = document.createElement( 'button' );
			no.type = 'button';
			no.className = 'button qbls-pbtn';
			no.textContent = t.cancel;
			var buttons = document.createElement( 'div' );
			buttons.className = 'qbls-pactions';
			buttons.appendChild( yes );
			buttons.appendChild( no );
			row.appendChild( text );
			row.appendChild( buttons );
			holder.hidden = true;
			holder.parentNode.insertBefore( row, holder.nextSibling );
			no.focus();
			function done( result ) {
				row.remove();
				holder.hidden = false;
				resolve( result );
			}
			yes.addEventListener( 'click', function () { done( true ); } );
			no.addEventListener( 'click', function () { done( false ); btn.focus(); } );
			row.addEventListener( 'keydown', function ( e ) {
				if ( e.key === 'Escape' ) {
					e.preventDefault();
					done( false );
					btn.focus();
				}
			} );
		} );
	}

	function run( btn ) {
		var action = btn.getAttribute( 'data-qbls' );
		if ( handlers[ action ] ) {
			handlers[ action ]( btn );
			return;
		}
		var ask = btn.getAttribute( 'data-confirm' ) ? askInline( btn ) : Promise.resolve( true );
		ask.then( function ( ok ) {
			if ( ! ok ) {
				return;
			}
			busy( btn, true );
			call( action ).then( function ( r ) {
				busy( btn, false );
				apply( r );
			} );
		} );
	}

	root.addEventListener( 'click', function ( e ) {
		var btn = e.target.closest( 'button[data-qbls]' );
		if ( btn && root.contains( btn ) ) {
			e.preventDefault();
			run( btn );
		}
	} );

	window.QBLS_PROFILE_APP = {
		root: root,
		body: body,
		say: say,
		call: call,
		busy: busy,
		apply: apply,
		on: function ( action, fn ) { handlers[ action ] = fn; },
		onApply: function ( fn ) { applyHooks.push( fn ); }
	};

	if ( window.location.hash === '#qbls-profile' ) {
		root.scrollIntoView( { block: 'start' } );
	}
}() );
