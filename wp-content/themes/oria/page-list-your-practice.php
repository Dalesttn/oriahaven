<?php
/**
 * /list-your-practice/ — self-service signup: the details of a free
 * listing plus an account, submitted in one go. The listing arrives
 * pending (approved within 24 hours); the account works immediately.
 */

declare(strict_types=1);

get_header();

// phpcs:disable WordPress.Security.NonceVerification.Recommended -- display state only.
$oria_done   = isset( $_GET['signup'] ) && 'done' === $_GET['signup'];
$oria_check  = isset( $_GET['signup'] ) && 'check' === $_GET['signup'];
$oria_errors = array_filter( explode( ',', sanitize_text_field( wp_unslash( (string) ( $_GET['e'] ?? '' ) ) ) ) );
$oria_key    = sanitize_key( (string) ( $_GET['k'] ?? '' ) );
// phpcs:enable
$oria_old = $oria_key ? (array) get_transient( 'oria_signup_' . $oria_key ) : array();
$oria_v   = static fn( string $k ): string => esc_attr( (string) ( $oria_old[ $k ] ?? '' ) );
// The short form that drafts the listing from their website (Oria\Core\AutoList).
$oria_auto = function_exists( '\Oria\Core\AutoList\on' ) && \Oria\Core\AutoList\on();

// A new listing costs a one-off fee (Oria\Core\SignupFee); claiming one we already have is free.
$oria_fee  = function_exists( '\Oria\Core\SignupFee\on' ) && \Oria\Core\SignupFee\on() ? \Oria\Core\SignupFee\price() : '';

$oria_error_text = array(
	'expired'        => __( 'The form sat open too long — please submit it again.', 'oria' ),
	'spam'           => __( "That submission looked automated. If you're human, try once more a little slower.", 'oria' ),
	'name'           => __( 'Practice name is required.', 'oria' ),
	'category'       => __( 'Pick the practice category that fits best.', 'oria' ),
	'suburb'         => __( 'Pick your suburb.', 'oria' ),
	'description'    => __( 'Tell people a little more about the practice — a couple of sentences at least.', 'oria' ),
	'public_email'   => __( "The practice's public email doesn't look like an email address.", 'oria' ),
	'price_band'     => __( 'Pick a price band from the list.', 'oria' ),
	'format'         => __( 'Pick a format from the list.', 'oria' ),
	'account_name'   => __( 'Your name is required for the account.', 'oria' ),
	'account_email'  => __( "Your account email doesn't look like an email address.", 'oria' ),
	'account_email_free' => __( "Please sign up with your business email address (for example you@yourpractice.com.au). We don't accept Gmail, Outlook, Hotmail, Yahoo or iCloud addresses for listings.", 'oria' ),
	'account_email_free_signed_in' => __( "You're signed in with a personal email address. Listings need a business email: change your account email to one at your practice's domain in My Oria, then submit again.", 'oria' ),
	'account_exists' => __( 'There\'s already an account with that email — log in instead, or use the claim form if your practice is already listed.', 'oria' ),
	'authorised'     => __( 'Please confirm you\'re authorised to manage this practice.', 'oria' ),
	'photo_count'    => __( 'Up to four photos on the free plan.', 'oria' ),
	'photo_size'     => __( 'Each photo must be under 5MB.', 'oria' ),
	'photo_type'     => __( 'Photos must be image files — JPEG, PNG or WebP.', 'oria' ),
	'photo_upload'   => __( 'One of the photos failed to upload — please try again.', 'oria' ),
	'website'        => __( "That website address doesn't look right. Use something like yourpractice.com.au, or leave it blank.", 'oria' ),
	'server'         => __( 'Something went wrong on our side — please try again in a minute.', 'oria' ),
	'account_email_domain' => __( "That email address can't receive mail (or is a temporary inbox). Please use an address you check — it's where your listing updates and enquiries go.", 'oria' ),
	'throttled'      => __( 'Too many sign-ups from here just now. Please try again in an hour.', 'oria' ),
	'link'           => __( 'That confirmation link has expired or was already used. Fill in the form again and we\'ll send a fresh one.', 'oria' ),
);

$oria_practices = get_terms( array( 'taxonomy' => 'practice', 'hide_empty' => false ) );
$oria_practices = is_wp_error( $oria_practices ) ? array() : $oria_practices;
$oria_regions   = \Oria\Core\Taxonomies\regions();
$oria_regions   = is_wp_error( $oria_regions ) ? array() : $oria_regions;
?>

<section class="wrap pagehead">
	<nav class="crumbs" aria-label="<?php esc_attr_e( 'Breadcrumb', 'oria' ); ?>">
		<a href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php esc_html_e( 'Home', 'oria' ); ?></a>
		<span aria-hidden="true">/</span><span><?php esc_html_e( 'List your practice', 'oria' ); ?></span>
	</nav>
	<div style="margin-top:1rem;max-width:56rem">
		<span class="micro"><?php echo esc_html( $oria_fee ? sprintf( /* translators: %s: price */ __( '%s once, including GST', 'oria' ), $oria_fee ) : __( 'Free listing, two minutes', 'oria' ) ); ?></span>
		<h1 class="h1 pagehead__title"><?php esc_html_e( 'List your practice', 'oria' ); ?></h1>
		<p class="lede pagehead__lede"><?php echo esc_html( $oria_fee ? sprintf( $oria_auto ? /* translators: %s: price */ __( 'Tell us your business name, website and email. We put your listing together from your website and send it to you to check. You approve it or change it, and we publish it. It costs %s including GST, paid once. No subscription.', 'oria' ) : /* translators: %s: price */ __( 'Tell us who you are, pay %s including GST once, and build your profile in your own dashboard whenever suits. No subscription.', 'oria' ), $oria_fee ) : ( $oria_auto ? __( 'Tell us your business name, website and email. We put your listing together from your website and send it to you to check. You approve it, change it, or say no. Free, and it stays free.', 'oria' ) : __( 'Four answers and you are in. We email you a password, and you build the rest of the profile in your own dashboard — category, suburb, address, services, prices, hours and photos — a bit at a time, whenever suits. Free, and it stays free.', 'oria' ) ) ); ?></p>
		<?php if ( $oria_fee ) : ?>
			<p style="margin-top:.9rem;max-width:56ch"><?php esc_html_e( 'Already on Oria Haven? Do not pay again.', 'oria' ); ?> <a href="<?php echo esc_url( home_url( '/claim/' ) ); ?>"><?php esc_html_e( 'Claiming your listing is free', 'oria' ); ?></a>.</p>
		<?php endif; ?>
		<p style="margin-top:.9rem;max-width:56ch;color:var(--text-soft)"><?php esc_html_e( 'Listed practices receive enquiries two ways: straight from your profile, and through our matching service — when a visitor tells us what they\'re after, we introduce them to up to three practices that fit. Enquiries land in your inbox with the person\'s details, ready to reply. We never take a cut of bookings.', 'oria' ); ?></p>
		<p style="margin-top:.9rem"><a href="#plans"><?php esc_html_e( 'See what a listing costs', 'oria' ); ?> &darr;</a></p>
	</div>
</section>


<?php
/*
 * What a listing costs, read from the tier registry rather than typed here.
 * A price hard-coded into a template is a price that goes stale the first
 * time somebody changes the plan and forgets this page exists.
 */
$oria_paid_p = function_exists( '\Oria\Core\Tiers\tier' ) ? \Oria\Core\Tiers\PRICES[ \Oria\Core\Tiers\FEATURED ] : 30;
$oria_plans = array(
	array(
		'name'  => $oria_fee ? __( 'Standard listing', 'oria' ) : __( 'Free', 'oria' ),
		'price' => $oria_fee ?: __( '$0', 'oria' ),
		'note'  => $oria_fee ? __( 'once, including GST', 'oria' ) : __( 'forever, no card', 'oria' ),
		'lines' => array(
			__( 'Your listing in the directory, its category and your suburb', 'oria' ),
			__( 'Edit every detail yourself, any time', 'oria' ),
			__( 'Address, phone, email, website and booking link', 'oria' ),
			__( 'Your services, prices, timetable and opening hours', 'oria' ),
			__( 'Up to ten photos and four practitioner profiles', 'oria' ),
			__( 'A current offer, Instagram and Facebook', 'oria' ),
			__( 'Performance stats -- views, clicks, calls and enquiries', 'oria' ),
			__( 'Enquiries straight to your inbox, and introductions from our matching service', 'oria' ),
		),
	),
	array(
		'name'  => __( 'Featured', 'oria' ),
		'price' => '$' . $oria_paid_p,
		'note'  => __( 'per month', 'oria' ),
		'lines' => array(
			$oria_fee ? __( 'Everything in Standard, plus:', 'oria' ) : __( 'Everything in Free, plus:', 'oria' ),
			__( 'Featured placement in your category and on the home page', 'oria' ),
			__( 'A Featured badge on your listing', 'oria' ),
			__( "Publish your workshops and events on What's On", 'oria' ),
			__( 'Unlimited photos', 'oria' ),
		),
	),
);
?>

<section class="wrap section section--top-flush">
	<?php if ( $oria_check ) : ?>
		<div class="card" style="max-width:44rem"><div class="card__body">
			<h2 class="h3"><?php esc_html_e( 'Check your email to finish', 'oria' ); ?></h2>
			<p style="margin-top:.6rem;color:var(--text-soft)"><?php echo esc_html( $oria_auto ? __( "We've sent you a link to confirm your email address. Open it and press the button, and we'll get started on your listing. The link works for 48 hours; if it hasn't arrived in a few minutes, check your spam folder.", 'oria' ) : __( "We've sent you a link to confirm your email address. Click it and we'll set up your account and your listing straight away. The link works for 48 hours; if it hasn't arrived in a few minutes, check your spam folder.", 'oria' ) ); ?></p>
		</div></div>
	<?php elseif ( 'pay' === ( $_GET['signup'] ?? '' ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
		<div class="card" style="max-width:44rem"><div class="card__body">
			<h2 class="h3"><?php esc_html_e( 'You have already started this one', 'oria' ); ?></h2>
			<p style="margin-top:.6rem;color:var(--text-soft)"><?php esc_html_e( 'A listing under that email address is waiting for its sign-up payment. We have emailed you the payment link again. If it has not arrived in a few minutes, check your spam folder.', 'oria' ); ?></p>
		</div></div>
	<?php elseif ( $oria_done ) : ?>
		<div class="card" style="max-width:44rem"><div class="card__body">
			<h2 class="h3"><?php esc_html_e( "You're registered 🎉", 'oria' ); ?></h2>
			<p style="margin-top:.6rem;color:var(--text-soft)"><?php esc_html_e( "Check your inbox — there is a link in there to set your password. Once you are in, your dashboard is where you choose your category and suburb and add the address, services, prices, hours and photos. Your listing is reviewed and published within 24 hours.", 'oria' ); ?></p>
		</div></div>
	<?php else : ?>

		<?php if ( $oria_errors ) : ?>
			<div class="card" style="max-width:44rem;border-color:#c98787;margin-bottom:1.5rem"><div class="card__body">
				<b style="color:#9b2c2c"><?php esc_html_e( "That didn't go through:", 'oria' ); ?></b>
				<ul style="margin:.5rem 0 0 1.1rem;color:#9b2c2c;font-size:.9rem">
					<?php foreach ( $oria_errors as $oria_e ) : ?>
						<?php if ( isset( $oria_error_text[ $oria_e ] ) ) : ?><li><?php echo esc_html( $oria_error_text[ $oria_e ] ); ?></li><?php endif; ?>
					<?php endforeach; ?>
				</ul>
			</div></div>
		<?php endif; ?>

		<form class="stack" style="gap:1rem;max-width:44rem" method="post" enctype="multipart/form-data"
			action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="oria_signup">
			<input type="hidden" name="oria_ts" value="<?php echo esc_attr( (string) time() ); ?>">
			<?php wp_nonce_field( 'oria_signup', 'oria_signup_nonce' ); ?>
			<input type="text" name="oform_website" value="" tabindex="-1" autocomplete="off" aria-hidden="true" style="position:absolute;left:-9999px">

			<label class="field"><span class="field__label"><?php echo esc_html( $oria_auto ? __( 'Business name', 'oria' ) : __( 'Practice name', 'oria' ) ); ?></span>
				<input class="input" type="text" name="practice_name" required autocomplete="organization" value="<?php echo $oria_v( 'practice_name' ); ?>"></label>

			<?php if ( $oria_auto ) : ?>
			<label class="field"><span class="field__label"><?php esc_html_e( 'Website', 'oria' ); ?></span>
				<input class="input" type="text" name="website" inputmode="url" autocomplete="url" autocapitalize="none" spellcheck="false" placeholder="yourpractice.com.au" value="<?php echo $oria_v( 'website' ); ?>">
				<span class="field__help"><?php esc_html_e( 'No website? Leave this blank and you can fill in the listing yourself.', 'oria' ); ?></span></label>
			<?php else : ?>
			<div class="row2" style="display:grid;grid-template-columns:1fr 1fr;gap:1rem">
				<label class="field"><span class="field__label"><?php esc_html_e( 'Your name', 'oria' ); ?></span>
					<input class="input" type="text" name="account_name" required autocomplete="name" value="<?php echo $oria_v( 'account_name' ); ?>"></label>
				<label class="field"><span class="field__label"><?php esc_html_e( 'Phone', 'oria' ); ?></span>
					<input class="input" type="tel" name="phone" autocomplete="tel" value="<?php echo $oria_v( 'phone' ); ?>"></label>
			</div>
			<?php endif; ?>

			<label class="field"><span class="field__label"><?php esc_html_e( 'Business email', 'oria' ); ?></span>
				<input class="input" type="email" name="account_email" required autocomplete="email" value="<?php echo $oria_v( 'account_email' ); ?>">
				<span class="field__help"><?php echo esc_html( $oria_auto ? __( "Use the address that matches your website, such as you@yourpractice.com.au. That is how we know the website is yours. We can't accept Gmail, Outlook or similar.", 'oria' ) : __( "Your practice's own address, not Gmail, Outlook or similar. We send your password here, and it is how you sign in.", 'oria' ) ); ?></span></label>

			<label class="check" style="align-items:flex-start"><input type="checkbox" name="authorised" value="1" required>
				<span style="font-size:.875rem"><?php echo esc_html( $oria_auto ? __( "I'm authorised to manage this business's information, and Oria Haven may use the text and photos on our website to make this listing.", 'oria' ) : __( "I'm authorised to manage this practice's information.", 'oria' ) ); ?></span></label>

			<button class="btn btn--dark btn--block" type="submit"><?php echo esc_html( $oria_fee ? __( 'Start my listing', 'oria' ) : __( 'Create my listing', 'oria' ) ); ?></button>
			<p class="muted" style="font-size:.8125rem"><?php echo esc_html( $oria_fee ? sprintf( /* translators: %s: price */ __( 'We email you a link to confirm your address, then take you to pay %s by card. If we already list your business there is nothing to pay. Nothing goes public until it has been checked.', 'oria' ), $oria_fee ) : ( $oria_auto ? __( 'We email you a link to confirm your address first. Nothing goes public until you have approved it.', 'oria' ) : __( 'We email your password the moment you submit. The listing is checked by a person before it goes live, usually well inside 24 hours.', 'oria' ) ) ); ?></p>
		</form>
	<?php endif; ?>
</section>

<?php
/*
 * The questions a practitioner actually asks before signing up. Rendered
 * through the shared FAQ part, which emits the FAQPage JSON-LD from the same
 * array it prints — so the markup and the structured data cannot disagree.
 */
get_template_part(
	'template-parts/faq',
	null,
	array(
		'id'      => 'faq',
		'heading' => __( 'Listing your practice — common questions', 'oria' ),
		'faqs'    => array(
			array(
				'q' => __( 'How do I list my practice on Oria Haven?', 'oria' ),
				'a' => $oria_fee ? sprintf( /* translators: %s: price */ __( 'Fill in the form on this page, confirm your email address and pay the one-off %s. If you gave us your website, we put a listing together from it and send you a private link to check. Once you approve it, we have a last look and publish it, usually within 24 hours. With no website, you fill the listing in from your dashboard instead.', 'oria' ), $oria_fee ) : ( $oria_auto ? __( 'Fill in your business name, website and email on this page and confirm your email address. We put a listing together from your website and send you a private link to check it. Once you approve it, we have a last look and publish it, usually within 24 hours. No card is needed.', 'oria' ) : __( 'Four answers on this page: your practice name, your name, your email and a phone number. We email you a password straight away, and everything else — category, suburb, address, services, prices, hours, photos — you fill in from your dashboard whenever you like. The listing is reviewed and published within 24 hours, and no card is needed.', 'oria' ) ),
			),
			array(
				'q' => __( 'What does a listing cost?', 'oria' ),
				'a' => $oria_fee ? sprintf(
					/* translators: 1: one-off price, 2: monthly price of the paid plan */
					__( 'A new listing costs %1$s including GST, paid once. There is no subscription and nothing more to pay to stay listed, and editing every detail is included: your services, prices, hours, photos, booking link, offers and performance stats. If we already list your business, claiming that listing is free. The only other plan is Featured at $%2$s a month, which is optional and adds featured placement, a badge, unlimited photos and the ability to publish your events on What\'s On.', 'oria' ),
					$oria_fee,
					$oria_paid_p
				) : sprintf(
					/* translators: %s: monthly price of the paid plan */
					__( 'Nothing. Listing is free, claiming it is free, and editing every detail — your services, prices, hours, photos, booking link and offers — is free, with the performance stats included. The only paid plan is Featured at $%s a month, which adds featured placement, a badge, unlimited photos and the ability to publish your events on What\'s On.', 'oria' ),
					$oria_paid_p
				),
			),
			array(
				'q' => __( 'Do you take a commission on bookings?', 'oria' ),
				'a' => __( 'No, and we never have. Enquiries go directly to you with the person\'s details and you deal with them yourself. We are a directory, not a booking platform, so there is nothing for us to take a cut of.', 'oria' ),
			),
			array(
				'q' => __( 'How do I know whether the listing is actually sending me clients?', 'oria' ),
				'a' => __( 'A claimed listing shows its own performance stats: how many people opened your profile, and how many then clicked your website, tapped your phone number, opened your booking link, asked for directions or sent an enquiry. Figures cover the last 30 and 7 days, your own visits are excluded, and the counting is first-party — no cookies and no third-party trackers.', 'oria' ),
			),
			array(
				'q' => __( 'My practice is already listed. How do I take it over?', 'oria' ),
				'a' => $oria_auto ? __( 'Claim it from the listing itself or with the claim form. If your email address matches the website on the listing, you can confirm the claim yourself from a link we email you. Otherwise a person checks it. If you use this form by mistake we will spot it and treat it as a claim.', 'oria' ) : __( 'Use the claim form rather than this one. Many listings here were built from information practices publish about themselves and are marked Unclaimed until the owner confirms them — claiming one hands you the keys to what is already there, including its address and any reviews.', 'oria' ),
			),
			array(
				'q' => __( 'What happens if I cancel a paid plan?', 'oria' ),
				'a' => __( 'The listing stays. It drops back to a standard listing, still shows as claimed by you, and everything you added is kept — photos, timetable, practitioner profiles, the lot. The paid features simply stop publishing until you restart a plan, and you can still keep your location, contact details and prices current.', 'oria' ),
			),
		),
	)
);
?>

<?php
/*
 * What it costs, at the bottom on purpose.
 *
 * This used to open the page: two plan cards and a full comparison table
 * before a practice had typed anything. Somebody arriving from "List your
 * practice" has already decided to be listed -- the first thing they meet
 * should be the first question of the form, not a price they have to talk
 * themselves past. The plans still have to be here, and easy to find from
 * the top, but they answer a question that comes after the decision.
 */
?>
<section class="wrap section section--top-flush">
	<?php
	/*
	 * Before the plans, because it answers a different question. The
	 * plans say what a listing costs; this says what the listing can
	 * bring in, which is the thing somebody weighing us up actually
	 * wants to know.
	 */
	get_template_part( 'template-parts/pass/banner', null, array( 'audience' => 'practice', 'where' => 'list_your_practice' ) );
	?>
</section>

<section class="wrap section section--top-flush" id="plans">
	<h2 class="h3" style="margin-bottom:.4rem"><?php esc_html_e( 'What a listing costs', 'oria' ); ?></h2>
	<p class="hint" style="max-width:52ch;margin-bottom:1.2rem"><?php echo esc_html( $oria_fee ? sprintf( /* translators: %s: price */ __( 'A new listing is %s once. We never take a commission on a booking, and nothing here is a lock-in contract. Cancel Featured and you go back to a standard listing, with everything you added still on it and nothing more to pay.', 'oria' ), $oria_fee ) : __( 'Listing is free and stays free. We never take a commission on a booking, and nothing here is a lock-in contract — cancel a paid plan and the listing drops back to Free with everything you added still on it.', 'oria' ) ); ?></p>
	<div class="plans">
		<?php foreach ( $oria_plans as $oria_i => $oria_plan ) : ?>
			<div class="plans__card<?php echo 0 === $oria_i ? ' plans__card--pick' : ''; ?>">
				<?php if ( 0 === $oria_i ) : ?>
					<span class="plans__flag"><?php esc_html_e( 'Where every practice starts', 'oria' ); ?></span>
				<?php endif; ?>
				<h3 class="plans__name"><?php echo esc_html( $oria_plan['name'] ); ?></h3>
				<p class="plans__price"><?php echo esc_html( $oria_plan['price'] ); ?> <small><?php echo esc_html( $oria_plan['note'] ); ?></small></p>
				<ul class="plans__list">
					<?php foreach ( $oria_plan['lines'] as $oria_line ) : ?>
						<li><?php echo esc_html( $oria_line ); ?></li>
					<?php endforeach; ?>
				</ul>
			</div>
		<?php endforeach; ?>
	</div>
	<p class="hint" style="margin-top:1rem;max-width:52ch">
		<?php echo esc_html( $oria_fee ? __( 'Already listed? Claiming your listing is free.', 'oria' ) : __( 'Already listed? You can claim an existing listing rather than creating a second one.', 'oria' ) ); ?>
		<a href="<?php echo esc_url( home_url( '/claim/' ) ); ?>"><?php esc_html_e( 'Claim your listing', 'oria' ); ?></a>
	</p>
</section>

<?php get_template_part( 'template-parts/sections/tier-table' ); ?>


<?php
get_footer();
