( function () {
	'use strict';

	var $ = function ( id ) { return document.getElementById( id ); };
	var $$ = function ( sel, root ) { return Array.prototype.slice.call( ( root || document ).querySelectorAll( sel ) ); };
	var app = $( 'qbls-app' );
	if ( ! app || typeof QBLS === 'undefined' ) {
		return;
	}

	var routeHooks = [];
	var savedHooks = [];

	function post( data ) {
		var body = new URLSearchParams();
		body.append( 'nonce', QBLS.nonce );
		body.append( 'scope', QBLS.scope || 'main' );
		Object.keys( data ).forEach( function ( k ) {
			var v = data[ k ];
			body.append( k, v === null || v === undefined ? '' : ( typeof v === 'object' ? JSON.stringify( v ) : v ) );
		} );
		return fetch( QBLS.ajax, { method: 'POST', credentials: 'same-origin', body: body } )
			.then( function ( r ) {
				return r.json().catch( function () { throw new Error( 'Unexpected response (HTTP ' + r.status + ')' ); } );
			} );
	}

	function action( name, extra ) {
		return post( Object.assign( { action: 'qbls_action', do: name }, extra || {} ) );
	}

	var EM_DASH = new RegExp( '\\s*' + String.fromCharCode( 8212 ) + '\\s*', 'g' );
	function plain( s ) {
		return s == null ? '' : String( s ).replace( EM_DASH, ', ' );
	}

	function esc( s ) {
		var d = document.createElement( 'div' );
		d.textContent = plain( s );
		return d.innerHTML.replace( /"/g, '&quot;' );
	}

	function toast( text, type ) {
		if ( ! text ) {
			return;
		}
		var el = document.createElement( 'div' );
		el.className = 'qbls-toast' + ( type ? ' is-' + type : '' );
		el.setAttribute( 'role', type === 'error' ? 'alert' : 'status' );
		el.textContent = plain( text );
		$( 'qbls-toasts' ).appendChild( el );
		setTimeout( function () { el.remove(); }, type === 'error' ? 8000 : 4500 );
	}

	function busy( btn, on ) {
		if ( btn ) {
			btn.disabled = !! on;
			btn.classList.toggle( 'is-busy', !! on );
		}
	}

	function trapFocus( back, e ) {
		var items = $$( 'button, [href], input, select, textarea, [tabindex]:not([tabindex="-1"])', back ).filter( function ( el ) {
			return ! el.disabled && el.offsetParent !== null;
		} );
		if ( ! items.length ) {
			e.preventDefault();
			return;
		}
		var first = items[0], last = items[ items.length - 1 ];
		if ( e.shiftKey && document.activeElement === first ) {
			e.preventDefault();
			last.focus();
		} else if ( ! e.shiftKey && document.activeElement === last ) {
			e.preventDefault();
			first.focus();
		}
	}

	function modal( o, build, onConfirm ) {
		return new Promise( function ( resolve ) {
			var previous = document.activeElement;
			var back = document.createElement( 'div' );
			back.className = 'qbls-modal-backdrop';
			var single = o.single;
			back.innerHTML =
				'<div class="qbls-modal' + ( o.danger ? ' is-danger' : '' ) + ( o.wide ? ' is-wide' : '' ) + '" role="' + ( o.danger ? 'alertdialog' : 'dialog' ) + '" aria-modal="true" aria-labelledby="qbls-modal-title" tabindex="-1">' +
					'<div class="qbls-modal-body">' +
						'<div class="qbls-modal-icon"><span class="dashicons dashicons-' + esc( o.icon || ( o.danger ? 'warning' : 'info-outline' ) ) + '"></span></div>' +
						'<div class="qbls-modal-main"><h2 id="qbls-modal-title"></h2><div class="qbls-modal-content"></div></div>' +
					'</div>' +
					'<div class="qbls-modal-actions">' +
						( single ? '' : '<button type="button" class="qbls-btn" data-result="0"></button>' ) +
						'<button type="button" class="qbls-btn qbls-btn-primary" data-result="1"></button>' +
					'</div>' +
				'</div>';
			back.querySelector( 'h2' ).textContent = plain( o.title || 'Are you sure?' );
			var content = back.querySelector( '.qbls-modal-content' );
			build( content );
			var cancelBtn = back.querySelector( '[data-result="0"]' );
			var okBtn = back.querySelector( '[data-result="1"]' );
			if ( cancelBtn ) {
				cancelBtn.textContent = o.cancel || 'Cancel';
			}
			okBtn.textContent = o.confirm || ( single ? 'Close' : 'Confirm' );
			app.appendChild( back );

			function close( result ) {
				document.removeEventListener( 'keydown', onKey, true );
				back.remove();
				if ( previous && previous.focus ) {
					previous.focus();
				}
				resolve( result );
			}
			function onKey( e ) {
				if ( e.key === 'Escape' ) {
					e.preventDefault();
					close( onConfirm ? null : false );
				} else if ( e.key === 'Tab' ) {
					trapFocus( back, e );
				} else if ( e.key === 'Enter' && onConfirm && e.target.tagName === 'INPUT' && e.target.type !== 'checkbox' ) {
					e.preventDefault();
					okBtn.click();
				}
			}
			back.addEventListener( 'click', function ( e ) {
				var b = e.target.closest( '[data-result]' );
				if ( b ) {
					if ( b.getAttribute( 'data-result' ) === '1' && onConfirm ) {
						var value = onConfirm( content );
						if ( value !== false ) {
							close( value );
						}
						return;
					}
					close( b.getAttribute( 'data-result' ) === '1' ? true : ( onConfirm ? null : false ) );
				} else if ( e.target === back ) {
					close( onConfirm ? null : false );
				}
			} );
			document.addEventListener( 'keydown', onKey, true );
			var firstField = content.querySelector( 'input:not([type=checkbox]), select, textarea' );
			if ( firstField ) {
				firstField.focus();
			} else {
				( o.danger && cancelBtn ? cancelBtn : okBtn ).focus();
			}
		} );
	}

	function dialog( o ) {
		return modal( o, function ( content ) {
			var p = document.createElement( 'p' );
			p.textContent = plain( o.message || '' );
			content.appendChild( p );
		} );
	}

	function info( o ) {
		return modal( Object.assign( { single: true }, o ), function ( content ) {
			content.innerHTML = o.html || '';
		} );
	}

	function form( o ) {
		return modal( o, function ( content ) {
			var html = o.message ? '<p>' + esc( o.message ) + '</p>' : '';
			( o.fields || [] ).forEach( function ( f, i ) {
				var id = 'qbls-ff-' + i;
				var val = f.value === undefined || f.value === null ? '' : f.value;
				var help = f.help ? '<p class="qbls-help">' + esc( f.help ) + '</p>' : '';
				var cond = f.showIf ? ' data-form-if="' + esc( f.showIf ) + '"' : '';
				if ( f.type === 'checkbox' ) {
					html += '<div class="qbls-form-field is-check"' + cond + '><label><input type="checkbox" id="' + id + '" name="' + esc( f.name ) + '"' + ( val ? ' checked' : '' ) + '> ' + esc( f.label ) + '</label>' + help + '</div>';
					return;
				}
				var control;
				if ( f.type === 'select' ) {
					control = '<select class="qbls-input" id="' + id + '" name="' + esc( f.name ) + '">' + ( f.options || [] ).map( function ( opt ) {
						return '<option value="' + esc( opt[0] ) + '"' + ( String( opt[0] ) === String( val ) ? ' selected' : '' ) + '>' + esc( opt[1] ) + '</option>';
					} ).join( '' ) + '</select>';
				} else if ( f.type === 'textarea' ) {
					control = '<textarea class="qbls-input" id="' + id + '" name="' + esc( f.name ) + '" rows="' + ( f.rows || 4 ) + '" placeholder="' + esc( f.placeholder || '' ) + '">' + esc( val ) + '</textarea>';
				} else {
					control = '<input class="qbls-input" id="' + id + '" name="' + esc( f.name ) + '" type="' + esc( f.type || 'text' ) + '" value="' + esc( val ) + '" placeholder="' + esc( f.placeholder || '' ) + '"' + ( f.min !== undefined ? ' min="' + esc( f.min ) + '"' : '' ) + ( f.max !== undefined ? ' max="' + esc( f.max ) + '"' : '' ) + ' autocomplete="off">';
				}
				html += '<div class="qbls-form-field"' + cond + '><label for="' + id + '">' + esc( f.label ) + '</label>' + control + help + '</div>';
			} );
			content.innerHTML = html;
			function sync() {
				var vals = read( content );
				$$( '[data-form-if]', content ).forEach( function ( el ) {
					var rule = el.getAttribute( 'data-form-if' );
					var m = rule.match( /^(\w+)(!?=)(.*)$/ );
					var ok = m ? ( ( String( vals[ m[1] ] ) === m[3] ) === ( m[2] === '=' ) ) : !! vals[ rule ];
					el.hidden = ! ok;
				} );
			}
			content.addEventListener( 'change', sync );
			content.addEventListener( 'input', sync );
			sync();
		}, function ( content ) {
			var values = read( content );
			var missing = ( o.fields || [] ).filter( function ( f ) {
				var field = content.querySelector( '[name="' + f.name + '"]' );
				return f.required && field && ! field.closest( '[hidden]' ) && ! String( values[ f.name ] ).trim();
			} );
			if ( missing.length ) {
				var el = content.querySelector( '[name="' + missing[0].name + '"]' );
				el.focus();
				el.style.borderColor = '#dc2626';
				return false;
			}
			return values;
		} );
	}

	function read( root ) {
		var out = {};
		$$( '[name]', root ).forEach( function ( el ) {
			out[ el.name ] = el.type === 'checkbox' ? el.checked : el.value;
		} );
		return out;
	}

	function copy( text ) {
		function done() {
			toast( 'Copied.', 'ok' );
		}
		if ( navigator.clipboard && window.isSecureContext ) {
			return navigator.clipboard.writeText( text ).then( done );
		}
		var ta = document.createElement( 'textarea' );
		ta.value = text;
		ta.setAttribute( 'readonly', '' );
		ta.style.position = 'fixed';
		ta.style.opacity = '0';
		document.body.appendChild( ta );
		ta.select();
		try {
			document.execCommand( 'copy' );
			done();
		} catch ( e ) {
			toast( 'Copy failed. Select the text and copy it by hand.', 'error' );
		}
		ta.remove();
		return Promise.resolve();
	}

	function download( filename, text, type ) {
		var a = document.createElement( 'a' );
		a.href = URL.createObjectURL( new Blob( [ text ], { type: type || 'application/json' } ) );
		a.download = filename;
		document.body.appendChild( a );
		a.click();
		setTimeout( function () { URL.revokeObjectURL( a.href ); a.remove(); }, 0 );
	}

	function fail( r ) {
		toast( r && r.data && r.data.message ? r.data.message : 'Something went wrong.', 'error' );
	}

	function initTags( select ) {
		select.hidden = true;
		var box = document.createElement( 'div' );
		box.className = 'qbls-tags';
		select.parentNode.insertBefore( box, select.nextSibling );
		function render() {
			box.innerHTML = '';
			var add = document.createElement( 'select' );
			add.setAttribute( 'aria-label', 'Add' );
			add.innerHTML = '<option value="">+ Add</option>';
			var any = false;
			Array.prototype.forEach.call( select.options, function ( opt ) {
				if ( opt.selected ) {
					any = true;
					var tag = document.createElement( 'span' );
					tag.className = 'qbls-tag';
					tag.innerHTML = esc( opt.text ) + '<button type="button" aria-label="Remove ' + esc( opt.text ) + '">×</button>';
					tag.querySelector( 'button' ).addEventListener( 'click', function () {
						opt.selected = false;
						select.dispatchEvent( new Event( 'change', { bubbles: true } ) );
						render();
					} );
					box.appendChild( tag );
				} else {
					add.insertAdjacentHTML( 'beforeend', '<option value="' + esc( opt.value ) + '">' + esc( opt.text ) + '</option>' );
				}
			} );
			if ( ! any && select.getAttribute( 'data-empty' ) ) {
				box.insertAdjacentHTML( 'beforeend', '<span class="qbls-tags-empty">' + esc( select.getAttribute( 'data-empty' ) ) + '</span>' );
			}
			if ( add.options.length > 1 ) {
				add.addEventListener( 'change', function () {
					Array.prototype.forEach.call( select.options, function ( opt ) {
						if ( opt.value === add.value ) {
							opt.selected = true;
						}
					} );
					select.dispatchEvent( new Event( 'change', { bubbles: true } ) );
					render();
				} );
				box.appendChild( add );
			}
		}
		render();
		select.qblsRender = render;
	}
	$$( 'select[data-tags]' ).forEach( initTags );

	function initColor( wrap ) {
		var swatch = wrap.querySelector( '.qbls-color-swatch' );
		var hex = wrap.querySelector( '.qbls-color-hex' );
		var clear = wrap.querySelector( '.qbls-color-clear' );
		function mark() {
			wrap.classList.toggle( 'is-default', ! hex.value );
		}
		swatch.addEventListener( 'input', function () {
			hex.value = swatch.value;
			mark();
			hex.dispatchEvent( new Event( 'input', { bubbles: true } ) );
		} );
		swatch.addEventListener( 'change', function () {
			hex.dispatchEvent( new Event( 'change', { bubbles: true } ) );
		} );
		hex.addEventListener( 'input', function () {
			var v = hex.value.trim();
			if ( /^#[0-9a-f]{6}$/i.test( v ) ) {
				swatch.value = v.toLowerCase();
			} else if ( /^#[0-9a-f]{3}$/i.test( v ) ) {
				swatch.value = '#' + v[1] + v[1] + v[2] + v[2] + v[3] + v[3];
			}
			mark();
		} );
		clear.addEventListener( 'click', function () {
			hex.value = '';
			mark();
			hex.dispatchEvent( new Event( 'input', { bubbles: true } ) );
			hex.dispatchEvent( new Event( 'change', { bubbles: true } ) );
		} );
		mark();
	}
	$$( '.qbls-color' ).forEach( initColor );

	function collect() {
		var out = {};
		$$( '[data-setting]' ).forEach( function ( el ) {
			var key = el.getAttribute( 'data-setting' );
			if ( el.type === 'radio' ) {
				if ( el.checked ) {
					out[ key ] = el.value;
				} else if ( ! ( key in out ) ) {
					out[ key ] = out[ key ];
				}
			} else if ( el.type === 'checkbox' ) {
				out[ key ] = el.checked;
			} else if ( el.multiple ) {
				out[ key ] = Array.prototype.filter.call( el.options, function ( o ) { return o.selected; } ).map( function ( o ) { return o.value; } );
			} else {
				out[ key ] = el.value;
			}
		} );
		return out;
	}

	var snapshot = JSON.stringify( collect() );

	function isDirty() {
		return JSON.stringify( collect() ) !== snapshot;
	}

	function updateDirty() {
		$( 'qbls-dirty' ).hidden = ! isDirty();
	}

	function evaluate( rule, values ) {
		var m = rule.match( /^(\w+)(!?=)(.*)$/ );
		if ( ! m ) {
			var v = values[ rule ];
			return Array.isArray( v ) ? v.length > 0 : ( !! v && v !== '0' );
		}
		var value = values[ m[1] ];
		var equal = Array.isArray( value ) ? value.indexOf( m[3] ) !== -1 : String( value ) === m[3];
		return m[2] === '=' ? equal : ! equal;
	}

	function applyConditions() {
		var values = collect();
		$$( '[data-show-if]' ).forEach( function ( el ) {
			el.hidden = ! el.getAttribute( 'data-show-if' ).split( '&' ).every( function ( r ) { return evaluate( r, values ); } );
		} );
	}

	function applySettings( settings ) {
		if ( ! settings ) {
			return;
		}
		$$( '[data-setting]' ).forEach( function ( el ) {
			var key = el.getAttribute( 'data-setting' );
			if ( ! ( key in settings ) ) {
				return;
			}
			var v = settings[ key ];
			if ( el.type === 'radio' ) {
				el.checked = String( v ) === el.value;
			} else if ( el.type === 'checkbox' ) {
				el.checked = !! v && v !== '0';
			} else if ( el.multiple ) {
				Array.prototype.forEach.call( el.options, function ( o ) { o.selected = ( v || [] ).indexOf( o.value ) !== -1; } );
				if ( el.qblsRender ) {
					el.qblsRender();
				}
			} else if ( el.type !== 'password' ) {
				el.value = v === null || v === undefined ? '' : v;
			} else {
				el.value = '';
			}
		} );
		$$( '.qbls-color' ).forEach( function ( wrap ) {
			var hex = wrap.querySelector( '.qbls-color-hex' );
			hex.dispatchEvent( new Event( 'input' ) );
		} );
	}

	function markClean() {
		snapshot = JSON.stringify( collect() );
		updateDirty();
	}

	function save() {
		var btn = $( 'qbls-save' );
		busy( btn, true );
		return action( 'save', { settings: JSON.stringify( collect() ) } ).then( function ( r ) {
			busy( btn, false );
			if ( ! r.success ) {
				fail( r );
				return;
			}
			$$( 'input[type=password][data-setting], textarea[data-secret]' ).forEach( function ( el ) {
				if ( el.value ) {
					el.placeholder = 'Saved. Leave empty to keep it.';
				}
				el.value = '';
			} );
			applySettings( r.data.settings );
			applyConditions();
			markClean();
			toast( r.data.message, 'ok' );
			savedHooks.forEach( function ( fn ) { fn( r.data.settings ); } );
			refreshStatus();
		} ).catch( function ( e ) {
			busy( btn, false );
			toast( String( e.message || e ), 'error' );
		} );
	}

	app.addEventListener( 'change', function ( e ) {
		if ( e.target.matches( '[data-setting]' ) || e.target.closest( '[data-setting]' ) ) {
			applyConditions();
			updateDirty();
		}
	} );
	app.addEventListener( 'input', function ( e ) {
		if ( e.target.matches( '[data-setting]' ) ) {
			updateDirty();
		}
	} );
	$( 'qbls-save' ).addEventListener( 'click', save );
	$( 'qbls-discard' ).addEventListener( 'click', function () {
		snapshot = JSON.stringify( collect() );
		window.location.reload();
	} );
	document.addEventListener( 'keydown', function ( e ) {
		if ( ( e.ctrlKey || e.metaKey ) && e.key === 's' && isDirty() ) {
			e.preventDefault();
			save();
		}
	} );
	window.addEventListener( 'beforeunload', function ( e ) {
		if ( isDirty() ) {
			e.preventDefault();
			e.returnValue = '';
		}
	} );
	applyConditions();

	var current = '';
	var loaders = {};

	function route() {
		var slug = ( window.location.hash.match( /^#\/([\w-]+)/ ) || [] )[1];
		if ( ! slug || ! QBLS.sections[ slug ] ) {
			slug = QBLS.home || 'dashboard';
		}
		current = slug;
		$$( '.qbls-section' ).forEach( function ( s ) {
			s.hidden = s.getAttribute( 'data-section' ) !== slug;
		} );
		$$( '[data-nav]' ).forEach( function ( a ) {
			var on = a.getAttribute( 'data-nav' ) === slug;
			a.classList.toggle( 'is-active', on );
			if ( on ) {
				a.setAttribute( 'aria-current', 'page' );
			} else {
				a.removeAttribute( 'aria-current' );
			}
		} );
		$( 'qbls-title' ).textContent = QBLS.sections[ slug ][0];
		$( 'qbls-subtitle' ).textContent = QBLS.sections[ slug ][2] || '';
		document.title = QBLS.sections[ slug ][0] + ' ‹ Knockgate';
		if ( loaders[ slug ] ) {
			loaders[ slug ]();
		}
		routeHooks.forEach( function ( fn ) { fn( slug ); } );
		window.scrollTo( 0, 0 );
	}

	function renderStatus( s ) {
		var pill = $( 'qbls-status' );
		if ( ! pill || ! s ) {
			return;
		}
		pill.className = 'qbls-pill is-' + s.tone;
		pill.querySelector( '.qbls-pill-text' ).textContent = s.text;
	}

	function refreshStatus() {
		if ( ! $( 'qbls-status' ) ) {
			return Promise.resolve();
		}
		return action( 'status' ).then( function ( r ) {
			if ( r.success ) {
				renderStatus( r.data.status );
			}
		} ).catch( function () {} );
	}

	var quick = $( 'qbls-quick' );
	var menu = $( 'qbls-quick-menu' );
	function closeMenu() {
		if ( menu ) {
			menu.hidden = true;
			quick.setAttribute( 'aria-expanded', 'false' );
		}
	}
	if ( quick ) {
		quick.addEventListener( 'click', function ( e ) {
			e.stopPropagation();
			menu.hidden = ! menu.hidden;
			quick.setAttribute( 'aria-expanded', menu.hidden ? 'false' : 'true' );
			if ( ! menu.hidden ) {
				menu.querySelector( 'button' ).focus();
			}
		} );
		document.addEventListener( 'click', function ( e ) {
			if ( ! menu.hidden && ! e.target.closest( '.qbls-quickmenu' ) ) {
				closeMenu();
			}
		} );
		menu.addEventListener( 'keydown', function ( e ) {
			var items = $$( 'button', menu );
			var i = items.indexOf( document.activeElement );
			if ( e.key === 'ArrowDown' ) {
				e.preventDefault();
				items[ ( i + 1 ) % items.length ].focus();
			} else if ( e.key === 'ArrowUp' ) {
				e.preventDefault();
				items[ ( i - 1 + items.length ) % items.length ].focus();
			} else if ( e.key === 'Escape' ) {
				closeMenu();
				quick.focus();
			}
		} );
	}

	function blockIpDialog( ip ) {
		return form( {
			title: 'Block an address',
			icon: 'dismiss',
			confirm: 'Block',
			fields: [
				{ name: 'ip', label: 'Address, range or network', value: ip || '', placeholder: '203.0.113.7 or 203.0.113.0/24', required: true },
				{ name: 'hours', label: 'For how long', type: 'select', value: '0', options: [ [ '1', '1 hour' ], [ '24', '24 hours' ], [ '168', '7 days' ], [ '720', '30 days' ], [ '0', 'For good (add to the blocklist)' ] ] },
				{ name: 'note', label: 'Note', placeholder: 'Why it is blocked (optional)' }
			]
		} ).then( function ( v ) {
			if ( ! v ) {
				return;
			}
			return action( 'lock_ip', v ).then( function ( r ) {
				if ( ! r.success ) {
					fail( r );
					return;
				}
				toast( r.data.message, 'ok' );
				renderStatus( r.data.status );
				if ( r.data.settings ) {
					applySettings( { ip_deny: r.data.settings.ip_deny } );
					markClean();
				}
				if ( current === 'lockouts' ) {
					loadLockouts();
				}
			} );
		} );
	}

	app.addEventListener( 'click', function ( e ) {
		var q = e.target.closest( '[data-quick]' );
		if ( ! q ) {
			return;
		}
		closeMenu();
		var what = q.getAttribute( 'data-quick' );
		if ( what === 'block-ip' ) {
			blockIpDialog( '' );
		} else if ( what === 'create-access' ) {
			if ( current !== 'access' ) {
				window.location.hash = '#/access';
			}
			setTimeout( function () {
				document.dispatchEvent( new CustomEvent( 'qbls:quick', { detail: { action: 'create-access' } } ) );
			}, 60 );
		} else if ( what === 'preview' ) {
			if ( QBLS.preview ) {
				window.open( QBLS.preview, '_blank', 'noopener' );
			} else {
				toast( 'The preview is not available.', 'error' );
			}
		} else {
			document.dispatchEvent( new CustomEvent( 'qbls:quick', { detail: { action: what } } ) );
		}
	} );

	function bar( x, y, w, h, cls ) {
		return h > 0 ? '<rect class="' + cls + '" x="' + x.toFixed( 1 ) + '" y="' + y.toFixed( 1 ) + '" width="' + w.toFixed( 1 ) + '" height="' + h.toFixed( 1 ) + '" rx="2"></rect>' : '';
	}

	function drawChart( days ) {
		var box = $( 'qbls-chart' );
		if ( ! box ) {
			return;
		}
		var W = Math.max( 320, box.clientWidth || 700 ), H = 200, top = 10, bottom = 24, left = 30;
		var max = 1;
		days.forEach( function ( d ) { max = Math.max( max, d.ok, d.failed + d.blocked ); } );
		var step = Math.pow( 10, Math.floor( Math.log10( max ) ) );
		var nice = Math.ceil( max / step ) * step;
		var inner = H - top - bottom;
		var slot = ( W - left ) / days.length;
		var bw = Math.max( 3, Math.min( 16, slot / 3 - 2 ) );
		var svg = '<svg viewBox="0 0 ' + W + ' ' + H + '" preserveAspectRatio="none" aria-hidden="true">';
		[ 0, 0.5, 1 ].forEach( function ( f ) {
			var y = top + inner - inner * f;
			svg += '<line class="qbls-grid" x1="' + left + '" x2="' + W + '" y1="' + y + '" y2="' + y + '"></line>';
			svg += '<text x="' + ( left - 6 ) + '" y="' + ( y + 3 ) + '" text-anchor="end">' + Math.round( nice * f ) + '</text>';
		} );
		days.forEach( function ( d, i ) {
			var x = left + slot * i + slot / 2;
			var hOk = inner * d.ok / nice;
			var hFail = inner * d.failed / nice;
			var hBlock = inner * d.blocked / nice;
			svg += '<rect class="qbls-hit" data-i="' + i + '" x="' + ( left + slot * i ) + '" y="' + top + '" width="' + slot + '" height="' + inner + '"></rect>';
			svg += bar( x - bw - 1, top + inner - hOk, bw, hOk, 'qbls-bar-ok' );
			svg += bar( x + 1, top + inner - hFail - hBlock, bw, hFail, 'qbls-bar-err' );
			svg += bar( x + 1, top + inner - hBlock, bw, hBlock, 'qbls-bar-warn' );
			if ( days.length <= 14 && ( i % 2 === 0 || days.length <= 7 ) ) {
				svg += '<text x="' + x + '" y="' + ( H - 6 ) + '" text-anchor="middle">' + esc( d.label ) + '</text>';
			}
		} );
		svg += '</svg><div class="qbls-chart-tip" hidden></div>';
		box.innerHTML = svg;
		var tip = box.querySelector( '.qbls-chart-tip' );
		box.querySelector( 'svg' ).addEventListener( 'mousemove', function ( e ) {
			var hit = e.target.closest( '.qbls-hit' );
			if ( ! hit ) {
				tip.hidden = true;
				return;
			}
			var d = days[ +hit.getAttribute( 'data-i' ) ];
			var rect = box.getBoundingClientRect();
			tip.innerHTML = '<strong>' + esc( d.label ) + '</strong><br>' + d.ok + ' sign-ins<br>' + d.failed + ' failures<br>' + d.blocked + ' lockouts and blocks';
			tip.style.left = ( e.clientX - rect.left ) + 'px';
			tip.style.top = ( e.clientY - rect.top - 10 ) + 'px';
			tip.hidden = false;
		} );
		box.querySelector( 'svg' ).addEventListener( 'mouseleave', function () { tip.hidden = true; } );
	}

	function badge( text, tone ) {
		return '<span class="qbls-badge qbls-badge-' + esc( tone || 'muted' ) + '">' + esc( text ) + '</span>';
	}

	function ipCell( row ) {
		if ( ! row.ip || row.ip === '0.0.0.0' ) {
			return '<span class="qbls-muted">None</span>';
		}
		return '<span class="qbls-ip">' + esc( row.ip ) + '</span>' + ( row.country ? '<span class="qbls-flag">' + esc( row.country ) + '</span>' : '' );
	}

	function logTable( rows, opts ) {
		opts = opts || {};
		if ( ! rows.length ) {
			return '<p class="qbls-empty">' + esc( opts.empty || 'Nothing here yet.' ) + '</p>';
		}
		var html = '<div class="qbls-table-scroll"><table class="qbls-table"><thead><tr><th>When</th><th>Event</th><th>User</th><th>Address</th>' + ( opts.site ? '<th>Site</th>' : '' ) + '<th>Details</th>' + ( opts.actions ? '<th></th>' : '' ) + '</tr></thead><tbody>';
		rows.forEach( function ( row ) {
			var details = [ row.method, row.detail ].filter( Boolean ).join( ' · ' );
			html += '<tr>' +
				'<td class="qbls-when" title="' + esc( row.when ) + '">' + esc( row.ago ) + '<span class="qbls-sub">' + esc( row.when ) + '</span></td>' +
				'<td>' + badge( row.label, row.tone ) + '</td>' +
				'<td class="qbls-wrap">' + ( row.username ? esc( row.username ) : '<span class="qbls-muted">None</span>' ) + '</td>' +
				'<td>' + ipCell( row ) + ( row.device ? '<span class="qbls-sub">' + esc( row.device ) + '</span>' : '' ) + '</td>' +
				( opts.site ? '<td>' + esc( row.site || '' ) + '</td>' : '' ) +
				'<td class="qbls-wrap">' + esc( details ) + '</td>' +
				( opts.actions ? '<td class="qbls-actions">' + ( row.ip && row.ip !== '0.0.0.0' && row.ip !== QBLS.myIp ? '<button type="button" class="qbls-link qbls-link-danger" data-block-ip="' + esc( row.ip ) + '">Block</button>' : '' ) + '</td>' : '' ) +
				'</tr>';
		} );
		return html + '</tbody></table></div>';
	}

	var dashLoaded = 0;
	function loadDashboard() {
		if ( Date.now() - dashLoaded < 15000 ) {
			return;
		}
		dashLoaded = Date.now();
		action( 'dashboard' ).then( function ( r ) {
			if ( ! r.success ) {
				fail( r );
				return;
			}
			var d = r.data, s = d.stats;
			var set = function ( key, text ) {
				var el = document.querySelector( '[data-stat="' + key + '"]' );
				if ( el ) {
					el.textContent = text;
				}
			};
			set( 'signins', s.signins );
			set( 'failed', s.failed );
			set( 'locked', s.locked );
			set( 'blocked', s.blocked + ' lockouts and blocks this week' );
			var c = s.coverage;
			set( 'coverage', c.users ? Math.round( c.with / c.users * 100 ) + '%' : '0%' );
			set( 'coverage-admins', c.admins_with + ' of ' + c.admins + ' administrators' );
			drawChart( d.chart );
			var icons = { ok: 'yes-alt', warn: 'warning', err: 'dismiss' };
			$( 'qbls-checklist' ).innerHTML = d.checklist.map( function ( item ) {
				return '<li class="is-' + esc( item.tone ) + '"><span class="dashicons dashicons-' + icons[ item.tone ] + '" aria-hidden="true"></span><div><strong>' + esc( item.title ) + '</strong><span class="qbls-muted">' + esc( item.text ) + '</span></div><a href="#/' + esc( item.section ) + '">' + ( item.tone === 'ok' ? 'Settings' : 'Fix' ) + '</a></li>';
			} ).join( '' );
			$( 'qbls-recent' ).innerHTML = logTable( d.recent, { empty: 'No activity yet. Sign-ins and failures show up here.' } );
			renderStatus( d.status );
		} ).catch( function ( e ) { toast( String( e.message || e ), 'error' ); } );
	}
	loaders.dashboard = loadDashboard;
	window.addEventListener( 'resize', function () {
		if ( current === 'dashboard' ) {
			dashLoaded = 0;
			clearTimeout( window.qblsResize );
			window.qblsResize = setTimeout( loadDashboard, 300 );
		}
	} );

	var logState = { page: 1, pages: 1 };
	function loadLog() {
		var box = $( 'qbls-log' );
		if ( ! box ) {
			return;
		}
		action( 'log', {
			group: $( 'qbls-log-group' ).value,
			search: $( 'qbls-log-search' ).value,
			page: logState.page
		} ).then( function ( r ) {
			if ( ! r.success ) {
				fail( r );
				return;
			}
			logState.pages = Math.max( 1, r.data.pages );
			box.innerHTML = logTable( r.data.rows, { site: r.data.multi, actions: true, empty: 'No events match.' } );
			var pager = $( 'qbls-log-pager' );
			pager.hidden = r.data.pages <= 1;
			$( 'qbls-log-pageinfo' ).textContent = 'Page ' + logState.page + ' of ' + logState.pages + ' · ' + r.data.total + ' events';
			pager.querySelector( '[data-page="prev"]' ).disabled = logState.page <= 1;
			pager.querySelector( '[data-page="next"]' ).disabled = logState.page >= logState.pages;
		} ).catch( function ( e ) { toast( String( e.message || e ), 'error' ); } );
	}
	loaders.activity = loadLog;
	if ( $( 'qbls-log' ) ) {
		var searchTimer;
		$( 'qbls-log-group' ).addEventListener( 'change', function () { logState.page = 1; loadLog(); } );
		$( 'qbls-log-search' ).addEventListener( 'input', function () {
			clearTimeout( searchTimer );
			searchTimer = setTimeout( function () { logState.page = 1; loadLog(); }, 350 );
		} );
		$( 'qbls-log-refresh' ).addEventListener( 'click', loadLog );
		$( 'qbls-log-pager' ).addEventListener( 'click', function ( e ) {
			var b = e.target.closest( '[data-page]' );
			if ( b ) {
				logState.page += b.getAttribute( 'data-page' ) === 'next' ? 1 : -1;
				loadLog();
			}
		} );
		$( 'qbls-log-clear' ).addEventListener( 'click', function () {
			dialog( { title: 'Empty the activity log?', message: 'Every entry is deleted for good. Lockouts stay as they are.', confirm: 'Empty the log', danger: true, icon: 'trash' } ).then( function ( ok ) {
				if ( ok ) {
					action( 'log_clear' ).then( function ( r ) {
						if ( r.success ) {
							toast( r.data.message, 'ok' );
							logState.page = 1;
							loadLog();
							dashLoaded = 0;
						} else {
							fail( r );
						}
					} );
				}
			} );
		} );
	}

	app.addEventListener( 'click', function ( e ) {
		var b = e.target.closest( '[data-block-ip]' );
		if ( b ) {
			blockIpDialog( b.getAttribute( 'data-block-ip' ) );
		}
	} );

	function ipList( el, rules, empty ) {
		el.innerHTML = rules.length ? rules.map( function ( line ) {
			var parts = line.split( '#' );
			return '<li><span>' + esc( parts[0].trim() ) + '</span>' + ( parts[1] ? '<em>' + esc( parts.slice( 1 ).join( '#' ).trim() ) + '</em>' : '' ) + '</li>';
		} ).join( '' ) : '<li class="qbls-empty">' + esc( empty ) + '</li>';
	}

	function loadLockouts() {
		var box = $( 'qbls-lockouts' );
		if ( ! box ) {
			return;
		}
		action( 'lockouts' ).then( function ( r ) {
			if ( ! r.success ) {
				fail( r );
				return;
			}
			var rows = r.data.rows;
			if ( ! rows.length ) {
				box.innerHTML = '<p class="qbls-empty">No address is locked out right now.</p>';
			} else {
				box.innerHTML = '<div class="qbls-table-scroll"><table class="qbls-table"><thead><tr><th>Address</th><th>Last username tried</th><th>Reason</th><th>Locked until</th><th></th></tr></thead><tbody>' + rows.map( function ( row ) {
					return '<tr><td><span class="qbls-ip">' + esc( row.ip ) + '</span>' + ( row.long ? ' ' + badge( 'Long lockout', 'err' ) : '' ) + '</td>' +
						'<td class="qbls-wrap">' + ( row.user ? esc( row.user ) : '<span class="qbls-muted">None</span>' ) + '</td>' +
						'<td class="qbls-wrap">' + esc( row.reason ) + '<span class="qbls-sub">' + row.lockouts + ' lockout' + ( row.lockouts === 1 ? '' : 's' ) + ' in 24 hours</span></td>' +
						'<td class="qbls-when">' + esc( row.until ) + '<span class="qbls-sub">' + esc( row.left ) + ' left</span></td>' +
						'<td class="qbls-actions"><button type="button" class="qbls-link" data-unlock="' + esc( row.ip ) + '">Unlock</button><button type="button" class="qbls-link" data-allow="' + esc( row.ip ) + '">Always allow</button><button type="button" class="qbls-link qbls-link-danger" data-block-ip="' + esc( row.ip ) + '">Block for good</button></td></tr>';
				} ).join( '' ) + '</tbody></table></div>';
			}
			ipList( $( 'qbls-allow-list' ), r.data.allow, 'No addresses yet.' );
			ipList( $( 'qbls-deny-list' ), r.data.deny, 'No addresses yet.' );
			renderStatus( r.data.status );
		} ).catch( function ( e ) { toast( String( e.message || e ), 'error' ); } );
	}
	loaders.lockouts = loadLockouts;

	function addToList( list, ip, note ) {
		return action( 'ip_add', { list: list, ip: ip, note: note || '' } ).then( function ( r ) {
			if ( ! r.success ) {
				fail( r );
				return;
			}
			toast( r.data.message, 'ok' );
			if ( r.data.settings ) {
				applySettings( { ip_allow: r.data.settings.ip_allow, ip_deny: r.data.settings.ip_deny } );
				markClean();
			}
			loadLockouts();
			refreshStatus();
		} );
	}

	if ( $( 'qbls-lockouts' ) ) {
		$( 'qbls-lockouts' ).addEventListener( 'click', function ( e ) {
			var u = e.target.closest( '[data-unlock]' );
			var a = e.target.closest( '[data-allow]' );
			if ( u ) {
				action( 'unlock', { ip: u.getAttribute( 'data-unlock' ) } ).then( function ( r ) {
					if ( r.success ) {
						toast( r.data.message, 'ok' );
						loadLockouts();
					} else {
						fail( r );
					}
				} );
			} else if ( a ) {
				addToList( 'allow', a.getAttribute( 'data-allow' ), 'Added from Lockouts' );
			}
		} );
		$( 'qbls-unlock-all' ).addEventListener( 'click', function () {
			dialog( { title: 'Unlock every address?', message: 'All current lockouts end now and their failure counts start again from zero.', confirm: 'Unlock all', icon: 'unlock' } ).then( function ( ok ) {
				if ( ok ) {
					action( 'unlock_all' ).then( function ( r ) {
						if ( r.success ) {
							toast( r.data.message, 'ok' );
							loadLockouts();
						} else {
							fail( r );
						}
					} );
				}
			} );
		} );
		$( 'qbls-lock-new' ).addEventListener( 'click', function () { blockIpDialog( '' ); } );
		$( 'qbls-allow-me' ).addEventListener( 'click', function () {
			addToList( 'allow', QBLS.myIp, 'My address' );
		} );
	}

	var alertTest = $( 'qbls-alert-test' );
	if ( alertTest ) {
		alertTest.addEventListener( 'click', function () {
			var go = function () {
				busy( alertTest, true );
				action( 'alerts_test' ).then( function ( r ) {
					busy( alertTest, false );
					if ( ! r.success ) {
						fail( r );
						return;
					}
					var names = { email: 'Email', slack: 'Slack', webhook: 'Webhook' };
					info( {
						title: 'Test alert sent',
						icon: 'megaphone',
						html: '<ul class="qbls-checklist">' + Object.keys( r.data.results ).map( function ( k ) {
							var v = r.data.results[ k ];
							var ok = /^(Sent|Delivered)/.test( v );
							return '<li class="is-' + ( ok ? 'ok' : 'err' ) + '"><span class="dashicons dashicons-' + ( ok ? 'yes-alt' : 'dismiss' ) + '"></span><div><strong>' + esc( names[ k ] || k ) + '</strong><span class="qbls-muted">' + esc( v ) + '</span></div><span></span></li>';
						} ).join( '' ) + '</ul>'
					} );
				} ).catch( function ( e ) {
					busy( alertTest, false );
					toast( String( e.message || e ), 'error' );
				} );
			};
			if ( isDirty() ) {
				dialog( { title: 'Save first?', message: 'The test uses saved settings. Save your changes and send the test?', confirm: 'Save and test' } ).then( function ( ok ) {
					if ( ok ) {
						save().then( go );
					}
				} );
			} else {
				go();
			}
		} );
	}

	var exportBtn = $( 'qbls-export' );
	if ( exportBtn ) {
		exportBtn.addEventListener( 'click', function () {
			action( 'settings_export' ).then( function ( r ) {
				if ( r.success ) {
					download( r.data.file, JSON.stringify( r.data.data, null, 2 ) );
				} else {
					fail( r );
				}
			} );
		} );
		var drop = $( 'qbls-import-drop' );
		var fileInput = $( 'qbls-import-file' );
		var importBtn = $( 'qbls-import' );
		var picked = null;
		var showFile = function ( file ) {
			picked = file;
			drop.classList.toggle( 'has-file', !! file );
			drop.querySelector( '.qbls-drop-empty' ).hidden = !! file;
			drop.querySelector( '.qbls-drop-file' ).hidden = ! file;
			importBtn.disabled = ! file;
			if ( file ) {
				drop.querySelector( '.qbls-drop-name' ).textContent = file.name + ' (' + Math.max( 1, Math.round( file.size / 1024 ) ) + ' KB)';
			} else {
				fileInput.value = '';
			}
		};
		fileInput.addEventListener( 'change', function () { showFile( fileInput.files[0] || null ); } );
		[ 'dragenter', 'dragover' ].forEach( function ( ev ) {
			drop.addEventListener( ev, function ( e ) { e.preventDefault(); drop.classList.add( 'is-over' ); } );
		} );
		[ 'dragleave', 'drop' ].forEach( function ( ev ) {
			drop.addEventListener( ev, function ( e ) { e.preventDefault(); drop.classList.remove( 'is-over' ); } );
		} );
		drop.addEventListener( 'drop', function ( e ) {
			if ( e.dataTransfer.files[0] ) {
				showFile( e.dataTransfer.files[0] );
			}
		} );
		drop.addEventListener( 'click', function ( e ) {
			var b = e.target.closest( '[data-drop]' );
			if ( ! b ) {
				return;
			}
			e.preventDefault();
			if ( b.getAttribute( 'data-drop' ) === 'remove' ) {
				showFile( null );
			} else {
				fileInput.click();
			}
		} );
		importBtn.addEventListener( 'click', function () {
			if ( ! picked ) {
				return;
			}
			dialog( { title: 'Replace your settings?', message: 'Every setting is replaced by the one in ' + picked.name + '. Secret keys stay as they are.', confirm: 'Import', icon: 'upload' } ).then( function ( ok ) {
				if ( ! ok ) {
					return;
				}
				var reader = new FileReader();
				reader.onload = function () {
					action( 'settings_import', { json: String( reader.result ) } ).then( function ( r ) {
						if ( r.success ) {
							toast( r.data.message, 'ok' );
							snapshot = JSON.stringify( collect() );
							setTimeout( function () { window.location.reload(); }, 900 );
						} else {
							fail( r );
						}
					} );
				};
				reader.readAsText( picked );
			} );
		} );
		$( 'qbls-reset' ).addEventListener( 'click', function () {
			dialog( { title: 'Reset all settings?', message: 'Every setting goes back to its default. Secret keys, the log, two-factor setups and access links are kept.', confirm: 'Reset settings', danger: true, icon: 'image-rotate' } ).then( function ( ok ) {
				if ( ok ) {
					action( 'settings_reset' ).then( function ( r ) {
						if ( r.success ) {
							toast( r.data.message, 'ok' );
							snapshot = JSON.stringify( collect() );
							setTimeout( function () { window.location.reload(); }, 900 );
						} else {
							fail( r );
						}
					} );
				}
			} );
		} );
	}

	app.addEventListener( 'click', function ( e ) {
		var btn = e.target.closest( '[data-qbls-captcha-test]' );
		if ( ! btn ) {
			return;
		}
		e.preventDefault();
		var provider = btn.getAttribute( 'data-qbls-captcha-test' );
		var field = $( 'qbls-f-captcha_' + provider + '_secret' );
		busy( btn, true );
		action( 'captcha_test', { provider: provider, secret: field ? field.value : '' } ).then( function ( r ) {
			busy( btn, false );
			if ( r && r.success ) {
				toast( r.data.message, 'ok' );
			} else {
				toast( ( r && r.data && r.data.message ) || 'The key could not be checked.', 'error' );
			}
		} ).catch( function () {
			busy( btn, false );
			toast( 'The key could not be checked.', 'error' );
		} );
	} );

	var loginLink = $( 'qbls-login-address' );
	if ( loginLink && QBLS.modules && QBLS.modules.QBLS_Login_URL ) {
		savedHooks.push( function ( s ) {
			var info = QBLS.modules.QBLS_Login_URL;
			var url = s.login_slug ? info.base + s.login_slug + info.trailing : info.standard;
			loginLink.textContent = url;
			loginLink.href = url;
		} );
	}

	window.QBLS_APP = {
		action: action,
		toast: toast,
		dialog: dialog,
		form: form,
		info: info,
		esc: esc,
		busy: busy,
		copy: copy,
		download: download,
		fail: fail,
		badge: badge,
		ipCell: ipCell,
		addLoader: function ( slug, fn ) {
			loaders[ slug ] = fn;
			if ( current === slug ) {
				fn();
			}
		},
		onRoute: function ( fn ) {
			routeHooks.push( fn );
			if ( current ) {
				fn( current );
			}
		},
		onSaved: function ( fn ) { savedHooks.push( fn ); },
		settings: collect,
		applySettings: function ( s ) {
			applySettings( s );
			applyConditions();
		},
		markClean: markClean,
		isDirty: isDirty,
		save: save,
		refreshStatus: refreshStatus,
		current: function () { return current; }
	};

	window.addEventListener( 'hashchange', route );
	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', route );
	} else {
		setTimeout( route, 0 );
	}
} )();
