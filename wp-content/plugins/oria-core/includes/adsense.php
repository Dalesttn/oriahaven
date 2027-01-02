<?php
/**
 * Google AdSense loader, printed in <head>.
 *
 * Live site only, and never for logged-in users: Dale and listing owners
 * clicking ads on their own pages counts as invalid traffic to Google.
 *
 * Two ad spots inside long journal articles, always between sections, at
 * fixed sizes so nothing on the page moves. They stay off until the
 * "Show ads in journal articles" box is ticked under Settings > General
 * (an unapproved site would only show gaps). Admins can see where they go
 * by adding ?ad-preview=1 to an article. Auto ads should stay off in the
 * AdSense account, or Google adds its own on top.
 */

declare(strict_types=1);

namespace Oria\Core\AdSense;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const CLIENT = 'ca-pub-7222571392267259';
const HOST   = 'oriahaven.com.au';

/** Private pages: the account area, and sign-up links that carry a key in the address. */
const SKIP = array( 'my-oria', 'listing-ready' );

const OPTION = 'oria_adsense_journal';

/** Ad units in the AdSense account, in reading order. */
const SLOTS = array( '5783855153', '5872465006' );

/** Articles shorter than this carry no ads; the second needs a longer read. */
const MIN_WORDS    = 1200;
const SECOND_WORDS = 1450;

/** Articles Google restricts ads on (prescription medicines). */
const NO_ADS = array( 'are-peptides-legal-in-australia' );

function bootstrap(): void {
	add_action( 'wp_head', __NAMESPACE__ . '\snippet', 2 );
	add_action( 'admin_init', __NAMESPACE__ . '\settings', 20 );
	add_filter( 'the_content', __NAMESPACE__ . '\place', 30 );
}

function settings(): void {
	register_setting( 'general', OPTION, array( 'type' => 'boolean', 'sanitize_callback' => static fn( $v ): string => $v ? '1' : '', 'default' => '' ) );
	add_settings_field(
		OPTION,
		__( 'Google ads', 'oria' ),
		static function (): void {
			printf(
				'<label><input type="checkbox" name="%1$s" value="1" %2$s> %3$s</label><p class="description">%4$s</p>',
				esc_attr( OPTION ),
				checked( (string) get_option( OPTION, '' ), '1', false ),
				esc_html__( 'Show ads in journal articles', 'oria' ),
				esc_html__( 'Turn this on once Google has approved the site in AdSense. To see where the ads go, add ?ad-preview=1 to an article address while logged in.', 'oria' )
			);
		},
		'general',
		'oria_settings'
	);
}

/** Grey boxes instead of ads: for an admin who asks, and on staging. */
function preview(): bool {
	return ( isset( $_GET['ad-preview'] ) && current_user_can( 'manage_options' ) ) // phpcs:ignore WordPress.Security.NonceVerification
		|| str_starts_with( (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST ), 'stage.' );
}

/**
 * Which section headings get an ad above them (0 is the first heading).
 *
 * The first goes above the third heading, once the reader is settled. The
 * second goes about two thirds down, at least three sections later, and
 * never above the last section.
 *
 * @return list<int>
 */
function spots( int $words, int $sections ): array {
	if ( $words < MIN_WORDS || $sections < 5 ) {
		return array();
	}
	$second = max( 5, (int) round( $sections * 0.7 ) );
	return $words >= SECOND_WORDS && $second <= $sections - 2 ? array( 2, $second ) : array( 2 );
}

function place( string $html ): string {
	if ( ! is_singular( 'post' ) || ! in_the_loop() || ! is_main_query() || is_feed()
		|| in_array( (string) get_post_field( 'post_name' ), NO_ADS, true ) ) {
		return $html;
	}
	$preview = preview();
	if ( ! $preview && ( ! get_option( OPTION ) || ! may_show() ) ) {
		return $html;
	}
	$parts = preg_split( '/(?=<h2[\s>])/', $html );
	if ( ! is_array( $parts ) ) {
		return $html;
	}
	$words = str_word_count( wp_strip_all_tags( $html ) );
	foreach ( spots( $words, count( $parts ) - 1 ) as $i => $heading ) {
		$parts[ $heading + 1 ] = unit( SLOTS[ $i ], $preview ) . $parts[ $heading + 1 ];
	}
	return implode( '', $parts );
}

function unit( string $slot, bool $preview ): string {
	$label = '<span class="gad__label">' . esc_html__( 'Advertisement', 'oria' ) . '</span>';
	if ( $preview ) {
		return '<aside class="gad gad--preview">' . $label . '<span class="gad__box">' . esc_html__( 'Ad goes here', 'oria' ) . '</span></aside>';
	}
	// Hides the whole spot if an ad blocker stopped Google's code loading.
	return '<aside class="gad">' . $label
		. '<ins class="adsbygoogle gad__box" data-ad-client="' . esc_attr( CLIENT ) . '" data-ad-slot="' . esc_attr( $slot ) . '"></ins>'
		. '<script>(adsbygoogle=window.adsbygoogle||[]).push({});'
		. '(function(a){window.addEventListener("load",function(){setTimeout(function(){if(!a.querySelector("ins").hasAttribute("data-adsbygoogle-status"))a.hidden=true;},3000);});})(document.currentScript.parentNode);</script></aside>';
}

function may_show(): bool {
	if ( is_user_logged_in() || HOST !== strtolower( (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST ) ) ) {
		return false;
	}
	$path  = (string) wp_parse_url( (string) ( $_SERVER['REQUEST_URI'] ?? '/' ), PHP_URL_PATH ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
	$first = explode( '/', trim( $path, '/' ) )[0];
	return ! in_array( $first, SKIP, true );
}

function snippet(): void {
	if ( ! may_show() ) {
		return;
	}
	printf(
		'<script async src="https://pagead2.googlesyndication.com/pagead/js/adsbygoogle.js?client=%s" crossorigin="anonymous"></script>' . "\n", // phpcs:ignore WordPress.WP.EnqueuedResources
		esc_attr( CLIENT )
	);
}
