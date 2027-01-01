<?php
/**
 * Structured data: LocalBusiness JSON-LD on listing pages and Event
 * JSON-LD on event pages — the markup that earns rich results (event
 * cards with dates, business knowledge panels) in search.
 *
 * Deliberate omissions: geo (no stored coordinates) and
 * openingHoursSpecification (hours are free text).
 *
 * Ratings are marked up from ONE source only — reviews collected here, by
 * verified members, held for moderation. A listing's Google Places rating
 * is never emitted as structured data: it is licensed data shown under
 * their terms, not ours to republish. See reviews_schema() below.
 */

declare(strict_types=1);

namespace Oria\Core\Schema;

use Oria\Core\Team;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The business's own identity, in one place so the footer and the schema
 * cannot drift apart — they have to byte-match to be worth anything.
 */
const NAP = array(
	'name'     => 'Oria Haven',
	'email'    => 'hello@oriahaven.com.au',
	// Two forms of the one number. The spaced version is what a human
	// reads and what every citation site must be given, byte for byte;
	// the E.164 version is what schema and tel: links want.
	'phone'    => '0431 630 244',
	'phone_e164' => '+61431630244',
	// A service-area business: the Perth metro, no street address published.
	'locality' => 'Perth',
	'region'   => 'WA',
	'area'     => 'Perth, Western Australia',
	'founded'  => '2026',
	// Spaced the way the ATO writes it, because this string also has to
	// match the invoices and the ABN Lookup entry. Checksum verified.
	'abn'      => '46 243 774 311',
);

/** Where the business exists elsewhere online. Feeds sameAs. */
function profiles(): array {
	return array_values(
		array_filter(
			(array) apply_filters(
				'oria_social_profiles',
				array(
					'https://www.instagram.com/oriahavenwellness/',
					'https://www.linkedin.com/company/oria-haven',
				)
			)
		)
	);
}

function bootstrap(): void {
	add_action( 'wp_head', __NAMESPACE__ . '\output', 5 );
	/*
	 * The ItemList waits for the footer. A template that renders its own
	 * set -- the facet and area-locked category pages do -- cannot tell
	 * wp_head what is on the page, because wp_head has already run.
	 */
	add_action( 'wp_footer', __NAMESPACE__ . '\output_list', 20 );
	add_action( 'wp_head', __NAMESPACE__ . '\organization', 6 );
}

/**
 * Who this site belongs to, on every page.
 *
 * There was no machine-readable identity for the business anywhere, which
 * blocks the knowledge panel and every local signal downstream of it.
 *
 * Organization rather than LocalBusiness on purpose: a directory serving a
 * whole metro is not a shopfront, and claiming LocalBusiness without a real
 * street address invites exactly the mismatch that gets rich results
 * dropped. telephone and address are omitted rather than guessed — an empty
 * string in structured data is not neutral, it is a wrong answer.
 */
function organization(): void {
	$schema = array(
		'@context'    => 'https://schema.org',
		'@type'       => 'Organization',
		'@id'         => home_url( '/#organization' ),
		'name'        => NAP['name'],
		'url'         => home_url( '/' ),
		'email'       => NAP['email'],
		'description' => __( "Perth's independent, hand-checked wellness directory.", 'oria' ),
		'areaServed'  => array(
			'@type' => 'AdministrativeArea',
			'name'  => NAP['area'],
		),
		/*
		 * Locality level only. A service-area business has no street to
		 * publish, but leaving address off entirely means Google has no
		 * geography for the organisation at all — city, state and country
		 * are true, verifiable, and enough to place us.
		 */
		'address'     => array(
			'@type'           => 'PostalAddress',
			'addressLocality' => NAP['locality'],
			'addressRegion'   => NAP['region'],
			'addressCountry'  => 'AU',
		),
	);

	$logo = get_theme_file_uri( 'assets/img/email-mark.png' );
	if ( $logo ) {
		$schema['logo'] = array( '@type' => 'ImageObject', 'url' => $logo );
	}
	if ( '' !== NAP['phone_e164'] ) {
		$schema['telephone'] = NAP['phone_e164'];
	}
	if ( '' !== NAP['founded'] ) {
		$schema['foundingDate'] = NAP['founded'];
	}
	if ( '' !== NAP['abn'] ) {
		// schema.org has no Australian business number, so this goes in the
		// generic identifier slot with the scheme named. Digits only here:
		// an identifier is for machines, and the spaced form is for people.
		$schema['identifier'] = array(
			'@type'      => 'PropertyValue',
			'propertyID' => 'ABN',
			'value'      => preg_replace( '/\D/', '', NAP['abn'] ),
		);
	}
	$profiles = profiles();
	if ( $profiles ) {
		$schema['sameAs'] = $profiles;
	}

	echo '<script type="application/ld+json">'
		. wp_json_encode( decoded( $schema ), JSON_UNESCAPED_SLASHES )
		. '</script>' . "\n";
}

/**
 * Question-and-answer pairs for a listing, from its own data.
 *
 * Assembled, not written: the address answers "where", the services answer
 * "what", the price fields answer "how much", the contact details answer
 * "how do I book". A field that is empty simply keeps its question off the
 * list, and fewer than two answers means no FAQ at all -- the template and
 * the schema both read this one function, so what is marked up is exactly
 * what is on the page.
 *
 * Nothing here is a claim. Every answer is a fact the listing already
 * publishes two scrolls up.
 *
 * @return list<array{q: string, a: string}>
 */
/**
 * FAQPage markup for an article, read out of the accordions the article
 * actually renders. The source of truth is the published HTML -- parse it,
 * never a parallel list -- so the markup can only ever describe questions
 * a reader can see and open.
 */
function post_faq_schema( int $id ): ?array {
	$content = (string) get_post_field( 'post_content', $id, 'raw' );
	if ( ! preg_match_all( '/<details class="qanda__item"[^>]*>\s*<summary[^>]*>(.*?)<\/summary>(.*?)<\/details>/s', $content, $m, PREG_SET_ORDER ) ) {
		return null;
	}
	$qs = array();
	foreach ( $m as $hit ) {
		$q = trim( wp_strip_all_tags( $hit[1] ) );
		$a = trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( $hit[2] ) ) ?? '' );
		if ( '' !== $q && '' !== $a ) {
			$qs[] = array(
				'@type'          => 'Question',
				'name'           => $q,
				'acceptedAnswer' => array( '@type' => 'Answer', 'text' => $a ),
			);
		}
	}
	if ( count( $qs ) < 2 ) {
		return null;
	}
	return array(
		'@type'      => 'FAQPage',
		'@id'        => get_permalink( $id ) . '#faq',
		'mainEntity' => $qs,
	);
}

function listing_faq( int $id ): array {
	$name = html_entity_decode( get_the_title( $id ), ENT_QUOTES );
	$out  = array();

	$address = trim( (string) get_field( 'address', $id ) );
	$suburb  = '';
	foreach ( wp_get_post_terms( $id, 'area' ) as $t ) {
		if ( $t->parent ) {
			$suburb = html_entity_decode( $t->name, ENT_QUOTES );
			break;
		}
	}
	if ( '' !== $address ) {
		$out[] = array(
			'q' => sprintf( __( 'Where is %s?', 'oria' ), $name ),
			'a' => $suburb && false === stripos( $address, $suburb )
				? sprintf( __( '%1$s, in %2$s.', 'oria' ), $address, $suburb )
				: $address . '.',
		);
	} elseif ( '' !== $suburb ) {
		$out[] = array(
			'q' => sprintf( __( 'Where is %s?', 'oria' ), $name ),
			'a' => sprintf( __( 'In %s, Perth. Contact the practice for the exact address.', 'oria' ), $suburb ),
		);
	}

	$services = array_filter( array_map( 'trim', array_column( (array) get_field( 'services', $id ), 'name' ) ) );
	if ( count( $services ) >= 2 ) {
		$out[] = array(
			'q' => sprintf( __( 'What does %s offer?', 'oria' ), $name ),
			'a' => implode( ', ', array_slice( $services, 0, 6 ) ) . '.',
		);
	}

	$from = (float) get_field( 'price_from', $id );
	$band = trim( (string) get_field( 'price_band', $id ) );
	if ( $from > 0 ) {
		$out[] = array(
			'q' => sprintf( __( 'How much does %s cost?', 'oria' ), $name ),
			'a' => sprintf( __( 'Listed prices start from $%s. Confirm current prices with the practice.', 'oria' ), number_format_i18n( $from ) ),
		);
	} elseif ( '' !== $band && 'Free' === $band ) {
		$out[] = array(
			'q' => sprintf( __( 'How much does %s cost?', 'oria' ), $name ),
			'a' => __( 'Free or by donation, as listed by the practice.', 'oria' ),
		);
	}

	$phone = trim( (string) get_field( 'phone', $id ) );
	$site  = trim( (string) get_field( 'website', $id ) );
	if ( '' !== $phone || '' !== $site ) {
		$bits = array();
		if ( '' !== $site ) {
			$bits[] = __( 'through their website', 'oria' );
		}
		if ( '' !== $phone ) {
			$bits[] = sprintf( __( 'by phone on %s', 'oria' ), $phone );
		}
		$out[] = array(
			'q' => sprintf( __( 'How do I book with %s?', 'oria' ), $name ),
			/* translators: 1: practice, gym or business, 2: how to book */
			'a' => sprintf( __( 'Directly with the %1$s, %2$s. Oria Haven takes no bookings for it and no commission on them.', 'oria' ), ( function_exists( '\Oria\Theme\words' ) ? (string) ( \Oria\Theme\words( $id )['who'] ?? '' ) : '' ) ?: __( 'practice', 'oria' ), implode( __( ' or ', 'oria' ), $bits ) ),
		);
	}

	/*
	 * The owner's own questions, after the generated ones. An exact match
	 * on the question replaces the generated row -- rewording "How do I
	 * book" should not make the page ask it twice -- and anything else is
	 * appended in the order it was written.
	 */
	foreach ( (array) get_field( 'faq', $id ) as $row ) {
		$q = trim( (string) ( $row['question'] ?? '' ) );
		$a = trim( (string) ( $row['answer'] ?? '' ) );
		if ( '' === $q || '' === $a ) {
			continue;
		}
		$replaced = false;
		foreach ( $out as $i => $existing ) {
			if ( 0 === strcasecmp( $existing['q'], $q ) ) {
				$out[ $i ]['a'] = $a;
				$replaced       = true;
				break;
			}
		}
		if ( ! $replaced ) {
			$out[] = array( 'q' => $q, 'a' => $a );
		}
	}

	return count( $out ) >= 2 ? $out : array();
}

/** The FAQPage node for a listing, or null when the page shows no FAQ. */
function listing_faq_schema( int $id ): ?array {
	$faq = listing_faq( $id );
	if ( ! $faq ) {
		return null;
	}
	return array(
		'@type'      => 'FAQPage',
		'@id'        => get_permalink( $id ) . '#faq',
		'mainEntity' => array_map(
			static fn( array $qa ): array => array(
				'@type'          => 'Question',
				'name'           => $qa['q'],
				'acceptedAnswer' => array(
					'@type' => 'Answer',
					// Plain sentences for the machines: bullets become "- " lines.
					'text'  => trim( (string) preg_replace( '/^\* /m', '- ', str_replace( "\r", '', $qa['a'] ) ) ),
				),
			),
			$faq
		),
	);
}

/**
 * Decode HTML entities on the way into JSON-LD.
 *
 * This file builds and echoes its own blocks rather than going through
 * wpseo_schema_graph, so the decoder registered on that filter never saw
 * them: a listing FAQ answered "Sauna &amp; ice bath" to Google, which has
 * no idea what &amp; is. Everything that becomes JSON-LD goes through here.
 *
 * Only ever decodes. A string with no entity is returned untouched.
 *
 * @param array $data Any structure destined for wp_json_encode().
 * @return array
 */
function decoded( array $data ): array {
	array_walk_recursive(
		$data,
		static function ( &$value ): void {
			if ( ! is_string( $value ) || false === strpos( $value, '&' ) ) {
				return;
			}
			for ( $i = 0; $i < 5; $i++ ) {
				$next = html_entity_decode( $value, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
				if ( $next === $value ) {
					break;
				}
				$value = $next;
			}
		}
	);
	return $data;
}

function output(): void {
	$graph = null;
	if ( is_singular( 'post' ) ) {
		$graph = post_faq_schema( (int) get_the_ID() );
	} elseif ( is_singular( 'listing' ) ) {
		$graph = listing_schema( get_the_ID() );
		$faq   = listing_faq_schema( (int) get_the_ID() );
		if ( $graph && $faq ) {
			/*
			 * One JSON-LD block, with the business and its FAQ as SIBLINGS in
			 * a top-level @graph. They used to be nested ("@graph" inside the
			 * business node), which in JSON-LD makes the FAQ a named graph
			 * belonging to the business -- not a FAQPage most parsers read.
			 */
			$context = $graph['@context'] ?? 'https://schema.org';
			unset( $graph['@context'], $faq['@context'] );
			$graph = array( '@context' => $context, '@graph' => array( $graph, $faq ) );
		}
	} elseif ( is_singular( 'event' ) ) {
		$graph = event_schema( get_the_ID() );
	}
	if ( $graph ) {
		echo '<script type="application/ld+json">'
			. wp_json_encode( decoded( $graph ), JSON_UNESCAPED_SLASHES )
			. '</script>' . "\n";
	}
}

/**
 * What the page rendered, in the order it rendered it.
 *
 * @var list<int>|null
 */
$GLOBALS['oria_schema_list'] = $GLOBALS['oria_schema_list'] ?? null;

/**
 * Let a template say which listings it put on the page.
 *
 * Called by templates that build their own set instead of looping the main
 * query. Without it the ItemList describes whatever the main query happened
 * to hold, which on a facet page is a different ten listings entirely.
 *
 * @param list<int> $ids
 */
function register_list( array $ids ): void {
	$GLOBALS['oria_schema_list'] = array_values( array_map( 'intval', $ids ) );
}

/** The ItemList, emitted late enough to know what the page showed. */
function output_list(): void {
	if ( ! is_tax( array( 'practice', 'specialty', 'area' ) ) && ! is_post_type_archive( 'listing' ) ) {
		return;
	}
	$graph = item_list_schema();
	if ( ! $graph ) {
		return;
	}
	echo '<script type="application/ld+json">'
		. wp_json_encode( decoded( $graph ), JSON_UNESCAPED_SLASHES )
		. '</script>' . "\n";
}

/**
 * The listings on a directory archive, as an ordered ItemList.
 *
 * URL-only ListItems, which is the form Google documents for summary
 * pages: it says "this page is a list, and here is what it points at"
 * without restating each business inline. The full LocalBusiness record
 * lives on the profile the item links to, which is the page we want
 * ranking for the business name anyway.
 *
 * Skipped on thin or empty archives — a one-item list is noise, and on a
 * noindexed combo it is markup nobody will ever read.
 *
 * @return array<string, mixed>|null
 */
function item_list_schema(): ?array {
	/*
	 * What the template rendered, when it told us. Falling back to the main
	 * query is right for every archive that simply loops it -- there the
	 * main query IS the rendered set -- and wrong only for the pages that
	 * build their own, which is exactly what register_list() covers.
	 */
	$listed = $GLOBALS['oria_schema_list'] ?? null;
	$posts  = is_array( $listed ) ? $listed : ( $GLOBALS['wp_query']->posts ?? array() );
	if ( count( $posts ) < 2 ) {
		return null;
	}

	$items = array();
	foreach ( $posts as $post ) {
		$url = get_permalink( $post );
		if ( ! $url ) {
			continue;
		}
		// Counted off the items kept, not the source index: a skipped post
		// used to leave a hole in the positions.
		$items[] = array(
			'@type'    => 'ListItem',
			'position' => count( $items ) + 1,
			'url'      => $url,
			'name'     => wp_specialchars_decode( get_post_field( 'post_title', $post, 'raw' ) ),
		);
	}
	if ( ! $items ) {
		return null;
	}

	$term = get_queried_object();
	$self = $term instanceof \WP_Term ? get_term_link( $term ) : get_post_type_archive_link( 'listing' );

	/*
	 * A facet is its own page and needs its own @id. Keyed on the
	 * queried term alone, the Margaret River and Perth CBD lists both
	 * answered to /practices/spa/#listings.
	 */
	if ( is_string( $self ) && $term instanceof \WP_Term
		&& function_exists( '\Oria\Core\PracticesIndex\facet' ) ) {
		$facet = \Oria\Core\PracticesIndex\facet();
		if ( is_array( $facet ) && ! empty( $facet['slug'] ) ) {
			$self = \Oria\Core\PracticesIndex\category_url( $term )
				. $facet['slug'] . '/';
		}
	}

	return array(
		'@context'        => 'https://schema.org',
		'@type'           => 'ItemList',
		'@id'             => ( is_string( $self ) ? $self : home_url( '/' ) ) . '#listings',
		'itemListOrder'   => 'https://schema.org/ItemListOrderAscending',
		'numberOfItems'   => count( $items ),
		'itemListElement' => $items,
	);
}

/**
 * The narrowest schema.org type this listing can honestly claim.
 *
 * A subtype tells an answer engine what KIND of place this is, where a
 * bare LocalBusiness does not. Only three of the sixteen practice
 * categories map cleanly, and the rest stay LocalBusiness on purpose
 * rather than being approximated.
 *
 * The categories deliberately NOT mapped are the health ones -- allied
 * health, holistic and natural therapies, mind, family. schema.org's
 * nearest types for those sit under MedicalBusiness (MedicalClinic,
 * Physician and friends), and filing a naturopath or a breathwork
 * facilitator under a medical type asserts in machine-readable form
 * exactly the clinical framing this directory refuses to imply in its
 * prose. Australian therapeutic goods advertising rules are why the copy
 * stays clear of it; the structured data has to stay clear of it too, or
 * the disclaimer in llms.txt is worth nothing.
 *
 * Nutrition is left alone for a duller reason: it holds both dietitians
 * and juice bars, so no single type fits.
 */
function business_type( int $id ): string {
	/*
	 * A running club or a swim group is an organisation you join, not a
	 * shopfront. Filing one under its category would have made every
	 * running group an ExerciseGym. SportsOrganization where the activity
	 * is a sport; plain Organization for a walking group or anything else.
	 */
	if ( 'group' === (string) get_post_meta( $id, 'kind', true ) ) {
		$sport = array( 'running-groups', 'ocean-swimming', 'pickleball' );
		$cats  = wp_get_post_terms( $id, 'practice', array( 'fields' => 'slugs' ) );
		return array_intersect( $sport, is_array( $cats ) ? $cats : array() ) ? 'SportsOrganization' : 'Organization';
	}
	if ( in_array( (string) ( function_exists( '\Oria\Core\Primary\of' ) ? \Oria\Core\Primary\of( $id ) : '' ), array( 'pickleball', 'padel', 'rock-climbing', 'horse-riding', 'archery', 'swimming-lessons', 'surf-lessons' ), true ) ) {
		return 'SportsActivityLocation';
	}
	if ( ! function_exists( '\Oria\Core\Primary\of' ) ) {
		return 'LocalBusiness';
	}

	$map = array(
		'spa'     => 'DaySpa',
		'beauty'  => 'BeautySalon',
		'fitness' => 'ExerciseGym',
	);

	return $map[ \Oria\Core\Primary\of( $id ) ] ?? 'LocalBusiness';
}

/** @return array<string, mixed>|null */
function listing_schema( int $id ): ?array {
	$name = get_post_field( 'post_title', $id, 'raw' );
	if ( '' === $name ) {
		return null;
	}

	/*
	 * The suburb is the DEEPEST area term. Since the area tree gained a city
	 * level (city > region > suburb), "the first term with a parent" was
	 * often the region, so addressLocality read "Perth Central" for a West
	 * Perth gym. A listing filed under a region only gets no locality
	 * rather than a region pretending to be one.
	 */
	$suburb = '';
	$depth  = 1;
	foreach ( wp_get_post_terms( $id, 'area' ) as $term ) {
		$d = count( get_ancestors( $term->term_id, 'area', 'taxonomy' ) );
		if ( $d > $depth ) {
			$depth  = $d;
			$suburb = wp_specialchars_decode( $term->name );
		}
	}
	if ( '' === $suburb ) {
		$suburb = \Oria\Core\Seo\address_suburb( $id );
	}

	$out = array(
		'@context' => 'https://schema.org',
		'@type'    => business_type( $id ),
		'@id'      => get_permalink( $id ) . '#business',
		'name'     => wp_specialchars_decode( $name ),
		'url'      => get_permalink( $id ),
	);

	$desc = \Oria\Core\Seo\entity_description( $id );
	if ( '' !== $desc ) {
		$out['description'] = $desc;
	}

	$address = (string) get_field( 'address', $id );
	/*
	 * The address field is written for people and some carry notes --
	 * "9 Leura Ave, Claremont WA 6010 (PROmotion Health; also Applecross &
	 * Wembley rooms)", "Perth WA (venues across the metro)" -- which went
	 * into streetAddress whole. Structured data gets the street alone: the
	 * notes dropped, the postcode moved to its own field, and no street at
	 * all where what is left has no number in it.
	 */
	$street   = trim( (string) preg_replace( array( '/\s*\([^)]*\)/', '/\s*;.*$/s' ), '', $address ) );
	$postcode = preg_match( '/\b(\d{4})\s*$/', $street, $pm ) ? $pm[1] : '';
	$street   = trim( (string) preg_replace( '/,?\s*[A-Za-z .\'-]*\s*\b(WA|VIC|NSW|QLD|SA|TAS|ACT|NT)\s*\d{0,4}\s*$/', '', $street ), " ,\t" );
	if ( ! preg_match( '/\d/', $street ) ) {
		$street = '';
	}
	if ( '' !== $address || '' !== $suburb ) {
		$out['address'] = array_filter(
			array(
				'@type'           => 'PostalAddress',
				'streetAddress'   => $street,
				'postalCode'      => $postcode,
				'addressLocality' => $suburb,
				// The listing's own state: a Melbourne studio is not in WA.
				'addressRegion'   => function_exists( '\Oria\Core\Cities\state_code' ) ? \Oria\Core\Cities\state_code( \Oria\Core\Cities\of_post( (int) $id ) ) : 'WA',
				'addressCountry'  => 'AU',
			)
		);
	}

	$phone = (string) get_field( 'phone', $id );
	if ( '' !== $phone ) {
		$out['telephone'] = $phone;
	}
	$band = (string) get_field( 'price_band', $id );
	// priceRange belongs to LocalBusiness; an Organization has none.
	if ( '' !== $band && ! in_array( $out['@type'], array( 'Organization', 'SportsOrganization' ), true ) ) {
		$out['priceRange'] = $band;
	}
	$site = (string) get_field( 'website', $id );
	if ( '' !== $site ) {
		$out['sameAs'] = array( $site );
	}

	$gallery = array_values( array_filter( array_map( 'intval', (array) ( get_field( 'gallery', $id ) ?: array() ) ) ) );
	if ( $gallery ) {
		$img = wp_get_attachment_image_url( $gallery[0], 'large' );
		if ( $img ) {
			$out['image'] = $img;
		}
	}

	$out = array_merge( $out, reviews_schema( $id ) );

	/*
	 * Named practitioners, where the listing publishes any. This is the
	 * experience-and-expertise signal a wellness listing usually cannot
	 * offer, and only what a visitor can see on the page is marked up.
	 */
	if ( function_exists( 'Oria\Core\Team\schema_for' ) ) {
		$people = Team\schema_for( $id );
		if ( $people ) {
			$out['employee'] = $people;
		}
	}

	return $out;
}

/**
 * Reviews and their aggregate — ours only, never Google's.
 *
 * The file header explains why the Google rating is not marked up: it is
 * licensed data from the Places API and republishing it as our own
 * structured data is not ours to do. First-party reviews are a different
 * thing entirely. A directory publishing what its members said about a
 * third-party business is the case review markup exists for, unlike a
 * business rating itself, and it is the one thing here that can put stars
 * in a search result.
 *
 * Two rules keep it honest:
 *   - only approved reviews collected here, matching what the page shows a
 *     visitor, because markup that disagrees with the page is a penalty
 *     waiting to happen;
 *   - nothing at all below HEADLINE_MIN, which is also the point at which
 *     the page stops showing our rating as the headline.
 *
 * @return array<string, mixed> Merged into the LocalBusiness record.
 */
function reviews_schema( int $id ): array {
	if ( ! function_exists( '\Oria\Core\Reviews\approved' ) ) {
		return array();
	}

	$reviews = \Oria\Core\Reviews\approved( $id );
	if ( count( $reviews ) < \Oria\Core\Reviews\HEADLINE_MIN ) {
		return array();
	}

	$items   = array();
	$ratings = array();

	foreach ( $reviews as $review ) {
		$rating = \Oria\Core\Reviews\rating_of( $review );
		if ( $rating < 1 || $rating > 5 ) {
			continue;
		}
		$ratings[] = $rating;

		$item = array(
			'@type'         => 'Review',
			'reviewRating'  => array(
				'@type'       => 'Rating',
				'ratingValue' => $rating,
				'bestRating'  => 5,
				'worstRating' => 1,
			),
			'author'        => array(
				'@type' => 'Person',
				'name'  => wp_specialchars_decode( (string) $review->comment_author ),
			),
			'datePublished' => mysql2date( 'Y-m-d', (string) $review->comment_date_gmt ),
		);

		$body = trim( (string) $review->comment_content );
		if ( '' !== $body ) {
			$item['reviewBody'] = $body;
		}

		$items[] = $item;
	}

	if ( ! $ratings ) {
		return array();
	}

	return array(
		'aggregateRating' => array(
			'@type'       => 'AggregateRating',
			'ratingValue' => round( array_sum( $ratings ) / count( $ratings ), 1 ),
			'reviewCount' => count( $ratings ),
			'bestRating'  => 5,
			'worstRating' => 1,
		),
		'review'          => $items,
	);
}

/**
 * The picture an event's structured data should carry.
 *
 * Search Console flagged Event markup "missing image". The schema only ever
 * looked at the featured image, while the event page itself falls back to the
 * gallery's lead photo -- so an event could show a picture to a visitor and
 * claim to have none to Google. Same order as the page, then the host
 * listing's own photo, then a branded card drawn on this server.
 *
 * Never a photograph lifted from somewhere else: the card is ours, which is
 * why it is the last resort rather than a scraped image.
 */
function event_image( int $id, string $name, string $suburb, string $start ): string {
	if ( has_post_thumbnail( $id ) ) {
		return (string) get_the_post_thumbnail_url( $id, 'large' );
	}

	$gallery = array_values( array_filter( array_map( 'intval', (array) get_field( 'event_gallery', $id ) ) ) );
	if ( $gallery ) {
		$url = wp_get_attachment_image_url( $gallery[0], 'large' );
		if ( $url ) {
			return (string) $url;
		}
	}

	$listing = (int) get_field( 'listing', $id );
	if ( $listing && has_post_thumbnail( $listing ) ) {
		return (string) get_the_post_thumbnail_url( $listing, 'large' );
	}

	if ( function_exists( '\Oria\Core\Share\generic_card_url' ) ) {
		$ts   = strtotime( $start );
		$meta = trim( ( $ts ? wp_date( 'j F Y', $ts ) : '' ) . ( '' !== $suburb ? ' · ' . $suburb : '' ), ' ·' );
		return \Oria\Core\Share\generic_card_url(
			'event-' . $id,
			array( 'name' => $name, 'meta' => $meta ),
			__( 'Perth wellness event', 'oria' )
		);
	}

	return '';
}

/**
 * A URL for an organiser known only by name.
 *
 * Events gathered by the ingest record who runs them but not their website,
 * and Search Console flagged the result "missing url in organizer". The page
 * the event was found on -- the organiser's own listing on Humanitix or
 * Eventbrite -- is where that organiser publishes it, and the nearest thing
 * to their address this site holds. A Google URL is never an organiser.
 */
function event_organiser_url( int $id ): string {
	foreach ( array( (string) get_post_meta( $id, '_oria_src_url', true ), (string) get_field( 'booking_url', $id ) ) as $url ) {
		$host = (string) wp_parse_url( $url, PHP_URL_HOST );
		if ( '' !== $host && ! preg_match( '/(^|\.)google\./i', $host ) ) {
			return esc_url_raw( $url );
		}
	}
	return '';
}

/** @return array<string, mixed>|null */
function event_schema( int $id ): ?array {
	$start = (string) get_field( 'event_start', $id );
	$name  = get_post_field( 'post_title', $id, 'raw' );
	if ( '' === $start || '' === $name ) {
		return null;
	}

	// Naive local datetimes are Perth times; say so explicitly.
	$iso = static fn( string $dt ): string => str_replace( ' ', 'T', $dt ) . '+08:00';

	/*
	 * The deepest area term is the suburb. Regions have a parent too (the
	 * city), so "the first term with a parent" handed Google "Northern
	 * Suburbs" as the locality of an event in Clarkson.
	 */
	$suburb = '';
	$depth  = -1;
	foreach ( wp_get_post_terms( $id, 'area' ) as $term ) {
		$d = count( get_ancestors( $term->term_id, 'area', 'taxonomy' ) );
		if ( $d > $depth ) {
			$depth  = $d;
			$suburb = wp_specialchars_decode( $term->name );
		}
	}
	/*
	 * Tagged only to a region (11 of 27 events, Oct 2026), the suburb is
	 * often still in the venue line: "Sol Tank Studio, 37 Boranup Ave,
	 * Clarkson, Northern Suburbs". When the line ends with the region's own
	 * name, the part before it is the suburb -- unless it carries a number,
	 * which makes it a street, not a place.
	 */
	$parts = array_values( array_filter( array_map( 'trim', explode( ',', (string) get_field( 'venue', $id ) ) ), 'strlen' ) );
	$n     = count( $parts );
	// The first part is the venue's own name, never a place.
	$place = static fn( string $p ): bool => ! preg_match( '/\d|\bregion\b/i', $p ) && strlen( $p ) > 3;
	if ( $depth < 2 && '' !== $suburb ) {
		if ( $n >= 3 && 0 === strcasecmp( $parts[ $n - 1 ], $suburb ) && $place( $parts[ $n - 2 ] ) ) {
			$suburb = $parts[ $n - 2 ];
		}
	} elseif ( '' === $suburb && $n >= 2 && $place( $parts[ $n - 1 ] ) ) {
		// No area term at all: "John Curtin Gallery, Bentley".
		$suburb = $parts[ $n - 1 ];
	}

	/*
	 * Midnight means the organiser never published a time, not that the
	 * event starts at midnight. Google asks for a bare date in that case;
	 * a bogus 00:00 shows up in results as a 12am start.
	 */
	$has_time = '00:00:00' !== substr( $start, 11 );

	/*
	 * A cancelled or postponed event keeps its markup and changes its
	 * status. Quietly dropping the details is the thing Google warns
	 * against, and somebody who booked is searching for exactly this page.
	 */
	$status     = function_exists( '\Oria\Core\Events\status' ) ? \Oria\Core\Events\status( $id ) : '';
	$status_map = array(
		'cancelled' => 'https://schema.org/EventCancelled',
		'postponed' => 'https://schema.org/EventPostponed',
	);

	$out = array(
		'@context'            => 'https://schema.org',
		'@type'               => 'Event',
		'name'                => wp_specialchars_decode( $name ),
		'url'                 => get_permalink( $id ),
		'startDate'           => $has_time ? $iso( $start ) : substr( $start, 0, 10 ),
		'eventStatus'         => $status_map[ $status ] ?? 'https://schema.org/EventScheduled',
		'eventAttendanceMode' => 'https://schema.org/OfflineEventAttendanceMode',
		'location'            => array_filter(
			array(
				'@type'   => 'Place',
				'name'    => (string) get_field( 'venue', $id ) ?: $suburb,
				'address' => array_filter(
					array(
						'@type'           => 'PostalAddress',
						'addressLocality' => $suburb,
						'addressRegion'   => function_exists( '\Oria\Core\Cities\state_code' ) ? \Oria\Core\Cities\state_code( \Oria\Core\Cities\of_post( (int) $id ) ) : 'WA',
						'addressCountry'  => 'AU',
					)
				),
			)
		),
	);

	$end = (string) get_field( 'event_end', $id );
	if ( '' !== $end ) {
		// Same rule as the start: a time we do not have is not midnight.
		$out['endDate'] = '00:00:00' !== substr( $end, 11 ) ? $iso( $end ) : substr( $end, 0, 10 );
	}

	$desc = wp_trim_words( wp_strip_all_tags( (string) get_field( 'event_description', $id ) ), 40, '…' );
	if ( '' !== $desc ) {
		$out['description'] = $desc;
	}

	$image = event_image( $id, (string) $out['name'], $suburb, $start );
	if ( '' !== $image ) {
		$out['image'] = $image;
	}

	/*
	 * Offers. A free event gets a real Offer priced at 0 rather than only
	 * the isAccessibleForFree flag -- Google wants the numeric offer, and
	 * "free" is a price a person is searching on.
	 */
	$price        = (string) get_field( 'price', $id );
	$availability = 'sold-out' === $status ? 'https://schema.org/SoldOut' : 'https://schema.org/InStock';
	$is_free      = (bool) preg_match( '/free|donation/i', $price );

	if ( preg_match( '/(\d+(?:\.\d+)?)/', $price, $m ) && ! $is_free ) {
		$out['offers'] = array(
			'@type'         => 'Offer',
			'price'         => $m[1],
			'priceCurrency' => 'AUD',
			'url'           => (string) get_field( 'booking_url', $id ) ?: get_permalink( $id ),
			'availability'  => $availability,
		);
	} elseif ( $is_free ) {
		$out['isAccessibleForFree'] = true;
		$out['offers']              = array(
			'@type'         => 'Offer',
			'price'         => '0',
			'priceCurrency' => 'AUD',
			'url'           => (string) get_field( 'booking_url', $id ) ?: get_permalink( $id ),
			'availability'  => $availability,
		);
	}

	$listing = (int) get_field( 'listing', $id );
	$org     = $listing ? get_post_field( 'post_title', $listing, 'raw' ) : (string) get_post_meta( $id, '_oria_organiser', true );
	if ( '' !== $org ) {
		$out['organizer'] = array_filter(
			array(
				'@type' => 'Organization',
				'name'  => wp_specialchars_decode( $org ),
				'url'   => $listing ? get_permalink( $listing ) : event_organiser_url( $id ),
			)
		);
	}
	return $out;
}
