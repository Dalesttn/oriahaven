<?php
/**
 * Bookings, Phase 1: what we know about how each listing takes bookings.
 *
 * Brief: New Design/Oria_Haven_Booking_Platform_Claude_Code.md (8 Dec 2026).
 * Phase 1 is directory enrichment only -- no calendar, no payments, no
 * email. Three parts:
 *
 *   - this file: the record kept per listing, the provider signatures and
 *     detect(), which turns fetched HTML into a classification with
 *     evidence. detect() is pure (no network, no database) so it can be
 *     tested on fixtures: `wp oria booking-audit selftest`.
 *   - bookings-cli.php: `wp oria booking-audit`, the polite crawler.
 *   - hub-bookings.php: the review screen in the Oria hub.
 *
 * Rules the code keeps:
 *
 *   - Audit findings live in private (underscored) meta, never in ACF
 *     fields, REST or page output. Nothing public changes until a person
 *     approves a link on the review screen.
 *   - The public `booking_url` field is never overwritten: if a listing
 *     already has one (owner-set or imported), approval leaves it alone.
 *   - Absence of a widget is not proof of no software. The statuses say
 *     "no booking method found", never "doesn't use software".
 *   - Public booking buttons only change behind the `public_cta` flag,
 *     which is off by default.
 *
 * @package Oria\Core
 */

declare(strict_types=1);

namespace Oria\Core\Bookings;

use Oria\Core\PostTypes;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const META          = '_oria_bk';          // array: the latest audit, evidence and history.
const META_STATUS   = '_oria_bk_status';   // provider|contact|none|unknown (flat, for counting).
const META_PROVIDER = '_oria_bk_provider'; // provider key, or ''.
const META_CONF     = '_oria_bk_conf';     // high|medium|low.
const META_REVIEW   = '_oria_bk_review';   // pending|approved|rejected|existing.
const META_PARTNER  = '_oria_bk_partner';  // see PARTNER.
const META_NOTES    = '_oria_bk_notes';    // admin notes, plain text.
const FLAGS         = 'oria_bookings_flags';
const COUNTS        = 'oria_bk_counts';

const STATUSES = array(
	'provider' => 'Provider found',
	'contact'  => 'Contact-based booking',
	'none'     => 'No booking method found',
	'unknown'  => 'Unknown',
);

const PARTNER = array(
	'uncontacted'    => 'Not contacted',
	'contacted'      => 'Contacted',
	'interested'     => 'Interested',
	'pilot'          => 'Pilot',
	'active'         => 'Active partner',
	'declined'       => 'Declined',
	'do-not-contact' => 'Do not contact',
);

function bootstrap(): void {
	// Nothing public is hooked here: the listing template asks cta() itself.
	foreach ( array( 'updated_post_meta', 'added_post_meta', 'deleted_post_meta' ) as $hook ) {
		add_action( $hook, __NAMESPACE__ . '\maybe_forget', 10, 3 );
	}
}

/* ------------------------------------------------------------------ flags */

/** @return array{admin: bool, public_cta: bool} */
function flags(): array {
	$f = get_option( FLAGS, array() );
	$f = is_array( $f ) ? $f : array();
	return array(
		'admin'      => (bool) ( $f['admin'] ?? true ),
		'public_cta' => (bool) ( $f['public_cta'] ?? false ),
	);
}

function flag( string $name ): bool {
	return (bool) ( flags()[ $name ] ?? false );
}

function set_flag( string $name, bool $on ): void {
	$f          = flags();
	$f[ $name ] = $on;
	update_option( FLAGS, $f, false );
}

/* -------------------------------------------------------------- providers */

/**
 * Known booking tools.
 *
 * hosts: a match on any of these (host or subdomain) in a link, frame or
 * script. paths: when set, the URL must also match this pattern -- Square
 * and Mindbody have marketing pages on the same domains as booking pages.
 * html: raw-markup signatures of tools that live on the business's own
 * site (WordPress plugins, Wix Bookings); the booking URL is then the page.
 *
 * @return array<string, array{label: string, hosts?: string[], paths?: string, html?: string, brief?: bool}>
 */
function providers(): array {
	return array(
		'fresha'      => array( 'label' => 'Fresha', 'hosts' => array( 'fresha.com' ), 'paths' => '#/(a|book-now|providers|lvp|p)/|widget\.fresha#i', 'brief' => true ),
		'mindbody'    => array( 'label' => 'Mindbody', 'hosts' => array( 'clients.mindbodyonline.com', 'brandedweb.mindbodyonline.com', 'widgets.mindbodyonline.com', 'mindbody.io', 'healcode.com' ), 'brief' => true ),
		'square'      => array( 'label' => 'Square', 'hosts' => array( 'squareup.com', 'square.site' ), 'paths' => '#/appointments|book\.squareup|square\.site#i', 'brief' => true ),
		'timely'      => array( 'label' => 'Timely', 'hosts' => array( 'gettimely.com' ), 'paths' => '#book(ings)?\.gettimely|/book#i', 'brief' => true ),
		'cliniko'     => array( 'label' => 'Cliniko', 'hosts' => array( 'cliniko.com' ), 'paths' => '#/bookings#i', 'brief' => true ),
		'halaxy'      => array( 'label' => 'Halaxy', 'hosts' => array( 'halaxy.com' ), 'paths' => '#/book|/profile/#i', 'brief' => true ),
		'acuity'      => array( 'label' => 'Acuity / Squarespace Scheduling', 'hosts' => array( 'acuityscheduling.com', 'as.me', 'squarespacescheduling.com' ), 'brief' => true ),
		'calendly'    => array( 'label' => 'Calendly', 'hosts' => array( 'calendly.com' ), 'brief' => true ),
		'simplybook'  => array( 'label' => 'SimplyBook.me', 'hosts' => array( 'simplybook.me', 'simplybook.it', 'simplybook.asia', 'simplybook.net' ), 'brief' => true ),
		'momence'     => array( 'label' => 'Momence', 'hosts' => array( 'momence.com' ), 'brief' => true ),
		'nookal'      => array( 'label' => 'Nookal', 'hosts' => array( 'nookal.com' ) ),
		'jane'        => array( 'label' => 'Jane', 'hosts' => array( 'janeapp.com' ) ),
		'setmore'     => array( 'label' => 'Setmore', 'hosts' => array( 'setmore.com' ) ),
		'vagaro'      => array( 'label' => 'Vagaro', 'hosts' => array( 'vagaro.com' ) ),
		'booksy'      => array( 'label' => 'Booksy', 'hosts' => array( 'booksy.com' ) ),
		'kitomba'     => array( 'label' => 'Kitomba', 'hosts' => array( 'kitomba.com', 'kitomba.net' ) ),
		'phorest'     => array( 'label' => 'Phorest', 'hosts' => array( 'phorest.com', 'phorest.me' ) ),
		'bookwhen'    => array( 'label' => 'Bookwhen', 'hosts' => array( 'bookwhen.com' ) ),
		'glofox'      => array( 'label' => 'Glofox', 'hosts' => array( 'glofox.com' ) ),
		'teamup'      => array( 'label' => 'TeamUp', 'hosts' => array( 'goteamup.com' ) ),
		'punchpass'   => array( 'label' => 'Punchpass', 'hosts' => array( 'punchpass.com' ) ),
		'zenoti'      => array( 'label' => 'Zenoti', 'hosts' => array( 'zenoti.com' ) ),
		'trybooking'  => array( 'label' => 'TryBooking', 'hosts' => array( 'trybooking.com' ) ),
		'wix'         => array( 'label' => 'Wix Bookings', 'html' => '#(?:/book-online|/service-page/|/booking-calendar/)[^"\']*["\'][^>]*>|wix-bookings#i' ),
		'bookly'      => array( 'label' => 'Bookly (on their site)', 'html' => '#bookly-form|/plugins/bookly-#i' ),
		'amelia'      => array( 'label' => 'Amelia (on their site)', 'html' => '#ameliabooking|amelia-app-booking#i' ),
		'latepoint'   => array( 'label' => 'LatePoint (on their site)', 'html' => '#latepoint-book-button|/plugins/latepoint/#i' ),
		'ssa'         => array( 'label' => 'Simply Schedule Appointments (on their site)', 'html' => '#simply-schedule-appointments|ssa_booking#i' ),
	);
}

function label( string $provider ): string {
	return (string) ( providers()[ $provider ]['label'] ?? ( '' === $provider ? '' : ucfirst( $provider ) ) );
}

/** The provider a URL belongs to, by host (and path where that matters). */
function provider_for_url( string $url ): string {
	$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
	if ( '' === $host ) {
		return '';
	}
	foreach ( providers() as $key => $p ) {
		foreach ( (array) ( $p['hosts'] ?? array() ) as $h ) {
			if ( $host === $h || str_ends_with( $host, '.' . $h ) ) {
				if ( ! empty( $p['paths'] ) && ! preg_match( $p['paths'], $url ) ) {
					continue;
				}
				return $key;
			}
		}
	}
	return '';
}

/* ----------------------------------------------------------------- detect */

/** Words that make a link a booking link. */
const BOOK_WORDS = '#\b(book|booking|bookings|appointment|appointments|schedule|reserve|availability|book now|book online)\b#i';

/**
 * Phrases that say "get in touch to book". Each is specific enough that a
 * match means the site tells people how to book, not just that it has a
 * phone number.
 */
const CONTACT_PHRASES = array(
	'#\b(call|phone|ring|text|sms|message|email|e-mail|contact|dm|enquire|inquire)\s+(us\s+|me\s+|now\s+)?(to|for)\s+(book|make\s+(a|an)\s+(booking|appointment)|an?\s+appointment|bookings?|appointments?)\b#i',
	'#\b(bookings?|appointments?)\s+(are\s+|can\s+be\s+)?(made\s+)?(by|via|through|over\s+the)\s+(phone|telephone|email|e-mail|text|sms|instagram|facebook|messenger|whatsapp|dm)\b#i',
	'#\bby\s+appointment\s+only\b#i',
	'#\b(to\s+book|for\s+bookings?|to\s+make\s+a\s+booking)[,:]?\s+(please\s+)?(call|phone|text|email|contact|message|dm)\b#i',
);

/**
 * Classify a site from the pages fetched from it.
 *
 * @param array<int, array{url: string, html: string}> $pages Home first.
 * @return array{status: string, provider: string, confidence: string, booking_url: string, evidence_url: string, evidence: string, evidence_type: string, others: string[], contact: string}
 */
function detect( array $pages ): array {
	$hits    = array(); // provider => list of evidence.
	$contact = array();

	foreach ( $pages as $page ) {
		$url  = (string) $page['url'];
		$html = (string) $page['html'];

		// 1. Links.
		if ( preg_match_all( '#<a\b([^>]*)>(.*?)</a>#is', $html, $mm, PREG_SET_ORDER ) ) {
			foreach ( $mm as $a ) {
				if ( ! preg_match( '#\bhref\s*=\s*["\']([^"\']+)["\']#i', $a[1], $h ) ) {
					continue;
				}
				$href  = trim( html_entity_decode( $h[1], ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
				$extra = preg_match( '#\b(?:aria-label|title)\s*=\s*["\']([^"\']+)["\']#i', $a[1], $t ) ? ' ' . $t[1] : '';
				$text  = trim( (string) preg_replace( '#\s+#', ' ', wp_strip_all_tags( $a[2] ) . $extra ) );
				$bookish = (bool) preg_match( BOOK_WORDS, $text );

				if ( preg_match( '#^(tel|mailto|sms):#i', $href ) || preg_match( '#^https?://(wa\.me|api\.whatsapp\.com|m\.me|ig\.me)/#i', $href ) ) {
					if ( $bookish ) {
						$contact[] = array( 'url' => $url, 'text' => 'Booking link opens ' . strtolower( (string) strtok( $href, ':' ) ) . ': "' . mb_substr( $text, 0, 60 ) . '"', 'strong' => true );
					}
					continue;
				}
				$abs = absolute( $href, $url );
				$p   = provider_for_url( $abs );
				if ( '' !== $p ) {
					$hits[ $p ][] = array(
						'url'    => $url,
						'link'   => $abs,
						'type'   => 'link',
						'score'  => $bookish ? 3 : 2,
						'text'   => 'Link "' . ( '' !== $text ? mb_substr( $text, 0, 60 ) : '(no text)' ) . '" to ' . (string) wp_parse_url( $abs, PHP_URL_HOST ),
					);
				}
			}
		}

		// 2. Embedded widgets: iframes and scripts.
		if ( preg_match_all( '#<(iframe|script)\b[^>]*\b(?:data-)?src\s*=\s*["\']([^"\']+)["\']#i', $html, $mm, PREG_SET_ORDER ) ) {
			foreach ( $mm as $m ) {
				$src = absolute( html_entity_decode( $m[2], ENT_QUOTES, 'UTF-8' ), $url );
				$p   = provider_for_url( $src );
				if ( '' === $p ) {
					// Widget scripts often sit on the bare domain without a booking path.
					$p = provider_for_url_loose( $src );
				}
				if ( '' !== $p ) {
					$hits[ $p ][] = array(
						'url'   => $url,
						'link'  => 'iframe' === strtolower( $m[1] ) ? $src : $url,
						'type'  => 'widget',
						'score' => 3,
						'text'  => ucfirst( strtolower( $m[1] ) ) . ' from ' . (string) wp_parse_url( $src, PHP_URL_HOST ) . ' embedded on the page',
					);
				}
			}
		}

		// 3. Tools that live on their own site.
		foreach ( providers() as $key => $p ) {
			if ( ! empty( $p['html'] ) && preg_match( $p['html'], $html ) ) {
				$link = $url;
				if ( 'wix' === $key && preg_match( '#href=["\']([^"\']*(?:/book-online|/service-page/|/booking-calendar/)[^"\']*)#i', $html, $w ) ) {
					$link = absolute( html_entity_decode( $w[1], ENT_QUOTES, 'UTF-8' ), $url );
				}
				$hits[ $key ][] = array( 'url' => $url, 'link' => $link, 'type' => 'on-site', 'score' => 3, 'text' => $p['label'] . ' found in the page markup' );
			}
		}

		// 4. Contact-to-book wording in the visible text.
		$text = visible_text( $html );
		foreach ( CONTACT_PHRASES as $re ) {
			if ( preg_match( $re, $text, $m, PREG_OFFSET_CAPTURE ) ) {
				// The offset is in bytes: cut by bytes on character boundaries.
				$at        = max( 0, (int) $m[0][1] - 40 );
				$contact[] = array( 'url' => $url, 'text' => 'Says: "…' . trim( mb_strcut( $text, $at, 160, 'UTF-8' ) ) . '…"', 'strong' => false );
				break;
			}
		}
		// A named provider in the text without a link ("book through Fresha").
		foreach ( providers() as $key => $p ) {
			// Brief-listed tools only, and the name must be capitalised: "Jane" and "timely" are ordinary words.
			if ( ! empty( $p['brief'] ) && preg_match( '#\b(book|booking|bookings|appointments?)\b[^.]{0,40}\b(?-i:' . preg_quote( explode( ' ', $p['label'] )[0], '#' ) . ')\b#i', $text ) ) {
				$hits[ $key ][] = array( 'url' => $url, 'link' => '', 'type' => 'text', 'score' => 1, 'text' => 'The text mentions booking with ' . $p['label'] . ' but no link was found' );
			}
		}
	}

	$out = array(
		'status'        => 'none',
		'provider'      => '',
		'confidence'    => 'low',
		'booking_url'   => '',
		'evidence_url'  => '',
		'evidence'      => '',
		'evidence_type' => '',
		'others'        => array(),
		'contact'       => '',
	);
	if ( ! $pages ) {
		$out['status'] = 'unknown';
		return $out;
	}

	if ( $hits ) {
		// Strongest single piece of evidence wins; ties go to more mentions.
		uasort(
			$hits,
			static function ( array $a, array $b ): int {
				$sa = max( array_column( $a, 'score' ) );
				$sb = max( array_column( $b, 'score' ) );
				return $sb <=> $sa ?: count( $b ) <=> count( $a );
			}
		);
		$provider = (string) array_key_first( $hits );
		$list     = $hits[ $provider ];
		usort( $list, static fn( array $a, array $b ): int => $b['score'] <=> $a['score'] );
		$best = $list[0];
		$link = '';
		foreach ( $list as $e ) {
			if ( '' !== $e['link'] && 'link' === $e['type'] ) {
				$link = $e['link'];
				break;
			}
		}
		$link = clean_link( '' !== $link ? $link : (string) $best['link'] );

		$out['status']        = 'provider';
		$out['provider']      = $provider;
		$out['confidence']    = 3 === $best['score'] ? 'high' : ( 2 === $best['score'] ? 'medium' : 'low' );
		$out['booking_url']   = $link;
		$out['evidence_url']  = (string) $best['url'];
		$out['evidence']      = (string) $best['text'];
		$out['evidence_type'] = (string) $best['type'];
		$out['others']        = array_values( array_diff( array_keys( $hits ), array( $provider ) ) );
		// A text mention alone is a lead, not a finding.
		if ( 'text' === $best['type'] ) {
			$out['status'] = $contact ? 'contact' : 'unknown';
		}
	}
	if ( $contact ) {
		usort( $contact, static fn( array $a, array $b ): int => (int) $b['strong'] <=> (int) $a['strong'] );
		$out['contact'] = (string) $contact[0]['text'];
		if ( 'provider' !== $out['status'] ) {
			$out['status']        = 'contact';
			$out['confidence']    = $contact[0]['strong'] ? 'high' : 'medium';
			$out['evidence_url']  = (string) $contact[0]['url'];
			$out['evidence']      = (string) $contact[0]['text'] . ( '' !== $out['evidence'] ? ' · ' . $out['evidence'] : '' );
			$out['evidence_type'] = 'contact';
		}
	}
	if ( 'none' === $out['status'] ) {
		$out['evidence'] = sprintf( 'No booking tool or booking instructions on the %d page(s) checked', count( $pages ) );
	}
	return $out;
}

/** Hosts alone, for widget scripts that load from a provider's root. */
function provider_for_url_loose( string $url ): string {
	$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
	foreach ( array( 'widget.fresha.com' => 'fresha', 'assets.calendly.com' => 'calendly', 'embed.acuityscheduling.com' => 'acuity', 'widgets.healcode.com' => 'mindbody', 'widgets.mindbodyonline.com' => 'mindbody', 'widget.simplybook.me' => 'simplybook', 'widget.simplybook.it' => 'simplybook', 'momence.com' => 'momence', 'book.gettimely.com' => 'timely' ) as $h => $p ) {
		if ( $host === $h || str_ends_with( $host, '.' . $h ) ) {
			return $p;
		}
	}
	return '';
}

/** Drop ad and campaign tracking a business's own link picked up (gclid, gad_*, utm_*, fbclid…). */
function clean_link( string $url ): string {
	$q = (string) wp_parse_url( $url, PHP_URL_QUERY );
	if ( '' === $q ) {
		return $url;
	}
	parse_str( $q, $args );
	$drop = array_filter( array_keys( $args ), static fn( $k ): bool => (bool) preg_match( '#^(utm_|gad_|gclid|gbraid|wbraid|fbclid|msclkid|_ga|_gl|mc_cid|mc_eid)#i', (string) $k ) );
	return $drop ? (string) remove_query_arg( $drop, $url ) : $url;
}

function absolute( string $href, string $base ): string {
	if ( str_starts_with( $href, '//' ) ) {
		return 'https:' . $href;
	}
	return class_exists( '\WP_Http' ) ? (string) \WP_Http::make_absolute_url( $href, $base ) : $href;
}

function visible_text( string $html ): string {
	// Older sites still send Windows-1252; quoted evidence should read cleanly.
	if ( ! mb_check_encoding( $html, 'UTF-8' ) ) {
		$html = (string) mb_convert_encoding( $html, 'UTF-8', 'Windows-1252' );
	}
	$body = (string) preg_replace( '#<(script|style|noscript|svg|template|head)\b[^>]*>.*?</\1>#is', ' ', $html );
	$body = html_entity_decode( wp_strip_all_tags( $body ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	return trim( (string) preg_replace( '#\s+#u', ' ', str_replace( "\xc2\xa0", ' ', $body ) ) );
}

/* ----------------------------------------------------------------- record */

/** @return array<string, mixed> */
function get( int $id ): array {
	$r = get_post_meta( $id, META, true );
	return is_array( $r ) ? $r : array();
}

/**
 * Store one audit result. Never touches the public booking_url field.
 *
 * @param array<string, mixed> $found detect() output plus 'pages', 'note'.
 */
function record( int $id, array $found ): void {
	$prev     = get( $id );
	$existing = (string) get_post_meta( $id, 'booking_url', true );
	$history  = (array) ( $prev['history'] ?? array() );
	if ( ! empty( $prev['checked_at'] ) ) {
		array_unshift( $history, array_intersect_key( $prev, array_flip( array( 'checked_at', 'status', 'provider', 'confidence', 'booking_url' ) ) ) );
	}
	$row = array_merge(
		$found,
		array(
			'checked_at' => gmdate( 'c' ),
			'existing'   => $existing,
			'history'    => array_slice( $history, 0, 5 ),
			'reviewed'   => $prev['reviewed'] ?? array(),
		)
	);

	// Review state: a decision already made on the same link stands.
	$review = (string) get_post_meta( $id, META_REVIEW, true );
	if ( '' !== $existing ) {
		$review = 'existing';
	} elseif ( 'provider' !== $found['status'] ) {
		$review = '';
	} elseif ( ! in_array( $review, array( 'approved', 'rejected' ), true ) || ( $prev['booking_url'] ?? '' ) !== $found['booking_url'] ) {
		$review = 'pending';
	}

	update_post_meta( $id, META, $row );
	update_post_meta( $id, META_STATUS, (string) $found['status'] );
	update_post_meta( $id, META_PROVIDER, (string) $found['provider'] );
	update_post_meta( $id, META_CONF, (string) $found['confidence'] );
	update_post_meta( $id, META_REVIEW, $review );
	if ( '' === (string) get_post_meta( $id, META_PARTNER, true ) ) {
		update_post_meta( $id, META_PARTNER, 'uncontacted' );
	}
	forget();
}

/**
 * Approve a found link: it becomes the listing's public booking link, but
 * only if the listing has none. Returns 'approved', 'kept' (a link was
 * already there) or 'invalid'.
 */
function approve( int $id, string $url = '' ): string {
	$r   = get( $id );
	$url = '' !== $url ? $url : (string) ( $r['booking_url'] ?? '' );
	$url = esc_url_raw( trim( $url ), array( 'https', 'http' ) );
	if ( '' === $url || ! wp_http_validate_url( $url ) ) {
		return 'invalid';
	}
	// Prefer https where the provider serves it.
	if ( str_starts_with( $url, 'http://' ) && '' !== provider_for_url( $url ) ) {
		$url = 'https://' . substr( $url, 7 );
	}
	$r['reviewed'] = array( 'by' => get_current_user_id(), 'at' => gmdate( 'c' ), 'decision' => 'approved', 'url' => $url );
	update_post_meta( $id, META, $r );

	if ( '' !== (string) get_post_meta( $id, 'booking_url', true ) ) {
		update_post_meta( $id, META_REVIEW, 'existing' );
		forget();
		return 'kept';
	}
	if ( function_exists( 'update_field' ) ) {
		update_field( 'field_oria_booking_url', $url, $id );
	} else {
		update_post_meta( $id, 'booking_url', $url );
	}
	update_post_meta( $id, META_REVIEW, 'approved' );
	update_post_meta( $id, META_PROVIDER, provider_for_url( $url ) ?: (string) ( $r['provider'] ?? '' ) );
	note( $id, 'Booking link approved: ' . $url );
	clean_post_cache( $id );
	do_action( 'litespeed_purge_post', $id );
	forget();
	return 'approved';
}

function reject( int $id ): void {
	$r             = get( $id );
	$r['reviewed'] = array( 'by' => get_current_user_id(), 'at' => gmdate( 'c' ), 'decision' => 'rejected', 'url' => (string) ( $r['booking_url'] ?? '' ) );
	update_post_meta( $id, META, $r );
	update_post_meta( $id, META_REVIEW, 'rejected' );
	forget();
}

function set_partner( int $id, string $status ): bool {
	if ( ! isset( PARTNER[ $status ] ) ) {
		return false;
	}
	update_post_meta( $id, META_PARTNER, $status );
	forget();
	return true;
}

function note( int $id, string $text ): void {
	if ( function_exists( '\Oria\Core\Audit\note' ) ) {
		\Oria\Core\Audit\note( $id, $text );
	}
}

/* ----------------------------------------------------------------- counts */

/** @return array<string, int> */
function counts(): array {
	$c = get_transient( COUNTS );
	if ( is_array( $c ) ) {
		return $c;
	}
	global $wpdb;
	$base = "FROM {$wpdb->posts} p LEFT JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = %s WHERE p.post_type = %s AND p.post_status = 'publish'";
	$c    = array( 'live' => 0, 'audited' => 0, 'todo' => 0 );
	// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT IFNULL(m.meta_value, '') v, COUNT(*) n {$base} GROUP BY v", META_STATUS, PostTypes\LISTING ) ) as $r ) {
		$c['live'] += (int) $r->n;
		if ( '' === $r->v ) {
			$c['todo'] += (int) $r->n;
		} else {
			$c[ $r->v ]  = (int) $r->n;
			$c['audited'] += (int) $r->n;
		}
	}
	foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT IFNULL(m.meta_value, '') v, COUNT(*) n {$base} GROUP BY v", META_REVIEW, PostTypes\LISTING ) ) as $r ) {
		$c[ 'review_' . ( '' === $r->v ? 'none' : $r->v ) ] = (int) $r->n;
	}
	foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT IFNULL(m.meta_value, '') v, COUNT(*) n {$base} GROUP BY v", META_PARTNER, PostTypes\LISTING ) ) as $r ) {
		$c[ 'partner_' . ( '' === $r->v ? 'uncontacted' : $r->v ) ] = ( $c[ 'partner_' . ( '' === $r->v ? 'uncontacted' : $r->v ) ] ?? 0 ) + (int) $r->n;
	}
	$c['has_link'] = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} p JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = 'booking_url' AND m.meta_value <> '' WHERE p.post_type = %s AND p.post_status = 'publish'", PostTypes\LISTING ) );
	// phpcs:enable
	set_transient( COUNTS, $c, 10 * MINUTE_IN_SECONDS );
	return $c;
}

function forget(): void {
	delete_transient( COUNTS );
	delete_transient( 'oria_hub_attention' );
}

/** Any change to a booking key or the public link resets the counts. */
function maybe_forget( $meta_id, $object_id, $key ): void {
	if ( is_string( $key ) && ( 'booking_url' === $key || str_starts_with( $key, '_oria_bk' ) ) ) {
		delete_transient( COUNTS );
	}
}

/* -------------------------------------------------------------------- cta */

/**
 * The listing page's booking button, when the public flag is on.
 *
 * Phase 1 has one real button: "Book online" to a link a person has
 * approved (or that the listing already had). Provider links go out
 * without UTM tags -- some booking widgets reject unknown parameters, and
 * the brief asks for UTMs only where the provider is fine with them.
 *
 * @return array{url: string, label: string, provider: string, via: string}|null
 */
function cta( int $id, string $utm_content = '' ): ?array {
	if ( ! flag( 'public_cta' ) ) {
		return null;
	}
	$url = trim( (string) get_post_meta( $id, 'booking_url', true ) );
	if ( '' === $url || ! wp_http_validate_url( $url ) ) {
		return null;
	}
	$provider = provider_for_url( $url );
	if ( '' === $provider && 'approved' === get_post_meta( $id, META_REVIEW, true ) ) {
		$provider = (string) get_post_meta( $id, META_PROVIDER, true );
	}
	if ( '' === $provider && function_exists( '\Oria\Theme\outbound' ) ) {
		$url = \Oria\Theme\outbound( $url, $utm_content );
	}
	return array(
		'url'      => $url,
		'label'    => __( 'Book online', 'oria' ),
		'provider' => $provider,
		'via'      => '' !== $provider ? sprintf( /* translators: %s: booking provider */ __( 'via %s', 'oria' ), label( $provider ) ) : (string) wp_parse_url( $url, PHP_URL_HOST ),
	);
}
