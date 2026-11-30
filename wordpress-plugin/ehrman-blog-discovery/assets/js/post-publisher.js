( function ( window, document ) {
	'use strict';
	const listeners = new Set();
	let baseline;
	let checkedText = null;
	let missingText = true;
	let saving = false;
	let metadata = { dirty: false, busy: false };
	const value = selector => document.querySelector( selector )?.value || '';
	const contentEditor = () => window.tinymce?.get( 'content' );
	function content() {
		const editor = contentEditor();
		return editor && ! editor.isHidden() ? editor.getContent() : value( '#content' );
	}
	function source() {
		return [ value( '#title' ), content(), value( '#post_author_override' ), value( '#ehrman-transcript' ),
			...Array.from( document.querySelectorAll( '#timestampdiv input, #timestampdiv select, #post_status, #post_name' ), item => item.value ) ];
	}
	function needsText() {
		const current = [ content(), value( '#ehrman-transcript' ) ];
		if ( checkedText && current.every( ( text, index ) => text === checkedText[ index ] ) ) return missingText;
		checkedText = current;
		const markup = current[ 0 ].replace( /\[(?:\/?ehrman_video|\/?embed)\b[^\]]*\]/gi, '' );
		const parsed = new window.DOMParser().parseFromString( markup, 'text/html' );
		parsed.querySelectorAll( 'script, style, iframe, video, audio' ).forEach( node => node.remove() );
		const text = ( parsed.body.textContent + '\n' + current[ 1 ] ).replace( /(?:https?:\/\/|www\.)\S+/giu, '' );
		missingText = ! /\p{L}/u.test( text );
		return missingText;
	}
	function notify() {
		const notice = document.getElementById( 'ehrman-publisher-needs-text' );
		if ( notice ) notice.hidden = ! needsText() || value( '[name="ehrman_metadata_mode"]:checked' ) !== 'automatic';
		listeners.forEach( listener => listener() );
	}
	function start() {
		// Keep the label with WordPress's tabs, including when the toolbar sticks on scroll.
		const heading = document.querySelector( '.ehrman-post-heading' );
		const tools = document.getElementById( 'wp-content-editor-tools' );
		if ( heading && tools ) tools.prepend( heading );
		baseline = source();
		const originalText = value( '#content' );
		function initialized() {
			// Normalize only the original content, never edits made before switching to Visual.
			if ( value( '#content' ) === originalText ) baseline[ 1 ] = content();
			notify();
		}
		const editor = contentEditor();
		if ( editor && ! editor.initialized ) editor.on( 'init', initialized );
		window.tinymce?.on( 'AddEditor', event => {
			if ( event.editor.id === 'content' ) event.editor.on( 'init', initialized );
		} );
		const form = document.querySelector( 'form#post' );
		if ( ! form ) return;
		const notice = document.createElement( 'p' );
		notice.id = 'ehrman-publisher-needs-text'; notice.tabIndex = -1; notice.setAttribute( 'role', 'alert' );
		notice.textContent = window.wp.i18n.__( 'Automatic metadata requires article text or a transcript. Add text or choose Manual to publish without metadata.', 'ehrman-blog-discovery' );
		document.getElementById( 'ehrman-post-metadata-mode' )?.append( notice );
		notify();
		form.addEventListener( 'input', notify );
		form.addEventListener( 'change', notify );
		function blockPublication( event ) {
			const mode = document.querySelector( '[name="ehrman_metadata_mode"]:checked' );
			if ( mode?.value !== 'automatic' || mode.matches( ':disabled' ) || ! needsText() ) return false;
			event.preventDefault(); event.stopImmediatePropagation(); notify(); notice.focus(); return true;
		}
		// Stop before WordPress's Publish click handler changes autosave/submission state.
		form.addEventListener( 'click', event => {
			if ( event.target.closest( '#publish' ) ) blockPublication( event );
		}, true );
		form.addEventListener( 'submit', event => {
			if ( event.submitter?.id === 'publish' && blockPublication( event ) ) return;
			if ( metadata.busy || ( metadata.dirty && ! window.confirm( window.wp.i18n.__( 'Discard unsaved metadata edits and save the post?', 'ehrman-blog-discovery' ) ) ) ) {
				event.preventDefault(); event.stopImmediatePropagation(); return;
			}
			saving = true;
		}, true );
		window.addEventListener( 'beforeunload', event => {
			if ( ! saving && baseline && value( '#ehrman-transcript' ) !== baseline[ 3 ] ) {
				event.preventDefault(); event.returnValue = '';
			}
		} );
		window.setInterval( notify, 500 );
	}
	window.EhrmanPostPublisher = {
		subscribe: listener => { listeners.add( listener ); return () => listeners.delete( listener ); },
		read: () => {
			const config = window.EhrmanPostIngestion;
			return { postId: config.form.postId, postStatus: config.form.postStatus, needsText: needsText(),
				meta: { [ config.modeMeta ]: value( '[name="ehrman_metadata_mode"]:checked' ) || config.defaultMode },
				isDirty: !! baseline && JSON.stringify( baseline ) !== JSON.stringify( source() ), isSaving: false };
		},
		metadataState: state => { metadata = state; },
	};
	if ( document.readyState === 'loading' ) document.addEventListener( 'DOMContentLoaded', start );
	else start();
}( window, document ) );
