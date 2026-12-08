<?php
/**
 * The Bookings screen in the Oria hub (Phase 1 of the booking brief).
 *
 * admin.php?page=oria-bookings -- counts, filters, the audit findings with
 * their evidence, approve/reject (singly or in bulk), partner status, notes,
 * CSV export and the public-buttons switch. Everything here is manual:
 * nothing emails a business, nothing enrols one. Approving a link copies it
 * into the listing's public booking_url only when that field is empty.
 *
 * @package Oria\Core
 */

declare(strict_types=1);

namespace Oria\Core\Hub\Bookings;

use Oria\Core\Bookings as B;
use Oria\Core\Hub;
use Oria\Core\PostTypes;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const SLUG = 'oria-bookings';
const PER  = 30;

function bootstrap(): void {
	if ( ! B\flag( 'admin' ) ) {
		return;
	}
	add_action( 'admin_menu', __NAMESPACE__ . '\menu', 7 );
	add_action( 'admin_enqueue_scripts', __NAMESPACE__ . '\assets' );
	add_action( 'admin_post_oria_bk', __NAMESPACE__ . '\handle' );
	add_action( 'admin_post_oria_bk_export', __NAMESPACE__ . '\export' );
}

function menu(): void {
	add_submenu_page( Hub\SLUG, __( 'Bookings', 'oria' ), __( 'Bookings', 'oria' ), Hub\CAP, SLUG, __NAMESPACE__ . '\render' );
}

function assets( string $hook ): void {
	if ( false === strpos( $hook, '_page_' . SLUG ) ) {
		return;
	}
	wp_enqueue_style( 'oria-hub', ORIA_CORE_URL . 'assets/hub.css', array( 'dashicons' ), (string) filemtime( ORIA_CORE_DIR . 'assets/hub.css' ) );
	wp_enqueue_script( 'oria-hub', ORIA_CORE_URL . 'assets/hub.js', array(), (string) filemtime( ORIA_CORE_DIR . 'assets/hub.js' ), true );
}

function url( array $args = array() ): string {
	return add_query_arg( array_filter( array_merge( array( 'page' => SLUG ), $args ), static fn( $v ): bool => '' !== $v && null !== $v && 0 !== $v ), admin_url( 'admin.php' ) );
}

/* ---------------------------------------------------------------- filters */

/** @return array<string, array{label: string, meta: array}> */
function views(): array {
	$is = static fn( string $k, string $v ): array => array( array( 'key' => $k, 'value' => $v ) );
	return array(
		'review'   => array( 'label' => __( 'To review', 'oria' ), 'meta' => $is( B\META_REVIEW, 'pending' ) ),
		'provider' => array( 'label' => __( 'Provider found', 'oria' ), 'meta' => $is( B\META_STATUS, 'provider' ) ),
		'contact'  => array( 'label' => __( 'Contact-based', 'oria' ), 'meta' => $is( B\META_STATUS, 'contact' ) ),
		'none'     => array( 'label' => __( 'Nothing found', 'oria' ), 'meta' => $is( B\META_STATUS, 'none' ) ),
		'unknown'  => array( 'label' => __( 'Unknown', 'oria' ), 'meta' => $is( B\META_STATUS, 'unknown' ) ),
		'approved' => array( 'label' => __( 'Approved', 'oria' ), 'meta' => $is( B\META_REVIEW, 'approved' ) ),
		'haslink'  => array( 'label' => __( 'Has a booking link', 'oria' ), 'meta' => array( array( 'key' => 'booking_url', 'value' => '', 'compare' => '!=' ) ) ),
		'todo'     => array( 'label' => __( 'Not checked yet', 'oria' ), 'meta' => array( array( 'key' => B\META_STATUS, 'compare' => 'NOT EXISTS' ) ) ),
	);
}

/** @return array<string, int> view => count */
function view_counts(): array {
	$c = B\counts();
	return array(
		'review'   => (int) ( $c['review_pending'] ?? 0 ),
		'provider' => (int) ( $c['provider'] ?? 0 ),
		'contact'  => (int) ( $c['contact'] ?? 0 ),
		'none'     => (int) ( $c['none'] ?? 0 ),
		'unknown'  => (int) ( $c['unknown'] ?? 0 ),
		'approved' => (int) ( $c['review_approved'] ?? 0 ),
		'haslink'  => (int) ( $c['has_link'] ?? 0 ),
		'todo'     => (int) ( $c['todo'] ?? 0 ),
	);
}

/** @return array<string, mixed> */
function filters(): array {
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only filters.
	$view = sanitize_key( (string) ( $_GET['view'] ?? '' ) );
	$f    = array(
		'view'     => isset( views()[ $view ] ) ? $view : ( view_counts()['review'] ? 'review' : 'provider' ),
		's'        => sanitize_text_field( wp_unslash( (string) ( $_GET['s'] ?? '' ) ) ),
		'cat'      => sanitize_title( (string) ( $_GET['cat'] ?? '' ) ),
		'region'   => sanitize_title( (string) ( $_GET['region'] ?? '' ) ),
		'provider' => sanitize_key( (string) ( $_GET['provider'] ?? '' ) ),
		'conf'     => in_array( $_GET['conf'] ?? '', array( 'high', 'medium', 'low' ), true ) ? (string) $_GET['conf'] : '',
		'partner'  => isset( B\PARTNER[ (string) ( $_GET['partner'] ?? '' ) ] ) ? (string) $_GET['partner'] : '',
		'paged'    => max( 1, (int) ( $_GET['paged'] ?? 1 ) ),
		'listing'  => (int) ( $_GET['listing'] ?? 0 ),
	);
	// phpcs:enable
	return $f;
}

function query( array $f ): \WP_Query {
	$meta = views()[ $f['view'] ]['meta'];
	foreach ( array( 'provider' => B\META_PROVIDER, 'conf' => B\META_CONF, 'partner' => B\META_PARTNER ) as $k => $key ) {
		if ( '' !== $f[ $k ] ) {
			$meta[] = array( 'key' => $key, 'value' => $f[ $k ] );
		}
	}
	$tax = array();
	if ( '' !== $f['cat'] ) {
		$tax[] = array( 'taxonomy' => 'practice', 'field' => 'slug', 'terms' => $f['cat'], 'include_children' => true );
	}
	if ( '' !== $f['region'] ) {
		$tax[] = array( 'taxonomy' => 'area', 'field' => 'slug', 'terms' => $f['region'], 'include_children' => true );
	}
	return new \WP_Query(
		array(
			'post_type'      => PostTypes\LISTING,
			'post_status'    => 'publish',
			'posts_per_page' => PER,
			'paged'          => $f['paged'],
			's'              => $f['s'],
			'orderby'        => 'title',
			'order'          => 'ASC',
			'meta_query'     => $meta, // phpcs:ignore WordPress.DB.SlowDBQuery
			'tax_query'      => $tax, // phpcs:ignore WordPress.DB.SlowDBQuery
		)
	);
}

/* ---------------------------------------------------------------- actions */

/** One handler for every form on the screen. */
function handle(): void {
	if ( ! current_user_can( Hub\CAP ) ) {
		wp_die( esc_html__( 'Not allowed.', 'oria' ), 403 );
	}
	check_admin_referer( 'oria_bk' );
	$do   = sanitize_key( (string) ( $_POST['do'] ?? '' ) );
	$ids  = array_values( array_filter( array_map( 'intval', (array) ( $_POST['ids'] ?? array() ) ) ) );
	// A row's own Approve button: just that listing, whatever else is ticked.
	if ( ! empty( $_POST['one'] ) ) {
		$ids = array( (int) $_POST['one'] );
		$do  = 'approve';
	}
	$back = wp_get_referer() ? remove_query_arg( array( 'said', 'n' ), (string) wp_get_referer() ) : url();
	$n    = 0;
	$said = 'none';

	if ( 'flag' === $do ) {
		B\set_flag( 'public_cta', ! empty( $_POST['on'] ) );
		$said = B\flag( 'public_cta' ) ? 'cta_on' : 'cta_off';
		if ( function_exists( 'litespeed_purge_all' ) ) {
			do_action( 'litespeed_purge_all' );
		}
	} else {
		foreach ( $ids as $id ) {
			if ( PostTypes\LISTING !== get_post_type( $id ) ) {
				continue;
			}
			if ( 'approve' === $do ) {
				$url  = 1 === count( $ids ) ? (string) wp_unslash( $_POST['url'] ?? '' ) : '';
				$r    = B\approve( $id, $url );
				$n   += 'approved' === $r ? 1 : 0;
				$said = 1 === count( $ids ) ? $r : 'approved_n';
			} elseif ( 'reject' === $do ) {
				B\reject( $id );
				$n++;
				$said = 'rejected';
			} elseif ( 'partner' === $do ) {
				$n   += B\set_partner( $id, sanitize_key( (string) ( $_POST['partner'] ?? '' ) ) ) ? 1 : 0;
				$said = 'partner';
			} elseif ( 'notes' === $do ) {
				update_post_meta( $id, B\META_NOTES, sanitize_textarea_field( wp_unslash( (string) ( $_POST['notes'] ?? '' ) ) ) );
				$n++;
				$said = 'notes';
			}
		}
	}
	wp_safe_redirect( add_query_arg( array( 'said' => $said, 'n' => $n ), $back ) );
	exit;
}

/** CSV of every audited live listing (admins only). */
function export(): void {
	if ( ! current_user_can( Hub\CAP ) ) {
		wp_die( esc_html__( 'Not allowed.', 'oria' ), 403 );
	}
	check_admin_referer( 'oria_bk_export' );
	$rows = array();
	foreach ( get_posts( array( 'post_type' => PostTypes\LISTING, 'post_status' => 'publish', 'posts_per_page' => -1, 'fields' => 'ids', 'orderby' => 'title', 'order' => 'ASC' ) ) as $id ) {
		$r = B\get( (int) $id );
		if ( $r ) {
			$rows[] = \Oria\Core\Bookings\Audit\row( (int) $id, $r );
		}
	}
	nocache_headers();
	header( 'Content-Type: text/csv; charset=utf-8' );
	header( 'Content-Disposition: attachment; filename="oria-booking-audit-' . gmdate( 'Y-m-d' ) . '.csv"' );
	$fh = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	\Oria\Core\Bookings\Audit\csv_to( $fh, $rows );
	exit;
}

function said(): array {
	// phpcs:disable WordPress.Security.NonceVerification.Recommended
	$n = (int) ( $_GET['n'] ?? 0 );
	switch ( sanitize_key( (string) ( $_GET['said'] ?? '' ) ) ) {
		case 'approved':
			return array( __( 'Approved. The link is now the listing’s booking link.', 'oria' ), 'ok' );
		case 'approved_n':
			/* translators: %d: count */
			return array( sprintf( _n( '%d link approved.', '%d links approved.', $n, 'oria' ), $n ), 'ok' );
		case 'kept':
			return array( __( 'Marked as reviewed. The listing already had a booking link, so it was left as it is.', 'oria' ), 'warn' );
		case 'invalid':
			return array( __( 'That isn’t a valid web address. Nothing changed.', 'oria' ), 'warn' );
		case 'rejected':
			/* translators: %d: count */
			return array( sprintf( _n( '%d finding rejected.', '%d findings rejected.', $n, 'oria' ), $n ), 'ok' );
		case 'partner':
			/* translators: %d: count */
			return array( sprintf( _n( 'Partner status updated on %d listing.', 'Partner status updated on %d listings.', $n, 'oria' ), $n ), 'ok' );
		case 'notes':
			return array( __( 'Notes saved.', 'oria' ), 'ok' );
		case 'cta_on':
			return array( __( 'Public booking buttons are on: listings with a booking link now say “Book online” and name the provider.', 'oria' ), 'ok' );
		case 'cta_off':
			return array( __( 'Public booking buttons are off: listing pages are back to how they were.', 'oria' ), 'ok' );
	}
	// phpcs:enable
	return array();
}

/* ----------------------------------------------------------------- render */

function render(): void {
	if ( ! current_user_can( Hub\CAP ) ) {
		wp_die( esc_html__( 'Not allowed.', 'oria' ), 403 );
	}
	$f = filters();
	if ( $f['listing'] && PostTypes\LISTING === get_post_type( $f['listing'] ) ) {
		detail( $f['listing'] );
		return;
	}
	$c      = B\counts();
	$vc     = view_counts();
	$q      = query( $f );
	$total  = (int) $q->found_posts;
	$pages  = max( 1, (int) $q->max_num_pages );
	$cats   = get_terms( array( 'taxonomy' => 'practice', 'hide_empty' => true, 'parent' => 0 ) );
	$areas  = get_terms( array( 'taxonomy' => 'area', 'hide_empty' => true, 'parent' => 0 ) );
	$said   = said();
	$cta_on = B\flag( 'public_cta' );
	$keep   = array_intersect_key( $f, array_flip( array( 'view', 's', 'cat', 'region', 'provider', 'conf', 'partner' ) ) );
	?>
	<div class="wrap oh-hub oh-ls oh-bk">
		<hr class="wp-header-end">
		<header class="oh-ls__top">
			<div>
				<p class="oh-eyebrow"><a href="<?php echo esc_url( Hub\url() ); ?>">&larr; <?php esc_html_e( 'Oria hub', 'oria' ); ?></a></p>
				<h1 class="oh-ls__title"><?php esc_html_e( 'Bookings', 'oria' ); ?></h1>
				<p class="oh-muted oh-bk__lede"><?php esc_html_e( 'How each listing takes bookings, found by checking their own website. Nothing here is public until you approve it.', 'oria' ); ?></p>
			</div>
			<div class="oh-ls__top-acts">
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="oh-bk__flag">
					<?php wp_nonce_field( 'oria_bk' ); ?>
					<input type="hidden" name="action" value="oria_bk"><input type="hidden" name="do" value="flag">
					<input type="hidden" name="on" value="<?php echo $cta_on ? '' : '1'; ?>">
					<span class="oh-sw oh-sw--<?php echo $cta_on ? 'on' : 'off'; ?>"><?php echo $cta_on ? esc_html__( 'Public buttons on', 'oria' ) : esc_html__( 'Public buttons off', 'oria' ); ?></span>
					<button type="submit" class="oh-btn oh-btn--sm oh-btn--quiet" data-confirm="<?php echo esc_attr( $cta_on ? __( 'Turn public booking buttons off? Listing pages go back to “Book a session” with no provider shown.', 'oria' ) : __( 'Turn public booking buttons on? Listings that have a booking link will show “Book online” and name the provider (Fresha, Mindbody…).', 'oria' ) ); ?>"><?php echo $cta_on ? esc_html__( 'Turn off', 'oria' ) : esc_html__( 'Turn on', 'oria' ); ?></button>
				</form>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<?php wp_nonce_field( 'oria_bk_export' ); ?>
					<input type="hidden" name="action" value="oria_bk_export">
					<button type="submit" class="oh-btn oh-btn--quiet"><span class="dashicons dashicons-download" aria-hidden="true"></span><?php esc_html_e( 'Export CSV', 'oria' ); ?></button>
				</form>
			</div>
		</header>

		<?php if ( $said ) : ?>
			<p class="oh-card oh-said oh-said--<?php echo esc_attr( $said[1] ); ?>" role="status"><span class="dashicons dashicons-<?php echo 'ok' === $said[1] ? 'yes-alt' : 'warning'; ?>" aria-hidden="true"></span><?php echo esc_html( $said[0] ); ?></p>
		<?php endif; ?>

		<section class="oh-card oh-bk__sum" aria-label="<?php esc_attr_e( 'Audit progress', 'oria' ); ?>">
			<?php
			$live    = max( 1, (int) ( $c['live'] ?? 0 ) );
			$audited = (int) ( $c['audited'] ?? 0 );
			$partner = (int) ( $c['partner_pilot'] ?? 0 ) + (int) ( $c['partner_active'] ?? 0 );
			?>
			<div><span class="oh-bk__big"><?php echo esc_html( number_format_i18n( $audited ) ); ?></span><span class="oh-muted"> / <?php echo esc_html( number_format_i18n( (int) ( $c['live'] ?? 0 ) ) ); ?> <?php esc_html_e( 'live listings checked', 'oria' ); ?></span>
				<span class="oh-meter oh-meter--wide"><span style="width:<?php echo (int) round( 100 * $audited / $live ); ?>%"></span></span></div>
			<div><span class="oh-bk__big"><?php echo esc_html( number_format_i18n( (int) ( $c['has_link'] ?? 0 ) ) ); ?></span><span class="oh-muted"> <?php esc_html_e( 'with a public booking link', 'oria' ); ?></span></div>
			<div><span class="oh-bk__big"><?php echo esc_html( number_format_i18n( (int) ( $c['partner_interested'] ?? 0 ) ) ); ?></span><span class="oh-muted"> <?php esc_html_e( 'interested', 'oria' ); ?></span> · <span class="oh-bk__big"><?php echo esc_html( number_format_i18n( $partner ) ); ?></span><span class="oh-muted"> <?php esc_html_e( 'pilot or active partners', 'oria' ); ?></span></div>
		</section>

		<nav class="oh-tabs" aria-label="<?php esc_attr_e( 'Booking views', 'oria' ); ?>">
			<?php foreach ( views() as $key => $v ) : ?>
				<a class="oh-tab<?php echo $key === $f['view'] ? ' is-current' : ''; ?><?php echo 'review' === $key && $vc[ $key ] ? ' is-hot' : ''; ?>" href="<?php echo esc_url( url( array_merge( $keep, array( 'view' => $key ) ) ) ); ?>"<?php echo $key === $f['view'] ? ' aria-current="page"' : ''; ?>>
					<span class="oh-tab__n"><?php echo esc_html( number_format_i18n( $vc[ $key ] ) ); ?></span>
					<span class="oh-tab__l"><?php echo esc_html( $v['label'] ); ?></span>
				</a>
			<?php endforeach; ?>
		</nav>

		<form class="oh-card oh-filters" method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>">
			<input type="hidden" name="page" value="<?php echo esc_attr( SLUG ); ?>">
			<input type="hidden" name="view" value="<?php echo esc_attr( $f['view'] ); ?>">
			<label class="screen-reader-text" for="oh-bk-s"><?php esc_html_e( 'Search listings', 'oria' ); ?></label>
			<input id="oh-bk-s" class="oh-filters__s" type="search" name="s" value="<?php echo esc_attr( $f['s'] ); ?>" placeholder="<?php esc_attr_e( 'Search by name…', 'oria' ); ?>">
			<?php
			select( 'cat', __( 'Every category', 'oria' ), term_options( $cats ), $f['cat'] );
			select( 'region', __( 'Everywhere', 'oria' ), term_options( $areas ), $f['region'] );
			select( 'provider', __( 'Any provider', 'oria' ), array_map( static fn( array $p ): string => $p['label'], B\providers() ), $f['provider'] );
			select( 'conf', __( 'Any confidence', 'oria' ), array( 'high' => __( 'High', 'oria' ), 'medium' => __( 'Medium', 'oria' ), 'low' => __( 'Low', 'oria' ) ), $f['conf'] );
			select( 'partner', __( 'Any partner status', 'oria' ), B\PARTNER, $f['partner'] );
			?>
			<button type="submit" class="oh-btn"><?php esc_html_e( 'Apply', 'oria' ); ?></button>
		</form>

		<p class="oh-ls__count"><?php echo esc_html( $total ? sprintf( /* translators: %s: count */ _n( '%s listing', '%s listings', $total, 'oria' ), number_format_i18n( $total ) ) : __( 'No listings match.', 'oria' ) ); ?></p>

		<?php if ( $q->posts ) : ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="oh-bk-bulk">
				<?php wp_nonce_field( 'oria_bk' ); ?>
				<input type="hidden" name="action" value="oria_bk">
				<div class="oh-card oh-tablewrap">
					<table class="oh-table">
						<thead>
							<tr>
								<th scope="col" class="oh-bk__cb"><input type="checkbox" data-oh-all aria-label="<?php esc_attr_e( 'Select all on this page', 'oria' ); ?>"></th>
								<th scope="col"><?php esc_html_e( 'Listing', 'oria' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Finding', 'oria' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Evidence', 'oria' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Link', 'oria' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Partner', 'oria' ); ?></th>
								<th scope="col"><span class="screen-reader-text"><?php esc_html_e( 'Actions', 'oria' ); ?></span></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $q->posts as $p ) : ?>
								<?php
								$id     = (int) $p->ID;
								$r      = B\get( $id );
								$status = (string) get_post_meta( $id, B\META_STATUS, true );
								$review = (string) get_post_meta( $id, B\META_REVIEW, true );
								$live   = (string) get_post_meta( $id, 'booking_url', true );
								$found  = (string) ( $r['booking_url'] ?? '' );
								$name   = html_entity_decode( get_the_title( $p ), ENT_QUOTES, 'UTF-8' );
								$cats_n = wp_get_object_terms( $id, 'practice', array( 'fields' => 'names', 'number' => 1 ) );
								?>
								<tr>
									<td class="oh-bk__cb"><input type="checkbox" name="ids[]" value="<?php echo (int) $id; ?>" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: name */ __( 'Select %s', 'oria' ), $name ) ); ?>"></td>
									<th scope="row" class="oh-l">
										<span class="oh-l__text">
											<a class="oh-l__name" href="<?php echo esc_url( url( array( 'listing' => $id ) ) ); ?>"><?php echo esc_html( $name ); ?></a>
											<span class="oh-l__sub"><?php echo esc_html( is_array( $cats_n ) && $cats_n ? html_entity_decode( $cats_n[0], ENT_QUOTES, 'UTF-8' ) : '' ); ?><?php $site = (string) get_post_meta( $id, 'website', true ); ?><?php if ( $site ) : ?> · <a href="<?php echo esc_url( $site ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( (string) preg_replace( '#^www\.#', '', (string) wp_parse_url( $site, PHP_URL_HOST ) ) ); ?></a><?php endif; ?></span>
										</span>
									</th>
									<td>
										<?php if ( '' === $status ) : ?>
											<span class="oh-muted"><?php esc_html_e( 'Not checked', 'oria' ); ?></span>
										<?php else : ?>
											<span class="oh-pill oh-bk-st--<?php echo esc_attr( $status ); ?>"><?php echo esc_html( B\STATUSES[ $status ] ?? $status ); ?></span>
											<?php if ( ! empty( $r['provider'] ) ) : ?><span class="oh-l__sub"><strong><?php echo esc_html( B\label( (string) $r['provider'] ) ); ?></strong></span><?php endif; ?>
											<span class="oh-l__sub oh-bk-conf--<?php echo esc_attr( (string) ( $r['confidence'] ?? '' ) ); ?>"><?php echo esc_html( ucfirst( (string) ( $r['confidence'] ?? '' ) ) ); ?> <?php esc_html_e( 'confidence', 'oria' ); ?></span>
										<?php endif; ?>
									</td>
									<td class="oh-bk__ev">
										<?php echo esc_html( mb_strimwidth( (string) ( $r['evidence'] ?? '' ), 0, 140, '…' ) ); ?>
										<?php if ( ! empty( $r['evidence_url'] ) ) : ?><a class="oh-l__sub" href="<?php echo esc_url( (string) $r['evidence_url'] ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Where we saw it', 'oria' ); ?> &#8599;</a><?php endif; ?>
									</td>
									<td class="oh-bk__link">
										<?php if ( $live ) : ?>
											<span class="oh-pill oh-pill--publish"><?php esc_html_e( 'Live', 'oria' ); ?></span>
											<a class="oh-l__sub" href="<?php echo esc_url( $live ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( mb_strimwidth( (string) preg_replace( '#^https?://(www\.)?#', '', $live ), 0, 40, '…' ) ); ?></a>
										<?php elseif ( $found ) : ?>
											<span class="oh-pill oh-pill--<?php echo 'rejected' === $review ? 'draft' : 'pending'; ?>"><?php echo 'rejected' === $review ? esc_html__( 'Rejected', 'oria' ) : esc_html__( 'Found', 'oria' ); ?></span>
											<a class="oh-l__sub" href="<?php echo esc_url( $found ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( mb_strimwidth( (string) preg_replace( '#^https?://(www\.)?#', '', $found ), 0, 40, '…' ) ); ?></a>
										<?php else : ?>
											<span class="oh-muted">–</span>
										<?php endif; ?>
									</td>
									<td><span class="oh-l__sub"><?php echo esc_html( B\PARTNER[ (string) get_post_meta( $id, B\META_PARTNER, true ) ] ?? B\PARTNER['uncontacted'] ); ?></span></td>
									<td class="oh-acts">
										<?php if ( 'pending' === $review && $found ) : ?>
											<button type="submit" class="oh-btn oh-btn--sm" name="one" value="<?php echo (int) $id; ?>" data-confirm="<?php echo esc_attr( sprintf( /* translators: 1: name, 2: url */ __( 'Make this %1$s’s public booking link? %2$s', 'oria' ), $name, $found ) ); ?>"><?php esc_html_e( 'Approve', 'oria' ); ?></button>
										<?php endif; ?>
										<a class="oh-btn oh-btn--sm oh-btn--quiet" href="<?php echo esc_url( url( array( 'listing' => $id ) ) ); ?>"><?php esc_html_e( 'Details', 'oria' ); ?></a>
									</td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>
				<div class="oh-card oh-bk__bulk">
					<label for="oh-bk-do"><?php esc_html_e( 'With the ticked listings:', 'oria' ); ?></label>
					<select id="oh-bk-do" name="do">
						<option value="approve"><?php esc_html_e( 'Approve the found link', 'oria' ); ?></option>
						<option value="reject"><?php esc_html_e( 'Reject the finding', 'oria' ); ?></option>
						<option value="partner"><?php esc_html_e( 'Set partner status…', 'oria' ); ?></option>
					</select>
					<label class="screen-reader-text" for="oh-bk-partner"><?php esc_html_e( 'Partner status', 'oria' ); ?></label>
					<select id="oh-bk-partner" name="partner">
						<?php foreach ( B\PARTNER as $k => $l ) : ?><option value="<?php echo esc_attr( $k ); ?>"><?php echo esc_html( $l ); ?></option><?php endforeach; ?>
					</select>
					<button type="submit" class="oh-btn" data-confirm="<?php esc_attr_e( 'Apply this to every ticked listing? Approving copies each found link into the listing’s public booking link (only where it has none).', 'oria' ); ?>"><?php esc_html_e( 'Apply', 'oria' ); ?></button>
				</div>
			</form>

			<?php if ( $pages > 1 ) : ?>
				<nav class="oh-pages" aria-label="<?php esc_attr_e( 'Pages', 'oria' ); ?>">
					<?php for ( $n = 1; $n <= $pages; $n++ ) : ?>
						<a class="<?php echo $n === $f['paged'] ? 'is-current' : ''; ?>" href="<?php echo esc_url( url( array_merge( $keep, array( 'paged' => $n ) ) ) ); ?>"<?php echo $n === $f['paged'] ? ' aria-current="page"' : ''; ?>><?php echo (int) $n; ?></a>
					<?php endfor; ?>
				</nav>
			<?php endif; ?>
		<?php elseif ( ! $audited ) : ?>
			<div class="oh-card oh-clearmsg">
				<p><strong><?php esc_html_e( 'No listings have been checked yet.', 'oria' ); ?></strong></p>
				<p class="oh-muted"><?php esc_html_e( 'The audit runs from the server in small, slow batches. Start with a dry run, which stores nothing:', 'oria' ); ?></p>
				<p><code>wp oria booking-audit run --limit=20 --dry-run</code></p>
			</div>
		<?php else : ?>
			<p class="oh-card oh-clearmsg oh-muted"><?php esc_html_e( 'Nothing here. Try another tab, or clear a filter.', 'oria' ); ?> <a href="<?php echo esc_url( url( array( 'view' => $f['view'] ) ) ); ?>"><?php esc_html_e( 'Clear filters', 'oria' ); ?></a></p>
		<?php endif; ?>
	</div>
	<?php
}

/** One listing: everything we found, its history, notes and decisions. */
function detail( int $id ): void {
	$r      = B\get( $id );
	$name   = html_entity_decode( get_the_title( $id ), ENT_QUOTES, 'UTF-8' );
	$live   = (string) get_post_meta( $id, 'booking_url', true );
	$review = (string) get_post_meta( $id, B\META_REVIEW, true );
	$status = (string) get_post_meta( $id, B\META_STATUS, true );
	$said   = said();
	$form   = static function ( string $do, string $inner, string $confirm = '' ) use ( $id ): void {
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="oh-bk__form">
			<?php wp_nonce_field( 'oria_bk' ); ?>
			<input type="hidden" name="action" value="oria_bk"><input type="hidden" name="do" value="<?php echo esc_attr( $do ); ?>"><input type="hidden" name="ids[]" value="<?php echo (int) $id; ?>">
			<?php echo $inner; // phpcs:ignore WordPress.Security.EscapeOutput -- built from escaped parts below. ?>
		</form>
		<?php
	};
	?>
	<div class="wrap oh-hub oh-ls oh-bk">
		<hr class="wp-header-end">
		<header class="oh-ls__top">
			<div>
				<p class="oh-eyebrow"><a href="<?php echo esc_url( url() ); ?>">&larr; <?php esc_html_e( 'Bookings', 'oria' ); ?></a></p>
				<h1 class="oh-ls__title"><?php echo esc_html( $name ); ?></h1>
			</div>
			<div class="oh-ls__top-acts">
				<a class="oh-btn oh-btn--quiet" href="<?php echo esc_url( (string) get_edit_post_link( $id, 'raw' ) ); ?>"><?php esc_html_e( 'Edit listing', 'oria' ); ?></a>
				<a class="oh-btn oh-btn--quiet" href="<?php echo esc_url( (string) get_permalink( $id ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'View', 'oria' ); ?></a>
			</div>
		</header>
		<?php if ( $said ) : ?>
			<p class="oh-card oh-said oh-said--<?php echo esc_attr( $said[1] ); ?>" role="status"><span class="dashicons dashicons-<?php echo 'ok' === $said[1] ? 'yes-alt' : 'warning'; ?>" aria-hidden="true"></span><?php echo esc_html( $said[0] ); ?></p>
		<?php endif; ?>

		<div class="oh-bk__cols">
			<section class="oh-card oh-bk__panel">
				<h2><?php esc_html_e( 'What the audit found', 'oria' ); ?></h2>
				<?php if ( ! $r ) : ?>
					<p class="oh-muted"><?php esc_html_e( 'Not checked yet.', 'oria' ); ?> <code>wp oria booking-audit run --ids=<?php echo (int) $id; ?></code></p>
				<?php else : ?>
					<dl class="oh-bk__dl">
						<dt><?php esc_html_e( 'Finding', 'oria' ); ?></dt><dd><span class="oh-pill oh-bk-st--<?php echo esc_attr( $status ); ?>"><?php echo esc_html( B\STATUSES[ $status ] ?? $status ); ?></span> <?php echo esc_html( B\label( (string) ( $r['provider'] ?? '' ) ) ); ?> · <?php echo esc_html( ucfirst( (string) ( $r['confidence'] ?? '' ) ) ); ?> <?php esc_html_e( 'confidence', 'oria' ); ?></dd>
						<dt><?php esc_html_e( 'Evidence', 'oria' ); ?></dt><dd><?php echo esc_html( (string) ( $r['evidence'] ?? '' ) ); ?><?php if ( ! empty( $r['evidence_url'] ) ) : ?><br><a href="<?php echo esc_url( (string) $r['evidence_url'] ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( (string) $r['evidence_url'] ); ?></a><?php endif; ?></dd>
						<?php if ( ! empty( $r['contact'] ) && 'contact' !== $status ) : ?><dt><?php esc_html_e( 'Also says', 'oria' ); ?></dt><dd><?php echo esc_html( (string) $r['contact'] ); ?></dd><?php endif; ?>
						<?php if ( ! empty( $r['others'] ) ) : ?><dt><?php esc_html_e( 'Other tools seen', 'oria' ); ?></dt><dd><?php echo esc_html( implode( ', ', array_map( '\Oria\Core\Bookings\label', (array) $r['others'] ) ) ); ?></dd><?php endif; ?>
						<dt><?php esc_html_e( 'Pages checked', 'oria' ); ?></dt><dd><?php echo $r['pages'] ? wp_kses_post( implode( '<br>', array_map( static fn( string $u ): string => '<a href="' . esc_url( $u ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $u ) . '</a>', (array) $r['pages'] ) ) ) : '<span class="oh-muted">' . esc_html( (string) ( $r['note'] ?? '' ) ?: '–' ) . '</span>'; ?></dd>
						<dt><?php esc_html_e( 'Checked', 'oria' ); ?></dt><dd><?php echo esc_html( ! empty( $r['checked_at'] ) ? wp_date( 'j M Y, g:ia', (int) strtotime( (string) $r['checked_at'] ) ) : '' ); ?></dd>
						<?php if ( ! empty( $r['reviewed']['at'] ) ) : ?>
							<?php $who = get_userdata( (int) $r['reviewed']['by'] ); ?>
							<dt><?php esc_html_e( 'Reviewed', 'oria' ); ?></dt><dd><?php echo esc_html( ucfirst( (string) $r['reviewed']['decision'] ) . ' · ' . wp_date( 'j M Y', (int) strtotime( (string) $r['reviewed']['at'] ) ) . ( $who ? ' · ' . $who->display_name : '' ) ); ?></dd>
						<?php endif; ?>
					</dl>
					<?php if ( ! empty( $r['history'] ) ) : ?>
						<h3><?php esc_html_e( 'Earlier checks', 'oria' ); ?></h3>
						<ul class="oh-bk__hist">
							<?php foreach ( (array) $r['history'] as $h ) : ?>
								<li><?php echo esc_html( wp_date( 'j M Y', (int) strtotime( (string) ( $h['checked_at'] ?? '' ) ) ) . ' · ' . ( B\STATUSES[ $h['status'] ?? '' ] ?? '' ) . ( ! empty( $h['provider'] ) ? ' · ' . B\label( (string) $h['provider'] ) : '' ) ); ?></li>
							<?php endforeach; ?>
						</ul>
					<?php endif; ?>
				<?php endif; ?>
			</section>

			<section class="oh-card oh-bk__panel">
				<h2><?php esc_html_e( 'Public booking link', 'oria' ); ?></h2>
				<?php if ( $live ) : ?>
					<p><span class="oh-pill oh-pill--publish"><?php esc_html_e( 'Live', 'oria' ); ?></span> <a href="<?php echo esc_url( $live ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( $live ); ?></a></p>
					<p class="oh-muted"><?php esc_html_e( 'This listing already has a booking link, so the audit never replaces it. Change it on the listing itself if it’s wrong.', 'oria' ); ?></p>
				<?php else : ?>
					<?php
					$found = (string) ( $r['booking_url'] ?? '' );
					ob_start();
					?>
					<label for="oh-bk-url"><?php esc_html_e( 'Link to publish', 'oria' ); ?></label>
					<input id="oh-bk-url" type="url" name="url" value="<?php echo esc_attr( $found ); ?>" placeholder="https://" class="oh-bk__url" required>
					<p class="oh-muted"><?php esc_html_e( 'Open it first and check it really books this business. Approving puts it on the listing page as its booking link.', 'oria' ); ?></p>
					<button type="submit" class="oh-btn" data-confirm="<?php esc_attr_e( 'Publish this as the listing’s booking link?', 'oria' ); ?>"><?php esc_html_e( 'Approve and publish', 'oria' ); ?></button>
					<?php
					$form( 'approve', (string) ob_get_clean() );
					if ( $found && 'rejected' !== $review ) {
						$form( 'reject', '<button type="submit" class="oh-btn oh-btn--quiet">' . esc_html__( 'Reject this finding', 'oria' ) . '</button>' );
					}
					?>
				<?php endif; ?>

				<h2><?php esc_html_e( 'Partner status', 'oria' ); ?></h2>
				<?php
				$cur = (string) get_post_meta( $id, B\META_PARTNER, true ) ?: 'uncontacted';
				$opt = '';
				foreach ( B\PARTNER as $k => $l ) {
					$opt .= '<option value="' . esc_attr( $k ) . '"' . selected( $cur, $k, false ) . '>' . esc_html( $l ) . '</option>';
				}
				$form( 'partner', '<label class="screen-reader-text" for="oh-bk-p">' . esc_html__( 'Partner status', 'oria' ) . '</label><select id="oh-bk-p" name="partner">' . $opt . '</select> <button type="submit" class="oh-btn oh-btn--sm">' . esc_html__( 'Save', 'oria' ) . '</button><p class="oh-muted">' . esc_html__( 'For your own tracking. Nothing is sent to the business.', 'oria' ) . '</p>' );
				?>

				<h2><?php esc_html_e( 'Notes', 'oria' ); ?></h2>
				<?php
				$form( 'notes', '<label class="screen-reader-text" for="oh-bk-n">' . esc_html__( 'Notes', 'oria' ) . '</label><textarea id="oh-bk-n" name="notes" rows="4" class="oh-bk__notes">' . esc_textarea( (string) get_post_meta( $id, B\META_NOTES, true ) ) . '</textarea><button type="submit" class="oh-btn oh-btn--sm">' . esc_html__( 'Save notes', 'oria' ) . '</button><p class="oh-muted">' . esc_html__( 'Private to admins. Never shown on the site.', 'oria' ) . '</p>' );
				?>
			</section>
		</div>
	</div>
	<?php
}

/* ---------------------------------------------------------------- helpers */

/** @param array<string, string> $options */
function select( string $name, string $all, array $options, string $current ): void {
	printf( '<label class="screen-reader-text" for="oh-bk-%1$s">%2$s</label><select id="oh-bk-%1$s" name="%1$s"><option value="">%2$s</option>', esc_attr( $name ), esc_html( $all ) );
	foreach ( $options as $k => $l ) {
		printf( '<option value="%s"%s>%s</option>', esc_attr( (string) $k ), selected( $current, (string) $k, false ), esc_html( $l ) );
	}
	echo '</select>';
}

/** @return array<string, string> */
function term_options( $terms ): array {
	$out = array();
	foreach ( is_array( $terms ) ? $terms : array() as $t ) {
		$out[ $t->slug ] = html_entity_decode( $t->name, ENT_QUOTES, 'UTF-8' );
	}
	return $out;
}
