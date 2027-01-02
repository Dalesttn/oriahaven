<?php
/**
 * The one-off fee for a brand new listing (Dale, 2 Jan 2027).
 *
 * A business we do not list yet pays once to be added. A business we already
 * list claims its listing for nothing, whichever form it comes in through:
 * AutoList\as_claim() runs before any of this, so a claim never gets here.
 *
 * The order is: confirm the email address, pay, and only then does anybody
 * start on the listing. Until the money arrives the listing is Pending, is
 * in nobody's drafting queue and cannot be published (PublishGuard).
 *
 * One Stripe Payment Link, for a one-off A$15 including GST. We add
 * ?client_reference_id=L{id}-signup and Billing's signed webhook calls
 * paid(). Off until that link and the webhook secret are both saved, so the
 * site never asks for money it cannot take. Listings made before it was
 * switched on carry no fee and never will.
 *
 * @package OriaCore
 */

declare(strict_types=1);

namespace Oria\Core\SignupFee;

use Oria\Core\AutoList;
use Oria\Core\Billing;
use Oria\Core\PostTypes;
use Oria\Core\Signup;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Australian dollars, GST included. The Stripe link must charge the same. */
const PRICE = 15;

/** Listing meta. */
const STATE = '_oria_fee';      // due|paid|waived. Absent: no fee applies.
const INFO  = '_oria_fee_info'; // array: in, new, since, session, paid.

function bootstrap(): void {
	add_filter( 'oria_publish_missing', __NAMESPACE__ . '\publish_missing', 10, 2 );
	add_action( 'add_meta_boxes_' . PostTypes\LISTING, __NAMESPACE__ . '\metabox' );
	add_action( 'admin_post_oria_signup_fee', __NAMESPACE__ . '\admin_act' );
}

/** Whether new listings pay. */
function on(): bool {
	return '' !== link() && '' !== Billing\webhook_secret();
}

function link(): string {
	$url = Billing\opt( 'stripe_link_signup' );
	return 'buy.stripe.com' === wp_parse_url( $url, PHP_URL_HOST ) ? $url : '';
}

/** "$15" */
function price(): string {
	return '$' . PRICE;
}

function state( int $listing ): string {
	return (string) get_post_meta( $listing, STATE, true );
}

/** @return array<string, mixed> */
function info( int $listing ): array {
	$i = get_post_meta( $listing, INFO, true );
	return is_array( $i ) ? $i : array();
}

function pay_url( int $listing ): string {
	$base = link();
	if ( '' === $base ) {
		return '';
	}
	$args  = array( 'client_reference_id' => 'L' . $listing . '-signup' );
	$owner = get_userdata( (int) get_post_meta( $listing, 'claimed_by', true ) );
	if ( $owner && is_email( $owner->user_email ) ) {
		$args['prefilled_email'] = rawurlencode( $owner->user_email );
	}
	return add_query_arg( $args, $base );
}

/** Hold a new listing until it is paid for, and send the owner to pay. Never returns. */
function collect( int $listing, array $in, bool $is_new ): void {
	update_post_meta( $listing, INFO, array( 'in' => $in, 'new' => $is_new, 'since' => time() ) );
	update_post_meta( $listing, STATE, 'due' );
	pay_mail( $listing );
	wp_redirect( pay_url( $listing ) ); // phpcs:ignore WordPress.Security.SafeRedirect -- Stripe, checked in link().
	exit;
}

/** The way back for somebody who closed the payment page. */
function pay_mail( int $listing ): void {
	$owner = get_userdata( (int) get_post_meta( $listing, 'claimed_by', true ) );
	$url   = pay_url( $listing );
	if ( ! $owner || '' === $url ) {
		return;
	}
	$name = AutoList\plain_title( $listing );
	AutoList\send_mail(
		$owner->user_email,
		/* translators: %s: practice name */
		sprintf( __( 'Finish listing %s on Oria Haven', 'oria' ), $name ),
		__( 'One payment and we get started', 'oria' ),
		array(
			sprintf( /* translators: 1: practice, 2: price */ __( 'Thanks for confirming your email. Adding %1$s to Oria Haven costs %2$s including GST. You pay it once; there is no subscription.', 'oria' ), $name, price() ),
			__( 'If you have already paid, ignore this email. If not, this button takes you back to the payment page. We start on your listing as soon as it is paid.', 'oria' ),
		),
		$url,
		/* translators: %s: price */
		sprintf( __( 'Pay %s', 'oria' ), price() ),
		__( 'Payment is taken by Stripe; we never see your card details. If you have changed your mind, do nothing: you will not be charged and the listing will not go live.', 'oria' )
	);
}

/** Somebody signing up again with an unpaid listing waiting: send them the link. */
function remind( string $email ): bool {
	$user = get_user_by( 'email', $email );
	$due  = $user && on() ? get_posts( array( 'post_type' => PostTypes\LISTING, 'post_status' => 'pending', 'posts_per_page' => 1, 'fields' => 'ids', 'suppress_filters' => true, 'meta_query' => array( array( 'key' => STATE, 'value' => 'due' ), array( 'key' => 'claimed_by', 'value' => $user->ID ) ) ) ) : array(); // phpcs:ignore WordPress.DB.SlowDBQuery
	if ( ! $due ) {
		return false;
	}
	pay_mail( (int) $due[0] );
	return true;
}

/**
 * A finished Stripe checkout. Anything that is not our one-off fee, paid in
 * full, is left alone; money we cannot match to a listing is never silent.
 */
function paid( array $session ): void {
	if ( ! preg_match( '/^L(\d+)-signup$/', (string) ( $session['client_reference_id'] ?? '' ), $m ) ) {
		return;
	}
	$id      = (int) $m[1];
	$ref     = sanitize_text_field( (string) ( $session['id'] ?? '' ) );
	$correct = 'payment' === ( $session['mode'] ?? '' )
		&& 'aud' === strtolower( (string) ( $session['currency'] ?? '' ) )
		&& (int) ( $session['amount_total'] ?? 0 ) >= PRICE * 100;
	if ( $correct && 'paid' !== ( $session['payment_status'] ?? '' ) ) {
		return; // a slow payment method: Stripe calls again when it clears.
	}
	// The third argument makes this one-way: Stripe may send the same event twice, even at once.
	if ( $correct && 'pending' === get_post_status( $id ) && 'due' === state( $id ) && update_post_meta( $id, STATE, 'paid', 'due' ) ) {
		update_post_meta( $id, INFO, array_merge( info( $id ), array( 'session' => $ref, 'paid' => current_time( 'mysql' ) ) ) );
		\Oria\Core\Audit\note( $id, sprintf( /* translators: %s: price */ __( 'Sign-up fee of %s paid.', 'oria' ), price() ) );
		carry_on( $id );
		return;
	}
	if ( 'paid' === state( $id ) && $ref === (string) ( info( $id )['session'] ?? '' ) ) {
		return; // the same payment again.
	}
	AutoList\tell_admin(
		'A sign-up payment needs you',
		sprintf( "Stripe took a payment marked for listing %d, but it did not match an unpaid sign-up (wrong amount, paid twice, or the listing has gone). Nothing was changed. Check it, and refund it in Stripe if it should not have been taken.\n\nStripe reference: %s", $id, $ref )
	);
}

/** Paid or waived: the sign-up goes on exactly as it did when it was free. */
function carry_on( int $id ): void {
	$i     = info( $id );
	$in    = (array) ( $i['in'] ?? array() ) + array( 'practice_name' => AutoList\plain_title( $id ), 'account_name' => '', 'account_email' => '' );
	$owner = (int) get_post_meta( $id, 'claimed_by', true );
	if ( 'reading' === Signup\proceed( $id, $owner, $in, ! empty( $i['new'] ) ) ) {
		$user = get_userdata( $owner );
		if ( $user ) {
			Signup\send(
				$user->user_email,
				/* translators: %s: practice name */
				sprintf( __( 'We are working on your listing for %s', 'oria' ), (string) $in['practice_name'] ),
				__( 'You are all set', 'oria' ),
				'paid' === state( $id )
					? sprintf( /* translators: %s: price */ __( "Thank you, your %s payment has arrived. That is a one-off and there is nothing more to pay.\n\nWe will now put your listing together from your website and email you a private link to check it, usually within 24 hours. Nothing goes public until you approve it.\n\nThe Oria Haven team", 'oria' ), price() )
					: __( "There is nothing to pay for your listing.\n\nWe will now put it together from your website and email you a private link to check it, usually within 24 hours. Nothing goes public until you approve it.\n\nThe Oria Haven team", 'oria' )
			);
		}
	}
}

/* ------------------------------------------------------------- the admin */

function publish_missing( array $missing, int $listing ): array {
	if ( 'due' === state( $listing ) ) {
		$missing[] = sprintf( /* translators: %s: price */ __( 'the %s sign-up fee', 'oria' ), price() );
	}
	return $missing;
}

function metabox( \WP_Post $post ): void {
	if ( '' !== state( $post->ID ) ) {
		add_meta_box( 'oria-signup-fee', __( 'Sign-up fee', 'oria' ), __NAMESPACE__ . '\render_metabox', PostTypes\LISTING, 'side', 'high' );
	}
}

function render_metabox( \WP_Post $post ): void {
	$i    = info( $post->ID );
	$says = array(
		'due'    => sprintf( /* translators: %s: price */ __( 'Not paid yet (%s). Nothing happens to this listing until it is.', 'oria' ), price() ),
		'paid'   => sprintf( /* translators: 1: price, 2: date */ __( '%1$s paid, %2$s.', 'oria' ), price(), mysql2date( 'j M Y', (string) ( $i['paid'] ?? '' ) ) ),
		'waived' => __( 'Waived: this listing was added free.', 'oria' ),
	);
	echo '<p>' . esc_html( $says[ state( $post->ID ) ] ?? '' ) . '</p>';
	if ( 'due' === state( $post->ID ) ) {
		foreach ( array( 'resend' => __( 'Email the payment link again', 'oria' ), 'waive' => __( 'Waive the fee', 'oria' ) ) as $do => $label ) {
			echo '<p><a class="button" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=oria_signup_fee&do=' . $do . '&listing=' . $post->ID ), 'oria_signup_fee_' . $post->ID ) ) . '">' . esc_html( $label ) . '</a></p>';
		}
	}
}

function admin_act(): void {
	$id = (int) ( $_GET['listing'] ?? 0 );
	check_admin_referer( 'oria_signup_fee_' . $id );
	if ( ! current_user_can( 'manage_options' ) || 'due' !== state( $id ) ) {
		wp_die( esc_html__( 'Not allowed.', 'oria' ), 403 );
	}
	if ( 'resend' === ( $_GET['do'] ?? '' ) ) {
		pay_mail( $id );
	} elseif ( 'waive' === ( $_GET['do'] ?? '' ) && update_post_meta( $id, STATE, 'waived', 'due' ) ) {
		\Oria\Core\Audit\note( $id, __( 'Sign-up fee waived.', 'oria' ), get_current_user_id() );
		carry_on( $id );
	}
	wp_safe_redirect( admin_url( 'post.php?post=' . $id . '&action=edit' ) );
	exit;
}
