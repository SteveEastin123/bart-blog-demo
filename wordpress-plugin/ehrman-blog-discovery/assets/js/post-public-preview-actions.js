( function( window, document, wp ) {
	'use strict';
	const __ = ( text ) => wp.i18n.__( text, 'ehrman-blog-discovery' );

	function start() {
		const panel = document.getElementById( 'ehrman-post-public-preview' );
		if ( ! panel ) {
			return;
		}
		const form = panel.closest( 'form' );
		const fieldset = panel.querySelector( 'fieldset' );
		const words = panel.querySelector( '#ehrman-preview-words' );
		const paragraph = panel.querySelector( '[name="ehrman_preview_paragraph"]' );
		const buttons = Array.from( panel.querySelectorAll( '[name="ehrman_preview_action"]' ) );
		const status = panel.querySelector( '[data-preview-status]' );
		const unavailable = panel.querySelector( '[data-preview-availability]' );
		const textarea = document.getElementById( 'content' );
		const editor = () => window.tinymce?.get( 'content' );
		const content = () => editor() && ! editor().isHidden() ? editor().getContent() : textarea.value;
		let busy = false;

		function message( text ) {
			status.textContent = text;
			status.hidden = ! text;
		}

		function refresh() {
			const html = content();
			const managed = html.includes( '<!-- ehrman-public-preview -->' ) || html.includes( '<!-- /ehrman-public-preview -->' );
			const legacy = ! managed && /\[\/?(?:mepr[-_](?:show|hide|active)|standardcta)\b/i.test( html );
			fieldset.disabled = legacy;
			panel.querySelector( '[data-preview-legacy]' ).hidden = ! legacy;
			unavailable.hidden = ! managed || ! unavailable.textContent.trim();
			buttons.forEach( ( button ) => {
				button.hidden = button.value === 'insert' ? managed : ! managed;
				button.disabled = busy;
			} );
		}

		panel.addEventListener( 'click', async ( event ) => {
			const button = event.target.closest( '[name="ehrman_preview_action"]' );
			if ( ! button || ! panel.contains( button ) ) {
				return;
			}
			event.preventDefault();
			if ( busy ) {
				return;
			}
			if ( button.value !== 'remove' && ( ! words.value || ! words.checkValidity() ) ) {
				message( __( 'Enter a public-preview word count between 1 and 5,000.' ) );
				words.focus();
				return;
			}
			const original = content();
			const count = words.value;
			const finish = paragraph.checked;
			busy = true;
			refresh();
			message( __( 'Updating preview codes...' ) );
			try {
				const result = await wp.ajax.post( 'ehrman_public_preview', {
					_ajax_nonce: form.querySelector( '[name="ehrman_publisher_nonce"]' ).value,
					post_id: document.getElementById( 'post_ID' ).value,
					preview_action: button.value, content: original,
					ehrman_preview_words: count, ehrman_preview_paragraph: finish ? '1' : '0',
				} );
				if ( original !== content() || count !== words.value || finish !== paragraph.checked ) {
					message( __( 'The article or preview settings changed. Try again using the current content.' ) );
					return;
				}
				if ( button.value !== 'remove' ) {
					unavailable.querySelector( 'p' ).textContent = result.availability;
				}
				if ( editor() && ! editor().isHidden() ) {
					editor().undoManager.transact( () => editor().setContent( result.content ) );
					editor().save();
					editor().fire( 'change' );
				} else {
					textarea.value = result.content;
					textarea.dispatchEvent( new window.Event( 'input', { bubbles: true } ) );
				}
				panel.querySelector( '[data-preview-saved-error]' )?.remove();
				message( __( 'Preview codes changed. Save the post to keep these changes.' ) );
			} catch ( error ) {
				message( error?.message || error?.responseJSON?.data?.message || __( 'Unable to change preview codes. Please try again.' ) );
			} finally {
				busy = false;
				refresh();
			}
		} );
		// Do not submit an older editor snapshot while a button action is in flight.
		const blockSave = ( event ) => {
			if ( ! busy ) {
				return;
			}
			event.preventDefault();
			event.stopImmediatePropagation();
			message( __( 'Wait for the preview-code change to finish before saving.' ) );
		};
		form.addEventListener( 'submit', blockSave, true );
		form.addEventListener( 'click', ( event ) => {
			if ( event.target.closest( '#save-post, #publish, #post-preview' ) ) {
				blockSave( event );
			}
		}, true );
		textarea.addEventListener( 'input', refresh );

		function attach( instance ) {
			if ( instance.id === 'content' ) {
				instance.on( 'init SetContent change undo redo input', refresh );
			}
		}

		if ( editor() ) {
			attach( editor() );
		}
		window.tinymce?.on( 'AddEditor', ( event ) => attach( event.editor ) );
		refresh();
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', start );
	} else {
		start();
	}
}( window, document, window.wp ) );
