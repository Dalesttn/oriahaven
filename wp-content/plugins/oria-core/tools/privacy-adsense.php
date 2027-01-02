<?php
/**
 * Privacy page: say that the site uses Google AdSense. Safe to run twice.
 *
 *     wp eval-file wp-content/plugins/oria-core/tools/privacy-adsense.php          dry run
 *     wp eval-file wp-content/plugins/oria-core/tools/privacy-adsense.php apply
 */

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	exit;
}
$page = get_page_by_path( 'privacy-policy' );
if ( ! $page || str_contains( $page->post_content, 'AdSense' ) ) {
	WP_CLI::success( $page ? 'Already there.' : 'No privacy page.' );
	return;
}
$link = static fn( string $url, string $text ): string => '<a href="' . $url . '" rel="noreferrer noopener" target="_blank">' . $text . '</a>';
$para = static fn( string $html ): string => "<!-- wp:paragraph -->\n<p>{$html}</p>\n<!-- /wp:paragraph -->";

$swaps = array(
	// The policy promises to say so when something significant changes.
	"<!-- wp:heading -->\n<h2 class=\"wp-block-heading\">The short version</h2>"
		=> $para( '<strong>Updated 2 January 2027.</strong> We now use Google AdSense to show ads on some pages, and Google uses cookies to do that. The Cookies section below explains what that means and how to turn off personalised ads.' )
			. "\n\n<!-- wp:heading -->\n<h2 class=\"wp-block-heading\">The short version</h2>",
	'<li>We do not sell your information to anybody, ever.</li>'
		=> "<li>We do not sell your information to anybody, ever.</li>\n<!-- /wp:list-item -->\n\n<!-- wp:list-item -->\n<li>We show ads from Google on some pages. Google uses cookies for those, and you can turn off personalised ads.</li>",
	'Google Analytics measures traffic. Google\'s Places'
		=> 'Google Analytics measures traffic. Google AdSense shows ads. Google\'s Places',
	'We do not sell, rent or trade personal information, and we do not pass it to advertisers.'
		=> 'We do not sell, rent or trade personal information, and we never give advertisers the details you type into our forms. Google collects some information itself through its ad cookies, which we explain under Cookies.',
	'We use cookies for two things: keeping you signed in if you have an account, and Google Analytics. We do not run advertising cookies or tracking pixels for third parties. Blocking cookies in your browser will stop the analytics and will stop sign-in working; everything else on the site will be fine.</p>' . "\n<!-- /wp:paragraph -->"
		=> 'We use cookies for three things: keeping you signed in if you have an account, Google Analytics, and ads from Google AdSense. Blocking cookies in your browser will stop the analytics and personalised ads, and will stop sign-in working; everything else on the site will be fine.</p>' . "\n<!-- /wp:paragraph -->\n\n"
			. $para( '<strong>Ads.</strong> Third-party vendors, including Google, use cookies to show ads based on your earlier visits to this website or other websites. Google\'s advertising cookies let Google and its partners do that. Google may also receive your IP address and the address of the page you are on. Google explains more in ' . $link( 'https://policies.google.com/technologies/partner-sites', 'how it uses information from sites that use its services' ) . '.' ) . "\n\n"
			. $para( '<strong>Turning off personalised ads.</strong> You can do that in ' . $link( 'https://myadcenter.google.com/', 'Google\'s My Ad Center' ) . '. For some other ad companies, use ' . $link( 'https://www.aboutads.info/choices/', 'aboutads.info' ) . '. You will still see ads, but they will not be chosen using your past browsing.' ),
);
$new = $page->post_content;
foreach ( $swaps as $from => $to ) {
	if ( 1 !== substr_count( $new, $from ) ) {
		WP_CLI::error( 'Not found exactly once, nothing written: ' . wp_strip_all_tags( $from ) );
	}
	$new = str_replace( $from, $to, $new );
}
if ( 'apply' !== ( $args[0] ?? '' ) ) {
	WP_CLI::log( 'Dry run: all ' . count( $swaps ) . ' places found, nothing written.' );
	return;
}
wp_update_post( wp_slash( array( 'ID' => $page->ID, 'post_content' => $new ) ) );
WP_CLI::success( 'Privacy page updated.' );
