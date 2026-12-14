<?php
/** Temporary third-party panel fixture, installed only on the isolated UI test site. */
if ( ! defined( 'DISABLE_WP_CRON' ) || ! DISABLE_WP_CRON || ! defined( 'WP_HTTP_BLOCK_EXTERNAL' ) || ! WP_HTTP_BLOCK_EXTERNAL ) return;
add_action( 'after_setup_theme', static function () { add_theme_support( 'post-formats', array( 'video' ) ); }, 20 );
add_action( 'add_meta_boxes_post', static function ( $post ) {
    add_meta_box( 'ehrman-extension-fixture', 'Extension settings fixture', static function ( $post ) {
        wp_nonce_field( 'extension-fixture-' . $post->ID, 'extension_fixture_nonce' );
        echo '<label for="extension-fixture-value">Extension value</label><input id="extension-fixture-value" name="extension_fixture_value" value="' . esc_attr( get_post_meta( $post->ID, '_extension_fixture_value', true ) ) . '">';
    }, 'post', 'side', 'high' );
}, 99 );
add_action( 'save_post_post', static function ( $id ) {
    if ( ! current_user_can( 'edit_post', $id ) || ! isset( $_POST['extension_fixture_nonce'], $_POST['extension_fixture_value'] ) || ! wp_verify_nonce( $_POST['extension_fixture_nonce'], 'extension-fixture-' . $id ) ) return;
    update_post_meta( $id, '_extension_fixture_value', sanitize_text_field( wp_unslash( $_POST['extension_fixture_value'] ) ) );
} );
