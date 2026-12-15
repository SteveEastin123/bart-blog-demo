( function( window, document ) {
	'use strict';

	function attach( editor ) {
		if ( editor.id !== 'content' ) {
			return;
		}

		function highlight() {
			const body = editor.getBody();
			if ( ! body ) {
				return;
			}
			editor.undoManager.ignore( () => {
				const doc = editor.getDoc();
				const walker = doc.createTreeWalker( body, window.NodeFilter.SHOW_TEXT );
				const nodes = [];
				while ( walker.nextNode() ) {
					const node = walker.currentNode;
					if ( ! node.parentElement.closest( '.ehrman-access-code, pre, code, script, style, .wpview' ) ) {
						nodes.push( node );
					}
				}
				for ( const node of nodes ) {
					const matches = Array.from( node.data.matchAll( /\[(?:standardcta|\/mepr-show|mepr-show\b[^\]\r\n]*)\]/g ) );
					if ( ! matches.length ) {
						continue;
					}
					const fragment = doc.createDocumentFragment();
					let offset = 0;
					for ( const match of matches ) {
						fragment.append( doc.createTextNode( node.data.slice( offset, match.index ) ) );
						const label = doc.createElement( 'span' );
						label.className = 'ehrman-access-code';
						// TinyMCE removes this editor-only wrapper, retaining the shortcode text.
						label.setAttribute( 'data-mce-bogus', '1' );
						label.setAttribute( 'contenteditable', 'false' );
						label.textContent = match[ 0 ];
						fragment.append( label );
						offset = match.index + match[ 0 ].length;
					}
					fragment.append( doc.createTextNode( node.data.slice( offset ) ) );
					node.replaceWith( fragment );
				}
			} );
		}

		editor.on( 'init SetContent', highlight );
		if ( editor.initialized ) {
			highlight();
		}
	}

	function start() {
		const editor = window.tinymce?.get( 'content' );
		if ( editor ) {
			attach( editor );
		}
		window.tinymce?.on( 'AddEditor', ( event ) => attach( event.editor ) );
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', start );
	} else {
		start();
	}
}( window, document ) );
