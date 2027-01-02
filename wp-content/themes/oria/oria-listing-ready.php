<?php
/**
 * /listing-ready/ -- where the emailed links land (Oria\Core\AutoList).
 *
 * One page, three jobs: confirm an email address, confirm a claim, or look
 * over a listing drafted from the owner's website. Every change is a button
 * here rather than the link itself, because mail scanners open links.
 *
 * Private, never cached, never indexed.
 *
 * @package Oria
 */

declare(strict_types=1);

use Oria\Core\AutoList as Auto;
use Oria\Core\ListingEditor as Ed;

$oria_css = '/assets/css/listing-ready.css';
wp_enqueue_style( 'oria-listing-ready', get_template_directory_uri() . $oria_css, array(), (string) filemtime( get_template_directory() . $oria_css ) );

// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display state only.
$oria_done = sanitize_key( (string) wp_unslash( $_GET['done'] ?? '' ) );
$oria_h    = Auto\held();
$oria_says = array(
	'reading'    => array( __( 'We are putting your listing together', 'oria' ), __( 'Thanks, your email is confirmed. We will put the listing together from your website and email you a private link to check it, usually within 24 hours. You can close this page.', 'oria' ) ),
	'paid'       => array( __( 'Thank you, that is paid', 'oria' ), __( 'Stripe emails you the receipt. We start on your listing now, and our next email tells you what happens next. You can close this page.', 'oria' ) ),
	'approved'   => array( __( 'Approved, thank you', 'oria' ), __( 'We will have a quick last look and publish it, usually within 24 hours. You will get an email the moment it is live.', 'oria' ) ),
	'live'       => array( __( 'Your listing is live', 'oria' ), __( 'Thank you. We have emailed you the link, and how to sign in and change anything later.', 'oria' ) ),
	'declined'   => array( __( 'No problem', 'oria' ), __( 'We have taken the draft down and deleted the photos we copied. Nothing was ever public. You are welcome back any time.', 'oria' ) ),
	'claimed'    => array( __( 'The listing is yours', 'oria' ), __( 'We have emailed you how to sign in. From there you can change the details, photos, prices and booking link whenever you like.', 'oria' ) ),
	'claimqueue' => array( __( 'Your claim is with us', 'oria' ), __( 'We already list this business, so we have treated this as a claim on that listing. A person will check it and email you, usually within two working days.', 'oria' ) ),
	'owned'      => array( __( 'This business already has an owner here', 'oria' ), __( 'Somebody has already claimed this listing, so we have not changed anything. We have been told, and if it should be yours, reply to the email we sent you.', 'oria' ) ),
	'resent'     => array( __( 'Check your email', 'oria' ), __( 'We have sent a fresh link to the address on the listing.', 'oria' ) ),
	'expired'    => array( __( 'That link has already been used or has expired', 'oria' ), __( 'If you were signing up, fill in the form again and we will send a fresh link. If you have an account, sign in to see your listing.', 'oria' ) ),
);

$oria_form = static function ( string $do ) use ( $oria_h ): void {
	?>
	<input type="hidden" name="action" value="oria_ready">
	<input type="hidden" name="do" value="<?php echo esc_attr( $do ); ?>">
	<input type="hidden" name="key" value="<?php echo esc_attr( Auto\form_key( $oria_h ) ); ?>">
	<?php
};
$oria_to = admin_url( 'admin-post.php' );

$oria_id     = 'r' === $oria_h['kind'] ? $oria_h['id'] : 0;
$oria_open   = $oria_id && 'pending' === get_post_status( $oria_id ) && in_array( Auto\state( $oria_id ), array( 'ready', 'changes' ), true );
$oria_review = $oria_open && $oria_h['live'];

get_header();
?>
<section class="wrap lready">

<?php if ( isset( $oria_says[ $oria_done ] ) && ! ( 'expired' === $oria_done && $oria_open ) ) : ?>

	<div class="lready__say">
		<h1 class="h2"><?php echo esc_html( $oria_says[ $oria_done ][0] ); ?></h1>
		<p><?php echo esc_html( $oria_says[ $oria_done ][1] ); ?></p>
		<?php if ( 'claimed' === $oria_done || 'expired' === $oria_done ) : ?>
			<p><a class="btn btn--dark" href="<?php echo esc_url( \Oria\Core\MyOria\url( 'login' ) ); ?>"><?php esc_html_e( 'Sign in', 'oria' ); ?></a></p>
		<?php endif; ?>
	</div>

<?php elseif ( 'c' === $oria_h['kind'] && $oria_h['live'] ) : ?>

	<div class="lready__say">
		<h1 class="h2"><?php esc_html_e( 'Confirm your email address', 'oria' ); ?></h1>
		<p><?php esc_html_e( 'Press the button to confirm this address is yours, and we will get started.', 'oria' ); ?></p>
		<form method="post" action="<?php echo esc_url( $oria_to ); ?>">
			<?php $oria_form( 'confirm' ); ?>
			<button class="btn btn--dark" type="submit"><?php esc_html_e( 'Confirm my email', 'oria' ); ?></button>
		</form>
	</div>

<?php elseif ( 'k' === $oria_h['kind'] && $oria_h['live'] ) : ?>

	<?php $oria_name = Auto\plain_title( (int) get_post_meta( $oria_h['id'], '_listing_id', true ) ); ?>
	<div class="lready__say">
		<h1 class="h2"><?php echo esc_html( sprintf( /* translators: %s: practice */ __( 'Claim %s', 'oria' ), $oria_name ) ); ?></h1>
		<p><?php esc_html_e( 'Press the button and the listing is yours to manage. It is free, and there is no card to enter.', 'oria' ); ?></p>
		<form method="post" action="<?php echo esc_url( $oria_to ); ?>">
			<?php $oria_form( 'confirm' ); ?>
			<button class="btn btn--dark" type="submit"><?php esc_html_e( 'Confirm my claim', 'oria' ); ?></button>
		</form>
	</div>

<?php elseif ( $oria_open && ! $oria_review ) : ?>

	<div class="lready__say">
		<h1 class="h2"><?php esc_html_e( 'This link has expired', 'oria' ); ?></h1>
		<p><?php esc_html_e( 'Your listing is still here. We can email a fresh link to the same address.', 'oria' ); ?></p>
		<form method="post" action="<?php echo esc_url( $oria_to ); ?>">
			<?php $oria_form( 'resend' ); ?>
			<button class="btn btn--dark" type="submit"><?php esc_html_e( 'Email me a new link', 'oria' ); ?></button>
		</form>
	</div>

<?php elseif ( $oria_review ) : ?>

	<?php
	$oria_get   = static fn( string $k ) => Ed\value( $oria_id, $k );
	$oria_cat   = (string) $oria_get( 'practice_cat' );
	$oria_sub   = (string) $oria_get( 'suburb' );
	$oria_pics  = array_filter( array_map( static fn( $x ): int => (int) ( is_array( $x ) ? ( $x['ID'] ?? 0 ) : $x ), (array) ( $oria_get( 'gallery' ) ?: array() ) ) );
	$oria_body  = (string) get_post_field( 'post_content', $oria_id );
	$oria_intro = (string) get_post_field( 'post_excerpt', $oria_id );
	$oria_names = array_filter( array_map( static fn( $r ): string => (string) ( is_array( $r ) ? ( $r['name'] ?? '' ) : '' ), (array) ( $oria_get( 'services' ) ?: array() ) ) );
	$oria_hours = array_filter( array_map( static fn( $r ): string => is_array( $r ) ? trim( ( $r['days'] ?? '' ) . ': ' . ( $r['hours'] ?? '' ), ': ' ) : '', (array) ( $oria_get( 'opening_hours' ) ?: array() ) ) );
	$oria_price = (string) $oria_get( 'price_from' );
	$oria_facts = array(
		__( 'Address', 'oria' )      => (string) $oria_get( 'address' ),
		__( 'Phone', 'oria' )        => (string) $oria_get( 'phone' ),
		__( 'Email', 'oria' )        => (string) $oria_get( 'email' ),
		__( 'Website', 'oria' )      => (string) $oria_get( 'website' ),
		__( 'Booking link', 'oria' ) => (string) $oria_get( 'booking_url' ),
		__( 'Prices from', 'oria' )  => '' !== $oria_price ? '$' . ltrim( $oria_price, '$' ) : '',
		__( 'Opening hours', 'oria' ) => implode( "\n", $oria_hours ),
		__( 'Services', 'oria' )     => implode( ', ', $oria_names ),
	);
	$oria_blank = array_keys( array_filter( $oria_facts, static fn( string $v ): bool => '' === $v ) );
	?>
	<header class="lready__head">
		<h1 class="h2"><?php echo esc_html( Auto\plain_title( $oria_id ) ); ?></h1>
		<p><?php esc_html_e( 'We put this together from your website. Please check it is right. Only you can see it until you approve it.', 'oria' ); ?></p>
		<p><a href="<?php echo esc_url( Auto\preview_url( $oria_id ) ); ?>"><?php esc_html_e( 'See the full page as visitors will see it', 'oria' ); ?></a></p>
	</header>

	<?php if ( 'needs' === $oria_done ) : ?>
		<p class="lready__err" role="alert"><?php esc_html_e( 'Please choose a category and a suburb, then approve it.', 'oria' ); ?></p>
	<?php endif; ?>

	<form class="lready__form" id="lready-approve" method="post" action="<?php echo esc_url( $oria_to ); ?>">
		<?php $oria_form( 'approve' ); ?>

		<div class="lready__two">
			<?php
			foreach ( array(
				array( 'practice_cat', __( 'Category', 'oria' ), __( 'Choose a category', 'oria' ), Auto\categories(), $oria_cat ),
				array( 'suburb', __( 'Suburb', 'oria' ), __( 'Choose your suburb', 'oria' ), Auto\suburbs(), $oria_sub ),
			) as list( $oria_n, $oria_label, $oria_first, $oria_opts, $oria_now ) ) :
				?>
				<label class="field"><span class="field__label"><?php echo esc_html( $oria_label ); ?></span>
					<select class="input" name="<?php echo esc_attr( $oria_n ); ?>" required>
						<option value=""><?php echo esc_html( $oria_first ); ?></option>
						<?php foreach ( $oria_opts as $oria_slug => $oria_text ) : ?>
							<option value="<?php echo esc_attr( (string) $oria_slug ); ?>"<?php selected( $oria_now, (string) $oria_slug ); ?>><?php echo esc_html( $oria_text ); ?></option>
						<?php endforeach; ?>
					</select></label>
			<?php endforeach; ?>
		</div>

		<?php if ( '' !== $oria_intro . $oria_body ) : ?>
			<section class="lready__sec">
				<h2 class="h4"><?php esc_html_e( 'Description', 'oria' ); ?></h2>
				<p><?php echo esc_html( $oria_intro ); ?></p>
				<?php echo wp_kses_post( $oria_body ); ?>
			</section>
		<?php endif; ?>

		<section class="lready__sec">
			<h2 class="h4"><?php esc_html_e( 'Details', 'oria' ); ?></h2>
			<dl class="lready__facts">
				<?php foreach ( array_filter( $oria_facts ) as $oria_label => $oria_text ) : ?>
					<div><dt><?php echo esc_html( $oria_label ); ?></dt><dd><?php echo nl2br( esc_html( $oria_text ) ); ?></dd></div>
				<?php endforeach; ?>
			</dl>
			<?php if ( $oria_blank ) : ?>
				<p class="lready__blank"><?php echo esc_html( sprintf( /* translators: %s: list of missing details */ __( 'Not found on your website, so left blank: %s. You can add these now or later.', 'oria' ), strtolower( implode( ', ', $oria_blank ) ) ) ); ?></p>
			<?php endif; ?>
		</section>

		<?php if ( $oria_pics ) : ?>
			<fieldset class="lready__sec">
				<legend><h2 class="h4"><?php esc_html_e( 'Photos', 'oria' ); ?></h2></legend>
				<p><?php esc_html_e( 'Untick any you would rather not use. The first one leads.', 'oria' ); ?></p>
				<div class="lready__pics">
					<?php foreach ( $oria_pics as $oria_n => $oria_pic ) : ?>
						<label class="lready__pic">
							<?php echo wp_get_attachment_image( $oria_pic, 'medium_large' ); ?>
							<span><input type="checkbox" name="photos[]" value="<?php echo (int) $oria_pic; ?>" checked> <?php esc_html_e( 'Use this photo', 'oria' ); ?></span>
						</label>
					<?php endforeach; ?>
				</div>
			</fieldset>
		<?php endif; ?>
	</form>

	<div class="lready__acts">
		<button class="btn btn--dark" type="submit" form="lready-approve"><?php esc_html_e( 'Approve my listing', 'oria' ); ?></button>
		<form method="post" action="<?php echo esc_url( $oria_to ); ?>">
			<?php $oria_form( 'changes' ); ?>
			<button class="btn btn--ghost" type="submit"><?php esc_html_e( 'Make changes', 'oria' ); ?></button>
		</form>
		<details class="lready__no">
			<summary><?php esc_html_e( 'Not for me', 'oria' ); ?></summary>
			<form method="post" action="<?php echo esc_url( $oria_to ); ?>">
				<?php $oria_form( 'decline' ); ?>
				<p><?php esc_html_e( 'We will remove the draft and delete the photos we copied. Nothing will be published.', 'oria' ); ?></p>
				<button class="btn btn--ghost btn--sm" type="submit"><?php esc_html_e( 'Remove my draft listing', 'oria' ); ?></button>
			</form>
		</details>
	</div>
	<p class="lready__small"><?php echo esc_html( Auto\publishes() ? __( 'Approving puts the listing live straight away. You can change it at any time.', 'oria' ) : __( 'After you approve it we have a last look, then publish it, usually within 24 hours. You can change it at any time.', 'oria' ) ); ?></p>

<?php else : ?>

	<div class="lready__say">
		<h1 class="h2"><?php echo esc_html( $oria_says['expired'][0] ); ?></h1>
		<p><?php echo esc_html( $oria_says['expired'][1] ); ?></p>
		<p class="lready__pair">
			<a class="btn btn--dark" href="<?php echo esc_url( home_url( '/list-your-practice/' ) ); ?>"><?php esc_html_e( 'List your practice', 'oria' ); ?></a>
			<a class="btn btn--ghost" href="<?php echo esc_url( \Oria\Core\MyOria\url( 'login' ) ); ?>"><?php esc_html_e( 'Sign in', 'oria' ); ?></a>
		</p>
	</div>

<?php endif; ?>
</section>
<?php
get_footer();
