<?php
/**
 * Listings, as a working screen rather than a WordPress table.
 *
 * The stock list shows a title and a date. Running the directory needs to
 * see, per listing: is it live, who owns it and on what plan, how complete
 * it is, whether it has a photo, and whether anybody is looking at it --
 * and to cut the list by those things. This is that screen. It edits
 * nothing itself: a row opens the listing's own editor, and the one action
 * it offers (approve a pending listing) goes through the hub's handler.
 *
 * Server-rendered and addressable: every tab, filter, search and page is a
 * URL, so the back button works and a view can be bookmarked.
 */

declare(strict_types=1);

namespace Oria\Core\Hub\Listings;

use Oria\Core\Hub;
use Oria\Core\PostTypes;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const SLUG = 'oria-listings';
const PER  = 25;

function bootstrap(): void {
	add_action( 'admin_menu', __NAMESPACE__ . '\menu', 6 );
	add_action( 'admin_enqueue_scripts', __NAMESPACE__ . '\assets' );
	add_action( 'load-edit.php', __NAMESPACE__ . '\take_over' );
	// A listing saved, trashed or re-planned changes the tab counts.
	foreach ( array( 'save_post_' . PostTypes\LISTING, 'deleted_post', 'trashed_post' ) as $hook ) {
		add_action( $hook, __NAMESPACE__ . '\forget_counts' );
	}
}

function menu(): void {
	add_submenu_page( Hub\SLUG, __( 'Listings', 'oria' ), __( 'Listings', 'oria' ), Hub\CAP, SLUG, __NAMESPACE__ . '\render' );
}

function assets( string $hook ): void {
	if ( false === strpos( $hook, '_page_' . SLUG ) ) {
		return;
	}
	wp_enqueue_style( 'oria-hub', ORIA_CORE_URL . 'assets/hub.css', array( 'dashicons' ), (string) filemtime( ORIA_CORE_DIR . 'assets/hub.css' ) );
	wp_enqueue_script( 'oria-hub', ORIA_CORE_URL . 'assets/hub.js', array(), (string) filemtime( ORIA_CORE_DIR . 'assets/hub.js' ), true );
}

/**
 * The ordinary "Listings" menu opens this screen.
 *
 * Dale opened Listings, saw the stock table and reasonably concluded
 * nothing had changed (6 Dec 2026): a better screen behind a second menu
 * is a screen nobody finds. Only the bare landing is redirected -- any
 * link that carries a filter, a search, a bulk action or "classic=1"
 * still reaches WordPress's own list, which is where bulk edits live.
 */
function take_over(): void {
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- deciding where a menu link lands.
	if ( PostTypes\LISTING !== ( $_GET['post_type'] ?? '' ) || ! current_user_can( Hub\CAP ) ) {
		return;
	}
	if ( array_diff( array_keys( $_GET ), array( 'post_type' ) ) ) {
		return;
	}
	// phpcs:enable
	wp_safe_redirect( admin_url( 'admin.php?page=' . SLUG ) );
	exit;
}

function forget_counts(): void {
	delete_transient( 'oria_hub_listing_counts' );
}

/* ---------------------------------------------------------------- filters */

/** The tabs: what each one means as a query. @return array<string, array{label:string, args:array}> */
function views(): array {
	$plan = static fn( string $v ): array => array( 'post_status' => 'publish', 'meta_query' => array( array( 'key' => 'claim_status', 'value' => $v ) ) ); // phpcs:ignore WordPress.DB.SlowDBQuery
	return array(
		'all'       => array( 'label' => __( 'All', 'oria' ), 'args' => array( 'post_status' => array( 'publish', 'pending', 'draft', 'future', 'private' ) ) ),
		'live'      => array( 'label' => __( 'Live', 'oria' ), 'args' => array( 'post_status' => 'publish' ) ),
		'pending'   => array( 'label' => __( 'To approve', 'oria' ), 'args' => array( 'post_status' => 'pending' ) ),
		'draft'     => array( 'label' => __( 'Drafts', 'oria' ), 'args' => array( 'post_status' => 'draft' ) ),
		'featured'  => array( 'label' => __( 'Featured', 'oria' ), 'args' => $plan( 'featured' ) ),
		'claimed'   => array( 'label' => __( 'Claimed', 'oria' ), 'args' => $plan( 'claimed' ) ),
		'unclaimed' => array(
			'label' => __( 'Unclaimed', 'oria' ),
			'args'  => array(
				'post_status' => 'publish',
				// phpcs:ignore WordPress.DB.SlowDBQuery
				'meta_query'  => array( 'relation' => 'OR', array( 'key' => 'claim_status', 'compare' => 'NOT EXISTS' ), array( 'key' => 'claim_status', 'value' => array( 'claimed', 'featured' ), 'compare' => 'NOT IN' ) ),
			),
		),
		'nophoto'   => array(
			'label' => __( 'No photo', 'oria' ),
			'args'  => array(
				'post_status' => 'publish',
				// phpcs:ignore WordPress.DB.SlowDBQuery
				'meta_query'  => array( 'relation' => 'AND', array( 'key' => '_thumbnail_id', 'compare' => 'NOT EXISTS' ), array( 'key' => '_oria_gphotos', 'compare' => 'NOT EXISTS' ), array( 'relation' => 'OR', array( 'key' => 'gallery', 'compare' => 'NOT EXISTS' ), array( 'key' => 'gallery', 'value' => array( '', 'a:0:{}' ), 'compare' => 'IN' ) ) ),
			),
		),
	);
}

/** What the address bar asks for, cleaned. */
function filters(): array {
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only list filters.
	$get  = static fn( string $k ): string => isset( $_GET[ $k ] ) ? sanitize_text_field( wp_unslash( (string) $_GET[ $k ] ) ) : '';
	$view = sanitize_key( $get( 'view' ) );
	$sort = sanitize_key( $get( 'sort' ) );
	$f    = array(
		'view'   => isset( views()[ $view ] ) ? $view : 'all',
		's'      => trim( $get( 's' ) ),
		'cat'    => sanitize_title( $get( 'cat' ) ),
		'region' => sanitize_title( $get( 'region' ) ),
		'sort'   => in_array( $sort, array( 'updated', 'new', 'name', 'stale' ), true ) ? $sort : 'updated',
		'paged'  => max( 1, (int) $get( 'paged' ) ),
	);
	// phpcs:enable
	return $f;
}

function url( array $f, array $over = array() ): string {
	$f    = array_merge( $f, $over );
	$args = array_filter(
		array(
			'page'   => SLUG,
			'view'   => 'all' !== $f['view'] ? $f['view'] : '',
			's'      => $f['s'],
			'cat'    => $f['cat'],
			'region' => $f['region'],
			'sort'   => 'updated' !== $f['sort'] ? $f['sort'] : '',
			'paged'  => $f['paged'] > 1 ? $f['paged'] : '',
		)
	);
	return add_query_arg( array_map( 'rawurlencode', array_map( 'strval', $args ) ), admin_url( 'admin.php' ) );
}

function query( array $f ): \WP_Query {
	$args = array_merge(
		array(
			'post_type'      => PostTypes\LISTING,
			'posts_per_page' => PER,
			'paged'          => $f['paged'],
		),
		views()[ $f['view'] ]['args']
	);
	$sorts = array(
		'updated' => array( 'modified', 'DESC' ),
		'stale'   => array( 'modified', 'ASC' ),
		'new'     => array( 'date', 'DESC' ),
		'name'    => array( 'title', 'ASC' ),
	);
	list( $args['orderby'], $args['order'] ) = $sorts[ $f['sort'] ];

	if ( '' !== $f['s'] ) {
		if ( ctype_digit( $f['s'] ) ) {
			$args['p'] = (int) $f['s'];
		} else {
			$args['s'] = $f['s'];
		}
	}
	$tax = array();
	if ( '' !== $f['cat'] ) {
		$tax[] = array( 'taxonomy' => 'practice', 'field' => 'slug', 'terms' => $f['cat'] );
	}
	if ( '' !== $f['region'] ) {
		$tax[] = array( 'taxonomy' => 'area', 'field' => 'slug', 'terms' => $f['region'] ); // children included by default
	}
	if ( $tax ) {
		$args['tax_query'] = $tax; // phpcs:ignore WordPress.DB.SlowDBQuery
	}
	return new \WP_Query( $args );
}

/** How many listings sit under each tab (no other filter applied). Cached ten minutes. */
function counts(): array {
	$c = get_transient( 'oria_hub_listing_counts' );
	if ( is_array( $c ) ) {
		return $c;
	}
	$c = array();
	foreach ( views() as $key => $v ) {
		$q         = new \WP_Query( array_merge( array( 'post_type' => PostTypes\LISTING, 'posts_per_page' => 1, 'fields' => 'ids' ), $v['args'] ) );
		$c[ $key ] = (int) $q->found_posts;
	}
	set_transient( 'oria_hub_listing_counts', $c, 10 * MINUTE_IN_SECONDS );
	return $c;
}

/* ------------------------------------------------------------------- rows */

/** Everything one row shows. */
function row( \WP_Post $p ): array {
	$id     = (int) $p->ID;
	$plan   = (string) get_post_meta( $id, 'claim_status', true );
	$plan   = in_array( $plan, array( 'claimed', 'featured' ), true ) ? $plan : 'unclaimed';
	$owner  = get_userdata( (int) get_post_meta( $id, 'claimed_by', true ) );
	// The suburb when there is one, else the region.
	$areas  = wp_get_object_terms( $id, 'area' );
	$areas  = is_array( $areas ) ? $areas : array();
	usort( $areas, static fn( $a, $b ): int => (int) ( 0 === (int) $a->parent ) <=> (int) ( 0 === (int) $b->parent ) );
	$area   = $areas ? array( html_entity_decode( $areas[0]->name, ENT_QUOTES, 'UTF-8' ) ) : array();
	$cats   = wp_get_object_terms( $id, 'practice', array( 'fields' => 'names' ) );
	$score  = function_exists( '\Oria\Core\ListingEditor\score' ) ? \Oria\Core\ListingEditor\score( $id ) : array( 'pct' => 0, 'missing' => array() );
	// A gallery is the owner's own photos too: the listing page shows it before anything else.
	$photo  = ( has_post_thumbnail( $id ) || get_post_meta( $id, 'gallery', true ) ) ? 'own' : ( get_post_meta( $id, '_oria_gphotos', true ) ? 'google' : 'none' );
	$views  = 0;
	$taps   = 0;
	$stats  = get_post_meta( $id, '_oria_stats', true );
	$cutoff = gmdate( 'Y-m-d', time() - 30 * DAY_IN_SECONDS );
	foreach ( is_array( $stats ) ? $stats : array() as $day => $r ) {
		if ( $day < $cutoff || ! is_array( $r ) ) {
			continue;
		}
		$views += (int) ( $r['view'] ?? 0 );
		foreach ( Hub\ACTIONS as $t ) {
			$taps += (int) ( $r[ $t ] ?? 0 );
		}
	}
	return array(
		'id'      => $id,
		'title'   => html_entity_decode( get_the_title( $p ) ?: __( '(no name)', 'oria' ), ENT_QUOTES, 'UTF-8' ),
		'status'  => $p->post_status,
		'plan'    => $plan,
		'owner'   => $owner ? $owner->user_email : '',
		'area'    => is_array( $area ) && $area ? (string) $area[0] : '',
		'cats'    => is_array( $cats ) ? array_map( static fn( string $n ): string => html_entity_decode( $n, ENT_QUOTES, 'UTF-8' ), $cats ) : array(),
		'pct'     => (int) $score['pct'],
		'missing' => array_values( array_filter( array_map( static fn( $m ): string => (string) ( $m['label'] ?? '' ), (array) $score['missing'] ) ) ),
		'photo'   => $photo,
		'thumb'   => function_exists( '\Oria\Theme\listing_image' ) ? (string) \Oria\Theme\listing_image( $id, 'thumbnail' ) : '',
		'views'   => $views,
		'taps'    => $taps,
		'updated' => human_time_diff( (int) strtotime( $p->post_modified ), (int) current_time( 'timestamp' ) ),
		'edit'    => (string) get_edit_post_link( $id, 'raw' ),
		'view'    => 'publish' === $p->post_status ? (string) get_permalink( $p ) : (string) get_preview_post_link( $p ),
		'needs'   => 'pending' === $p->post_status ? Hub\needs( $id ) : array(),
	);
}

/* ----------------------------------------------------------------- render */

function render(): void {
	if ( ! current_user_can( Hub\CAP ) ) {
		wp_die( esc_html__( 'Not allowed.', 'oria' ), 403 );
	}
	$f      = filters();
	$q      = query( $f );
	$counts = counts();
	$total  = (int) $q->found_posts;
	$pages  = max( 1, (int) $q->max_num_pages );
	$from   = $total ? ( $f['paged'] - 1 ) * PER + 1 : 0;
	$to     = min( $total, $f['paged'] * PER );
	$cats   = get_terms( array( 'taxonomy' => 'practice', 'hide_empty' => true, 'parent' => 0 ) );
	$areas  = get_terms( array( 'taxonomy' => 'area', 'hide_empty' => true, 'parent' => 0 ) );
	$plans  = array( 'featured' => __( 'Featured', 'oria' ), 'claimed' => __( 'Claimed', 'oria' ), 'unclaimed' => __( 'Unclaimed', 'oria' ) );
	$states = array( 'publish' => __( 'Live', 'oria' ), 'pending' => __( 'To approve', 'oria' ), 'draft' => __( 'Draft', 'oria' ), 'future' => __( 'Scheduled', 'oria' ), 'private' => __( 'Private', 'oria' ) );
	$active = array_filter( array( 's' => $f['s'], 'cat' => $f['cat'], 'region' => $f['region'] ) );
	$said   = Hub\notice();
	?>
	<div class="wrap oh-hub oh-ls">
		<hr class="wp-header-end"><?php // WordPress puts its own notices here, above our header. ?>
		<header class="oh-ls__top">
			<div>
				<p class="oh-eyebrow"><a href="<?php echo esc_url( Hub\url() ); ?>">&larr; <?php esc_html_e( 'Oria hub', 'oria' ); ?></a></p>
				<h1 class="oh-ls__title"><?php esc_html_e( 'Listings', 'oria' ); ?></h1>
			</div>
			<div class="oh-ls__top-acts">
				<a class="oh-btn oh-btn--quiet" href="<?php echo esc_url( admin_url( 'edit.php?post_type=listing&classic=1' ) ); ?>" title="<?php esc_attr_e( 'The WordPress table, for bulk edits and the trash', 'oria' ); ?>"><?php esc_html_e( 'Classic list', 'oria' ); ?></a>
				<a class="oh-btn" href="<?php echo esc_url( admin_url( 'post-new.php?post_type=listing' ) ); ?>"><span class="dashicons dashicons-plus-alt2" aria-hidden="true"></span><?php esc_html_e( 'Add a listing', 'oria' ); ?></a>
			</div>
		</header>

		<?php if ( $said ) : ?>
			<p class="oh-card oh-said oh-said--<?php echo esc_attr( $said[1] ); ?>" role="status"><span class="dashicons dashicons-<?php echo 'ok' === $said[1] ? 'yes-alt' : 'warning'; ?>" aria-hidden="true"></span><?php echo esc_html( $said[0] ); ?></p>
		<?php endif; ?>

		<nav class="oh-tabs" aria-label="<?php esc_attr_e( 'Listing views', 'oria' ); ?>">
			<?php foreach ( views() as $key => $v ) : ?>
				<a class="oh-tab<?php echo $key === $f['view'] ? ' is-current' : ''; ?><?php echo 'pending' === $key && $counts[ $key ] ? ' is-hot' : ''; ?>" href="<?php echo esc_url( url( $f, array( 'view' => $key, 'paged' => 1 ) ) ); ?>"<?php echo $key === $f['view'] ? ' aria-current="page"' : ''; ?>>
					<span class="oh-tab__n"><?php echo esc_html( number_format_i18n( (int) $counts[ $key ] ) ); ?></span>
					<span class="oh-tab__l"><?php echo esc_html( $v['label'] ); ?></span>
				</a>
			<?php endforeach; ?>
		</nav>

		<form class="oh-card oh-filters" method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>">
			<input type="hidden" name="page" value="<?php echo esc_attr( SLUG ); ?>">
			<?php if ( 'all' !== $f['view'] ) : ?><input type="hidden" name="view" value="<?php echo esc_attr( $f['view'] ); ?>"><?php endif; ?>
			<label class="screen-reader-text" for="oh-ls-s"><?php esc_html_e( 'Search listings', 'oria' ); ?></label>
			<input id="oh-ls-s" class="oh-filters__s" type="search" name="s" value="<?php echo esc_attr( $f['s'] ); ?>" placeholder="<?php esc_attr_e( 'Search by name, words in the description, or ID…', 'oria' ); ?>">
			<label class="screen-reader-text" for="oh-ls-cat"><?php esc_html_e( 'Category', 'oria' ); ?></label>
			<select id="oh-ls-cat" name="cat">
				<option value=""><?php esc_html_e( 'Every category', 'oria' ); ?></option>
				<?php foreach ( is_array( $cats ) ? $cats : array() as $t ) : ?>
					<option value="<?php echo esc_attr( $t->slug ); ?>" <?php selected( $f['cat'], $t->slug ); ?>><?php echo esc_html( html_entity_decode( $t->name, ENT_QUOTES, 'UTF-8' ) ); ?></option>
				<?php endforeach; ?>
			</select>
			<label class="screen-reader-text" for="oh-ls-region"><?php esc_html_e( 'Region', 'oria' ); ?></label>
			<select id="oh-ls-region" name="region">
				<option value=""><?php esc_html_e( 'Everywhere', 'oria' ); ?></option>
				<?php foreach ( is_array( $areas ) ? $areas : array() as $t ) : ?>
					<option value="<?php echo esc_attr( $t->slug ); ?>" <?php selected( $f['region'], $t->slug ); ?>><?php echo esc_html( html_entity_decode( $t->name, ENT_QUOTES, 'UTF-8' ) ); ?></option>
				<?php endforeach; ?>
			</select>
			<label class="screen-reader-text" for="oh-ls-sort"><?php esc_html_e( 'Sort', 'oria' ); ?></label>
			<select id="oh-ls-sort" name="sort">
				<option value="updated" <?php selected( $f['sort'], 'updated' ); ?>><?php esc_html_e( 'Recently updated', 'oria' ); ?></option>
				<option value="new" <?php selected( $f['sort'], 'new' ); ?>><?php esc_html_e( 'Newest first', 'oria' ); ?></option>
				<option value="name" <?php selected( $f['sort'], 'name' ); ?>><?php esc_html_e( 'Name A to Z', 'oria' ); ?></option>
				<option value="stale" <?php selected( $f['sort'], 'stale' ); ?>><?php esc_html_e( 'Longest untouched', 'oria' ); ?></option>
			</select>
			<button type="submit" class="oh-btn"><?php esc_html_e( 'Apply', 'oria' ); ?></button>
		</form>

		<p class="oh-ls__count">
			<?php
			echo esc_html(
				$total
					/* translators: 1: first, 2: last, 3: total */
					? sprintf( __( 'Showing %1$s to %2$s of %3$s', 'oria' ), number_format_i18n( $from ), number_format_i18n( $to ), number_format_i18n( $total ) )
					: __( 'No listings match.', 'oria' )
			);
			?>
			<?php if ( $active ) : ?>
				<?php foreach ( $active as $k => $v ) : ?>
					<?php
					$label = 's' === $k ? '“' . $v . '”' : $v;
					if ( 's' !== $k ) {
						$term  = get_term_by( 'slug', $v, 'cat' === $k ? 'practice' : 'area' );
						$label = $term ? html_entity_decode( $term->name, ENT_QUOTES, 'UTF-8' ) : $v;
					}
					?>
					<a class="oh-fchip" href="<?php echo esc_url( url( $f, array( $k => '', 'paged' => 1 ) ) ); ?>"><?php echo esc_html( $label ); ?> <span aria-hidden="true">&times;</span><span class="screen-reader-text"><?php esc_html_e( 'remove filter', 'oria' ); ?></span></a>
				<?php endforeach; ?>
			<?php endif; ?>
		</p>

		<?php if ( $q->posts ) : ?>
			<div class="oh-card oh-tablewrap">
				<table class="oh-table">
					<thead>
						<tr>
							<th scope="col"><?php esc_html_e( 'Listing', 'oria' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Status', 'oria' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Plan & owner', 'oria' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Profile', 'oria' ); ?></th>
							<th scope="col" class="oh-num" title="<?php esc_attr_e( 'Page views, last 30 days', 'oria' ); ?>"><?php esc_html_e( 'Views', 'oria' ); ?></th>
							<th scope="col" class="oh-num" title="<?php esc_attr_e( 'Taps to website, phone, booking, directions and so on, last 30 days', 'oria' ); ?>"><?php esc_html_e( 'Taps', 'oria' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Updated', 'oria' ); ?></th>
							<th scope="col"><span class="screen-reader-text"><?php esc_html_e( 'Actions', 'oria' ); ?></span></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $q->posts as $post ) : ?>
							<?php $r = row( $post ); ?>
							<tr>
								<th scope="row" class="oh-l">
									<?php if ( $r['thumb'] ) : ?><img class="oh-l__img<?php echo 'none' === $r['photo'] ? ' is-scene' : ''; ?>" src="<?php echo esc_url( $r['thumb'] ); ?>" alt="" loading="lazy" width="44" height="44"><?php endif; ?>
									<span class="oh-l__text">
										<a class="oh-l__name" href="<?php echo esc_url( $r['edit'] ); ?>"><?php echo esc_html( $r['title'] ); ?></a>
										<span class="oh-l__sub"><?php echo esc_html( implode( ' · ', array_filter( array( $r['area'], implode( ', ', array_slice( $r['cats'], 0, 2 ) ) ) ) ) ?: __( 'No suburb or category yet', 'oria' ) ); ?></span>
									</span>
								</th>
								<td><span class="oh-pill oh-pill--<?php echo esc_attr( $r['status'] ); ?>"><?php echo esc_html( $states[ $r['status'] ] ?? $r['status'] ); ?></span></td>
								<td>
									<span class="oh-plan oh-plan--<?php echo esc_attr( $r['plan'] ); ?>"><?php echo esc_html( $plans[ $r['plan'] ] ); ?></span>
									<?php if ( $r['owner'] ) : ?><span class="oh-l__sub"><?php echo esc_html( $r['owner'] ); ?></span><?php endif; ?>
								</td>
								<td>
									<span class="oh-meter" title="<?php echo esc_attr( $r['missing'] ? sprintf( /* translators: %s: missing parts */ __( 'Still to do: %s', 'oria' ), implode( '; ', $r['missing'] ) ) : __( 'Complete', 'oria' ) ); ?>"><span style="width:<?php echo (int) $r['pct']; ?>%"></span></span>
									<span class="oh-pct"><?php echo (int) $r['pct']; ?>%</span>
									<?php if ( 'none' === $r['photo'] ) : ?><span class="oh-l__sub oh-warn"><?php esc_html_e( 'No photo', 'oria' ); ?></span><?php elseif ( 'google' === $r['photo'] ) : ?><span class="oh-l__sub"><?php esc_html_e( 'Google photo', 'oria' ); ?></span><?php endif; ?>
								</td>
								<td class="oh-num" data-l="Views"><?php echo $r['views'] ? esc_html( number_format_i18n( $r['views'] ) ) : '<span class="oh-muted">–</span>'; ?></td>
								<td class="oh-num" data-l="Taps"><?php echo $r['taps'] ? esc_html( number_format_i18n( $r['taps'] ) ) : '<span class="oh-muted">–</span>'; ?></td>
								<td class="oh-muted"><?php echo esc_html( $r['updated'] ); ?></td>
								<td class="oh-acts">
									<?php if ( 'pending' === $r['status'] && ! $r['needs'] ) : ?>
										<?php echo Hub\action_button( 'publish', $r['id'], __( 'Approve', 'oria' ), '', sprintf( /* translators: %s: name */ __( 'Publish "%s"? If it came from a sign-up, the owner gets the "your listing is live" email.', 'oria' ), $r['title'] ), SLUG ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
									<?php endif; ?>
									<a class="oh-btn oh-btn--sm oh-btn--quiet" href="<?php echo esc_url( $r['edit'] ); ?>"><?php esc_html_e( 'Edit', 'oria' ); ?><span class="screen-reader-text"> <?php echo esc_html( $r['title'] ); ?></span></a>
									<a class="oh-link" href="<?php echo esc_url( $r['view'] ); ?>" target="_blank" rel="noopener"><?php echo 'publish' === $r['status'] ? esc_html__( 'View', 'oria' ) : esc_html__( 'Preview', 'oria' ); ?></a>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>

			<?php if ( $pages > 1 ) : ?>
				<nav class="oh-pages" aria-label="<?php esc_attr_e( 'Pages', 'oria' ); ?>">
					<?php if ( $f['paged'] > 1 ) : ?><a href="<?php echo esc_url( url( $f, array( 'paged' => $f['paged'] - 1 ) ) ); ?>">&lsaquo; <?php esc_html_e( 'Previous', 'oria' ); ?></a><?php endif; ?>
					<?php foreach ( array_unique( array_filter( array( 1, $f['paged'] - 1, $f['paged'], $f['paged'] + 1, $pages ), static fn( int $n ): bool => $n >= 1 && $n <= $pages ) ) as $n ) : ?>
						<a class="<?php echo $n === $f['paged'] ? 'is-current' : ''; ?>" href="<?php echo esc_url( url( $f, array( 'paged' => $n ) ) ); ?>"<?php echo $n === $f['paged'] ? ' aria-current="page"' : ''; ?>><?php echo (int) $n; ?></a>
					<?php endforeach; ?>
					<?php if ( $f['paged'] < $pages ) : ?><a href="<?php echo esc_url( url( $f, array( 'paged' => $f['paged'] + 1 ) ) ); ?>"><?php esc_html_e( 'Next', 'oria' ); ?> &rsaquo;</a><?php endif; ?>
				</nav>
			<?php endif; ?>
		<?php else : ?>
			<p class="oh-card oh-clearmsg oh-muted"><?php esc_html_e( 'Nothing here. Try another tab, or clear a filter.', 'oria' ); ?> <a href="<?php echo esc_url( url( array_merge( $f, array( 's' => '', 'cat' => '', 'region' => '', 'paged' => 1 ) ) ) ); ?>"><?php esc_html_e( 'Clear filters', 'oria' ); ?></a></p>
		<?php endif; ?>
	</div>
	<?php
}
