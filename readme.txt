=== Jixo Sports Widgets – Live Scores, Rankings & Results ===
Contributors: jixobot
Tags: sports, live scores, ufc, mma, sports widgets
Requires at least: 6.2
Tested up to: 7.2
Requires PHP: 8.0
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Add live sports scores, rankings, upcoming events, fight cards and interactive match statistics to WordPress with customizable Jixo widgets.

== Description ==

**Jixo Sports Widgets** brings live UFC and RAF (Real American Freestyle) scores, divisional rankings, event rails, fight cards, match results, Tale of the Tape comparisons, and **Match Center** directly into WordPress — with zero coding required.

Designed for sports publishers, MMA blogs, wrestling newsrooms, and content creators, Jixo lets you search any fighter, wrestler, matchup, or event directly inside WordPress and insert responsive, automatically updating widgets using **Gutenberg**, **Elementor**, or **Classic Editor shortcodes**.

= Match Center: One Widget. Every Stage of the Match. =

Embed one permanent Match Center block while writing your article and never replace your embed code again:

* **Pre-Match** — Displays Tale of the Tape comparisons with physical metrics, records, streaks, and form badges.
* **Live Event** — Automatically transitions to Live Fight / Live Match real-time statistics and momentum.
* **Completed** — Transitions automatically to official Fight Results / Match Results, finish methods, and scorecards.

= 14 Live Combat Sports Widgets (UFC & RAF) =

* **UFC (7 Widgets):** Match Center, Divisional & P4P Rankings (Media & Meta), Event Rail, Fight Card, Fight Results, Live Fight, and Tale of the Tape.
* **RAF (7 Widgets):** Match Center, All 17 Divisional Rankings (Men's, Women's & Crossover), Event Rail, Match Card, Match Results, Live Match, and Tale of the Tape.
* **Upcoming Sports Roadmap:** Built on an extensible registry ready for Tennis, Soccer, Golf, NFL, NBA, CS2, Valorant, League of Legends, Dota 2, and Call of Duty.

= Key Features =

* **Native Gutenberg Block (`Jixo Sports Widget`)** — Search athletes and matchups with live headshots, customize theme and colorways, preview non-billably inside the editor, and publish independent widgets without overwriting existing embeds.
* **Duplicate Block Protection** — Duplicating a Jixo block prompts you to either reuse the existing widget or create an independent copy.
* **Native Elementor Widget** — Drag and drop the `Jixo Sports Widgets` element directly onto Elementor pages (gracefully skipped when Elementor is not installed).
* **Classic Editor & Page Builder Shortcodes** — Insert `[jixo_widget id="wgt_8fk29dm4" width="100%" align="center"]` anywhere shortcodes work.
* **Automatic Responsive Resizing** — Validated cross-origin height synchronization prevents clipped buttons, horizontal overflow, or unnecessary inner scrollbars on desktop, tablet, and mobile.
* **Secure OAuth 2.0 + PKCE Connection** — Connect your WordPress site to Jixo without ever entering your Jixo password in WordPress. Access tokens are scoped, encrypted at rest, and revocable at any time.
* **Role-Based Access** — Only administrators can manage account connections and billing links; Editors can search content and insert authorized widgets without viewing private credentials.

= Plans & Subscription Tiers =

* **Free ($0/month):** 1 website, 3 published widgets, 1 sport, 25,000 monthly views, athlete headshots, automatic updates, and "Powered by Jixo" widget branding. No credit card required.
* **Pro ($14.99/month):** 3 websites, 20 published widgets, 6 sports, 250,000 monthly views, branding removed, OBS overlays, and all 10 colorways.
* **Premium ($39.99/month):** 10 websites, 100 published widgets, all supported sports, 1,000,000 monthly views, branding removed, OBS overlays, combined UFC + RAF Event Rail, live betting odds, and fan predictions.
* **Publisher Program:** Independent sports publications may apply for complimentary publisher allowances at [jixo.bot/publishers](https://jixo.bot/publishers).

= External Service Disclosure =

This plugin connects to Jixo's external hosted widget and sports data platform (`https://app.jixo.bot` and `https://jixo.bot`) in order to:

1. Authenticate your WordPress site via OAuth 2.0 Authorization Code flow with PKCE (`https://app.jixo.bot/api/v1/integrations/wordpress/*`), transmitting your site URL, site name, and OAuth state/verifier when an administrator initiates a connection.
2. Fetch the available sports/widget catalog, search athletes/events, manage your workspace's saved widget configurations, and display usage allowances (`https://app.jixo.bot/api/v1/*`).
3. Render live hosted sports widgets inside responsive iframes (`https://app.jixo.bot/embed/{widgetId}`) and non-billable editor previews (`https://app.jixo.bot/widgets/playground-preview`).

Free-tier hosted widgets display a "Powered by Jixo" badge inside the hosted widget frame; Pro and Premium plans remove this branding. This plugin never injects hidden links or promotional footer links into your WordPress theme.

* Service Website: [https://jixo.bot/wordpress](https://jixo.bot/wordpress)
* Terms of Service: [https://jixo.bot/terms](https://jixo.bot/terms)
* Privacy Policy: [https://jixo.bot/privacy](https://jixo.bot/privacy)

= Privacy =

* No undisclosed tracking or background telemetry. Optional diagnostic telemetry (WordPress, PHP, and plugin version) is **off by default** and requires explicit administrator opt-in under **Jixo -> Settings**.
* Editor previews inside WordPress are non-billable and excluded from monthly production impression totals.
* Your Jixo password is never collected by WordPress. Stored OAuth tokens are encrypted at rest and deleted cleanly on disconnect or plugin uninstall.

== Installation ==

1. Install **Jixo Sports Widgets** via the WordPress Plugins screen (`Plugins -> Add New`), or upload `jixo-sports-widgets.zip`.
2. Activate the plugin through the **Plugins** menu in WordPress.
3. Click **Jixo -> Connect Account** to create a free Jixo account or connect an existing account via OAuth 2.0 + PKCE. (You can also explore live widget demos under **Jixo -> Create Widget** before connecting.)
4. Open any post or page in Gutenberg, search for **Jixo Sports Widget**, search for a fighter, wrestler, or event, and publish — or use the Elementor widget or `[jixo_widget id="wgt_..."]` shortcode.

== Frequently Asked Questions ==

= Do I need a credit card to use Jixo Sports Widgets? =

No. You can preview live widgets immediately after activation and connect a Free Forever Jixo account ($0/month, 3 published widgets, 1 website, 25,000 monthly views) with no credit card required.

= Does this plugin work with WordPress caching plugins? =

Yes. Jixo widgets load via lightweight hosted iframes and a tiny dependency-free resizer script, making them fully compatible with WP Rocket, LiteSpeed Cache, W3 Total Cache, WP Super Cache, and Cloudflare.

= Will creating a new widget overwrite my existing widgets? =

No. Every newly created widget receives its own permanent unique ID (`wgt_...`). Existing widgets are only modified when you explicitly open them for editing.

= Can editors insert widgets without accessing billing settings? =

Yes. Account connection, subscription management, and plugin settings are strictly restricted to WordPress administrators (`manage_options`). Editors and Authors (`edit_posts`) can search athletes, preview widgets, and insert published widgets safely.

= What happens if I deactivate or uninstall the plugin? =

Deactivating pauses scheduled hooks without erasing your saved connection or post content. Uninstalling removes plugin options, stored tokens, transients, and scheduled hooks cleanly while leaving your editorial articles intact.

== Screenshots ==

1. WordPress Dashboard Overview showing connected account, subscription tier, impressions, and recently published widgets.
2. Gutenberg Block Editor with native Jixo Sports Widget sidebar controls and live non-billable preview.
3. Native Athlete & Matchup Search with live fighter headshots, event dates, and match status grouping.
4. UFC Divisional Rankings widget with fighter headshots, country flags, records, and week-to-week movement.
5. RAF Match Results widget with victory method, period scoring breakdown, and Premium match analytics.
6. Match Center automatic lifecycle (Tale of the Tape -> Live Match -> Official Results).
7. Native Elementor widget integration inside the Elementor page builder.
8. Responsive mobile rendering with automatic iframe height synchronization.
9. Appearance customization with Dark/Light themes and 10 colorways.
10. Connected Account & OAuth 2.0 + PKCE verification screen.

== Changelog ==

= 1.0.0 =
* Initial release of Official Jixo Sports Widgets for WordPress.
* Added secure OAuth 2.0 + PKCE (S256) account connection and automatic domain verification.
* Added native Gutenberg Block API v3 (`jixo/sports-widget`) with duplicate block protection.
* Added native Elementor widget (`Jixo Sports Widgets`) and Classic Editor `[jixo_widget]` shortcode.
* Added live UFC & RAF athlete, matchup, and event search with headshots.
* Added all 14 live UFC and RAF widgets including flagship Match Center.
* Added validated cross-origin responsive iframe height resizer and host-level Event Rail matchup modal.
* Added Usage & Subscription dashboard, role-based permissions, and clean uninstall support.

== Upgrade Notice ==

= 1.0.0 =
Initial official release for WordPress 6.2+ and PHP 8.0+.
