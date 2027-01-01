<?php
/**
 * The directory payload, built once and kept on disk.
 *
 * listing_data() walks every listing, and the result was printed inside each
 * category, suburb and specialty page: 693 KB of an 890 KB page, and 1.5
 * seconds of a 2.2 second build, repeated for every page after every cache
 * purge. Here the finished payload is kept as two files in
 * uploads/oria-data/: one PHP reads back, one the browser loads and caches.
 *
 * WHY FILES AND NOT A TRANSIENT. Production runs an external object cache
 * that WP-CLI cannot reach, so a transient cleared by an import over SSH
 * stays live for visitors. A file is the same file to both.
 *
 * WHEN IT IS REBUILT. The cache key holds a token that changes whenever a
 * listing, a term, an event or a Best Of guide is saved; the age of the code
 * and data files behind the payload; and today's date in Perth, because
 * offers end by date and as a daily backstop for anything written straight
 * to the database.
 *
 * @package Oria
 */

declare(strict_types=1);

namespace Oria\Theme\DirectoryData;

/** Page cache holds pages for 7 days; the script they name must outlive them. */
const KEEP_DAYS = 21;

/** The folder, with a trailing slash, or '' when it cannot be used. */
function dir(): string {
	static $dir = null;
	if ( null === $dir ) {
		$up  = wp_upload_dir( null, false );
		$dir = empty( $up['error'] ) ? trailingslashit( $up['basedir'] ) . 'oria-data/' : '';
		if ( '' !== $dir && ! is_dir( $dir ) && ! wp_mkdir_p( $dir ) ) {
			$dir = '';
		}
	}
	return $dir;
}

/**
 * What about this page changes the payload: links stay in the city being
 * viewed, and a facet page shows only the Best Of awards about that facet.
 * Each such view keeps its own copy. Without this, whichever page happened
 * to rebuild it put Margaret River links, or no awards, on everyone's page.
 */
function context(): string {
	$city   = function_exists( '\Oria\Core\Cities\current' ) ? (string) ( \Oria\Core\Cities\current()['slug'] ?? '' ) : '';
	$guides = function_exists( '\Oria\Core\BestOf\context_guides' ) ? \Oria\Core\BestOf\context_guides() : null;
	return $city . '|' . ( null === $guides ? '*' : implode( ',', $guides ) );
}

/** This view's file for PHP. */
function store(): string {
	return dir() . 'data-' . substr( md5( context() ), 0, 12 ) . '.ser';
}

/** What the payload depends on, as one string. */
function key(): string {
	$dir = dir();
	if ( '' === $dir ) {
		return '';
	}
	clearstatcache( true, $dir . 'token' );
	$parts = array(
		is_readable( $dir . 'token' ) ? (string) file_get_contents( $dir . 'token' ) : '', // phpcs:ignore WordPress.WP.AlternativeFunctions
		context(),
		wp_date( 'Y-m-d' ),
		home_url(),
		(string) filemtime( __FILE__ ),
		(string) filemtime( get_template_directory() . '/functions.php' ),
	);
	if ( defined( 'ORIA_CORE_DIR' ) ) {
		foreach ( (array) glob( ORIA_CORE_DIR . 'data/*.json' ) as $f ) {
			$parts[] = basename( (string) $f ) . filemtime( (string) $f );
		}
	}
	return md5( implode( '|', $parts ) );
}

/** The saved payload for this key, or null. */
function read( string $key ): ?array {
	$file = store();
	if ( '' === $key || ! is_readable( $file ) ) {
		return null;
	}
	$raw = (string) file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	if ( substr( $raw, 0, 32 ) !== $key ) {
		return null;
	}
	$data = @unserialize( substr( $raw, 32 ), array( 'allowed_classes' => false ) ); // phpcs:ignore
	return is_array( $data ) && ! empty( $data['listings'] ) ? $data : null;
}

/** Write through a temporary file, so nobody reads half of one. */
function put( string $file, string $body ): bool {
	$tmp = $file . '.' . wp_generate_password( 8, false ) . '.tmp';
	if ( strlen( $body ) !== file_put_contents( $tmp, $body ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions
		@unlink( $tmp ); // phpcs:ignore
		return false;
	}
	return rename( $tmp, $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions
}

/**
 * Keep a payload. Only from an ordinary public page view: a signed-in or
 * command-line request can see things a visitor does not.
 */
function save( string $key, array $data ): void {
	if ( '' === $key || empty( $data['listings'] ) || is_admin() || is_user_logged_in() || wp_doing_ajax() || wp_doing_cron()
		|| ( defined( 'WP_CLI' ) && WP_CLI ) || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || 'cli' === PHP_SAPI ) {
		return;
	}
	put( store(), $key . serialize( $data ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
}

/**
 * The address of the browser's copy, written if it is not there yet, or ''
 * (the caller then prints the payload in the page, as it always did).
 */
function script_url( array $data ): string {
	$dir  = dir();
	$json = wp_json_encode( $data );
	if ( '' === $dir || ! is_string( $json ) || empty( $data['listings'] ) ) {
		return '';
	}
	$name = 'directory-' . substr( md5( $json ), 0, 16 ) . '.js';
	if ( ! is_file( $dir . $name ) ) {
		if ( ! put( $dir . $name, 'window.ORIA_DATA = ' . $json . ';' ) ) {
			return '';
		}
		tidy();
	} elseif ( filemtime( $dir . $name ) < time() - DAY_IN_SECONDS ) {
		touch( $dir . $name ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- still in use; keep it from tidy().
	}
	$up = wp_upload_dir( null, false );
	return set_url_scheme( trailingslashit( $up['baseurl'] ) . 'oria-data/' . $name );
}

/** Drop browser copies no cached page can still be naming. */
function tidy(): void {
	foreach ( array_merge( (array) glob( dir() . 'directory-*.js' ), (array) glob( dir() . 'data-*.ser' ), (array) glob( dir() . '*.tmp' ) ) as $f ) {
		if ( filemtime( (string) $f ) < time() - KEEP_DAYS * DAY_IN_SECONDS ) {
			wp_delete_file( (string) $f );
		}
	}
}

/** Something behind the payload changed: the next page view rebuilds it. */
function stale(): void {
	static $done = false;
	if ( $done || '' === dir() ) {
		return;
	}
	// Marked at the end of the request, once, after every write in it.
	$done = true;
	add_action(
		'shutdown',
		static function (): void {
			put( dir() . 'token', uniqid( '', true ) );
		},
		99
	);
}

/** Post types whose changes reach the payload: events are counted per suburb. */
function watched( int $post_id ): bool {
	return in_array( get_post_type( $post_id ), array( 'listing', 'event', 'best_of' ), true );
}

function bootstrap(): void {
	foreach ( array( 'save_post', 'deleted_post', 'trashed_post', 'untrashed_post' ) as $hook ) {
		add_action(
			$hook,
			static function ( $post_id ) use ( $hook ): void {
				if ( 'deleted_post' === $hook || watched( (int) $post_id ) ) {
					stale();
				}
			}
		);
	}
	foreach ( array( 'added_post_meta', 'updated_post_meta', 'deleted_post_meta' ) as $hook ) {
		add_action(
			$hook,
			static function ( $ids, $post_id, $meta_key ): void {
				// View counts are written on every visit, and the rest never reach a card.
				if ( preg_match( '/^_(edit_|oria_(stats|audit|auto|bk|invite|web|src|signup|pending)|yoast)/', (string) $meta_key ) ) {
					return;
				}
				if ( watched( (int) $post_id ) ) {
					stale();
				}
			},
			10,
			3
		);
	}
	add_action(
		'set_object_terms',
		static function ( $post_id ): void {
			if ( watched( (int) $post_id ) ) {
				stale();
			}
		}
	);
	foreach ( array( 'created_term', 'edited_term', 'delete_term' ) as $hook ) {
		add_action(
			$hook,
			static function ( $term_id, $tt_id, $taxonomy ): void {
				if ( in_array( $taxonomy, array( 'practice', 'area', 'specialty', 'service', 'audience' ), true ) ) {
					stale();
				}
			},
			10,
			3
		);
	}
	// Already minified JSON: LiteSpeed has nothing to gain by rewriting 690 KB.
	add_filter(
		'script_loader_tag',
		static fn( $tag, $handle ) => 'oria-data' === $handle ? str_replace( '<script ', '<script data-no-optimize="1" ', (string) $tag ) : $tag,
		10,
		2
	);
}
