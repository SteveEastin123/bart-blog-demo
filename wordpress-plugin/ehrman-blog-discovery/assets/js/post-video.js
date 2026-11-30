( function ( window, document, wp ) {
	'use strict';
	const __ = text => wp.i18n.__( text, 'ehrman-blog-discovery' );
	const config = window.EhrmanPostVideo;
	const validate = video => wp.ajax.post( 'ehrman_post_video', { _ajax_nonce: config.nonce, post_id: config.postId, video } );
	const shortcode = src => wp.shortcode.string( { tag: 'ehrman_video', type: 'single', attrs: { src } } );
	function element( tag, text, parent ) {
		const node = document.createElement( tag );
		if ( text ) node.textContent = text;
		if ( parent ) parent.append( node );
		return node;
	}
	function button( text, parent, action ) {
		const node = element( 'button', text, parent );
		node.type = 'button'; node.className = 'button'; node.addEventListener( 'click', action );
		return node;
	}
	function open( source, apply ) {
		const previousFocus = source ? document.activeElement : document.getElementById( 'ehrman-add-video' );
		const dialog = element( 'dialog', '', document.body );
		dialog.className = 'ehrman-video-dialog';
		dialog.setAttribute( 'aria-labelledby', 'ehrman-video-title' );
		element( 'h2', source ? __( 'Replace Video' ) : __( 'Add Video' ), dialog ).id = 'ehrman-video-title';
		const label = element( 'label', __( 'Video link or embed code' ), dialog );
		label.htmlFor = 'ehrman-video-input';
		const input = element( 'textarea', '', dialog );
		input.id = 'ehrman-video-input'; input.rows = 3; input.value = source; input.maxLength = 8192;
		const status = element( 'p', '', dialog ); status.setAttribute( 'role', 'status' );
		const preview = element( 'div', '', dialog );
		const actions = element( 'div', '', dialog ); actions.className = 'ehrman-video-actions';
		let selected = null;
		let version = 0;
		const check = button( __( 'Preview Video' ), actions, async () => {
			const current = ++version;
			check.disabled = true; insert.disabled = true; status.textContent = __( 'Preparing preview...' );
			try {
				const result = await validate( input.value );
				if ( current !== version || ! dialog.open ) return;
				selected = result; preview.innerHTML = result.html;
				status.textContent = ''; insert.disabled = false; insert.focus();
			} catch ( error ) {
				if ( current !== version || ! dialog.open ) return;
				preview.replaceChildren(); selected = null;
				status.textContent = error?.responseJSON?.data?.message || error?.message || __( 'Unable to prepare the video. Please try again.' );
				input.focus();
			} finally { if ( dialog.open ) check.disabled = false; }
		} );
		const insert = button( source ? __( 'Replace Video' ) : __( 'Insert Video' ), actions, () => {
			if ( ! selected ) return;
			apply( shortcode( selected.src ) ); dialog.close();
		} );
		insert.classList.add( 'button-primary' ); insert.disabled = true;
		button( __( 'Cancel' ), actions, () => dialog.close() );
		input.addEventListener( 'input', () => { version++; selected = null; insert.disabled = true; preview.replaceChildren(); status.textContent = ''; } );
		// Keep the editor's global Escape shortcut from consuming dialog cancellation.
		dialog.addEventListener( 'keydown', event => {
			if ( event.key === 'Escape' ) { event.preventDefault(); event.stopPropagation(); dialog.close(); }
		} );
		// TinyMCE can restore focus after asynchronous view rendering or a resize.
		const editor = window.tinymce?.get( 'content' );
		const keepFocus = () => {
			if ( dialog.open && ! dialog.contains( document.activeElement ) ) ( selected ? insert : input ).focus();
		};
		const editorFocus = () => window.queueMicrotask( keepFocus );
		document.addEventListener( 'focusin', keepFocus, true );
		editor?.on( 'focus', editorFocus );
		dialog.addEventListener( 'close', () => {
			version++; document.removeEventListener( 'focusin', keepFocus, true ); editor?.off( 'focus', editorFocus );
			dialog.remove(); previousFocus?.focus();
		} );
		dialog.showModal(); input.focus();
	}
	// WordPress supplies selection, editing, removal, undo and shortcode serialization.
	wp.mce.views.register( 'ehrman_video', {
		initialize: function () {
			validate( this.shortcode.attrs.named.src || '' ).done( result => this.render( result.html ) )
				.fail( () => this.setError( __( 'Video preview unavailable.' ) ) );
		},
		edit: function ( text, update ) {
			open( wp.shortcode.next( 'ehrman_video', text )?.shortcode.attrs.named.src || '', update );
		},
	} );
	function start() {
		const tools = document.getElementById( 'wp-content-editor-tools' );
		if ( ! tools ) return;
		const add = button( __( 'Add Video' ), null, () => {
			const editor = window.tinymce?.get( 'content' );
			const visual = editor && ! editor.isHidden();
			const bookmark = visual ? editor.selection.getBookmark( 2, true ) : null;
			const textarea = document.getElementById( 'content' );
			const startPosition = textarea.selectionStart; const endPosition = textarea.selectionEnd;
			open( '', text => {
				if ( visual ) {
					editor.focus(); editor.selection.moveToBookmark( bookmark );
					editor.undoManager.transact( () => editor.insertContent( text ) ); editor.fire( 'change' ); editor.save();
				} else {
					textarea.setRangeText( '\n\n' + text + '\n\n', startPosition, endPosition, 'end' );
					textarea.dispatchEvent( new Event( 'input', { bubbles: true } ) );
				}
			} );
		} );
		add.id = 'ehrman-add-video';
		tools.querySelector( '.ehrman-post-heading' )?.after( add );
	}
	if ( document.readyState === 'loading' ) document.addEventListener( 'DOMContentLoaded', start );
	else start();
}( window, document, window.wp ) );
