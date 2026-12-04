( function () {
	'use strict';

	var APP = window.QBLS_APP;
	var DATA = window.QBLS && window.QBLS.modules ? window.QBLS.modules.QBLS_Design : null;
	var section = document.querySelector( '.qbls-section[data-section="design"]' );
	var root = document.getElementById( 'qbls-design' );
	if ( ! APP || ! DATA || ! section || ! root ) {
		return;
	}

	var frame = root.querySelector( '.qbls-preview-frame iframe' );
	var holder = root.querySelector( '.qbls-preview-frame' );
	var stage = root.querySelector( '.qbls-preview-stage' );
	var images = DATA.images || {};
	var HEX = /^#([0-9a-f]{3}|[0-9a-f]{6})$/i;
	var TEMPLATE_KEYS = {
		design_bg: 'bg',
		design_bg2: 'bg2',
		design_card: 'card',
		design_text: 'text',
		design_muted: 'muted',
		design_accent: 'accent',
		design_accent_text: 'accent_text',
		design_link: 'link',
		design_field_bg: 'field_bg',
		design_field_border: 'field_border'
	};
	var targetOrigin = window.location.origin;
	var loaded = false;
	var timer = null;
	var device = 'desktop';
	var pickers = [];
	var hooks = [];
	var fallback = DATA.fallback || 'classic';

	try {
		targetOrigin = new URL( DATA.previewUrl, window.location.href ).origin;
	} catch ( e ) {
		targetOrigin = window.location.origin;
	}

	function truthy( v ) {
		return v === true || v === 1 || v === '1' || v === 'true' || v === 'on';
	}

	function values() {
		var all = APP.settings() || {};
		var out = {};
		Object.keys( all ).forEach( function ( k ) {
			if ( k.indexOf( 'design_' ) === 0 ) {
				out[ k ] = all[ k ];
			}
		} );
		return out;
	}

	function int( v, def ) {
		var n = parseInt( v, 10 );
		return isNaN( n ) ? def : n;
	}

	function cssUrl( url ) {
		return 'url("' + String( url ).replace( /["'()\\\s]/g, function ( c ) {
			return encodeURIComponent( c );
		} ) + '")';
	}

	function logo( v ) {
		var width = Math.max( 24, Math.min( 400, int( v.design_logo_width, 84 ) ) );
		var img = images[ v.design_logo ];
		if ( int( v.design_logo, 0 ) > 0 && img ) {
			var height = img.w > 1 && img.h > 1 ? Math.round( width * img.h / img.w ) : width;
			return { type: 'image', url: img.url, w: width, h: Math.min( 400, Math.max( 8, height ) ) };
		}
		if ( DATA.siteIcon ) {
			var size = Math.min( width, 120 );
			return { type: 'image', url: DATA.siteIcon, w: size, h: size };
		}
		return { type: 'text' };
	}

	function build( v ) {
		var on = truthy( v.design_on );
		var tpl = DATA.templates[ v.design_template ] ? v.design_template : fallback;
		var lg = logo( v );
		var ctx = {
			values: v,
			on: on,
			template: tpl,
			layout: DATA.templates[ tpl ].layout,
			logo: lg,
			vars: [],
			classes: [],
			css: [],
			message: {}
		};
		Object.keys( DATA.colorVars ).forEach( function ( key ) {
			if ( HEX.test( v[ key ] || '' ) ) {
				ctx.vars.push( '--qbls-' + DATA.colorVars[ key ] + ':' + v[ key ] );
			}
		} );
		if ( HEX.test( v.design_bg || '' ) && ! HEX.test( v.design_bg2 || '' ) ) {
			ctx.vars.push( '--qbls-bg2:' + v.design_bg );
		}
		if ( v.design_bg_angle && v.design_bg_angle !== 'auto' ) {
			ctx.vars.push( '--qbls-angle:' + int( v.design_bg_angle, 160 ) + 'deg' );
		}
		if ( lg.type === 'image' ) {
			ctx.vars.push( '--qbls-logo:' + cssUrl( lg.url ) );
			ctx.vars.push( '--qbls-logo-w:' + lg.w + 'px' );
			ctx.vars.push( '--qbls-logo-h:' + lg.h + 'px' );
		}
		ctx.classes.push( 'qbls-design', 'qbls-t-' + tpl, 'qbls-l-' + ctx.layout, 'qbls-logo-' + lg.type );
		[ 'backlink', 'language', 'lostpw' ].forEach( function ( part ) {
			if ( truthy( v[ 'design_hide_' + part ] ) ) {
				ctx.classes.push( 'qbls-hide-' + part );
			}
		} );
		if ( truthy( v.design_remember ) ) {
			ctx.classes.push( 'qbls-remember-default' );
		}
		hooks.forEach( function ( fn ) {
			fn( ctx );
		} );
		var css = ctx.vars.length ? 'body.qbls-login.qbls-design{' + ctx.vars.join( ';' ) + '}' : '';
		if ( ctx.css.length ) {
			css += '\n' + ctx.css.join( '\n' );
		}
		var out = {
			type: 'qbls-design',
			classes: on ? ctx.classes : [],
			css: on ? css : '',
			heading: on ? String( v.design_heading || '' ) : '',
			message: on ? String( v.design_message || '' ) : '',
			footer: on ? String( v.design_footer || '' ) : '',
			remember: on && truthy( v.design_remember ),
			siteName: DATA.siteName || ''
		};
		Object.keys( ctx.message ).forEach( function ( key ) {
			if ( ! Object.prototype.hasOwnProperty.call( out, key ) ) {
				out[ key ] = ctx.message[ key ];
			}
		} );
		return out;
	}

	function send() {
		timer = null;
		if ( ! loaded || ! frame.contentWindow ) {
			return;
		}
		try {
			frame.contentWindow.postMessage( build( values() ), targetOrigin );
		} catch ( e ) {
			return;
		}
	}

	function schedule() {
		if ( timer ) {
			clearTimeout( timer );
		}
		timer = setTimeout( send, 60 );
	}

	function fit() {
		if ( ! loaded ) {
			return;
		}
		var mobile = device === 'mobile';
		var room = stage.clientWidth - ( mobile ? 44 : 28 );
		var dims = mobile ? { w: 390, h: 780 } : { w: 1280, h: 820 };
		var tall = Math.max( 360, Math.min( 640, window.innerHeight - 340 ) );
		var scale = mobile ? Math.min( 1, room / dims.w, tall / dims.h ) : Math.min( 1, room / dims.w );
		scale = Math.max( 0.2, scale );
		frame.style.width = dims.w + 'px';
		frame.style.height = dims.h + 'px';
		frame.style.transform = 'scale(' + scale + ')';
		holder.style.width = Math.round( dims.w * scale ) + 'px';
		holder.style.height = Math.round( dims.h * scale ) + 'px';
	}

	function load() {
		if ( loaded ) {
			return;
		}
		loaded = true;
		frame.addEventListener( 'load', function () {
			holder.classList.add( 'is-ready' );
			send();
		} );
		frame.setAttribute( 'src', frame.getAttribute( 'data-src' ) );
		fit();
	}

	window.addEventListener( 'message', function ( e ) {
		if ( e.source === frame.contentWindow && e.data && e.data.type === 'qbls-preview-ready' ) {
			send();
		}
	} );

	if ( window.ResizeObserver ) {
		new window.ResizeObserver( fit ).observe( stage );
	}
	window.addEventListener( 'resize', fit );

	Array.prototype.forEach.call( root.querySelectorAll( '.qbls-device [data-device]' ), function ( btn ) {
		btn.addEventListener( 'click', function () {
			device = btn.getAttribute( 'data-device' );
			stage.setAttribute( 'data-device', device );
			Array.prototype.forEach.call( root.querySelectorAll( '.qbls-device [data-device]' ), function ( b ) {
				var on = b === btn;
				b.classList.toggle( 'is-active', on );
				b.setAttribute( 'aria-pressed', on ? 'true' : 'false' );
			} );
			fit();
		} );
	} );

	var reload = document.getElementById( 'qbls-preview-reload' );
	if ( reload ) {
		reload.addEventListener( 'click', function () {
			if ( ! loaded ) {
				load();
				return;
			}
			holder.classList.remove( 'is-ready' );
			frame.setAttribute( 'src', frame.getAttribute( 'data-src' ) );
		} );
	}

	function fire( el, type ) {
		el.dispatchEvent( new Event( type, { bubbles: true } ) );
	}

	Array.prototype.forEach.call( root.querySelectorAll( '[data-image-picker]' ), function ( box ) {
		var input = box.querySelector( 'input[data-setting]' );
		var thumb = box.querySelector( '.qbls-image-thumb' );
		var media = null;

		function show( url ) {
			thumb.textContent = '';
			if ( url ) {
				var img = document.createElement( 'img' );
				img.src = url;
				img.alt = '';
				thumb.appendChild( img );
				box.classList.add( 'has-image' );
			} else {
				var empty = document.createElement( 'span' );
				empty.className = 'qbls-image-empty';
				empty.textContent = 'No image';
				thumb.appendChild( empty );
				box.classList.remove( 'has-image' );
			}
		}

		function set( id, url, quiet ) {
			input.value = String( id || 0 );
			show( id ? url : '' );
			if ( ! quiet ) {
				fire( input, 'input' );
				fire( input, 'change' );
			}
		}

		box.querySelector( '[data-image-choose]' ).addEventListener( 'click', function () {
			if ( ! window.wp || ! window.wp.media ) {
				APP.toast( 'The media library is not available on this screen.', 'error' );
				return;
			}
			if ( ! media ) {
				media = window.wp.media( {
					title: 'Choose an image',
					library: { type: 'image' },
					multiple: false,
					button: { text: 'Use this image' }
				} );
				media.on( 'select', function () {
					var a = media.state().get( 'selection' ).first().toJSON();
					var small = a.sizes && a.sizes.medium ? a.sizes.medium.url : a.url;
					images[ a.id ] = { url: a.url, w: a.width || 0, h: a.height || 0, thumb: small };
					set( a.id, small );
				} );
			}
			media.open();
		} );
		box.querySelector( '[data-image-remove]' ).addEventListener( 'click', function () {
			set( 0, '' );
		} );
		pickers.push( { clear: function () { set( 0, '', true ); } } );
	} );

	function templateHints() {
		var v = values();
		var tpl = DATA.templates[ v.design_template ];
		if ( ! tpl ) {
			return;
		}
		Object.keys( TEMPLATE_KEYS ).forEach( function ( key ) {
			var input = section.querySelector( '[data-setting="' + key + '"]' );
			var hex = tpl.vars[ TEMPLATE_KEYS[ key ] ];
			if ( key === 'design_bg2' && HEX.test( v.design_bg || '' ) ) {
				hex = v.design_bg;
			}
			if ( ! input || ! hex ) {
				return;
			}
			input.setAttribute( 'placeholder', hex );
			if ( ! input.value ) {
				var swatch = input.parentNode ? input.parentNode.querySelector( '.qbls-color-swatch' ) : null;
				if ( swatch ) {
					swatch.value = hex.length === 4 ? '#' + hex[1] + hex[1] + hex[2] + hex[2] + hex[3] + hex[3] : hex;
				}
			}
		} );
	}

	var reset = document.getElementById( 'qbls-design-reset' );
	if ( reset ) {
		reset.addEventListener( 'click', function () {
			APP.dialog( {
				title: 'Reset the login page design?',
				message: 'Template, logo, colours, texts and every other design setting go back to their defaults. The live login page only changes when you save.',
				confirm: 'Reset design',
				danger: true,
				icon: 'image-rotate'
			} ).then( function ( ok ) {
				if ( ! ok ) {
					return;
				}
				var defs = DATA.defaults || {};
				var last = null;
				Array.prototype.forEach.call( section.querySelectorAll( '[data-setting^="design_"]' ), function ( el ) {
					var key = el.getAttribute( 'data-setting' );
					if ( key === 'design_on' || ! Object.prototype.hasOwnProperty.call( defs, key ) ) {
						return;
					}
					var def = defs[ key ];
					if ( el.type === 'checkbox' ) {
						el.checked = truthy( def );
					} else if ( el.type === 'radio' ) {
						el.checked = String( el.value ) === String( def );
					} else {
						el.value = String( def );
					}
					fire( el, 'input' );
					last = el;
				} );
				pickers.forEach( function ( p ) {
					p.clear();
				} );
				if ( last ) {
					fire( last, 'change' );
				}
				templateHints();
				schedule();
				APP.toast( 'Design reset. Save to put it live.' );
			} );
		} );
	}

	function onEdit( e ) {
		var el = e.target;
		if ( ! el || ! el.getAttribute ) {
			return;
		}
		var key = el.getAttribute( 'data-setting' ) || '';
		if ( key.indexOf( 'design_' ) !== 0 ) {
			return;
		}
		if ( key === 'design_template' || key === 'design_bg' ) {
			templateHints();
		}
		schedule();
	}
	section.addEventListener( 'input', onEdit );
	section.addEventListener( 'change', onEdit );

	if ( typeof APP.onRoute === 'function' ) {
		APP.onRoute( function ( slug ) {
			if ( slug === 'design' ) {
				load();
				fit();
			}
		} );
	}

	window.QBLS_DESIGN = {
		data: DATA,
		images: images,
		root: root,
		section: section,
		values: values,
		int: int,
		truthy: truthy,
		cssUrl: cssUrl,
		refresh: schedule,
		onBuild: function ( fn ) {
			if ( typeof fn === 'function' ) {
				hooks.push( fn );
				schedule();
			}
		}
	};

	templateHints();
	if ( window.location.hash.indexOf( '#/design' ) === 0 ) {
		load();
	}
} )();
