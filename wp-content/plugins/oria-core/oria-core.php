<?php
/**
 * Plugin Name:       Oria Core
 * Plugin URI:        https://oriahaven.com.au
 * Description:       The directory data model — listings, events, practices and areas, the claim workflow, and the JSON seed importer. Deliberately separate from the theme so a redesign never risks the data.
 * Version:           0.1.0
 * Requires at least: 6.9
 * Requires PHP:      8.2
 * Author:            Dale
 * Text Domain:       oria
 */

declare(strict_types=1);

namespace Oria\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const VERSION = '0.1.0';

define( 'ORIA_CORE_FILE', __FILE__ );
define( 'ORIA_CORE_DIR', plugin_dir_path( __FILE__ ) );
define( 'ORIA_CORE_URL', plugin_dir_url( __FILE__ ) );

require_once ORIA_CORE_DIR . 'includes/db.php';
require_once ORIA_CORE_DIR . 'includes/taxonomies.php';
require_once ORIA_CORE_DIR . 'includes/post-types.php';
require_once ORIA_CORE_DIR . 'includes/fields.php';
require_once ORIA_CORE_DIR . 'includes/fields-pages.php';
require_once ORIA_CORE_DIR . 'includes/fields-journey.php';
require_once ORIA_CORE_DIR . 'includes/reset.php';
require_once ORIA_CORE_DIR . 'includes/publish-guard.php';
require_once ORIA_CORE_DIR . 'includes/claims.php';
require_once ORIA_CORE_DIR . 'includes/audit.php';
require_once ORIA_CORE_DIR . 'includes/weak-pages.php';
require_once ORIA_CORE_DIR . 'includes/event-priority.php';
require_once ORIA_CORE_DIR . 'includes/primary.php';
require_once ORIA_CORE_DIR . 'includes/reviews.php';
require_once ORIA_CORE_DIR . 'includes/places.php';
require_once ORIA_CORE_DIR . 'includes/ownership.php';
require_once ORIA_CORE_DIR . 'includes/analytics.php';
require_once ORIA_CORE_DIR . 'includes/analytics-report.php';
require_once ORIA_CORE_DIR . 'includes/impact-reports.php';
require_once ORIA_CORE_DIR . 'includes/impact-admin.php';
require_once ORIA_CORE_DIR . 'includes/claim-requests.php';
require_once ORIA_CORE_DIR . 'includes/admin-ui.php';
require_once ORIA_CORE_DIR . 'includes/hub.php';
require_once ORIA_CORE_DIR . 'includes/hub-listings.php';
require_once ORIA_CORE_DIR . 'includes/bookings.php';
require_once ORIA_CORE_DIR . 'includes/bookings-cli.php';
require_once ORIA_CORE_DIR . 'includes/hub-bookings.php';
require_once ORIA_CORE_DIR . 'includes/specialties.php';
require_once ORIA_CORE_DIR . 'includes/amenities.php';
require_once ORIA_CORE_DIR . 'includes/geo.php';
require_once ORIA_CORE_DIR . 'includes/seo.php';
require_once ORIA_CORE_DIR . 'includes/schema.php';
require_once ORIA_CORE_DIR . 'includes/tiers.php';
require_once ORIA_CORE_DIR . 'includes/listing-editor.php';
require_once ORIA_CORE_DIR . 'includes/listing-search.php';
require_once ORIA_CORE_DIR . 'includes/signup.php';
require_once ORIA_CORE_DIR . 'includes/auto-list.php';
require_once ORIA_CORE_DIR . 'includes/event-submit.php';
require_once ORIA_CORE_DIR . 'includes/ga.php';
require_once ORIA_CORE_DIR . 'includes/adsense.php';
require_once ORIA_CORE_DIR . 'includes/mail.php';
require_once ORIA_CORE_DIR . 'includes/search.php';
require_once ORIA_CORE_DIR . 'includes/admin-import.php';
require_once ORIA_CORE_DIR . 'includes/billing.php';
require_once ORIA_CORE_DIR . 'includes/signup-fee.php';
require_once ORIA_CORE_DIR . 'includes/import.php';
require_once ORIA_CORE_DIR . 'includes/acf-refs.php';
require_once ORIA_CORE_DIR . 'includes/compare.php';
require_once ORIA_CORE_DIR . 'includes/discover.php';
require_once ORIA_CORE_DIR . 'includes/events.php';
require_once ORIA_CORE_DIR . 'includes/area-context.php';
require_once ORIA_CORE_DIR . 'includes/event-collections.php';
require_once ORIA_CORE_DIR . 'includes/event-ics.php';
require_once ORIA_CORE_DIR . 'includes/weekender.php';
require_once ORIA_CORE_DIR . 'includes/gigwave-feed.php';
require_once ORIA_CORE_DIR . 'includes/event-share.php';
require_once ORIA_CORE_DIR . 'includes/dna.php';
require_once ORIA_CORE_DIR . 'includes/faq.php';
require_once ORIA_CORE_DIR . 'includes/leads.php';
require_once ORIA_CORE_DIR . 'includes/corrections.php';
require_once ORIA_CORE_DIR . 'includes/share.php';
require_once ORIA_CORE_DIR . 'includes/og-default.php';
require_once ORIA_CORE_DIR . 'includes/alt-text.php';
require_once ORIA_CORE_DIR . 'includes/local-facts.php';
require_once ORIA_CORE_DIR . 'includes/badge.php';
require_once ORIA_CORE_DIR . 'includes/hardening.php';
require_once ORIA_CORE_DIR . 'includes/intent-pages.php';
require_once ORIA_CORE_DIR . 'includes/practices-index.php';
require_once ORIA_CORE_DIR . 'includes/facet-guides.php';
require_once ORIA_CORE_DIR . 'includes/facet-insights.php';
require_once ORIA_CORE_DIR . 'includes/first-visit.php';
require_once ORIA_CORE_DIR . 'includes/lastmod.php';
require_once ORIA_CORE_DIR . 'includes/facet-index.php';
require_once ORIA_CORE_DIR . 'includes/finder.php';
require_once ORIA_CORE_DIR . 'includes/goodfor.php';
require_once ORIA_CORE_DIR . 'includes/comefor.php';
require_once ORIA_CORE_DIR . 'includes/invites.php';
require_once ORIA_CORE_DIR . 'includes/websites.php';
require_once ORIA_CORE_DIR . 'includes/web-help.php';
require_once ORIA_CORE_DIR . 'includes/studio-cards.php';
require_once ORIA_CORE_DIR . 'includes/retreats.php';
require_once ORIA_CORE_DIR . 'includes/facility-access.php';
require_once ORIA_CORE_DIR . 'includes/day-designer.php';
require_once ORIA_CORE_DIR . 'includes/offers.php';
require_once ORIA_CORE_DIR . 'includes/offer-promotions.php';
require_once ORIA_CORE_DIR . 'includes/offers-hub.php';
require_once ORIA_CORE_DIR . 'includes/offers-import.php';
require_once ORIA_CORE_DIR . 'includes/owner-offers.php';
require_once ORIA_CORE_DIR . 'includes/listing-review.php';
require_once ORIA_CORE_DIR . 'includes/subscribers.php';
require_once ORIA_CORE_DIR . 'includes/llms.php';
require_once ORIA_CORE_DIR . 'includes/email-preview.php';
require_once ORIA_CORE_DIR . 'includes/area-depth.php';
require_once ORIA_CORE_DIR . 'includes/area-coverage.php';
require_once ORIA_CORE_DIR . 'includes/services.php';
require_once ORIA_CORE_DIR . 'includes/categories.php';
require_once ORIA_CORE_DIR . 'includes/answer.php';
require_once ORIA_CORE_DIR . 'includes/audience.php';
require_once ORIA_CORE_DIR . 'includes/cities.php';
require_once ORIA_CORE_DIR . 'includes/explore.php';
require_once ORIA_CORE_DIR . 'includes/redirects.php';
require_once ORIA_CORE_DIR . 'includes/merge-terms.php';
require_once ORIA_CORE_DIR . 'includes/migrate-city.php';
require_once ORIA_CORE_DIR . 'includes/migrate-explore.php';
require_once ORIA_CORE_DIR . 'includes/intent-stats.php';
require_once ORIA_CORE_DIR . 'includes/intents.php';
require_once ORIA_CORE_DIR . 'includes/guides.php';
require_once ORIA_CORE_DIR . 'includes/members.php';
require_once ORIA_CORE_DIR . 'includes/members-admin.php';
require_once ORIA_CORE_DIR . 'includes/review-submit.php';
require_once ORIA_CORE_DIR . 'includes/google-auth.php';
require_once ORIA_CORE_DIR . 'includes/review-replies.php';
require_once ORIA_CORE_DIR . 'includes/review-reports.php';
require_once ORIA_CORE_DIR . 'includes/team.php';
require_once ORIA_CORE_DIR . 'includes/similar.php';
require_once ORIA_CORE_DIR . 'includes/reasons.php';
require_once ORIA_CORE_DIR . 'includes/saved.php';
require_once ORIA_CORE_DIR . 'includes/classes.php';
require_once ORIA_CORE_DIR . 'includes/guide-blocks.php';
require_once ORIA_CORE_DIR . 'includes/journeys.php';
require_once ORIA_CORE_DIR . 'includes/journal-archives.php';
require_once ORIA_CORE_DIR . 'includes/best-of.php';
require_once ORIA_CORE_DIR . 'includes/activity.php';
require_once ORIA_CORE_DIR . 'includes/passport.php';
require_once ORIA_CORE_DIR . 'includes/recommend.php';
require_once ORIA_CORE_DIR . 'includes/my-oria.php';
require_once ORIA_CORE_DIR . 'includes/portal-watch.php';
require_once ORIA_CORE_DIR . 'includes/post-urls.php';
require_once ORIA_CORE_DIR . 'includes/tiles.php';
require_once ORIA_CORE_DIR . 'includes/ask.php';
require_once ORIA_CORE_DIR . 'includes/trends.php';
require_once ORIA_CORE_DIR . 'includes/sources.php';
require_once ORIA_CORE_DIR . 'includes/sources-cli.php';
require_once ORIA_CORE_DIR . 'includes/glance.php';
require_once ORIA_CORE_DIR . 'includes/work.php';

/*
 * Taxonomies register before post types so the post types can attach to them
 * in the same hook pass.
 */
add_action( 'init', __NAMESPACE__ . '\Taxonomies\register', 5 );
add_action( 'init', __NAMESPACE__ . '\PostTypes\register', 6 );
add_action( 'init', __NAMESPACE__ . '\PostTypes\maybe_flush', 99 );

Db\bootstrap();
Sources\bootstrap();
Fields\bootstrap();
FieldsPages\bootstrap();
PublishGuard\bootstrap();
add_action( 'acf/init', __NAMESPACE__ . '\FieldsJourney\register' );
Claims\bootstrap();
Audit\bootstrap();
WeakPages\bootstrap();
EventPriority\bootstrap();
Primary\bootstrap();
Reviews\bootstrap();
Ownership\bootstrap();
ListingEditor\bootstrap();
Corrections\bootstrap();
Analytics\bootstrap();
AnalyticsReport\bootstrap();
Impact\bootstrap();
AltText\bootstrap();
ImpactAdmin\bootstrap();
ClaimRequests\bootstrap();
AdminUI\bootstrap();
Hub\bootstrap();
Hub\Listings\bootstrap();
Bookings\bootstrap();
Bookings\Audit\bootstrap();
Hub\Bookings\bootstrap();
Seo\bootstrap();
Schema\bootstrap();
Places\bootstrap();
ListingSearch\bootstrap();
Signup\bootstrap();
AutoList\bootstrap();
EventSubmit\bootstrap();
Ga\bootstrap();
AdSense\bootstrap();
Mail\bootstrap();
Search\bootstrap();
AdminImport\bootstrap();
Billing\bootstrap();
SignupFee\bootstrap();
Compare\bootstrap();
Discover\bootstrap();
Events\bootstrap();
AreaContext\bootstrap();
EventCollections\bootstrap();
EventIcs\bootstrap();
Weekender\bootstrap();
EventShare\bootstrap();
Faq\bootstrap();
Leads\bootstrap();
Share\bootstrap();
OgDefault\bootstrap();
Hardening\bootstrap();
IntentPages\bootstrap();
PracticesIndex\bootstrap();
Finder\bootstrap();
Invites\bootstrap();
Websites\bootstrap();
WebHelp\bootstrap();
Studio\bootstrap();
Retreats\bootstrap();
FacilityAccess\bootstrap();
DayDesigner\bootstrap();
Offers\bootstrap();
Subscribers\bootstrap();
Llms\bootstrap();
EmailPreview\bootstrap();
AreaDepth\bootstrap();
FacetIndex\bootstrap();
AreaCoverage\bootstrap();
Services\bootstrap();
Categories\bootstrap();
Answer\bootstrap();
Audience\bootstrap();
Cities\bootstrap();
Explore\bootstrap();
Redirects\bootstrap();
IntentStats\bootstrap();
Members\bootstrap();
MembersAdmin\bootstrap();
ReviewSubmit\bootstrap();
GoogleAuth\bootstrap();
Replies\bootstrap();
Reports\bootstrap();
Team\bootstrap();
ComeFor\bootstrap();
Journeys\bootstrap();
JournalArchives\bootstrap();
BestOf\bootstrap();
Activity\bootstrap();
MyOria\bootstrap();
PortalWatch\bootstrap();
PostUrls\bootstrap();
Ask\bootstrap();
Trends\bootstrap();
Work\bootstrap();

/**
 * Rewrite rules are only rebuilt on activation and deactivation. Flushing on
 * every load is a well-known way to make a site crawl.
 */
register_activation_hook(
	__FILE__,
	static function (): void {
		Taxonomies\register();
		PostTypes\register();
		Db\install();
		Impact\install();
		Members\ensure_role();
		Work\register();
		Work\Store\install();
		flush_rewrite_rules();
	}
);

register_deactivation_hook(
	__FILE__,
	static function (): void {
		wp_clear_scheduled_hook( 'oria_purge_member_tokens' );
		Impact\unschedule();
		Work\Notify\unschedule();
		flush_rewrite_rules();
	}
);

if ( defined( 'WP_CLI' ) && WP_CLI ) {
	\WP_CLI::add_command( 'oria', __NAMESPACE__ . '\Import\Command' );
	\WP_CLI::add_command( 'oria sources', __NAMESPACE__ . '\Sources\Command' );
}
