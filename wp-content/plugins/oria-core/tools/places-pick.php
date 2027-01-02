<?php
/**
 * Choose WHICH of a place's Google photos a listing uses, after looking at
 * them. places-download.php takes the first three unseen, which can be a
 * selfie, a logo, stock art or a close-up of a child.
 *
 *   wp eval-file wp-content/plugins/oria-core/tools/places-pick.php <slug> <place_id> <dir>
 *       Saves up to eight candidates to <dir>/<slug>-<n>.jpg plus <slug>.json
 *       (who took each). One Details call and one media call per photo.
 *
 *   wp eval-file wp-content/plugins/oria-core/tools/places-pick.php <slug> <place_id> <dir> 1,3
 *       Pins the place and gives the listing photos 1 and 3, in that order,
 *       with the photographers' credits. No Google calls.
 *
 * Never touches a listing that is claimed or already has images.
 *
 * @package Oria\Core
 */

use Oria\Core\Places;

defined( 'ABSPATH' ) || exit;

$slug = sanitize_title( (string) ( $args[0] ?? '' ) );
$pid  = trim( (string) ( $args[1] ?? '' ) );
$dir  = rtrim( (string) ( $args[2] ?? '' ), '/' );
$post = '' !== $slug ? get_page_by_path( $slug, OBJECT, 'listing' ) : null;
if ( ! $post instanceof WP_Post || ! preg_match( '/^[A-Za-z0-9_-]{10,}$/', $pid ) || ! is_dir( $dir ) ) {
	WP_CLI::error( 'Usage: places-pick.php <slug> <place_id> <dir> [n,n,n]' );
}
$id = (int) $post->ID;

if ( ! isset( $args[3] ) ) {
	$head  = array( 'X-Goog-Api-Key' => Places\server_key() );
	$r     = wp_remote_get( 'https://places.googleapis.com/v1/places/' . $pid, array( 'timeout' => 15, 'headers' => $head + array( 'X-Goog-FieldMask' => 'displayName,photos' ) ) );
	$place = Places\decode( $r );
	if ( null === $place ) {
		WP_CLI::error( 'Google did not return that place.' );
	}
	$out = array();
	foreach ( array_slice( (array) ( $place['photos'] ?? array() ), 0, 8 ) as $i => $p ) {
		$m = wp_remote_get( add_query_arg( 'maxWidthPx', 1600, sprintf( Places\MEDIA_URL, $p['name'] ) ), array( 'timeout' => 25, 'headers' => $head ) );
		if ( 200 !== (int) wp_remote_retrieve_response_code( $m ) ) {
			continue;
		}
		file_put_contents( "$dir/$slug-$i.jpg", wp_remote_retrieve_body( $m ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		$by    = $p['authorAttributions'][0] ?? array();
		$out[] = array( 'i' => $i, 'by' => (string) ( $by['displayName'] ?? '' ), 'uri' => (string) ( $by['uri'] ?? '' ) );
		WP_CLI::log( "  $i  " . ( $by['displayName'] ?? '?' ) );
	}
	file_put_contents( "$dir/$slug.json", wp_json_encode( array( 'pid' => $pid, 'name' => $place['displayName']['text'] ?? '', 'photos' => $out ) ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	WP_CLI::success( count( $out ) . ' candidates saved. Look at them, then run again with the numbers to use.' );
	return;
}

if ( has_post_thumbnail( $id ) || get_post_meta( $id, 'gallery', true ) || Places\local_photos( $id )['full'] || (int) get_post_meta( $id, 'claimed_by', true ) ) {
	WP_CLI::error( "$slug has images or an owner -- left alone." );
}
$info = json_decode( (string) file_get_contents( "$dir/$slug.json" ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions
if ( ( $info['pid'] ?? '' ) !== $pid ) {
	WP_CLI::error( 'The saved candidates are for a different place.' );
}
$by    = array_column( $info['photos'], null, 'i' );
$up    = wp_upload_dir();
$store = trailingslashit( $up['basedir'] ) . Places\PHOTO_DIR;
wp_mkdir_p( $store );
$files = array();
$attr  = array();
foreach ( array_slice( array_map( 'intval', explode( ',', (string) $args[3] ) ), 0, Places\MAX_PHOTOS ) as $n => $i ) {
	$pair = array();
	foreach ( array( Places\FULL_WIDTH => '', Places\CARD_WIDTH => '-sm' ) as $w => $suffix ) {
		$ed = wp_get_image_editor( "$dir/$slug-$i.jpg" );
		if ( is_wp_error( $ed ) || ! isset( $by[ $i ] ) ) {
			WP_CLI::error( "Photo $i is not among the candidates." );
		}
		$ed->resize( $w, null );
		$ed->set_quality( 80 );
		$saved = $ed->save( "$store/$id-" . ( $n + 1 ) . "$suffix.webp", 'image/webp' );
		if ( is_wp_error( $saved ) ) {
			WP_CLI::error( $saved->get_error_message() );
		}
		$pair[] = basename( (string) $saved['path'] );
	}
	$files[] = $pair;
	if ( '' !== $by[ $i ]['by'] ) {
		$attr[ $by[ $i ]['by'] ] = array( 'name' => $by[ $i ]['by'], 'uri' => $by[ $i ]['uri'] );
	}
}
update_field( 'google_place_id', $pid, $id );
update_post_meta( $id, '_oria_places_ok', '1' );
delete_post_meta( $id, Places\META_CACHE );
delete_transient( 'oria_places_backoff_' . $id );
update_post_meta( $id, Places\META_LOCAL, array( 'files' => $files, 'attributions' => array_values( $attr ), 'place_name' => (string) $info['name'], 'at' => time() ) );
clean_post_cache( $id );
WP_CLI::success( sprintf( '%s: %d photo(s).', $slug, count( $files ) ) );
