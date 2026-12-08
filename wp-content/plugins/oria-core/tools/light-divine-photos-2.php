<?php
/**
 * More Light Divine images, from lightdivine.com.au (Dale has the owner's
 * permission, 8 Dec 2026). Adds to the gallery made by light-divine-photos.php.
 *
 *   wp eval-file wp-content/plugins/oria-core/tools/light-divine-photos-2.php
 *
 * The site holds ~100 images. Almost all are AI-generated scenes of rooms
 * and clients that are not hers, so they are left out: a directory gallery
 * reads as "this is the place". Taken: her second real portrait, and four
 * object-only images (bowls, tarot, crystals) that show the practice
 * without inventing a room or a client. Rerun-safe.
 *
 * @package Oria\Core
 */

use Oria\Core\ListingEditor;

defined( 'ABSPATH' ) || exit;

require_once ABSPATH . 'wp-admin/includes/media.php';
require_once ABSPATH . 'wp-admin/includes/file.php';
require_once ABSPATH . 'wp-admin/includes/image.php';

$post = get_page_by_path( 'light-divine-wellness', OBJECT, 'listing' );
if ( ! $post instanceof WP_Post ) {
	WP_CLI::error( 'No light-divine-wellness listing.' );
}
$id = (int) $post->ID;
if ( get_post_meta( $id, '_oria_ld_photos_2', true ) ) {
	WP_CLI::success( 'Already added: ' . get_post_meta( $id, '_oria_ld_photos_2', true ) );
	return;
}

$base   = 'https://images.squarespace-cdn.com/content/v1/63bf69ca64dbc5620713f4b9/';
$photos = array(
	array( '320d55ad-b1e4-4a73-a3ac-3301f13a1053/Eileen+Cullen.webp', 'light-divine-eileen-cullen', 'Eileen Cullen of Light Divine' ),
	array( 'fd02eba4-4d6d-445d-93ef-605f22959748/spiritual-healer-perth-light-divine.jpg', 'light-divine-singing-bowl', 'A Tibetan singing bowl played during a sound healing session' ),
	array( 'b59b321b-0e78-4d62-9a8f-03bcec022957/Crystal+singing+bowl+with+tuning+forks%2C+amethyst+and+candle+in+a+peaceful+wellness+space', 'light-divine-crystal-bowls', 'Crystal singing bowls and tuning forks for sound healing' ),
	array( 'abaa8383-c2d3-423a-9c05-5dcc5c4db4f2/Tarot+cards+arranged+on+a+table+during+a+reflective+intuitive+reading', 'light-divine-tarot', 'Tarot cards laid out for an intuitive reading' ),
	array( 'e17fc710-3328-435c-841d-e49649886ca8/energy-healing-crystals-light-divine.png', 'light-divine-crystals', 'Amethyst and quartz crystals used in energy healing' ),
);

$ids = array();
foreach ( $photos as list( $path, $slug, $alt ) ) {
	$tmp = download_url( $base . $path . '?format=1500w', 30 );
	if ( is_wp_error( $tmp ) ) {
		WP_CLI::warning( $slug . ': ' . $tmp->get_error_message() );
		continue;
	}
	$mime = (string) wp_get_image_mime( $tmp );
	$ext  = array( 'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp' )[ $mime ] ?? '';
	if ( '' === $ext ) {
		wp_delete_file( $tmp );
		WP_CLI::warning( $slug . ': not an image (' . $mime . ')' );
		continue;
	}
	$att = media_handle_sideload( array( 'name' => $slug . '.' . $ext, 'tmp_name' => $tmp ), $id, $alt );
	if ( is_wp_error( $att ) ) {
		wp_delete_file( $tmp );
		WP_CLI::warning( $slug . ': ' . $att->get_error_message() );
		continue;
	}
	update_post_meta( (int) $att, '_wp_attachment_image_alt', $alt );
	update_post_meta( (int) $att, '_oria_image_source', 'https://www.lightdivine.com.au (owner\'s site; permission given to Dale 8 Dec 2026)' );
	$ids[] = (int) $att;
	WP_CLI::log( "  + {$slug}.{$ext} -> #{$att}" );
}
if ( ! $ids ) {
	WP_CLI::error( 'No images downloaded.' );
}

$have = array_map( 'intval', explode( ',', (string) get_post_meta( $id, '_oria_ld_photos', true ) ) );
$gallery = array_values( array_unique( array_filter( array_merge( $have, $ids ) ) ) );
ListingEditor\write( $id, 'gallery', $gallery );
update_post_meta( $id, '_oria_ld_photos_2', implode( ',', $ids ) );

clean_post_cache( $id );
do_action( 'litespeed_purge_post', $id );
WP_CLI::success( sprintf( 'Gallery now %d images on #%d.', count( $gallery ), $id ) );
