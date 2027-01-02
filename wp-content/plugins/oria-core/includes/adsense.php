<?php
/**
 * Google AdSense loader, printed in <head>.
 *
 * Live site only, and never for logged-in users: Dale and listing owners
 * clicking ads on their own pages counts as invalid traffic to Google.
 * Which ads show, and where, is controlled in the AdSense account.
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

function bootstrap(): void {
	add_action( 'wp_head', __NAMESPACE__ . '\snippet', 2 );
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
