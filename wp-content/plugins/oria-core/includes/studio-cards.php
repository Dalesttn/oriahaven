<?php
/**
 * Oria Digital cards: four house promotions, a different one on each page, counted.
 *
 * Named "studio cards" throughout, never "banner" or "ad": ad blockers hide
 * elements and requests by those words, and the counts would lie.
 *
 * WHERE. Practice owners first (dashboard, sign-up, claim), then every busy
 * public page: home, categories, suburbs, events, guides, articles, jobs and
 * listings nobody has claimed. Never on a claimed listing: that page belongs
 * to its owner. Busy templates place their own slot; the rest get one above
 * the footer. One slot a page at most.
 *
 * WHO PICKS. The browser (studio-cards.js), because pages are served from
 * the cache. A visitor starts on a random card and each page they open shows
 * the next, so all four get an equal share. The cards
 * are not in the page's HTML, so no page repeats the same copy or links.
 *
 * WHAT IS COUNTED. A daily total per card, place and device: a view (half
 * the card on screen for a second), a click, and an enquiry, which Oria
 * Digital's own forms report by card, place and device only. Nothing about
 * the person.
 *
 * Off unless option oria_studio_cards is '1'.
 *
 * @package OriaCore
 */

declare( strict_types=1 );

namespace Oria\Core\Studio;

use Oria\Core\PostTypes;

defined( 'ABSPATH' ) || exit;

const SLUG   = 'oria-studio-cards';
const OPT    = 'oria_studio_cards';
const PAUSED = 'oria_studio_cards_paused';
const DB_VER = '2';

function bootstrap(): void {
	add_action( 'init', __NAMESPACE__ . '\install' );
	add_action( 'rest_api_init', __NAMESPACE__ . '\routes' );
	add_action( 'wp_enqueue_scripts', __NAMESPACE__ . '\assets', 30 );
	add_action( 'get_footer', __NAMESPACE__ . '\before_footer' );
	add_action( 'admin_menu', __NAMESPACE__ . '\menu' );
	add_action( 'admin_post_oria_studio_cards', __NAMESPACE__ . '\save' );
}

function on(): bool {
	return '1' === (string) get_option( OPT, '0' );
}

function table(): string {
	global $wpdb;
	return $wpdb->prefix . 'oria_studio_stats';
}

function install(): void {
	if ( DB_VER === get_option( 'oria_studio_db' ) ) {
		return;
	}
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	dbDelta(
		'CREATE TABLE ' . table() . " (
			day date NOT NULL,
			card varchar(20) NOT NULL,
			place varchar(20) NOT NULL,
			device varchar(10) NOT NULL,
			views int(10) unsigned NOT NULL DEFAULT 0,
			clicks int(10) unsigned NOT NULL DEFAULT 0,
			enquiries int(10) unsigned NOT NULL DEFAULT 0,
			PRIMARY KEY  (day,card,place,device)
		) " . $wpdb->get_charset_collate() . ';'
	);
	update_option( 'oria_studio_db', DB_VER );
}

/* ----------------------------------------------------------------- cards */

function cards(): array {
	return array(
		'audit'   => array(
			'name' => 'Free audit',
			'img'  => '1-audit.webp',
			'head' => 'Even websites need a little TLC.',
			'text' => 'Book yours in for a free check-up. I’ll show you what’s putting clients off, and what to fix first.',
			'cta'  => 'Get my free website audit',
			'to'   => 'https://oriadigital.com.au/free-website-audit/',
		),
		'website' => array(
			'name' => 'New website',
			'img'  => '2-website.webp',
			'head' => 'Give your studio a door that’s always open.',
			'text' => 'A website designed around your practice, built in Perth. From $1,500 + GST.',
			'cta'  => 'Plan my website',
			'to'   => 'https://oriadigital.com.au/contact/?need=new',
		),
		'booking' => array(
			'name' => 'Online booking',
			'img'  => '3-booking.webp',
			'head' => 'Let your phone have a lie-in.',
			'text' => 'Clients can book online while you’re with someone, or fast asleep. I’ll set it up for you.',
			'cta'  => 'Set up online booking',
			'to'   => 'https://oriadigital.com.au/contact/?need=improve',
		),
		'google'  => array(
			'name' => 'Get found on Google',
			'img'  => '4-google.webp',
			'head' => 'You’re a hidden gem. Let’s fix the hidden part.',
			'text' => 'Find out why locals aren’t seeing you on Google, and what to do about it.',
			'cta'  => 'Help me get found',
			'to'   => 'https://oriadigital.com.au/seo-perth/',
		),
	);
}

function places(): array {
	return array(
		'dashboard' => 'Owner dashboard',
		'signup'    => 'List your practice',
		'claim'     => 'Claim page',
		'thanks'    => 'After signing up',
		'home'      => 'Home page',
		'category'  => 'Category pages',
		'area'      => 'Suburb and region pages',
		'listing'   => 'Unclaimed listings',
		'event'     => "What's on and events",
		'guide'     => 'Best Of guides, apps and trends',
		'article'   => 'Journal',
		'jobs'      => 'Jobs',
		'explore'   => 'Explore, offers and other pages',
	);
}

/** Cards in rotation. */
function live(): array {
	return array_diff_key( cards(), array_flip( (array) get_option( PAUSED, array() ) ) );
}

/** Which place the current page is, or ''. The dashboard asks for itself. */
function here(): string {
	if ( is_404() || is_search() ) {
		return '';
	}
	if ( is_front_page() ) {
		return 'home';
	}
	if ( is_singular( PostTypes\LISTING ) ) {
		return (int) get_post_meta( (int) get_queried_object_id(), 'claimed_by', true ) > 0 ? '' : 'listing';
	}
	if ( is_tax( 'area' ) ) {
		return 'area';
	}
	if ( is_tax( array( 'practice', 'specialty' ) ) ) {
		return 'category';
	}
	if ( is_singular( PostTypes\EVENT ) || is_post_type_archive( PostTypes\EVENT ) || is_tax( 'event_type' ) || is_page( 'this-weekend' ) ) {
		return 'event';
	}
	$guides = array( 'best_of', 'app_guide', 'wellness_app', 'oria_trend', 'journey' );
	if ( is_singular( $guides ) || is_post_type_archive( $guides ) || is_tax( 'app_category' ) ) {
		return 'guide';
	}
	if ( is_singular( 'post' ) || is_home() || is_category() || is_tag() ) {
		return 'article';
	}
	if ( is_singular( array( 'oria_job', 'oria_shift' ) ) || 'jobs' === first_part() ) {
		return 'jobs';
	}
	if ( is_page( array( 'singing-bowls', 'wellness-map', 'plan-my-week', 'about' ) ) || in_array( first_part(), array( 'explore', 'offers', 'compare', 'retreat-escapes', 'meditation-events-perth' ), true ) ) {
		return 'explore';
	}
	if ( is_page( 'list-your-practice' ) ) {
		return 'signup';
	}
	if ( is_page( 'claim' ) ) {
		return 'claim';
	}
	// Only once they have finished: never beside a draft waiting for a yes.
	if ( function_exists( '\Oria\Core\AutoList\on' ) && in_array( (string) ( $_GET['done'] ?? '' ), array( 'reading', 'paid', 'approved' ), true ) // phpcs:ignore WordPress.Security.NonceVerification
		&& false !== strpos( (string) ( $_SERVER['REQUEST_URI'] ?? '' ), '/listing-ready/' ) ) {
		return 'thanks';
	}
	return '';
}

/** The first part of the address: 'explore' for /explore/perth/. */
function first_part(): string {
	return explode( '/', trim( (string) wp_parse_url( (string) ( $_SERVER['REQUEST_URI'] ?? '' ), PHP_URL_PATH ), '/' ) )[0];
}

function showing(): bool {
	return on() && array() !== live();
}

function on_dashboard(): bool {
	return false !== strpos( (string) ( $_SERVER['REQUEST_URI'] ?? '' ), '/my-oria/listing' );
}

function assets(): void {
	if ( ! showing() || ( '' === here() && ! on_dashboard() ) ) {
		return;
	}
	$dir  = get_template_directory();
	$uri  = get_template_directory_uri();
	$list = array();
	foreach ( live() as $key => $c ) {
		$list[] = array(
			'id'   => $key,
			'img'  => $uri . '/assets/img/studio/' . $c['img'],
			'head' => $c['head'],
			'text' => $c['text'],
			'cta'  => $c['cta'],
			'to'   => $c['to'],
		);
	}
	wp_enqueue_style( 'oria-studio', $uri . '/assets/css/studio-cards.css', array(), (string) filemtime( $dir . '/assets/css/studio-cards.css' ) );
	wp_enqueue_script( 'oria-studio', $uri . '/assets/js/studio-cards.js', array(), (string) filemtime( $dir . '/assets/js/studio-cards.js' ), true );
	wp_localize_script( 'oria-studio', 'ORIA_STUDIO', array( 'cards' => $list, 'url' => rest_url( 'oria/v1/studio' ), 'by' => __( 'Oria Digital, from the maker of Oria Haven', 'oria' ) ) );
}

/** The empty slot; studio-cards.js fills it. */
function slot( string $place ): void {
	static $done = false;
	if ( ! $done && showing() && isset( places()[ $place ] ) ) {
		$done = true;
		printf( '<aside class="ostu%s" data-ostu="%s" aria-label="%s"></aside>', 'dashboard' === $place ? ' ostu--in' : ' wrap', esc_attr( $place ), esc_attr__( 'Oria Digital website services', 'oria' ) );
	}
}

/** For templates: the slot for this page, placed higher than the footer. */
function here_slot(): void {
	before_footer();
}

function before_footer(): void {
	$place = here();
	if ( '' !== $place ) {
		slot( $place );
	}
}

/* -------------------------------------------------------------- counting */

function routes(): void {
	register_rest_route(
		'oria/v1',
		'/studio',
		array(
			'methods'             => 'POST',
			'permission_callback' => '__return_true',
			'args'                => array(
				'card'   => array( 'type' => 'string', 'required' => true, 'enum' => array_keys( cards() ) ),
				'place'  => array( 'type' => 'string', 'required' => true, 'enum' => array_keys( places() ) ),
				'device' => array( 'type' => 'string', 'required' => true, 'enum' => array( 'phone', 'computer' ) ),
				'type'   => array( 'type' => 'string', 'required' => true, 'enum' => array( 'view', 'click', 'enquiry' ) ),
			),
			'callback'            => __NAMESPACE__ . '\count_one',
		)
	);
}

function count_one( \WP_REST_Request $r ): \WP_REST_Response {
	$done  = new \WP_REST_Response( null, 204 );
	$agent = (string) ( $_SERVER['HTTP_USER_AGENT'] ?? '' );
	$uid   = get_current_user_id() ?: (int) wp_validate_auth_cookie( '', 'logged_in' );
	// Staff and crawlers would flatter the views and sink the click rate.
	if ( ! on() || '' === $agent || preg_match( '/bot|crawl|spider|slurp|preview|facebookexternalhit/i', $agent ) || ( $uid && user_can( $uid, 'edit_others_posts' ) ) ) {
		return $done;
	}
	global $wpdb;
	$col = array( 'view' => 'views', 'click' => 'clicks', 'enquiry' => 'enquiries' )[ $r['type'] ];
	// phpcs:ignore WordPress.DB -- table and column are ours, values prepared
	$wpdb->query( $wpdb->prepare( 'INSERT INTO ' . table() . " (day,card,place,device,$col) VALUES (%s,%s,%s,%s,1) ON DUPLICATE KEY UPDATE $col = $col + 1", current_time( 'Y-m-d' ), $r['card'], $r['place'], $r['device'] ) );
	return $done;
}

/** Totals keyed by one column. $days 0 = all time. */
function totals( string $by, int $days ): array {
	global $wpdb;
	$by   = in_array( $by, array( 'card', 'place', 'device' ), true ) ? $by : 'card';
	$from = $days ? ( new \DateTimeImmutable( 'today', wp_timezone() ) )->modify( '-' . ( $days - 1 ) . ' days' )->format( 'Y-m-d' ) : '2000-01-01';
	$out  = array();
	// phpcs:ignore WordPress.DB
	foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT $by k, SUM(views) v, SUM(clicks) c, SUM(enquiries) e FROM " . table() . " WHERE day >= %s GROUP BY $by", $from ) ) as $row ) {
		$out[ $row->k ] = array( (int) $row->v, (int) $row->c, (int) $row->e );
	}
	return $out;
}

/* ----------------------------------------------------------------- admin */

function menu(): void {
	add_submenu_page( 'edit.php?post_type=' . PostTypes\LISTING, __( 'Oria Digital banners', 'oria' ), __( 'Oria Digital banners', 'oria' ), 'manage_options', SLUG, __NAMESPACE__ . '\render' );
}

function save(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You cannot do that.', 'oria' ) );
	}
	check_admin_referer( 'oria_studio_cards' );
	$keep = array_map( 'sanitize_key', (array) wp_unslash( $_POST['cards'] ?? array() ) );
	update_option( OPT, empty( $_POST['on'] ) ? '0' : '1' );
	update_option( PAUSED, array_values( array_diff( array_keys( cards() ), $keep ) ) );
	do_action( 'litespeed_purge_all' );
	wp_safe_redirect( admin_url( 'edit.php?post_type=' . PostTypes\LISTING . '&page=' . SLUG . '&saved=1' ) );
	exit;
}

function report( string $title, string $by, array $names, int $days ): void {
	$rows = totals( $by, $days );
	echo '<h2>' . esc_html( $title ) . '</h2><table class="widefat striped" style="max-width:720px"><thead><tr><th>' . esc_html( $title ) . '</th><th>' . esc_html__( 'Views', 'oria' ) . '</th><th>' . esc_html__( 'Clicks', 'oria' ) . '</th><th>' . esc_html__( 'Clicks per 100 views', 'oria' ) . '</th><th>' . esc_html__( 'Enquiries', 'oria' ) . '</th></tr></thead><tbody>';
	foreach ( $names as $key => $name ) {
		list( $v, $c, $e ) = $rows[ $key ] ?? array( 0, 0, 0 );
		printf( '<tr><td>%s</td><td>%s</td><td>%s</td><td>%s</td><td>%s</td></tr>', esc_html( $name ), esc_html( number_format_i18n( $v ) ), esc_html( number_format_i18n( $c ) ), esc_html( $v ? number_format_i18n( 100 * $c / $v, 1 ) : '–' ), esc_html( number_format_i18n( $e ) ) );
	}
	echo '</tbody></table>';
}

function render(): void {
	$days   = isset( $_GET['days'] ) ? absint( $_GET['days'] ) : 30; // phpcs:ignore WordPress.Security.NonceVerification
	$paused = (array) get_option( PAUSED, array() );
	echo '<div class="wrap"><h1>' . esc_html__( 'Oria Digital banners', 'oria' ) . '</h1>';
	if ( isset( $_GET['saved'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
		echo '<div class="notice notice-success"><p>' . esc_html__( 'Saved.', 'oria' ) . '</p></div>';
	}
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="oria_studio_cards">';
	wp_nonce_field( 'oria_studio_cards' );
	echo '<p><label><input type="checkbox" name="on" value="1"' . checked( on(), true, false ) . '> <strong>' . esc_html__( 'Show the banners on the site', 'oria' ) . '</strong></label></p><p>' . esc_html__( 'In rotation:', 'oria' ) . '</p>';
	foreach ( cards() as $key => $c ) {
		printf( '<p style="margin:.3em 0"><label><input type="checkbox" name="cards[]" value="%s"%s> %s <span class="description">“%s”</span></label></p>', esc_attr( $key ), checked( in_array( $key, $paused, true ), false, false ), esc_html( $c['name'] ), esc_html( $c['head'] ) );
	}
	submit_button( __( 'Save', 'oria' ) );
	echo '</form><p>';
	foreach ( array( 7 => __( 'Last 7 days', 'oria' ), 30 => __( 'Last 30 days', 'oria' ), 90 => __( 'Last 90 days', 'oria' ), 0 => __( 'All time', 'oria' ) ) as $d => $label ) {
		printf( '<a class="button%s" href="%s">%s</a> ', $d === $days ? ' button-primary' : '', esc_url( admin_url( 'edit.php?post_type=' . PostTypes\LISTING . '&page=' . SLUG . '&days=' . $d ) ), esc_html( $label ) );
	}
	echo '</p>';
	report( __( 'Banner', 'oria' ), 'card', wp_list_pluck( cards(), 'name' ), $days );
	report( __( 'Where', 'oria' ), 'place', places(), $days );
	report( __( 'Device', 'oria' ), 'device', array( 'phone' => __( 'Phone', 'oria' ), 'computer' => __( 'Computer', 'oria' ) ), $days );
	echo '<p class="description" style="max-width:720px">' . esc_html__( 'A view counts when at least half the banner has been on screen for a second. An enquiry is a form sent on Oria Digital in the same visit as the click. Your own visits while signed in are not counted. Wait until each banner has a few hundred views before dropping one.', 'oria' ) . '</p></div>';
}
