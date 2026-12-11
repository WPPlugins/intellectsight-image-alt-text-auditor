( function () {
	'use strict';

	var cfg = window.ISIAA;
	if ( ! cfg ) {
		return;
	}

	function post( action, data ) {
		var body = new URLSearchParams( data );
		body.append( 'action', action );
		body.append( 'nonce', cfg.nonce );
		return fetch( cfg.ajax, {
			method: 'POST',
			credentials: 'same-origin',
			body: body
		} ).then( function ( r ) {
			return r.json();
		} );
	}

	function fmt( str ) {
		var args = Array.prototype.slice.call( arguments, 1 );
		var i = 0;
		return str.replace( /%(\d+\$)?d/g, function () {
			return args[ i++ ];
		} );
	}

	// Full-site scan, one batch at a time.
	var scanBtn = document.getElementById( 'isiaa-scan' );
	var progress = document.getElementById( 'isiaa-progress' );

	function scanStep( offset ) {
		post( 'isiaa_scan', { offset: offset } ).then( function ( res ) {
			if ( ! res.success ) {
				progress.textContent = cfg.i18n.error;
				scanBtn.disabled = false;
				return;
			}
			var d = res.data;
			progress.textContent = fmt( cfg.i18n.scanning, Math.min( d.next_offset, d.total ), d.total );
			if ( d.done ) {
				window.location.href = window.location.pathname + '?page=intellectsight-image-alt-auditor';
			} else {
				scanStep( d.next_offset );
			}
		} ).catch( function () {
			progress.textContent = cfg.i18n.error;
			scanBtn.disabled = false;
		} );
	}

	if ( scanBtn ) {
		scanBtn.addEventListener( 'click', function () {
			scanBtn.disabled = true;
			progress.textContent = '';
			scanStep( 0 );
		} );
	}

	// Per-row fixes.
	function fixRow( tr, alt ) {
		var msg = tr.querySelector( '.isiaa-msg' );
		msg.textContent = '';
		return post( 'isiaa_fix', { id: tr.getAttribute( 'data-id' ), alt: alt } ).then( function ( res ) {
			if ( res.success ) {
				tr.classList.add( 'isiaa-done' );
				msg.textContent = cfg.i18n.saved;
				tr.querySelectorAll( 'button, input' ).forEach( function ( el ) {
					el.disabled = true;
				} );
				return true;
			}
			msg.textContent = ( res.data && res.data.message ) || cfg.i18n.error;
			return false;
		} ).catch( function () {
			msg.textContent = cfg.i18n.error;
			return false;
		} );
	}

	document.addEventListener( 'click', function ( e ) {
		var btn = e.target.closest( '.isiaa-save, .isiaa-decor' );
		if ( ! btn ) {
			return;
		}
		var tr = btn.closest( 'tr' );
		var alt = btn.classList.contains( 'isiaa-decor' ) ? '' : tr.querySelector( '.isiaa-input' ).value;
		fixRow( tr, alt );
	} );

	var all = document.getElementById( 'isiaa-apply-all' );
	if ( all ) {
		all.addEventListener( 'click', function () {
			var rows = Array.prototype.slice.call( document.querySelectorAll( '.isiaa-table tbody tr:not(.isiaa-done):not([data-issue="empty"])' ) );
			var total = rows.length;
			var n = 0;
			all.disabled = true;
			( function next() {
				if ( ! rows.length ) {
					all.textContent = cfg.i18n.finished;
					window.setTimeout( function () {
						window.location.reload();
					}, 600 );
					return;
				}
				var tr = rows.shift();
				var alt = tr.querySelector( '.isiaa-input' ).value.trim();
				n++;
				all.textContent = fmt( cfg.i18n.working, n, total );
				if ( '' === alt ) {
					next();
					return;
				}
				fixRow( tr, alt ).then( next );
			}() );
		} );
	}
}() );
