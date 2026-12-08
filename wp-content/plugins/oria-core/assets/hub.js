/* Oria hub: type to filter the "Everything" map; Enter opens the first match; "/" focuses the box. */
( function () {
	// One-click decisions ask first: they publish, or email somebody.
	// The button pressed may carry its own question (one form, several buttons).
	document.addEventListener( 'submit', function ( e ) {
		var by  = e.submitter && e.submitter.getAttribute( 'data-confirm' );
		var msg = by || ( e.target.getAttribute && e.target.getAttribute( 'data-confirm' ) );
		if ( msg && ! window.confirm( msg ) ) {
			e.preventDefault();
		}
	} );

	// "Select all" boxes tick every row box in the same table.
	document.addEventListener( 'change', function ( e ) {
		if ( e.target.hasAttribute && e.target.hasAttribute( 'data-oh-all' ) ) {
			var table = e.target.closest( 'table' );
			Array.prototype.forEach.call( table.querySelectorAll( 'tbody input[type=checkbox]' ), function ( cb ) {
				cb.checked = e.target.checked;
			} );
		}
	} );

	var box = document.getElementById( 'oh-jump' );
	if ( ! box ) {
		return;
	}
	var items = Array.prototype.slice.call( document.querySelectorAll( '.oh-group li' ) );
	var groups = Array.prototype.slice.call( document.querySelectorAll( '.oh-group' ) );
	var none = document.querySelector( '.oh-map__none' );

	function filter() {
		var words = box.value.toLowerCase().trim().split( /\s+/ ).filter( Boolean );
		var first = null;
		items.forEach( function ( li ) {
			var k = li.getAttribute( 'data-k' ) || '';
			var hit = words.every( function ( w ) { return k.indexOf( w ) !== -1; } );
			li.hidden = ! hit;
			li.classList.remove( 'is-hit' );
			if ( hit && words.length && ! first ) {
				first = li;
			}
		} );
		groups.forEach( function ( g ) {
			g.hidden = ! g.querySelector( 'li:not([hidden])' );
		} );
		if ( first ) {
			first.classList.add( 'is-hit' );
		}
		if ( none ) {
			none.hidden = !! document.querySelector( '.oh-group:not([hidden])' );
		}
		return first;
	}

	box.addEventListener( 'input', filter );
	box.addEventListener( 'keydown', function ( e ) {
		if ( 'Enter' === e.key ) {
			var first = filter();
			if ( first ) {
				window.location.href = first.querySelector( 'a' ).href;
			}
		} else if ( 'Escape' === e.key ) {
			box.value = '';
			filter();
		}
	} );
	document.addEventListener( 'keydown', function ( e ) {
		var t = e.target;
		if ( '/' === e.key && ! /^(INPUT|TEXTAREA|SELECT)$/.test( t.tagName ) && ! t.isContentEditable ) {
			e.preventDefault();
			box.focus();
		}
	} );
}() );
