<?php
/**
 * Give imported listings their venue's own photos, from files on the server.
 *
 *   wp eval-file wp-content/plugins/oria-core/tools/venue-photos.php <data file> <dir>         (dry run)
 *   wp eval-file wp-content/plugins/oria-core/tools/venue-photos.php <data file> <dir> apply   (write)
 *
 * The first photo becomes the card image, all of them the gallery. Never
 * touches a listing that already has an image, or one that has been claimed.
 * Where each photo came from is kept in _oria_image_source.
 *
 * @package Oria\Core
 */

defined( 'ABSPATH' ) || exit;

require_once ABSPATH . 'wp-admin/includes/media.php';
require_once ABSPATH . 'wp-admin/includes/file.php';
require_once ABSPATH . 'wp-admin/includes/image.php';

$name  = sanitize_key( (string) ( $args[0] ?? '' ) );
$dir   = rtrim( (string) ( $args[1] ?? '' ), '/' );
$apply = 'apply' === (string) ( $args[2] ?? '' );
$file  = ORIA_CORE_DIR . 'data/images/' . $name . '.json';
if ( '' === $name || ! is_readable( $file ) || ! is_dir( $dir ) ) {
	WP_CLI::error( 'Usage: venue-photos.php <data file> <dir> [apply]' );
}
$data = json_decode( (string) file_get_contents( $file ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions
$set  = 0;
$kept = 0;
$bad  = 0;
foreach ( (array) $data['listings'] as $row ) {
	$found = get_posts(
		array(
			'post_type'   => 'listing',
			'post_status' => array( 'draft', 'publish' ),
			'title'       => $row['name'],
			'numberposts' => 2,
			'meta_key'    => \Oria\Core\Sources\BATCH, // phpcs:ignore WordPress.DB.SlowDBQuery
			'meta_value'  => $data['batch'], // phpcs:ignore WordPress.DB.SlowDBQuery
		)
	);
	if ( 1 !== count( $found ) ) {
		WP_CLI::warning( $row['name'] . ': expected one listing from the batch, found ' . count( $found ) );
		++$bad;
		continue;
	}
	$id = (int) $found[0]->ID;
	if ( has_post_thumbnail( $id ) || get_post_meta( $id, 'gallery', true ) || 'unclaimed' !== (string) get_post_meta( $id, 'claim_status', true ) ) {
		WP_CLI::log( '  = ' . $row['name'] . ': has images or an owner -- left alone' );
		++$kept;
		continue;
	}
	$ids = array();
	foreach ( (array) $row['photos'] as $p ) {
		$path = $dir . '/' . basename( (string) $p['file'] );
		if ( ! is_readable( $path ) || ! wp_get_image_mime( $path ) ) {
			WP_CLI::warning( $row['name'] . ': missing ' . $p['file'] );
			++$bad;
			continue;
		}
		if ( ! $apply ) {
			$ids[] = 0;
			continue;
		}
		$tmp = wp_tempnam( (string) $p['file'] );
		copy( $path, $tmp );
		$att = media_handle_sideload( array( 'name' => basename( $path ), 'tmp_name' => $tmp ), $id, (string) $p['alt'] );
		if ( is_wp_error( $att ) ) {
			wp_delete_file( $tmp );
			WP_CLI::warning( $row['name'] . ': ' . $att->get_error_message() );
			++$bad;
			continue;
		}
		update_post_meta( (int) $att, '_wp_attachment_image_alt', (string) $p['alt'] );
		update_post_meta( (int) $att, '_oria_image_source', esc_url_raw( (string) $p['page'] ) );
		wp_update_post( array( 'ID' => (int) $att, 'post_excerpt' => 'Photo: ' . $row['name'] ) );
		$ids[] = (int) $att;
	}
	if ( $apply && $ids ) {
		set_post_thumbnail( $id, $ids[0] );
		\Oria\Core\ListingEditor\write( $id, 'gallery', $ids );
		clean_post_cache( $id );
	}
	WP_CLI::log( sprintf( '  + %s: %d photo(s)', $row['name'], count( $ids ) ) );
	++$set;
}
WP_CLI::success( sprintf( '%s: %d listing(s) given photos, %d left alone, %d problem(s).', $apply ? 'Applied' : 'Dry run', $set, $kept, $bad ) );
