<?php
/**
 * Light Divine's photo: Eileen's own portrait from lightdivine.com.au.
 *
 *   wp eval-file wp-content/plugins/oria-core/tools/light-divine-photos.php
 *
 * Dale asked for images for the listing (8 Dec 2026). The Google section is
 * switched off for this listing (it matched another healer), so Google
 * photos are not an option. Her site has one real photo -- a portrait of
 * Eileen by Rift Photography, used on her home and About pages. The other
 * images there are stock-photo collages cut into diamonds and service
 * icons, so they are left out. Rerun-safe.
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
if ( get_post_meta( $id, '_oria_ld_photos', true ) ) {
	WP_CLI::success( 'Photo already added: ' . get_post_meta( $id, '_oria_ld_photos', true ) );
	return;
}

$src = 'https://images.squarespace-cdn.com/content/v1/63bf69ca64dbc5620713f4b9/79e66bf7-9819-4995-bc49-9f72200d92fe/RiftPhotography-Eileen%27s60th-31.jpg?format=1500w';
$tmp = download_url( $src, 30 );
if ( is_wp_error( $tmp ) ) {
	WP_CLI::error( $tmp->get_error_message() );
}
$att = media_handle_sideload( array( 'name' => 'light-divine-eileen.jpg', 'tmp_name' => $tmp ), $id, 'Eileen, Light Divine' );
if ( is_wp_error( $att ) ) {
	wp_delete_file( $tmp );
	WP_CLI::error( $att->get_error_message() );
}
$att = (int) $att;
update_post_meta( $att, '_wp_attachment_image_alt', 'Eileen, the reiki practitioner and intuitive healer behind Light Divine' );
update_post_meta( $att, '_oria_image_source', 'https://www.lightdivine.com.au/about (owner\'s own photo, by Rift Photography; added 8 Dec 2026)' );

set_post_thumbnail( $id, $att );
ListingEditor\write( $id, 'gallery', array( $att ) );
update_post_meta( $id, '_oria_ld_photos', (string) $att );

clean_post_cache( $id );
do_action( 'litespeed_purge_post', $id );
WP_CLI::success( "Portrait #{$att} is the featured image and gallery for #{$id}." );
