<?php
/**
 * Oria theme bootstrap.
 *
 * The design system was built dependency-free (no build step), so this file
 * only has three jobs: theme supports, enqueueing the existing CSS/JS in the
 * right order, and a few small helpers the templates share.
 */

declare(strict_types=1);

namespace Oria\Theme;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const VERSION = '0.1.0';

// Global-namespace shims (an ACF fallback) live in their own file — defining
// them here would put them in Oria\Theme and shadow the real ACF functions.
require_once __DIR__ . '/includes/compat.php';
require_once __DIR__ . '/includes/directory-data.php';
DirectoryData\bootstrap();

/* -------------------------------------------------------------------------
 * Supports
 * ---------------------------------------------------------------------- */
add_action(
	'after_setup_theme',
	static function (): void {
		add_theme_support( 'title-tag' );
		add_theme_support( 'post-thumbnails' );
		add_theme_support( 'html5', array( 'search-form', 'gallery', 'caption', 'style', 'script' ) );
		add_theme_support( 'responsive-embeds' );

		register_nav_menus(
			array(
				'primary' => __( 'Primary navigation', 'oria' ),
			)
		);

		// Card ratios the prototype uses.
		add_image_size( 'oria-card', 720, 540, true );      // 4:3 listing/journal cards
		add_image_size( 'oria-portrait', 660, 880, true );  // 3:4 featured cards
		add_image_size( 'oria-wide', 1920, 1080, true );    // hero / CTA slabs
	}
);

/* -------------------------------------------------------------------------
 * Assets — same four stylesheets, same order as the prototype
 * ---------------------------------------------------------------------- */
add_action(
	'wp_enqueue_scripts',
	static function (): void {
		$dir = get_template_directory();
		$uri = get_template_directory_uri();

		/*
		 * Fonts are self-hosted (assets/fonts, declared in fonts.css).
		 * They used to come from fonts.googleapis.com, which meant a
		 * render-blocking stylesheet on one third-party origin and the
		 * font files on a second — two lots of DNS and TLS before any
		 * text could paint, which is expensive on a phone. No preconnect
		 * hints are needed now: the fonts share our own connection.
		 */
		wp_enqueue_style( 'oria-fonts', "{$uri}/assets/css/fonts.css", array(), (string) filemtime( "{$dir}/assets/css/fonts.css" ) );

		foreach ( array( 'tokens', 'base', 'components', 'pages', 'forms' ) as $sheet ) {
			wp_enqueue_style(
				"oria-{$sheet}",
				"{$uri}/assets/css/{$sheet}.css",
				'tokens' === $sheet ? array( 'oria-fonts' ) : array( "oria-tokens" ),
				(string) filemtime( "{$dir}/assets/css/{$sheet}.css" )
			);
		}

		/*
		 * One tint rule per category, generated from the same file the
		 * categories themselves come from. Inline rather than a checked-in
		 * stylesheet so adding a category cannot leave its chip unstyled.
		 */
		if ( function_exists( '\Oria\Core\Categories\tint_css' ) ) {
			wp_add_inline_style( 'oria-components', \Oria\Core\Categories\tint_css() );
		}

		/*
		 * Leaflet, self-hosted, only where the category map renders: the
		 * v2 category/facet template is the sole consumer, and 160KB of
		 * map library has no business on every other page. app.js checks
		 * for window.L before drawing, so the dependency stays one-way.
		 */
		/*
		 * Category pages load it on demand instead: since the UX redesign
		 * their map sits behind a List | Map switch that most visitors never
		 * press, so app.js fetches the library the first time the map is
		 * opened (window.ORIA_LEAFLET, below). 162KB off every category
		 * page view that does not want a map.
		 */
		$oria_lazy_map = (bool) get_query_var( 'oria_practice_v2' ) || is_post_type_archive( 'event' );

		if ( ( ! $oria_lazy_map && get_query_var( 'oria_practice_v2' ) )
			|| ( function_exists( '\Oria\Core\PracticesIndex\mode' ) && '' !== \Oria\Core\PracticesIndex\mode() && is_post_type_archive( 'listing' ) && ! is_search() )
			|| is_tax( 'specialty' )
			|| is_page( 'wellness-map' )
			|| is_page( 'ask' ) ) {
			wp_enqueue_style( 'oria-leaflet', "{$uri}/assets/vendor/leaflet/leaflet.css", array(), '1.9.4' );
			wp_enqueue_script( 'oria-leaflet', "{$uri}/assets/vendor/leaflet/leaflet.js", array(), '1.9.4', array( 'in_footer' => true ) );
		}

		// The mood-map prototype drives its own map, so it ships its own
		// script rather than growing app.js for a page that may not survive.
		if ( is_page( 'wellness-map' ) ) {
			wp_enqueue_script(
				'oria-wellness-map',
				"{$uri}/assets/js/wellness-map.js",
				array( 'oria-leaflet' ),
				filemtime( get_theme_file_path( 'assets/js/wellness-map.js' ) ),
				array( 'in_footer' => true )
			);
		}

		/*
		 * Work in Wellness: its sheet and script on the work pages, the My
		 * Oria work views, and listing pages (for "Work here") -- nowhere
		 * else (brief section 93).
		 */
		$oria_work_views = array( 'work', 'work-edit', 'recruit', 'recruit-post', 'recruit-applicants', 'recruit-talent' );
		if ( ( function_exists( '\Oria\Core\Work\is_work_page' ) && \Oria\Core\Work\is_work_page() )
			|| is_singular( 'listing' ) || is_tax( 'area' )
			|| ( function_exists( '\Oria\Core\MyOria\is_page' ) && \Oria\Core\MyOria\is_page() && in_array( \Oria\Core\MyOria\view(), $oria_work_views, true ) ) ) {
			wp_enqueue_style( 'oria-work', "{$uri}/assets/css/work.css", array( 'oria-pages' ), (string) filemtime( get_theme_file_path( 'assets/css/work.css' ) ) );
			if ( ! is_singular( 'listing' ) && ! is_tax( 'area' ) ) {
				wp_enqueue_script( 'oria-work', "{$uri}/assets/js/work.js", array(), (string) filemtime( get_theme_file_path( 'assets/js/work.js' ) ), array( 'in_footer' => true, 'strategy' => 'defer' ) );
			}
		}

		/*
		 * Day Designer: only where the planner renders (spa category pages and
		 * the spa Best Of guides), plus the stylesheet for the homepage teaser.
		 */
		$oria_dd = function_exists( '\Oria\Core\DayDesigner\active' ) && \Oria\Core\DayDesigner\active();
		$oria_dd_teaser = is_front_page() && function_exists( '\Oria\Core\DayDesigner\config' ) && \Oria\Core\DayDesigner\config()['enabled'] && \Oria\Core\DayDesigner\config()['teaser'];
		if ( $oria_dd || $oria_dd_teaser ) {
			wp_enqueue_style( 'oria-day-designer', "{$uri}/assets/css/day-designer.css", array( 'oria-pages' ), (string) filemtime( get_theme_file_path( 'assets/css/day-designer.css' ) ) );
		}
		if ( $oria_dd ) {
			wp_enqueue_script( 'oria-day-designer', "{$uri}/assets/js/day-designer.js", array(), (string) filemtime( get_theme_file_path( 'assets/js/day-designer.js' ) ), array( 'in_footer' => true, 'strategy' => 'defer' ) );
		}

		/*
		 * My Oria: the app shell's stylesheet, on My Oria routes only. It
		 * is namespaced under the body class, so nothing here can reach
		 * the public site even if it were loaded there by mistake.
		 */
		if ( function_exists( '\Oria\Core\MyOria\is_page' ) && \Oria\Core\MyOria\is_page() ) {
			wp_enqueue_style(
				'oria-my-oria',
				"{$uri}/assets/css/my-oria.css",
				array( 'oria-pages' ),
				(string) filemtime( get_theme_file_path( 'assets/css/my-oria.css' ) )
			);

			/*
			 * The listing editor's repeater rows and unsaved-change state.
			 * The form works without it -- Save is a submit button and the
			 * rows already on file render from the server -- so it goes in
			 * the footer, and only on the two routes that draw one.
			 */
			if ( in_array( \Oria\Core\MyOria\view(), array( 'listing', 'listing-edit' ), true ) ) {
				/*
				 * The team photo picker borrows WordPress's own media modal
				 * rather than building an uploader: the owner already has
				 * upload_files, and Ownership\own_media_only scopes the
				 * library to their own uploads. Loaded only on the editor,
				 * because it is not a small script.
				 */
				if ( 'listing-edit' === \Oria\Core\MyOria\view() && current_user_can( 'upload_files' ) ) {
					wp_enqueue_media();
				}

				wp_enqueue_script(
					'oria-my-listing',
					"{$uri}/assets/js/my-listing.js",
					array(),
					(string) filemtime( get_theme_file_path( 'assets/js/my-listing.js' ) ),
					array( 'in_footer' => true )
				);
			}
		}

		/*
		 * Submit an event: its own stylesheet and its own enhancements,
		 * loaded only on that route. The form works without the script --
		 * everything in it is built on a control the server already
		 * understands -- so it goes in the footer and blocks nothing.
		 */
		if ( function_exists( '\Oria\Core\EventSubmit\is_page' ) && \Oria\Core\EventSubmit\is_page() ) {
			wp_enqueue_style(
				'oria-submit-event',
				"{$uri}/assets/css/submit-event.css",
				array(),
				(string) filemtime( get_theme_file_path( 'assets/css/submit-event.css' ) )
			);
			wp_enqueue_script(
				'oria-submit-event',
				"{$uri}/assets/js/submit-event.js",
				array(),
				(string) filemtime( get_theme_file_path( 'assets/js/submit-event.js' ) ),
				array( 'in_footer' => true )
			);
		}

		/*
		 * A Micro Reset. The page reads and works without either of these --
		 * they add the progress, the timers and the sticky bar -- so both
		 * load in the footer and block nothing on a phone in a park.
		 */
		if ( is_singular( 'journey' ) ) {
			wp_enqueue_style(
				'oria-reset',
				"{$uri}/assets/css/reset.css",
				array(),
				(string) filemtime( get_theme_file_path( 'assets/css/reset.css' ) )
			);
			wp_enqueue_script(
				'oria-reset',
				"{$uri}/assets/js/reset.js",
				array(),
				(string) filemtime( get_theme_file_path( 'assets/js/reset.js' ) ),
				array( 'in_footer' => true )
			);
		}

		// The week planner needs no map, so it does not pull Leaflet in.
		if ( is_page( 'plan-my-week' ) ) {
			wp_enqueue_script(
				'oria-plan-week',
				"{$uri}/assets/js/plan-week.js",
				array(),
				filemtime( get_theme_file_path( 'assets/js/plan-week.js' ) ),
				array( 'in_footer' => true )
			);
		}

		if ( is_page( 'ask' ) ) {
			wp_enqueue_script(
				'oria-ask',
				"{$uri}/assets/js/ask-oria.js",
				array( 'oria-leaflet' ),
				filemtime( get_theme_file_path( 'assets/js/ask-oria.js' ) ),
				array( 'in_footer' => true )
			);
			/* Without this the REST call is anonymous even for a logged-in
			   admin: WordPress only honours the auth cookie on a REST route
			   when the request also carries a wp_rest nonce. The daily cap's
			   admin exemption depends on it. */
			wp_localize_script(
				'oria-ask',
				'ORIA_ASK',
				array( 'nonce' => wp_create_nonce( 'wp_rest' ) )
			);
		}

		wp_enqueue_script(
			'oria-app',
			"{$uri}/assets/js/app.js",
			array(),
			(string) filemtime( "{$dir}/assets/js/app.js" ),
			array( 'in_footer' => true )
		);

		// After oria-app is registered: an inline script needs its handle to exist.
		if ( $oria_lazy_map ) {
			wp_add_inline_script(
				'oria-app',
				'window.ORIA_LEAFLET = ' . wp_json_encode(
					array(
						'css' => "{$uri}/assets/vendor/leaflet/leaflet.css?ver=1.9.4",
						'js'  => "{$uri}/assets/vendor/leaflet/leaflet.js?ver=1.9.4",
					)
				) . ';',
				'before'
			);
		}

		wp_add_inline_script(
			'oria-app',
			'window.ORIA_TRACK = ' . wp_json_encode( array( 'url' => rest_url( 'oria/v1/track' ) ) ) . ';',
			'before'
		);

		// Listing profiles describe themselves to the analytics layer, so a
		// lead event in GA4 arrives already labelled with the category,
		// suburb and plan it came from. Without this a conversion is just a
		// count; with it we can tell a practitioner what their tier earns.
		if ( is_singular( 'listing' ) ) {
			wp_add_inline_script( 'oria-app', 'window.ORIA_PROFILE = ' . wp_json_encode( profile_context() ) . ';', 'before' );
		}

		// Only the directory engine reads window.ORIA_DATA — it needs every
		// field to filter, sort and render cards client-side. Pages used to
		// be included here for the map and the search hero, but both are
		// satisfied by the slim index, and shipping the full set to the home
		// page meant 255KB of inline JSON for the main thread to parse
		// before the page settled.
		// The saved page renders full cards -- photo, rating, distance --
		// from this payload alone, so it needs the same set the
		// directory does. It was on the slim index before, which is why
		// its cards had no images to draw.
		$oria_saved_page = function_exists( '\Oria\Core\Saved\is_page' ) && \Oria\Core\Saved\is_page();
		if ( is_post_type_archive( 'listing' ) || is_tax( array( 'practice', 'area', 'specialty' ) ) || $oria_saved_page ) {
			// Its own file, so the browser fetches it once for the whole visit.
			// In the page only if that file could not be written.
			$oria_data_url = DirectoryData\script_url( listing_data() );
			if ( '' !== $oria_data_url ) {
				wp_enqueue_script( 'oria-data', $oria_data_url, array(), null, array( 'in_footer' => true ) ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters -- the name is the version.
				$oria_app = wp_scripts()->query( 'oria-app', 'registered' );
				if ( $oria_app ) {
					$oria_app->deps[] = 'oria-data';
				}
			} else {
				wp_add_inline_script( 'oria-app', 'window.ORIA_DATA = ' . wp_json_encode( listing_data() ) . ';', 'before' );
			}
		} else {
			// Everywhere else — a listing, an event, a journal article — the
			// header search still needs something to search. The full set is
			// ~148KB; this cut of it is ~35KB and holds only what suggestions
			// are drawn from.
			wp_add_inline_script( 'oria-app', 'window.ORIA_SEARCH_DATA = ' . wp_json_encode( search_index() ) . ';', 'before' );
		}
	}
);

/**
 * Preload the two latin font files.
 *
 * A browser only discovers a font after it has parsed the CSS and
 * matched a rule to text on the page, which on a slow connection is
 * late — and both of these are needed above the fold (Manrope for
 * everything, Newsreader for the wordmark). Priority 2 puts the hints
 * after wp_enqueue_scripts has run but well before wp_print_styles.
 */
add_action(
	'wp_head',
	static function (): void {
		$dir = get_template_directory();
		$uri = get_template_directory_uri();
		// Filterable so a child theme that sets different faces can preload
		// what it actually uses instead of paying for these.
		foreach ( (array) apply_filters( 'oria_preload_fonts', array( 'manrope-normal-latin', 'newsreader-italic-latin' ) ) as $font ) {
			$path = "{$dir}/assets/fonts/{$font}.woff2";
			if ( file_exists( $path ) ) {
				/*
				 * Exactly the URL fonts.css asks for -- no ?v= version. A
				 * preload only counts if the stylesheet requests the same URL;
				 * with the query string the browser treated them as two files,
				 * downloaded each font twice and warned that the preload went
				 * unused. (fonts.css is itself versioned, and these files never
				 * change name.)
				 */
				printf(
					'<link rel="preload" href="%s" as="font" type="font/woff2" crossorigin>' . "\n",
					esc_url( "{$uri}/assets/fonts/{$font}.woff2" )
				);
			}
		}
	},
	2
);

/** The "js" class the reveal animations key off. */
add_filter(
	'language_attributes',
	static fn( string $output ): string => $output . ' class="js"'
);

/* -------------------------------------------------------------------------
 * Data bridge: live posts -> the same shape data/listings.js had
 * ---------------------------------------------------------------------- */

/**
 * The dimensions every lead event from a listing profile should carry.
 * Deliberately not the business name — GA4 reports read better grouped by
 * category and plan, and the page path already identifies the listing.
 *
 * @return array<string, mixed>
 */
function profile_context(): array {
	$id        = get_queried_object_id();
	$practices = wp_get_post_terms( $id, 'practice' );
	$areas     = wp_get_post_terms( $id, 'area' );

	$suburb = '';
	foreach ( is_wp_error( $areas ) ? array() : $areas as $term ) {
		if ( $term->parent ) {
			$suburb = tname( $term );
			break;
		}
	}

	return array(
		'id'       => $id,
		'category' => function_exists( '\Oria\Core\Primary\of' ) ? \Oria\Core\Primary\of( (int) $id ) : ( ! is_wp_error( $practices ) && $practices ? $practices[0]->slug : '' ),
		'suburb'   => $suburb,
		'plan'     => display_status( $id ),
	);
}

/**
 * Every published listing in the exact structure the prototype's app.js
 * already filters and renders. One query, cached per request.
 */
/**
 * A post's terms, from the cache rather than the database.
 *
 * wp_get_post_terms() always queries; get_the_terms() reads the object term
 * cache that get_posts() has already primed. Same answer either way, but
 * listing_data() asked five taxonomies about 384 listings and paid 1,920
 * queries for it -- most of a four-second page.
 *
 * @return list<\WP_Term>
 */
/**
 * Load every taxonomy for a set of listings in one go.
 *
 * A get_posts() with fields => ids returns no objects, so nothing primes the
 * object term cache and each later get_the_terms() is its own query. The
 * category pages walk two or three hundred ids looking at areas: that is
 * hundreds of queries for what this does in a handful.
 *
 * @param list<int> $ids
 */
/**
 * wp_get_post_terms() with the cache actually used.
 *
 * Same arguments, so it is a drop-in. get_the_terms() reads the object term
 * cache; wp_get_post_terms() never does. A call that asks for a particular
 * field or ordering still has to go to the database, and says so by passing
 * $args.
 *
 * @return list<\WP_Term>
 */
function oria_terms_of( int $post_id, string $taxonomy, array $args = array() ) {
	if ( $args ) {
		$terms = wp_get_post_terms( $post_id, $taxonomy, $args );

		return is_array( $terms ) ? $terms : array();
	}

	$terms = get_the_terms( $post_id, $taxonomy );

	return is_array( $terms ) ? $terms : array();
}

/**
 * Load the terms AND the meta for a set of listings in two queries.
 *
 * get_posts( 'fields' => 'ids' ) hands back bare integers, so WordPress
 * primes nothing: every later get_the_terms() and every get_field() on those
 * ids is its own round trip. Building the wellness map's 377 rows that way
 * cost 2,998 queries and 3.6 seconds. Primed first, the identical work is
 * 4 queries and 0.39 seconds.
 *
 * It used to prime only the terms, which was half the problem -- price_band,
 * group_size and the Places cache are all post meta.
 *
 * The static guard means a page that primes twice pays once, and callers
 * never have to know who came before them.
 */
function prime_listings( array $ids ): void {
	static $done = array();

	$ids = array_values( array_diff( array_map( 'intval', $ids ), $done ) );
	if ( ! $ids ) {
		return;
	}
	$done = array_merge( $done, $ids );

	update_object_term_cache( $ids, 'listing' );
	update_meta_cache( 'post', $ids );
}

/** @deprecated Use prime_listings(); this primed terms only. */
function prime_listing_terms( array $ids ): void {
	prime_listings( $ids );
}

/**
 * The "what to expect" chips for a listing.
 *
 * Derived, never stored: every chip restates a field the listing already
 * carries, so nothing here can drift from the profile below it and nothing
 * is claimed on the practice's behalf.
 *
 * Deliberately not a fixed set of slots. A listing that knows its price and
 * nothing else shows one chip rather than four, three of them empty.
 *
 * @return list<array{label: string, kind: string}>
 */
/**
 * "You'll probably like this if...", assembled from stored facts.
 *
 * Every clause below is one field. Nothing is inferred about how a place
 * feels, what it is good for, or who it suits beyond what it has actually
 * published -- a directory that has never been to a business does not get
 * to characterise it.
 *
 * Returns '' when there is not enough to say something specific, which is
 * the honest answer far more often than a generic sentence would be.
 */
function likely_line( int $post_id ): string {
	$bits = array();

	// Who else is in the room -- the thing a first-timer actually asks.
	$group = (string) get_field( 'group_size', $post_id );
	$groups = array(
		'one-to-one' => __( 'you would rather have someone to yourself than join a class', 'oria' ),
		'small'      => __( 'you want a small room rather than a full class', 'oria' ),
		'class'      => __( 'you are happy in a class with other people', 'oria' ),
		'solo'       => __( 'you would rather be left alone with the room', 'oria' ),
	);
	if ( isset( $groups[ $group ] ) ) {
		$bits[] = $groups[ $group ];
	}

	// How you get in the door.
	$kind = (string) get_field( 'kind', $post_id );
	if ( 'spot' === $kind ) {
		$bits[] = __( 'you want to turn up without booking anything', 'oria' );
	} elseif ( 'place' === $kind ) {
		$bits[] = __( 'you would rather book a slot than talk to anyone first', 'oria' );
	}

	// How long it takes, once that field is filled.
	$mins = (int) get_field( 'duration_min', $post_id );
	if ( $mins >= 15 ) {
		if ( $mins <= 45 ) {
			$bits[] = __( 'you have under an hour', 'oria' );
		} elseif ( $mins >= 90 ) {
			$bits[] = __( 'you can give it most of a morning', 'oria' );
		}
	}

	// Price, only at the ends where it changes the decision.
	$band = (string) get_field( 'price_band', $post_id );
	if ( 'Free' === $band ) {
		$bits[] = __( 'you would rather not pay for a first try', 'oria' );
	} elseif ( '$$$$' === $band ) {
		$bits[] = __( 'you are treating it as an occasion rather than a habit', 'oria' );
	}

	foreach ( (array) get_the_terms( $post_id, 'audience' ) as $term ) {
		// 'beginners' is the audience term's actual slug; 'beginner-friendly'
		// matched nothing, so this clause had never once fired.
		if ( $term instanceof \WP_Term && 'beginners' === $term->slug ) {
			$bits[] = __( 'you have not done this before', 'oria' );
		}
	}

	if ( 'online' === (string) get_field( 'format', $post_id ) ) {
		$bits[] = __( 'you want to do it from home', 'oria' );
	}

	// One clause is a fragment, not a sentence worth a heading.
	if ( count( $bits ) < 2 ) {
		return '';
	}

	$bits = array_slice( array_values( array_unique( $bits ) ), 0, 3 );
	$last = array_pop( $bits );

	return $bits
		? sprintf(
			/* translators: 1: list of clauses, 2: the final clause. */
			__( '%1$s, and %2$s.', 'oria' ),
			implode( __( ', ', 'oria' ), $bits ),
			$last
		)
		: $last . '.';
}
function expect_chips( int $post_id ): array {
	$out = array();

	// Price first: it is the thing people decide on, and the field most
	// often missing -- 28% carry a number, 78% at least carry a band.
	$from = (float) get_field( 'price_from', $post_id );
	$band = (string) get_field( 'price_band', $post_id );
	if ( $from > 0 ) {
		/* translators: %s: lowest published price. */
		$out[] = array( 'label' => sprintf( __( 'From $%s', 'oria' ), number_format_i18n( $from ) ), 'kind' => 'price' );
	} elseif ( '' !== $band ) {
		$bands = array(
			'Free'   => __( 'Free or by donation', 'oria' ),
			'$'      => __( 'Under $25', 'oria' ),
			'$$'     => __( '$25–$60', 'oria' ),
			'$$$'    => __( '$60–$200', 'oria' ),
			'$$$$'   => __( '$200+', 'oria' ),
		);
		if ( isset( $bands[ $band ] ) ) {
			$out[] = array( 'label' => $bands[ $band ], 'kind' => 'price' );
		}
	}

	// How you book it. Empty on most of the corpus, so it simply does not
	// appear rather than guessing at a default.
	$kinds = array(
		'practice' => __( 'Book a practitioner', 'oria' ),
		'place'    => __( 'Book a room or a slot', 'oria' ),
		'spot'     => __( 'Turn up, nothing to book', 'oria' ),
	);
	$kind = (string) get_field( 'kind', $post_id );
	if ( isset( $kinds[ $kind ] ) ) {
		$out[] = array( 'label' => $kinds[ $kind ], 'kind' => 'book' );
	}

	// Only when it is not the default. "In person" on 327 listings is noise.
	$format = (string) get_field( 'format', $post_id );
	if ( in_array( $format, array( 'both', 'hybrid' ), true ) ) {
		$out[] = array( 'label' => __( 'In person or online', 'oria' ), 'kind' => 'format' );
	} elseif ( 'online' === $format ) {
		$out[] = array( 'label' => __( 'Online only', 'oria' ), 'kind' => 'format' );
	}

	$aud = get_the_terms( $post_id, 'audience' );
	foreach ( is_array( $aud ) ? $aud : array() as $term ) {
		$out[] = array( 'label' => tname( $term ), 'kind' => 'who' );
	}

	$next = trim( (string) get_field( 'next_session', $post_id ) );
	if ( '' !== $next ) {
		/* translators: %s: the next session, as the practice states it. */
		$out[] = array( 'label' => sprintf( __( 'Next: %s', 'oria' ), $next ), 'kind' => 'when' );
	}

	// Where, measured from the listing's own city centre.
	if ( function_exists( '\Oria\Core\Geo\label' ) ) {
		$where = \Oria\Core\Geo\label( $post_id );
		if ( '' !== $where ) {
			$out[] = array( 'label' => $where, 'kind' => 'where' );
		}
	}

	return $out;
}
function oria_terms( int $post_id, string $taxonomy ): array {
	$terms = get_the_terms( $post_id, $taxonomy );

	return is_array( $terms ) ? $terms : array();
}

function listing_data(): array {
	static $cache = null;
	if ( null !== $cache ) {
		return $cache;
	}

	// Kept on disk between page views (includes/directory-data.php).
	$oria_key = DirectoryData\key();
	$cache    = DirectoryData\read( $oria_key );
	if ( null !== $cache ) {
		return $cache;
	}

	$posts = get_posts(
		array(
			'post_type'      => 'listing',
			// No cap: at 500 the directory outgrew it and the last names in the
			// alphabet dropped out of every filterable list without a word.
			'posts_per_page' => -1,
			'post_status'    => 'publish',
			'orderby'        => 'title',
			'order'          => 'ASC',
		)
	);

	$listings = array();
	foreach ( $posts as $post ) {
		$practices = oria_terms( $post->ID, 'practice' );
		$areas     = oria_terms( $post->ID, 'area' );

		$suburb = null;
		$region = null;
		foreach ( $areas as $term ) {
			if ( $term->parent ) {
				$suburb = $term;
				$region = \Oria\Core\Taxonomies\region_for( $term );
			} elseif ( ! $region ) {
				$region = $term;
			}
		}

		/*
		 * Which city this listing belongs to, so the client can honour a
		 * city-scoped page. Resolved from the area term rather than stored,
		 * which keeps it right when a suburb is moved between cities.
		 */
		$oria_city = '';
		if ( function_exists( '\Oria\Core\Cities\for_area' ) ) {
			$oria_cterm = $suburb ?: $region;
			$oria_cinfo = $oria_cterm instanceof \WP_Term ? \Oria\Core\Cities\for_area( $oria_cterm ) : null;
			$oria_city  = (string) ( $oria_cinfo['slug'] ?? '' );
		}

		/*
		 * The primary is stored, not "whichever came first": get_the_terms()
		 * returns categories alphabetically, which filed every yoga studio
		 * that also teaches Pilates under Fitness. See oria-core/includes/
		 * primary.php. $also starts as every category; the primary is taken
		 * back out below, after the ancestors go in.
		 */
		$oria_pslug = function_exists( '\Oria\Core\Primary\of' ) ? \Oria\Core\Primary\of( (int) $post->ID ) : '';
		$primary    = null;
		foreach ( $practices as $oria_pt ) {
			if ( $oria_pt->slug === $oria_pslug ) {
				$primary = $oria_pt;
			}
		}
		$primary = $primary ?: ( $practices[0] ?? null );
		$also    = wp_list_pluck( $practices, 'slug' );

		/*
		 * Ancestors count as membership. Categories gained parents, so a
		 * meditation studio is tagged "meditation" while the sidebar offers
		 * "Mind & Mental Wellbeing" — without this, clicking the new top
		 * level would match nothing and look broken. The server gets this
		 * free from tax_query's include_children; the client index has to
		 * be told.
		 */
		foreach ( $practices as $oria_pterm ) {
			foreach ( (array) get_ancestors( (int) $oria_pterm->term_id, 'practice', 'taxonomy' ) as $oria_anc ) {
				$oria_anc_term = get_term( (int) $oria_anc, 'practice' );
				// Leading backslash: this file is namespaced Oria\Theme, so an
				// unqualified WP_Term resolves to Oria\Theme\WP_Term, which
				// does not exist — instanceof then answers false in silence
				// and every ancestor is dropped without an error anywhere.
				if ( $oria_anc_term instanceof \WP_Term ) {
					$also[] = $oria_anc_term->slug;
				}
			}
		}
		$also = array_values( array_unique( array_diff( $also, array( $primary ? $primary->slug : '' ) ) ) );

		// What the card shows: top-level categories, matching the sidebar.
		$cat_top = function_exists( '\Oria\Core\Categories\top_for' )
			? array_map(
				static fn( array $c ): string => $c['term']->slug,
				\Oria\Core\Categories\top_for( (int) $post->ID, 2 )
			)
			: array();

		$specs = oria_terms( $post->ID, 'specialty' );
		$specs = is_wp_error( $specs ) ? array() : wp_list_pluck( $specs, 'slug' );

		/*
		 * Canonical services and audiences, so the intent rows on a category
		 * page can link to a filtered view that contains exactly the listings
		 * the row counted. Without these the row would have to fall back to a
		 * free-text search, and a fuzzy match returning a different number
		 * from the one printed beside it is worse than no link at all.
		 *
		 * Both taxonomies are private and mint no URLs; this is filter state,
		 * not navigation.
		 */
		$svcs = oria_terms( $post->ID, 'service' );
		$svcs = is_wp_error( $svcs ) ? array() : wp_list_pluck( $svcs, 'slug' );

		$auds = oria_terms( $post->ID, 'audience' );
		$auds = is_wp_error( $auds ) ? array() : wp_list_pluck( $auds, 'slug' );

		$rated = effective_rating( $post->ID );
		$geo   = function_exists( '\Oria\Core\Geo\position' ) ? \Oria\Core\Geo\position( (int) $post->ID ) : null;

		$listings[] = array(
			'id'         => $post->post_name,
			'name'       => ptitle( $post ),
			'url'        => get_permalink( $post ),
			'cat'        => $primary ? $primary->slug : '',
			'catTop'     => $cat_top,
			'also'       => $also,
			'spec'       => $specs,
			'svc'        => $svcs,
			'aud'        => $auds,
			'suburb'     => tname( $suburb ?: $region ),
			'region'     => $region ? $region->slug : '',
			'city'       => $oria_city,
			/*
			 * Coordinates ride along so the browser can work out how far a
			 * listing is from wherever the visitor is standing. The position
			 * itself never leaves the device — there is no endpoint to send it
			 * to, and the arithmetic happens in the page. `km` is precomputed
			 * from the CBD because that one is the same for everybody.
			 */
			'lat'        => $geo ? round( $geo['lat'], 5 ) : null,
			'lng'        => $geo ? round( $geo['lng'], 5 ) : null,
			'geo'        => $geo ? $geo['precision'] : '',
			'km'         => $geo ? round( \Oria\Core\Geo\distance_km( array( $geo['lat'], $geo['lng'] ), \Oria\Core\Geo\CBD ), 1 ) : null,
			'blurb'      => get_the_excerpt( $post ),
			'services'   => array_column( (array) get_field( 'services', $post->ID ), 'name' ),
			'priceFrom'  => (float) get_field( 'price_from', $post->ID ),
			'priceBand'  => (string) get_field( 'price_band', $post->ID ),
			'format'     => (string) ( get_field( 'format', $post->ID ) ?: 'in-person' ),
			'rating'     => $rated['rating'],
			'reviews'    => $rated['count'],
			'rating_src' => $rated['source'],
			'status'     => display_status( $post->ID ),
			'image'      => listing_image( $post->ID ),
			'image_fb'   => listing_scene( $post->ID ),
			'next'       => (string) get_field( 'next_session', $post->ID ),
			'offer'      => null !== active_offer( $post->ID ),
			// The one Best Of badge a card may carry: {label, url} or null.
			'best'       => function_exists( '\Oria\Core\BestOf\card_badge' ) ? \Oria\Core\BestOf\card_badge( $post->ID ) : null,
		);
	}

	$cache = array(
		/*
		 * The discovery-chip map, so cards can derive their want-tags from
		 * the same data the chip row filters by. Derived, never stored:
		 * a card shows a want only because the listing's own specialties
		 * sit in that want's set.
		 */
		'goodfor'    => function_exists( '\Oria\Core\GoodFor\labels' ) ? \Oria\Core\GoodFor\labels() : array(),
		'categories' => array_map(
			static fn( \WP_Term $t ): array => array(
				'id'   => $t->slug,
				'name' => tname( $t ),
				'url'  => get_term_link( $t ),
			),
			get_terms( array( 'taxonomy' => 'practice', 'hide_empty' => false ) ) ?: array()
		),
		/*
		 * The neighbourhood guides, so search can offer a place as a
		 * destination rather than only as a filter. AreaContext keeps
		 * out any suburb too thin to have a page worth landing on, so
		 * nothing here needs checking again in the browser.
		 */
		'areas'      => function_exists( '\Oria\Core\AreaContext\catalogue' )
			? array_map(
				static fn( array $a ): array => array(
					'id'     => $a['slug'],
					'name'   => $a['name'],
					'url'    => $a['url'],
					'places' => $a['places'],
					'events' => $a['events'],
				),
				\Oria\Core\AreaContext\catalogue()
			)
			: array(),
		'regions'    => array_map(
			static function ( \WP_Term $t ): array {
				$children = get_terms( array( 'taxonomy' => 'area', 'parent' => $t->term_id, 'hide_empty' => false ) );
				return array(
					'id'      => $t->slug,
					'name'    => tname( $t ),
					'url'     => get_term_link( $t ),
					'suburbs' => array_map( __NAMESPACE__ . '\tname', is_wp_error( $children ) ? array() : $children ),
				);
			},
			\Oria\Core\Taxonomies\regions()
		),
		// array_values, or one term filtered out upstream leaves a keyed
		// array that wp_json_encode turns into an OBJECT — which is exactly
		// what happened on production: {"0":…} instead of […], every
		// .forEach in app.js threw, and the directory filters died.
		'specialties' => array_values(
			array_map(
				static fn( \WP_Term $t ): array => array(
					'id'   => $t->slug,
					'name' => tname( $t ),
					'url'  => get_term_link( $t ),
				),
				get_terms( array( 'taxonomy' => 'specialty', 'hide_empty' => true ) ) ?: array()
			)
		),
		/*
		 * Labels for the two private taxonomies. The intent rows on a
		 * category page link to ?svc= and ?aud=, and without a name map the
		 * resulting filter chip would read "remedial-massage" — or, worse,
		 * not appear at all, leaving a filtered list with nothing on screen
		 * saying why or any way to undo it.
		 *
		 * Slug and name only. These mint no URLs and never will.
		 */
		'services'   => array_values(
			array_map(
				static fn( \WP_Term $t ): array => array( 'id' => $t->slug, 'name' => tname( $t ) ),
				get_terms( array( 'taxonomy' => 'service', 'hide_empty' => true ) ) ?: array()
			)
		),
		'audiences'  => array_values(
			array_map(
				static fn( \WP_Term $t ): array => array( 'id' => $t->slug, 'name' => tname( $t ) ),
				get_terms( array( 'taxonomy' => 'audience', 'hide_empty' => true ) ) ?: array()
			)
		),
		'listings'   => $listings,
	);
	DirectoryData\save( $oria_key, $cache );

	return $cache;
}

/* -------------------------------------------------------------------------
 * Template helpers
 * ---------------------------------------------------------------------- */

/** The ensō, inline. Small cut for chrome, brush cut for feature spots. */
function mark( string $cut = 'small', int $size = 24 ): string {
	$file = 'small' === $cut ? 'logo-mark-simple.svg' : 'logo-mark.svg';
	$svg  = file_get_contents( get_template_directory() . '/assets/img/' . $file );
	if ( ! $svg ) {
		return '';
	}
	// Strip the XML size so CSS controls it; keep viewBox.
	$svg = (string) preg_replace( '/\s(width|height)="\d+"/', '', $svg, 2 );
	/*
	 * And strip the file's own <title>. The mark is decorative and
	 * carries aria-hidden, so the title names an element screen readers
	 * are told to skip -- while SEO crawlers, which do not respect
	 * aria-hidden, count it as a second page title. The logo appears
	 * three times on the home page, which is three phantom titles.
	 */
	$svg = (string) preg_replace( '#<title>.*?</title>#s', '', $svg );
	return str_replace(
		'<svg ',
		sprintf( '<svg class="brand__mark" width="%d" height="%d" aria-hidden="true" ', $size, $size ),
		$svg
	);
}

/** Claim status for a listing, defaulting the way the importer does. */
function claim_status( int $post_id ): string {
	$status = (string) get_post_meta( $post_id, 'claim_status', true );
	return in_array( $status, array( 'claimed', 'featured' ), true ) ? $status : 'unclaimed';
}

/**
 * What the public sees. An approved owner on the free plan is "claimed" —
 * their claim went through, so the listing shouldn't read as ownerless —
 * while paid surfaces (offers, socials, the verified seal) keep asking
 * claim_status(), which only paid tiers satisfy.
 */
function display_status( int $post_id ): string {
	$status = claim_status( $post_id );
	// The admin showcase flag reads as Featured everywhere the public looks,
	// while the real claim status keeps driving the paid machinery.
	if ( 'featured' !== $status && '1' === (string) get_post_meta( $post_id, 'admin_featured', true ) ) {
		return 'featured';
	}
	if ( 'unclaimed' === $status && (int) get_post_meta( $post_id, 'claimed_by', true ) ) {
		return 'claimed';
	}
	return $status;
}

/**
 * The listing's live special offer, or null.
 *
 * Two kinds. An owner's offer, typed into the claimed listing, shows while
 * the listing is claimed. An ADVERTISED offer is one Oria Haven read on the
 * business's own site: it carries the page it came from and the date it
 * was checked, shows on an unclaimed listing too, and is labelled as the
 * business's own advertisement with a link to it. Both expire themselves.
 *
 * @return array{title: string, text: string, until: string, source: string, checked: string, advertised: bool}|null
 */
function active_offer( int $post_id ): ?array {
	$source = esc_url_raw( (string) get_field( 'offer_source', $post_id ) );
	if ( '' === $source && 'unclaimed' === claim_status( $post_id ) ) {
		return null;
	}
	$title = trim( (string) get_field( 'offer_title', $post_id ) );
	if ( '' === $title ) {
		return null;
	}
	$until = (string) get_field( 'offer_until', $post_id );
	if ( '' !== $until && $until < current_time( 'Y-m-d' ) ) {
		return null;
	}
	return array(
		'title'      => $title,
		'text'       => (string) get_field( 'offer_text', $post_id ),
		'until'      => $until,
		'source'     => $source,
		'checked'    => (string) get_field( 'offer_checked', $post_id ),
		'advertised' => '' !== $source,
		// kind / price / basis / includes / eligibility / terms, when the record states them.
		'extra'      => function_exists( '\Oria\Core\Offers\extra' ) ? \Oria\Core\Offers\extra( $post_id ) : array(),
	);
}

/**
 * A price for screen readers: "$39" + "14-day pass" reads as "39 Australian
 * dollars, 14-day pass"; a non-dollar price ("2 for 1", "10% off") is read as
 * written. Display strings only -- nothing here computes a price.
 */
function offer_price_words( string $price, string $basis = '' ): string {
	$words = $price;
	if ( preg_match( '/^\$\s*([0-9][0-9,]*(?:\.[0-9]{1,2})?)(.*)$/', $price, $m ) ) {
		$words = trim( $m[1] . ' ' . __( 'Australian dollars', 'oria' ) . $m[2] );
	}
	return '' !== $basis ? $words . ', ' . $basis : $words;
}

/**
 * When an event happens, in words, from naive Perth timestamps (strtotime of
 * event_start / event_end, printed with gmdate -- see the date trap in
 * events.php). A start at exactly 00:00 means no time was published, so it
 * prints the date alone rather than "12.00am". An event ending on a later
 * day prints as a range: "Fri 13 – Sat 14 Nov".
 *
 *   $style 'short' "Fri 13 Nov, 6.00pm–7.30pm"   'long' "Friday 13 November · 6.00pm"
 */
function event_when( int $ts, int $te = 0, string $style = 'short' ): string {
	if ( ! $ts ) {
		return '';
	}
	$long    = 'long' === $style;
	$day_fmt = $long ? 'l j F' : 'D j M';
	$timed   = '00:00' !== gmdate( 'H:i', $ts );
	$multi   = $te > $ts && gmdate( 'Y-m-d', $te ) !== gmdate( 'Y-m-d', $ts );

	if ( $multi ) {
		$same_month = gmdate( 'Y-m', $te ) === gmdate( 'Y-m', $ts );
		$from       = gmdate( $same_month ? ( $long ? 'l j' : 'D j' ) : $day_fmt, $ts );
		return $from . ' – ' . gmdate( $day_fmt, $te );
	}
	if ( ! $timed ) {
		return gmdate( $day_fmt, $ts );
	}
	$out = gmdate( $day_fmt, $ts ) . ( $long ? ' · ' : ', ' ) . gmdate( 'g.ia', $ts );
	if ( ! $long && $te > $ts && '00:00' !== gmdate( 'H:i', $te ) ) {
		$out .= '–' . gmdate( 'g.ia', $te );
	}
	return $out;
}

/* -------------------------------------------------------------------------
 * Editable-content helpers.
 *
 * The rule across every template: an empty ACF field falls back to the
 * designed copy, so an untouched page renders exactly as designed and an
 * editor can never blank a section into a broken state.
 * ---------------------------------------------------------------------- */

/** Field value or the designed fallback. */
function f( string $name, string $fallback = '', $post_id = false ): string {
	$value = get_field( $name, $post_id );
	return ( is_string( $value ) && '' !== trim( $value ) ) ? $value : $fallback;
}

/** Repeater rows, or the designed fallback rows when the field is empty. */
function rows( string $name, array $fallback = array(), $post_id = false ): array {
	$value = get_field( $name, $post_id );
	return ( is_array( $value ) && $value ) ? $value : $fallback;
}

/**
 * Whether this listing says it keeps no opening hours.
 *
 * Asked wherever hours could come from, which is not only the owner's own
 * rows: when those are empty the profile falls back to Google's week, so
 * a switch that silenced only the typed rows would have swapped one set
 * of hours for another and looked like it had done nothing.
 */
function hours_hidden( $post_id = false ): bool {
	$id = $post_id ? (int) $post_id : get_the_ID();
	if ( ! $id ) {
		return false;
	}

	/*
	 * A group -- a running club, a swim group -- has session times, not
	 * opening hours. Google's hours for whatever it matched ("Hours today
	 * 12-5pm" beside a 6:15am swim) are not the group's and contradict the
	 * timetable, so when we hold its schedule, business hours are not shown.
	 */
	if ( 'group' === (string) get_post_meta( $id, 'kind', true ) && '' !== trim( (string) get_post_meta( $id, 'schedule_text', true ) ) ) {
		return true;
	}

	return (bool) get_post_meta( $id, 'hours_hide', true );
}

/**
 * A listing's opening hours, or nothing when it keeps none.
 *
 * One reader for every place hours are shown, because there are four --
 * the facts strip, the "open now" JSON, the all-week row and the v4 rail
 * -- and a switch honoured in three of them is worse than no switch.
 *
 * The stored rows are left untouched: a practice that ticks this and
 * unticks it a month later gets its hours back. Only the reading changes.
 */
function hours( $post_id = false ): array {
	$id = $post_id ? (int) $post_id : get_the_ID();

	if ( hours_hidden( $id ) ) {
		return array();
	}

	return rows( 'opening_hours', array(), $post_id );
}

/**
 * Image field -> URL, falling back to a theme asset. Fields return
 * attachment IDs; the fallback names a file in assets/img.
 */
function fimg( string $name, string $fallback_asset, string $size = 'oria-wide', $post_id = false ): string {
	$id = get_field( $name, $post_id );
	if ( $id ) {
		$url = wp_get_attachment_image_url( (int) $id, $size );
		if ( $url ) {
			return $url;
		}
	}
	return get_template_directory_uri() . '/assets/img/' . $fallback_asset;
}

/** Options-page field with fallback. */
function opt( string $name, string $fallback = '' ): string {
	return f( $name, $fallback, 'option' );
}

/** Featured listings for the home page. */
/**
 * @param list<string> $areas Area slugs to stay within; regions include
 *                            their suburbs. Empty means the whole metro.
 */
function featured_listings( int $count = 3, string $practice = '', array $areas = array() ): array {
	$args = array(
		'post_type'      => 'listing',
		'posts_per_page' => $count,
		'post_status'    => 'publish',
		// Paying Featured subscribers plus the admin's own showcase picks —
		// the second exists to keep these surfaces alive before anyone pays.
		'meta_query'     => array(
			'relation' => 'OR',
			array(
				'key'   => 'claim_status',
				'value' => 'featured',
			),
			array(
				'key'   => 'admin_featured',
				'value' => '1',
			),
		),
	);
	$tax = array();
	if ( '' !== $practice ) {
		$tax[] = array(
			'taxonomy' => 'practice',
			'field'    => 'slug',
			'terms'    => $practice,
		);
	}
	// A region includes its suburbs, so an article about the Hills reaches
	// Kalamunda and Mundaring without having to name them.
	if ( $areas ) {
		$tax[] = array(
			'taxonomy'         => 'area',
			'field'            => 'slug',
			'terms'            => $areas,
			'include_children' => true,
		);
	}
	if ( $tax ) {
		$tax['relation']   = 'AND';
		$args['tax_query'] = $tax; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
	}
	return get_posts( $args );
}

/**
 * How many listings a practice has per region slug and per suburb name —
 * feeds the "browse by area" link mesh on practice landing pages.
 *
 * @return array{regions: array<string,int>, suburbs: array<string,int>}
 */
function combo_counts( string $cat ): array {
	$regions = array();
	$suburbs = array();
	foreach ( listing_data()['listings'] as $l ) {
		if ( $l['cat'] !== $cat && ! in_array( $cat, (array) $l['also'], true ) ) {
			continue;
		}
		if ( $l['region'] ) {
			$regions[ $l['region'] ] = ( $regions[ $l['region'] ] ?? 0 ) + 1;
		}
		if ( $l['suburb'] ) {
			$suburbs[ $l['suburb'] ] = ( $suburbs[ $l['suburb'] ] ?? 0 ) + 1;
		}
	}
	return array( 'regions' => $regions, 'suburbs' => $suburbs );
}

/**
 * A post title safe to escape for output. The the_title filter chain turns
 * "&" into the numeric entity &#038;, so escaping the filtered title double
 * encodes it into visible text. Decode first, escape once at output.
 *
 * html_entity_decode, NOT wp_specialchars_decode. The latter knows only
 * &amp; &lt; &gt; &quot; and &#039;, which covered the ampersand this was
 * written for and nothing else -- so wptexturize's curly apostrophe came
 * through untouched and a directory card read "The Men&#8217;s Table (WA)"
 * in full view. Accented letters (&#233;) and dashes (&#8212;) had the same
 * problem waiting.
 *
 * Every caller escapes on output -- esc_html, esc_attr, or wp_json_encode --
 * which is the contract that makes decoding here safe.
 *
 * @param int|\WP_Post|null $post
 */
function ptitle( $post = null ): string {
	return html_entity_decode( get_the_title( $post ), ENT_QUOTES, 'UTF-8' );
}

/**
 * A term name safe to escape for output. WordPress stores term names with
 * entities already encoded ("Rockingham &amp; Peel"), so escaping the raw
 * name double-encodes and the visitor sees the literal "&amp;". Decode
 * first, escape once at output.
 *
 * @param \WP_Term|string|null $term Term object or already-extracted name.
 */
function tname( $term ): string {
	$name = $term instanceof \WP_Term ? $term->name : (string) ( $term ?? '' );
	// Same widening as ptitle(): a term is as entitled to an apostrophe as a
	// post title is, and wp_specialchars_decode would leave it visible.
	return html_entity_decode( $name, ENT_QUOTES, 'UTF-8' );
}

/**
 * The rating a listing should display: reviews collected here first, else
 * its cached Google rating. Cache-only by default so archives of cards never
 * trigger API calls — the cache warms via card_photo's budget and profile
 * views.
 *
 * @return array{rating: float, count: int, source: string} source: none|native|google
 */
function effective_rating( int $post_id, bool $may_fetch = false ): array {
	$native = (float) get_field( 'rating', $post_id );
	if ( $native > 0 ) {
		return array(
			'rating' => $native,
			'count'  => (int) get_field( 'review_count', $post_id ),
			'source' => 'native',
		);
	}
	if ( function_exists( '\Oria\Core\Places\rating_for' ) ) {
		$google = \Oria\Core\Places\rating_for( $post_id, $may_fetch );
		if ( $google['rating'] > 0 ) {
			return array(
				'rating' => $google['rating'],
				'count'  => $google['count'],
				'source' => 'google',
			);
		}
	}
	return array( 'rating' => 0.0, 'count' => 0, 'source' => 'none' );
}

/** The listing's placeholder scene URL — the guaranteed-to-exist fallback. */
function listing_scene( int $post_id ): string {
	$scene = (string) get_post_meta( $post_id, 'placeholder_scene', true );
	if ( ! preg_match( '/^[a-z0-9_-]+$/', $scene ) || ! file_exists( get_template_directory() . "/assets/img/{$scene}.webp" ) ) {
		$scene = 'scene-hall';
	}
	return get_template_directory_uri() . "/assets/img/{$scene}.webp";
}

/**
 * Which practice category each specialty mostly belongs to.
 *
 * Specialties have no declared parent — services carry `oria_categories`
 * term meta from services.json, but there is no specialties.json and no
 * equivalent field — so the relationship has to be read off the listings
 * carrying both terms. One grouped query rather than seventy-nine, cached
 * for a day, because this only shifts when the directory does.
 *
 * @return array<int, int> specialty term_id => practice term_id
 */
function specialty_practice_map(): array {
	$cached = get_transient( 'oria_specialty_practice' );
	if ( is_array( $cached ) ) {
		return $cached;
	}

	global $wpdb;
	$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		"SELECT s.term_id AS spec, p.term_id AS practice, COUNT(*) AS n
		 FROM {$wpdb->term_relationships} sr
		 INNER JOIN {$wpdb->term_taxonomy} s ON s.term_taxonomy_id = sr.term_taxonomy_id AND s.taxonomy = 'specialty'
		 INNER JOIN {$wpdb->term_relationships} pr ON pr.object_id = sr.object_id
		 INNER JOIN {$wpdb->term_taxonomy} p ON p.term_taxonomy_id = pr.term_taxonomy_id AND p.taxonomy = 'practice'
		 INNER JOIN {$wpdb->posts} po ON po.ID = sr.object_id AND po.post_status = 'publish' AND po.post_type = 'listing'
		 GROUP BY s.term_id, p.term_id
		 ORDER BY n DESC"
	);

	// Rows arrive commonest first, so the first seen for a specialty is its
	// dominant practice and every later row for it is ignored.
	$map = array();
	foreach ( (array) $rows as $row ) {
		$spec = (int) $row->spec;
		if ( ! isset( $map[ $spec ] ) ) {
			$map[ $spec ] = (int) $row->practice;
		}
	}

	set_transient( 'oria_specialty_practice', $map, DAY_IN_SECONDS );
	return $map;
}

/**
 * The category picture for a term: a practice's own `tile_image`, or for a
 * specialty the tile of the practice it mostly sits under.
 *
 * Never a listing's photograph — those belong to the business that gave
 * them to us, and one studio's room is not what a modality looks like.
 * Returns '' when there is nothing honest to show; callers are built for it.
 */
function term_tile( $term, string $size = 'oria-card' ): string {
	if ( ! $term instanceof \WP_Term ) {
		return '';
	}

	/*
	 * A modality's own picture wins. Falling straight through to the parent
	 * category put one photo on every modality under it -- the sleeping figure
	 * from Sleep & Recovery sat on both "Red light therapy" and "Ice bath &
	 * cold plunge", describing neither. The parent stays as the fallback, so a
	 * modality with no picture of its own still shows something.
	 */
	if ( 'specialty' === $term->taxonomy ) {
		$own = (int) get_field( 'tile_image', 'specialty_' . $term->term_id );
		if ( $own ) {
			$url = (string) wp_get_attachment_image_url( $own, $size );
			if ( '' !== $url ) {
				return $url;
			}
		}
	}

	$practice = null;
	if ( 'practice' === $term->taxonomy ) {
		$practice = $term;
	} elseif ( 'specialty' === $term->taxonomy ) {
		$map = specialty_practice_map();
		if ( isset( $map[ $term->term_id ] ) ) {
			$found    = get_term( $map[ $term->term_id ], 'practice' );
			$practice = $found instanceof \WP_Term ? $found : null;
		}
	}
	if ( ! $practice ) {
		return '';
	}

	$id = (int) get_field( 'tile_image', 'practice_' . $practice->term_id );
	if ( $id ) {
		$url = (string) wp_get_attachment_image_url( $id, $size );
		if ( '' !== $url ) {
			return $url;
		}
	}

	// The six the theme ships; the rest wait on their term's tile image.
	$shipped = array(
		'meditation'  => 'cat-meditation.webp',
		'breathwork'  => 'cat-breathwork.webp',
		'yoga'        => 'cat-yoga.webp',
		'mindfulness' => 'cat-mindfulness.webp',
		'sound'       => 'cat-sound.webp',
		'retreats'    => 'cat-retreats.webp',
	);
	return isset( $shipped[ $practice->slug ] )
		? get_template_directory_uri() . '/assets/img/' . $shipped[ $practice->slug ]
		: '';
}

/** The practice a specialty mostly sits under, for labelling. */
function specialty_parent( $term ): ?\WP_Term {
	if ( ! $term instanceof \WP_Term || 'specialty' !== $term->taxonomy ) {
		return null;
	}
	$map = specialty_practice_map();
	if ( ! isset( $map[ $term->term_id ] ) ) {
		return null;
	}
	$found = get_term( $map[ $term->term_id ], 'practice' );
	return $found instanceof \WP_Term ? $found : null;
}

/**
 * A listing's image URL: featured image, else its first Google Places photo
 * (cache-first, budgeted), else the placeholder scene. One chain, used by
 * cards, tiles and profiles.
 */
function listing_image( int $post_id, string $size = 'oria-card' ): string {
	$url = get_the_post_thumbnail_url( $post_id, $size );
	if ( $url ) {
		return $url;
	}
	if ( function_exists( '\Oria\Core\Places\card_photo' ) ) {
		$url = \Oria\Core\Places\card_photo( $post_id );
		if ( '' !== $url ) {
			return $url;
		}
	}
	return listing_scene( $post_id );
}

/**
 * Google Maps Embed API URL for an address, or '' when no key is set.
 * Coordinates win over the address when both exist — they can't be
 * misgeocoded. The key lives once, in Site settings.
 */
function map_embed_url( string $address, $lat = null, $lng = null ): string {
	// The plugin helper honours the wp-config constant override.
	$key = function_exists( '\Oria\Core\Places\browser_key' )
		? \Oria\Core\Places\browser_key()
		: opt( 'google_maps_api_key' );
	if ( '' === $key ) {
		return '';
	}
	$q = ( $lat && $lng ) ? $lat . ',' . $lng : $address;
	if ( '' === trim( (string) $q ) ) {
		return '';
	}
	return add_query_arg(
		array(
			'key' => rawurlencode( $key ),
			'q'   => rawurlencode( (string) $q ),
		),
		'https://www.google.com/maps/embed/v1/place'
	);
}

/**
 * The illustration for a facet, or '' when there is not one.
 *
 * These ship in the theme rather than the media library for the same reason
 * the registries ship in git: they are part of the build, identical on every
 * environment, and nothing about them belongs in a database export.
 *
 * The directory is read once per request. A hundred file_exists() calls to
 * render five cards would be five wasted stats and ninety-five pointless
 * ones.
 */
function facet_image( string $slug ): string {
	static $have = null;
	if ( null === $have ) {
		$have = array();
		// The template (this theme), not the stylesheet: under a child theme
		// the stylesheet directory is the child's, which ships no images.
		foreach ( (array) glob( get_template_directory() . '/assets/img/facets/*.webp' ) as $file ) {
			$have[ basename( (string) $file, '.webp' ) ] = true;
		}
	}
	if ( '' === $slug || ! isset( $have[ $slug ] ) ) {
		return '';
	}
	return get_template_directory_uri() . '/assets/img/facets/' . $slug . '.webp';
}

/** Directions link — needs no API key. */
function map_directions_url( string $address ): string {
	return 'https://www.google.com/maps/dir/?api=1&destination=' . rawurlencode( $address );
}

/**
 * An outbound link to a practice's own site, tagged so their analytics can
 * see the visit came from Oria Haven.
 *
 * utm_source names us, utm_medium=referral files it in the channel where a
 * practice would look for it, and utm_content carries which listing sent the
 * click -- useful to an owner with more than one location, invisible noise
 * to everyone else.
 *
 * A URL that already carries a utm_source is left entirely alone: if the
 * practice wrote their own tags into the link they gave us, overwriting them
 * would corrupt their campaign data to flatter ours.
 *
 * The fragment is split off first because add_query_arg() appends after it,
 * which produces "#top?utm_source=..." -- a URL whose query no analytics
 * tool will ever see.
 */
function outbound( string $url, string $content = '' ): string {
	if ( '' === $url || false !== stripos( $url, 'utm_source=' ) ) {
		return $url;
	}
	$fragment = '';
	$hash     = strpos( $url, '#' );
	if ( false !== $hash ) {
		$fragment = substr( $url, $hash );
		$url      = substr( $url, 0, $hash );
	}
	$args = array(
		'utm_source'   => 'oriahaven',
		'utm_medium'   => 'referral',
		'utm_campaign' => 'directory',
	);
	if ( '' !== $content ) {
		$args['utm_content'] = $content;
	}
	return add_query_arg( $args, $url ) . $fragment;
}

/**
 * The words a listing page uses about itself.
 *
 * A practice is a person whose time you book; a place is a door you walk
 * through. The directory is overwhelmingly the former, so "practice" and
 * "session" stay the default and are not watered down for the handful that
 * are not -- the handful gets its own vocabulary instead.
 *
 * @return array<string, string>
 */
function words( int $post_id ): array {
	$kind = function_exists( 'get_field' ) ? (string) get_field( 'kind', $post_id ) : '';
	/*
	 * A spot is a beach, a lookout, a coastal path: free, public, and with
	 * nobody to ring. It gets no contact card and no claim box at all --
	 * asking "is this your business?" of Cottesloe Beach is the same
	 * category error the juice bars had, one step further along.
	 */
	if ( 'spot' === $kind ) {
		return array(
			'contact_head' => __( 'Getting there', 'oria' ),
			'claim_head'   => '',
			'enquiry_note' => '',
			'share'        => __( 'Share this spot', 'oria' ),
			'similar'      => __( 'Nearby spots', 'oria' ),
			'noun'         => __( 'spot', 'oria' ),
			'who'          => '',
			'contactless'  => '1',
		);
	}
	/*
	 * A group is a club or an organiser: nobody to book, somebody to join.
	 * "Practice" would call a running club a healthcare business.
	 */
	if ( 'group' === $kind ) {
		return array(
			'contact_head' => __( 'How to join', 'oria' ),
			'claim_head'   => __( 'Do you run this group?', 'oria' ),
			'enquiry_note' => __( 'Joining details come from the organiser', 'oria' ),
			'share'        => __( 'Share this group', 'oria' ),
			'similar'      => __( 'Similar groups', 'oria' ),
			'noun'         => __( 'group', 'oria' ),
			'who'          => __( 'organiser', 'oria' ),
			'contactless'  => '',
		);
	}
	/*
	 * A gym is a gym. "Practice" reads as a clinic, and a boxing gym or a
	 * strength studio called "the practice" sounds like a physio. Decided
	 * per listing (is_gym()), because the Fitness category also holds
	 * Pilates, barre and yoga studios, which keep the practice wording.
	 */
	if ( is_gym( $post_id ) ) {
		return array(
			'contact_head' => __( 'Book a first session', 'oria' ),
			'claim_head'   => __( 'Do you run this gym?', 'oria' ),
			'enquiry_note' => __( 'Enquiries go straight to the gym', 'oria' ),
			'share'        => __( 'Share this gym', 'oria' ),
			'similar'      => __( 'Similar gyms', 'oria' ),
			'noun'         => __( 'gym', 'oria' ),
			'who'          => __( 'gym', 'oria' ),
			'book'         => __( 'Book a class or session', 'oria' ),
			'contactless'  => '',
		);
	}
	if ( 'place' !== $kind ) {
		return array(
			'contact_head' => __( 'Book a first session', 'oria' ),
			'claim_head'   => __( 'Do you manage this practice?', 'oria' ),
			'enquiry_note' => __( 'Enquiries go straight to the practice', 'oria' ),
			'share'        => __( 'Share this practice', 'oria' ),
			'similar'      => __( 'Similar practices', 'oria' ),
			'noun'         => __( 'practice', 'oria' ),
			'who'          => __( 'practice', 'oria' ),
			'book'         => __( 'Book a practitioner', 'oria' ),
			'contactless'  => '',
		);
	}
	return array(
		'contact_head' => __( 'Get in touch', 'oria' ),
		/*
		 * "Organisation" rather than "business": a meditation centre, a
		 * sangha or a council-run class is not a business, and being asked
		 * whether one is yours is a small reason not to answer. The word
		 * covers a juice bar just as well.
		 */
		'claim_head'   => __( 'Do you manage this organisation?', 'oria' ),
		'enquiry_note' => __( 'Enquiries go straight to the business', 'oria' ),
		'share'        => __( 'Share this place', 'oria' ),
		'similar'      => __( 'Similar places', 'oria' ),
		'noun'         => __( 'business', 'oria' ),
		'who'          => __( 'business', 'oria' ),
		'contactless'  => '',
	);
}

/**
 * Whether a listing is a gym, for the words its page uses (words()).
 *
 * Fitness has to be its primary category (or its only one, beside Senior
 * Wellness). Then any of: its name says gym, fitness, boxing, CrossFit, F45
 * or strength; its description calls it a gym; it offers boxing,
 * functional or group fitness, CrossFit or weightlifting; or it offers both
 * strength training and personal training. Not a gym, whatever else
 * matches: an aquatic or leisure centre, and a martial-arts academy whose
 * name does not say gym or boxing. A Pilates, barre or yoga studio matches
 * none of it and keeps the practice wording.
 */
function is_gym( int $post_id ): bool {
	static $memo = array();
	if ( isset( $memo[ $post_id ] ) ) {
		return $memo[ $post_id ];
	}
	$cats    = wp_get_post_terms( $post_id, 'practice', array( 'fields' => 'slugs' ) );
	$cats    = is_wp_error( $cats ) ? array() : $cats;
	$primary = (string) get_post_meta( $post_id, 'primary_practice', true );
	$fitness = 'fitness' === $primary || ( '' === $primary && array( 'fitness' ) === array_values( array_diff( $cats, array( 'seniors' ) ) ) );
	if ( ! $fitness ) {
		return $memo[ $post_id ] = false;
	}
	$title = html_entity_decode( get_the_title( $post_id ), ENT_QUOTES, 'UTF-8' );
	$about = wp_strip_all_tags( (string) get_post_field( 'post_excerpt', $post_id ) );
	$terms = array();
	foreach ( array( 'service', 'specialty' ) as $tax ) {
		$t     = wp_get_post_terms( $post_id, $tax, array( 'fields' => 'slugs' ) );
		$terms = array_merge( $terms, is_wp_error( $t ) ? array() : $t );
	}
	// A studio named for Pilates, yoga or barre is a studio, whatever its blurb says about a gym.
	if ( preg_match( '/\b(pilates|yoga|barre)\b/i', $title ) ) {
		return $memo[ $post_id ] = false;
	}
	if ( preg_match( '/\b(aquatic|leisure|swimming pool)\b/i', $title . ' ' . $about ) ) {
		return $memo[ $post_id ] = false;
	}
	$named = (bool) preg_match( '/\b(gym|fitness|boxing|crossfit|f45|strength)\b/i', $title );
	if ( in_array( 'martial-arts', $terms, true ) && ! preg_match( '/\b(gym|boxing)\b/i', $title ) ) {
		return $memo[ $post_id ] = false;
	}
	if ( $named || preg_match( '/\bgym\b/i', $about ) ) {
		return $memo[ $post_id ] = true;
	}
	if ( array_intersect( array( 'boxing', 'functional-fitness', 'group-fitness', 'crossfit', 'weightlifting', 'gym' ), $terms ) ) {
		return $memo[ $post_id ] = true;
	}
	return $memo[ $post_id ] = in_array( 'strength-training', $terms, true ) && in_array( 'personal-training', $terms, true );
}

/**
 * The domain, for showing a website link as text.
 *
 * wp_parse_url() cannot find a host in a schemeless string, and outbound()
 * appends UTM parameters to whatever it is handed -- so a listing whose
 * website was stored as "example.com.au" rendered its entire tracked URL
 * as the visible link text and pushed the contact card off the page.
 * Prepending // before parsing makes the schemeless case work, and www.
 * comes off because nobody reads it.
 */
function link_label( string $url ): string {
	$url = trim( $url );
	if ( '' === $url ) {
		return '';
	}
	$probe = preg_match( '#^[a-z][a-z0-9+.-]*://#i', $url ) ? $url : '//' . ltrim( $url, '/' );
	$host  = (string) wp_parse_url( $probe, PHP_URL_HOST );
	if ( '' === $host ) {
		// Unparseable: show the part before any query string rather than
		// the whole thing, so the card still cannot be blown apart.
		$host = (string) strtok( $url, '?' );
	}
	return (string) preg_replace( '#^www\.#i', '', $host );
}

/**
 * A quick-answer body as safe HTML: paragraphs and bullets, nothing else.
 *
 * Blank lines split paragraphs; a line starting "* " is a bullet. Every
 * piece of text is escaped before any tag is added, so the owner's answer
 * can shape itself but never script anything.
 */
function qanda_html( string $text ): string {
	$out = '';
	foreach ( preg_split( '/\n\s*\n/', str_replace( "\r", '', $text ) ) ?: array() as $block ) {
		$lines   = array_filter( array_map( 'trim', explode( "\n", $block ) ), 'strlen' );
		if ( ! $lines ) {
			continue;
		}
		$bullets = array();
		$prose   = array();
		foreach ( $lines as $line ) {
			if ( str_starts_with( $line, '* ' ) ) {
				$bullets[] = esc_html( substr( $line, 2 ) );
			} else {
				$prose[] = esc_html( $line );
			}
		}
		if ( $prose ) {
			$out .= '<p>' . implode( '<br>', $prose ) . '</p>';
		}
		if ( $bullets ) {
			$out .= '<ul><li>' . implode( '</li><li>', $bullets ) . '</li></ul>';
		}
	}
	return $out;
}

/**
 * The H2s of an article, as anchor targets.
 *
 * Ids are minted from the heading text, so the TOC needs no metadata and
 * an author writing plain H2s gets navigation for free. The same slugs are
 * injected into the content by article_anchor_ids(); the two must stay one
 * function apart, never two implementations.
 *
 * @return list<array{id: string, title: string}>
 */
function article_toc( string $content ): array {
	$out = array();
	if ( ! preg_match_all( '/<h2[^>]*>(.*?)<\/h2>/s', $content, $m ) ) {
		return $out;
	}
	foreach ( $m[1] as $h ) {
		$title = trim( wp_strip_all_tags( $h ) );
		if ( '' !== $title ) {
			$out[] = array( 'id' => sanitize_title( $title ), 'title' => $title );
		}
	}
	return $out;
}

/** Give every article H2 the id article_toc() promised it. */
function article_anchor_ids( string $content ): string {
	if ( ! is_singular( 'post' ) || ! in_the_loop() ) {
		return $content;
	}
	return (string) preg_replace_callback(
		'/<h2(?![^>]*\bid=)([^>]*)>(.*?)<\/h2>/s',
		static function ( array $m ): string {
			$id = sanitize_title( trim( wp_strip_all_tags( $m[2] ) ) );
			return '' === $id ? $m[0] : '<h2 id="' . esc_attr( $id ) . '"' . $m[1] . '>' . $m[2] . '</h2>';
		},
		$content
	);
}
add_filter( 'the_content', __NAMESPACE__ . '\\article_anchor_ids', 8 );

/** Estimated reading time in minutes, floor 1. */
function reading_time( int $post_id ): int {
	$words = str_word_count( wp_strip_all_tags( (string) get_post_field( 'post_content', $post_id ) ) );
	return max( 1, (int) ceil( $words / 200 ) );
}

/** "Category · N min read" — the article meta line from the design. */
function article_meta( int $post_id ): string {
	$cat  = get_the_category( $post_id )[0] ?? null;
	$bits = array();
	if ( $cat instanceof \WP_Term && 'Uncategorized' !== $cat->name ) {
		$bits[] = esc_html( tname( $cat ) );
	}
	/* translators: %d: minutes */
	$bits[] = sprintf( esc_html__( '%d min read', 'oria' ), reading_time( $post_id ) );
	return implode( '<span>&middot;</span>', array_map( static fn( $b ) => "<span>{$b}</span>", $bits ) );
}

/**
 * The slim index behind the header search AND the home page's region
 * map: just enough to build a suggestion list and count places per
 * region — no blurbs, images, prices or ratings.
 *
 * The full set is ~255KB of inline JSON. It is not the download that
 * hurts (Brotli takes it to a fraction of that) but the main thread:
 * a quarter-megabyte object literal has to be parsed and evaluated
 * before the page settles, which on a throttled mobile CPU is exactly
 * the blocking time a PageSpeed score punishes. Only the directory
 * engine genuinely needs every field.
 *
 * Kept in a transient because assembling it walks every listing and its
 * terms, which is far too much work to repeat on each request for a
 * search box most visitors never touch. Cleared whenever a listing or a
 * term changes, so it cannot go stale behind the editor's back.
 *
 * The key carries a version. A deploy that adds a field to these rows
 * would otherwise keep reading the old shape from a transient with
 * hours left on it — 'region' arrived that way, and a stale index would
 * have left the home map reporting no places in any region until it
 * expired. Bump SEARCH_INDEX_V whenever the shape changes.
 */
const SEARCH_INDEX_V = 3; // 3: the neighbourhood guides, for search and map popups.

/**
 * The transient key. The directory-v2 mode is part of it: the category
 * URLs inside the index change with the mode, so flipping the switch must
 * never keep serving the other family's addresses from a warm cache.
 */
function search_index_key(): string {
	$mode = function_exists( '\Oria\Core\PracticesIndex\mode' ) ? \Oria\Core\PracticesIndex\mode() : '';
	return 'oria_search_index_v' . SEARCH_INDEX_V . ( '' !== $mode ? '_' . $mode : '' );
}

function search_index(): array {
	$key    = search_index_key();
	$cached = get_transient( $key );
	if ( is_array( $cached ) ) {
		return $cached;
	}

	$full  = listing_data();
	$index = array(
		'categories'  => $full['categories'],
		'specialties' => $full['specialties'],
		'areas'       => $full['areas'],
		'regions'     => array_map(
			static fn( array $r ): array => array( 'id' => $r['id'], 'name' => $r['name'], 'suburbs' => $r['suburbs'] ),
			$full['regions']
		),
		'listings'    => array_map(
			// 'region' is here for the home page's map, which counts places
			// per region — the one field search itself never reads.
			static fn( array $l ): array => array(
				'name'   => $l['name'],
				'url'    => $l['url'],
				'cat'    => $l['cat'],
				'spec'   => $l['spec'],
				'suburb' => $l['suburb'],
				'region' => $l['region'],
			),
			$full['listings']
		),
	);

	set_transient( $key, $index, 12 * HOUR_IN_SECONDS );
	return $index;
}

/** Any change to a listing or a term rebuilds the index on next read. */
function flush_search_index(): void {
	foreach ( array( '', '_preview', '_live' ) as $suffix ) {
		delete_transient( 'oria_search_index_v' . SEARCH_INDEX_V . $suffix );
	}
}

foreach ( array( 'save_post_listing', 'deleted_post', 'edited_term', 'created_term' ) as $oria_flush_hook ) {
	add_action( $oria_flush_hook, __NAMESPACE__ . '\flush_search_index' );
}
unset( $oria_flush_hook );

/**
 * The practice categories a journal article is about: the editor's picks
 * (related_practices field) when set, otherwise matched from the article's
 * title, tags and categories against each practice's name words.
 *
 * @return array<int, \WP_Term>
 */
function journal_practices( int $post_id ): array {
	$picked = function_exists( 'get_field' ) ? array_filter( array_map( 'intval', (array) ( get_field( 'related_practices', $post_id ) ?: array() ) ) ) : array();
	if ( $picked ) {
		return array_values( array_filter( array_map( static fn( $id ) => get_term( $id, 'practice' ), $picked ), static fn( $t ) => $t instanceof \WP_Term ) );
	}

	$hay  = strtolower( (string) get_post_field( 'post_title', $post_id, 'raw' ) );
	$tags = get_the_tags( $post_id );
	foreach ( array_merge( is_array( $tags ) ? $tags : array(), get_the_category( $post_id ) ) as $t ) {
		if ( $t instanceof \WP_Term ) {
			$hay .= ' ' . strtolower( $t->name );
		}
	}

	$matches = array();
	$terms   = get_terms( array( 'taxonomy' => 'practice', 'hide_empty' => true ) );
	foreach ( is_wp_error( $terms ) ? array() : $terms as $term ) {
		// "Sound & float" matches on "sound" or "float"; slugs count too.
		$needles = array_filter(
			array_merge( array( $term->slug ), preg_split( '/[\s&,]+/', strtolower( tname( $term ) ) ) ?: array() ),
			static fn( $w ) => strlen( $w ) > 3 && 'and' !== $w
		);
		foreach ( $needles as $needle ) {
			if ( str_contains( $hay, $needle ) ) {
				$matches[ $term->term_id ] = $term;
				break;
			}
		}
	}
	return array_values( $matches );
}

/**
 * A section image's alt text, from the media library.
 *
 * Editor-chosen images are the one case where we cannot write the alt in
 * code: only the person who picked the picture knows what is in it. So we
 * use whatever they typed in the media library, and where they typed
 * nothing we leave it empty rather than inventing a description of a photo
 * nobody has described. An empty alt is a smaller error than a wrong one.
 */
function simg_alt( array $section, string $key ): string {
	$id = (int) ( $section[ $key ] ?? 0 );
	return $id ? trim( (string) get_post_meta( $id, '_wp_attachment_image_alt', true ) ) : '';
}

/**
 * Featured images stand in for the thing they illustrate.
 *
 * Journal cards render the post thumbnail, and WordPress takes its alt
 * from the media library — which is empty across the board here, so every
 * article card on the site shipped alt="". The article's own title is an
 * accurate description of an image chosen to represent that article, and
 * it is always right, which is more than can be said for anything we could
 * invent. A real alt in the media library still wins.
 */
add_filter(
	'wp_get_attachment_image_attributes',
	static function ( array $attr, $attachment, $size ) {
		unset( $size );
		if ( '' !== trim( (string) ( $attr['alt'] ?? '' ) ) ) {
			return $attr;
		}
		$parent = (int) get_post_field( 'post_parent', $attachment );
		$owner  = 0;
		// The post this image is the thumbnail of, which is not necessarily
		// the post it was uploaded to.
		global $post;
		if ( $post instanceof \WP_Post && (int) get_post_thumbnail_id( $post ) === (int) $attachment->ID ) {
			$owner = $post->ID;
		} elseif ( $parent && (int) get_post_thumbnail_id( $parent ) === (int) $attachment->ID ) {
			$owner = $parent;
		}
		if ( $owner ) {
			$attr['alt'] = ptitle( get_post( $owner ) );
		}
		return $attr;
	},
	10,
	3
);

/**
 * A social profile URL turned into a label and an icon.
 *
 * The footer draws its links from the same list that feeds the sameAs in
 * the Organization schema, so a new profile is added in one place and
 * appears in both. A URL we have no icon for is skipped rather than
 * rendered as a mystery square.
 *
 * @return array{label: string, icon: string}|null
 */
function social_link( string $url ): ?array {
	$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );

	// Stroke-drawn to sit with the rest of the theme's iconography.
	$icons = array(
		'instagram.com' => array(
			'label' => 'Instagram',
			'icon'  => '<rect x="3.5" y="3.5" width="17" height="17" rx="5"/><circle cx="12" cy="12" r="4"/><circle cx="17" cy="7" r="1" fill="currentColor" stroke="none"/>',
		),
		'linkedin.com'  => array(
			'label' => 'LinkedIn',
			'icon'  => '<rect x="3.5" y="3.5" width="17" height="17" rx="3"/><path d="M8 10.8V17M8 7.6v.01M12 17v-3.4a2.1 2.1 0 0 1 4.2 0V17"/>',
		),
		'facebook.com'  => array(
			'label' => 'Facebook',
			'icon'  => '<path d="M15 8h2.5V5H15c-2 0-3.5 1.5-3.5 3.5V11H9v3h2.5v7h3v-7H17l.5-3h-3V8.7c0-.4.3-.7.5-.7Z"/>',
		),
	);

	foreach ( $icons as $needle => $meta ) {
		if ( false !== strpos( $host, $needle ) ) {
			return $meta;
		}
	}
	return null;
}

/**
 * Alt text for a listing's photo: what the picture is of, in the words
 * somebody would use out loud.
 *
 * "Karrinyup Wellness Centre — Bodywork & Massage in Karrinyup" rather
 * than a keyword list. Screen readers read this aloud, so it has to be a
 * sentence fragment a person would say; the fact that it also happens to
 * contain the practice type and the suburb is a by-product of describing
 * the thing accurately, which is the only kind of alt text worth having.
 */
function listing_alt( int $post_id ): string {
	$name = ptitle( get_post( $post_id ) );

	$practice = wp_get_post_terms( $post_id, 'practice' );
	$practice = ( ! is_wp_error( $practice ) && $practice ) ? tname( $practice[0] ) : '';

	$suburb = '';
	$areas  = wp_get_post_terms( $post_id, 'area' );
	foreach ( is_wp_error( $areas ) ? array() : $areas as $term ) {
		if ( $term->parent ) {
			$suburb = tname( $term );
			break;
		}
	}

	$where = $suburb ?: __( 'Perth', 'oria' );
	if ( ! $practice ) {
		/* translators: 1: practice name, 2: suburb */
		return trim( sprintf( __( '%1$s in %2$s', 'oria' ), $name, $where ) );
	}
	/* translators: 1: practice name, 2: category, 3: suburb */
	return trim( sprintf( __( '%1$s — %2$s in %3$s', 'oria' ), $name, $practice, $where ) );
}

/**
 * The areas an article is about, so its sidebar can stay local.
 *
 * An article about retreats in the Perth Hills that offers a retreat in
 * Fremantle is worse than one that offers nothing: it reads as though
 * nobody is paying attention. The editor's picks win; failing that we
 * match the title, which is usually where an article says where it is.
 *
 * The matching is deliberately timid. Region names are mostly compass
 * points and the word Perth — "Perth Central", "Northern Suburbs",
 * "South East" — and matching on those would tie half the journal to an
 * area it never mentioned. Only the distinctive part of a name counts, so
 * "Perth Hills" matches on "hills" while "Northern Suburbs" never
 * auto-matches at all and waits to be picked by hand.
 *
 * @return array<int, \WP_Term>
 */
function journal_areas( int $post_id ): array {
	$picked = function_exists( 'get_field' ) ? array_filter( array_map( 'intval', (array) ( get_field( 'related_areas', $post_id ) ?: array() ) ) ) : array();
	if ( $picked ) {
		return array_values( array_filter( array_map( static fn( $id ) => get_term( $id, 'area' ), $picked ), static fn( $t ) => $t instanceof \WP_Term ) );
	}

	$hay  = strtolower( (string) get_post_field( 'post_title', $post_id, 'raw' ) );
	$tags = get_the_tags( $post_id );
	foreach ( is_array( $tags ) ? $tags : array() as $t ) {
		if ( $t instanceof \WP_Term ) {
			$hay .= ' ' . strtolower( $t->name );
		}
	}

	// Words that describe where everything in this directory is, and so
	// distinguish nothing.
	$generic = array( 'perth', 'north', 'northern', 'south', 'southern', 'east', 'eastern', 'west', 'western', 'central', 'suburbs', 'suburb', 'metro', 'valley' );

	$matches = array();
	$terms   = get_terms( array( 'taxonomy' => 'area', 'hide_empty' => true ) );
	foreach ( is_wp_error( $terms ) ? array() : $terms as $term ) {
		$words = array_filter(
			preg_split( '/[\s&,]+/', strtolower( tname( $term ) ) ) ?: array(),
			static fn( $w ) => strlen( $w ) > 3 && ! in_array( $w, $generic, true )
		);
		foreach ( $words as $word ) {
			if ( preg_match( '/\b' . preg_quote( $word, '/' ) . '\b/', $hay ) ) {
				$matches[ $term->term_id ] = $term;
				break;
			}
		}
	}

	// A region and one of its own suburbs both matching is one area, not two.
	foreach ( $matches as $id => $term ) {
		if ( $term->parent && isset( $matches[ $term->parent ] ) ) {
			unset( $matches[ $id ] );
		}
	}

	return array_values( $matches );
}

/**
 * The name to put on a byline.
 *
 * WordPress sets display_name to the login when an account is created and
 * never revisits it, so every journal article published under "admin" — in
 * the visible byline and, worse, as the author name in the Article schema.
 * A site giving health-adjacent advice is the last place that should sign
 * its work with a database default.
 *
 * The real name was there the whole time: first_name and last_name are
 * filled in. So the rule is deliberately narrow — if display_name is still
 * identical to the login it was never configured, and a first/last name is
 * preferred over it. A display_name that differs from the login was somebody's
 * choice and is always left alone.
 *
 * Doing this in code rather than by editing the row means it also covers the
 * next author somebody adds and forgets to set up.
 */
function byline_name( int $user_id ): string {
	$user = get_userdata( $user_id );
	if ( ! $user instanceof \WP_User ) {
		return '';
	}

	$shown = (string) $user->display_name;
	if ( '' !== $shown && 0 !== strcasecmp( $shown, (string) $user->user_login ) ) {
		return $shown; // somebody chose this
	}

	$real = trim(
		(string) get_user_meta( $user_id, 'first_name', true ) . ' ' .
		(string) get_user_meta( $user_id, 'last_name', true )
	);
	return '' !== $real ? $real : $shown;
}

/** get_the_author_meta( 'display_name' ) — used by the avatar monogram. */
function filter_author_display_name( $name, $user_id ) {
	$better = byline_name( (int) $user_id );
	return '' !== $better ? $better : $name;
}
add_filter( 'get_the_author_display_name', __NAMESPACE__ . '\filter_author_display_name', 10, 2 );

/**
 * the_author() / get_the_author().
 *
 * A separate hook because these read display_name straight off the global
 * author object and never consult the meta filter above — which is why the
 * author card still said "admin" when only that one was in place.
 */
function filter_the_author( $name ) {
	global $authordata;
	if ( ! $authordata instanceof \WP_User ) {
		return $name;
	}
	$better = byline_name( (int) $authordata->ID );
	return '' !== $better ? $better : $name;
}
add_filter( 'the_author', __NAMESPACE__ . '\filter_the_author' );

/**
 * The same name inside Yoast's Person node.
 *
 * Yoast reads display_name straight off the user object, which never passes
 * through the filter above — so without this the page would say one thing
 * and its own structured data another, which is the half that matters for
 * E-E-A-T.
 */
function filter_schema_person( $data ) {
	if ( ! is_array( $data ) || empty( $data['name'] ) ) {
		return $data;
	}

	$post = get_post();
	$user = $post instanceof \WP_Post ? (int) $post->post_author : 0;
	if ( ! $user ) {
		return $data;
	}

	$owner = get_userdata( $user );
	$better = byline_name( $user );
	if ( $owner instanceof \WP_User && '' !== $better
		&& 0 === strcasecmp( (string) $data['name'], (string) $owner->user_login ) ) {
		$data['name'] = $better;
	}
	return $data;
}
add_filter( 'wpseo_schema_person', __NAMESPACE__ . '\filter_schema_person' );
add_filter( 'wpseo_schema_author', __NAMESPACE__ . '\filter_schema_person' );

/**
 * Every remaining mention of the login inside the schema graph.
 *
 * Fixing the Person node alone left the Article node still carrying
 * "author": { "name": "admin" } as a shorthand beside its @id reference —
 * so the graph disagreed with itself. Sweeping the finished graph catches
 * that copy and any other Yoast adds later, rather than chasing one filter
 * per node type.
 */
function filter_schema_graph( $graph ) {
	if ( ! is_array( $graph ) ) {
		return $graph;
	}

	$post = get_post();
	$user = $post instanceof \WP_Post ? (int) $post->post_author : 0;
	if ( ! $user ) {
		return $graph;
	}

	$owner = get_userdata( $user );
	$better = byline_name( $user );
	if ( ! $owner instanceof \WP_User || '' === $better ) {
		return $graph;
	}
	$login = (string) $owner->user_login;

	array_walk_recursive(
		$graph,
		static function ( &$value, $key ) use ( $login, $better ) {
			if ( 'name' === $key && is_string( $value ) && 0 === strcasecmp( $value, $login ) ) {
				$value = $better;
			}
		}
	);
	return $graph;
}
add_filter( 'wpseo_schema_graph', __NAMESPACE__ . '\filter_schema_graph' );

/**
 * An author's face for bylines: their profile photo if set, otherwise an
 * initials monogram. Never Gravatar — it 404s on local and leaks emails.
 */
function author_avatar( int $user_id, int $size = 44 ): string {
	$photo = function_exists( 'get_field' ) ? (int) get_field( 'author_photo', 'user_' . $user_id ) : 0;
	if ( $photo ) {
		$img = wp_get_attachment_image(
			$photo,
			array( $size * 2, $size * 2 ),
			false,
			array(
				'class' => 'avatar-img',
				'alt'   => '',
				'style' => "width:{$size}px;height:{$size}px",
			)
		);
		if ( $img ) {
			return $img;
		}
	}
	$name     = (string) get_the_author_meta( 'display_name', $user_id );
	$initials = '';
	foreach ( array_slice( preg_split( '/\s+/', trim( $name ) ) ?: array(), 0, 2 ) as $word ) {
		$initials .= mb_strtoupper( mb_substr( $word, 0, 1 ) );
	}
	return '<span class="avatar-mono" aria-hidden="true" style="width:' . $size . 'px;height:' . $size . 'px;font-size:' . round( $size * 0.36 ) . 'px">'
		. esc_html( $initials ?: '·' ) . '</span>';
}

/** The pictorial mark for an event's type — used by art tiles and rows. */
function event_mark( int $event_id ): string {
	$marks = array(
		'yoga'                 => '🧘',
		'meditation'           => '🪷',
		'breathwork'           => '🌬️',
		'sound-healing'        => '🔔',
		'mindfulness'          => '🌤️',
		'womens-circle'        => '🌙',
		'mens-group'           => '🔥',
		'wellness-workshop'    => '🌿',
		'retreat'              => '🏞️',
		'sauna'                => '🔥',
		'cold-plunge'          => '🧊',
		'nutrition'            => '🥗',
		'fitness'              => '🤸',
		'personal-development' => '🌱',
		'spiritual'            => '✨',
		'relaxation'           => '🌾',
		'community'            => '🤝',
	);
	$terms = wp_get_post_terms( $event_id, 'event_type' );
	$term  = ! is_wp_error( $terms ) && $terms ? $terms[0] : null;
	if ( ! $term ) {
		$pr   = wp_get_post_terms( $event_id, 'practice' );
		$term = ! is_wp_error( $pr ) && $pr ? $pr[0] : null;
	}
	return $term && isset( $marks[ $term->slug ] ) ? $marks[ $term->slug ] : '◦';
}

/**
 * The header picture for a category page, or '' for none.
 *
 * Three photographs composed into one file per category, shipped in the
 * theme (assets/img/cat-heroes/{slug}.webp, credits in assets/img/
 * CREDITS.md) so the same picture reaches every environment without an
 * upload. A sub-category without its own takes its parent's -- a new
 * sub-category looks finished on day one. No file, no picture: the hero
 * renders exactly as it did before.
 */
function category_hero_url( \WP_Term $term ): string {
	foreach ( array( $term->slug, $term->parent ? (string) get_term_field( 'slug', (int) $term->parent, $term->taxonomy ) : '' ) as $slug ) {
		if ( '' === $slug || is_wp_error( $slug ) ) {
			continue;
		}
		$rel = 'assets/img/cat-heroes/' . sanitize_file_name( $slug ) . '.webp';
		if ( is_readable( get_theme_file_path( $rel ) ) ) {
			return get_theme_file_uri( $rel ) . '?v=' . filemtime( get_theme_file_path( $rel ) );
		}
	}
	return '';
}

/**
 * Events and workshops in a category that are on now or still to come.
 *
 * The rules, and why, are on template-parts/category-events.php, which
 * renders these. Here so a page can ask before it draws its section menu --
 * the "What's on" jump link should exist only when something is.
 *
 * @param array<string, mixed>|null $city Cities\current() for the page.
 * @return list<array{id:int, ts:int, now:bool, pinned:bool, member:bool, src:string, suburb:string, price:string}>
 */
function category_events( \WP_Term $term, ?array $city = null ): array {
	// Local time, stored and compared as local -- the same convention the
	// What's On page and the aggregator use, so "now" means the same thing.
	$oria_now     = (int) current_time( 'timestamp' );
	$oria_now_sql = gmdate( 'Y-m-d H:i:s', $oria_now );

	$oria_ids = get_posts(
		array(
			'post_type'      => 'event',
			'post_status'    => 'publish',
			'posts_per_page' => 60,
			'fields'         => 'ids',
			'meta_key'       => 'event_start',
			'orderby'        => 'meta_value',
			'order'          => 'ASC',
			'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
				'relation' => 'OR',
				array( 'key' => 'event_start', 'value' => $oria_now_sql, 'compare' => '>=', 'type' => 'DATETIME' ),
				array( 'key' => 'event_end', 'value' => $oria_now_sql, 'compare' => '>=', 'type' => 'DATETIME' ),
			),
			'tax_query'      => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
				array(
					'taxonomy'         => 'practice',
					'field'            => 'term_id',
					'terms'            => array( $term->term_id ),
					'include_children' => true,
				),
			),
		)
	);

	$oria_default = function_exists( '\Oria\Core\Cities\default_city' ) ? (string) ( \Oria\Core\Cities\default_city()['slug'] ?? 'perth' ) : 'perth';
	$oria_here    = (string) ( $city['slug'] ?? $oria_default );

	$oria_rows = array();
	foreach ( $oria_ids as $oria_id ) {
		$oria_id = (int) $oria_id;
		$oria_ts = strtotime( (string) get_field( 'event_start', $oria_id, false ) );
		if ( ! $oria_ts ) {
			continue;
		}

		// Where it is, and therefore which city's page it belongs on.
		$oria_areas  = wp_get_post_terms( $oria_id, 'area' );
		$oria_areas  = is_wp_error( $oria_areas ) ? array() : $oria_areas;
		$oria_suburb = '';
		$oria_evcity = '';
		foreach ( $oria_areas as $oria_at ) {
			$oria_suburb = \Oria\Theme\tname( $oria_at );
			if ( '' === $oria_evcity && function_exists( '\Oria\Core\Cities\for_area' ) ) {
				$oria_evcity = (string) ( \Oria\Core\Cities\for_area( $oria_at )['slug'] ?? '' );
			}
			if ( $oria_at->parent ) {
				break;
			}
		}
		if ( ( '' !== $oria_evcity ? $oria_evcity : $oria_default ) !== $oria_here ) {
			continue;
		}
		if ( '' === $oria_suburb ) {
			$oria_parts  = array_map( 'trim', explode( ',', (string) get_field( 'venue', $oria_id ) ) );
			$oria_suburb = (string) end( $oria_parts );
		}

		$oria_end  = strtotime( (string) get_field( 'event_end', $oria_id, false ) ) ?: 0;
		$oria_rows[] = array(
			'id'     => $oria_id,
			'ts'     => $oria_ts,
			'now'    => $oria_ts < $oria_now && $oria_end >= $oria_now,
			'pinned' => '1' === (string) get_post_meta( $oria_id, 'category_priority', true ),
			'member' => '' === (string) get_post_meta( $oria_id, '_oria_src', true ),
			'src'    => (string) get_post_meta( $oria_id, '_oria_src', true ),
			'suburb' => $oria_suburb,
			'price'  => (string) get_field( 'price', $oria_id ),
		);
	}

	// Priority events first -- the ones switched on in the admin with
	// "Priority on category pages" -- then featured events (the ones the
	// directory's own practices post, badged "Featured practice"), then
	// everything by date. An event on now started earliest, so it still
	// leads its group without a rule of its own.
	usort(
		$oria_rows,
		static fn( array $a, array $b ): int => array( ! $a['pinned'], ! $a['member'], $a['ts'] ) <=> array( ! $b['pinned'], ! $b['member'], $b['ts'] )
	);
	return $oria_rows;
}

/**
 * An event's own image, else the workshop placeholder: a calm, generic
 * photo of a group in a studio (Pexels, credited in oria-v4 CREDITS.md),
 * never another event's banner. For the spots that showed an empty block
 * when an event had no image: the front page's "Coming up", This weekend
 * and the category event band. (What's On keeps its type-matched scenes.)
 *
 * @param string $size 'large' (1600px) or anything else (900px).
 */
function event_image_or_placeholder( int $event_id, string $size = 'medium_large' ): string {
	$url = (string) get_the_post_thumbnail_url( $event_id, $size );
	return '' !== $url ? $url : event_placeholder( 'large' === $size ? 1600 : 900 );
}

/** The workshop placeholder's URL at 1600 or 900 wide. */
function event_placeholder( int $width = 900 ): string {
	return get_stylesheet_directory_uri() . '/assets/img/event/workshop-placeholder-' . ( $width >= 1200 ? 1600 : 900 ) . '.webp';
}

/**
 * Oria Haven logo on deep green (3:2), for event cards with no image of
 * their own. Built from the real mark and wordmark fonts.
 */
function event_logo_placeholder( int $width = 600 ): string {
	return get_stylesheet_directory_uri() . '/assets/img/event/logo-placeholder-' . ( $width > 600 ? 1200 : 600 ) . '.webp';
}

/**
 * A photograph to stand in for an event that has none of its own.
 *
 * Aggregated finds and member events awaiting an upload used to show an emoji
 * over a dark gradient, or a bare "◦" when the event had no type -- the cards
 * in the week strip looked broken next to the ones with a real banner. These
 * are the same calm scenes the listing cards already use, so an untyped event
 * reads as part of the site rather than a gap in it.
 *
 * Each type gets a small set rather than one picture, chosen by post ID, so a
 * week of five meditation classes is not five copies of the same photograph.
 * The Perth skyline is left out: a night shot promises an evening event.
 */
function event_scene( int $event_id ): string {
	$by_type = array(
		'yoga'                 => array( 'scene-studio', 'scene-coast' ),
		'fitness'              => array( 'scene-studio', 'scene-hills' ),
		'meditation'           => array( 'scene-hall', 'scene-still-water', 'scene-dawn-ridge' ),
		'mindfulness'          => array( 'scene-dawn-ridge', 'scene-coast', 'scene-scrub' ),
		'breathwork'           => array( 'scene-swan-bend', 'scene-scrub', 'scene-dawn-ridge' ),
		'sound-healing'        => array( 'scene-room', 'scene-hall' ),
		'sound'                => array( 'scene-room', 'scene-hall' ),
		'relaxation'           => array( 'scene-room', 'scene-garden' ),
		'sauna'                => array( 'scene-room' ),
		'spa'                  => array( 'scene-room' ),
		'recovery'             => array( 'scene-room', 'scene-still-water' ),
		'cold-plunge'          => array( 'scene-still-water' ),
		'beaches-swims'        => array( 'scene-still-water' ),
		'retreat'              => array( 'scene-canopy', 'scene-hills' ),
		'retreats'             => array( 'scene-canopy', 'scene-hills' ),
		'experiences'          => array( 'scene-hills', 'scene-canopy' ),
		'nature'               => array( 'scene-canopy', 'scene-hills' ),
		'walks-lookouts'       => array( 'scene-canopy', 'scene-hills' ),
		'womens-circle'        => array( 'scene-hills', 'scene-dusk-ridge' ),
		'mens-group'           => array( 'scene-garden', 'scene-dusk-ridge' ),
		'community'            => array( 'scene-dusk-ridge', 'scene-hills' ),
		'family'               => array( 'scene-dusk-ridge', 'scene-hills' ),
		'seniors'              => array( 'scene-garden', 'scene-dusk-ridge' ),
		'wellness-workshop'    => array( 'scene-hall', 'scene-coast' ),
		'creative'             => array( 'scene-hall', 'scene-coast' ),
		'personal-development' => array( 'scene-scrub', 'scene-swan-bend' ),
		'mind'                 => array( 'scene-coast', 'scene-swan-bend' ),
		'spiritual'            => array( 'scene-dawn-ridge', 'scene-still-water' ),
		'energy'               => array( 'scene-dawn-ridge', 'scene-still-water' ),
		'nutrition'            => array( 'scene-garden', 'scene-coast' ),
	);

	// Untyped: a neutral scene, still varied by ID.
	$pick = array( 'scene-coast', 'scene-dawn-ridge', 'scene-still-water', 'scene-hills', 'scene-canopy' );
	foreach ( array( 'event_type', 'practice' ) as $tax ) {
		$slugs = wp_get_post_terms( $event_id, $tax, array( 'fields' => 'slugs' ) );
		foreach ( is_wp_error( $slugs ) ? array() : $slugs as $slug ) {
			if ( isset( $by_type[ $slug ] ) ) {
				$pick = $by_type[ $slug ];
				break 2;
			}
		}
	}

	$scene = $pick[ $event_id % count( $pick ) ];
	return get_template_directory_uri() . "/assets/img/{$scene}.webp";
}

/** The arrow-in-a-dot SVG every button uses. */
function arrow(): string {
	return '<span class="btn__dot"><svg viewBox="0 0 14 14" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M3 11 11 3M5 3h6v6"/></svg></span>';
}

/**
 * The Best Of guides that speak for this category page, and their picks on it.
 *
 * A guide belongs here when its directory category is this one, a parent of
 * it, or a child of it (Best saunas, filed under Spa, is relevant on the
 * infrared sauna page). Then only its picks that are actually on this page
 * count -- the page's own set, so a suburb or a style shows its own
 * shortlisted places and never a pick from across town. A guide with fewer
 * than two picks here is left out: one name is not a shortlist.
 *
 * Editorial, and treated that way everywhere it surfaces: a gold-sealed
 * "shortlisted" look, never the green Featured one, and never an input to
 * "Most relevant".
 *
 * @param list<int> $ids the listings this page shows.
 * @return array{guides: list<array{id:int, title:string, url:string, picks:list<array>}>, slugs: list<string>}
 */
function category_best_of( \WP_Term $term, array $ids ): array {
	$none = array( 'guides' => array(), 'slugs' => array() );
	if ( ! function_exists( '\Oria\Core\BestOf\guides' ) || ! $ids ) {
		return $none;
	}
	$on     = array_flip( array_map( 'intval', $ids ) );
	$guides = array();
	foreach ( \Oria\Core\BestOf\guides() as $gid ) {
		$gid = (int) ( $gid instanceof \WP_Post ? $gid->ID : $gid );
		$p   = \Oria\Core\BestOf\practice( $gid );
		if ( ! $p || ! ( $p->term_id === $term->term_id
			|| term_is_ancestor_of( $p, $term, $term->taxonomy )
			|| term_is_ancestor_of( $term, $p, $term->taxonomy ) ) ) {
			continue;
		}
		$picks = array();
		foreach ( \Oria\Core\BestOf\entries( $gid ) as $e ) {
			if ( isset( $on[ (int) $e['listing'] ] ) ) {
				$e['slug'] = (string) get_post_field( 'post_name', (int) $e['listing'] );
				$picks[]   = $e;
			}
		}
		if ( count( $picks ) < 2 ) {
			continue;
		}
		$guides[] = array(
			'id'       => $gid,
			'title'    => html_entity_decode( get_the_title( $gid ), ENT_QUOTES ),
			'url'      => (string) get_permalink( $gid ),
			'picks'    => $picks,
			'featured' => \Oria\Core\BestOf\is_featured( $gid ),
			// The guide filed under this exact category leads over a
			// parent's or a child's.
			'own'      => $p->term_id === $term->term_id,
		);
	}
	if ( ! $guides ) {
		return $none;
	}
	// The category's own guide leads (Spa shows Best day spas, not Best ice
	// baths filed under a child); then a featured guide, then the one with
	// the most picks on this page.
	usort(
		$guides,
		static fn( array $a, array $b ): int => array( $b['own'], $b['featured'], count( $b['picks'] ) ) <=> array( $a['own'], $a['featured'], count( $a['picks'] ) )
	);
	$slugs = array();
	foreach ( $guides as $g ) {
		foreach ( $g['picks'] as $e ) {
			$slugs[ $e['slug'] ] = true;
		}
	}
	return array( 'guides' => $guides, 'slugs' => array_keys( $slugs ) );
}

/**
 * The header of a supporting section at the foot of a page: title, one line
 * of context, and the section's "see all" on the same row, right-aligned to
 * the grid below it. One component so the products and apps sections share
 * a structure instead of each inventing its own.
 *
 * @param array{title:string, desc?:string, url?:string, label?:string, aria?:string, cta?:string, id?:string} $a
 */
function support_head( array $a ): string {
	$id  = (string) ( $a['id'] ?? '' );
	$out = '<header class="suphead"><div class="suphead__text">';
	$out .= '<h2 class="suphead__title"' . ( '' !== $id ? ' id="' . esc_attr( $id ) . '"' : '' ) . '>' . esc_html( $a['title'] ) . '</h2>';
	if ( '' !== (string) ( $a['desc'] ?? '' ) ) {
		$out .= '<p class="suphead__desc">' . esc_html( (string) $a['desc'] ) . '</p>';
	}
	$out .= '</div>';
	if ( '' !== (string) ( $a['url'] ?? '' ) ) {
		$out .= '<a class="btn btn--ghost btn--sm suphead__cta" href="' . esc_url( (string) $a['url'] ) . '"'
			. ( '' !== (string) ( $a['aria'] ?? '' ) ? ' aria-label="' . esc_attr( (string) $a['aria'] ) . '"' : '' )
			. ( '' !== (string) ( $a['cta'] ?? '' ) ? ' data-sup-cta="' . esc_attr( (string) $a['cta'] ) . '"' : '' )
			. '>' . esc_html( (string) ( $a['label'] ?? '' ) ) . '<span aria-hidden="true">' . arrow() . '</span></a>';
	}
	return $out . '</header>';
}

/**
 * The first section layout on the current page, if it is a built page.
 * The header uses this: a page that opens with a hero gets the transparent
 * overlay nav; everything else gets the solid sticky nav.
 */
function page_first_layout(): string {
	if ( ! is_page() ) {
		return '';
	}
	$sections = function_exists( 'get_field' ) ? get_field( 'sections' ) : null;
	if ( ! is_array( $sections ) || ! $sections ) {
		return '';
	}
	return (string) ( $sections[0]['acf_fc_layout'] ?? '' );
}

/** Repeater rows from a section array, tolerating missing keys. */
function srows( array $section, string $key ): array {
	$rows = $section[ $key ] ?? null;
	return is_array( $rows ) ? $rows : array();
}

/** Section image (attachment ID) -> URL with theme-asset fallback. */
function simg( array $section, string $key, string $fallback_asset, string $size = 'oria-wide' ): string {
	$id = $section[ $key ] ?? 0;
	if ( $id ) {
		$url = wp_get_attachment_image_url( (int) $id, $size );
		if ( $url ) {
			return $url;
		}
	}
	return get_template_directory_uri() . '/assets/img/' . $fallback_asset;
}

/** paper|sand -> the section band class. */
function sband( array $section ): string {
	return ( 'sand' === ( $section['background'] ?? 'paper' ) ) ? ' band-sand' : '';
}

/**
 * A 16px line icon for one amenity slug.
 *
 * Inline SVG rather than image files, for three reasons that all bite at this
 * size: it inherits `currentColor`, so the icon follows the text into a dark
 * section instead of a black square disappearing into it; it stays sharp at
 * any zoom or pixel density; and it costs no extra request per listing.
 *
 * Presentation lives here, the vocabulary lives in data/amenities.json, and a
 * slug with no icon falls back to a dot rather than to nothing — so adding an
 * amenity to the registry can never leave a blank space on a live page.
 */
function amenity_icon( string $slug ): string {
	$p = array(
		// shower head with falling water
		'showers'        => '<path d="M8 2v3M4.5 8.5a3.5 3.5 0 0 1 7 0Z"/><path d="M5.5 11v1.5M8 11.5v2M10.5 11v1.5"/>',
		// hanging curtain / cubicle
		'change-rooms'   => '<path d="M2.5 3.5h11M4.5 3.5v9h7v-9"/><path d="M9.5 8.2h.01"/>',
		// locker door with vent and handle
		'lockers'        => '<rect x="4" y="2.5" width="8" height="11" rx="1"/><path d="M6 5h4M6 6.8h4M10 10.5v1.5"/>',
		// toilet / washroom door sign
		'toilets'        => '<circle cx="8" cy="4" r="1.5"/><path d="M5.5 13.5v-3l-1-3a3.5 3.5 0 0 1 7 0l-1 3v3"/>',
		// airflow lines from a vent
		'air-con'        => '<rect x="2.5" y="3" width="11" height="4" rx="1"/><path d="M5 9.5c1.2 0 1.2 1.6 2.4 1.6M9 9.5c1.2 0 1.2 2.4 2.4 2.4"/>',
		// tap over a glass
		'drinking-water' => '<path d="M4 3.5h3.5v2M7.5 5.5h3"/><path d="M5.5 8.5h5l-.7 5h-3.6Z"/>',
		// folded towel on a rail
		'towels'         => '<path d="M3 3.5h10"/><path d="M4.5 5.5h7v7a1.5 1.5 0 0 1-1.5 1.5H6a1.5 1.5 0 0 1-1.5-1.5Z"/><path d="M4.5 8.5h7"/>',
		// rolled mat
		'equipment'      => '<rect x="2.5" y="4.5" width="11" height="7" rx="3.5"/><path d="M11 4.5a3.5 3.5 0 0 0 0 7"/>',
		// cup with steam
		'refreshments'   => '<path d="M3.5 6.5h8v4a2.5 2.5 0 0 1-2.5 2.5H6a2.5 2.5 0 0 1-2.5-2.5Z"/><path d="M11.5 7.5h1.2a1.3 1.3 0 0 1 0 2.6h-1.2"/><path d="M6 3v1.5M8.5 2.5v2"/>',
		// bicycle
		'bike-parking'   => '<circle cx="4" cy="11" r="2.5"/><circle cx="12" cy="11" r="2.5"/><path d="M4 11l2.5-5h3l2.5 5M6 6h3"/>',
		// pram
		'pram-space'     => '<path d="M3 4h1.5l1 5.5h7"/><path d="M12.5 4.5a4 4 0 0 0-6.9 3.2"/><circle cx="6.5" cy="12.5" r="1.2"/><circle cx="11.5" cy="12.5" r="1.2"/>',
		// card with stripe
		'card-payments'  => '<rect x="2" y="4" width="12" height="8" rx="1.2"/><path d="M2 7h12M4.5 10h2.5"/>',
		// terminal with a tick
		'hicaps'         => '<rect x="3.5" y="2.5" width="9" height="11" rx="1.2"/><path d="M6 5.5h4"/><path d="M6 9.5l1.4 1.4L10.5 8"/>',
	);

	if ( ! isset( $p[ $slug ] ) ) {
		return '<span class="amenity__dot" aria-hidden="true"></span>';
	}

	return '<svg class="amenity__icon" viewBox="0 0 16 16" width="16" height="16" fill="none" '
		. 'stroke="currentColor" stroke-width="1.3" stroke-linecap="round" stroke-linejoin="round" '
		. 'aria-hidden="true" focusable="false">' . $p[ $slug ] . '</svg>';
}

/*
 * One favicon authority. The theme ships a complete icon set (SVG plus
 * rasters regenerated from it), and WordPress's Site Icon was still
 * printing the OLD dark-on-transparent mark alongside it -- two competing
 * declarations, and Google picked the wrong one. The Customizer icon still
 * serves the admin area; it just stops speaking on the front end.
 */
add_action( 'init', static function (): void {
	remove_action( 'wp_head', 'wp_site_icon', 99 );
} );
