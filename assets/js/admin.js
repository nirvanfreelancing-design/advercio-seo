/* Advercio SEO admin (vanilla JS, no build step). */
( function () {
	'use strict';

	var cfg = window.AdvercioSEO || { i18n: {} };
	var t = cfg.i18n || {};

	/** Count user-perceived characters (grapheme clusters) so Hindi conjuncts count correctly. */
	function graphemes( str ) {
		str = str || '';
		if ( window.Intl && Intl.Segmenter ) {
			var n = 0;
			var it = new Intl.Segmenter( undefined, { granularity: 'grapheme' } ).segment( str )[ Symbol.iterator ]();
			while ( ! it.next().done ) {
				n++;
			}
			return n;
		}
		return Array.from( str ).length;
	}

	function esc( s ) {
		var d = document.createElement( 'div' );
		d.textContent = s == null ? '' : String( s );
		return d.innerHTML;
	}

	function renderTemplate( tpl, vars ) {
		var out = String( tpl || '' ).replace( /%([a-z_]+)%/g, function ( m, k ) {
			return vars[ k ] != null ? vars[ k ] : '';
		} );
		out = out.replace( /\s+/g, ' ' ).trim();
		if ( vars.sep ) {
			var sep = vars.sep.replace( /[.*+?^${}()|[\]\\]/g, '\\$&' );
			out = out.replace( new RegExp( '^(?:' + sep + '\\s*)+|(?:\\s*' + sep + ')+$', 'g' ), '' ).trim();
		}
		return out;
	}

	// Confirm dangerous links.
	document.addEventListener( 'click', function ( e ) {
		var a = e.target.closest && e.target.closest( '[data-confirm]' );
		if ( a && ! window.confirm( a.getAttribute( 'data-confirm' ) ) ) {
			e.preventDefault();
		}
	} );

	// Long-running batched jobs (migration): continue automatically.
	document.addEventListener( 'DOMContentLoaded', function () {
		var form = document.querySelector( 'form.advercio-autosubmit' );
		if ( form ) {
			window.setTimeout( function () {
				form.submit();
			}, 600 );
		}
	} );

	// Chart hover: crosshair snaps to the nearest day; one tooltip lists every measure.
	function initChart( fig ) {
		var points;
		try {
			points = JSON.parse( fig.getAttribute( 'data-points' ) || '[]' );
		} catch ( e ) {
			return;
		}
		var svg = fig.querySelector( 'svg' );
		var cross = fig.querySelector( '.advercio-chart__cross' );
		var tip = fig.querySelector( '.advercio-chart__tip' );
		var w = parseFloat( fig.getAttribute( 'data-w' ) );
		var ml = parseFloat( fig.getAttribute( 'data-ml' ) );
		var pw = parseFloat( fig.getAttribute( 'data-pw' ) );
		if ( ! svg || ! cross || ! tip || points.length < 2 ) {
			return;
		}
		function show( clientX ) {
			var rect = svg.getBoundingClientRect();
			var vx = ( clientX - rect.left ) / rect.width * w;
			var i = Math.round( ( vx - ml ) / pw * ( points.length - 1 ) );
			i = Math.max( 0, Math.min( points.length - 1, i ) );
			var x = ml + pw * i / ( points.length - 1 );
			cross.setAttribute( 'x1', x );
			cross.setAttribute( 'x2', x );
			cross.setAttribute( 'visibility', 'visible' );
			var p = points[ i ];
			tip.textContent = '';
			var head = document.createElement( 'strong' );
			head.textContent = p.d;
			tip.appendChild( head );
			( p.t || [] ).forEach( function ( row ) {
				var line = document.createElement( 'span' );
				line.textContent = row[ 0 ] + ': ' + row[ 1 ];
				tip.appendChild( line );
			} );
			tip.hidden = false;
			var left = x / w * rect.width;
			tip.style.left = Math.min( Math.max( left, 70 ), rect.width - 70 ) + 'px';
		}
		function hide() {
			cross.setAttribute( 'visibility', 'hidden' );
			tip.hidden = true;
		}
		svg.addEventListener( 'pointermove', function ( e ) {
			show( e.clientX );
		} );
		svg.addEventListener( 'pointerleave', hide );
		svg.setAttribute( 'tabindex', '0' );
		var idx = points.length - 1;
		svg.addEventListener( 'keydown', function ( e ) {
			if ( 'ArrowLeft' !== e.key && 'ArrowRight' !== e.key ) {
				return;
			}
			e.preventDefault();
			idx = Math.max( 0, Math.min( points.length - 1, idx + ( 'ArrowLeft' === e.key ? -1 : 1 ) ) );
			var rect = svg.getBoundingClientRect();
			show( rect.left + ( ml + pw * idx / ( points.length - 1 ) ) / w * rect.width );
		} );
		svg.addEventListener( 'blur', hide );
	}
	document.addEventListener( 'DOMContentLoaded', function () {
		Array.prototype.forEach.call( document.querySelectorAll( '.advercio-chart[data-points]' ), initChart );
	} );

	// Character counters.
	function updateCounter( input ) {
		var limit = parseInt( input.getAttribute( 'data-limit' ), 10 );
		var counter = document.querySelector( '.advercio-counter[data-for="' + input.id + '"]' );
		if ( ! counter || ! limit ) {
			return;
		}
		var n = graphemes( input.value );
		counter.textContent = n + ' / ' + limit + ' ' + ( t.chars || '' );
		counter.className = 'advercio-counter ' + ( n === 0 ? '' : n > limit ? 'is-over' : n < limit * 0.5 ? 'is-short' : 'is-good' );
	}
	document.querySelectorAll( '[data-limit]' ).forEach( function ( el ) {
		updateCounter( el );
		el.addEventListener( 'input', function () {
			updateCounter( el );
		} );
	} );

	var box = document.querySelector( '.advercio-metabox' );
	if ( ! box ) {
		return;
	}

	// Tabs.
	box.querySelectorAll( '.advercio-tab' ).forEach( function ( tab ) {
		tab.addEventListener( 'click', function () {
			var name = tab.getAttribute( 'data-tab' );
			box.querySelectorAll( '.advercio-tab' ).forEach( function ( x ) {
				x.classList.toggle( 'is-active', x === tab );
				x.setAttribute( 'aria-selected', x === tab ? 'true' : 'false' );
			} );
			box.querySelectorAll( '.advercio-panel' ).forEach( function ( p ) {
				var on = p.getAttribute( 'data-panel' ) === name;
				p.classList.toggle( 'is-active', on );
				p.hidden = ! on;
			} );
		} );
	} );

	// Search tab: load per-URL Google data on first open.
	function loadSearchPanel() {
		var target = box.querySelector( '.advercio-search-panel' );
		if ( ! target || target.getAttribute( 'data-loaded' ) !== '0' || ! window.wp || ! wp.apiFetch ) {
			return;
		}
		target.setAttribute( 'data-loaded', '1' );
		wp.apiFetch( {
			path: '/' + cfg.restNamespace + '/search-panel/' + ( parseInt( box.getAttribute( 'data-post-id' ), 10 ) || 0 )
		} ).then( function ( res ) {
			target.innerHTML = res && res.html ? res.html : '';
		} ).catch( function () {
			target.innerHTML = '<p class="is-error">' + esc( t.searchError ) + '</p>';
		} );
	}
	box.querySelectorAll( '.advercio-tab[data-tab="search"]' ).forEach( function ( tab ) {
		tab.addEventListener( 'click', loadSearchPanel );
	} );

	function editor() {
		return window.wp && wp.data && wp.data.select && wp.data.select( 'core/editor' );
	}

	function postTitle() {
		var ed = editor();
		if ( ed && ed.getEditedPostAttribute ) {
			return ed.getEditedPostAttribute( 'title' ) || '';
		}
		var el = document.getElementById( 'title' );
		return el ? el.value : '';
	}

	function postContent() {
		var ed = editor();
		if ( ed && ed.getEditedPostContent ) {
			return ed.getEditedPostContent() || '';
		}
		if ( window.tinymce && tinymce.get( 'content' ) && ! tinymce.get( 'content' ).isHidden() ) {
			return tinymce.get( 'content' ).getContent();
		}
		var el = document.getElementById( 'content' );
		return el ? el.value : '';
	}

	function field( name ) {
		var el = box.querySelector( '[data-field="' + name + '"]' );
		return el ? el.value : '';
	}

	function plainExcerpt( html ) {
		var d = document.createElement( 'div' );
		d.innerHTML = html
			.replace( /<(script|style)[\s\S]*?<\/\1>/gi, '' )
			.replace( /<\/(p|div|h[1-6]|li|blockquote|figcaption)>|<br\s*\/?>/gi, '$& ' );
		var txt = ( d.textContent || '' ).replace( /\s+/g, ' ' ).trim();
		return txt.length > 155 ? txt.slice( 0, 155 ).replace( /\s+\S*$/, '' ) + '…' : txt;
	}

	function seoTitle() {
		var vars = { title: postTitle(), sitename: cfg.siteName, sep: cfg.separator, tagline: '', page: '', author: '' };
		return renderTemplate( field( 'title' ) || cfg.titleFormat, vars );
	}

	// Snippet preview.
	function updateSnippet() {
		var title = seoTitle();
		var desc = field( 'description' ) || plainExcerpt( postContent() );
		var url = box.getAttribute( 'data-permalink' ) || cfg.homeUrl;
		try {
			url = decodeURI( url );
		} catch ( e ) {}
		box.querySelector( '.advercio-snippet__url' ).textContent = url;
		box.querySelector( '.advercio-snippet__title' ).textContent = title;
		box.querySelector( '.advercio-snippet__desc' ).textContent = desc;
	}
	box.addEventListener( 'input', updateSnippet );
	updateSnippet();

	// Live analysis (rule-based, server side).
	var bodyEl = box.querySelector( '.advercio-analysis__body' );
	var timer = null;
	function analyze() {
		if ( ! window.wp || ! wp.apiFetch ) {
			return;
		}
		bodyEl.innerHTML = '<p class="advercio-muted">' + esc( t.analyzing ) + '</p>';
		wp.apiFetch( {
			path: '/' + cfg.restNamespace + '/analyze',
			method: 'POST',
			data: {
				post_id: parseInt( box.getAttribute( 'data-post-id' ), 10 ) || 0,
				title: seoTitle(),
				description: field( 'description' ),
				content: postContent(),
				keyword: field( 'focus_keyword' ),
				slug: box.getAttribute( 'data-slug' ) || ''
			}
		} ).then( function ( res ) {
			var s = res.summary || {};
			var html = '<p class="advercio-summary"><span class="is-good">' + esc( t.good ) + ': ' + ( s.good || 0 ) + '</span> <span class="is-warning">' + esc( t.ok ) + ': ' + ( s.ok || 0 ) + '</span> <span class="is-error">' + esc( t.problem ) + ': ' + ( s.problem || 0 ) + '</span></p><ul class="advercio-checks">';
			var order = { problem: 0, ok: 1, good: 2 };
			( res.checks || [] ).sort( function ( a, b ) {
				return order[ a.status ] - order[ b.status ];
			} ).forEach( function ( c ) {
				var cls = c.status === 'good' ? 'good' : c.status === 'ok' ? 'warning' : 'error';
				html += '<li class="is-' + cls + '">' + esc( c.message ) + '</li>';
			} );
			bodyEl.innerHTML = html + '</ul>';
		} ).catch( function () {
			bodyEl.innerHTML = '<p class="is-error">' + esc( t.error ) + '</p>';
		} );
	}
	function scheduleAnalyze( delay ) {
		clearTimeout( timer );
		timer = setTimeout( analyze, delay );
	}
	box.querySelector( '.advercio-analyze' ).addEventListener( 'click', analyze );
	box.addEventListener( 'input', function () {
		scheduleAnalyze( 1200 );
	} );

	// AI suggestions (only rendered when a site manager has set up AI and recorded consent).
	var aiOut = box.querySelector( '.advercio-ai__results' );
	function aiSuggest( btn ) {
		var name = btn.getAttribute( 'data-ai-field' );
		var input = box.querySelector( 'input[data-field="' + name + '"], textarea[data-field="' + name + '"]' );
		if ( ! aiOut || ! input || ! window.wp || ! wp.apiFetch ) {
			return;
		}
		btn.disabled = true;
		aiOut.innerHTML = '<p class="advercio-muted">' + esc( t.aiWorking ) + '</p>';
		wp.apiFetch( {
			path: '/' + cfg.restNamespace + '/ai/suggest',
			method: 'POST',
			data: {
				post_id: parseInt( box.getAttribute( 'data-post-id' ), 10 ) || 0,
				field: name,
				title: postTitle(),
				content: postContent()
			}
		} ).then( function ( res ) {
			var list = document.createElement( 'ul' );
			list.className = 'advercio-ai__list';
			( res.suggestions || [] ).forEach( function ( text ) {
				var li = document.createElement( 'li' );
				var span = document.createElement( 'span' );
				span.textContent = text;
				var use = document.createElement( 'button' );
				use.type = 'button';
				use.className = 'button button-small';
				use.textContent = t.aiUse;
				use.addEventListener( 'click', function () {
					input.value = text;
					input.dispatchEvent( new Event( 'input', { bubbles: true } ) );
					input.focus();
				} );
				li.appendChild( span );
				li.appendChild( document.createTextNode( ' ' ) );
				li.appendChild( use );
				list.appendChild( li );
			} );
			aiOut.innerHTML = '';
			var note = document.createElement( 'p' );
			note.className = 'description';
			note.textContent = ( t.aiLabel || '' ).replace( '%s', ( res.provider || '' ) + ( res.model ? ' · ' + res.model : '' ) );
			aiOut.appendChild( note );
			aiOut.appendChild( list );
		} ).catch( function ( err ) {
			aiOut.innerHTML = '<p class="is-error">' + esc( err && err.message ? err.message : t.aiError ) + '</p>';
		} ).then( function () {
			btn.disabled = false;
		} );
	}
	box.querySelectorAll( '.advercio-ai-suggest' ).forEach( function ( btn ) {
		btn.addEventListener( 'click', function () {
			aiSuggest( btn );
		} );
	} );

	// Block editor: the data store fills asynchronously; react to title/content changes.
	if ( window.wp && wp.data && wp.data.subscribe && editor() ) {
		var last = '';
		wp.data.subscribe( function () {
			var ed = editor();
			if ( ! ed || ! ed.getEditedPostAttribute ) {
				return;
			}
			var sig = ( ed.getEditedPostAttribute( 'title' ) || '' ) + '|' + ( ed.getEditedPostAttribute( 'slug' ) || '' ) + '|' + ( ed.getEditedPostContent ? ed.getEditedPostContent().length : 0 );
			if ( sig !== last ) {
				last = sig;
				if ( ed.getEditedPostAttribute( 'slug' ) ) {
					box.setAttribute( 'data-slug', ed.getEditedPostAttribute( 'slug' ) );
				}
				updateSnippet();
				scheduleAnalyze( 1500 );
			}
		} );
	} else {
		scheduleAnalyze( 800 );
	}
} )();
