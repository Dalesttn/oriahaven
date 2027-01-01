<?php
/**
 * The couples counselling service and who carries it.
 *
 *   wp eval-file wp-content/plugins/oria-core/tools/couples-counselling-setup.php before|after [apply]
 *
 * before: the service term and the Secret Harbour suburb the batch needs.
 * after:  tags. Only ever adds a term, and leaves claimed listings alone.
 */

$oria_step  = (string) ( $args[0] ?? '' );
$oria_apply = 'apply' === ( $args[1] ?? '' );
$oria_say   = $oria_apply ? '' : 'would ';

if ( 'before' === $oria_step ) {
	$oria_need = array(
		array( 'service', 'couples-counselling', 'Couples counselling', '' ),
		array( 'area', 'secret-harbour', 'Secret Harbour', 'peel' ),
	);
	foreach ( $oria_need as list( $oria_tax, $oria_slug, $oria_name, $oria_parent ) ) {
		if ( get_term_by( 'slug', $oria_slug, $oria_tax ) ) {
			WP_CLI::log( "  exists $oria_slug" );
			continue;
		}
		$oria_p = '' !== $oria_parent ? get_term_by( 'slug', $oria_parent, $oria_tax ) : null;
		if ( '' !== $oria_parent && ! $oria_p ) {
			WP_CLI::error( "no $oria_parent to put $oria_slug under" );
		}
		if ( $oria_apply ) {
			$oria_made = wp_insert_term( $oria_name, $oria_tax, array( 'slug' => $oria_slug, 'parent' => $oria_p ? $oria_p->term_id : 0 ) );
			if ( is_wp_error( $oria_made ) ) {
				WP_CLI::error( $oria_made->get_error_message() );
			}
		}
		WP_CLI::log( "  {$oria_say}create $oria_tax $oria_slug" );
	}
	if ( $oria_apply ) {
		// Aliases and categories for these two services only. A full sync would
		// also rename any other term that has drifted from services.json.
		foreach ( \Oria\Core\Services\vocabulary() as $oria_row ) {
			if ( in_array( $oria_row['slug'], array( 'counselling', 'couples-counselling' ), true ) ) {
				$oria_t = get_term_by( 'slug', $oria_row['slug'], 'service' );
				update_term_meta( $oria_t->term_id, \Oria\Core\Services\META_ALIAS, $oria_row['aliases'] );
				update_term_meta( $oria_t->term_id, 'oria_categories', $oria_row['categories'] );
				WP_CLI::log( '  aliases ' . $oria_row['slug'] );
			}
		}
	}
} elseif ( 'after' === $oria_step ) {
	$oria_tags = array(
		'mindstate-psychology-south-perth'                         => 'counselling',
		'the-hart-centre'                                          => 'counselling',
		'relationships-australia-wa-west-leederville'              => 'counselling',
		'market-street-counselling-fremantle'                      => 'couples-counselling',
		'joondalup-counselling-joondalup'                          => 'couples-counselling',
		'cottesloe-counselling-centre-cottesloe'                   => 'couples-counselling',
		'perth-counselling-psychotherapy-stirling'                 => 'couples-counselling',
		'fremantle-counselling-psychological-services-hamilton-hill' => 'couples-counselling',
	);
	foreach ( $oria_tags as $oria_slug => $oria_svc ) {
		$oria_post = get_page_by_path( $oria_slug, OBJECT, 'listing' );
		if ( ! $oria_post ) {
			WP_CLI::warning( "no listing $oria_slug" );
		} elseif ( 'claimed' === get_post_meta( $oria_post->ID, 'claim_status', true ) ) {
			WP_CLI::log( "  claimed, left alone: $oria_slug" );
		} elseif ( has_term( $oria_svc, 'service', $oria_post ) ) {
			WP_CLI::log( "  has it $oria_slug" );
		} else {
			if ( $oria_apply ) {
				wp_set_object_terms( $oria_post->ID, $oria_svc, 'service', true );
			}
			WP_CLI::log( "  {$oria_say}tag $oria_slug + $oria_svc" );
		}
	}
} else {
	WP_CLI::error( 'say before or after' );
}
WP_CLI::success( $oria_apply ? 'Applied.' : 'Dry run.' );
