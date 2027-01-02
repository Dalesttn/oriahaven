<?php
/**
 * Add the "New listings" paragraph to the Terms page: what the one-off
 * sign-up fee covers, and the refund if we do not publish. Run it when the
 * fee is switched on. Safe to run twice.
 *
 *     wp eval-file wp-content/plugins/oria-core/tools/signup-fee-terms.php          dry run
 *     wp eval-file wp-content/plugins/oria-core/tools/signup-fee-terms.php apply
 */

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	exit;
}
$page = get_page_by_path( 'terms' );
$text = '<p><strong>New listings.</strong>&nbsp;Adding a business we do not already list costs ' . \Oria\Core\SignupFee\price() . ' including GST, paid once when you sign up. There is no subscription. It covers creating, checking and publishing the listing. If we decide not to publish it, we refund you in full.</p>';
$mark = "<!-- wp:paragraph -->\n<p><strong>Claiming.</strong>";
// Already there at another price: change the paragraph, leave the rest of the page alone.
$old = '#<p><strong>New listings\.</strong>.*?</p>#s';
if ( $page && preg_match( $old, $page->post_content, $was ) && $was[0] !== $text ) {
	WP_CLI::log( 'before: ' . wp_strip_all_tags( $was[0] ) . "\nafter:  " . wp_strip_all_tags( $text ) );
	if ( 'apply' === ( $args[0] ?? '' ) ) {
		$new = preg_replace_callback( $old, static fn() => $text, $page->post_content, 1 );
		wp_update_post( wp_slash( array( 'ID' => $page->ID, 'post_content' => $new ) ) );
		WP_CLI::success( 'Terms updated.' );
	}
	return;
}
if ( ! $page || false !== strpos( $page->post_content, '<strong>New listings.</strong>' ) ) {
	WP_CLI::success( $page ? 'Already there.' : 'No terms page.' );
	return;
}
if ( 1 !== substr_count( $page->post_content, $mark ) ) {
	WP_CLI::error( 'The Claiming paragraph is not where it was; add this by hand: ' . wp_strip_all_tags( $text ) );
}
WP_CLI::log( wp_strip_all_tags( $text ) );
if ( 'apply' !== ( $args[0] ?? '' ) ) {
	WP_CLI::log( 'Dry run: nothing written.' );
	return;
}
$new = str_replace( $mark, "<!-- wp:paragraph -->\n{$text}\n<!-- /wp:paragraph -->\n\n{$mark}", $page->post_content );
wp_update_post( wp_slash( array( 'ID' => $page->ID, 'post_content' => $new ) ) );
WP_CLI::success( 'Terms updated.' );
