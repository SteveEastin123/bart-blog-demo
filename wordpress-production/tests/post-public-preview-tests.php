<?php
/** Preview placement, native persistence and metadata completeness; no paid API calls. */

use EhrmanBlogDiscovery\Post_Public_Preview as Preview;
use EhrmanBlogDiscovery\Post_Public_Preview_Content as Content;
use EhrmanBlogDiscovery\Post_Public_Preview_Settings as Defaults;
use EhrmanBlogDiscovery\Post_Ingestion_Post_Source as Source;
use EhrmanBlogDiscovery\Post_Ingestion_Automation as Automation;

// Only inserting a new cutoff uses the current site settings.
( static function () use ( $assert, $assert_same ): void {
	$old_user = get_current_user_id();
	$old_codes = get_option( Defaults::SHORTCODES, false );
	$preferences = Defaults::defaults();
	$save = static function ( array $values ): int {
		$request = new WP_REST_Request( 'POST', '/wp/v2/settings' );
		$request->set_param( Defaults::SHORTCODES, $values );
		return rest_do_request( $request )->get_status();
	};
	$legacy = array( 'format' => 'legacy', 'rule' => 913 );
	$source = '<p>One two three four five six.</p>';
	$filter = static fn(): int => 731;
	try {
		$admins = get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ) );
		wp_set_current_user( (int) $admins[0] );
		delete_option( Defaults::SHORTCODES );
		$current = Preview::transform( $source, 'insert', 2, false );
		$assert( is_string( $current ) && str_contains( $current, '[standardcta][mepr-show rules="674"]' ), 'Fresh install did not use the current shortcode and rule 674.' );
		$assert_same( 200, $save( $legacy ), 'An administrator could not select the legacy shortcode.' );
		$assert_same( $preferences, Defaults::defaults(), 'Shortcode settings changed the preview length.' );
		$old = Preview::transform( $source, 'insert', 2, false );
		$assert( is_string( $old ) && str_contains( $old, '[standardcta][mepr-show if="rule: 913"]' ), 'Missing legacy rule.' );
		$assert_same( 913, Content::rule_id( $old ), 'Legacy rule could not be read.' );
		$assert_same( Source::article_text( $source ), Source::article_text( $old ), 'Legacy codes changed metadata input.' );
		$moved = Preview::transform( $current, 'update', 3, false );
		$assert( is_string( $moved ) && str_contains( $moved, 'three' . Content::START . '[standardcta][mepr-show rules="674"]' ), 'Moving a current cutoff changed its format or rule.' );
		$assert( is_wp_error( Preview::transform( str_replace( 'rule: 913', 'rule: xyz', $old ), 'update', 1, false ) ), 'A malformed legacy rule was replaced.' );
		foreach ( array(
			array( 'format' => 'other', 'rule' => 1 ),
			array( 'format' => 'legacy' ),
			array( 'rule' => 674 ),
			array( 'format' => 'current', 'rule' => 0 ),
			array( 'format' => 'current', 'rule' => 1.5 ),
			array( 'format' => 'current', 'rule' => Defaults::MAX_RULE + 1 ),
			$legacy + array( 'code' => '[anything]' ),
		) as $invalid ) {
			$assert_same( 400, $save( $invalid ), 'Invalid shortcode settings accepted: ' . wp_json_encode( $invalid ) );
		}
		wp_set_current_user( 0 );
		$assert( $save( Defaults::SHORTCODE_DEFAULTS ) >= 400, 'Anonymous shortcode update accepted.' );
		$assert_same( $legacy, Defaults::shortcodes(), 'Rejected save changed site defaults.' );
		wp_set_current_user( (int) $admins[0] );
		$assert_same( 200, $save( array( 'format' => 'current', 'rule' => 765 ) ), 'Unable to switch to current format.' );
		add_filter( 'ehrman_discovery_public_preview_rule_id', $filter );
		$assert_same( 731, Content::rule_id( Preview::transform( $source, 'insert', 1, false ) ), 'Existing site override did not take precedence.' );
		$moved = Preview::transform( $old, 'update', 4, false );
		$assert( is_string( $moved ) && str_contains( $moved, 'four' . Content::START . '[standardcta][mepr-show if="rule: 913"]' ), 'Moving a legacy cutoff changed its format or rule.' );
		$assert_same( $source, trim( Preview::transform( $moved, 'remove', 0, false ) ), 'Removing a legacy cutoff did not restore the article.' );
		echo "Public preview shortcodes: defaults, formats, rule overrides, existing cutoffs, validation and permissions: OK\n";
	} finally {
		remove_filter( 'ehrman_discovery_public_preview_rule_id', $filter );
		false === $old_codes ? delete_option( Defaults::SHORTCODES ) : update_option( Defaults::SHORTCODES, $old_codes );
		wp_set_current_user( $old_user );
	}
} )();

( static function () use ( $assert, $assert_same ): void {
	$old_user = get_current_user_id(); $old_post = $_POST;
	$old_defaults = get_option( Defaults::OPTION, false );
	$shortcodes = $GLOBALS['shortcode_tags']; $ids = array();
	$rule_filter = null;
	$admins = get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ) );
	$plain = static fn( string $html ): string => trim( (string) preg_replace( '/\s+/u', ' ', Source::article_text( $html ) ) );
	$apply = static function ( string $html, int $words, bool $paragraph ) use ( $assert ): string {
		$result = Content::apply( $html, $words, $paragraph, 674 );
		$assert( ! is_wp_error( $result ), is_wp_error( $result ) ? $result->get_error_message() : '' );
		return $result;
	};
	$prefix = static fn( string $html ): string => explode( Content::START, $html )[0];
	$source = '<p>One two <strong>three four five</strong> six.</p><p>Seven eight nine ten.</p>';
	remove_action( 'wp_after_insert_post', array( Automation::class, 'after_save' ), 20 );
	try {
		wp_set_current_user( (int) $admins[0] );
		$assert_same( 10, has_action( 'wp_ajax_ehrman_public_preview', array( Preview::class, 'editor_action' ) ), 'Editor action endpoint is missing.' );
		$assert_same( false, has_action( 'wp_ajax_nopriv_ehrman_public_preview' ), 'Preview actions must not be public.' );
		$exact = $apply( $source, 4, false );
		$assert_same( 'One two three four', $plain( $prefix( $exact ) ), 'Exact cutoff included extra words.' );
		$assert_same( $plain( $source ), $plain( $exact ), 'Metadata input lost protected text.' );
		$assert_same( 2, substr_count( $exact, '<p>' ), 'Exact cutoff split an existing paragraph.' );
		$assert( (bool) preg_match( '~ten\.<!-- ehrman-preview-closing-line --><br\s*/?>\n\[/mepr-show\]~', $exact ), 'Closing shortcode did not start its own line.' );
		$old_inline = str_replace( "<!-- ehrman-preview-closing-line --><br>\n", '', $exact );
		$assert_same( trim( wpautop( $source ) ), trim( Content::unwrap( $old_inline ) ), 'Old inline closing code can no longer be removed.' );
		$assert_same( 1, substr_count( $exact, '<strong>' ), 'Exact cutoff split inline formatting.' );
		$assert( str_contains( $exact, 'four' . Content::START . '[standardcta][mepr-show rules="674"] five' ), 'Opening codes are not together at the exact boundary.' );
		$paragraph = $apply( '<div>' . $source . '</div>', 4, true );
		$assert_same( 'One two three four five six.', $plain( $prefix( $paragraph ) ), 'Cutoff did not finish the containing paragraph.' );
		$assert_same( 'hello world', $plain( $prefix( $apply( '<p>he<strong>ll</strong>o world again later.</p>', 2, false ) ) ), 'Inline markup changed the word count.' );
		$assert_same( 'Café & Paul\'s', $plain( $prefix( $apply( '<p>Café &amp; Paul\'s first-century world.</p>', 2, false ) ) ), 'Unicode, entities or apostrophes were counted incorrectly.' );
		$assert_same( 'One two three.', $plain( $prefix( $apply( "One two three.\n\nFour five six.", 2, true ) ) ), 'Plain-text paragraphs were not recognized.' );
		$assert_same( 1, substr_count( $apply( $exact, 3, false ), '[standardcta]' ), 'Reapplying duplicated the protection codes.' );
		$unwrapped = Content::unwrap( $exact );
		$assert( ! is_wp_error( $unwrapped ) && ! Content::has_access( $unwrapped ), 'Owned wrapper removal failed.' );
		$assert_same( $plain( $source ), $plain( $unwrapped ), 'Removing protection lost article text.' );
		$assert_same( trim( wpautop( $source ) ), trim( $unwrapped ), 'Removing the inline wrapper changed article formatting.' );
		$notes = '<p>' . str_repeat( 'Introduction ', 110 ) . '</p><p>' . str_repeat( 'Discussion ', 155 ) . '[Editor&#8217;s note: a <a href="https://example.test/">course</a>] [Explanation: more details] ' . str_repeat( 'discussion ', 60 ) . '</p><p>Private ending.</p>';
		$removed = Content::unwrap( $apply( $notes, 100, true ) );
		$longer = $apply( $removed, 300, true );
		$assert( str_contains( $prefix( $longer ), 'course</a>]' ) && ! str_contains( $prefix( $longer ), 'Private ending' ), 'Reinserting at 300 words mistook editorial prose for a shortcode or exposed the ending.' );
		foreach ( array( 'image' => '<img src="photo.jpg">', 'inactive shortcode' => '[oldmedia src="movie"]' ) as $kind => $item ) {
			$with_media = str_replace( '[Explanation:', $item . ' [Explanation:', $notes );
			$assert_same( 'preview_media', Content::apply( Content::unwrap( $apply( $with_media, 100, true ) ), 300, true, 674 )->get_error_code(), 'The longer cutoff must still refuse a real ' . $kind . '.' );
		}
		foreach ( array( '<p>Only two.</p>', '<p>One two three four five.</p>', '<p><img src="x.jpg">One two three four five.</p>', '[video src="x.mp4"]<p>One two three four five.</p>', '[mepr-show rules="999"]Hidden[/mepr-show]' ) as $invalid ) {
			$assert( is_wp_error( Content::apply( $invalid, 3, true, 674 ) ), 'Unsafe or empty preview was accepted: ' . $invalid );
		}
		$video = $apply( '<p>One two three.</p>[video src="https://example.test/movie.mp4"]', 3, true );
		$assert( str_contains( $video, '[video src="https://example.test/movie.mp4"]' ) && ! str_contains( $prefix( $video ), '[video' ), 'Video was lost or exposed.' );
		$assert( is_wp_error( Content::unwrap( str_replace( '[/mepr-show]', '', $exact ) ) ), 'Broken wrapper was silently removed.' );
		$assert( is_wp_error( Content::apply( '</div><p>One two three four five six.</p>', 3, false, 674 ) ), 'Malformed HTML could lose content outside the parsed fragment.' );
		add_shortcode( 'mepr-show', static fn(): string => '' );
		add_shortcode( 'standardcta', static fn(): string => 'Join now' );
		$assert_same( $plain( $source ), $plain( $exact ), 'Registered access shortcodes caused protected text to disappear from metadata.' );
		$assert_same( 'Public Secret ending', $plain( 'Public [standardcta][mepr-show if="rule: 674"]Secret ending[/mepr-show]' ), 'Legacy access syntax lost protected text.' );
		// Exercise the normal WordPress formatting/shortcode order with deterministic access stubs.
		$render = static fn( string $html ): string => trim( Content::rendered_content( do_shortcode( shortcode_unautop( wpautop( $html ) ) ) ) );
		$assert_same( 12, has_filter( 'the_content', array( Content::class, 'rendered_content' ) ), 'Preview formatting must run after WordPress shortcodes.' );
		add_shortcode( 'standardcta', static fn(): string => '' );
		add_shortcode( 'mepr-show', static fn( $attributes, $html ): string => $html );
		foreach ( array(
			$source,
			'<blockquote>' . $source . '</blockquote><p>Final paragraph.</p>',
			'<p>One two three four five.</p><ul><li>Six seven.</li><li>Eight nine.</li></ul>',
			'<p>One two three four five.</p><figure><img src="example.jpg" alt="Protected image"></figure>',
			'<p>One two three four five.</p><div><p>Last paragraph.</p></div>',
			'<p>One two three four five.</p><table><tbody><tr><td>Protected table.</td></tr></tbody></table>',
			'<p>One two three four five.</p><p>Last <a href="https://example.test/">linked words</a>.</p>',
		) as $article ) {
			foreach ( array( false, true ) as $finish ) {
				$wrapped = $apply( $article, 3, $finish );
				// Normalize equivalent HTML void-tag syntax, such as <img> versus <img/>.
				$assert_same( force_balance_tags( $render( $article ) ), $render( $wrapped ), 'Authorized rendering changed paragraph flow or spacing.' );
				$assert( ! str_contains( $wrapped, 'ehrman-access-code' ) && ! str_contains( $wrapped, 'color:' ), 'Editor highlighting leaked into saved content.' );
			}
		}
		$legacy = '<p>One two.</p>' . "\n\n" . Content::START . "\n[standardcta]\n[mepr-show rules=\"674\"]\n<p>Three four.</p>\n[/mepr-show]\n" . Content::END;
		$assert_same( '<p>One two.</p><p>Three four.</p>', preg_replace( '~>\s+<~', '><', $render( $legacy ) ), 'Legacy wrapper introduced empty paragraphs or line breaks.' );
		$assert( ! is_wp_error( Content::unwrap( $legacy ) ), 'Existing wrapper format can no longer be removed.' );
		add_shortcode( 'mepr-show', static fn(): string => '' );
		foreach ( array( $source, '<blockquote>' . $source . '</blockquote><p>Final secret.</p>' ) as $article ) {
			$rendered = $render( $apply( $article, 4, false ) );
			$assert_same( 'One two three four', $plain( $rendered ), 'Unauthorized reader saw protected text.' );
			$assert( ! str_contains( $rendered, '<br' ) && ! preg_match( '~<p>\s*</p>~', $rendered ), 'Denied inline content left empty spacing.' );
			$assert_same( $rendered, force_balance_tags( $rendered ), 'Denied inline content left unbalanced tags.' );
		}
		// Exercise both stored syntaxes through the WordPress parser, not just string matching.
		$article = '<p>One two <strong>three four five</strong> six.</p><p>Seven eight nine ten.</p>';
		$suffix = '<p>Later addition.</p>';
		foreach ( array( 'current' => array( 'rules' => '913' ), 'legacy' => array( 'if' => 'rule: 913' ) ) as $format => $expected ) {
			$authorized = false;
			$seen = array();
			add_shortcode( 'mepr-show', static function ( $attributes, $body ) use ( &$authorized, &$seen ): string {
				$seen[] = $attributes;
				return $authorized ? $body : '';
			} );
			$protected = Content::apply( $article, 4, false, 913, $format );
			$assert_same( 'One two three four', $plain( $render( $protected ) ), 'Guest preview exposed protected text: ' . $format );
			$assert_same( array( $expected ), $seen, 'WordPress did not receive the selected rule and syntax.' );
			$authorized = true;
			$assert_same( $plain( $article ), $plain( $render( $protected ) ), 'Member lost protected text.' );

			// Text outside the closing shortcode is public until the editor updates the cutoff.
			$authorized = false;
			$edited = $protected . $suffix;
			$assert( str_contains( $render( $edited ), 'Later addition.' ), 'Expected the appended paragraph outside the old closing code.' );
			$updated = Preview::transform( $edited, 'update', 3, false );
			$assert( is_string( $updated ), 'Cannot update a preview after appending text.' );
			$seen = array();
			$assert_same( 'One two three', $plain( $render( $updated ) ), 'Updating the cutoff left the appended paragraph public.' );
			$assert_same( array( $expected ), $seen, 'Updating the cutoff changed or duplicated the rule.' );
			$authorized = true;
			$assert_same( $plain( $article . $suffix ), $plain( $render( $updated ) ), 'Member lost text after a cutoff update.' );
			$assert_same( $plain( $article . $suffix ), $plain( Content::unwrap( $updated ) ), 'Removing the cutoff lost appended text.' );
		}
		$assert_same( '<p>Unrelated content.</p>', Content::rendered_content( '<p>Unrelated content.</p>' ), 'Unrelated articles were reformatted.' );
		remove_shortcode( 'mepr-show' ); remove_shortcode( 'standardcta' );
		$assert_same( $exact, Content::rendered_content( $exact ), 'Unavailable shortcodes were removed or access checks bypassed.' );

		update_option( Defaults::OPTION, array( 'words' => 4, 'paragraph' => true ) );
		$_POST = array();
		$id = wp_insert_post( array( 'post_type' => 'post', 'post_status' => 'auto-draft', 'post_title' => 'Preview regression', 'post_content' => $source ) ); $ids[] = $id;
		update_post_meta( $id, '_ehrman_form_editor', '1' );
		Preview::initialize( get_post( $id ) );
		update_option( Defaults::OPTION, array( 'words' => 8, 'paragraph' => false ) );
		$_POST = array( 'ehrman_publisher_nonce' => wp_create_nonce( 'ehrman-publisher-' . $id ), 'ehrman_preview_mode' => 'inherit', 'ehrman_metadata_mode' => 'manual' );
		wp_update_post( array( 'ID' => $id, 'post_status' => 'draft', 'post_content' => $source ) );
		$assert_same( $source, get_post( $id )->post_content, 'Saving an older open form inserted preview codes automatically.' );
		$assert_same( 4, Preview::choice( get_post( $id ) )['words'], 'New site defaults changed an existing post choice.' );
		unset( $_POST['ehrman_preview_mode'] );
		$_POST['ehrman_preview_words'] = '3'; $_POST['ehrman_preview_paragraph'] = '1';
		foreach ( array( 'future', 'publish', 'draft' ) as $status ) {
			wp_update_post( array( 'ID' => $id, 'post_status' => $status, 'post_content' => $source ) );
			$assert_same( $source, get_post( $id )->post_content, 'Saving, scheduling or publishing inserted protection without a button.' );
		}
		$_POST['ehrman_preview_action'] = 'insert';
		wp_update_post( array( 'ID' => $id, 'post_content' => $source ) );
		unset( $_POST['ehrman_preview_action'] );
		$saved = get_post( $id )->post_content;
		$assert_same( 'One two three four five six.', $plain( $prefix( $saved ) ), 'Saved snapshot cutoff changed.' );
		$edited = str_replace( 'One two', 'Extra introduction. One two', $saved );
		$_POST['ehrman_preview_words'] = '2'; unset( $_POST['ehrman_preview_paragraph'] );
		wp_update_post( array( 'ID' => $id, 'post_content' => $edited ) );
		$assert_same( $edited, get_post( $id )->post_content, 'Changing controls and saving repositioned an existing cutoff.' );
		$stored_choice = get_post_meta( $id, Preview::META, true );
		delete_post_meta( $id, Preview::META );
		wp_update_post( array( 'ID' => $id, 'post_content' => $edited ) );
		$assert_same( $edited, get_post( $id )->post_content, 'Missing preferences removed existing protection.' );
		update_post_meta( $id, Preview::META, $stored_choice );
		$_POST['ehrman_preview_action'] = 'update';
		wp_update_post( array( 'ID' => $id, 'post_content' => $edited ) );
		$assert_same( 1, substr_count( get_post( $id )->post_content, '[standardcta]' ), 'Explicit update duplicated wrappers.' );
		$assert_same( 'Extra introduction', $plain( $prefix( get_post( $id )->post_content ) ), 'Update did not apply the new cutoff.' );
		unset( $_POST['ehrman_preview_action'] );
		$wrapped = get_post( $id )->post_content;
		$broken = str_replace( '[/mepr-show]', '', $wrapped );
		wp_update_post( array( 'ID' => $id, 'post_status' => 'publish', 'post_content' => $broken ) );
		$assert_same( 'draft', get_post_status( $id ), 'Damaged preview codes allowed publication.' );
		$assert( '' !== get_post_meta( $id, Preview::ERROR_META, true ), 'Missing cutoff error for damaged codes.' );
		wp_update_post( array( 'ID' => $id, 'post_status' => 'draft', 'post_content' => $wrapped ) );
		update_post_meta( $id, Preview::ERROR_META, 'MemberPress preview protection is not configured on this site. The post can be saved as a draft, but not published with a protected preview.' );
		ob_start();
		Preview::field( get_post( $id ) );
		$panel = ob_get_clean();
		$assert_same( 1, substr_count( $panel, 'data-preview-availability' ), 'Expected one MemberPress warning.' );
		$assert( str_contains( $panel, 'everyone may be able to read the full article' ) && ! str_contains( $panel, 'data-preview-saved-error' ), 'An older draft should show the current warning instead of a publishing block.' );
		$scheduled_gmt = gmdate( 'Y-m-d H:i:s', time() + DAY_IN_SECONDS );
		wp_update_post( array(
			'ID'            => $id,
			'post_status'   => 'future',
			'edit_date'     => true,
			'post_date'     => get_date_from_gmt( $scheduled_gmt ),
			'post_date_gmt' => $scheduled_gmt,
		) );
		$assert_same( 'future', get_post_status( $id ), 'Missing MemberPress blocked scheduling.' );
		$assert_same( $wrapped, get_post( $id )->post_content, 'Scheduling changed the cutoff.' );
		$assert_same( '', get_post_meta( $id, Preview::ERROR_META, true ), 'Availability warning persisted as a save error.' );
		wp_update_post( array( 'ID' => $id, 'post_status' => 'publish', 'post_date' => current_time( 'mysql' ), 'post_date_gmt' => current_time( 'mysql', true ) ) );
		$assert_same( 'publish', get_post_status( $id ), 'Missing MemberPress blocked publication.' );
		$assert_same( $wrapped, get_post( $id )->post_content, 'Publishing changed the cutoff.' );
		wp_update_post( array( 'ID' => $id, 'post_title' => 'Updated preview fixture' ) );
		$assert_same( 'Updated preview fixture', get_post( $id )->post_title, 'Missing MemberPress blocked updating a published post.' );
		$assert_same( 'publish', get_post_status( $id ), 'Updating a post with a cutoff changed its published status.' );
		$_POST['ehrman_preview_action'] = 'remove';
		$_POST['ehrman_preview_words'] = '0';
		wp_update_post( array( 'ID' => $id, 'post_status' => 'draft' ) );
		$assert( ! Content::has_access( get_post( $id )->post_content ), 'Invalid word count blocked removal of owned protection.' );
		$assert_same( '', get_post_meta( $id, Preview::ERROR_META, true ), 'Successful save retained an old error.' );
		$assert_same( $plain( $edited ), $plain( get_post( $id )->post_content ), 'Removing codes lost article text.' );
		$_POST['ehrman_preview_action'] = 'insert'; $_POST['ehrman_preview_words'] = '2';
		wp_update_post( array( 'ID' => $id, 'post_content' => $source ) );
		$assert_same( 'One two', $plain( $prefix( get_post( $id )->post_content ) ), 'Custom exact cutoff failed.' );
		$_POST['ehrman_publisher_nonce'] = 'invalid';
		wp_update_post( array( 'ID' => $id, 'post_content' => $source ) );
		$assert_same( $source, get_post( $id )->post_content, 'Invalid nonce changed content.' );
		$_POST = array();
		$rule = wp_insert_post( array( 'post_type' => 'memberpressrule', 'post_status' => 'publish', 'post_title' => 'Temporary preview rule' ) ); $ids[] = $rule;
		$rule_filter = static fn(): int => $rule; add_filter( 'ehrman_discovery_public_preview_rule_id', $rule_filter );
		add_shortcode( 'mepr-show', static fn(): string => '' ); add_shortcode( 'standardcta', static fn(): string => '' );
		$assert_same( true, Preview::available(), 'Valid rule and access shortcodes were not accepted.' );
		$_POST = array( 'ehrman_publisher_nonce' => wp_create_nonce( 'ehrman-publisher-' . $id ), 'ehrman_preview_action' => 'insert', 'ehrman_preview_words' => '2', 'ehrman_metadata_mode' => 'manual' );
		wp_update_post( array( 'ID' => $id, 'post_content' => $source, 'post_status' => 'publish' ) );
		$assert_same( 'publish', get_post_status( $id ), 'Configured protected publication failed.' );
		$assert( str_contains( get_post( $id )->post_content, 'rules="' . $rule . '"' ), 'Wrong rule ID was inserted.' );
		$updated = Preview::transform( get_post( $id )->post_content, 'update', 3, false );
		$assert( ! is_wp_error( $updated ) && str_contains( $updated, 'rules="' . $rule . '"' ), 'Updating codes replaced the existing access rule.' );
		foreach ( array( 'insert', 'update', 'remove' ) as $action ) {
			$assert( is_wp_error( Preview::transform( '[standardcta][mepr-show if="rule: 674"]Manual protection[/mepr-show]', $action, 2, false ) ), 'An action changed manual protection.' );
		}
		$assert( is_wp_error( Preview::transform( $exact, 'insert', 2, false ) ), 'A repeated insert duplicated existing protection.' );
		$assert( is_wp_error( Preview::transform( $source, 'remove', 2, false ) ), 'Remove accepted an unprotected article.' );
		$assert( is_wp_error( Preview::transform( str_replace( '[/mepr-show]', '', $exact ), 'remove', 2, false ) ), 'Remove accepted damaged protection.' );
		$_POST = array();
		$request = new WP_REST_Request( 'POST', '/wp/v2/settings' );
		$request->set_param( Defaults::OPTION, array( 'words' => 0, 'paragraph' => true ) );
		$assert_same( 400, rest_do_request( $request )->get_status(), 'REST accepted a zero-word default.' );
		wp_set_current_user( 0 );
		$request->set_param( Defaults::OPTION, array( 'words' => 100, 'paragraph' => true ) );
		$assert( rest_do_request( $request )->get_status() >= 400, 'Anonymous users can change preview defaults.' );
		echo "Public previews: explicit insert/update/remove, boundaries, formatting, media, defaults, nonblocking MemberPress warning, damaged cutoff checks and full metadata input: OK\n";
	} finally {
		$_POST = array(); wp_set_current_user( (int) $admins[0] );
		foreach ( $ids as $id ) wp_delete_post( $id, true );
		if ( $rule_filter ) remove_filter( 'ehrman_discovery_public_preview_rule_id', $rule_filter );
		$GLOBALS['shortcode_tags'] = $shortcodes;
		false === $old_defaults ? delete_option( Defaults::OPTION ) : update_option( Defaults::OPTION, $old_defaults );
		add_action( 'wp_after_insert_post', array( Automation::class, 'after_save' ), 20, 4 );
		$_POST = $old_post; wp_set_current_user( $old_user );
	}
} )();

// Editor actions authorize the current post, transform only submitted text and never save it.
( static function () use ( $assert, $assert_same ): void {
	$old_user = get_current_user_id(); $old_post = $_POST; $old_request = $_REQUEST;
	$ids = array(); $editor_id = 0;
	$die = static fn() => static function ( $message = '' ): void { echo $message; throw new RuntimeException( 'preview-editor-response' ); };
	$call = static function ( int $id, array $values = array(), bool $nonce = true ) {
		$_POST = array_merge( array( 'post_id' => $id, 'preview_action' => 'insert', 'content' => '<p>One two three four five.</p><p>Last paragraph.</p>', 'ehrman_preview_words' => '2', 'ehrman_preview_paragraph' => '0' ), $values );
		$_REQUEST = array( '_ajax_nonce' => $nonce ? wp_create_nonce( 'ehrman-publisher-' . $id ) : 'invalid' );
		ob_start();
		try { Preview::editor_action(); }
		catch ( RuntimeException $error ) { if ( 'preview-editor-response' !== $error->getMessage() ) throw $error; }
		finally { $json = ob_get_clean(); }
		return json_decode( $json, true, 512, JSON_THROW_ON_ERROR );
	};
	add_filter( 'wp_doing_ajax', '__return_true' ); add_filter( 'wp_die_ajax_handler', $die );
	try {
		$admins = get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ) );
		wp_set_current_user( (int) $admins[0] ); $_POST = array();
		$id = wp_insert_post( array( 'post_type' => 'post', 'post_status' => 'draft', 'post_title' => 'Preview editor fixture', 'post_content' => 'Saved article unchanged.' ) ); $ids[] = $id;
		update_post_meta( $id, '_ehrman_form_editor', '1' );
		$before = get_post( $id )->post_content;
		$result = $call( $id );
		$assert_same( true, $result['success'], 'Authorized editor insertion failed.' );
		$assert( Content::managed( $result['data']['content'] ), 'Editor insertion did not return owned codes.' );
		$assert_same( $before, get_post( $id )->post_content, 'Editor action saved the post prematurely.' );
		$assert_same( false, $call( $id, array( 'ehrman_preview_words' => '0' ) )['success'], 'Editor accepted an invalid word count.' );
		$assert_same( false, $call( $id, array( 'preview_action' => 'unexpected' ) )['success'], 'Unknown action was accepted.' );
		$removed = $call( $id, array( 'preview_action' => 'remove', 'content' => $result['data']['content'], 'ehrman_preview_words' => '0' ) );
		$assert_same( true, $removed['success'], 'Removing owned codes incorrectly required a new word count.' );
		$assert( ! Content::has_access( $removed['data']['content'] ), 'Editor remove retained protection codes.' );
		$assert_same( -1, $call( $id, array(), false ), 'Editor accepted an invalid nonce.' );
		$assert_same( false, $call( 0 )['success'], 'Missing post accepted.' );
		$_POST = array();
		$page = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'draft', 'post_title' => 'Preview scope fixture' ) ); $ids[] = $page;
		$assert_same( false, $call( $page )['success'], 'Preview endpoint escaped the post scope.' );
		$editor_id = wp_insert_user( array( 'user_login' => 'preview-editor-' . wp_generate_uuid4(), 'user_pass' => wp_generate_password(), 'role' => 'editor' ) );
		$assert( ! is_wp_error( $editor_id ), 'Could not create authorization fixture.' );
		wp_set_current_user( $editor_id );
		$assert_same( true, $call( $id )['success'], 'Editor could not insert a cutoff on a different post.' );
		( new WP_User( $editor_id ) )->set_role( 'author' );
		wp_set_current_user( 0 ); wp_set_current_user( $editor_id );
		$assert_same( false, $call( $id )['success'], 'Author could insert a cutoff on a different author post.' );
		wp_set_current_user( 0 );
		$assert_same( false, $call( $id )['success'], 'Anonymous editor action accepted.' );
		echo "Public preview editor: post-scoped nonce, permissions, validation, explicit transforms and no database writes: OK\n";
	} finally {
		remove_filter( 'wp_doing_ajax', '__return_true' ); remove_filter( 'wp_die_ajax_handler', $die );
		$_POST = array(); wp_set_current_user( $old_user ); foreach ( $ids as $id ) wp_delete_post( $id, true );
		if ( is_int( $editor_id ) && $editor_id > 0 ) wp_delete_user( $editor_id );
		$_POST = $old_post; $_REQUEST = $old_request;
	}
} )();
