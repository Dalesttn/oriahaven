<?php
/**
 * /practices/ — the Practices index behind the nav item of the same name.
 *
 * Every practice category as a tile, with its intent pages beneath where
 * those are allowed to be seen (IntentPages\visible_for). The /perth/ hub
 * lists everything the directory has in one flat page for crawl depth;
 * this one is for a person choosing a practice, so it carries the tile
 * images and blurbs the terms already hold and stops at categories.
 *
 * A route rather than a WP page, like the hub: it ships in git and exists
 * on production the moment the code lands.
 */

declare(strict_types=1);

namespace Oria\Core\PracticesIndex;

use Oria\Core\IntentPages;
use Oria\Core\PostTypes;
use Oria\Core\Taxonomies;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const QUERY_VAR = 'oria_practices';
const V2_VAR    = 'oria_practice_v2';
const FACET_VAR = 'oria_facet';
const PATH      = 'practices';
const FACET_MIN = 3; // listings a facet page needs before it may be indexed
const SITEMAP   = 'facet'; // /facet-sitemap.xml — the indexable facet pages
const SITEMAP_CACHE = 'oria_facet_sitemap'; // built list; walking it live is a timeout
const SPEC_SITEMAP_CACHE = 'oria_specialty_gated'; // specialty terms whose facet is under the floor
const TILE_LINKS = 5; // links a Practices-index tile lists beneath its blurb

/* Share of a category's listings a style must appear on to be offered
   as a drill-down on its tile. Keeps cross-category specialties off. */
const STYLE_SHARE = 0.25;

/**
 * The redesigned category directory lives at /practices/{practice}/ — the
 * same practice taxonomy archive (so the engine, the answer block, the
 * intents and the FAQ all work unchanged), with a different template.
 *
 * Mode, from the option `oria_directory_v2`:
 *   ''         review — routes exist, noindex, canonical to /practice/{slug}/,
 *              nothing links to them. Safe on production.
 *   'preview'  as review, but the Practices index links to the new pages, so
 *              a person can walk the new experience end to end. Local.
 *   'live'     indexable, self-canonical, linked. The decision to flip this
 *              is the decision to make the new design the category page.
 */
function mode(): string {
	$m = (string) get_option( 'oria_directory_v2', '' );
	return in_array( $m, array( 'preview', 'live' ), true ) ? $m : '';
}

function bootstrap(): void {
	add_action( 'init', __NAMESPACE__ . '\route', 10 );
	add_filter( 'query_vars', __NAMESPACE__ . '\query_vars' );
	add_action( 'parse_query', __NAMESPACE__ . '\fix_query' );
	add_action( 'template_redirect', __NAMESPACE__ . '\merge_same_as_facet', 3 );
	add_action( 'template_redirect', __NAMESPACE__ . '\facet_404', 4 );
	add_filter( 'wpseo_exclude_from_sitemap_by_term_ids', __NAMESPACE__ . '\exclude_same_as_facet' );
	add_action( 'template_redirect', __NAMESPACE__ . '\retire_old_category', 7 );
	add_filter( 'template_include', __NAMESPACE__ . '\template' );

	// Every link to a practice category — footer, header search, listing
	// cards, the hub, the 404 page — goes to the new page once v2 is on.
	add_filter( 'term_link', __NAMESPACE__ . '\term_link', 10, 3 );

	add_filter( 'wpseo_title', __NAMESPACE__ . '\title', 25 );
	add_filter( 'wpseo_metadesc', __NAMESPACE__ . '\description', 25 );
	add_filter( 'wpseo_canonical', __NAMESPACE__ . '\canonical', 25 );
	/*
	 * og:url followed the main query like the schema did, so a facet page
	 * advertised itself to anything reading Open Graph as the old
	 * /practice/{category}/ address -- a URL that is now a 301 and was
	 * never this page. Same answer as the canonical, from the same source.
	 */
	add_filter( 'wpseo_opengraph_url', __NAMESPACE__ . '\canonical', 25 );
	// Priority 30: after Yoast has built the graph from the main query,
	// which on a facet page is the parent category rather than this page.
	add_filter( 'wpseo_schema_graph', __NAMESPACE__ . '\schema_graph', 30 );
	add_filter( 'wpseo_robots', __NAMESPACE__ . '\robots', 25 );
	/*
	 * Yoast builds its taxonomy sitemaps from stored term data and never runs
	 * the robots filter above, so without this the specialty sitemap
	 * advertises the twenty pages that filter noindexes.
	 */
	add_filter( 'wpseo_exclude_from_sitemap_by_term_ids', __NAMESPACE__ . '\exclude_thin_specialties' );
	add_filter( 'wpseo_sitemap_entry', __NAMESPACE__ . '\dedupe_specialty_entry', 10, 3 );
	add_filter( 'wpseo_sitemap_exclude_taxonomy', __NAMESPACE__ . '\skip_empty_specialty_sitemap', 10, 2 );
	// /explore/ is the Explore sitemap's; Yoast also adds it to the listing
	// sitemap as the post type archive.
	add_filter(
		'wpseo_sitemap_post_type_archive_link',
		static fn( $link, $post_type ) => PostTypes\LISTING === $post_type ? false : $link,
		10,
		2
	);
	add_filter( 'document_title_parts', __NAMESPACE__ . '\core_title', 25 );

	// 101 facet pages were live, indexable and in no sitemap: nothing but a
	// category tile linked them, so Search Console reported every one as
	// "URL is unknown to Google". They are the pages carrying the directory's
	// biggest terms, so they get the same treatment the intent pages already
	// had — their own sitemap, gated by exactly the test robots() applies.
	add_action( 'init', __NAMESPACE__ . '\register_sitemap', 20 );
	add_filter( 'wpseo_sitemap_index', __NAMESPACE__ . '\sitemap_index' );
	add_action( 'save_post', __NAMESPACE__ . '\flush_sitemap_cache' );
	add_action( 'deleted_post', __NAMESPACE__ . '\flush_sitemap_cache' );
	add_action( 'set_object_terms', __NAMESPACE__ . '\flush_sitemap_cache_terms', 10, 4 );
}

function route(): void {
	/*
	 * PHASE 6: the /practices/ addresses are retired. The directory now lives
	 * at /explore/{city}/{category}/{facet}/, registered in explore.php, and
	 * these paths 404 -- the 301 map runs on template_redirect ahead of the
	 * 404 and carries the ones worth carrying.
	 *
	 * PATH is kept because it still names the old segment for the redirect
	 * map and for facet_404(). Restoring the old routes means re-adding the
	 * five add_rewrite_rule() calls this replaced; git has them.
	 */
}


function query_vars( array $vars ): array {
	$vars[] = QUERY_VAR;
	$vars[] = V2_VAR;
	$vars[] = FACET_VAR;
	return $vars;
}

/* ------------------------------------------------------------------ facets */

/**
 * The facet a /practices/{practice}/{slug}/ URL locks, or null.
 *
 * A slug resolves, in order: an intent-registry page for this practice
 * (beginners, yin, reformer — the hand-framed ones); a service term, by its
 * slug or by its short form with the practice's own word dropped
 * ("vinyasa" for "vinyasa-yoga" on the yoga page); a specialty term; and the
 * two fixed facets "online" and "free". Anything else is a 404 rather than
 * a silent fall-through to the category, so the URL space stays finite.
 *
 * @return array{slug: string, key: string, value: string, label: string, page: ?array}|null
 */
function facet(): ?array {
	static $cache = false;
	if ( false !== $cache ) {
		return $cache;
	}
	$cache = null;
	if ( ! is_category() ) {
		return null;
	}
	$slug = sanitize_title( (string) get_query_var( FACET_VAR ) );
	$term = get_queried_object();
	if ( '' === $slug || ! $term instanceof \WP_Term ) {
		return null;
	}
	return $cache = resolve_facet( $term, $slug );
}

/**
 * The city a facet label should name.
 *
 * One function so the labels and the patterns that later peel the city back
 * off them can never disagree about what was written.
 */
function label_city(): string {
	return function_exists( '\Oria\Core\Seo\city_name' )
		? \Oria\Core\Seo\city_name()
		: 'Perth';
}

/**
 * The name a facet's heading uses: its guide's "name" when it has one
 * ("Steam rooms", plural, for a page listing several), else the term's.
 */
function guide_name( string $slug, string $value, string $fallback ): string {
	if ( function_exists( '\Oria\Core\FacetGuides\entry' ) ) {
		$n = trim( (string) ( \Oria\Core\FacetGuides\entry( array( 'slug' => $slug, 'value' => $value ) )['name'] ?? '' ) );
		if ( '' !== $n ) {
			return $n;
		}
	}
	return $fallback;
}

function resolve_facet( \WP_Term $practice, string $slug ): ?array {
	// Same question, same answer, many times per request: facet_404(),
	// the canonical, the switcher and every link that asks all land here.
	static $memo = array();
	// The city is part of the answer: a facet's label and frame speak for
	// the city being viewed, so an early default-city answer must not be
	// reused once the route's city is known.
	$city = function_exists( '\Oria\Core\Cities\path' ) ? \Oria\Core\Cities\path() : '';
	$key  = $city . '|' . $practice->term_id . '|' . $slug;
	if ( array_key_exists( $key, $memo ) ) {
		return $memo[ $key ];
	}

	return $memo[ $key ] = resolve_facet_uncached( $practice, $slug );
}

function resolve_facet_uncached( \WP_Term $practice, string $slug ): ?array {
	// 1. A registry page (its filter is authoritative, its frame is the copy).
	if ( function_exists( '\Oria\Core\IntentPages\page' ) ) {
		$page = IntentPages\page( $practice->slug, $slug );
		if ( null !== $page ) {
			$key = (string) array_key_first( $page['filter'] );
			return array( 'slug' => $slug, 'key' => $key, 'value' => (string) $page['filter'][ $key ], 'label' => (string) ( $page['frame']['h1'] ?? $page['label'] ), 'page' => $page );
		}
	}
	// 2. A service term — exact slug, or the short form. One address per
	//    facet: if a registry page locks this same service, or the short
	//    form exists, that is the canonical slug and the resolver reports it;
	//    facet_guard() redirects the other spellings to it.
	if ( taxonomy_exists( 'service' ) ) {
		foreach ( array( $slug, $slug . '-' . $practice->slug ) as $try ) {
			$t = get_term_by( 'slug', $try, 'service' );
			if ( ! $t instanceof \WP_Term ) {
				continue;
			}
			/*
			 * An empty service must not shadow a populated specialty of the
			 * same name. Services are consulted first because a service is
			 * the more specific claim -- but only when it actually holds
			 * something. wellness-retreats and aromatherapy exist in both
			 * taxonomies with nothing on the service side, and the facet
			 * resolved to a set of zero while 36 and 4 listings sat under
			 * the specialty. Invisible until the specialty pages started
			 * being addressed through this resolver.
			 */
			if ( 0 === (int) $t->count ) {
				$rival = get_term_by( 'slug', $slug, Taxonomies\SPECIALTY );
				if ( $rival instanceof \WP_Term && (int) $rival->count > 0 ) {
					continue;
				}
			}
			if ( function_exists( '\Oria\Core\IntentPages\pages_for' ) ) {
				foreach ( IntentPages\pages_for( $practice->slug ) as $p ) {
					if ( ( $p['filter']['svc'] ?? '' ) === $t->slug ) {
						return array( 'slug' => $p['intent'], 'key' => 'svc', 'value' => $t->slug, 'label' => (string) ( $p['frame']['h1'] ?? $p['label'] ), 'page' => $p );
					}
				}
			}
			$suffix    = '-' . $practice->slug;
			$canonical = str_ends_with( $t->slug, $suffix ) && strlen( $t->slug ) > strlen( $suffix ) ? substr( $t->slug, 0, -strlen( $suffix ) ) : $t->slug;
			return array( 'slug' => $canonical, 'key' => 'svc', 'value' => $t->slug, 'label' => sprintf( '%s in %s', guide_name( $canonical, $t->slug, wp_specialchars_decode( $t->name, ENT_QUOTES ) ), label_city() ), 'page' => null );
		}
	}
	// 3. A specialty term.
	$t = get_term_by( 'slug', $slug, Taxonomies\SPECIALTY );
	if ( $t instanceof \WP_Term ) {
		return array( 'slug' => $slug, 'key' => 'spec', 'value' => $t->slug, 'label' => sprintf( '%s in %s', guide_name( $slug, $t->slug, wp_specialchars_decode( $t->name, ENT_QUOTES ) ), label_city() ), 'page' => null );
	}
	// 4. An audience term (only reachable when the intent rows offer it).
	if ( taxonomy_exists( 'audience' ) ) {
		$t = get_term_by( 'slug', $slug, 'audience' );
		if ( $t instanceof \WP_Term ) {
			return array( 'slug' => $slug, 'key' => 'aud', 'value' => $t->slug, 'label' => sprintf( '%s — %s in %s', wp_specialchars_decode( $t->name, ENT_QUOTES ), wp_specialchars_decode( $practice->name, ENT_QUOTES ), label_city() ), 'page' => null );
		}
	}
	// 5. The fixed pair.
	$pname = wp_specialchars_decode( $practice->name, ENT_QUOTES );
	if ( 'online' === $slug ) {
		return array( 'slug' => 'online', 'key' => 'format', 'value' => 'online', 'label' => sprintf( 'Online %s in %s', lcfirst( $pname ), label_city() ), 'page' => null );
	}
	if ( 'free' === $slug ) {
		return array( 'slug' => 'free', 'key' => 'price', 'value' => 'Free', 'label' => sprintf( 'Free or by-donation %s in %s', lcfirst( $pname ), label_city() ), 'page' => null );
	}
	// 6. An area — suburb or region. Deliberately last, so no suburb name
	//    can shadow a service or an intent page: the highest-intent page a
	//    directory has is category x suburb, but only when the slug means
	//    nothing else under this category.
	$t = get_term_by( 'slug', $slug, Taxonomies\AREA );
	if ( $t instanceof \WP_Term ) {
		return array(
			'slug'  => $slug,
			'key'   => 'area',
			'value' => $t->slug,
			'label' => sprintf( '%1$s in %2$s', $pname, wp_specialchars_decode( $t->name, ENT_QUOTES ) ),
			'page'  => null,
			'area'  => $t,
		);
	}
	return null;
}

/**
 * The clean address for a filter the intent rows describe — the inverse of
 * resolve_facet(), so a row's ?svc=vinyasa-yoga becomes /practices/yoga/vinyasa/.
 * Returns '' when no clean slug exists (the row keeps its filter URL).
 */
function facet_url_for_query( \WP_Term $practice, string $query ): string {
	parse_str( $query, $q );
	$slug = '';
	if ( ! empty( $q['svc'] ) ) {
		$svc = sanitize_title( (string) $q['svc'] );
		// Prefer a registry slug that locks this exact service.
		if ( function_exists( '\Oria\Core\IntentPages\pages_for' ) ) {
			foreach ( IntentPages\pages_for( $practice->slug ) as $p ) {
				if ( ( $p['filter']['svc'] ?? '' ) === $svc ) {
					$slug = $p['intent'];
					break;
				}
			}
		}
		if ( '' === $slug ) {
			$suffix = '-' . $practice->slug;
			$slug   = str_ends_with( $svc, $suffix ) && strlen( $svc ) > strlen( $suffix ) ? substr( $svc, 0, -strlen( $suffix ) ) : $svc;
		}
	} elseif ( ! empty( $q['spec'] ) ) {
		$slug = sanitize_title( (string) $q['spec'] );
	} elseif ( ! empty( $q['aud'] ) ) {
		$slug = sanitize_title( (string) $q['aud'] );
	} elseif ( ! empty( $q['format'] ) && 'online' === $q['format'] ) {
		$slug = 'online';
	} elseif ( ! empty( $q['price'] ) && 'Free' === $q['price'] ) {
		$slug = 'free';
	}
	return '' === $slug ? '' : category_url( $practice ) . $slug . '/';
}

/** Listings in the practice that match the locked facet. @return list<int> */
function facet_ids( \WP_Term $practice, array $facet ): array {
	// matching_ids() walks the category's listings, which is fine once and
	// ruinous when a page asks for the same set forty times.
	static $memo = array();
	$key = $practice->term_id . '|' . ( $facet['key'] ?? '' ) . '|' . ( $facet['value'] ?? '' );
	if ( isset( $memo[ $key ] ) ) {
		return $memo[ $key ];
	}

	/*
	 * A facet whose guide opts in (facet-guides.json "all_categories") is
	 * about a facility, not a category's slice of it: every published
	 * listing carrying the service or specialty, in whichever category.
	 * Page, robots and sitemap all count through here, so they agree.
	 */
	$tax = array( 'svc' => 'service', 'spec' => Taxonomies\SPECIALTY )[ $facet['key'] ?? '' ] ?? '';
	if ( '' !== $tax && function_exists( '\Oria\Core\FacetGuides\all_categories' ) && \Oria\Core\FacetGuides\all_categories( $facet ) ) {
		return $memo[ $key ] = array_map(
			'intval',
			get_posts(
				array(
					'post_type'      => PostTypes\LISTING,
					'post_status'    => 'publish',
					'posts_per_page' => -1,
					'fields'         => 'ids',
					'no_found_rows'  => true,
					'tax_query'      => array( array( 'taxonomy' => $tax, 'field' => 'slug', 'terms' => explode( ',', (string) $facet['value'] ) ) ), // phpcs:ignore WordPress.DB.SlowDBQuery
				)
			)
		);
	}

	return $memo[ $key ] = function_exists( '\Oria\Core\IntentPages\matching_ids' )
		? IntentPages\matching_ids( $practice, array( $facet['key'] => $facet['value'] ) )
		: array();
}

/**
 * How many listings a facet holds in one city -- the number its page shows,
 * and so the number the FACET_MIN floor and the sitemap must use.
 *
 * facet_ids() is the whole corpus. Counting that let
 * /explore/margaret-river/yoga/ashtanga/ (one listing) clear a floor of
 * three on Perth's studios and ask to be indexed, while the sitemap --
 * walking Perth only -- left it out: the page and the sitemap disagreed.
 */
function facet_n( \WP_Term $practice, array $facet, ?array $city ): int {
	$ids = facet_ids( $practice, $facet );
	if ( $city && function_exists( '\Oria\Core\Cities\filter_ids' ) ) {
		$ids = \Oria\Core\Cities\filter_ids( $ids, $city );
	}
	return count( $ids );
}

/**
 * A URL built for the city being viewed, moved to another city.
 *
 * A modality's home comes from get_term_link(), which answers for the
 * current request's city. On a Margaret River page that is Margaret River,
 * so the page is rightly self-canonical; in the sitemap walk it is always
 * Perth, and /explore/margaret-river/spa/cold-plunge/ never matched itself
 * and never got listed. Only a URL under the current city's base is moved.
 */
function in_city( string $url, ?array $city ): string {
	if ( ! $city || ! function_exists( '\Oria\Core\Explore\base_url' ) ) {
		return $url;
	}
	$here = \Oria\Core\Explore\base_url();
	$there = \Oria\Core\Explore\base_url( $city );
	return ( $here !== $there && str_starts_with( $url, $here ) ) ? $there . substr( $url, strlen( $here ) ) : $url;
}

/** The city an area facet names, when the area is a city itself; else null. */
function is_city_facet( array $facet ): ?array {
	if ( 'area' !== ( $facet['key'] ?? '' ) || ! function_exists( '\Oria\Core\Cities\get' ) ) {
		return null;
	}
	return \Oria\Core\Cities\get( (string) ( $facet['value'] ?? '' ) );
}

/**
 * Keep the facet URL space tidy: an unresolvable slug is a 404, not a
 * silent fall-through to the category, and a resolvable-but-non-canonical
 * spelling (reformer-pilates for reformer, vinyasa-yoga for vinyasa) is a
 * 301 to the one address the grid links to.
 */
function facet_404(): void {
	if ( ! is_tax( Taxonomies\PRACTICE ) ) {
		return;
	}
	$asked = sanitize_title( (string) get_query_var( FACET_VAR ) );
	if ( '' === $asked ) {
		/*
		 * /explore/margaret-river/longevity/ answered 200 with "0 hand-checked
		 * places" under a confident heading, and was indexed. A category is
		 * a page in a city only if the city has something in it -- the same
		 * zero rule facets already follow below.
		 */
		$term = get_queried_object();
		if ( $term instanceof \WP_Term && function_exists( '\Oria\Core\Cities\filter_ids' )
			&& '' !== (string) get_query_var( \Oria\Core\Cities\QUERY_VAR )
			&& function_exists( '\Oria\Core\Intents\listings_in' )
			&& ! \Oria\Core\Cities\filter_ids( \Oria\Core\Intents\listings_in( $term ), \Oria\Core\Cities\current() ) ) {
			global $wp_query;
			$wp_query->set_404();
			status_header( 404 );
			nocache_headers();
		}
		return;
	}
	$f = facet();
	if ( null === $f ) {
		global $wp_query;
		$wp_query->set_404();
		status_header( 404 );
		nocache_headers();
		return;
	}
	if ( $f['slug'] !== $asked ) {
		$term = get_queried_object();
		if ( $term instanceof \WP_Term ) {
			wp_safe_redirect( category_url( $term ) . $f['slug'] . '/', 301 );
			exit;
		}
	}

	/*
	 * /explore/perth/yoga/perth/ is /explore/perth/yoga/: once the area tree
	 * gained a city level, "perth" became an area term and so an area facet,
	 * and sixteen of these were indexed and self-canonical beside the
	 * category pages they duplicate. A city named as a facet goes to that
	 * city's category page.
	 */
	$city_facet = is_city_facet( $f );
	if ( null !== $city_facet ) {
		$term = get_queried_object();
		if ( $term instanceof \WP_Term ) {
			wp_safe_redirect( category_url( $term, $city_facet ), 301 );
			exit;
		}
	}

	/*
	 * A combination with nothing behind it is not a page. Creative x cold
	 * plunge and energy x cold plunge both answered 200 and rendered an empty
	 * category, and Google indexed them. Zero is the only threshold used
	 * here: a combination holding one or two real listings still answers, it
	 * simply does not ask to be indexed.
	 */
	$term = get_queried_object();
	$rows = $term instanceof \WP_Term ? facet_ids( $term, $f ) : array();

	/*
	 * Count within the city the page is about. A combination can hold plenty
	 * across the corpus and nothing here -- infrared sauna has 27 listings
	 * and none of them south -- and without this
	 * /explore/margaret-river/spa/infrared-sauna/ answered 200 with an empty
	 * grid under a confident heading. Same fault the empty category combos
	 * had, re-made along the city axis.
	 */
	if ( $rows && function_exists( '\Oria\Core\Cities\filter_ids' ) ) {
		$rows = \Oria\Core\Cities\filter_ids( $rows );
	}

	if ( $term instanceof \WP_Term && 0 === count( $rows ) ) {
		global $wp_query;
		$wp_query->set_404();
		status_header( 404 );
		nocache_headers();
	}
}

function is_index(): bool {
	return (bool) get_query_var( QUERY_VAR );
}

/** The redesigned category page for a practice term? */
function is_category(): bool {
	return (bool) get_query_var( V2_VAR ) && is_tax( Taxonomies\PRACTICE );
}

function url(): string {
	// The category index is a city's overview now. PATH still routes until
	// phase 6 retires it.
	if ( function_exists( '\Oria\Core\Explore\base_url' ) ) {
		return \Oria\Core\Explore\base_url();
	}

	return home_url( '/' . PATH . '/' );
}

/**
 * A category that is also a facet of its parent, listing the same places
 * under two addresses: /smoothies-juice/ and /nutrition/smoothies-juice/
 * both showed the juice bars, and both were indexed. The facet page is the
 * one Google ranks, so the category answers there. Slug => parent slug.
 */
const SAME_AS_FACET = array( 'smoothies-juice' => 'nutrition' );

/** /explore/perth/smoothies-juice/, and anything under it, to the facet page. */
function merge_same_as_facet(): void {
	$term = is_tax( Taxonomies\PRACTICE ) ? get_queried_object() : null;
	if ( $term instanceof \WP_Term && isset( SAME_AS_FACET[ $term->slug ] ) && 'live' === mode() ) {
		wp_safe_redirect( category_url( $term ), 301 );
		exit;
	}
}

function category_url( \WP_Term $term, ?array $city = null ): string {
	/*
	 * /explore/{city}/{category}/. The city defaults to the one being viewed,
	 * so the links on a Margaret River page keep you in Margaret River rather
	 * than dropping you back into Perth.
	 *
	 * PATH is still the old segment and still routes; phase 6 retires it.
	 */
	if ( function_exists( '\Oria\Core\Explore\base_url' ) ) {
		$parent = 'live' === mode() ? ( SAME_AS_FACET[ $term->slug ] ?? '' ) : '';
		return \Oria\Core\Explore\base_url( $city ) . ( '' !== $parent ? $parent . '/' : '' ) . $term->slug . '/';
	}

	return home_url( '/' . PATH . '/' . $term->slug . '/' );
}

/** Where a tile should send people: the new page in preview/live, else the original. */
function tile_url( \WP_Term $term ): string {
	return '' !== mode() ? category_url( $term ) : (string) get_term_link( $term );
}

/**
 * The original /practice/{slug}/ address of a practice term, with the
 * sitewide rewrite below switched off — for canonicals and for code that
 * needs to recognise the old family of URLs.
 */
function original_url( \WP_Term $term ): string {
	static $bypass = false;
	if ( $bypass ) {
		return (string) get_term_link( $term );
	}
	$bypass = true;
	remove_filter( 'term_link', __NAMESPACE__ . '\term_link', 10 );
	$url = (string) get_term_link( $term );
	add_filter( 'term_link', __NAMESPACE__ . '\term_link', 10, 3 );
	$bypass = false;
	return $url;
}

/**
 * `term_link` filter: in preview and live, every practice-category link
 * across the site points at the new page. Review mode ('' — production
 * today) leaves every link exactly as it was.
 *
 * @param string   $url
 * @param \WP_Term $term
 * @param string   $taxonomy
 */
function term_link( $url, $term, $taxonomy ) {
	if ( Taxonomies\PRACTICE === $taxonomy && $term instanceof \WP_Term && '' !== mode() ) {
		return category_url( $term );
	}
	return $url;
}

/**
 * Links written inside editorial copy — a landing intro's "Related: yoga,
 * pilates, barre" — point at the original family of pages (/practice/{p}/,
 * /perth/{specialty}/, /directory/?cat=). On a v2 page, in preview or
 * live, rewrite them on the way out so the copy stays one set of words
 * wherever it is shown:
 *
 *   /practice/{p}/            → /practices/{p}/
 *   /practice/{p}/{area}/     → /practices/{p}/?region= | ?suburb=
 *   /practice/{p}/{intent}/   → /practices/{p}/{intent}/
 *   /perth/{specialty}/       → /practices/{here}/{specialty}/ when that
 *                               facet has listings under the current
 *                               category, else /directory/?spec=
 *   /directory/?cat={p}       → /practices/{p}/
 *
 * Anything else — areas, journal, listings, external — is left alone.
 * Review mode ('') returns the HTML untouched.
 */
function rewrite_content_links( string $html, ?\WP_Term $here = null ): string {
	if ( '' === mode() || '' === $html || false === stripos( $html, 'href' ) ) {
		return $html;
	}
	return (string) preg_replace_callback(
		'~href=(["\'])([^"\']+)\1~i',
		static function ( array $m ) use ( $here ): string {
			$new = rewrite_url( html_entity_decode( $m[2], ENT_QUOTES ), $here );
			return '' === $new ? $m[0] : 'href=' . $m[1] . esc_url( $new ) . $m[1];
		},
		$html
	);
}

/**
 * One URL from the original family mapped to its v2 address — the rule set
 * rewrite_content_links() applies to a block of HTML, for a single stored
 * link (a hero quick pill, a button). Returns '' when the URL is not one
 * that moves: external, an area page, a listing, a journal post, or any
 * URL at all in review mode.
 */
function rewrite_url( string $url, ?\WP_Term $here = null ): string {
	if ( '' === mode() || '' === $url ) {
		return '';
	}
	$home = untrailingslashit( home_url( '/' ) );
	$rel  = 0 === strpos( $url, $home ) ? substr( $url, strlen( $home ) ) : $url;
	$path = (string) wp_parse_url( $rel, PHP_URL_PATH );
	$qs   = (string) wp_parse_url( $rel, PHP_URL_QUERY );
	if ( '' === $path || '/' !== $path[0] ) {
		return ''; // external, mailto, anchor — not ours to touch
	}
	if ( preg_match( '~^/practice/([^/]+)/(?:([^/]+)/)?$~', $path, $pm ) ) {
		$practice = get_term_by( 'slug', $pm[1], Taxonomies\PRACTICE );
		if ( ! $practice instanceof \WP_Term ) {
			return '';
		}
		if ( empty( $pm[2] ) ) {
			return category_url( $practice );
		}
		$area = get_term_by( 'slug', $pm[2], Taxonomies\AREA );
		return $area instanceof \WP_Term ? area_url( $practice, $area ) : category_url( $practice ) . $pm[2] . '/';
	}
	if ( preg_match( '~^/perth/([^/]+)/$~', $path, $pm ) ) {
		$spec = get_term_by( 'slug', $pm[1], Taxonomies\SPECIALTY );
		if ( ! $spec instanceof \WP_Term ) {
			// A specialty since merged into a practice (/perth/yoga/
			// redirects to the category): send people straight there.
			$practice = get_term_by( 'slug', $pm[1], Taxonomies\PRACTICE );
			return $practice instanceof \WP_Term ? category_url( $practice ) : '';
		}
		if ( $here instanceof \WP_Term ) {
			$facet = resolve_facet( $here, $spec->slug );
			if ( null !== $facet && in_array( $facet['key'], array( 'spec', 'svc' ), true ) && facet_ids( $here, $facet ) ) {
				return category_url( $here ) . $facet['slug'] . '/';
			}
		}
		return specialty_url( $spec );
	}
	/*
	 * A facet named by its twin's slug -- /explore/perth/spa/ice-bath/ --
	 * is a noindexed copy of the twin's page. A hand-typed link to it (the
	 * saunas Best Of guide had one) goes to the page that is indexed.
	 */
	if ( preg_match( '~^/explore/([^/]+)/([^/]+)/([^/]+)/$~', $path, $pm ) && specialty_twin( $pm[3] ) !== $pm[3] ) {
		return home_url( '/explore/' . $pm[1] . '/' . $pm[2] . '/' . specialty_twin( $pm[3] ) . '/' );
	}
	if ( '/directory/' === $path && '' !== $qs ) {
		parse_str( $qs, $q );
		if ( ! empty( $q['cat'] ) && is_string( $q['cat'] ) && 1 === count( $q ) ) {
			$practice = get_term_by( 'slug', $q['cat'], Taxonomies\PRACTICE );
			return $practice instanceof \WP_Term ? category_url( $practice ) : '';
		}
	}
	return '';
}

/**
 * A heading for a filtered view reached by URL — /directory/?spec=forest-
 * bathing, /practices/yoga/?suburb=Fremantle — so the page names what it
 * is showing: "Forest bathing in Perth", "Yoga in Fremantle". Reads the
 * same query keys the engine reads (spec, svc, aud, suburb, region); one
 * value each, the first if several. Empty when the URL carries none.
 */
function query_heading( ?\WP_Term $practice = null ): string {
	$get = static function ( string $key ): string {
		if ( ! isset( $_GET[ $key ] ) || ! is_string( $_GET[ $key ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return '';
		}
		$v = sanitize_text_field( wp_unslash( (string) $_GET[ $key ] ) ); // phpcs:ignore WordPress.Security.NonceVerification
		return trim( (string) strtok( $v, ',' ) );
	};
	$name = static fn( \WP_Term $t ): string => wp_specialchars_decode( $t->name, ENT_QUOTES );

	// What — a specialty, a style, or the practice itself.
	$thing = '';
	$spec  = $get( 'spec' );
	$svc   = $get( 'svc' );
	if ( '' !== $spec ) {
		$t = get_term_by( 'slug', $spec, Taxonomies\SPECIALTY );
		if ( $t instanceof \WP_Term ) { $thing = $name( $t ); }
	} elseif ( '' !== $svc && taxonomy_exists( 'service' ) ) {
		$t = get_term_by( 'slug', $svc, 'service' );
		if ( $t instanceof \WP_Term ) { $thing = $name( $t ); }
	}

	// Who — an audience, phrased as "for beginners".
	$for = '';
	$aud = $get( 'aud' );
	if ( '' !== $aud && taxonomy_exists( 'audience' ) ) {
		$t = get_term_by( 'slug', $aud, 'audience' );
		if ( $t instanceof \WP_Term ) { $for = lcfirst( $name( $t ) ); }
	}

	// Where — a suburb (by name, as the engine carries it) or a region.
	$where  = '';
	$suburb = $get( 'suburb' );
	$region = $get( 'region' );
	if ( '' !== $suburb ) {
		$t = get_term_by( 'name', $suburb, Taxonomies\AREA ) ?: get_term_by( 'slug', sanitize_title( $suburb ), Taxonomies\AREA );
		if ( $t instanceof \WP_Term ) { $where = $name( $t ); }
	} elseif ( '' !== $region ) {
		$t = get_term_by( 'slug', $region, Taxonomies\AREA );
		if ( $t instanceof \WP_Term ) { $where = $name( $t ); }
	}

	if ( '' === $thing && '' === $for && '' === $where ) {
		return '';
	}
	// A registry page that locks this same filter already has the right
	// words ("Beginner yoga in Perth"); use them, swapping the area in.
	if ( $practice instanceof \WP_Term && function_exists( '\Oria\Core\IntentPages\pages_for' ) ) {
		$want = '' !== $spec ? array( 'spec', $spec ) : ( '' !== $svc ? array( 'svc', $svc ) : ( '' !== $aud ? array( 'aud', $aud ) : null ) );
		if ( null !== $want ) {
			foreach ( IntentPages\pages_for( $practice->slug ) as $pg ) {
				if ( ( $pg['filter'][ $want[0] ] ?? null ) === $want[1] && ! empty( $pg['frame']['h1'] ) ) {
					$h1 = (string) $pg['frame']['h1'];
					return '' !== $where ? (string) preg_replace( '/\s+in ' . preg_quote( label_city(), '/' ) . '$/', ' in ' . $where, $h1 ) : $h1;
				}
			}
		}
	}
	if ( '' !== $for ) {
		// "Beginner friendly" → "for beginners"; other names read as they are.
		$for = preg_replace( '/\s+friendly$/i', '', $for );
		if ( 'beginner' === strtolower( $for ) ) { $for = __( 'beginners', 'oria' ); }
	}
	if ( '' === $thing ) {
		$thing = $practice instanceof \WP_Term ? $name( $practice ) : __( 'Wellness', 'oria' );
	}
	if ( '' !== $for ) {
		/* translators: 1: practice or style, 2: audience ("beginners") */
		$thing = sprintf( __( '%1$s for %2$s', 'oria' ), $thing, $for );
	}
	/* translators: 1: what, 2: where */
	return sprintf( __( '%1$s in %2$s', 'oria' ), $thing, '' !== $where ? $where : __( 'Perth', 'oria' ) );
}

/**
 * Where a specialty link should send people: the specialty's own page,
 * always.
 *
 * This used to return /directory/?spec= whenever the v2 mode was on,
 * because /perth/{slug}/ was still the old layout and the filtered
 * directory was the better room to arrive in. That stopped being true when
 * the specialty template was rebuilt in the v2 design: the term page now
 * carries the same listings PLUS the answer block, the facts strip, the
 * written intro, the FAQ and its own schema, and it is the indexable
 * address the long-tail work depends on.
 *
 * It is also what un-orphans them. Every specialty link on every listing,
 * hub and finder result pointed at a query string, which is a large part
 * of why the audit found 77 specialty pages with one inbound link each.
 */
function specialty_url( \WP_Term $specialty ): string {
	return (string) get_term_link( $specialty );
}

const HOMES_FILE = 'data/specialty-homes.json';

/**
 * Every specialty's home category, slug => top-level practice slug.
 *
 * A specialty appears under several categories in the listing data -- 79 of
 * 90 do -- so without one declared home, an address of the shape
 * /{city}/{category}/{specialty}/ generates a page per combination rather
 * than a page per specialty. This file is what makes that address canonical.
 *
 * @return array<string, string>
 */
function specialty_homes(): array {
	static $cache = null;

	if ( null !== $cache ) {
		return $cache;
	}

	$cache = array();
	$path  = ORIA_CORE_DIR . HOMES_FILE;
	if ( ! is_readable( $path ) ) {
		return $cache;
	}

	$json = json_decode( (string) file_get_contents( $path ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	if ( ! is_array( $json ) || ! isset( $json['homes'] ) || ! is_array( $json['homes'] ) ) {
		return $cache;
	}

	foreach ( $json['homes'] as $spec => $cat ) {
		if ( is_string( $spec ) && is_string( $cat ) && '' !== $cat ) {
			$cache[ $spec ] = $cat;
		}
	}

	return $cache;
}

/**
 * The category a specialty lives under, or '' when it has none.
 *
 * Returning '' rather than guessing is deliberate: a specialty with no home
 * gets no page, which is the right answer for one no listing carries yet.
 */
/**
 * The trailing segment a specialty answers on under its home category.
 *
 * Usually its own slug; for three of them the intent registry claims a
 * shorter one. Read from the map rather than resolved live -- resolve_facet()
 * plus facet_ids() is 227 queries, and a category page renders dozens of
 * specialty links.
 */
function specialty_slug( string $slug ): string {
	static $map = null;

	if ( null === $map ) {
		$map  = array();
		$path = ORIA_CORE_DIR . HOMES_FILE;
		if ( is_readable( $path ) ) {
			$json = json_decode( (string) file_get_contents( $path ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			if ( is_array( $json['slugs'] ?? null ) ) {
				$map = $json['slugs'];
			}
		}
	}

	return (string) ( $map[ $slug ] ?? $slug );
}

function specialty_home( string $slug ): string {
	$homes = specialty_homes();
	return (string) ( $homes[ $slug ] ?? '' );
}

/**
 * The home category as a term, or null.
 *
 * Verifies the slug still resolves: the map is data and the taxonomy is
 * data, and a renamed category would otherwise leave a URL pointing at a
 * segment that no longer exists.
 */
function specialty_home_term( string $slug ): ?\WP_Term {
	$cat = specialty_home( $slug );
	if ( '' === $cat ) {
		return null;
	}
	$term = get_term_by( 'slug', $cat, Taxonomies\PRACTICE );

	return $term instanceof \WP_Term ? $term : null;
}

/**
 * Where a directory "browse by area" pill should send people: the new
 * directory with that region applied in preview/live, else the region's
 * own page.
 */
function region_url( \WP_Term $region ): string {
	if ( '' === mode() ) {
		return (string) get_term_link( $region );
	}
	return get_post_type_archive_link( PostTypes\LISTING ) . '?region=' . rawurlencode( $region->slug );
}

/**
 * Where the "{practice} by area" pills should send people: the new page
 * with that area already applied in preview/live (the engine reads
 * ?region= and ?suburb= on load), else the original /practice/{p}/{area}/
 * page.
 */
function area_url( \WP_Term $practice, \WP_Term $area ): string {
	if ( '' === mode() ) {
		return home_url( '/practice/' . $practice->slug . '/' . $area->slug . '/' );
	}
	// Regions sit under the city term, so parent alone does not tell a
	// region from a suburb — the taxonomy helpers do.
	$q = Taxonomies\is_suburb( $area )
		? 'suburb=' . rawurlencode( wp_specialchars_decode( $area->name, ENT_QUOTES ) )
		: 'region=' . rawurlencode( $area->slug );
	return category_url( $practice ) . '?' . $q;
}

/**
 * Review and preview answer noindex; only live is indexable — and a facet
 * page additionally needs FACET_MIN listings, the same floor as a combo.
 */
function robots( $robots ) {
	/*
	 * is_tax(), not is_category(). These are `practice` taxonomy archives, so
	 * is_category() is false on every one of them and this function returned
	 * at the first line for its entire life -- the FACET_MIN floor below was
	 * never once applied. That is why Search Console shows eight indexed
	 * cold-plunge pages including /practices/creative/cold-plunge/, which has
	 * no listings behind it at all.
	 */
	if ( ! is_tax( Taxonomies\PRACTICE ) ) {
		return $robots;
	}
	if ( 'live' !== mode() ) {
		return 'noindex, follow';
	}
	$f = facet();
	if ( null !== $f ) {
		$term = get_queried_object();
		if ( ! $term instanceof \WP_Term ) {
			return 'noindex, follow';
		}
		/*
		 * An editor's setting under Listings > Facet pages wins over the
		 * floor either way ("Always index" still needs one listing, and the
		 * canonical test below still applies). The facet sitemap reads the
		 * same setting, so the two agree.
		 */
		// The floor counts what this page shows: its own city's listings.
		$n        = facet_n( $term, $f, facet_city( $f ) ?? ( function_exists( '\Oria\Core\Cities\current' ) ? \Oria\Core\Cities\current() : null ) );
		$override = function_exists( '\Oria\Core\FacetIndex\state' ) ? \Oria\Core\FacetIndex\state( category_url( $term ) . $f['slug'] . '/' ) : '';
		if ( 'noindex' === $override || $n < 1 || ( $n < FACET_MIN && 'index' !== $override ) ) {
			return 'noindex, follow';
		}
		/*
		 * A page whose canonical names somewhere else must not also ask to be
		 * indexed. A canonical is a hint Google is free to ignore, and for
		 * three weeks it did; noindex is a directive. The pair actually
		 * consolidates. 'follow' keeps the listings linked from here
		 * reachable, which is the whole reason the page still renders.
		 */
		$self  = category_url( $term ) . $f['slug'] . '/';
		$canon = facet_canonical_url( $term, $f );
		if ( untrailingslashit( $canon ) !== untrailingslashit( $self ) ) {
			return 'noindex, follow';
		}
	}
	return $robots;
}

/** Same trick as the hub: stop a parameterless rule reading as the home page. */
function fix_query( \WP_Query $q ): void {
	if ( ! $q->is_main_query() || ! $q->get( QUERY_VAR ) ) {
		return;
	}
	$q->is_home       = false;
	$q->is_front_page = false;
	$q->is_archive    = false;
	$q->is_singular   = false;
	$q->is_404        = false;
	$q->set( 'posts_per_page', 1 );
}

function template( string $template ): string {
	// The directory itself, in the new layout, once the switch is on.
	if ( '' !== mode() && is_post_type_archive( PostTypes\LISTING ) && ! is_search() ) {
		$found = locate_template( array( 'oria-directory-v2.php' ) );
		if ( $found ) {
			return $found;
		}
	}
	/*
	 * The practice x suburb combos — /practice/recovery/currambine/ — take
	 * the same layout. They kept the v1 taxonomy template only because they
	 * live under the old URL prefix, which was never a reason: a combo is a
	 * category page with one more filter locked, exactly like a facet page.
	 * The URL is untouched; only what renders at it changes.
	 */
	if ( is_category() || ( '' !== mode() && \Oria\Core\Seo\combo_area() ) ) {
		$found = locate_template( array( 'oria-practice-v2.php' ) );
		return $found ? $found : $template;
	}
	if ( ! is_index() ) {
		return $template;
	}
	$found = locate_template( array( 'oria-practices.php' ) );
	return $found ? $found : $template;
}

/**
 * Retire the old bare category address.
 *
 * /practice/{slug}/ and /practices/{slug}/ have been the same page under two
 * URLs since v2 went live; the canonical already named the second one, so
 * this only stops serving the first.
 *
 * Deliberately narrow. A combo (/practice/{p}/{area}/) is a different page
 * that keeps its URL; an intent page has its own redirect in intent-pages.php;
 * feeds and the v2 route itself must never be touched. The V2_VAR test is
 * what separates the two addresses — only the /practices/ rewrite sets it.
 */
function retire_old_category(): void {
	if ( 'live' !== mode() || is_admin() ) {
		return;
	}
	if ( ! is_tax( Taxonomies\PRACTICE ) || get_query_var( V2_VAR ) ) {
		return; // not a practice archive, or already on the new address
	}
	if ( IntentPages\current() ) {
		return; // intent pages do not move
	}
	$term = get_queried_object();
	if ( ! $term instanceof \WP_Term ) {
		return;
	}
	$combo = \Oria\Core\Seo\combo_area();
	if ( null !== $combo ) {
		/*
		 * A suburb combo moves to the facet address -- but only when the
		 * slug resolves as an area THERE. If it turns out to name a service
		 * under this category, redirecting would land on different content,
		 * and the combo stays where it is instead.
		 */
		$f = resolve_facet( $term, $combo->slug );
		if ( null !== $f && 'area' === ( $f['key'] ?? '' ) ) {
			/*
			 * Two things the old form of this got wrong, both of which sent
			 * a 301 somewhere that answers 404.
			 *
			 * The city: category_url() with no city falls back to the default
			 * one, so /practice/spa/margaret-river-town/ was moving to
			 * /explore/perth/spa/margaret-river-town/ -- a Perth address for a
			 * southern suburb, and no such page.
			 *
			 * The count: a combination page exists only while a listing sits
			 * in both halves of it, and facet_404() answers 404 when none
			 * does. Retreats has nothing in East Victoria Park, so the
			 * redirect landed on a page that is supposed to be gone. Semrush
			 * found those by crawling the pre-migration URLs it still holds.
			 *
			 * Same pair of faults, and the same repair, as Redirects\
			 * survivable() makes for the stored 301 map -- this branch is the
			 * other way into the identical destination and was missed. The
			 * count is facet_404()'s own so the two cannot disagree.
			 */
			$city = facet_city( $f );
			$rows = facet_ids( $term, $f );
			if ( $rows && function_exists( '\Oria\Core\Cities\filter_ids' ) ) {
				$rows = \Oria\Core\Cities\filter_ids( $rows, $city );
			}

			$target = count( $rows ) > 0
				? category_url( $term, $city ) . $f['slug'] . '/'
				: category_url( $term, $city );

			wp_safe_redirect( $target, 301 );
			exit;
		}
		return;
	}

	/*
	 * Decided on the path, not on WP's query flags. is_feed() and the feed
	 * query var are both still empty here at priority 7, so guarding on them
	 * silently sent /practice/{slug}/feed/ to a category page — and the new
	 * address has no feed to send it to anyway: /practices/{slug}/feed/
	 * matches the facet rule with a facet named "feed" and 404s.
	 *
	 * The URLs that should move are exactly two shapes. Everything else —
	 * feeds, comment feeds, embeds, trackbacks, whatever is added next —
	 * falls through and keeps working where it is.
	 */
	$path = (string) wp_parse_url( (string) ( $_SERVER['REQUEST_URI'] ?? '' ), PHP_URL_PATH );
	if ( ! preg_match( '#^/practice/[^/]+/(?:page/(\d+)/)?$#', $path, $m ) ) {
		return;
	}

	$target = category_url( $term );
	if ( ! empty( $m[1] ) && (int) $m[1] > 1 ) {
		// Page 2 of the old address is page 2 of the new one, not page 1:
		// dropping it would redirect a real page to different content.
		$target .= 'page/' . (int) $m[1] . '/';
	}
	wp_safe_redirect( $target, 301 );
	exit;
}

/**
 * The public page for a service, or '' when it has none worth linking.
 *
 * Goes through the owning category — the same one facet_canonical_url()
 * picks — so a link never lands on a copy that canonicals somewhere else,
 * and never on a page below the gate that robots() would noindex.
 */
function service_url( string $service_slug ): string {
	if ( 'live' !== mode() ) {
		return '';
	}
	$owner = facet_owner( $service_slug );
	if ( '' === $owner ) {
		return '';
	}
	$term = get_term_by( 'slug', $owner, Taxonomies\PRACTICE );
	if ( ! $term instanceof \WP_Term ) {
		return '';
	}
	$facet = resolve_facet( $term, $service_slug );
	if ( null === $facet ) {
		return '';
	}
	/*
	 * Counted where the link would land. category_url() follows the city
	 * being viewed, so on a southern listing this built
	 * /explore/margaret-river/recovery/traditional-sauna/ off a corpus-wide
	 * count of twenty-odd -- and that page 404s, because none of them are
	 * south. No listings here, no link.
	 */
	$rows = facet_ids( $term, $facet );
	if ( function_exists( '\Oria\Core\Cities\filter_ids' ) ) {
		$rows = \Oria\Core\Cities\filter_ids( $rows );
	}
	if ( count( $rows ) < FACET_MIN ) {
		return '';
	}

	/*
	 * The page that is indexed, not the one built from the slug: the ice
	 * bath service's own address is a noindexed twin of /spa/cold-plunge/,
	 * and every listing with an ice bath was linking there, spending its
	 * internal link on a page search engines are told to drop.
	 */
	return facet_canonical_url( $term, $facet );
}

/**
 * The one category a service's facet page belongs to.
 *
 * A service may be registered to several categories, and it should be
 * browsable from all of them — but only one of those pages is the answer to
 * "remedial massage perth". The first category in the registry entry is that
 * one: an editorial decision that holds still, rather than whichever page
 * happens to hold the most listings this week.
 *
 * This applies however many categories the entry lists. A service registered
 * to one category still turns up as a facet elsewhere — resolve_facet() finds
 * the term on any listing, whatever category that listing sits in — so
 * /practices/spa/reiki/ exists even though reiki is registered to energy
 * alone. Those were the noisiest duplicates of the lot: reiki had four copies
 * and yin yoga four, none of which the registry ever sanctioned.
 *
 * Returns '' only for a term the registry does not know, which is every
 * specialty facet: those have no category registry to consult.
 */
/**
 * The specialty a service term is another name for, if any.
 *
 * Most pairs share a slug and need no entry. These two do not, and a slug
 * comparison alone left /practices/recovery/ice-bath/ competing with
 * /perth/cold-plunge/ for the same searches. Written out rather than
 * inferred: "ice bath" and "cold plunge" are the same thing to a reader but
 * nothing in the data says so, and a fuzzy match would eventually fold two
 * modalities together that are genuinely different.
 *
 * @return string The specialty slug to prefer, or the service slug unchanged.
 */
function specialty_twin( string $service ): string {
	$synonyms = array(
		'ice-bath'                  => 'cold-plunge',
		'hyperbaric-oxygen-therapy' => 'hyperbaric-oxygen',
	);
	return (string) ( $synonyms[ $service ] ?? $service );
}

function facet_owner( string $service ): string {
	static $map = null;
	if ( null === $map ) {
		$map = array();
		if ( function_exists( '\Oria\Core\Services\vocabulary' ) ) {
			foreach ( \Oria\Core\Services\vocabulary() as $entry ) {
				$cats = (array) ( $entry['categories'] ?? array() );
				if ( $cats ) {
					$map[ (string) $entry['slug'] ] = (string) reset( $cats );
				}
			}
		}
	}
	return (string) ( $map[ $service ] ?? '' );
}

/**
 * The city an area facet belongs to, or null when the facet is not an area.
 *
 * Only the sitemap needs this. At runtime Cities\current() reads the city out
 * of the URL being served, so /explore/margaret-river/spa/margaret-river-town/
 * canonicalises to itself correctly. A sitemap is built with no request behind
 * it, current() falls back to the default city, and every Margaret River area
 * facet was therefore advertised as /explore/perth/{category}/{area}/ -- twelve
 * URLs in facet-sitemap.xml, all of them 404, on a site with no crawl budget to
 * spare. The pages themselves were fine the whole time and live at the
 * Margaret River address.
 *
 * A city is a root area term whose slug Cities knows, so walking to the top of
 * the hierarchy answers it for a city, a region or a suburb alike.
 *
 * @return array<string, mixed>|null
 */
function facet_city( array $facet ): ?array {
	if ( 'area' !== ( $facet['key'] ?? '' ) ) {
		return null;
	}
	if ( ! function_exists( '\Oria\Core\Cities\get' ) ) {
		return null;
	}

	$term = get_term_by( 'slug', (string) $facet['value'], Taxonomies\AREA );
	if ( ! $term instanceof \WP_Term ) {
		return null;
	}

	$top = $term;
	$anc = (array) get_ancestors( $term->term_id, Taxonomies\AREA, 'taxonomy' );
	if ( $anc ) {
		// get_ancestors runs parent-first, so the last entry is the root.
		$root = get_term( (int) end( $anc ), Taxonomies\AREA );
		if ( $root instanceof \WP_Term ) {
			$top = $root;
		}
	}
	if ( 0 !== (int) $top->parent ) {
		return null;
	}

	return \Oria\Core\Cities\get( $top->slug );
}

/**
 * Where a facet page's canonical should point: itself, or the owning
 * category's copy of the same facet.
 *
 * Only ever redirects the tag when the owner's page is genuinely publishable
 * — pointing a live page at one robots() would noindex is worse than the
 * duplication it set out to fix.
 */
function facet_canonical_url( \WP_Term $practice, array $facet, ?array $city = null ): string {
	$self = category_url( $practice, $city ) . $facet['slug'] . '/';

	/*
	 * A facet that is the whole category under another name hands over to
	 * it (facet-guides.json "merge_into_category"): /creative-workshops/pottery/
	 * listed the same studios as /creative-workshops/ and the pair split
	 * "pottery classes perth". robots() then noindexes the copy and the
	 * sitemap skips it, both because the canonical is no longer itself.
	 */
	if ( function_exists( '\Oria\Core\FacetGuides\merges_into_category' ) && \Oria\Core\FacetGuides\merges_into_category( $facet ) ) {
		return category_url( $practice, $city );
	}

	/*
	 * A modality has one home, and it is not inside a category.
	 *
	 * /perth/{modality}/ holds every listing of the modality rather than one
	 * category's slice, and it is already where the site's own cards link.
	 * Cold plunge was answering at seven category URLs besides it, splitting
	 * 1,152 impressions of demand seven ways.
	 *
	 * Only point there when the term resolves -- a canonical aimed at a page
	 * that does not exist is worse than the duplication it set out to fix.
	 */
	if ( 'spec' === ( $facet['key'] ?? '' ) ) {
		$term = get_term_by( 'slug', (string) $facet['value'], Taxonomies\SPECIALTY );
		if ( $term instanceof \WP_Term ) {
			$url = specialty_url( $term );
			if ( is_string( $url ) && '' !== $url ) {
				return $url;
			}
		}
		return $self;
	}

	if ( 'svc' !== ( $facet['key'] ?? '' ) ) {
		return $self;
	}

	/*
	 * Some modalities exist in both taxonomies -- infrared sauna, ice bath,
	 * red light therapy and hyperbaric oxygen are each a service term AND a
	 * specialty. resolve_facet() consults services first, so under the owning
	 * category they took the service path and stayed self-canonical, leaving
	 * /practices/recovery/infrared-sauna/ competing with
	 * /perth/infrared-sauna/ for the same searches.
	 *
	 * Where both exist the specialty page wins: it holds the modality across
	 * every category rather than one category's slice of it.
	 */
	$twin = get_term_by( 'slug', specialty_twin( (string) $facet['value'] ), Taxonomies\SPECIALTY );
	if ( $twin instanceof \WP_Term ) {
		$url = specialty_url( $twin );
		if ( is_string( $url ) && '' !== $url ) {
			return $url;
		}
	}

	$owner = facet_owner( (string) $facet['value'] );
	if ( '' === $owner || $owner === $practice->slug ) {
		return $self;
	}
	$term = get_term_by( 'slug', $owner, Taxonomies\PRACTICE );
	if ( ! $term instanceof \WP_Term ) {
		return $self;
	}

	/*
	 * Resolve the service against the owner rather than reusing the facet in
	 * hand: the same service can answer at a different address in a different
	 * category. resolve_facet() consults the intent registry first, so
	 * yin-yoga is /practices/spa/yin-yoga/ under spa and /practices/yoga/yin/
	 * under yoga, where a framed intent page claims it. Reusing this slug
	 * pointed four canonicals at /practices/yoga/yin-yoga/, which no sitemap
	 * carries and nothing links to.
	 */
	$owned = resolve_facet( $term, (string) $facet['value'] );
	if ( null === $owned ) {
		return $self;
	}
	if ( count( facet_ids( $term, $owned ) ) < FACET_MIN ) {
		return $self;
	}
	return category_url( $term ) . $owned['slug'] . '/';
}

/* ---------------------------------------------------------------- sitemap */

/**
 * Every facet page that is actually indexable, as absolute URLs.
 *
 * The gate is not re-derived here — it is the same pair of conditions
 * robots() applies (live mode, and FACET_MIN listings behind the facet),
 * so a page can never be advertised in the sitemap while carrying noindex.
 *
 * Candidates come from the terms the category's own listings carry, which
 * is the only honest source: a service that no listing in this category
 * offers has no page here to find. Each candidate goes through
 * resolve_facet() so the URL emitted is the canonical spelling — the one
 * facet_404() redirects the others to — and never a second address for a
 * page already listed.
 *
 * Intent-backed facets are left out on purpose. Those have a registry
 * frame and are published by IntentPages' own sitemap; listing them twice
 * would put one page at one URL in two sitemaps.
 *
 * @return list<array{loc: string}>
 */
function sitemap_entries(): array {
	if ( 'live' !== mode() ) {
		return array();
	}

	$cached = get_transient( SITEMAP_CACHE );
	if ( is_array( $cached ) ) {
		return $cached;
	}

	$out       = array();
	$inventory = array();

	$cities = function_exists( '\Oria\Core\Cities\live' ) ? \Oria\Core\Cities\live() : array( null );

	foreach ( practices() as $practice ) {
		// A category waiting for launch is noindex; so is everything in it.
		if ( function_exists( '\Oria\Core\Sources\is_pending' ) && \Oria\Core\Sources\is_pending( $practice ) ) {
			continue;
		}
		$ids = function_exists( '\Oria\Core\Intents\listings_in' )
			? \Oria\Core\Intents\listings_in( $practice )
			: array();
		if ( ! $ids ) {
			continue;
		}

		// The slugs a person could actually reach on this category.
		$candidates = array();
		foreach ( $ids as $id ) {
			foreach ( array( 'service', Taxonomies\SPECIALTY, Taxonomies\AREA ) as $tax ) {
				if ( ! taxonomy_exists( $tax ) ) {
					continue;
				}
				$terms = wp_get_post_terms( (int) $id, $tax );
				if ( is_wp_error( $terms ) ) {
					continue;
				}
				foreach ( $terms as $t ) {
					$candidates[ $t->slug ] = true;
					// A suburb nominates its region too, so "in the north"
					// pages exist wherever they clear the same gate.
					if ( Taxonomies\AREA === $tax && $t->parent ) {
						$p = get_term( (int) $t->parent, Taxonomies\AREA );
						if ( $p instanceof \WP_Term ) {
							$candidates[ $p->slug ] = true;
						}
					}
				}
			}
		}

		if ( isset( SAME_AS_FACET[ $practice->slug ] ) ) {
			continue; // answers at its parent's facet page; see merge_same_as_facet()
		}
		$seen = array();
		foreach ( array_keys( $candidates ) as $slug ) {
			$f = resolve_facet( $practice, $slug );
			if ( null === $f || null !== $f['page'] ) {
				continue; // unresolvable, or the intent sitemap's to publish
			}
			if ( isset( $seen[ $f['slug'] ] ) ) {
				continue; // a non-canonical spelling of one already emitted
			}
			$seen[ $f['slug'] ] = true;

			if ( null !== is_city_facet( $f ) ) {
				continue; // the category page itself; facet_404() 301s it there
			}

			/*
			 * An area facet answers under its own city. Anything else can be a
			 * page in every city -- /explore/margaret-river/spa/cold-plunge/
			 * holds five listings of its own and had 280 impressions, yet the
			 * walk only ever built Perth's -- so each city is tried, and each
			 * is counted within itself.
			 */
			$fcity = facet_city( $f );
			foreach ( $fcity ? array( $fcity ) : $cities as $city ) {
			$n = facet_n( $practice, $f, $city );
			if ( $n < 1 ) {
				continue;
			}
			$loc = in_city( facet_canonical_url( $practice, $f, $city ), $city );
			if ( $loc !== category_url( $practice, $city ) . $f['slug'] . '/' ) {
				continue; // a non-owner copy; the owner's entry covers it
			}
			// Every facet home, floor or not, for Listings > Facet pages.
			$inventory[] = array(
				'loc'      => $loc,
				'label'    => (string) $f['label'],
				'practice' => wp_specialchars_decode( $practice->name, ENT_QUOTES ),
				'n'        => $n,
			);
			// The editor's setting wins; otherwise the floor, as robots() rules.
			$override = function_exists( '\Oria\Core\FacetIndex\state' ) ? \Oria\Core\FacetIndex\state( $loc ) : '';
			if ( 'noindex' === $override || ( $n < FACET_MIN && 'index' !== $override ) ) {
				continue;
			}
			// The date of the last real change: a listing edited, added or
			// removed, or the page's own words (facet-guides.json) -- never
			// the moment the sitemap was built.
			$shown = facet_ids( $practice, $f );
			if ( function_exists( '\Oria\Core\Cities\filter_ids' ) && $city ) {
				$shown = \Oria\Core\Cities\filter_ids( $shown, $city );
			}
			$words = ( function_exists( '\Oria\Core\FacetGuides\entry' ) && \Oria\Core\FacetGuides\entry( $f ) ) ? array( ORIA_CORE_DIR . 'data/facet-guides.json' ) : array();
			$out[] = array(
				'loc' => $loc,
				'mod' => function_exists( '\Oria\Core\Lastmod\for_url' ) ? \Oria\Core\Lastmod\for_url( $loc, $shown, $words ) : gmdate( 'c' ),
			);
			}
		}
	}

	set_transient( SITEMAP_CACHE, $out, DAY_IN_SECONDS );
	if ( defined( '\Oria\Core\FacetIndex\INVENTORY' ) ) {
		set_transient( \Oria\Core\FacetIndex\INVENTORY, $inventory, DAY_IN_SECONDS );
	}
	return $out;
}

/**
 * Drop the cached list when the data behind it moves.
 *
 * Both hooks fire on far more than listings, so each checks first: rebuilding
 * this on an unrelated save would hand the two-minute walk to whoever pressed
 * Update.
 */
function flush_sitemap_cache( $post_id = 0 ): void {
	if ( $post_id && PostTypes\LISTING !== get_post_type( (int) $post_id ) ) {
		return;
	}
	delete_transient( SITEMAP_CACHE );
	// The same listing moving is what changes a facet's count either way.
	delete_transient( SPEC_SITEMAP_CACHE );
}

/** @param int $object_id */
function flush_sitemap_cache_terms( $object_id, $terms = null, $tt_ids = null, $taxonomy = '' ): void {
	if ( ! in_array( (string) $taxonomy, array( 'service', Taxonomies\SPECIALTY, Taxonomies\PRACTICE, Taxonomies\AREA ), true ) ) {
		return;
	}
	flush_sitemap_cache( (int) $object_id );
}

function register_sitemap(): void {
	if ( ! isset( $GLOBALS['wpseo_sitemaps'] ) || ! method_exists( $GLOBALS['wpseo_sitemaps'], 'register_sitemap' ) ) {
		return;
	}
	$GLOBALS['wpseo_sitemaps']->register_sitemap( SITEMAP, __NAMESPACE__ . '\build_sitemap' );
}

function build_sitemap(): void {
	$sm = $GLOBALS['wpseo_sitemaps'] ?? null;
	if ( ! $sm || ! isset( $sm->renderer ) ) {
		return;
	}
	$links = array();
	foreach ( sitemap_entries() as $e ) {
		$links[] = array( 'loc' => $e['loc'], 'mod' => (string) ( $e['mod'] ?? gmdate( 'c' ) ) );
	}
	$sm->set_sitemap( $sm->renderer->get_sitemap( $links, SITEMAP, 1 ) );
}

/** Only advertise the sitemap when it has something in it. */
function sitemap_index( $xml ) {
	if ( ! sitemap_entries() ) {
		return $xml;
	}
	return $xml . sprintf(
		"<sitemap><loc>%s</loc><lastmod>%s</lastmod></sitemap>\n",
		esc_url( home_url( '/' . SITEMAP . '-sitemap.xml' ) ),
		esc_html( \Oria\Core\Lastmod\newest( sitemap_entries() ) )
	);
}

/**
 * The practice terms worth a tile: anything with listings of its own, or
 * whose children have listings — a parent such as "Mind & Mental
 * Wellbeing" counts nothing directly and is still a real category.
 *
 * @return list<\WP_Term>
 */
function practices(): array {
	$terms = get_terms(
		array(
			'taxonomy'   => Taxonomies\PRACTICE,
			'hide_empty' => false,
			'orderby'    => 'name',
		)
	);
	if ( is_wp_error( $terms ) ) {
		return array();
	}
	$out = array();
	foreach ( $terms as $t ) {
		if ( $t->count > 0 ) {
			$out[] = $t;
			continue;
		}
		$kids = get_terms(
			array(
				'taxonomy'   => Taxonomies\PRACTICE,
				'parent'     => $t->term_id,
				'hide_empty' => true,
				'fields'     => 'ids',
			)
		);
		if ( is_array( $kids ) && $kids ) {
			$out[] = $t;
		}
	}
	return $out;
}

/** @return list<array{url: string, label: string, count: int}> */
function intent_links( \WP_Term $practice ): array {
	$links = array();
	$seen  = array(); // "key:value" filters already linked, so a style is never listed twice
	if ( function_exists( '\Oria\Core\IntentPages\visible_for' ) ) {
		foreach ( IntentPages\visible_for( $practice->slug ) as $p ) {
			$links[] = array(
				// The same page under the new family once v2 is on.
				'url'   => '' !== mode() ? category_url( $practice ) . $p['intent'] . '/' : IntentPages\url( $p['practice'], $p['intent'] ),
				'label' => (string) ( $p['frame']['h1'] ?? $p['label'] ),
				'count' => (int) IntentPages\facts( $p )['count'],
			);
			foreach ( $p['filter'] as $k => $v ) {
				$seen[ $k . ':' . $v ] = true;
			}
		}
	}
	// In preview/live the tile also lists the category's own styles and
	// specialties — the drill-down the Style & specialty facet offers.
	if ( '' !== mode() ) {
		foreach ( style_links( $practice ) as $l ) {
			if ( empty( $seen[ $l['key'] . ':' . $l['value'] ] ) ) {
				$links[] = $l;
			}
		}
	}
	// Five per tile at most: the most used first. The rest are one click
	// away in the category's own Style & specialty facet.
	usort( $links, static fn( array $a, array $b ): int => $b['count'] <=> $a['count'] ?: strcasecmp( $a['label'], $b['label'] ) );
	return array_slice( $links, 0, TILE_LINKS );
}

/**
 * The styles (service terms) and specialties with listings inside a
 * category, as clean facet links with counts — most used first. Only
 * those reaching FACET_MIN listings, which is also the floor a facet page
 * needs before it may be indexed, so every link here lands somewhere
 * worth landing. Where a style and a specialty share a name, the one
 * reaching more listings is kept.
 *
 * @return list<array{url:string,label:string,count:int,key:string,value:string}>
 */
function style_links( \WP_Term $practice, int $min = FACET_MIN ): array {
	$ids = function_exists( '\Oria\Core\Intents\listings_in' ) ? \Oria\Core\Intents\listings_in( $practice ) : array();
	if ( ! $ids ) {
		return array();
	}
	$counts = array(); // "key:slug" => [term, count, key]
	foreach ( $ids as $id ) {
		foreach ( array( 'svc' => 'service', 'spec' => Taxonomies\SPECIALTY ) as $key => $tax ) {
			if ( ! taxonomy_exists( $tax ) ) {
				continue;
			}
			$terms = wp_get_post_terms( (int) $id, $tax );
			if ( is_wp_error( $terms ) ) {
				continue;
			}
			foreach ( $terms as $t ) {
				$k = $key . ':' . $t->slug;
				$counts[ $k ] = array( 'term' => $t, 'count' => ( $counts[ $k ]['count'] ?? 0 ) + 1, 'key' => $key );
			}
		}
	}
	// One entry per name.
	$by_name = array();
	foreach ( $counts as $row ) {
		$name = strtolower( wp_specialchars_decode( $row['term']->name, ENT_QUOTES ) );
		if ( ! isset( $by_name[ $name ] ) || $row['count'] > $by_name[ $name ]['count'] ) {
			$by_name[ $name ] = $row;
		}
	}
	$out   = array();
	$pname = strtolower( wp_specialchars_decode( $practice->name, ENT_QUOTES ) );

	/*
	 * A style has to be characteristic of the category, not merely present
	 * in it. The absolute floor alone was not enough: three breathwork
	 * studios that also run a retreat put "Wellness retreats" on the
	 * Breathwork tile, and three day spas with a sauna put "Infrared sauna"
	 * on Beauty. Both are true of the data and neither is a sub-category of
	 * anything — they read as a miscategorisation to anyone scanning the
	 * page.
	 *
	 * So a style must also be carried by a share of the category before it
	 * is offered as a way in. The share scales with the category, which the
	 * flat minimum could not: three of ten listings says something, three
	 * of forty says almost nothing.
	 */
	$floor = max( $min, (int) ceil( STYLE_SHARE * count( $ids ) ) );

	foreach ( $by_name as $row ) {
		if ( $row['count'] < $floor ) {
			continue;
		}
		// A style that is just the category's own name says nothing new.
		if ( $row['term']->slug === $practice->slug || strtolower( wp_specialchars_decode( $row['term']->name, ENT_QUOTES ) ) === $pname ) {
			continue;
		}
		// The facet resolver owns the canonical slug (short forms, registry
		// pages); a term it cannot resolve gets no link rather than a 404.
		$slug  = 'svc' === $row['key'] ? preg_replace( '/-' . preg_quote( $practice->slug, '/' ) . '$/', '', $row['term']->slug ) : $row['term']->slug;
		$facet = resolve_facet( $practice, (string) $slug );
		if ( null === $facet || $facet['value'] !== $row['term']->slug ) {
			$facet = resolve_facet( $practice, $row['term']->slug );
		}
		if ( null === $facet || $facet['value'] !== $row['term']->slug ) {
			continue;
		}
		$out[] = array(
			'url'   => category_url( $practice ) . $facet['slug'] . '/',
			'label' => (string) $facet['label'],
			'count' => (int) $row['count'],
			'key'   => (string) $facet['key'],
			'value' => (string) $facet['value'],
		);
	}
	usort( $out, static fn( array $a, array $b ): int => $b['count'] <=> $a['count'] ?: strcasecmp( $a['label'], $b['label'] ) );
	return $out;
}

/* ------------------------------------------------------------------ seo */

function title( $title ) {
	if ( is_404() ) {
		return $title; // never a facet's words on a not-found page
	}
	if ( is_index() ) {
		return sprintf( 'Wellness practices in Perth: every category we list | %s', get_bloginfo( 'name' ) );
	}
	$f = facet();
	if ( null !== $f ) {
		$own = (string) ( $f['page']['frame']['title'] ?? '' );
		if ( '' !== $own ) {
			return $own;
		}
		/*
		 * A facet guide may write its own title (facet-guides.json "title",
		 * {count} filled with this page's count), for a page whose searchers
		 * want something the generic "— N Places" shape cannot say, such as
		 * "Compare … Places & Prices". Only where a guide sets one.
		 */
		$guided = function_exists( '\Oria\Core\FacetGuides\entry' ) && \Oria\Core\FacetGuides\applies( $f ) ? trim( (string) ( \Oria\Core\FacetGuides\entry( $f )['title'] ?? '' ) ) : '';
		$term   = get_queried_object();
		if ( '' !== $guided && $term instanceof \WP_Term ) {
			return str_replace( '{count}', (string) facet_count( $term, $f ), $guided ) . ' | ' . get_bloginfo( 'name' );
		}
		/*
		 * A service or specialty facet names the same thing the
		 * /perth/{term}/ specialty page does, and both shipped the identical
		 * title -- "Infrared sauna in Perth" on two indexed, self-canonical
		 * URLs, 51 pairs of them site-wide. Google had to pick one and
		 * neither got the whole signal.
		 *
		 * The category is what actually distinguishes this page: the service
		 * scoped to one practice, where the specialty page is the service
		 * across all of them. So the title says so -- the same shape the
		 * audience facets have always used.
		 */
		$term = get_queried_object();
		if ( $term instanceof \WP_Term && in_array( $f['key'], array( 'svc', 'spec' ), true ) ) {
			$bare = (string) preg_replace( '/ in ' . preg_quote( label_city(), '/' ) . '$/', '', $f['label'] );
			/*
			 * On the facet's HOME page -- the one the other categories'
			 * copies canonicalise to -- lead with what people search and
			 * the count that makes the result worth clicking: "Ice Baths &
			 * Cold Plunges in Perth — 25 Places". The /perth/{specialty}/
			 * pages the category suffix below was keeping apart from are
			 * retired (they 301 here), so on the home page it only pushed
			 * the search words to the back.
			 */
			$home = 'svc' === $f['key'] ? facet_owner( (string) $f['value'] ) : specialty_home( (string) $f['value'] );
			if ( $home === $term->slug ) {
				$lead = function_exists( '\Oria\Core\FacetGuides\phrase' ) ? \Oria\Core\FacetGuides\phrase( $f ) : '';
				$n = facet_count( $term, $f );
				return $n > 1
					? sprintf( '%s in %s — %d Places | %s', '' !== $lead ? $lead : $bare, label_city(), $n, get_bloginfo( 'name' ) )
					: sprintf( '%s in %s | %s', '' !== $lead ? $lead : $bare, label_city(), get_bloginfo( 'name' ) );
			}
			return sprintf(
				'%s — %s in Perth | %s',
				$bare,
				wp_specialchars_decode( $term->name, ENT_QUOTES ),
				get_bloginfo( 'name' )
			);
		}
		$massage = massage_area( $f );
		if ( '' !== $massage ) {
			return sprintf( 'Massage in %s: Compare Local Places | %s', $massage, get_bloginfo( 'name' ) );
		}
		return sprintf( '%s | %s', $f['label'], get_bloginfo( 'name' ) );
	}
	return $title;
}

/**
 * The place name on a Massage & Bodywork suburb or region page, else ''.
 *
 * People type "massage mandurah", never "massage & bodywork mandurah", and
 * the category's full name pushed the place to the end of the title.
 */
function massage_area( array $facet ): string {
	$term = get_queried_object();
	if ( 'area' !== ( $facet['key'] ?? '' ) || ! $term instanceof \WP_Term || 'bodywork' !== $term->slug ) {
		return '';
	}
	$area = get_term_by( 'slug', (string) $facet['value'], Taxonomies\AREA );
	return $area instanceof \WP_Term ? wp_specialchars_decode( $area->name, ENT_QUOTES ) : '';
}

/**
 * The term a facet is built on, where it has one.
 *
 * A facet page is a practice archive locked to one thing: a service, a
 * specialty, an audience. That thing is usually a term with content of
 * its own -- an FAQ, an intro -- written before the facet URLs existed
 * and stranded when they arrived. This hands it back so a facet page can
 * use it.
 *
 * Format, price and area facets are not terms, so they return null.
 */
function facet_term( array $facet ): ?\WP_Term {
	$tax = array(
		'svc'  => 'service',
		'spec' => Taxonomies\SPECIALTY,
		'aud'  => 'audience',
	)[ (string) ( $facet['key'] ?? '' ) ] ?? '';

	if ( '' === $tax || ! taxonomy_exists( $tax ) ) {
		return null;
	}

	$term = get_term_by( 'slug', (string) ( $facet['value'] ?? '' ), $tax );

	return $term instanceof \WP_Term ? $term : null;
}

/**
 * How many places this facet actually shows, counted once.
 *
 * The title and the meta description used to count separately, and only
 * the title narrowed the set to the current city -- so on any facet with
 * listings outside it the description said 38 where the title said 36.
 * Two different numbers for the same page, in the same search result, on
 * a site whose whole claim is that the counts are checked by hand.
 *
 * Anything that states a count for a facet goes through here.
 */
function facet_count( \WP_Term $term, array $facet ): int {
	$ids = facet_ids( $term, $facet );

	if ( function_exists( '\Oria\Core\Cities\filter_ids' ) && function_exists( '\Oria\Core\Cities\current' ) ) {
		$ids = \Oria\Core\Cities\filter_ids( $ids, \Oria\Core\Cities\current() );
	}

	return count( $ids );
}

function description( $desc ) {
	if ( is_404() ) {
		return $desc; // never a facet's words on a not-found page
	}
	if ( is_index() ) {
		return 'Every wellness practice category Oria Haven lists in Perth — massage, yoga and Pilates, breathwork, meditation, recovery, naturopathy and more — with the pages inside each.';
	}
	$f = facet();
	if ( null !== $f ) {
		$own = (string) ( $f['page']['frame']['description'] ?? '' );
		if ( '' !== $own ) {
			return $own;
		}
		$term = get_queried_object();
		$n    = $term instanceof \WP_Term ? facet_count( $term, $f ) : 0;

		// A guide's own line, where one has been written for this facet.
		if ( function_exists( '\Oria\Core\FacetGuides\description' ) ) {
			$guide = \Oria\Core\FacetGuides\description( $f, $n );
			if ( '' !== $guide ) {
				return $guide;
			}
		}

		$massage = massage_area( $f );
		if ( '' !== $massage && $n > 1 ) {
			return sprintf( 'Compare %1$d massage and bodywork places in %2$s: what each one offers, prices where they publish them, addresses and how to book.', $n, $massage );
		}

		return sprintf( '%s — %s checked by hand, with timetables, prices and contact details. Counted live from the Oria Haven directory.', $f['label'], $n ? sprintf( _n( '%d practice', '%d practices', $n, 'oria' ), $n ) : 'practices' );
	}
	return $desc;
}

/**
 * Make the schema graph describe THIS page, not its parent category.
 *
 * Yoast builds the graph from the main query. On a facet page the main
 * query is the practice archive, so the CollectionPage claimed to be
 * /explore/perth/fitness/ while the canonical said
 * /explore/perth/fitness/reformer/ -- the page telling Google two different
 * things about what it is, with the structured data contradicting the tag
 * that is supposed to settle it. The breadcrumb had the same gap: it ended
 * at the category and never named the facet a reader had actually opened.
 *
 * The ItemList is already correct; register_list() fixed that separately.
 * This aligns the page node and the trail with it.
 */
function schema_graph( $graph ) {
	if ( ! is_array( $graph ) || ! is_tax( Taxonomies\PRACTICE ) ) {
		return $graph;
	}
	$term = get_queried_object();
	$f    = facet();
	if ( ! $term instanceof \WP_Term || null === $f ) {
		return $graph;
	}

	$url   = facet_canonical_url( $term, $f );
	$label = (string) ( $f['label'] ?? '' );
	if ( '' === $url ) {
		return $graph;
	}

	// The id every other node points at, before it is corrected.
	$old = '';
	foreach ( $graph as $node ) {
		$types = (array) ( $node['@type'] ?? '' );
		if ( array_intersect( $types, array( 'CollectionPage', 'WebPage' ) ) ) {
			$old = (string) ( $node['@id'] ?? '' );
			break;
		}
	}

	foreach ( $graph as &$node ) {
		$types = (array) ( $node['@type'] ?? '' );

		if ( array_intersect( $types, array( 'CollectionPage', 'WebPage' ) ) ) {
			$node['@id'] = $url;
			$node['url'] = $url;
			if ( '' !== $label ) {
				$node['name'] = $label;
			}
		}

		if ( in_array( 'BreadcrumbList', $types, true ) ) {
			$node['@id'] = $url . '#breadcrumb';
			$items       = isset( $node['itemListElement'] ) ? (array) $node['itemListElement'] : array();
			$last        = end( $items );
			$last_name   = is_array( $last ) ? (string) ( $last['name'] ?? '' ) : '';
			// Only add the step if Yoast has not somehow already ended here.
			if ( '' !== $label && $last_name !== $label ) {
				/*
				 * Give the crumb we are demoting its URL back.
				 *
				 * Google lets the FINAL crumb omit `item` -- it is the page
				 * you are on -- and Yoast relies on that, so the category
				 * step arrives with a name and nothing else. Appending the
				 * facet after it turned that into a middle crumb with no
				 * URL, which is an invalid BreadcrumbList: Search Console
				 * reported the page's rich results as failing on
				 * Breadcrumbs. The page indexed fine; the enhancement did
				 * not. Whoever is no longer last needs an address.
				 */
				$k = array_key_last( $items );
				if ( null !== $k && is_array( $items[ $k ] ) && empty( $items[ $k ]['item'] ) ) {
					$cat_link = get_term_link( $term );
					if ( ! is_wp_error( $cat_link ) ) {
						$items[ $k ]['item'] = (string) $cat_link;
					}
				}

				$items[] = array(
					'@type'    => 'ListItem',
					'position' => count( $items ) + 1,
					'name'     => $label,
				);
				$node['itemListElement'] = array_values( $items );
			}

		}
	}
	unset( $node );

	/*
	 * Repoint everything that referenced the old page id -- isPartOf,
	 * mainEntityOfPage, the breadcrumb's about. A dangling @id reference is
	 * worse than the wrong url it replaced.
	 */
	if ( '' !== $old && $old !== $url ) {
		/*
		 * Repoint by PREFIX, not by exact match.
		 *
		 * The page node is not the only thing carrying the old address.
		 * Yoast hangs fragment ids off it -- #breadcrumb, #webpage,
		 * #primaryimage -- and the page node then REFERENCES them. Matching
		 * only the bare id renamed the BreadcrumbList itself while leaving
		 * CollectionPage.breadcrumb pointing at the old
		 * ".../{category}/#breadcrumb", which resolves to nothing. Google
		 * follows that reference, finds a BreadcrumbList with no
		 * itemListElement, and reports the page's structured data as
		 * critically broken -- which it was, on every facet page.
		 */
		array_walk_recursive(
			$graph,
			static function ( &$value, $key ) use ( $old, $url ): void {
				if ( '@id' !== $key || ! is_string( $value ) ) {
					return;
				}
				if ( $value === $old ) {
					$value = $url;
					return;
				}
				if ( 0 === strpos( $value, $old . '#' ) ) {
					$value = $url . substr( $value, strlen( $old ) );
				}
			}
		);
	}

	return $graph;
}

function canonical( $canonical ) {
	/*
	 * is_tax(), not is_category() -- the same dead gate robots() carried.
	 * These are `practice` taxonomy archives, so this branch never ran and
	 * every facet page kept whatever self-canonical Yoast defaulted to. That
	 * is half of why one modality answered at eight indexed addresses.
	 */
	if ( is_tax( Taxonomies\PRACTICE ) ) {
		$term = get_queried_object();
		if ( $term instanceof \WP_Term ) {
			$f = facet();
			if ( null !== $f ) {
				// A facet page is its own address whatever the mode; under
				// review it is noindexed anyway. The exception is a service
				// registered to more than one category, where every copy
				// points at the owning one.
				return facet_canonical_url( $term, $f );
			}
			// Under review the original page stays the canonical one; live,
			// the new page speaks for itself.
			return 'live' === mode() ? category_url( $term ) : original_url( $term );
		}
	}
	if ( is_tax( Taxonomies\PRACTICE ) && ! IntentPages\current() && null === \Oria\Core\Seo\combo_area() ) {
		// The original /practice/{slug}/ page: its own canonical until the
		// switch is flipped to live, when the new page becomes the one.
		//
		// Combos are explicitly not this. /practice/{p}/{area}/ is also a
		// practice archive, so without the guard above it fell in here and
		// was told the category page was its original — overwriting the
		// self-canonical seo_canonical() sets at priority 10, because this
		// filter runs at 25. They are the pages that rank best on the site;
		// they keep their own address.
		$term = get_queried_object();
		if ( $term instanceof \WP_Term ) {
			return 'live' === mode() ? category_url( $term ) : original_url( $term );
		}
	}
	return is_index() ? url() : $canonical;
}

function core_title( array $parts ): array {
	if ( is_index() ) {
		$parts['title'] = 'Wellness practices in Perth';
	} elseif ( null !== facet() ) {
		$parts['title'] = facet()['label'];
	}
	return $parts;
}

/**
 * Specialty terms whose page is gated, so Yoast stops advertising them.
 *
 * A specialty's address is not its own archive: specialty_link() rewrites it
 * to /explore/{city}/{home category}/{specialty}/, which is a facet page and
 * therefore subject to the FACET_MIN floor above. Twenty of the eighty-seven
 * URLs in specialty-sitemap.xml resolve to a facet with one or two listings
 * behind it, so the site was submitting them to Google and then telling
 * Google not to index them -- the "Excluded by 'noindex' tag" report.
 *
 * The floor is not re-derived here. It is the same resolve_facet() and the
 * same facet_ids() count robots() applies, asked one page earlier, so the
 * sitemap and the meta tag cannot drift apart.
 *
 * area-depth.php has done exactly this for suburbs since it was written,
 * which is why the area sitemap has none of these and this one had twenty:
 * the rule existed and was applied to one taxonomy and not its sibling.
 *
 * @return list<int>
 */
function thin_specialty_ids(): array {
	$cached = get_transient( SPEC_SITEMAP_CACHE );
	if ( is_array( $cached ) ) {
		return $cached;
	}

	$out   = array();
	$terms = get_terms(
		array(
			'taxonomy'   => Taxonomies\SPECIALTY,
			'hide_empty' => false,
		)
	);

	foreach ( is_wp_error( $terms ) ? array() : $terms as $term ) {
		if ( ! $term instanceof \WP_Term ) {
			continue;
		}

		$home = specialty_home( $term->slug );
		if ( '' === $home ) {
			continue; // No home declared: still on its flat archive, not a facet.
		}
		if ( $home === $term->slug ) {
			continue; // It IS the category page; three specialties answer there.
		}

		$practice = get_term_by( 'slug', $home, Taxonomies\PRACTICE );
		if ( ! $practice instanceof \WP_Term ) {
			$out[] = (int) $term->term_id; // Home names a category that is gone.
			continue;
		}

		// The slug the router sees, which specialty_link() put in the URL.
		$facet = resolve_facet( $practice, specialty_slug( $term->slug ) );
		if ( null === $facet ) {
			$out[] = (int) $term->term_id; // Nothing answers at that address.
			continue;
		}

		if ( count( facet_ids( $practice, $facet ) ) < FACET_MIN ) {
			$out[] = (int) $term->term_id;
		}
	}

	set_transient( SPEC_SITEMAP_CACHE, $out, DAY_IN_SECONDS );
	return $out;
}

/**
 * @param mixed $ids
 * @return array<int, int>
 */
function exclude_same_as_facet( $ids ): array {
	$ids = is_array( $ids ) ? $ids : array();
	foreach ( array_keys( SAME_AS_FACET ) as $slug ) {
		$t = get_term_by( 'slug', $slug, Taxonomies\PRACTICE );
		if ( $t instanceof \WP_Term ) {
			$ids[] = (int) $t->term_id;
		}
	}
	return $ids;
}

function exclude_thin_specialties( $ids ): array {
	$ids = is_array( $ids ) ? $ids : array();
	return array_values( array_unique( array_map( 'intval', array_merge( $ids, thin_specialty_ids() ) ) ) );
}

/**
 * Addresses another sitemap already carries, for the specialty sitemap to
 * skip.
 *
 * A specialty's link resolves to its facet page, so 65 specialties sat in
 * both specialty-sitemap.xml and facet-sitemap.xml; yoga and nutrition,
 * whose specialty slug is the category's own, sat in the practice sitemap
 * too; four more in the intent sitemap. Nothing breaks when a URL is listed
 * twice, but a sitemap is a statement of what the site considers its pages,
 * and one page should be stated once.
 *
 * @return array<string, true> untrailed URL => true
 */
function other_sitemap_urls(): array {
	static $set = null;
	if ( null !== $set ) {
		return $set;
	}
	$set  = array();
	$urls = array_column( sitemap_entries(), 'loc' );
	if ( function_exists( '\Oria\Core\IntentPages\sitemap_entries' ) ) {
		$urls = array_merge( $urls, array_column( \Oria\Core\IntentPages\sitemap_entries(), 'loc' ) );
	}
	foreach ( practices() as $p ) {
		$urls[] = category_url( $p );
	}
	foreach ( $urls as $u ) {
		$set[ untrailingslashit( (string) $u ) ] = true;
	}
	return $set;
}

/**
 * wpseo_sitemap_entry: drop a specialty whose address is published by the
 * facet, practice or intent sitemap.
 *
 * @param mixed  $url
 * @param string $type
 * @param mixed  $object
 * @return mixed
 */
function dedupe_specialty_entry( $url, $type = '', $object = null ) {
	if ( 'term' !== $type || ! $object instanceof \WP_Term || Taxonomies\SPECIALTY !== $object->taxonomy || ! is_array( $url ) ) {
		return $url;
	}
	$loc = untrailingslashit( (string) ( $url['loc'] ?? '' ) );
	return ( '' !== $loc && isset( other_sitemap_urls()[ $loc ] ) ) ? false : $url;
}

/**
 * wpseo_sitemap_exclude_taxonomy: leave specialty-sitemap.xml out of the
 * index while every specialty it would list is already published elsewhere
 * (today, all of them) -- an empty sitemap in the index reads as a fault.
 * The moment one specialty is not covered, the sitemap comes back.
 *
 * @param mixed  $exclude
 * @param string $taxonomy
 * @return mixed
 */
function skip_empty_specialty_sitemap( $exclude, $taxonomy = '' ) {
	if ( Taxonomies\SPECIALTY !== $taxonomy || $exclude ) {
		return $exclude;
	}
	$thin  = array_flip( thin_specialty_ids() );
	$terms = get_terms( array( 'taxonomy' => Taxonomies\SPECIALTY, 'hide_empty' => true ) );
	if ( is_wp_error( $terms ) ) {
		return $exclude;
	}
	foreach ( $terms as $t ) {
		if ( isset( $thin[ (int) $t->term_id ] ) ) {
			continue;
		}
		$link = get_term_link( $t );
		if ( ! is_wp_error( $link ) && ! isset( other_sitemap_urls()[ untrailingslashit( (string) $link ) ] ) ) {
			return $exclude; // at least one needs this sitemap
		}
	}
	return true;
}
