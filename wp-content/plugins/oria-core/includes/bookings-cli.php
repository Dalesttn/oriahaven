<?php
/**
 * `wp oria booking-audit`: find out how each listing takes bookings.
 *
 *   wp oria booking-audit selftest
 *   wp oria booking-audit run --limit=20 --dry-run
 *   wp oria booking-audit run --limit=25            (writes findings)
 *   wp oria booking-audit run --ids=179,901772 --recheck
 *   wp oria booking-audit stats
 *   wp oria booking-audit export --file=bookings.csv
 *
 * Politeness, from the brief (s4.2) and the sources importer it copies:
 * robots.txt obeyed (unreadable = disallowed), at most 4 pages per site,
 * 2 s between requests to a host (or the site's crawl-delay, up to 30 s),
 * 1.5 MB per response, 15 s timeout, 3 redirects each re-checked, only
 * http(s) on ports 80/443, and no private or reserved addresses. A 401,
 * 403, 429 or 503 stops that site. Links to booking providers are recorded,
 * never fetched -- we read the business's own pages, not Fresha's.
 *
 * Resumable: a listing checked in the last --fresh days (default 30) is
 * skipped unless --recheck, so the same command picks up where the last
 * batch stopped.
 *
 * @package Oria\Core
 */

declare(strict_types=1);

namespace Oria\Core\Bookings\Audit;

use Oria\Core\Bookings as B;
use Oria\Core\PostTypes;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const UA        = 'OriaHavenBot/1.0 (+https://oriahaven.com.au/about/; reads the public pages of listed businesses)';
const DELAY     = 2;
const MAX_BYTES = 1572864;
const TIMEOUT   = 15;
const MAX_HOPS  = 3;
const MAX_PAGES = 4;

/** Hosts that are never a business's own website. */
const NOT_A_SITE = array( 'facebook.com', 'instagram.com', 'linktr.ee', 'google.com', 'goo.gl', 'maps.app.goo.gl', 'youtube.com', 'tiktok.com', 'linkedin.com' );

function bootstrap(): void {
	if ( defined( 'WP_CLI' ) && WP_CLI ) {
		\WP_CLI::add_command( 'oria booking-audit', __NAMESPACE__ . '\Command' );
	}
}

class Command {

	/**
	 * Audit listing websites in a throttled, resumable batch.
	 *
	 * ## OPTIONS
	 *
	 * [--limit=<n>]
	 * : Listings in this batch.
	 * ---
	 * default: 25
	 * ---
	 *
	 * [--ids=<ids>]
	 * : Comma-separated listing IDs instead of the queue.
	 *
	 * [--category=<slug>]
	 * : Only listings in this practice category (and its children).
	 *
	 * [--fresh=<days>]
	 * : Skip listings checked within this many days.
	 * ---
	 * default: 30
	 * ---
	 *
	 * [--recheck]
	 * : Check listings even if they were checked recently.
	 *
	 * [--dry-run]
	 * : Fetch and classify, print the result, store nothing.
	 *
	 * [--csv=<file>]
	 * : Also write this batch's results to a CSV file.
	 *
	 * @param array<int, string>    $args  Unused.
	 * @param array<string, string> $assoc Options.
	 */
	public function run( array $args, array $assoc ): void {
		$dry   = isset( $assoc['dry-run'] );
		$limit = max( 1, (int) ( $assoc['limit'] ?? 25 ) );
		$ids   = $this->queue( $assoc, $limit );
		if ( ! $ids ) {
			\WP_CLI::success( 'Nothing to check: every listing in scope was checked recently. Use --recheck to go again.' );
			return;
		}
		\WP_CLI::log( sprintf( '%sChecking %d listing(s).', $dry ? '[dry-run] ' : '', count( $ids ) ) );

		$rows = array();
		foreach ( $ids as $i => $id ) {
			$website = trim( (string) get_post_meta( $id, 'website', true ) );
			$found   = audit_site( $website );
			$rows[]  = row( $id, $found );
			if ( ! $dry ) {
				B\record( $id, $found );
			}
			\WP_CLI::log( sprintf(
				'%3d. #%d %s -> %s%s (%s) %s',
				$i + 1,
				$id,
				html_entity_decode( get_the_title( $id ), ENT_QUOTES, 'UTF-8' ),
				B\STATUSES[ $found['status'] ] ?? $found['status'],
				'' !== $found['provider'] ? ': ' . B\label( $found['provider'] ) : '',
				$found['confidence'],
				'' !== $found['note'] ? '[' . $found['note'] . ']' : ''
			) );
		}

		if ( ! empty( $assoc['csv'] ) ) {
			write_csv( (string) $assoc['csv'], $rows );
			\WP_CLI::log( 'CSV: ' . $assoc['csv'] );
		}
		$tally = array_count_values( array_column( $rows, 'status' ) );
		\WP_CLI::success( sprintf( '%s%d checked: %s', $dry ? '[dry-run, nothing stored] ' : '', count( $rows ), implode( ', ', array_map( static fn( $k, $n ) => $n . ' ' . $k, array_keys( $tally ), $tally ) ) ) );
	}

	/**
	 * Counts of what is known so far.
	 *
	 * @param array<int, string>    $args  Unused.
	 * @param array<string, string> $assoc Unused.
	 */
	public function stats( array $args, array $assoc ): void {
		B\forget();
		$c = B\counts();
		foreach ( $c as $k => $n ) {
			\WP_CLI::log( str_pad( $k, 26 ) . $n );
		}
	}

	/**
	 * Export stored findings as CSV.
	 *
	 * ## OPTIONS
	 *
	 * --file=<file>
	 * : Where to write.
	 *
	 * @param array<int, string>    $args  Unused.
	 * @param array<string, string> $assoc Options.
	 */
	public function export( array $args, array $assoc ): void {
		$ids = get_posts( array( 'post_type' => PostTypes\LISTING, 'post_status' => 'publish', 'posts_per_page' => -1, 'fields' => 'ids', 'orderby' => 'title', 'order' => 'ASC' ) );
		$rows = array();
		foreach ( $ids as $id ) {
			$r = B\get( (int) $id );
			if ( $r ) {
				$rows[] = row( (int) $id, $r );
			}
		}
		write_csv( (string) $assoc['file'], $rows );
		\WP_CLI::success( count( $rows ) . ' rows written to ' . $assoc['file'] );
	}

	/**
	 * Run detect() against built-in fixtures. No network.
	 *
	 * @param array<int, string>    $args  Unused.
	 * @param array<string, string> $assoc Unused.
	 */
	public function selftest( array $args, array $assoc ): void {
		$fail = 0;
		foreach ( fixtures() as $name => $t ) {
			$got = B\detect( $t['pages'] );
			$ok  = true;
			foreach ( $t['expect'] as $k => $v ) {
				if ( ( $got[ $k ] ?? null ) !== $v ) {
					$ok = false;
					\WP_CLI::warning( sprintf( '%s: %s expected %s, got %s', $name, $k, var_export( $v, true ), var_export( $got[ $k ] ?? null, true ) ) );
				}
			}
			$fail += $ok ? 0 : 1;
			\WP_CLI::log( ( $ok ? 'ok   ' : 'FAIL ' ) . $name );
		}
		foreach ( array( 'http://127.0.0.1/', 'http://10.0.0.5/', 'http://localhost/', 'ftp://example.com/', 'http://example.com:8080/', 'http://169.254.169.254/latest/' ) as $bad ) {
			$ok = ! safe_url( $bad );
			$fail += $ok ? 0 : 1;
			\WP_CLI::log( ( $ok ? 'ok   ' : 'FAIL ' ) . 'refuses ' . $bad );
		}
		if ( $fail ) {
			\WP_CLI::error( $fail . ' test(s) failed.' );
		}
		\WP_CLI::success( 'All detection and address-safety tests pass.' );
	}

	/** @return int[] */
	private function queue( array $assoc, int $limit ): array {
		if ( ! empty( $assoc['ids'] ) ) {
			return array_slice( array_values( array_filter( array_map( 'intval', explode( ',', (string) $assoc['ids'] ) ) ) ), 0, $limit );
		}
		$q = array(
			'post_type'      => PostTypes\LISTING,
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'orderby'        => 'ID',
			'order'          => 'ASC',
			// phpcs:ignore WordPress.DB.SlowDBQuery
			'meta_query'     => array( array( 'key' => 'website', 'value' => '', 'compare' => '!=' ) ),
		);
		if ( ! empty( $assoc['category'] ) ) {
			$q['tax_query'] = array( array( 'taxonomy' => 'practice', 'field' => 'slug', 'terms' => (string) $assoc['category'], 'include_children' => true ) ); // phpcs:ignore WordPress.DB.SlowDBQuery
		}
		$fresh = isset( $assoc['recheck'] ) ? 0 : max( 0, (int) ( $assoc['fresh'] ?? 30 ) );
		$cut   = gmdate( 'c', time() - $fresh * DAY_IN_SECONDS );
		$out   = array();
		foreach ( get_posts( $q ) as $id ) {
			$r = B\get( (int) $id );
			if ( $fresh && ! empty( $r['checked_at'] ) && $r['checked_at'] > $cut ) {
				continue;
			}
			$out[] = (int) $id;
			if ( count( $out ) >= $limit ) {
				break;
			}
		}
		return $out;
	}
}

/* ------------------------------------------------------------------ audit */

/**
 * Fetch up to MAX_PAGES of one site and classify it.
 *
 * @return array<string, mixed> detect() plus 'pages' (checked URLs) and 'note'.
 */
function audit_site( string $website ): array {
	$empty = B\detect( array() );
	if ( '' === $website ) {
		return $empty + array( 'pages' => array(), 'note' => 'no website on file' );
	}
	if ( ! preg_match( '#^https?://#i', $website ) ) {
		$website = 'https://' . $website;
	}
	$host = bare_host( $website );
	foreach ( NOT_A_SITE as $d ) {
		if ( $host === $d || str_ends_with( $host, '.' . $d ) ) {
			return array_merge( $empty, array( 'evidence' => 'Website on file is a ' . $d . ' page, not checked', 'pages' => array(), 'note' => 'social page' ) );
		}
	}
	// A listing whose "website" is itself a booking page is the strongest evidence there is.
	$direct = B\provider_for_url( $website );
	if ( '' !== $direct ) {
		return array_merge(
			$empty,
			array(
				'status'        => 'provider',
				'provider'      => $direct,
				'confidence'    => 'high',
				'booking_url'   => $website,
				'evidence_url'  => $website,
				'evidence'      => 'The website on file is a ' . B\label( $direct ) . ' booking page',
				'evidence_type' => 'link',
				'pages'         => array(),
				'note'          => '',
			)
		);
	}

	$home = fetch( $website );
	if ( 'ok' !== $home['state'] ) {
		return array_merge( $empty, array( 'evidence' => 'Home page not read: ' . $home['note'], 'pages' => array( $website ), 'note' => $home['note'] ) );
	}
	$pages = array( array( 'url' => $home['final'], 'html' => $home['html'] ) );
	$first = B\detect( $pages );

	if ( ! ( 'provider' === $first['status'] && 'high' === $first['confidence'] ) ) {
		foreach ( candidates( $home['html'], $home['final'] ) as $next ) {
			if ( count( $pages ) >= MAX_PAGES ) {
				break;
			}
			$got = fetch( $next );
			if ( 'ok' === $got['state'] ) {
				$pages[] = array( 'url' => $got['final'], 'html' => $got['html'] );
			} elseif ( 'stop' === $got['state'] ) {
				break;
			}
		}
	}
	$found          = B\detect( $pages );
	$found['pages'] = array_column( $pages, 'url' );
	$found['note']  = '';
	return $found;
}

/**
 * Same-site pages worth a look, best first: booking, then appointments,
 * contact, services and prices.
 *
 * @return string[]
 */
function candidates( string $html, string $base ): array {
	$host = bare_host( $base );
	$rank = array( '#book|booking#i' => 0, '#appointment|schedule|reserve#i' => 1, '#contact#i' => 2, '#service|treatment|price|pricing|rates|menu#i' => 3 );
	$out  = array();
	if ( preg_match_all( '#<a\b[^>]*\bhref\s*=\s*["\']([^"\'\#]+)["\'][^>]*>(.*?)</a>#is', $html, $mm, PREG_SET_ORDER ) ) {
		foreach ( $mm as $a ) {
			$href = B\absolute( html_entity_decode( $a[1], ENT_QUOTES, 'UTF-8' ), $base );
			if ( bare_host( $href ) !== $host || ! preg_match( '#^https?://#i', $href ) || preg_match( '#\.(pdf|jpe?g|png|gif|webp|zip|mp4|docx?)(\?|$)#i', $href ) ) {
				continue;
			}
			$hay = wp_strip_all_tags( $a[2] ) . ' ' . (string) wp_parse_url( $href, PHP_URL_PATH );
			foreach ( $rank as $re => $r ) {
				if ( preg_match( $re, $hay ) ) {
					$key = strtok( $href, '#' );
					if ( untrailingslashit( (string) $key ) !== untrailingslashit( strtok( $base, '#' ) ) && ( ! isset( $out[ $key ] ) || $out[ $key ] > $r ) ) {
						$out[ $key ] = $r;
					}
					break;
				}
			}
		}
	}
	asort( $out );
	return array_slice( array_keys( $out ), 0, MAX_PAGES - 1 );
}

/* ------------------------------------------------------------------ fetch */

/**
 * One polite GET with manual, re-checked redirects.
 *
 * @return array{state: string, note: string, final?: string, html?: string}
 *   state ok | skip (this page) | stop (the whole site)
 */
function fetch( string $url ): array {
	static $last = array();
	$current = $url;
	for ( $hop = 0; $hop <= MAX_HOPS; $hop++ ) {
		if ( ! safe_url( $current ) ) {
			return array( 'state' => 'stop', 'note' => 'refused address ' . (string) wp_parse_url( $current, PHP_URL_HOST ) );
		}
		$robots = robots( $current );
		if ( ! $robots['allow'] ) {
			return array( 'state' => 0 === $hop ? 'stop' : 'skip', 'note' => $robots['note'] );
		}
		$host = strtolower( (string) wp_parse_url( $current, PHP_URL_HOST ) );
		$wait = (float) ( $last[ $host ] ?? 0 ) + max( DELAY, $robots['delay'] ) - microtime( true );
		if ( $wait > 0 ) {
			usleep( (int) ( $wait * 1e6 ) );
		}
		$res          = wp_safe_remote_get( $current, array( 'timeout' => TIMEOUT, 'redirection' => 0, 'limit_response_size' => MAX_BYTES, 'user-agent' => UA, 'headers' => array( 'Accept' => 'text/html,application/xhtml+xml;q=0.9,*/*;q=0.5' ) ) );
		$last[ $host ] = microtime( true );
		if ( is_wp_error( $res ) ) {
			return array( 'state' => 0 === $hop ? 'stop' : 'skip', 'note' => 'unreachable: ' . $res->get_error_message() );
		}
		$code = (int) wp_remote_retrieve_response_code( $res );
		if ( $code >= 300 && $code < 400 ) {
			$loc = (string) wp_remote_retrieve_header( $res, 'location' );
			if ( '' === $loc ) {
				return array( 'state' => 'skip', 'note' => "HTTP {$code} with no location" );
			}
			$current = B\absolute( $loc, $current );
			continue;
		}
		if ( in_array( $code, array( 401, 403, 429, 503 ), true ) ) {
			return array( 'state' => 'stop', 'note' => "HTTP {$code}, site refused or busy -- not retried" );
		}
		if ( $code < 200 || $code >= 300 ) {
			return array( 'state' => 'skip', 'note' => "HTTP {$code}" );
		}
		$type = strtolower( (string) wp_remote_retrieve_header( $res, 'content-type' ) );
		if ( '' !== $type && false === strpos( $type, 'html' ) ) {
			return array( 'state' => 'skip', 'note' => 'not a web page (' . $type . ')' );
		}
		return array( 'state' => 'ok', 'note' => '', 'final' => $current, 'html' => (string) wp_remote_retrieve_body( $res ) );
	}
	return array( 'state' => 'skip', 'note' => 'too many redirects' );
}

/** http(s), default ports, a public address. */
function safe_url( string $url ): bool {
	$p = wp_parse_url( $url );
	if ( ! is_array( $p ) || ! in_array( strtolower( (string) ( $p['scheme'] ?? '' ) ), array( 'http', 'https' ), true ) ) {
		return false;
	}
	if ( isset( $p['port'] ) && ! in_array( (int) $p['port'], array( 80, 443 ), true ) ) {
		return false;
	}
	$host = strtolower( (string) ( $p['host'] ?? '' ) );
	if ( '' === $host || 'localhost' === $host || preg_match( '#\.(local|internal|localhost|test)$#', $host ) ) {
		return false;
	}
	$ips = filter_var( $host, FILTER_VALIDATE_IP ) ? array( $host ) : (array) gethostbynamel( $host );
	if ( ! $ips ) {
		return false;
	}
	foreach ( $ips as $ip ) {
		if ( ! filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) || str_starts_with( $ip, '169.254.' ) || str_starts_with( $ip, '100.64.' ) ) {
			return false;
		}
	}
	return true;
}

/** @return array{allow: bool, delay: int, note: string} */
function robots( string $url ): array {
	static $cache = array();
	$p    = wp_parse_url( $url );
	$host = strtolower( (string) ( $p['host'] ?? '' ) );
	$path = (string) ( $p['path'] ?? '/' ) . ( isset( $p['query'] ) ? '?' . $p['query'] : '' );
	if ( ! isset( $cache[ $host ] ) ) {
		$res  = wp_safe_remote_get( ( $p['scheme'] ?? 'https' ) . '://' . $host . '/robots.txt', array( 'timeout' => TIMEOUT, 'user-agent' => UA, 'limit_response_size' => 262144, 'redirection' => 2 ) );
		$code = is_wp_error( $res ) ? 0 : (int) wp_remote_retrieve_response_code( $res );
		if ( 0 === $code || $code >= 500 ) {
			$cache[ $host ] = array( 'unreadable' => true, 'rules' => array(), 'delay' => 0 );
		} elseif ( $code >= 200 && $code < 300 ) {
			$cache[ $host ] = parse_robots( (string) wp_remote_retrieve_body( $res ) ) + array( 'unreadable' => false );
		} else {
			$cache[ $host ] = array( 'unreadable' => false, 'rules' => array(), 'delay' => 0 );
		}
	}
	$r = $cache[ $host ];
	if ( $r['unreadable'] ) {
		return array( 'allow' => false, 'delay' => 0, 'note' => 'robots.txt could not be read, treated as "keep out"' );
	}
	$best = array( 'len' => -1, 'allow' => true );
	foreach ( $r['rules'] as $rule ) {
		if ( '' === $rule['path'] ) {
			continue;
		}
		$re = '#^' . str_replace( array( '\*', '\$' ), array( '.*', '$' ), preg_quote( $rule['path'], '#' ) ) . '#';
		if ( preg_match( $re, $path ) ) {
			$len = strlen( $rule['path'] );
			if ( $len > $best['len'] || ( $len === $best['len'] && $rule['allow'] ) ) {
				$best = array( 'len' => $len, 'allow' => $rule['allow'] );
			}
		}
	}
	return array( 'allow' => $best['allow'], 'delay' => (int) $r['delay'], 'note' => $best['allow'] ? '' : 'robots.txt disallows this page' );
}

/** @return array{rules: array<int, array{path: string, allow: bool}>, delay: int} */
function parse_robots( string $body ): array {
	$groups  = array();
	$agents  = array();
	$current = null;
	foreach ( (array) preg_split( '#\r?\n#', $body ) as $line ) {
		$line = trim( (string) preg_replace( '#\#.*$#', '', (string) $line ) );
		if ( '' === $line || false === strpos( $line, ':' ) ) {
			continue;
		}
		list( $k, $v ) = array_map( 'trim', explode( ':', $line, 2 ) );
		$k             = strtolower( $k );
		if ( 'user-agent' === $k ) {
			if ( null !== $current && ! empty( $groups[ $current ]['rules'] ) ) {
				$agents = array();
			}
			$agents[]           = strtolower( $v );
			$current            = implode( '|', $agents );
			$groups[ $current ] = array( 'agents' => $agents, 'rules' => $groups[ $current ]['rules'] ?? array(), 'delay' => $groups[ $current ]['delay'] ?? 0 );
		} elseif ( null !== $current && ( 'disallow' === $k || 'allow' === $k ) ) {
			$groups[ $current ]['rules'][] = array( 'path' => $v, 'allow' => 'allow' === $k );
		} elseif ( null !== $current && 'crawl-delay' === $k ) {
			$groups[ $current ]['delay'] = (int) ceil( (float) $v );
		}
	}
	$mine = null;
	$star = null;
	foreach ( $groups as $g ) {
		foreach ( $g['agents'] as $a ) {
			if ( '' !== $a && '*' !== $a && false !== stripos( 'oriahavenbot', $a ) ) {
				$mine = $g;
			} elseif ( '*' === $a ) {
				$star = $g;
			}
		}
	}
	$g = $mine ?? $star ?? array( 'rules' => array(), 'delay' => 0 );
	return array( 'rules' => $g['rules'], 'delay' => min( 30, (int) $g['delay'] ) );
}

function bare_host( string $url ): string {
	return (string) preg_replace( '#^www\.#', '', strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) ) );
}

/* -------------------------------------------------------------------- csv */

/** The CSV columns the brief asks for (s4.2), plus status and evidence. */
function row( int $id, array $r ): array {
	$areas = wp_get_object_terms( $id, 'area' );
	$areas = is_array( $areas ) ? $areas : array();
	usort( $areas, static fn( $a, $b ): int => (int) ( 0 === (int) $a->parent ) <=> (int) ( 0 === (int) $b->parent ) );
	$cats   = wp_get_object_terms( $id, 'practice', array( 'fields' => 'names' ) );
	$review = (string) get_post_meta( $id, B\META_REVIEW, true );
	return array(
		'id'            => $id,
		'name'          => html_entity_decode( get_the_title( $id ), ENT_QUOTES, 'UTF-8' ),
		'suburb'        => $areas ? html_entity_decode( $areas[0]->name, ENT_QUOTES, 'UTF-8' ) : '',
		'category'      => is_array( $cats ) ? html_entity_decode( implode( '; ', array_slice( $cats, 0, 2 ) ), ENT_QUOTES, 'UTF-8' ) : '',
		'website'       => (string) get_post_meta( $id, 'website', true ),
		'status'        => (string) ( $r['status'] ?? '' ),
		'provider'      => B\label( (string) ( $r['provider'] ?? '' ) ),
		'booking_mode'  => 'approved' === $review || 'existing' === $review ? 'external' : 'unknown',
		'booking_url'   => (string) ( $r['booking_url'] ?? '' ),
		'live_link'     => (string) get_post_meta( $id, 'booking_url', true ),
		'evidence_url'  => (string) ( $r['evidence_url'] ?? '' ),
		'evidence'      => (string) ( $r['evidence'] ?? '' ),
		'confidence'    => (string) ( $r['confidence'] ?? '' ),
		'checked'       => (string) ( $r['checked_at'] ?? '' ),
		'review'        => $review,
		'verified'      => (string) ( $r['reviewed']['at'] ?? '' ),
		'partner'       => (string) get_post_meta( $id, B\META_PARTNER, true ) ?: 'uncontacted',
	);
}

/** @param array<int, array<string, mixed>> $rows */
function write_csv( string $file, array $rows ): void {
	$fh = fopen( $file, 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	if ( ! $fh ) {
		\WP_CLI::error( 'Cannot write ' . $file );
	}
	csv_to( $fh, $rows );
	fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions
}

/**
 * @param resource                         $fh
 * @param array<int, array<string, mixed>> $rows
 */
function csv_to( $fh, array $rows ): void {
	$head = $rows ? array_keys( $rows[0] ) : array_keys( row( 0, array() ) );
	fputcsv( $fh, $head );
	foreach ( $rows as $r ) {
		// A leading = + - @ would be read as a formula by spreadsheet apps.
		fputcsv( $fh, array_map( static fn( $v ): string => preg_match( '#^[=+\-@\t\r]#', (string) $v ) ? "'" . $v : (string) $v, $r ) );
	}
}

/* --------------------------------------------------------------- fixtures */

/** @return array<string, array{pages: array, expect: array}> */
function fixtures(): array {
	$page = static fn( string $body, string $url = 'https://example-studio.com.au/' ): array => array( 'url' => $url, 'html' => '<html><body>' . $body . '</body></html>' );
	return array(
		'fresha book-now link'      => array(
			'pages'  => array( $page( '<a href="https://www.fresha.com/book-now/sage-abc123/services?lid=1">Book now</a>' ) ),
			'expect' => array( 'status' => 'provider', 'provider' => 'fresha', 'confidence' => 'high', 'booking_url' => 'https://www.fresha.com/book-now/sage-abc123/services?lid=1' ),
		),
		'fresha marketing link only' => array(
			'pages'  => array( $page( '<a href="https://www.fresha.com/for-business">Powered by Fresha</a>' ) ),
			'expect' => array( 'status' => 'none', 'provider' => '' ),
		),
		'mindbody widget script'    => array(
			'pages'  => array( $page( '<script src="https://widgets.mindbodyonline.com/javascripts/healcode.js"></script><healcode-widget data-type="schedules"></healcode-widget>' ) ),
			'expect' => array( 'status' => 'provider', 'provider' => 'mindbody', 'confidence' => 'high' ),
		),
		'square appointments'       => array(
			'pages'  => array( $page( '<a class="btn" href="https://squareup.com/appointments/book/abc/LXYZ/start">Book an appointment</a>' ) ),
			'expect' => array( 'status' => 'provider', 'provider' => 'square', 'confidence' => 'high' ),
		),
		'square shop is not booking' => array(
			'pages'  => array( $page( '<a href="https://squareup.com/au/en/point-of-sale">Square</a>' ) ),
			'expect' => array( 'status' => 'none' ),
		),
		'calendly embed iframe'     => array(
			'pages'  => array( $page( '<iframe src="https://calendly.com/jane-reiki/60min"></iframe>' ) ),
			'expect' => array( 'status' => 'provider', 'provider' => 'calendly', 'confidence' => 'high', 'booking_url' => 'https://calendly.com/jane-reiki/60min' ),
		),
		'cliniko bookings'          => array(
			'pages'  => array( $page( '<a href="https://perth-physio.au1.cliniko.com/bookings">Book online</a>' ) ),
			'expect' => array( 'status' => 'provider', 'provider' => 'cliniko', 'confidence' => 'high' ),
		),
		'acuity as.me short link'   => array(
			'pages'  => array( $page( '<a href="https://lightandsound.as.me/">Schedule a session</a>' ) ),
			'expect' => array( 'status' => 'provider', 'provider' => 'acuity', 'confidence' => 'high' ),
		),
		'bookly on own site'        => array(
			'pages'  => array( $page( '<div class="bookly-form" data-form_id="x"></div>', 'https://example-studio.com.au/book/' ) ),
			'expect' => array( 'status' => 'provider', 'provider' => 'bookly', 'booking_url' => 'https://example-studio.com.au/book/' ),
		),
		'call to book'              => array(
			'pages'  => array( $page( '<p>Sessions are 60 minutes. Please call us to book an appointment on 08 9000 0000.</p>' ) ),
			'expect' => array( 'status' => 'contact', 'confidence' => 'medium' ),
		),
		'book button is tel link'   => array(
			'pages'  => array( $page( '<a href="tel:0890000000">Book now</a>' ) ),
			'expect' => array( 'status' => 'contact', 'confidence' => 'high' ),
		),
		'by appointment only'       => array(
			'pages'  => array( $page( '<p>Open by appointment only.</p>' ) ),
			'expect' => array( 'status' => 'contact' ),
		),
		'nothing at all'            => array(
			'pages'  => array( $page( '<h1>Welcome</h1><p>We love wellness.</p><a href="/about">About</a>' ) ),
			'expect' => array( 'status' => 'none', 'provider' => '' ),
		),
		'text mention without link' => array(
			'pages'  => array( $page( '<p>You can book your appointments through Fresha.</p>' ) ),
			'expect' => array( 'status' => 'unknown', 'provider' => 'fresha', 'confidence' => 'low' ),
		),
		'link beats text mention'   => array(
			'pages'  => array( $page( '<p>Call to book.</p><a href="https://bookings.gettimely.com/studio/book">Book online</a>' ) ),
			'expect' => array( 'status' => 'provider', 'provider' => 'timely', 'confidence' => 'high' ),
		),
		'tracking stripped from link' => array(
			'pages'  => array( $page( '<a href="https://momence.com/u/studio-x?gad_source=1&amp;gclid=abc&amp;tab=classes">BOOK NOW</a>' ) ),
			'expect' => array( 'status' => 'provider', 'provider' => 'momence', 'booking_url' => 'https://momence.com/u/studio-x?tab=classes' ),
		),
		'no pages is unknown'       => array(
			'pages'  => array(),
			'expect' => array( 'status' => 'unknown' ),
		),
	);
}
