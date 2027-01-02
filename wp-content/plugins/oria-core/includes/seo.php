<?php
/**
 * SEO landing-page plumbing.
 *
 * Two families of indexable pages on top of the directory:
 *
 *   /perth/{specialty}/            "Acupuncture in Perth"
 *   /practice/{practice}/{area}/   "Breathwork in Fremantle & South",
 *                                  "Bodywork & Massage in Joondalup"
 *
 * The combo route reuses the practice taxonomy archive with an extra
 * `oria_area` query var; the template locks both facets in the directory
 * engine. Titles and meta descriptions are written here (via Yoast's
 * filters, falling back to core document titles), and combos with no
 * matching listings are marked noindex so thin pages never enter the index.
 */

declare(strict_types=1);

namespace Oria\Core\Seo;

use Oria\Core\SignupFee;
use Oria\Core\Taxonomies;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const QUERY_VAR  = 'oria_area';
const REWRITE_V  = '11'; // 11: /practices/{practice}/{facet}/ facet pages.

function bootstrap(): void {
	add_action( 'init', __NAMESPACE__ . '\add_routes', 10 );
	add_action( 'init', __NAMESPACE__ . '\maybe_flush', 20 );
	add_filter( 'query_vars', __NAMESPACE__ . '\query_vars' );
	add_action( 'template_redirect', __NAMESPACE__ . '\validate_combo' );
	add_action( 'template_redirect', __NAMESPACE__ . '\legacy_events_url' );

	// Yoast when present, core titles as the fallback.
	add_filter( 'wpseo_breadcrumb_links', __NAMESPACE__ . '\listing_breadcrumbs' );
	add_filter( 'wpseo_title', __NAMESPACE__ . '\seo_title' );
	/*
	 * One separator site-wide. The titles built here end " | Oria Haven";
	 * the ones Yoast builds from its templates (pages, the journal, Best Of,
	 * What's On) used its own "-" setting, so the site shipped both, and the
	 * setting lives in the database where a code change cannot see it.
	 */
	add_filter(
		'wpseo_replacements',
		static function ( $replacements ) {
			if ( is_array( $replacements ) && isset( $replacements['%%sep%%'] ) ) {
				$replacements['%%sep%%'] = '|';
			}
			return $replacements;
		}
	);
	/*
	 * A last word on length, after every module has had its say: Google
	 * shows about 155-160 characters of a description, so anything longer
	 * is cut at a word near 157 and closed with an ellipsis, where the
	 * search result would otherwise cut it mid-word. The Best Of hub (208),
	 * a Best Of guide (172) and an area page (170) were running long.
	 */
	add_filter(
		'wpseo_metadesc',
		static function ( $desc ) {
			$desc = (string) $desc;
			if ( mb_strlen( $desc ) <= 160 ) {
				return $desc;
			}
			$cut   = mb_substr( $desc, 0, 157 );
			$space = mb_strrpos( $cut, ' ' );
			if ( false !== $space && $space > 100 ) {
				$cut = mb_substr( $cut, 0, $space );
			}
			return rtrim( $cut, " ,;:—-" ) . '…';
		},
		99
	);
	/*
	 * The front page's share title said "Home | Oria Haven" -- Yoast takes
	 * og:title from the page's own name. A link shared to Facebook or
	 * LinkedIn should carry the same words as the search result.
	 */
	add_filter(
		'wpseo_opengraph_title',
		static function ( $title ) {
			if ( is_front_page() && function_exists( 'YoastSEO' ) ) {
				$seo = (string) YoastSEO()->meta->for_current_page()->title;
				return '' !== $seo ? $seo : $title;
			}
			return $title;
		}
	);
	add_filter( 'wpseo_metadesc', __NAMESPACE__ . '\seo_description' );
	add_action( 'template_redirect', __NAMESPACE__ . '\retire_city_combo', 6 );
	add_filter( 'wpseo_canonical', __NAMESPACE__ . '\seo_canonical' );
	/*
	 * og:url answers from the same source as the canonical.
	 *
	 * Seven modules here override wpseo_canonical to point a custom route
	 * at its real address. None of them overrode og:url, so Open Graph
	 * kept answering from the main query -- on a facet page that meant
	 * advertising the old /practice/{category}/ URL, which is now a 301
	 * and was never that page. Same question, same answer.
	 */
	add_filter( 'wpseo_opengraph_url', __NAMESPACE__ . '\seo_canonical' );
	/*
	 * og:title and og:description, the same gap as og:url above.
	 *
	 * Sixteen modules override wpseo_title / wpseo_metadesc for their own
	 * routes; none touched Open Graph, so a share of
	 * /explore/margaret-river/spa/saunas/ read "Spa & Recovery in Perth" --
	 * the category's Yoast default -- under a page titled for Margaret
	 * River. These run last and follow whatever those filters decided, but
	 * only where one of them changed something: a page nobody overrides
	 * keeps Yoast's own (and any hand-typed social) text.
	 */
	add_filter( 'wpseo_opengraph_title', __NAMESPACE__ . '\og_title', 99, 2 );
	add_filter( 'wpseo_opengraph_desc', __NAMESPACE__ . '\og_description', 99, 2 );
	add_filter( 'wpseo_robots', __NAMESPACE__ . '\seo_robots' );
	/*
	 * Decode HTML entities out of the schema graph, last.
	 *
	 * JSON has no entities. WordPress's wptexturize turns a plain
	 * apostrophe into &#8217; on the_title, and Yoast builds the schema from
	 * the filtered title, so a headline arrives as "A beginner&#8217;s guide"
	 * -- correct in HTML, meaningless in JSON-LD, where nothing will ever
	 * decode it. The same happened to every practice name through &amp;.
	 *
	 * Priority 50 so it runs after the modules that build nodes of their own;
	 * it is a final pass over the whole graph rather than a fix at each site
	 * that writes a string, which is the mistake that produced this class of
	 * bug in the first place.
	 */
	// The page node's name follows the title our filters chose, as og:title does.
	add_filter( 'wpseo_schema_graph', __NAMESPACE__ . '\schema_page_name', 45, 2 );
	add_filter( 'wpseo_schema_graph', __NAMESPACE__ . '\schema_decode_entities', 50 );
	// After the decoder, so this has the last word on every @id.
	add_filter( 'wpseo_schema_graph', __NAMESPACE__ . '\schema_own_ids', 60 );
	// Priority 1: verification tags belong near the top of the head, and
	// some crawlers only read the first few kilobytes of it.
	add_action( 'wp_head', __NAMESPACE__ . '\verification', 1 );
	add_filter( 'wp_robots', __NAMESPACE__ . '\wp_robots_filtered' );
	add_filter( 'document_title_parts', __NAMESPACE__ . '\core_title' );
	// Listing preview images live in Share, which has to reach Yoast a step
	// earlier than a filter to set one at all.
	// Last, so it sees Yoast's block: where Yoast already advertises its
	// sitemap this does nothing, and a second line never gets added.
	add_filter( 'robots_txt', __NAMESPACE__ . '\robots_txt', 9999, 2 );

	// Tag and author archives out of the index, and archive title templates
	// that match what seo_title() actually ships. Both stated in Yoast's own
	// options so its sitemap builder and its snippet preview read the same
	// answer the front end gives. A runtime wpseo_robots filter would
	// noindex the page while the sitemap carried on advertising it.
	add_filter( 'option_wpseo_titles', __NAMESPACE__ . '\yoast_title_defaults' );
}

/**
 * Keep Yoast's stored settings in step with what this file already does.
 *
 * Two jobs. Journal tags and the author archive duplicate stronger pages —
 * the practice and specialty landings do a tag's job with real content, and
 * a one-author site's author page is the About page with a worse URL — so
 * both leave the index.
 *
 * The rest is about the admin telling the truth. seo_title() rewrites
 * taxonomy titles on the front end through the wpseo_title filter, but
 * Yoast's snippet preview in the term editor renders its stored template
 * instead and never sees that filter — so an editor looking at Allied
 * Health saw "Allied Health Archives - OriaHaven" while Google was being
 * served "Allied Health in Perth | OriaHaven". Storing templates that
 * mirror archive_heading() makes the preview match the page, and leaves a
 * sane fallback if the filter ever stops running.
 *
 * @param mixed $value
 * @return mixed
 */
function yoast_title_defaults( $value ) {
	if ( ! is_array( $value ) ) {
		return $value;
	}
	$value['noindex-tax-post_tag'] = true;
	$value['noindex-author-wpseo'] = true;

	// Mirrors archive_heading(): areas read "Wellness practices in X",
	// everything else "X in Perth".
	$titles = array(
		'title-tax-' . Taxonomies\PRACTICE  => '%%term_title%% in Perth %%sep%% %%sitename%%',
		'title-tax-' . Taxonomies\SPECIALTY => '%%term_title%% in Perth %%sep%% %%sitename%%',
		'title-tax-' . Taxonomies\AREA      => 'Wellness practices in %%term_title%% %%sep%% %%sitename%%',
	);
	foreach ( $titles as $key => $template ) {
		// Only fill the default. A title typed into Yoast's own settings is
		// a deliberate choice and has to keep winning.
		if ( ! isset( $value[ $key ] ) || '' === trim( (string) $value[ $key ] )
			|| false !== strpos( (string) $value[ $key ], 'Archives' ) ) {
			$value[ $key ] = $template;
		}
	}
	return $value;
}

/**
 * Point crawlers at the sitemap that actually lists the directory.
 *
 * Core advertises /wp-sitemap.xml in robots.txt. Yoast builds a richer
 * index at /sitemap_index.xml — the one carrying the practice, area and
 * specialty archives — but core's line was the one being served, so
 * robots.txt was naming the weaker of two live sitemaps.
 *
 * Only rewrites when Yoast's sitemaps are switched on; if they are not,
 * core's line is the best available and is left alone. Note this filter
 * cannot run at all if a physical robots.txt file exists in the web root
 * — WordPress serves that file directly and never builds the dynamic one.
 */
function robots_txt( $output, $public ) {
	if ( ! $public ) {
		return $output; // A site set to discourage indexing stays that way.
	}
	$sitemap = yoast_sitemap_url();
	if ( '' === $sitemap ) {
		return $output;
	}

	$lines = preg_split( '/\R/', (string) $output ) ?: array();
	$kept  = array();
	foreach ( $lines as $line ) {
		if ( preg_match( '#^\s*Sitemap:\s*\S*wp-sitemap\.xml\s*$#i', $line ) ) {
			continue;
		}
		$kept[] = $line;
	}
	$output = implode( "\n", $kept );

	if ( false === stripos( $output, $sitemap ) ) {
		$output = rtrim( $output ) . "\n\nSitemap: " . $sitemap . "\n";
	}
	return $output;
}

/** Yoast's sitemap index, or '' when Yoast isn't building sitemaps. */
function yoast_sitemap_url(): string {
	if ( ! class_exists( 'WPSEO_Options' ) || ! method_exists( 'WPSEO_Options', 'get' ) ) {
		return '';
	}
	return \WPSEO_Options::get( 'enable_xml_sitemap', false )
		? home_url( '/sitemap_index.xml' )
		: '';
}

function add_routes(): void {
	// /practice/{practice}/{area}/ — area may be a region or a suburb term.
	add_rewrite_rule(
		'^practice/([^/]+)/([^/]+)/?$',
		'index.php?practice=$matches[1]&' . QUERY_VAR . '=$matches[2]',
		'top'
	);
}

/** Bare /events/ was the archive before it moved to /whats-on-perth/. */
function legacy_events_url(): void {
	/*
	 * Any 404 under /events/ goes to the What's On page, not just the bare
	 * archive URL. The ingest expiry sweep hard-deletes past events, so every
	 * event URL eventually 404s; that steady drip is the one recurring 4xx
	 * class in every site audit, and a stale link from a Facebook post or a
	 * newsletter deserves the current listings, not a dead end.
	 */
	$path = trailingslashit( (string) wp_parse_url( (string) ( $_SERVER['REQUEST_URI'] ?? '' ), PHP_URL_PATH ) );
	if ( is_404() && str_starts_with( $path, '/events/' ) ) {
		wp_safe_redirect( get_post_type_archive_link( 'event' ) ?: home_url( '/whats-on-perth/' ), 301 );
		exit;
	}
}

/** Rules changed? Flush once, not on every load. */
function maybe_flush(): void {
	if ( get_option( 'oria_seo_rewrite_v' ) !== REWRITE_V ) {
		flush_rewrite_rules();
		update_option( 'oria_seo_rewrite_v', REWRITE_V );
	}
}

function query_vars( array $vars ): array {
	$vars[] = QUERY_VAR;
	return $vars;
}

/* ------------------------------------------------------------ combo state */

/** The area term for the current combo page, or null. */
function combo_area(): ?\WP_Term {
	if ( ! is_tax( Taxonomies\PRACTICE ) ) {
		return null;
	}
	$slug = (string) get_query_var( QUERY_VAR );
	if ( '' === $slug ) {
		return null;
	}
	$term = get_term_by( 'slug', $slug, Taxonomies\AREA );
	return $term instanceof \WP_Term ? $term : null;
}

/** How many published listings match the current combo. */
function combo_count(): int {
	static $count = null;
	if ( null !== $count ) {
		return $count;
	}
	$practice = get_queried_object();
	$area     = combo_area();
	if ( ! $practice instanceof \WP_Term || ! $area instanceof \WP_Term ) {
		return $count = 0;
	}
	$q = new \WP_Query(
		array(
			'post_type'      => 'listing',
			'post_status'    => 'publish',
			'fields'         => 'ids',
			'posts_per_page' => 1,
			'tax_query'      => array(
				array( 'taxonomy' => Taxonomies\PRACTICE, 'field' => 'term_id', 'terms' => $practice->term_id ),
				array( 'taxonomy' => Taxonomies\AREA, 'field' => 'term_id', 'terms' => $area->term_id ),
			),
		)
	);
	return $count = (int) $q->found_posts;
}

/** An unknown area slug on a combo URL 301s to the plain practice page. */
function validate_combo(): void {
	if ( ! is_tax( Taxonomies\PRACTICE ) || '' === (string) get_query_var( QUERY_VAR ) ) {
		return;
	}
	if ( null === combo_area() ) {
		$practice = get_queried_object();
		$link     = $practice instanceof \WP_Term ? get_term_link( $practice ) : home_url( '/' );
		wp_safe_redirect( is_string( $link ) ? $link : home_url( '/' ), 301 );
		exit;
	}
}

/* ------------------------------------------------------------------ names */

function decoded( \WP_Term $term ): string {
	return wp_specialchars_decode( $term->name, ENT_QUOTES );
}

/* ----------------------------------------------------------------- titles */

/**
 * Has an editor written their own Yoast title/description for this term?
 *
 * Yoast keeps per-term SEO settings in one option rather than term meta.
 * Anything hand-written there outranks what we generate — the same rule
 * the listing title below already follows.
 */
function term_override( \WP_Term $term, string $key ): string {
	$meta = get_option( 'wpseo_taxonomy_meta', array() );
	return trim( (string) ( $meta[ $term->taxonomy ][ $term->term_id ][ $key ] ?? '' ) );
}

/** The queried term when this is a plain practice or area archive, else null. */
function plain_term(): ?\WP_Term {
	if ( combo_area() ) {
		return null; // The combo branch owns this page.
	}
	if ( ! is_tax( Taxonomies\PRACTICE ) && ! is_tax( Taxonomies\AREA ) ) {
		return null;
	}
	$term = get_queried_object();
	return $term instanceof \WP_Term ? $term : null;
}

/**
 * Titles and descriptions for individual pages that need better ones than
 * WordPress generates, keyed by slug.
 *
 * These are defaults, not overrides — see page_default(). Anything typed
 * into Yoast for the page wins, so this fills gaps on production without
 * taking the dashboard away from whoever wants to tune the wording later.
 *
 * The title here is the search-result title only. It does not touch the
 * headline on the page, which is why an 88-character article heading can
 * keep its full sense while the SERP gets 56 characters that fit.
 *
 * @return array<string, array{title?: string, desc?: string}>
 */
function page_defaults(): array {
	return apply_filters(
		'oria_page_seo_defaults',
		array(
			/*
			 * The front page. Its typed Yoast title was the full 175-character
			 * tagline, and a SERP cuts that at about 60 -- so the half naming
			 * the site never showed at all. Still a DEFAULT, per the note above:
			 * clear the Yoast title and description on the Home page and these
			 * take over, versioned in code rather than typed once into a box.
			 */
			'home'                 => array(
				'title' => 'Perth wellness directory — massage, yoga, saunas | ' . get_bloginfo( 'name' ),
				'desc'  => 'Perth\'s independent wellness directory: massage, pilates, saunas, breathwork and day spas. Real prices, real timetables, checked by a person.',
			),
			'acupuncture-in-perth' => array(
				'title' => 'Acupuncture in Perth: Costs & What to Expect | ' . get_bloginfo( 'name' ),
				'desc'  => 'Thinking about acupuncture in Perth? Registration, typical costs, what a first session involves, and verified Perth clinics — no booking fees.',
			),
			/*
			 * The map. Its Yoast title was "Wellness Map - Oria Haven", which
			 * names the furniture rather than the thing: nobody searches for a
			 * wellness map, they search for what they want and where. The page
			 * had zero impressions in 28 days and Google had never crawled it.
			 */
			'wellness-map'         => array(
				'title' => 'Wellness Near You in Perth: Browse the Map | ' . get_bloginfo( 'name' ),
				'desc'  => 'Massage, yoga, saunas, breathwork and quiet rooms across Perth on one map. Pick what you are after — relax, recover, wind down — and see what is near you.',
			),
			'ask'                  => array(
				'title' => 'Describe What You Want, Find It in Perth | ' . get_bloginfo( 'name' ),
				'desc'  => 'Say what kind of session you are after in your own words — how quiet, how much effort, what to spend — and see real Perth places that match.',
			),
			'list-your-practice'   => array(
				'title' => 'List Your Wellness Practice in Perth | ' . get_bloginfo( 'name' ),
				'desc'  => SignupFee\on() ? sprintf( "Run a wellness practice in Perth? Add it to Oria Haven's hand-checked directory for a one-off %s: no subscription, no booking fees, real client enquiries.", SignupFee\price() ) : "Run a wellness practice in Perth? List it free on Oria Haven's hand-checked directory — no pay-to-win rankings, no booking fees, real client enquiries.",
			),
			// The two legal pages have no hand-written excerpt, so the generic
			// fallback below would serve WordPress's auto-truncated one.
			'terms'                => array(
				'desc' => 'How Oria Haven works for the people searching it and the practices listed on it: what we check, what we do not, and what to expect. Plain English.',
			),
			'privacy-policy'       => array(
				'desc' => 'What Oria Haven collects, why, and who else sees it — written to be read. Run from Western Australia; email hello@oriahaven.com.au if anything is unclear.',
			),
			// Guides whose standfirst runs past the 158-character ceiling; these
			// say the same thing in the space a snippet actually gets.
			'sauna-ice-bath-or-float' => array(
				'desc' => 'Sauna, ice bath and float are three very different hours sold as one category. What each asks of you, what they cost across Perth, and which to book first.',
			),
			'perth-hills-wellness-destination' => array(
				'desc' => 'Retreats in jarrah forest, reformer studios with cold plunges, and practitioners who left the city. Nineteen Hills and Swan Valley practices, and a day plan.',
			),
		)
	);
}

/**
 * Real editorial copy for the modality pages worth writing for.
 *
 * A specialty page is otherwise the directory engine with one facet locked
 * — accurate, and thin. The terms where that matters are the ones with
 * volume behind them, so those get written properly. Everything else keeps
 * the generated version, which is honest about being a list.
 *
 * Kept in code rather than in term descriptions so it deploys with a pull
 * instead of being retyped in the admin of every environment. A term
 * description typed in WordPress still wins — see specialty_intro().
 *
 * Same rule as everywhere: what a session involves, what it costs, where.
 * Never what it does to a body.
 *
 * @return array<string, list<string>>
 */
function specialty_intros(): array {
	/*
	 * Most of the copy lives in data/specialty-intros.json, the same
	 * arrangement as category-intros.json: prose runs to a few hundred
	 * words a page and would bury this file. The file's entries win over
	 * the inline one below for the same slug; the inline entry stays as
	 * the fallback that proves the shape if the file is ever unreadable.
	 */
	static $from_file = null;
	if ( null === $from_file ) {
		$from_file = array();
		$path      = ORIA_CORE_DIR . 'data/specialty-intros.json';
		if ( is_readable( $path ) ) {
			$json = json_decode( (string) file_get_contents( $path ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			if ( is_array( $json ) ) {
				foreach ( (array) ( $json['intros'] ?? array() ) as $slug => $paras ) {
					$paras = array_values( array_filter( array_map( 'strval', (array) $paras ), 'strlen' ) );
					if ( $paras ) {
						$from_file[ (string) $slug ] = $paras;
					}
				}
			}
		}
	}

	return apply_filters(
		'oria_specialty_intros',
		$from_file + array(
			'red-light-therapy' => array(
				'Red light therapy is one of the quicker things on a Perth recovery menu: you sit or lie in front of a panel of red and near-infrared LEDs, usually with the skin you want exposed uncovered, for somewhere between ten and twenty minutes. The panels are bright enough that most studios hand you goggles. There is no heat to speak of and nothing is touching you, which makes it the least demanding session in any recovery room.',
				'In Perth it is almost never sold on its own. It turns up as an add-on at recovery studios alongside sauna, ice baths and compression — a few minutes in front of the panel while you are already there for something else — and that is usually the cheapest way to try it. A handful of clinics run it as a standalone booking.',
				'Expect roughly $50 to $70 for a standalone session, less as an add-on, and most studios sell packs that bring the per-session price down if you decide it is something you want regularly. Sessions are short enough to fit either side of work.',
			),
		)
	);
}

/**
 * The intro for the specialty page being viewed.
 *
 * A description typed against the term in WordPress always wins; this only
 * fills the gap where nobody has written one.
 *
 * @return list<string>
 */
function specialty_intro( \WP_Term $term ): array {
	$own     = trim( wp_specialchars_decode( (string) $term->description, ENT_QUOTES ) );
	$written = specialty_intros()[ $term->slug ] ?? array();

	/*
	 * Most term descriptions here are one-line stubs left over from the
	 * import — "Red light therapy sessions around Perth." is the whole of
	 * the one on our highest-volume page. A stub is a placeholder, not
	 * editorial copy, so written copy beats it. Anything long enough to be
	 * somebody's actual writing wins, as it should.
	 */
	if ( $written && mb_strlen( $own ) < 120 ) {
		return $written;
	}
	return '' !== $own ? array( $own ) : $written;
}

/**
 * The default for the page being viewed, or '' — empty whenever the page
 * has its own Yoast value, so a hand-written one is never overwritten.
 */
function page_default( string $key ): string {
	if ( ! is_singular( array( 'post', 'page' ) ) ) {
		return '';
	}
	$post = get_post();
	if ( ! $post instanceof \WP_Post ) {
		return '';
	}
	$defaults = page_defaults();
	if ( ! isset( $defaults[ $post->post_name ][ $key ] ) ) {
		return '';
	}
	$written = 'title' === $key ? '_yoast_wpseo_title' : '_yoast_wpseo_metadesc';
	if ( '' !== trim( (string) get_post_meta( $post->ID, $written, true ) ) ) {
		return '';
	}
	return (string) $defaults[ $post->post_name ][ $key ];
}

/**
 * A listing's breadcrumb trail, following the shape of the site.
 *
 * Yoast built Home > Listings > {name} -- three levels for an eight-level
 * directory, saying nothing about where the place is or what it does.
 * Since the move to /explore/{city}/{category}/ it also disagreed with the
 * URL bar, which is the version a crawler trusts least.
 *
 * Now: Home > Perth > {Category} > {name}, taken from the listing's own
 * primary category and the city it sits in, so the trail, the canonical
 * URL and the ItemList on the category page all describe one hierarchy.
 *
 * Only the middle is rebuilt. Yoast's first and last crumbs are kept as it
 * made them, because the last one carries the current-page marker and
 * reproducing that by hand is how a trail ends up with two "current"
 * entries.
 *
 * @param array<int, array<string, mixed>> $crumbs
 * @return array<int, array<string, mixed>>
 */
function listing_breadcrumbs( $crumbs ) {
	if ( ! is_array( $crumbs ) || count( $crumbs ) < 2 ) {
		return $crumbs;
	}
	if ( ! is_singular( 'listing' ) ) {
		return $crumbs;
	}
	if ( ! function_exists( '\Oria\Core\Primary\of' ) || ! function_exists( '\Oria\Core\PracticesIndex\category_url' ) ) {
		return $crumbs;
	}

	$slug = \Oria\Core\Primary\of( get_queried_object_id() );
	$term = '' !== $slug ? get_term_by( 'slug', $slug, Taxonomies\PRACTICE ) : null;
	if ( ! $term instanceof \WP_Term ) {
		return $crumbs;
	}

	$middle = array();

	/*
	 * The city hub, when there is one to point at. Cities\current() follows
	 * the city being viewed, so a Margaret River listing does not get a
	 * Perth crumb.
	 */
	if ( function_exists( '\Oria\Core\Explore\base_url' ) && function_exists( '\Oria\Core\Cities\current' ) ) {
		$city = \Oria\Core\Cities\current();
		$url  = (string) \Oria\Core\Explore\base_url( $city );
		$name = function_exists( '\Oria\Core\Cities\name' ) ? (string) \Oria\Core\Cities\name( $city ) : '';
		if ( '' !== $url && '' !== $name ) {
			$middle[] = array(
				'url'  => $url,
				'text' => $name,
			);
		}
	}

	$middle[] = array(
		'url'  => \Oria\Core\PracticesIndex\category_url( $term ),
		'text' => wp_specialchars_decode( $term->name, ENT_QUOTES ),
	);

	return array_merge(
		array( $crumbs[0] ),
		$middle,
		array( $crumbs[ count( $crumbs ) - 1 ] )
	);
}

/**
 * A practice category's guide title or description (facet-guides.json
 * "cat:{slug}"), {count} filled with the category's listings, or ''. Only on
 * the whole Perth category: another city's page or a suburb combo keeps the
 * generated line, since the guide is written about Perth.
 */
function category_guide_text( \WP_Term $term, string $key ): string {
	if ( Taxonomies\PRACTICE !== $term->taxonomy || null !== combo_area()
		|| ! function_exists( '\Oria\Core\FacetGuides\category_field' ) ) {
		return '';
	}
	$text = \Oria\Core\FacetGuides\category_field( $term, $key );
	if ( '' === $text || ! city_keeps( $text ) ) {
		return '';
	}
	if ( str_contains( $text, '{count}' ) ) {
		$ids = function_exists( '\Oria\Core\Intents\listings_in' ) ? \Oria\Core\Intents\listings_in( $term ) : array();
		if ( function_exists( '\Oria\Core\Cities\filter_ids' ) && function_exists( '\Oria\Core\Cities\current' ) ) {
			$ids = \Oria\Core\Cities\filter_ids( $ids, \Oria\Core\Cities\current() );
		}
		$text = str_replace( '{count}', (string) count( $ids ), $text );
	}
	return $text;
}

function seo_title( $title ) {
	$own = page_default( 'title' );
	if ( '' !== $own ) {
		return $own;
	}

	$area = combo_area();
	if ( $area ) {
		$practice = get_queried_object();
		return sprintf( '%s in %s | %s', decoded( $practice ), decoded( $area ), get_bloginfo( 'name' ) );
	}
	if ( is_tax( Taxonomies\SPECIALTY ) ) {
		return sprintf( '%s in %s | %s', decoded( get_queried_object() ), city_name(), get_bloginfo( 'name' ) );
	}

	/*
	 * Category and area archives. Without this they fall through to Yoast's
	 * default and ship as "Yoga & movement Archives" — the word "Archives"
	 * sitting in the title of the most commercially useful pages on the
	 * site, and no mention of Perth in any of them.
	 */
	$term = plain_term();
	if ( $term && '' === term_override( $term, 'wpseo_title' ) ) {
		// A category with its own guide may name what people search for.
		$own = category_guide_text( $term, 'title' );
		if ( '' !== $own ) {
			return $own;
		}
		return sprintf( '%s | %s', archive_heading( $term ), get_bloginfo( 'name' ) );
	}
	// The event archive title now lives in Yoast's own settings, so it stays
	// editable in the admin rather than being overridden from here.
	/*
	 * Events are named by whoever runs them, and those names are the search
	 * term — "Sound Healing & Guided Meditation with Tibetan & Crystal Singing
	 * Bowls" is 69 characters before we append anything. Cutting the name would
	 * cost us the words people type, so drop our own suffix instead and let the
	 * name have the whole title. Short event names keep the brand.
	 */
	if ( is_singular( 'event' ) && '' === (string) get_post_meta( get_the_ID(), '_yoast_wpseo_title', true ) ) {
		$name = decoded_title( (int) get_the_ID() );
		if ( mb_strlen( (string) $title ) > 70 && '' !== $name && mb_strlen( $name ) < mb_strlen( (string) $title ) ) {
			return $name;
		}
	}
	if ( is_singular( 'listing' ) && '' === (string) get_post_meta( get_the_ID(), '_yoast_wpseo_title', true ) ) {
		$context = listing_context( get_the_ID() );
		if ( '' !== $context ) {
			/*
			 * Search results truncate a title at roughly 65 characters,
			 * and a long business name plus its context blows past that
			 * with the suffix attached — cutting off the suburb, the one
			 * part a local searcher scans for. So the brand is the first
			 * thing to go: the name and "{Practice} in {Suburb}" are the
			 * search payload, the suffix is not. The same trade the event
			 * branch above makes for long event names.
			 */
			/*
			 * Four candidates, richest first; the first that fits is the one
			 * that ships. A SERP shows about sixty characters, and 151 of the
			 * 366 listings were longer than that — so the suburb, the part a
			 * local searcher scans for, was the part being cut off. The order
			 * gives up the least valuable thing each time: the brand suffix,
			 * then the category (least distinctive, and on the page anyway),
			 * leaving name and suburb, which are the search payload.
			 */
			$name   = decoded_title( get_the_ID() );
			$suburb = listing_suburb( (int) get_the_ID() );
			$base   = sprintf( '%s — %s', $name, $context );
			$brand  = get_bloginfo( 'name' );

			/*
			 * A name that already carries its own suburb.
			 *
			 * "Brazilian Butterfly Fremantle" in Fremantle, "Margaret
			 * River Midwives" in Margaret River: twenty-six listings were
			 * shipping titles like "Counselling Margaret River — Margaret
			 * River", which spends twelve characters saying the suburb
			 * twice and reads as though nobody looked. Those characters buy
			 * the brand instead — and the suburb is still in the title,
			 * because it is still in the name.
			 */
			$repeats = '' !== $suburb && str_contains( strtolower( $name ), strtolower( $suburb ) );

			/*
			 * Richest first; the first that fits ships. The order gives up
			 * the least valuable thing each time, and the suburb outranks
			 * the brand — except where the name carries the suburb already,
			 * where dropping the category costs nothing a searcher scans
			 * for and keeps us recognisable in the results.
			 */
			if ( $repeats ) {
				/*
				 * Drop the suburb rather than merely deprioritising it: the
				 * full form often fits inside the cap, so a ladder that
				 * simply ranked the de-duplicated version lower still
				 * shipped "Gnarabup Yoga Studio — Yoga in Gnarabup".
				 */
				$category = category_name( (int) get_the_ID() );
				$tries    = array();
				if ( '' !== $category ) {
					$tries[] = sprintf( '%s — %s | %s', $name, $category, $brand );
				}
				$tries[] = sprintf( '%s | %s', $name, $brand );
				if ( '' !== $category ) {
					$tries[] = sprintf( '%s — %s', $name, $category );
				}
			} else {
				$tries = array( sprintf( '%s | %s', $base, $brand ), $base );
				if ( '' !== $suburb ) {
					$tries[] = sprintf( '%s — %s', $name, $suburb );
				}
			}

			/*
			 * The rating goes first when there is one worth showing. Listing
			 * pages rank mostly for the business's own name -- "perth
			 * ayurveda reviews", "ember bath house reviews" -- at positions
			 * 5-10 behind the business's own site, and took almost no clicks
			 * (GSC, Oct 2026): the searcher wants the reviews, and a title
			 * that says "Massage & Bodywork in Subiaco" doesn't offer them.
			 */
			$stars = rating_phrase( (int) get_the_ID() );
			if ( '' !== $stars ) {
				$rated = array();
				/*
				 * "Nutrition Nation, Dietitian in Claremont: 5.0★ (28 reviews)".
				 * A name that doesn't say what the business is ranked only for
				 * the name: the page drew "dietician claremont" impressions at
				 * position 60 with no "dietitian" anywhere in its title.
				 */
				$noun = title_noun( (int) get_the_ID(), $name );
				if ( '' !== $noun && '' !== $suburb && ! $repeats ) {
					$short   = (string) preg_replace( '/ from ([\d,]+) .*$/u', ' ($1 reviews)', $stars );
					$rated[] = sprintf( '%s, %s in %s: %s', $name, $noun, $suburb, $stars );
					$rated[] = sprintf( '%s, %s in %s: %s', $name, $noun, $suburb, $short );
				}
				if ( '' !== $suburb && ! $repeats ) {
					$rated[] = sprintf( '%s, %s: %s', $name, $suburb, $stars );
				}
				$rated[] = sprintf( '%s: %s', $name, $stars );
				// Shorter forms for long names: "4.6★ (39 reviews)", then "4.6★".
				$rated[] = sprintf( '%s: %s', $name, (string) preg_replace( '/ from ([\d,]+) .*$/u', ' ($1 reviews)', $stars ) );
				$rated[] = sprintf( '%s: %s', $name, strtok( $stars, ' ' ) );
				$tries   = array_merge( $rated, $tries );
			}
			$tries[] = $name;

			foreach ( $tries as $try ) {
				if ( mb_strlen( $try ) <= TITLE_MAX ) {
					return $try;
				}
			}
			// Every candidate is long, which means the business name alone is:
			// nothing to trim but the name itself, and that we do not do.
			return $name;
		}
	}
	return $title;
}

/**
 * The phrase a category or area archive should lead with — and the same
 * phrase its <h1> already uses, so the title tag and the page agree.
 *
 * A practice is "{Practice} in Perth". An area is "Wellness practices in
 * {Area}", because the page is every modality in one suburb rather than
 * one modality across the metro.
 */
function archive_heading( \WP_Term $term ): string {
	return Taxonomies\AREA === $term->taxonomy
		? sprintf( 'Wellness practices in %s', decoded( $term ) )
		: sprintf( '%s in %s', decoded( $term ), city_name() );
}

/** "Bodywork & Massage in Fremantle" for a listing, or ''. */
function listing_context( int $id ): string {
	// Alphabetical order used to decide this, which put "Sound & float in
	// East Fremantle" in the meta description of a yoga centre. No
	// function_exists guard: categories.php ships in this same plugin.
	$practice = activity_term( $id ) ?? \Oria\Core\Categories\primary_for( $id );
	$suburb   = listing_suburb( $id );
	if ( ! $practice instanceof \WP_Term ) {
		return '' !== $suburb ? $suburb : '';
	}
	$name = wp_specialchars_decode( $practice->name );
	return '' !== $suburb ? sprintf( '%s in %s', $name, $suburb ) : $name;
}

/** The listing's primary category, plain, or '' — the title ladder's middle rung. */
function category_name( int $id ): string {
	$practice = activity_term( $id ) ?? \Oria\Core\Categories\primary_for( $id );
	return $practice instanceof \WP_Term ? wp_specialchars_decode( $practice->name ) : '';
}

/**
 * "4.8★ from 158 Google reviews" for a listing's search title, or ''.
 *
 * Only from 4.0 and five reviews up. The title is the business's shopfront
 * in someone else's search results; a 2.2 in it would do the business harm
 * for a handful of reviews, and the full rating is on the page either way.
 * Google ratings say so -- they are Google's, not ours.
 */
function rating_phrase( int $id ): string {
	if ( ! function_exists( '\Oria\Theme\effective_rating' ) ) {
		return '';
	}
	$r = \Oria\Theme\effective_rating( $id );
	if ( (float) $r['rating'] < 4.0 || (int) $r['count'] < 5 ) {
		return '';
	}
	return sprintf(
		'%s★ from %s %s',
		number_format( (float) $r['rating'], 1 ),
		number_format( (int) $r['count'] ),
		'google' === $r['source'] ? 'Google reviews' : 'reviews'
	);
}

/** Just the suburb for a listing, for titles too long to carry the category. */
/* What a search result shows before it truncates. */
const TITLE_MAX = 61;

/**
 * Practitioner services, the noun a searcher types for each, and the stem
 * that means a business name already says it. In priority order.
 */
const TITLE_NOUNS = array(
	'dietetics'            => array( 'Dietitian', 'dieti|dietet|dietic' ),
	'naturopathy'          => array( 'Naturopath', 'naturopath' ),
	'physiotherapy'        => array( 'Physio', 'physio' ),
	'chiropractic'         => array( 'Chiropractor', 'chiro' ),
	'osteopathy'           => array( 'Osteopath', 'osteo' ),
	'acupuncture'          => array( 'Acupuncturist', 'acupunct' ),
	'podiatry'             => array( 'Podiatrist', 'podiat|foot|feet' ),
	'myotherapy'           => array( 'Myotherapist', 'myother' ),
	'speech-pathology'     => array( 'Speech Pathologist', 'speech' ),
	'occupational-therapy' => array( 'Occupational Therapist', 'occupational|\bot\b' ),
	'exercise-physiology'  => array( 'Exercise Physiologist', 'physiolog' ),
	'hypnotherapy'         => array( 'Hypnotherapist', 'hypno' ),
	'kinesiology'          => array( 'Kinesiologist', 'kinesiolog' ),
	'counselling'          => array( 'Counsellor', 'counsel|psycholog|therap' ),
	'doula-support'        => array( 'Doula', 'doula' ),
	'lactation-consulting' => array( 'Lactation Consultant', 'lactation' ),
);

/**
 * What a listing is, in one searchable noun ("Dietitian"), or ''.
 *
 * Only when it is safe to say: the listing carries the service, its primary
 * category is one the service belongs to (services.json), the name doesn't
 * already say it, and it isn't a multidisciplinary clinic -- three or more
 * of these services means any one noun would mislabel it.
 */
function title_noun( int $id, string $name ): string {
	static $cats = null;
	if ( null === $cats ) {
		$cats = array();
		$raw  = is_readable( ORIA_CORE_DIR . 'data/services.json' ) ? json_decode( (string) file_get_contents( ORIA_CORE_DIR . 'data/services.json' ), true ) : array();
		foreach ( (array) ( isset( $raw['services'] ) ? $raw['services'] : $raw ) as $s ) {
			if ( is_array( $s ) && ! empty( $s['slug'] ) ) {
				$cats[ (string) $s['slug'] ] = (array) ( $s['categories'] ?? array() );
			}
		}
	}
	$primary = \Oria\Core\Categories\primary_for( $id );
	if ( ! $primary instanceof \WP_Term ) {
		return '';
	}
	$have = (array) wp_get_post_terms( $id, 'service', array( 'fields' => 'slugs' ) );
	$hits = array_values( array_intersect( array_keys( TITLE_NOUNS ), $have ) );
	if ( ! $hits || count( $hits ) >= 3 ) {
		return '';
	}
	// A name that already names any of its practices says what it is ("Aligned & Centred Acupuncture").
	foreach ( $hits as $slug ) {
		if ( preg_match( '/' . TITLE_NOUNS[ $slug ][1] . '/i', $name ) ) {
			return '';
		}
	}
	foreach ( $hits as $slug ) {
		if ( in_array( $primary->slug, $cats[ $slug ] ?? array(), true ) ) {
			return TITLE_NOUNS[ $slug ][0];
		}
	}
	return '';
}

/**
 * The activity category of a venue from the sources importer (padel, archery,
 * swimming lessons), or null for every other listing. primary_for() answers
 * with the parent, so an archery club's title read "Fitness & Movement in
 * Wembley" -- words nobody looking for archery types.
 */
function activity_term( int $id ): ?\WP_Term {
	$slug = \Oria\Core\Primary\of( $id );
	$term = in_array( $slug, activity_slugs(), true ) ? get_term_by( 'slug', $slug, Taxonomies\PRACTICE ) : null;
	return $term instanceof \WP_Term ? $term : null;
}

/** The importer's venue categories, by slug. @return list<string> */
function activity_slugs(): array {
	static $places = null;
	if ( null === $places ) {
		$places = array();
		$file   = json_decode( (string) file_get_contents( ORIA_CORE_DIR . 'data/source-categories.json' ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		foreach ( (array) ( $file['categories'] ?? array() ) as $row ) {
			if ( 'place' === ( $row['kind'] ?? '' ) && 'practice' === ( $row['taxonomy'] ?? '' ) ) {
				$places[] = (string) $row['slug'];
			}
		}
	}
	return $places;
}

/**
 * The launched venue categories filed under a parent (Fitness > archery),
 * so the parent's page links to them. @return list<\WP_Term>
 */
function activity_children( \WP_Term $parent ): array {
	$kids = get_terms( array( 'taxonomy' => Taxonomies\PRACTICE, 'parent' => $parent->term_id, 'hide_empty' => true ) );
	return is_array( $kids ) ? array_values(
		array_filter(
			$kids,
			static fn( $t ) => in_array( $t->slug, activity_slugs(), true ) && ! ( function_exists( '\Oria\Core\Sources\is_pending' ) && \Oria\Core\Sources\is_pending( $t ) )
		)
	) : array();
}

/**
 * The suburb in an activity venue's own address, for suburbs that have no
 * area term yet: "390 Wentworth Parade, Success WA 6164" is in Success, where
 * the area terms only know Fremantle & South.
 */
function address_suburb( int $id ): string {
	if ( ! activity_term( $id ) ) {
		return '';
	}
	$address = (string) get_post_meta( $id, 'address', true );
	return preg_match( "/(?:^|,)\\s*([A-Z][A-Za-z'\u{2019} -]+?)\\s+WA\\b[\\s\\d]*$/u", $address, $m ) ? trim( $m[1] ) : '';
}

function listing_suburb( int $id ): string {
	$own = address_suburb( $id );
	if ( '' !== $own ) {
		return $own;
	}
	foreach ( wp_get_post_terms( $id, 'area' ) as $term ) {
		if ( $term->parent ) {
			return wp_specialchars_decode( $term->name );
		}
	}
	return '';
}

function decoded_title( int $id ): string {
	return wp_specialchars_decode( (string) get_post_field( 'post_title', $id, 'raw' ) );
}

/** A first-160-characters description for entities without a hand-written one. */
function entity_description( int $id ): string {
	if ( 'event' === get_post_type( $id ) ) {
		$text = (string) get_field( 'event_description', $id );
	} else {
		// Listings keep their blurb in the excerpt; content is the long form.
		$text = (string) get_post_field( 'post_content', $id, 'raw' )
			?: (string) get_post_field( 'post_excerpt', $id, 'raw' );
	}
	$text = trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( $text ) ) ?? '' );
	if ( '' === $text ) {
		return 'listing' === get_post_type( $id ) ? listing_fallback_description( $id ) : '';
	}
	$text = wp_specialchars_decode( $text, ENT_QUOTES );
	// Lead with the rating, for the same "…reviews" searches the title serves.
	if ( 'listing' === get_post_type( $id ) ) {
		$stars = rating_phrase( $id );
		if ( '' !== $stars ) {
			$text = sprintf( 'Rated %s. %s', str_replace( '★ from', ' from', $stars ), $text );
		}
	}
	return snippet( $text );
}

/**
 * Text cut to a search snippet (≤158 characters) the way a person would cut
 * it. A flat cut at 157 left 424 of 474 listing descriptions ending mid-word
 * ("…with dietary …", "an…"). So: end on a full sentence when one finishes
 * past 90 characters -- no ellipsis needed -- else on the last whole word.
 */
function snippet( string $text, int $max = 158 ): string {
	if ( mb_strlen( $text ) <= $max ) {
		return $text;
	}
	$cut = mb_substr( $text, 0, $max );
	if ( preg_match_all( '/[.?!](?=\s)/u', $cut . ' ', $m, PREG_OFFSET_CAPTURE ) ) {
		$end = end( $m[0] )[1]; // Byte offset of the last sentence end inside the cut.
		if ( mb_strlen( substr( $cut, 0, $end ) ) >= 90 ) {
			return substr( $cut, 0, $end + 1 );
		}
	}
	$cut   = mb_substr( $text, 0, $max - 1 );
	$space = mb_strrpos( $cut, ' ' );
	if ( false !== $space && $space > 100 ) {
		$cut = mb_substr( $cut, 0, $space );
	}
	// Never trail off on a joining word ("…for singles and…").
	$cut = (string) preg_replace( '/(?:[\s,;:—–(-]+(?:and|or|with|for|the|a|an|of|to|in|on|at|by|from|plus|its|their|&))+[\s,;:—–(-]*$/iu', '', rtrim( $cut, " ,;:—–-(" ) );
	return rtrim( $cut, " ,;:—–-(" ) . '…';
}

/**
 * For a listing with no blurb at all: what it is and where, from its own
 * category and suburb, and nothing we have not checked. Better than no
 * description (Google then quotes whatever page text it likes), but the
 * real fix is a blurb on the listing.
 */
function listing_fallback_description( int $id ): string {
	$name     = decoded_title( $id );
	$category = category_name( $id );
	$suburb   = listing_suburb( $id );
	$what     = '' !== $category ? mb_strtolower( $category ) : __( 'wellness', 'oria' );
	return snippet(
		'' !== $suburb
			/* translators: 1: listing name, 2: category, lower case, 3: suburb */
			? sprintf( __( '%1$s — %2$s in %3$s. Address, contact details and what is on offer, in an independent wellness directory with no booking fees.', 'oria' ), $name, $what, $suburb )
			/* translators: 1: listing name, 2: category, lower case */
			: sprintf( __( '%1$s — %2$s. Address, contact details and what is on offer, in an independent wellness directory with no booking fees.', 'oria' ), $name, $what )
	);
}

/**
 * A post or page's hand-written standfirst, cut to a snippet on a word
 * boundary. Only the typed excerpt: WordPress fabricates one from the opening
 * of the body when the field is empty, and that reads like a truncated article
 * rather than a description.
 */
function excerpt_description( int $id ): string {
	$post = get_post( $id );
	if ( ! $post instanceof \WP_Post ) {
		return '';
	}
	$text = trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( $post->post_excerpt ) ) ?? '' );
	if ( '' === $text ) {
		return '';
	}
	if ( mb_strlen( $text ) <= 158 ) {
		return wp_specialchars_decode( $text, ENT_QUOTES );
	}
	$cut   = mb_substr( $text, 0, 157 );
	$space = mb_strrpos( $cut, ' ' );
	if ( false !== $space && $space > 100 ) {
		$cut = mb_substr( $cut, 0, $space );
	}
	return wp_specialchars_decode( rtrim( $cut, " ,;:—-" ) . '…', ENT_QUOTES );
}

function seo_description( $desc ) {
	$own = page_default( 'desc' );
	if ( '' !== $own ) {
		return $own;
	}

	$area = combo_area();
	if ( $area ) {
		$practice = get_queried_object();
		return sprintf(
			'Compare %1$s in %2$s: real timetables, prices and contact details for every practice we\'ve verified. Independent Perth wellness directory.',
			strtolower( decoded( $practice ) ),
			decoded( $area )
		);
	}
	if ( is_tax( Taxonomies\SPECIALTY ) ) {
		$term = get_queried_object();
		$own  = trim( wp_specialchars_decode( (string) $term->description, ENT_QUOTES ) );

		/*
		 * The term description used to serve as both the page intro and the
		 * meta description, which capped it at about 160 characters and so
		 * capped how much these pages could ever say. Red light therapy —
		 * the highest-volume, lowest-difficulty term we have — was carrying
		 * a forty-character intro because of it.
		 *
		 * They are separate jobs now. A short description is still a fine
		 * meta description; a long one is page copy, and the meta falls back
		 * to the generated line rather than shipping a truncated paragraph.
		 */
		$len = mb_strlen( $own );
		if ( $len >= 80 && $len <= 160 && city_keeps( $own ) ) {
			return $own;
		}
		// Under 80 characters is a stub, over 160 is page copy. Either way
		// the generated line is the better meta description.
		return sprintf( 'Find %s across %s — timetables, prices and verified contact details.', strtolower( decoded( $term ) ), city_metro() );
	}
	// Category and area archives, same gap as the title above.
	$term = plain_term();
	// A category guide's description (facet-guides.json "cat:{slug}") is
	// written with the page's search data and outranks an older line typed
	// into Yoast; the yoga term's typed line was hiding its guide.
	$guided = $term ? category_guide_text( $term, 'description' ) : '';
	if ( '' !== $guided && city_keeps( $guided ) ) {
		return $guided;
	}
	// A description typed in Yoast wins -- on its own city. Written about
	// Perth, it is not Margaret River's meta: that falls to the line below.
	$typed = $term ? term_override( $term, 'wpseo_desc' ) : '';
	if ( $term && ( '' === $typed || ! city_keeps( $typed ) ) ) {
		$own = category_guide_text( $term, 'description' );
		if ( '' !== $own ) {
			return $own;
		}
		if ( '' !== trim( (string) $term->description ) && city_keeps( (string) $term->description ) ) {
			return wp_specialchars_decode( $term->description, ENT_QUOTES );
		}
		return Taxonomies\AREA === $term->taxonomy
			? sprintf(
				'Wellness practices in %s: verified studios, clinics and practitioners with real prices, timetables and contact details. No booking fees.',
				decoded( $term )
			)
			: sprintf(
				'Compare %s across %s — verified practices with real prices, timetables and contact details. No booking fees.',
				strtolower( decoded( $term ) ),
				city_metro()
			);
	}

	if ( ( is_singular( 'listing' ) || is_singular( 'event' ) ) && ! $desc ) {
		$auto = entity_description( (int) get_the_ID() );
		if ( '' !== $auto ) {
			return $auto;
		}
	}
	// Yoast leaves the description empty unless one is typed, so a guide with a
	// standfirst and no Yoast value shipped without a description at all.
	if ( is_singular( array( 'post', 'page' ) ) && ! $desc ) {
		$auto = excerpt_description( (int) get_the_ID() );
		if ( '' !== $auto ) {
			return $auto;
		}
	}
	if ( is_post_type_archive( 'event' ) && ! $desc ) {
		return __( 'Every wellness workshop, sitting and session across the Perth metro, updated daily — filter by date, suburb, type and price.', 'oria' );
	}
	if ( is_front_page() && ! $desc ) {
		return __( "Perth's independent wellness directory: meditation, yoga, breathwork, massage and more — verified practices, honest prices, and what's on this weekend.", 'oria' );
	}
	if ( is_post_type_archive( 'listing' ) && ! $desc ) {
		return __( 'Browse every meditation studio, yoga school, breathwork facilitator and wellness practice in Perth — checked by hand, with real timetables and prices.', 'oria' );
	}
	return $desc;
}


/**
 * A combo whose area is the whole city is the category page. Send it there.
 *
 * combo_area() resolves {x} in /practice/{p}/{x}/ against the area taxonomy,
 * and the city term is a legitimate member of it — so /practice/yoga/perth/
 * resolves, renders, and filters nothing out. One page per category, 23 in
 * all, each a duplicate of the category with an identical title.
 *
 * Region and suburb combos are real pages and are left exactly as they are.
 */
function retire_city_combo(): void {
	if ( is_admin() ) {
		return;
	}
	$area = combo_area();
	if ( ! $area instanceof \WP_Term || ! \Oria\Core\Taxonomies\is_city( $area ) ) {
		return;
	}
	$practice = get_queried_object();
	if ( ! $practice instanceof \WP_Term ) {
		return;
	}
	// Only the bare combo address, never a feed or anything else hanging off it.
	$path = (string) wp_parse_url( (string) ( $_SERVER['REQUEST_URI'] ?? '' ), PHP_URL_PATH );
	if ( ! preg_match( '#^/practice/[^/]+/[^/]+/$#', $path ) ) {
		return;
	}
	wp_safe_redirect( \Oria\Core\PracticesIndex\category_url( $practice ), 301 );
	exit;
}

/**
 * Site ownership verification tags.
 *
 * Public by design -- these are meant to be read out of the page source by
 * the service checking the domain, so they are not secrets and belong in git
 * beside the rest of the head. Filterable so a tag can be added or dropped
 * without editing this file.
 *
 * Commission Factory checks the tag is present on the domain, then never
 * looks again; it stays because removing it can silently unverify the
 * account months later.
 *
 * A name may carry a list of contents: the site now has two Commission
 * Factory codes (the original, and 2abf... added 29 Sep 2026), each printed
 * as its own tag.
 *
 * @return array<string, string|list<string>> meta name => content(s)
 */
function verification_tags(): array {
	return (array) apply_filters(
		'oria_verification_tags',
		array(
			'commission-factory-verification' => array( '463061dbe63d4140abaa230e927e24f8', '2abf235307bf48f5ad6c95bc4f3a71b9' ),
			// Bing Webmaster Tools. Worth having beyond Bing's own traffic:
			// Microsoft Copilot cites out of the Bing index, and Bing is the
			// one place a site this new can read its own backlink profile
			// while Search Console still answers "processing data".
			'msvalidate.01'                   => 'C32D19DDC03E8D9031160A28A140428A',
		)
	);
}

function verification(): void {
	foreach ( verification_tags() as $name => $contents ) {
		$name = trim( (string) $name );
		foreach ( (array) $contents as $content ) {
			$content = trim( (string) $content );
			if ( '' === $name || '' === $content ) {
				continue;
			}
			printf(
				'<meta name="%s" content="%s" />' . "
",
				esc_attr( $name ),
				esc_attr( $content )
			);
		}
	}
}

/**
 * The parameters that change which listings a page shows.
 *
 * Named rather than "any query string": utm_source and fbclid arrive on
 * perfectly ordinary shared links and should not cost a page its place in
 * the index. These ten are the directory's own filter state, read by the
 * engine on load.
 *
 * @return string[]
 */
function filter_params(): array {
	// sort, view and rating arrived with the category-page redesign: a
	// shared link keeps the visitor's order and map, and none of it may
	// become an indexable page of its own.
	// date, area and type arrived with the What's On redesign: the events
	// archive keeps its filter state in the URL so a view can be shared,
	// and those combinations must not become pages of their own either.
	return array( 'area', 'aud', 'cat', 'date', 'format', 'pg', 'picks', 'price', 'q', 'rating', 'region', 'sort', 'spec', 'suburb', 'svc', 'type', 'view' );
}

/**
 * Is this a filtered view of a page rather than the page?
 *
 * Only asked on the pages that carry filters -- the directory, and the
 * practice, specialty and area archives. A filter is navigation: it narrows
 * what is already on the canonical page, and the ten parameters combine into
 * more URLs than the directory has listings to put in them.
 *
 * Search Console shows /practices/mind/?region=north and
 * /practices/mind/?suburb=Mahogany%20Creek already indexed, which is two
 * more than should ever have been.
 */
function is_filtered_view(): bool {
	$filterable = is_post_type_archive( 'listing' )
		|| is_post_type_archive( 'event' )
		|| is_tax( array( Taxonomies\PRACTICE, Taxonomies\SPECIALTY, Taxonomies\AREA ) )
		|| ( function_exists( '\Oria\Core\PracticesIndex\is_index' ) && \Oria\Core\PracticesIndex\is_index() );
	if ( ! $filterable ) {
		return false;
	}
	foreach ( filter_params() as $p ) {
		// phpcs:ignore WordPress.Security.NonceVerification
		if ( isset( $_GET[ $p ] ) && '' !== trim( (string) $_GET[ $p ] ) ) {
			return true;
		}
	}
	return false;
}

/** The same address with the filter state taken off it. */
function unfiltered_url(): string {
	$path = (string) wp_parse_url( (string) ( $_SERVER['REQUEST_URI'] ?? '/' ), PHP_URL_PATH ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
	return home_url( '' === $path ? '/' : $path );
}

/**
 * The city this page is about, as a word.
 *
 * Cities\current() resolves from the route's own query var, then from the
 * area term, then falls back to the default -- which is Perth. So every
 * Perth page keeps the exact string it had, and a /margaret-river/ page
 * stops claiming to be somewhere it is not.
 */
function city_name(): string {
	// Every caller writes "... in %s", so this is the "in" phrase.
	return function_exists( '\Oria\Core\Cities\place' )
		? \Oria\Core\Cities\place()
		: 'Perth';
}

/** May text written for Perth stand on this city's page? (Cities\keeps) */
function city_keeps( string $text ): bool {
	return ! function_exists( '\Oria\Core\Cities\keeps' ) || \Oria\Core\Cities\keeps( $text );
}

/** "the Perth metro" / "the Margaret River region", for the same reason. */
function city_metro(): string {
	return function_exists( '\Oria\Core\Cities\metro' )
		? \Oria\Core\Cities\metro()
		: 'the Perth metro';
}

/**
 * What a Yoast field says once our own filters have had their turn, or
 * null when none of them changed it (so the social tag is left alone).
 *
 * @param string $field  'title' or 'meta_description' on the presentation.
 * @param string $filter The matching Yoast filter.
 */
function overridden( string $field, string $filter, $presentation ): ?string {
	static $busy = false;
	if ( $busy || ! is_object( $presentation ) || ! function_exists( 'wpseo_replace_vars' ) ) {
		return null;
	}
	// A social title or description typed by hand in Yoast is the editor's
	// word and wins.
	$own = 'title' === $field ? 'open_graph_title' : 'open_graph_description';
	if ( isset( $presentation->model->{$own} ) && '' !== trim( (string) $presentation->model->{$own} ) ) {
		return null;
	}
	$busy  = true;
	$base  = trim( (string) wpseo_replace_vars( (string) $presentation->{$field}, $presentation->source ) );
	$final = trim( (string) apply_filters( $filter, $base, $presentation ) );
	$busy  = false;
	return ( '' !== $final && $final !== $base ) ? $final : null;
}

/**
 * The WebPage/CollectionPage node's name, where Yoast wrote its own
 * (unfiltered) title and one of our filters has since replaced it.
 */
function schema_page_name( $graph, $context = null ) {
	if ( ! is_array( $graph ) || ! is_object( $context ) || empty( $context->presentation ) ) {
		return $graph;
	}
	$final = overridden( 'title', 'wpseo_title', $context->presentation );
	if ( null === $final ) {
		return $graph;
	}
	$yoast = trim( (string) wpseo_replace_vars( (string) $context->presentation->title, $context->presentation->source ) );
	foreach ( $graph as $i => $node ) {
		$types = (array) ( $node['@type'] ?? array() );
		if ( array_intersect( $types, array( 'WebPage', 'CollectionPage', 'SearchResultsPage' ) ) && $yoast === trim( (string) ( $node['name'] ?? '' ) ) ) {
			$graph[ $i ]['name'] = $final;
		}
	}
	return $graph;
}

function og_title( $title, $presentation = null ) {
	$final = overridden( 'title', 'wpseo_title', $presentation );
	return null === $final ? $title : $final;
}

function og_description( $desc, $presentation = null ) {
	$final = overridden( 'meta_description', 'wpseo_metadesc', $presentation );
	return null === $final ? $desc : $final;
}

function seo_canonical( $canonical ) {
	$area = combo_area();
	if ( $area ) {
		$practice = get_queried_object();
		return home_url( '/practice/' . $practice->slug . '/' . $area->slug . '/' );
	}
	// A filtered view's canonical is the page it is a view of.
	if ( is_filtered_view() ) {
		return unfiltered_url();
	}
	return $canonical;
}

/** Empty combos never enter the index; everything else follows Yoast. */
function seo_robots( $robots ) {
	if ( combo_area() && 0 === combo_count() ) {
		return 'noindex, follow';
	}
	if ( empty_term_archive() ) {
		return 'noindex, follow';
	}
	if ( is_filtered_view() ) {
		return 'noindex, follow';
	}
	return $robots;
}

/**
 * The same rule through WordPress core's own filter.
 *
 * wpseo_robots only fires where Yoast is doing the output. Core's wp_robots
 * runs regardless, so the directive survives Yoast being deactivated, failing
 * on a missing table, or simply not running on a given template. 'follow' is
 * left alone: the listings linked from a filtered view are the point of it.
 */
function wp_robots_filtered( array $r ): array {
	/*
	 * All three rules, not just the filtered view.
	 *
	 * The note above promises this survives Yoast "failing on a missing
	 * table" -- and it mirrored only one of the three things seo_robots()
	 * guards, so an empty archive lost its noindex entirely in exactly the
	 * situation this was written for. It is not hypothetical: the local
	 * install has no wp_yoast_indexable table and emits no robots tag at
	 * all.
	 */
	if ( is_filtered_view() || empty_term_archive() || ( combo_area() && 0 === combo_count() ) ) {
		$r['noindex'] = true;
		unset( $r['nofollow'] );
	}
	return $r;
}

/**
 * A term archive with nothing in it — practice, specialty, area, or a plain
 * post category or tag.
 *
 * Combos have been guarded since they were built, but the terms themselves
 * were not: a term added ahead of the content that will fill it is a live,
 * indexable page with nothing on it, and it stays that way until somebody
 * remembers to import.
 *
 * THE POST CATEGORY WAS THE HOLE.
 *
 * is_tax() answers only for CUSTOM taxonomies; WordPress's built-in category
 * and post_tag need is_category() and is_tag(). So this guard covered the
 * three taxonomies it named and quietly let every empty post category
 * through -- which is how /category/wellness-journey/ came to be crawled,
 * indexed and listed in the category sitemap while rendering nothing but
 * "Nothing here yet."
 *
 * `count` rather than the main query, because the directory renders its
 * results from a JSON payload and the loop here says nothing useful.
 */
function empty_term_archive(): bool {
	$is_custom = is_tax( array( Taxonomies\PRACTICE, Taxonomies\SPECIALTY, Taxonomies\AREA ) );
	if ( ! $is_custom && ! is_category() && ! is_tag() ) {
		return false;
	}
	$term = get_queried_object();
	if ( ! $term instanceof \WP_Term ) {
		return false;
	}
	// A parent region counts its children's listings, so only a term with
	// no descendants either is genuinely empty.
	if ( 0 < (int) $term->count ) {
		return false;
	}
	$kids = get_terms(
		array(
			'taxonomy'   => $term->taxonomy,
			'parent'     => $term->term_id,
			'hide_empty' => true,
			'fields'     => 'ids',
		)
	);
	return ! ( is_array( $kids ) && $kids );
}

/** Core <title> fallback for the same pages when Yoast is inactive. */
function core_title( array $parts ): array {
	$own = page_default( 'title' );
	if ( '' !== $own ) {
		// Core appends the site name itself, so hand back just the page part.
		$parts['title'] = trim( (string) preg_replace( '/\s*\|\s*' . preg_quote( get_bloginfo( 'name' ), '/' ) . '$/', '', $own ) );
		return $parts;
	}

	$area = combo_area();
	if ( $area ) {
		$parts['title'] = sprintf( '%s in %s', decoded( get_queried_object() ), decoded( $area ) );
	} elseif ( is_tax( Taxonomies\SPECIALTY ) ) {
		$parts['title'] = sprintf( '%s in %s', decoded( get_queried_object() ), city_name() );
	} elseif ( plain_term() ) {
		$parts['title'] = archive_heading( plain_term() );
	} elseif ( is_post_type_archive( 'event' ) ) {
		$parts['title'] = __( "What's on in Perth — wellness workshops & events", 'oria' );
	} elseif ( is_singular( 'listing' ) ) {
		$context = listing_context( (int) get_the_ID() );
		if ( '' !== $context ) {
			$parts['title'] = sprintf( '%s — %s', decoded_title( (int) get_the_ID() ), $context );
		}
	}
	return $parts;
}


/**
 * Walk the schema graph and decode HTML entities in every string.
 *
 * Only ever decodes. A string with no entity in it is returned untouched, so
 * this cannot corrupt a name that legitimately contains an ampersand.
 *
 * @param mixed $graph The Yoast schema graph.
 * @return mixed
 */
function schema_decode_entities( $graph ) {
	if ( ! is_array( $graph ) ) {
		return $graph;
	}
	array_walk_recursive(
		$graph,
		static function ( &$value ): void {
			if ( ! is_string( $value ) || false === strpos( $value, '&' ) ) {
				return;
			}
			// "&amp;amp;" exists in the wild; decode until it settles.
			for ( $i = 0; $i < 5; $i++ ) {
				$next = html_entity_decode( $value, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
				if ( $next === $value ) {
					break;
				}
				$value = $next;
			}
		}
	);
	return $graph;
}


/**
 * Make every schema @id on a page derive from that page's own canonical.
 *
 * WHY THIS EXISTS, AND WHY IT IS GENERIC.
 *
 * Six modules in this plugin override `wpseo_canonical` -- compare, explore,
 * finder, intent-pages, practices-index, websites -- and until now only two
 * touched `wpseo_schema_graph`. So a page could announce one address in its
 * canonical tag and a different one in its structured data, which is what
 * happened: /explore/perth/ carried a BreadcrumbList identified as
 * `/explore/#breadcrumb`, and /explore/margaret-river/spa/ identified its
 * breadcrumbs as `/explore/perth/spa/#breadcrumb` -- the same @id the real
 * Perth page uses. Two pages claiming one entity is not a cosmetic
 * difference: Google resolves nodes BY @id, so it merges them.
 *
 * Fixing each module separately is what produced the problem in the first
 * place -- a correction applied to the output someone was looking at and not
 * to its siblings. One filter, at the end, keyed off the canonical the page
 * actually settled on, cannot drift out of step with them.
 *
 * The canonical comes from Yoast's own meta surface rather than a captured
 * filter value, so this does not depend on `wpseo_canonical` having run
 * first (it does, but relying on hook order for correctness is how these
 * things rot).
 *
 * Site-level nodes -- #website, #organization -- are rooted at the home page
 * and are deliberately untouched: they are shared entities, and renaming
 * them per page would be the collision bug in reverse.
 */
function schema_own_ids( $graph ) {
	if ( ! is_array( $graph ) || ! function_exists( 'YoastSEO' ) ) {
		return $graph;
	}

	try {
		$canonical = (string) YoastSEO()->meta->for_current_page()->canonical;
	} catch ( \Throwable $e ) {
		return $graph;   // no canonical to trust, so nothing to correct against
	}
	if ( '' === $canonical ) {
		return $graph;
	}

	/*
	 * The page node names the address every other node on the page hangs
	 * off. Yoast types it as one of the WebPage family; anything else --
	 * Article, ItemList, the organisation -- keeps its own identity.
	 */
	$page_types = array( 'WebPage', 'CollectionPage', 'ItemPage', 'AboutPage',
		'ContactPage', 'FAQPage', 'ProfilePage', 'SearchResultsPage', 'CheckoutPage' );

	$rename = array();

	foreach ( $graph as $node ) {
		if ( ! is_array( $node ) || empty( $node['@id'] ) || ! is_string( $node['@id'] ) ) {
			continue;
		}
		$types = (array) ( $node['@type'] ?? '' );
		$id    = $node['@id'];

		if ( array_intersect( $types, $page_types ) && $id !== $canonical ) {
			$rename[ $id ] = $canonical;
		}
		/*
		 * Named explicitly rather than left to the prefix pass below. The
		 * Margaret River page's breadcrumb id did not share a prefix with
		 * anything on its own page -- it was simply Perth's -- so a
		 * prefix-only rule would have walked straight past it.
		 */
		if ( in_array( 'BreadcrumbList', $types, true ) && $id !== $canonical . '#breadcrumb' ) {
			$rename[ $id ] = $canonical . '#breadcrumb';
		}
	}

	// Page-id fragments, from whichever id the page node used to carry.
	$old_page = '';
	foreach ( $rename as $was => $now ) {
		if ( $now === $canonical ) {
			$old_page = $was;
		}
	}
	if ( '' !== $old_page ) {
		foreach ( $graph as $node ) {
			if ( ! is_array( $node ) || empty( $node['@id'] ) || ! is_string( $node['@id'] ) ) {
				continue;
			}
			$id = $node['@id'];
			if ( ! isset( $rename[ $id ] ) && 0 === strpos( $id, $old_page . '#' ) ) {
				$rename[ $id ] = $canonical . substr( $id, strlen( $old_page ) );
			}
		}
	}

	if ( ! $rename ) {
		return $graph;
	}

	/*
	 * Applied to every @id in the graph, not just the nodes -- a bare
	 * {"@id": "..."} is a REFERENCE, and renaming a node while leaving the
	 * pointers behind is worse than the wrong address it replaced. That
	 * exact mistake is what made Google report breadcrumbs with no
	 * itemListElement on every facet page.
	 */
	array_walk_recursive(
		$graph,
		static function ( &$value, $key ) use ( $rename ): void {
			if ( '@id' === $key && is_string( $value ) && isset( $rename[ $value ] ) ) {
				$value = $rename[ $value ];
			}
		}
	);

	// The page node advertises its address twice; url has to agree with @id.
	foreach ( $graph as &$node ) {
		if ( is_array( $node ) && array_intersect( (array) ( $node['@type'] ?? '' ), $page_types )
			&& isset( $node['url'] ) ) {
			$node['url'] = $canonical;
		}
	}
	unset( $node );

	return $graph;
}
