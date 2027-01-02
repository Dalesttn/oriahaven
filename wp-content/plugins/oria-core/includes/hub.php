<?php
/**
 * The Oria Haven hub: one admin screen that answers "what needs me today?"
 * and gets to any part of the system in one click.
 *
 * The back of house grew to forty-odd screens across six menus (most of
 * them under Listings), which is fine for a system and hopeless for the
 * person running it. This page changes nothing about those screens. It is:
 *
 *  - the queues that wait on a human, with what is in them;
 *  - the handful of numbers worth a daily glance;
 *  - a find box (listings, events, people);
 *  - every screen, grouped by the job it does, with a type-to-filter box;
 *  - the switches that are easy to forget are off (outreach, billing...).
 *
 * Read-only: every action is a link to the screen that already does it.
 * A tile only shows when its screen exists on this install.
 */

declare(strict_types=1);

namespace Oria\Core\Hub;

use Oria\Core\PostTypes;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const SLUG = 'oria-hub';
const CAP  = 'manage_options';

function bootstrap(): void {
	add_action( 'admin_menu', __NAMESPACE__ . '\menu', 5 );
	add_action( 'admin_enqueue_scripts', __NAMESPACE__ . '\assets' );
	add_action( 'admin_bar_menu', __NAMESPACE__ . '\bar', 35 );
	add_filter( 'login_redirect', __NAMESPACE__ . '\land_here', 20, 3 );
	add_action( 'admin_post_oria_hub_act', __NAMESPACE__ . '\act' );
}

/* ---------------------------------------------------------------- actions */

/** A one-click decision's form: POST, nonce per item, optional confirm. */
function action_button( string $do, int $id, string $label, string $style = '', string $confirm = '', string $back = '' ): string {
	return sprintf(
		'<form method="post" action="%s" class="oh-act"%s><input type="hidden" name="action" value="oria_hub_act"><input type="hidden" name="do" value="%s"><input type="hidden" name="id" value="%d">%s%s<button type="submit" class="oh-btn oh-btn--sm%s">%s</button></form>',
		esc_url( admin_url( 'admin-post.php' ) ),
		'' !== $confirm ? ' data-confirm="' . esc_attr( $confirm ) . '"' : '',
		esc_attr( $do ),
		$id,
		'' !== $back ? '<input type="hidden" name="back" value="' . esc_attr( $back ) . '">' : '',
		wp_nonce_field( 'oria_hub_' . $do . '_' . $id, '_wpnonce', false, false ),
		'' !== $style ? ' oh-btn--' . esc_attr( $style ) : '',
		esc_html( $label )
	);
}

/**
 * The decisions the cards offer. Each does exactly what its own screen
 * does -- publishing is the ordinary publish (so a sign-up's owner gets the
 * "you're live" email), a claim goes through ClaimRequests\approve().
 */
function act(): void {
	$do = isset( $_POST['do'] ) ? sanitize_key( (string) $_POST['do'] ) : '';
	$id = isset( $_POST['id'] ) ? (int) $_POST['id'] : 0;
	if ( ! current_user_can( CAP ) ) {
		wp_die( esc_html__( 'Not allowed.', 'oria' ), 403 );
	}
	check_admin_referer( 'oria_hub_' . $do . '_' . $id );

	$post = get_post( $id );
	$done = 'error';

	if ( 'publish' === $do && $post && PostTypes\LISTING === $post->post_type && needs( $id ) ) {
		$done = 'held';
	} elseif ( 'publish' === $do && $post && in_array( $post->post_type, array( PostTypes\LISTING, PostTypes\EVENT ), true ) && 'pending' === $post->post_status ) {
		wp_update_post( array( 'ID' => $id, 'post_status' => 'publish' ) );
		$done = 'publish' === get_post_status( $id ) ? 'published' : 'held';
	} elseif ( in_array( $do, array( 'claim_approve', 'claim_decline' ), true ) && $post && 'oria_claim' === $post->post_type && 'pending' === (string) get_post_meta( $id, '_status', true ) ) {
		if ( 'claim_decline' === $do ) {
			update_post_meta( $id, '_status', 'declined' );
			$done = 'declined';
		} elseif ( function_exists( '\Oria\Core\ClaimRequests\approve' ) ) {
			$r    = \Oria\Core\ClaimRequests\approve( $id );
			$done = 'approved' === $r ? 'claimed' : $r;
		}
	}

	delete_transient( 'oria_hub_attention' );
	delete_transient( 'oria_hub_activity' );
	// Back to the screen the button was on: the hub, or the listings screen.
	$back = isset( $_POST['back'] ) ? sanitize_key( (string) $_POST['back'] ) : '';
	$to   = 'oria-listings' === $back && wp_get_referer() ? remove_query_arg( array( 'did', 'what' ), (string) wp_get_referer() ) : url();
	wp_safe_redirect( add_query_arg( array( 'did' => $done, 'what' => $id ), $to ) );
	exit;
}

/** What a listing still lacks before the publish guard will let it go live. @return string[] */
function needs( int $listing ): array {
	return function_exists( '\Oria\Core\PublishGuard\missing' ) ? (array) \Oria\Core\PublishGuard\missing( $listing ) : array();
}

/** What the last one-click decision did, said back. @return array{0:string,1:string}|null text, tone */
function notice(): ?array {
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- display only.
	$did  = isset( $_GET['did'] ) ? sanitize_key( (string) $_GET['did'] ) : '';
	$what = isset( $_GET['what'] ) ? html_entity_decode( get_the_title( (int) $_GET['what'] ), ENT_QUOTES, 'UTF-8' ) : '';
	// phpcs:enable
	$map = array(
		/* translators: %s: listing or event name */
		'published' => array( __( '%s is published.', 'oria' ), 'ok' ),
		/* translators: %s: listing or event name */
		'held'      => array( __( '%s was not published: it is still missing something, usually a category and a suburb. Open it to see what, and publish there.', 'oria' ), 'warn' ),
		/* translators: %s: claim request name */
		'claimed'   => array( __( 'Claim approved: %s. The owner has been emailed.', 'oria' ), 'ok' ),
		/* translators: %s: claim request name */
		'declined'  => array( __( 'Claim declined: %s. Nothing was sent.', 'oria' ), 'ok' ),
		/* translators: %s: claim request name */
		'taken'     => array( __( '%s: that listing already has a paying owner, so the claim was left alone.', 'oria' ), 'warn' ),
		/* translators: %s: item name */
		'stale'     => array( __( '%s was already dealt with.', 'oria' ), 'warn' ),
		/* translators: %s: item name */
		'error'     => array( __( 'That did not work for %s. Open it and try from its own screen.', 'oria' ), 'warn' ),
	);
	if ( ! isset( $map[ $did ] ) ) {
		return null;
	}
	return array( sprintf( $map[ $did ][0], '' !== $what ? $what : __( 'That item', 'oria' ) ), $map[ $did ][1] );
}

function url( array $args = array() ): string {
	return add_query_arg( array_merge( array( 'page' => SLUG ), $args ), admin_url( 'admin.php' ) );
}

function menu(): void {
	$n = attention_total();
	add_menu_page(
		__( 'Oria Haven', 'oria' ),
		__( 'Oria Haven', 'oria' ) . ( $n ? ' <span class="awaiting-mod">' . $n . '</span>' : '' ),
		CAP,
		SLUG,
		__NAMESPACE__ . '\render',
		'dashicons-admin-site-alt3',
		2
	);
}

/** The same door from the front of the site and from any admin screen. */
function bar( \WP_Admin_Bar $bar ): void {
	if ( ! current_user_can( CAP ) ) {
		return;
	}
	$n = attention_total();
	$bar->add_node(
		array(
			'id'    => 'oria-hub',
			'title' => 'Oria hub' . ( $n ? ' <span class="ab-label" style="background:#C9A24B;color:#082220;border-radius:9px;padding:0 6px;margin-left:4px;font-weight:600">' . $n . '</span>' : '' ),
			'href'  => url(),
		)
	);
}

/** Staff land on the hub after signing in; anyone sent somewhere specific still goes there. */
function land_here( $to, $requested, $user ) {
	if ( $user instanceof \WP_User && user_can( $user, CAP ) && ( '' === (string) $requested || admin_url() === $requested ) ) {
		return url();
	}
	return $to;
}

/* ------------------------------------------------------------------ queues */

/**
 * Everything waiting on a person. Each: label, count, link, up to five
 * items (title + link + age), and what "empty" should say.
 *
 * @return array<string, array{label:string,count:int,url:string,items:array,empty:string,icon:string}>
 */
function queues(): array {
	global $wpdb;
	$q = array();

	$posts = static function ( array $args ): array {
		return get_posts( array_merge( array( 'posts_per_page' => 5, 'orderby' => 'date', 'order' => 'ASC', 'suppress_filters' => true ), $args ) );
	};
	// $extra( $post ) may add 'meta' (a line under the title) and 'actions' (button HTML).
	$rows = static function ( array $posts, ?callable $link = null, ?callable $extra = null ): array {
		return array_map(
			static fn( \WP_Post $p ): array => array_merge(
				array(
					'title'   => html_entity_decode( get_the_title( $p ) ?: __( '(no name)', 'oria' ), ENT_QUOTES, 'UTF-8' ),
					'url'     => $link ? (string) $link( $p ) : (string) get_edit_post_link( $p->ID, 'raw' ),
					'age'     => human_time_diff( (int) strtotime( $p->post_date ), (int) current_time( 'timestamp' ) ), // pending posts carry no GMT date
					'meta'    => '',
					'actions' => '',
				),
				$extra ? (array) $extra( $p ) : array()
			),
			$posts
		);
	};
	$publish = static function ( \WP_Post $p ): array {
		$title = html_entity_decode( get_the_title( $p ), ENT_QUOTES, 'UTF-8' );
		$owner = PostTypes\LISTING === $p->post_type ? get_userdata( (int) get_post_meta( $p->ID, 'claimed_by', true ) ) : false;
		$area  = wp_get_object_terms( $p->ID, 'area', array( 'fields' => 'names', 'number' => 1 ) );
		$when  = PostTypes\EVENT === $p->post_type ? (string) get_post_meta( $p->ID, 'event_start', true ) : '';
		$short = PostTypes\LISTING === $p->post_type ? needs( $p->ID ) : array();
		if ( $short ) {
			return array(
				/* translators: %s: what is missing, e.g. "a category, a suburb" */
				'meta'    => sprintf( __( 'Needs %s before it can go live', 'oria' ), implode( ', ', $short ) ) . ( $owner ? ' · ' . $owner->user_email : '' ),
				'actions' => '<a class="oh-btn oh-btn--sm oh-btn--quiet" href="' . esc_url( (string) get_edit_post_link( $p->ID, 'raw' ) ) . '">' . esc_html__( 'Open to finish', 'oria' ) . '</a>',
			);
		}
		return array(
			'meta'    => implode( ' · ', array_filter( array(
				is_array( $area ) && $area ? (string) $area[0] : '',
				$when ? mysql2date( 'D j M, g:ia', $when ) : '',
				$owner ? $owner->user_email : '',
			) ) ),
			'actions' => action_button(
				'publish',
				$p->ID,
				__( 'Approve & publish', 'oria' ),
				'',
				$owner
					/* translators: 1: listing name, 2: owner email */
					? sprintf( __( 'Publish "%1$s"? %2$s gets the "your listing is live" email.', 'oria' ), $title, $owner->user_email )
					/* translators: %s: name */
					: sprintf( __( 'Publish "%s"?', 'oria' ), $title )
			) . '<a class="oh-link" href="' . esc_url( (string) get_edit_post_link( $p->ID, 'raw' ) ) . '">' . esc_html__( 'Open', 'oria' ) . '</a>',
		);
	};
	$count = static fn( string $type, string $status ): int => (int) ( wp_count_posts( $type )->$status ?? 0 );

	// 1. New listings: sign-ups and anything else held for review.
	$q['listings'] = array(
		'label' => __( 'Listings to approve', 'oria' ),
		'count' => $count( PostTypes\LISTING, 'pending' ),
		'url'   => admin_url( 'admin.php?page=oria-listings&view=pending' ),
		'items' => $rows( $posts( array( 'post_type' => PostTypes\LISTING, 'post_status' => 'pending' ) ), null, $publish ),
		'empty' => __( 'No sign-ups waiting.', 'oria' ),
		'icon'  => 'store',
	);

	// 2. Claim requests.
	if ( post_type_exists( 'oria_claim' ) ) {
		$claims = $posts( array( 'post_type' => 'oria_claim', 'post_status' => 'any', 'meta_key' => '_status', 'meta_value' => 'pending', 'posts_per_page' => 50 ) ); // phpcs:ignore WordPress.DB.SlowDBQuery
		$q['claims'] = array(
			'label' => __( 'Claim requests', 'oria' ),
			'count' => count( $claims ),
			'url'   => admin_url( 'edit.php?post_type=oria_claim' ),
			'items' => $rows(
				array_slice( $claims, 0, 5 ),
				static fn(): string => admin_url( 'edit.php?post_type=oria_claim' ),
				static function ( \WP_Post $p ): array {
					$email   = (string) get_post_meta( $p->ID, '_email', true );
					$listing = (int) get_post_meta( $p->ID, '_listing_id', true );
					$name    = html_entity_decode( get_the_title( $listing ), ENT_QUOTES, 'UTF-8' );
					$site    = (string) get_post_meta( $listing, 'website', true );
					$host    = $site ? preg_replace( '/^www\./', '', (string) wp_parse_url( $site, PHP_URL_HOST ) ) : '';
					return array(
						// The claimant's address beside the listing's own website: the check a person makes by eye.
						'meta'    => $email . ( $host ? ' · ' . sprintf( /* translators: %s: domain */ __( 'listing site: %s', 'oria' ), $host ) : '' ),
						'actions' => action_button( 'claim_approve', $p->ID, __( 'Approve', 'oria' ), '', sprintf( /* translators: 1: listing, 2: email */ __( 'Give "%1$s" to %2$s? They get a login and the approval email.', 'oria' ), $name, $email ) )
							. action_button( 'claim_decline', $p->ID, __( 'Decline', 'oria' ), 'quiet', sprintf( /* translators: %s: email */ __( 'Decline the claim from %s? Nothing is sent to them.', 'oria' ), $email ) ),
					);
				}
			),
			'empty' => __( 'No claims waiting.', 'oria' ),
			'icon'  => 'id-alt',
		);
	}

	// 3. Owners' edits and offers parked for review.
	foreach ( array(
		'changes' => array( '_oria_pending', __( 'Listing changes to check', 'oria' ), 'oria-listing-changes', __( 'No owner edits waiting.', 'oria' ), 'edit' ),
		'offers'  => array( '_oria_offer_pending', __( 'Offer submissions', 'oria' ), 'oria-offer-submissions', __( 'No offers waiting.', 'oria' ), 'tag' ),
	) as $key => $d ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$ids = array_map( 'intval', $wpdb->get_col( $wpdb->prepare( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value NOT IN ('', 'a:0:{}') LIMIT 50", $d[0] ) ) );
		$page = page_url( $d[2] );
		if ( '' === $page ) {
			continue;
		}
		$q[ $key ] = array(
			'label' => $d[1],
			'count' => count( $ids ),
			'url'   => $page,
			'items' => $ids ? $rows( get_posts( array( 'post_type' => PostTypes\LISTING, 'post_status' => 'any', 'post__in' => array_slice( $ids, 0, 5 ), 'posts_per_page' => 5 ) ), static fn(): string => $page ) : array(),
			'empty' => $d[3],
			'icon'  => $d[4],
		);
	}

	// 3b. Booking links the audit found, waiting for a person.
	if ( function_exists( '\Oria\Core\Bookings\counts' ) && '' !== page_url( 'oria-bookings' ) ) {
		// phpcs:ignore WordPress.DB.SlowDBQuery
		$bk_ids = get_posts( array( 'post_type' => PostTypes\LISTING, 'post_status' => 'publish', 'posts_per_page' => 5, 'fields' => 'ids', 'meta_key' => \Oria\Core\Bookings\META_REVIEW, 'meta_value' => 'pending' ) );
		$q['bookings'] = array(
			'label' => __( 'Booking links to review', 'oria' ),
			'count' => (int) ( \Oria\Core\Bookings\counts()['review_pending'] ?? 0 ),
			'url'   => admin_url( 'admin.php?page=oria-bookings&view=review' ),
			'items' => $bk_ids ? $rows( get_posts( array( 'post_type' => PostTypes\LISTING, 'post__in' => $bk_ids, 'posts_per_page' => 5 ) ), static fn( \WP_Post $p ): string => admin_url( 'admin.php?page=oria-bookings&listing=' . $p->ID ) ) : array(),
			'empty' => __( 'No found links waiting.', 'oria' ),
			'icon'  => 'calendar-alt',
		);
	}

	// 4. Events sent in or ingested and held.
	$q['events'] = array(
		'label' => __( 'Events to review', 'oria' ),
		'count' => $count( PostTypes\EVENT, 'pending' ),
		'url'   => admin_url( 'edit.php?post_status=pending&post_type=' . PostTypes\EVENT ),
		'items' => $rows( $posts( array( 'post_type' => PostTypes\EVENT, 'post_status' => 'pending' ) ), null, $publish ),
		'empty' => __( 'No events waiting.', 'oria' ),
		'icon'  => 'calendar-alt',
	);

	// 5. "Something's wrong on this listing" reports.
	if ( post_type_exists( 'oria_correction' ) ) {
		$fix = $posts( array( 'post_type' => 'oria_correction', 'post_status' => 'any', 'meta_key' => '_oria_status', 'meta_value' => 'new', 'posts_per_page' => 50 ) ); // phpcs:ignore WordPress.DB.SlowDBQuery
		$q['corrections'] = array(
			'label' => __( 'Corrections reported', 'oria' ),
			'count' => count( $fix ),
			'url'   => admin_url( 'edit.php?post_type=oria_correction' ),
			'items' => $rows( array_slice( $fix, 0, 5 ) ),
			'empty' => __( 'Nothing reported.', 'oria' ),
			'icon'  => 'flag',
		);
	}

	// 6. Work in Wellness: jobs and profiles held for a first look.
	foreach ( array( 'oria_job', 'oria_shift', 'oria_work_profile' ) as $type ) {
		if ( post_type_exists( $type ) && $count( $type, 'pending' ) ) {
			$q['work'] = array(
				'label' => __( 'Work in Wellness to review', 'oria' ),
				'count' => ( $q['work']['count'] ?? 0 ) + $count( $type, 'pending' ),
				'url'   => admin_url( 'edit.php?post_status=pending&post_type=' . $type ),
				'items' => array_merge( $q['work']['items'] ?? array(), $rows( $posts( array( 'post_type' => $type, 'post_status' => 'pending', 'posts_per_page' => 3 ) ) ) ),
				'empty' => '',
				'icon'  => 'businessperson',
			);
		}
	}

	return $q;
}

/** The number on the menu. Cached five minutes: it is asked for on every admin page. */
function attention_total(): int {
	if ( ! current_user_can( CAP ) ) {
		return 0;
	}
	$n = get_transient( 'oria_hub_attention' );
	if ( false === $n ) {
		// Booking links are a backlog worked through at leisure, not a badge-worthy wait.
		$n = array_sum( array_column( array_diff_key( queues(), array( 'bookings' => 1 ) ), 'count' ) );
		set_transient( 'oria_hub_attention', (int) $n, 5 * MINUTE_IN_SECONDS );
	}
	return (int) $n;
}

/* -------------------------------------------------------------------- KPIs */

/** @return list<array{label:string,value:string,note:string,url:string}> */
function kpis(): array {
	global $wpdb;
	$k = get_transient( 'oria_hub_kpis_v2' );
	if ( is_array( $k ) ) {
		return $k;
	}
	$meta_count = static function ( string $key, string $value ) use ( $wpdb ): int {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->postmeta} m JOIN {$wpdb->posts} p ON p.ID = m.post_id WHERE p.post_type = 'listing' AND p.post_status = 'publish' AND m.meta_key = %s AND m.meta_value = %s", $key, $value ) );
	};
	$since = static function ( string $type, int $days, string $status = '' ) use ( $wpdb ): int {
		$sql = $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = %s AND post_date_gmt >= %s", $type, gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS ) );
		if ( '' !== $status ) {
			$sql .= $wpdb->prepare( ' AND post_status = %s', $status );
		}
		return (int) $wpdb->get_var( $sql ); // phpcs:ignore WordPress.DB
	};

	$live     = (int) ( wp_count_posts( PostTypes\LISTING )->publish ?? 0 );
	$claimed  = $meta_count( 'claim_status', 'claimed' );
	$featured = $meta_count( 'claim_status', 'featured' );
	// Paying = Featured with a Stripe subscription on file; the rest were featured by hand.
	$paying   = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} p JOIN {$wpdb->postmeta} c ON c.post_id = p.ID AND c.meta_key = 'claim_status' AND c.meta_value = 'featured' JOIN {$wpdb->postmeta} s ON s.post_id = p.ID AND s.meta_key = '_stripe_subscription_id' AND s.meta_value <> '' WHERE p.post_type = 'listing' AND p.post_status = 'publish'" ); // phpcs:ignore WordPress.DB
	$events   = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->postmeta} m JOIN {$wpdb->posts} p ON p.ID = m.post_id WHERE p.post_type = 'event' AND p.post_status = 'publish' AND m.meta_key = 'event_start' AND m.meta_value >= %s", current_time( 'Y-m-d' ) ) ); // phpcs:ignore WordPress.DB

	$k = array(
		array( 'label' => __( 'Live listings', 'oria' ), 'value' => number_format_i18n( $live ), 'note' => sprintf( /* translators: %d: listings added */ __( '+%d in 30 days', 'oria' ), $since( PostTypes\LISTING, 30, 'publish' ) ), 'url' => admin_url( 'admin.php?page=oria-listings&view=live' ) ),
		array( 'label' => __( 'Claimed by owners', 'oria' ), 'value' => number_format_i18n( $claimed + $featured ), 'note' => $live ? sprintf( /* translators: %s: percent */ __( '%s%% of listings', 'oria' ), number_format_i18n( 100 * ( $claimed + $featured ) / $live, 1 ) ) : '', 'url' => admin_url( 'admin.php?page=oria-listings&view=claimed' ) ),
		array( 'label' => __( 'Featured', 'oria' ), 'value' => number_format_i18n( $featured ), 'note' => sprintf( /* translators: 1: paying count, 2: dollars a month */ __( '%1$d paying · $%2$s a month', 'oria' ), $paying, number_format_i18n( $paying * 30 ) ), 'url' => admin_url( 'admin.php?page=oria-listings&view=featured' ) ),
		array( 'label' => __( 'Upcoming events', 'oria' ), 'value' => number_format_i18n( $events ), 'note' => __( 'published, from today', 'oria' ), 'url' => admin_url( 'edit.php?post_type=event' ) ),
	);
	if ( post_type_exists( 'oria_lead' ) ) {
		$k[] = array( 'label' => __( 'Enquiries sent', 'oria' ), 'value' => number_format_i18n( $since( 'oria_lead', 30 ) ), 'note' => sprintf( /* translators: %d: this week */ __( '%d this week · last 30 days', 'oria' ), $since( 'oria_lead', 7 ) ), 'url' => admin_url( 'edit.php?post_type=oria_lead' ) );
	}
	if ( function_exists( '\Oria\Core\Subscribers\stats' ) ) {
		$s   = \Oria\Core\Subscribers\stats();
		$k[] = array( 'label' => __( 'Email subscribers', 'oria' ), 'value' => number_format_i18n( (int) ( $s['subscribed'] ?? 0 ) ), 'note' => sprintf( /* translators: %d: new this week */ __( '+%d this week', 'oria' ), (int) ( $s['week'] ?? 0 ) ), 'url' => page_url( 'oria-subscribers' ) );
	}
	set_transient( 'oria_hub_kpis_v2', $k, 15 * MINUTE_IN_SECONDS );
	return $k;
}

/* ----------------------------------------------------------------- trends */

/** The visitor actions that send someone to a practice. */
const ACTIONS = array( 'web', 'tel', 'mail', 'book', 'dir', 'enq', 'offer' );

/**
 * Listing and event page views, and taps through to a practice, per day for
 * the last 30 days, with the 30 before for comparison. Summed from the
 * per-listing counters Analytics keeps (90 days), cached an hour.
 *
 * @return array{days: string[], view: int[], action: int[], prev: array{view:int, action:int}}
 */
function trends(): array {
	global $wpdb;
	$t = get_transient( 'oria_hub_trends' );
	if ( is_array( $t ) ) {
		return $t;
	}
	$days = array();
	for ( $i = 29; $i >= 0; $i-- ) {
		$days[] = wp_date( 'Y-m-d', time() - $i * DAY_IN_SECONDS );
	}
	$from = wp_date( 'Y-m-d', time() - 59 * DAY_IN_SECONDS );
	$sum  = array( 'view' => array_fill_keys( $days, 0 ), 'action' => array_fill_keys( $days, 0 ) );
	$prev = array( 'view' => 0, 'action' => 0 );

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	foreach ( $wpdb->get_col( "SELECT meta_value FROM {$wpdb->postmeta} WHERE meta_key = '_oria_stats'" ) as $raw ) {
		$stats = maybe_unserialize( $raw );
		if ( ! is_array( $stats ) ) {
			continue;
		}
		foreach ( $stats as $day => $row ) {
			if ( $day < $from || ! is_array( $row ) ) {
				continue;
			}
			$v = (int) ( $row['view'] ?? 0 );
			$a = 0;
			foreach ( ACTIONS as $type ) {
				$a += (int) ( $row[ $type ] ?? 0 );
			}
			if ( isset( $sum['view'][ $day ] ) ) {
				$sum['view'][ $day ]   += $v;
				$sum['action'][ $day ] += $a;
			} else {
				$prev['view']   += $v;
				$prev['action'] += $a;
			}
		}
	}
	$t = array( 'days' => $days, 'view' => array_values( $sum['view'] ), 'action' => array_values( $sum['action'] ), 'prev' => $prev );
	set_transient( 'oria_hub_trends', $t, HOUR_IN_SECONDS );
	return $t;
}

/** One measure as a bar chart: total, change on the 30 days before, a bar a day. */
function chart( string $title, string $hint, array $days, array $values, int $prev, string $tone ): void {
	$total = array_sum( $values );
	$max   = max( 1, max( $values ) );
	$n     = count( $values );
	$delta = $prev > 0 ? round( 100 * ( $total - $prev ) / $prev ) : null;
	?>
	<figure class="oh-card oh-chart oh-chart--<?php echo esc_attr( $tone ); ?>">
		<figcaption>
			<span class="oh-chart__title"><?php echo esc_html( $title ); ?></span>
			<span class="oh-chart__total"><?php echo esc_html( number_format_i18n( $total ) ); ?></span>
			<span class="oh-chart__delta">
				<?php
				if ( null === $delta ) {
					esc_html_e( 'last 30 days', 'oria' );
				} else {
					/* translators: 1: signed percent, 2: previous total */
					echo esc_html( sprintf( __( '%1$s%% on the 30 days before (%2$s)', 'oria' ), ( $delta >= 0 ? '+' : '' ) . $delta, number_format_i18n( $prev ) ) );
				}
				?>
			</span>
		</figcaption>
		<svg viewBox="0 0 <?php echo (int) ( $n * 10 ); ?> 60" preserveAspectRatio="none" role="img" aria-label="<?php echo esc_attr( sprintf( /* translators: 1: measure, 2: total */ __( '%1$s per day for 30 days, %2$s in total', 'oria' ), $title, number_format_i18n( $total ) ) ); ?>">
			<?php foreach ( $values as $i => $v ) : ?>
				<?php $h = $v > 0 ? max( 1.5, 56 * $v / $max ) : 0.6; ?>
				<rect x="<?php echo esc_attr( (string) ( $i * 10 + 1.5 ) ); ?>" y="<?php echo esc_attr( (string) round( 60 - $h, 2 ) ); ?>" width="7" height="<?php echo esc_attr( (string) round( $h, 2 ) ); ?>" rx="1.5"><title><?php echo esc_html( wp_date( 'D j M', strtotime( $days[ $i ] ) ) . ': ' . number_format_i18n( $v ) ); ?></title></rect>
			<?php endforeach; ?>
		</svg>
		<p class="oh-chart__axis"><span><?php echo esc_html( wp_date( 'j M', strtotime( $days[0] ) ) ); ?></span><span><?php echo esc_html( $hint ); ?></span><span><?php esc_html_e( 'today', 'oria' ); ?></span></p>
	</figure>
	<?php
}

/* --------------------------------------------------------------- activity */

/**
 * The latest things that happened to listings, from each listing's own
 * audit trail (owner edits, staff changes, claims, merges). Cached 10 min.
 *
 * @return list<array{at:string, who:string, role:string, what:string, title:string, url:string}>
 */
function activity( int $limit = 12 ): array {
	global $wpdb;
	$a = get_transient( 'oria_hub_activity' );
	if ( is_array( $a ) ) {
		return $a;
	}
	$all = array();
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	foreach ( $wpdb->get_results( "SELECT post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key = '_oria_audit'" ) as $row ) {
		$log = maybe_unserialize( $row->meta_value );
		if ( ! is_array( $log ) ) {
			continue;
		}
		// Newest first in each log: the first few are all that can make the cut.
		foreach ( array_slice( $log, 0, $limit ) as $e ) {
			if ( empty( $e['at'] ) ) {
				continue;
			}
			$fields = array_filter( array_map( static fn( $c ): string => (string) ( $c['field'] ?? '' ), (array) ( $e['changes'] ?? array() ) ) );
			$what   = trim( (string) ( $e['note'] ?? '' ) );
			if ( '' === $what && $fields ) {
				/* translators: %s: field names */
				$what = sprintf( __( 'Changed %s', 'oria' ), implode( ', ', array_slice( $fields, 0, 4 ) ) . ( count( $fields ) > 4 ? '…' : '' ) );
			}
			if ( '' === $what ) {
				continue;
			}
			$all[] = array(
				'at'   => (string) $e['at'],
				'who'  => (string) ( $e['name'] ?? '' ),
				'role' => (string) ( $e['role'] ?? '' ),
				'what' => strlen( $what ) > 130 ? rtrim( substr( $what, 0, 127 ) ) . '...' : $what,
				'id'   => (int) $row->post_id,
			);
		}
	}
	usort( $all, static fn( array $x, array $y ): int => strcmp( $y['at'], $x['at'] ) );
	$a = array();
	foreach ( array_slice( $all, 0, $limit ) as $e ) {
		$e['title'] = html_entity_decode( get_the_title( $e['id'] ), ENT_QUOTES, 'UTF-8' );
		$e['url']   = (string) get_edit_post_link( $e['id'], 'raw' );
		$a[]        = $e;
	}
	set_transient( 'oria_hub_activity', $a, 10 * MINUTE_IN_SECONDS );
	return $a;
}

/* ------------------------------------------------------------- system map */

/** The admin URL of a registered screen, or '' when this install has none. */
function page_url( string $slug ): string {
	global $_parent_pages;
	if ( ! isset( $_parent_pages[ $slug ] ) ) {
		return '';
	}
	$parent = (string) $_parent_pages[ $slug ];
	if ( '' === $parent || false === strpos( $parent, '.php' ) ) {
		return admin_url( 'admin.php?page=' . $slug );
	}
	return admin_url( add_query_arg( 'page', $slug, $parent ) );
}

/**
 * Every screen, by the job it does. Each tile: label, what it's for, target.
 * Target forms: "page:slug", "type:post_type", "tax:taxonomy[:post_type]",
 * "url:relative-admin-url", "new:post_type".
 *
 * @return array<string, array{icon:string, tiles:list<array{0:string,1:string,2:string}>}>
 */
function map(): array {
	return array(
		__( 'Listings', 'oria' )          => array(
			'icon'  => 'store',
			'tiles' => array(
				array( __( 'All listings', 'oria' ), __( 'Search, filter, see plan and completeness', 'oria' ), 'page:oria-listings' ),
				array( __( 'Add a listing', 'oria' ), __( 'Start a new one by hand', 'oria' ), 'new:listing' ),
				array( __( 'Bookings', 'oria' ), __( 'How each listing takes bookings; review found links', 'oria' ), 'page:oria-bookings' ),
				array( __( 'Claim requests', 'oria' ), __( 'Owners asking for their listing', 'oria' ), 'type:oria_claim' ),
				array( __( 'Listing changes', 'oria' ), __( 'Owner edits waiting for a check', 'oria' ), 'page:oria-listing-changes' ),
				array( __( 'Corrections', 'oria' ), __( 'Visitors reporting wrong details', 'oria' ), 'type:oria_correction' ),
				array( __( 'Enquiries', 'oria' ), __( 'Messages sent to practices', 'oria' ), 'type:oria_lead' ),
				array( __( 'Import batch', 'oria' ), __( 'Load a researched batch of listings', 'oria' ), 'page:oria-import-batch' ),
				array( __( 'Members', 'oria' ), __( 'People with accounts', 'oria' ), 'page:oria-members' ),
			),
		),
		__( "What's on", 'oria' )         => array(
			'icon'  => 'calendar-alt',
			'tiles' => array(
				array( __( 'All events', 'oria' ), __( 'Workshops, classes, retreats', 'oria' ), 'type:event' ),
				array( __( 'Add an event', 'oria' ), __( 'Put one on by hand', 'oria' ), 'new:event' ),
				array( __( 'Event ingest', 'oria' ), __( 'The automatic event finder', 'oria' ), 'page:oria-ingest' ),
				array( __( 'Event types', 'oria' ), __( 'The categories events sit in', 'oria' ), 'tax:event_type:event' ),
				array( __( 'Weekend email', 'oria' ), __( "Build this week's send", 'oria' ), 'page:oria-weekend-email' ),
				array( __( 'Retreats', 'oria' ), __( 'Retreat pages and partner offers', 'oria' ), 'type:oria_retreat' ),
			),
		),
		__( 'Offers & money', 'oria' )    => array(
			'icon'  => 'tag',
			'tiles' => array(
				array( __( 'Offer submissions', 'oria' ), __( 'Deals owners have sent in', 'oria' ), 'page:oria-offer-submissions' ),
				array( __( 'Offers import', 'oria' ), __( 'Load researched offers', 'oria' ), 'page:oria-offers-import' ),
				array( __( 'Promotions', 'oria' ), __( 'Paid placements and how they did', 'oria' ), 'page:oria-promotions' ),
				array( __( 'Oria Pass', 'oria' ), __( 'Credits membership overview', 'oria' ), 'page:oria-pass' ),
				array( __( 'Pass payouts', 'oria' ), __( 'What venues are owed', 'oria' ), 'page:oria-pass-payouts' ),
				array( __( 'Shop products', 'oria' ), __( 'Affiliate products', 'oria' ), 'type:oria_product' ),
				array( __( 'Shop settings', 'oria' ), __( 'Amazon tags and display', 'oria' ), 'page:oria-shop' ),
			),
		),
		__( 'Writing & guides', 'oria' )  => array(
			'icon'  => 'edit-large',
			'tiles' => array(
				array( __( 'Journal', 'oria' ), __( 'Articles', 'oria' ), 'type:post' ),
				array( __( 'Write an article', 'oria' ), __( 'New journal post', 'oria' ), 'new:post' ),
				array( __( 'Best Of guides', 'oria' ), __( 'Editor picks by category', 'oria' ), 'type:best_of' ),
				array( __( 'Trends to Try', 'oria' ), __( 'Trend pages and Reels', 'oria' ), 'type:oria_trend' ),
				array( __( 'Journeys', 'oria' ), __( 'Step-by-step wellness paths', 'oria' ), 'type:journey' ),
				array( __( 'Wellness apps', 'oria' ), __( 'App reviews', 'oria' ), 'type:wellness_app' ),
				array( __( 'Pages', 'oria' ), __( 'About, claim, legal and the rest', 'oria' ), 'type:page' ),
				array( __( 'Media library', 'oria' ), __( 'Photos and files', 'oria' ), 'url:upload.php' ),
			),
		),
		__( 'Directory structure', 'oria' ) => array(
			'icon'  => 'networking',
			'tiles' => array(
				array( __( 'Categories', 'oria' ), __( 'The main practice categories', 'oria' ), 'page:oria-categories' ),
				array( __( 'Service vocabulary', 'oria' ), __( 'Services and how they map', 'oria' ), 'page:oria-services' ),
				array( __( 'Suburbs & areas', 'oria' ), __( 'The area tree', 'oria' ), 'tax:area:listing' ),
				array( __( 'Specialties', 'oria' ), __( 'Finer-grained tags', 'oria' ), 'tax:specialty:listing' ),
				array( __( 'Facet pages', 'oria' ), __( 'Which combination pages exist', 'oria' ), 'page:oria-facet-index' ),
				array( __( 'People come here for', 'oria' ), __( 'Reasons shown on listings', 'oria' ), 'page:oria-comefor' ),
				array( __( 'Area coverage', 'oria' ), __( 'Where the directory is thin', 'oria' ), 'page:oria-area-coverage' ),
				array( __( 'Audience coverage', 'oria' ), __( 'Who each category serves', 'oria' ), 'page:oria-audience' ),
			),
		),
		__( 'Growth & email', 'oria' )    => array(
			'icon'  => 'chart-line',
			'tiles' => array(
				array( __( 'Subscribers', 'oria' ), __( 'Offers and weekend lists', 'oria' ), 'page:oria-subscribers' ),
				array( __( 'Oria Digital banners', 'oria' ), __( 'Your own promotions: views and clicks', 'oria' ), 'page:oria-studio-cards' ),
				array( __( 'Click report', 'oria' ), __( 'What visitors tap on listings', 'oria' ), 'page:oria-click-report' ),
				array( __( 'Search log', 'oria' ), __( 'What people look for', 'oria' ), 'page:oria-search-log' ),
				array( __( 'Impact reports', 'oria' ), __( 'Monthly reports to owners', 'oria' ), 'page:oria-impact-reports' ),
				array( __( 'Outreach queue', 'oria' ), __( 'Invitations to unclaimed listings', 'oria' ), 'page:oria-outreach' ),
				array( __( 'Email preview', 'oria' ), __( 'See every email the site sends', 'oria' ), 'page:oria-email-preview' ),
				array( __( 'Website enquiries', 'oria' ), __( 'Leads from the websites page', 'oria' ), 'type:oria_web_lead' ),
				array( __( 'Form entries', 'oria' ), __( 'Contact and other forms', 'oria' ), 'type:oria_form_entry' ),
			),
		),
		__( 'Work in Wellness', 'oria' )  => array(
			'icon'  => 'businessperson',
			'tiles' => array(
				array( __( 'Jobs board', 'oria' ), __( 'Jobs, shifts and profiles', 'oria' ), 'page:oria-work' ),
				array( __( 'Verification', 'oria' ), __( 'Practitioners to verify', 'oria' ), 'page:oria-work-verify' ),
				array( __( 'Reports', 'oria' ), __( 'Flagged posts', 'oria' ), 'page:oria-work-reports' ),
				array( __( 'Work settings', 'oria' ), __( 'Plans and limits', 'oria' ), 'page:oria-work-settings' ),
			),
		),
		__( 'Site & settings', 'oria' )   => array(
			'icon'  => 'admin-generic',
			'tiles' => array(
				array( __( 'Site settings', 'oria' ), __( 'Keys, switches, contact details', 'oria' ), 'page:oria-settings' ),
				array( __( 'Menus', 'oria' ), __( 'Header and footer links', 'oria' ), 'url:nav-menus.php' ),
				array( __( 'Redirects', 'oria' ), __( 'Old addresses to new ones', 'oria' ), 'page:oria-redirects' ),
				array( __( 'SEO (Yoast)', 'oria' ), __( 'Titles, sitemaps, search settings', 'oria' ), 'page:wpseo_dashboard' ),
				array( __( 'Cache (LiteSpeed)', 'oria' ), __( 'Purge when a change will not show', 'oria' ), 'page:litespeed-toolbox' ),
				array( __( 'Day Designer', 'oria' ), __( 'The spa day planner', 'oria' ), 'page:oria-day-designer' ),
				array( __( 'Users', 'oria' ), __( 'Accounts and roles', 'oria' ), 'url:users.php' ),
				array( __( 'Plugins', 'oria' ), __( 'What is installed', 'oria' ), 'url:plugins.php' ),
			),
		),
	);
}

/** A tile's link, or '' when its screen isn't on this install. */
function target( string $t ): string {
	list( $kind, $rest ) = explode( ':', $t, 2 );
	switch ( $kind ) {
		case 'page':
			return page_url( $rest );
		case 'type':
			return post_type_exists( $rest ) ? admin_url( 'post' === $rest ? 'edit.php' : 'edit.php?post_type=' . $rest ) : '';
		case 'new':
			return post_type_exists( $rest ) ? admin_url( 'post' === $rest ? 'post-new.php' : 'post-new.php?post_type=' . $rest ) : '';
		case 'tax':
			$p = explode( ':', $rest );
			return taxonomy_exists( $p[0] ) ? admin_url( 'edit-tags.php?taxonomy=' . $p[0] . ( isset( $p[1] ) ? '&post_type=' . $p[1] : '' ) ) : '';
		case 'url':
			return admin_url( $rest );
	}
	return '';
}

/* ----------------------------------------------------------------- status */

/** The switches that are easy to forget. @return list<array{0:string,1:string,2:string,3:string}> label, state, tone, link */
function switches(): array {
	$s = array();
	if ( function_exists( '\Oria\Core\Mail\outreach_paused' ) ) {
		$paused = \Oria\Core\Mail\outreach_paused();
		$s[]    = array( __( 'Outreach email', 'oria' ), $paused ? __( 'Paused', 'oria' ) : __( 'Sending', 'oria' ), $paused ? 'off' : 'on', page_url( 'oria-outreach' ) );
	}
	if ( function_exists( '\Oria\Core\Billing\configured' ) ) {
		$on  = \Oria\Core\Billing\configured();
		$s[] = array( __( 'Featured billing (Stripe)', 'oria' ), $on ? __( 'Connected', 'oria' ) : __( 'Not set up', 'oria' ), $on ? 'on' : 'warn', page_url( 'oria-settings' ) );
	}
	$s[] = array( __( 'Weekend email (Klaviyo)', 'oria' ), defined( 'ORIA_KLAVIYO_KEY' ) && ORIA_KLAVIYO_KEY ? __( 'Key present', 'oria' ) : __( 'No key', 'oria' ), defined( 'ORIA_KLAVIYO_KEY' ) && ORIA_KLAVIYO_KEY ? 'on' : 'warn', page_url( 'oria-weekend-email' ) );
	if ( function_exists( '\Oria\Core\Places\enabled' ) ) {
		$on  = \Oria\Core\Places\enabled();
		$s[] = array( __( 'Google ratings & hours', 'oria' ), $on ? __( 'On · photos and reviews frozen', 'oria' ) : __( 'Off', 'oria' ), $on ? 'on' : 'off', page_url( 'oria-settings' ) );
	}
	if ( function_exists( '\Oria\Core\Bookings\flag' ) ) {
		$on  = \Oria\Core\Bookings\flag( 'public_cta' );
		$s[] = array( __( 'Public booking buttons', 'oria' ), $on ? __( 'On · provider named', 'oria' ) : __( 'Off · pages unchanged', 'oria' ), $on ? 'on' : 'off', page_url( 'oria-bookings' ) );
	}
	if ( function_exists( '\Oria\Core\AutoList\on' ) ) {
		$on  = \Oria\Core\AutoList\on();
		$s[] = array( __( 'Automatic sign-up', 'oria' ), ! $on ? __( 'Off', 'oria' ) : ( \Oria\Core\AutoList\publishes() ? __( 'On · goes live when the owner approves', 'oria' ) : __( 'On · you do the final check', 'oria' ) ), $on ? 'on' : 'off', page_url( 'oria-listings' ) );
	}
	$s[] = array( __( 'Search engines', 'oria' ), get_option( 'blog_public' ) ? __( 'Allowed', 'oria' ) : __( 'Blocked', 'oria' ), get_option( 'blog_public' ) ? 'on' : 'warn', admin_url( 'options-reading.php' ) );
	return $s;
}

/* ------------------------------------------------------------------- find */

/** Listings, events and people matching a few typed words. */
function find( string $term ): array {
	$out = array();
	foreach ( array( PostTypes\LISTING => __( 'Listing', 'oria' ), PostTypes\EVENT => __( 'Event', 'oria' ), 'post' => __( 'Article', 'oria' ), 'page' => __( 'Page', 'oria' ) ) as $type => $label ) {
		foreach ( get_posts( array( 'post_type' => $type, 'post_status' => array( 'publish', 'pending', 'draft', 'future' ), 's' => $term, 'posts_per_page' => 8 ) ) as $p ) {
			$out[] = array(
				'kind'   => $label,
				'title'  => html_entity_decode( get_the_title( $p ), ENT_QUOTES, 'UTF-8' ),
				'status' => 'publish' === $p->post_status ? '' : $p->post_status,
				'edit'   => (string) get_edit_post_link( $p->ID, 'raw' ),
				'view'   => 'publish' === $p->post_status ? (string) get_permalink( $p ) : '',
			);
		}
	}
	foreach ( get_users( array( 'search' => '*' . $term . '*', 'search_columns' => array( 'user_login', 'user_email', 'display_name' ), 'number' => 6 ) ) as $u ) {
		$out[] = array( 'kind' => __( 'Person', 'oria' ), 'title' => $u->display_name . ' · ' . $u->user_email, 'status' => '', 'edit' => (string) get_edit_user_link( $u->ID ), 'view' => '' );
	}
	return $out;
}

/* ----------------------------------------------------------------- render */

function assets( string $hook ): void {
	if ( 'toplevel_page_' . SLUG !== $hook ) {
		return;
	}
	wp_enqueue_style( 'oria-hub', ORIA_CORE_URL . 'assets/hub.css', array( 'dashicons' ), (string) filemtime( ORIA_CORE_DIR . 'assets/hub.css' ) );
	wp_enqueue_script( 'oria-hub', ORIA_CORE_URL . 'assets/hub.js', array(), (string) filemtime( ORIA_CORE_DIR . 'assets/hub.js' ), true );
}

function render(): void {
	if ( ! current_user_can( CAP ) ) {
		wp_die( esc_html__( 'Not allowed.', 'oria' ), 403 );
	}
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a read-only search box.
	$term   = isset( $_GET['q'] ) ? trim( sanitize_text_field( wp_unslash( (string) $_GET['q'] ) ) ) : '';
	$queues = queues();
	$open   = array_filter( $queues, static fn( array $q ): bool => $q['count'] > 0 );
	$quiet  = array_filter( $queues, static fn( array $q ): bool => 0 === $q['count'] && '' !== $q['empty'] );
	$total  = array_sum( array_column( $queues, 'count' ) );
	set_transient( 'oria_hub_attention', $total, 5 * MINUTE_IN_SECONDS );
	$user = wp_get_current_user();
	$hour = (int) current_time( 'G' );
	$hi   = $hour < 12 ? __( 'Good morning', 'oria' ) : ( $hour < 18 ? __( 'Good afternoon', 'oria' ) : __( 'Good evening', 'oria' ) );
	?>
	<div class="wrap oh-hub">
		<h1 class="screen-reader-text"><?php esc_html_e( 'Oria Haven hub', 'oria' ); ?></h1>
		<hr class="wp-header-end">

		<header class="oh-top">
			<div class="oh-top__hello">
				<p class="oh-eyebrow"><?php echo esc_html( wp_date( 'l j F' ) ); ?></p>
				<p class="oh-top__title"><?php echo esc_html( $hi . ', ' . ( $user->first_name ?: $user->display_name ) ); ?></p>
				<p class="oh-top__sub">
					<?php
					echo esc_html(
						$total
							? sprintf( /* translators: %d: things waiting */ _n( '%d thing is waiting on you.', '%d things are waiting on you.', $total, 'oria' ), $total )
							: __( 'Nothing is waiting on you. The queues are clear.', 'oria' )
					);
					?>
				</p>
			</div>
			<form class="oh-find" method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" role="search">
				<input type="hidden" name="page" value="<?php echo esc_attr( SLUG ); ?>">
				<label class="screen-reader-text" for="oh-q"><?php esc_html_e( 'Find a listing, event, article or person', 'oria' ); ?></label>
				<input id="oh-q" type="search" name="q" value="<?php echo esc_attr( $term ); ?>" placeholder="<?php esc_attr_e( 'Find a listing, event, article or person…', 'oria' ); ?>">
				<button type="submit"><?php esc_html_e( 'Find', 'oria' ); ?></button>
			</form>
			<nav class="oh-quick" aria-label="<?php esc_attr_e( 'Quick actions', 'oria' ); ?>">
				<a href="<?php echo esc_url( admin_url( 'post-new.php?post_type=listing' ) ); ?>"><span class="dashicons dashicons-plus-alt2" aria-hidden="true"></span><?php esc_html_e( 'Listing', 'oria' ); ?></a>
				<a href="<?php echo esc_url( admin_url( 'post-new.php?post_type=event' ) ); ?>"><span class="dashicons dashicons-plus-alt2" aria-hidden="true"></span><?php esc_html_e( 'Event', 'oria' ); ?></a>
				<a href="<?php echo esc_url( admin_url( 'post-new.php' ) ); ?>"><span class="dashicons dashicons-plus-alt2" aria-hidden="true"></span><?php esc_html_e( 'Article', 'oria' ); ?></a>
				<a href="<?php echo esc_url( home_url( '/' ) ); ?>" target="_blank" rel="noopener"><span class="dashicons dashicons-external" aria-hidden="true"></span><?php esc_html_e( 'View site', 'oria' ); ?></a>
			</nav>
		</header>

		<?php $said = notice(); ?>
		<?php if ( $said ) : ?>
			<p class="oh-card oh-said oh-said--<?php echo esc_attr( $said[1] ); ?>" role="status"><span class="dashicons dashicons-<?php echo 'ok' === $said[1] ? 'yes-alt' : 'warning'; ?>" aria-hidden="true"></span><?php echo esc_html( $said[0] ); ?></p>
		<?php endif; ?>

		<?php if ( '' !== $term ) : ?>
			<?php $hits = find( $term ); ?>
			<section class="oh-card oh-results" aria-labelledby="oh-results-h">
				<h2 id="oh-results-h"><?php echo esc_html( sprintf( /* translators: 1: count, 2: search words */ _n( '%1$d result for “%2$s”', '%1$d results for “%2$s”', count( $hits ), 'oria' ), count( $hits ), $term ) ); ?> <a class="oh-clear" href="<?php echo esc_url( url() ); ?>"><?php esc_html_e( 'Clear', 'oria' ); ?></a></h2>
				<?php if ( $hits ) : ?>
					<ul class="oh-rows">
						<?php foreach ( $hits as $h ) : ?>
							<li>
								<span class="oh-kind"><?php echo esc_html( $h['kind'] ); ?></span>
								<a class="oh-rows__t" href="<?php echo esc_url( $h['edit'] ); ?>"><?php echo esc_html( $h['title'] ); ?></a>
								<?php if ( $h['status'] ) : ?><span class="oh-pill oh-pill--warn"><?php echo esc_html( $h['status'] ); ?></span><?php endif; ?>
								<?php if ( $h['view'] ) : ?><a class="oh-rows__view" href="<?php echo esc_url( $h['view'] ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'View', 'oria' ); ?></a><?php endif; ?>
							</li>
						<?php endforeach; ?>
					</ul>
				<?php else : ?>
					<p class="oh-muted"><?php esc_html_e( 'Nothing matches. Try fewer words, or part of the name.', 'oria' ); ?></p>
				<?php endif; ?>
			</section>
		<?php endif; ?>

		<section class="oh-kpis" aria-label="<?php esc_attr_e( 'At a glance', 'oria' ); ?>">
			<?php foreach ( kpis() as $k ) : ?>
				<a class="oh-kpi" href="<?php echo esc_url( $k['url'] ?: url() ); ?>">
					<span class="oh-kpi__label"><?php echo esc_html( $k['label'] ); ?></span>
					<span class="oh-kpi__value"><?php echo esc_html( $k['value'] ); ?></span>
					<span class="oh-kpi__note"><?php echo esc_html( $k['note'] ); ?></span>
				</a>
			<?php endforeach; ?>
		</section>

		<section class="oh-need" aria-labelledby="oh-need-h">
			<h2 id="oh-need-h" class="oh-h"><?php esc_html_e( 'Needs you', 'oria' ); ?></h2>
			<?php if ( $open ) : ?>
				<div class="oh-need__grid">
					<?php foreach ( $open as $q ) : ?>
						<article class="oh-card oh-queue">
							<header>
								<span class="dashicons dashicons-<?php echo esc_attr( $q['icon'] ); ?>" aria-hidden="true"></span>
								<h3><?php echo esc_html( $q['label'] ); ?></h3>
								<span class="oh-count"><?php echo (int) $q['count']; ?></span>
							</header>
							<ul class="oh-rows">
								<?php foreach ( $q['items'] as $it ) : ?>
									<li class="<?php echo $it['actions'] || $it['meta'] ? 'oh-item' : ''; ?>">
										<a class="oh-rows__t" href="<?php echo esc_url( $it['url'] ); ?>"><?php echo esc_html( $it['title'] ); ?></a><span class="oh-muted"><?php echo esc_html( sprintf( /* translators: %s: age */ __( '%s ago', 'oria' ), $it['age'] ) ); ?></span>
										<?php if ( $it['meta'] ) : ?><span class="oh-item__meta"><?php echo esc_html( $it['meta'] ); ?></span><?php endif; ?>
										<?php if ( $it['actions'] ) : ?><span class="oh-item__acts"><?php echo $it['actions']; // phpcs:ignore WordPress.Security.EscapeOutput -- built and escaped by action_button(). ?></span><?php endif; ?>
									</li>
								<?php endforeach; ?>
							</ul>
							<a class="oh-btn oh-btn--ghost" href="<?php echo esc_url( $q['url'] ); ?>"><?php echo esc_html( $q['count'] > count( $q['items'] ) ? sprintf( /* translators: %d: count */ __( 'See all %d', 'oria' ), $q['count'] ) : __( 'Open this queue', 'oria' ) ); ?></a>
						</article>
					<?php endforeach; ?>
				</div>
			<?php else : ?>
				<p class="oh-card oh-clearmsg"><span class="dashicons dashicons-yes-alt" aria-hidden="true"></span><?php esc_html_e( 'All clear. New sign-ups, claims, owner edits and events will show here.', 'oria' ); ?></p>
			<?php endif; ?>
			<?php if ( $open && $quiet ) : ?>
				<p class="oh-quiet"><?php esc_html_e( 'Clear:', 'oria' ); ?>
					<?php foreach ( $quiet as $q ) : ?><a href="<?php echo esc_url( $q['url'] ); ?>"><?php echo esc_html( $q['label'] ); ?></a><?php endforeach; ?>
				</p>
			<?php endif; ?>
		</section>

		<div class="oh-pulse">
			<section aria-labelledby="oh-tr-h">
				<h2 id="oh-tr-h" class="oh-h"><?php esc_html_e( 'Last 30 days', 'oria' ); ?></h2>
				<?php $tr = trends(); ?>
				<div class="oh-charts">
					<?php chart( __( 'Listing & event views', 'oria' ), __( 'a bar a day', 'oria' ), $tr['days'], $tr['view'], (int) $tr['prev']['view'], 'views' ); ?>
					<?php chart( __( 'Taps through to a practice', 'oria' ), __( 'website, phone, email, booking, directions, enquiry, offer', 'oria' ), $tr['days'], $tr['action'], (int) $tr['prev']['action'], 'actions' ); ?>
				</div>
			</section>
			<section aria-labelledby="oh-ac-h">
				<h2 id="oh-ac-h" class="oh-h"><?php esc_html_e( 'Recent activity', 'oria' ); ?></h2>
				<?php $feed = activity(); ?>
				<?php if ( $feed ) : ?>
					<ol class="oh-card oh-feed">
						<?php foreach ( $feed as $e ) : ?>
							<li>
								<span class="oh-role oh-role--<?php echo esc_attr( $e['role'] ); ?>"><?php echo esc_html( 'owner' === $e['role'] ? __( 'Owner', 'oria' ) : ( 'staff' === $e['role'] ? __( 'You', 'oria' ) : __( 'System', 'oria' ) ) ); ?></span>
								<span class="oh-feed__body"><a href="<?php echo esc_url( $e['url'] ); ?>"><?php echo esc_html( $e['title'] ); ?></a> <span class="oh-feed__what"><?php echo esc_html( $e['what'] ); ?></span></span>
								<time class="oh-muted" datetime="<?php echo esc_attr( mysql2date( 'c', $e['at'] ) ); ?>" title="<?php echo esc_attr( mysql2date( 'j M Y, g:ia', $e['at'] ) . ( $e['who'] ? ' · ' . $e['who'] : '' ) ); ?>"><?php echo esc_html( human_time_diff( strtotime( get_gmt_from_date( $e['at'] ) . ' UTC' ) ) ); ?></time>
							</li>
						<?php endforeach; ?>
					</ol>
				<?php else : ?>
					<p class="oh-card oh-clearmsg oh-muted"><?php esc_html_e( 'Owner edits, claims and staff changes will show here as they happen.', 'oria' ); ?></p>
				<?php endif; ?>
			</section>
		</div>

		<section class="oh-map" aria-labelledby="oh-map-h">
			<div class="oh-map__head">
				<h2 id="oh-map-h" class="oh-h"><?php esc_html_e( 'Everything', 'oria' ); ?></h2>
				<label class="screen-reader-text" for="oh-jump"><?php esc_html_e( 'Filter screens', 'oria' ); ?></label>
				<input id="oh-jump" type="search" placeholder="<?php esc_attr_e( 'Type to jump: “redirects”, “weekend”, “categories”…  ( / )', 'oria' ); ?>" autocomplete="off">
			</div>
			<div class="oh-map__grid">
				<?php foreach ( map() as $group => $g ) : ?>
					<?php
					$tiles = array();
					foreach ( $g['tiles'] as $t ) {
						$href = target( $t[2] );
						if ( '' !== $href ) {
							$tiles[] = array( $t[0], $t[1], $href );
						}
					}
					if ( ! $tiles ) {
						continue;
					}
					?>
					<article class="oh-card oh-group">
						<h3><span class="dashicons dashicons-<?php echo esc_attr( $g['icon'] ); ?>" aria-hidden="true"></span><?php echo esc_html( $group ); ?></h3>
						<ul>
							<?php foreach ( $tiles as $t ) : ?>
								<li data-k="<?php echo esc_attr( strtolower( $t[0] . ' ' . $t[1] . ' ' . $group ) ); ?>"><a href="<?php echo esc_url( $t[2] ); ?>"><strong><?php echo esc_html( $t[0] ); ?></strong><span><?php echo esc_html( $t[1] ); ?></span></a></li>
							<?php endforeach; ?>
						</ul>
					</article>
				<?php endforeach; ?>
			</div>
			<p class="oh-map__none" hidden><?php esc_html_e( 'No screen matches that. Try another word.', 'oria' ); ?></p>
		</section>

		<section class="oh-switches" aria-labelledby="oh-sw-h">
			<h2 id="oh-sw-h" class="oh-h"><?php esc_html_e( 'Switches', 'oria' ); ?></h2>
			<ul class="oh-card">
				<?php foreach ( switches() as $s ) : ?>
					<li>
						<span class="oh-dot oh-dot--<?php echo esc_attr( $s[2] ); ?>" aria-hidden="true"></span>
						<span class="oh-sw__label"><?php echo esc_html( $s[0] ); ?></span>
						<span class="oh-sw__state"><?php echo esc_html( $s[1] ); ?></span>
						<?php if ( $s[3] ) : ?><a href="<?php echo esc_url( $s[3] ); ?>"><?php esc_html_e( 'Open', 'oria' ); ?></a><?php endif; ?>
					</li>
				<?php endforeach; ?>
			</ul>
		</section>
	</div>
	<?php
}
