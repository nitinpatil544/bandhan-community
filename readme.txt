=== BuddyCommunity ===
Contributors: nitinpatil
Tags: community, social network, activity feed, user profiles, groups
Requires at least: 6.3
Tested up to: 7.0
Requires PHP: 8.1
Stable tag: 1.8.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

A modern social community plugin — member profiles, activity feeds, groups, friends, private messaging, forums, and notifications.

== Description ==

BuddyCommunity turns your WordPress site into a modern social community. It ships with its own clean, theme-independent design (light and dark mode included), so it looks the same on any theme with zero styling work.

**Features**

* **Activity Feed** — text, photo, and video posts with reactions, threaded comments, @mentions, hashtags, polls, and post privacy controls.
* **Member Profiles** — avatars, cover photos, custom profile fields, activity timelines, and per-member privacy settings.
* **Groups** — public, private, and hidden groups with roles, invites, and group feeds.
* **Friends & Follow** — friend requests, followers, mutual-friend display, and blocking.
* **Private Messaging** — one-to-one conversations with unread badges.
* **Forums** — discussion boards with topics and replies.
* **Notifications** — on-site bell with live badge, plus email notifications.
* **Member Search & Directory** — searchable members and groups directories.
* **Community Footer** — admin-editable footer with copyright, links, contact details, and social icons.
* **Gutenberg Blocks** — drop the Members or Groups directory into any page or widget area.
* **Moderation** — content reporting, a moderation queue, and member approval.
* **Admin Settings** — every feature is configurable from a single settings screen; modules you don't need can be switched off.

**Developer friendly**

Built module-by-module with 100+ documented actions and filters, template overrides via your theme (`{theme}/buddycommunity/`), a versioned REST API, and human-readable source throughout.

The complete development source — including the unbuilt JavaScript/CSS (`src/`) and the Vite build tooling excluded from the release package — is publicly available at: https://github.com/YOUR-GITHUB-USERNAME/buddycommunity

== External services ==

This plugin loads the Inter font family from Google Fonts (fonts.googleapis.com) on community pages to render the interface. Only a standard font-file request is made — no personal data is sent. This can be disabled with the `bc_font_enqueue` filter, in which case no external request of any kind is made. See Google's privacy policy: https://policies.google.com/privacy

Everything else — scripts, styles, the emoji picker and its emoji data, icons, and images — is bundled locally with the plugin. The plugin does not call home, does not collect telemetry, and sends no data to any external service.

== Installation ==

1. Upload the plugin files to `/wp-content/plugins/buddycommunity/`, or install through the WordPress plugins screen.
2. Activate the plugin through the 'Plugins' screen.
3. On activation the plugin creates its community pages automatically. Visit **BuddyCommunity → Settings** to review them and configure features.
4. (Optional) Use **Settings → Demo Data** on a test site to populate the community with sample content.

== Frequently Asked Questions ==

= Does it work with my theme? =

Yes. Community pages render in a standalone, theme-independent shell by default, so they look consistent on any theme. You can switch to embedded rendering (inside your theme's layout) with the `bc_dashboard_standalone` filter.

= Does it work with page builders? =

Community sections are available as shortcodes (e.g. `[bc_feed]`, `[bc_groups]`, `[bc_members]`) that work in any builder, and as Gutenberg blocks.

= Is my members' data sent anywhere? =

No. All community data is stored in your own WordPress database. The plugin makes no external requests apart from the optional Google Fonts stylesheet (see External services).

= Does it delete data when I uninstall it? =

No — by default all community data is kept. If you want a full cleanup, enable **Settings → Advanced → Remove data on uninstall** before deleting the plugin.

= Is it compatible with BuddyPress? =

BuddyCommunity is a standalone community plugin — it does not require BuddyPress. It provides similar functionality with its own modern interface.

== Screenshots ==

1. Activity feed with composer, reactions, and comments.
2. Member profile with cover photo and activity timeline.
3. Groups directory.
4. Private messaging.
5. Admin settings screen.

== Changelog ==

= 1.8.0 =
* New: Gutenberg blocks for the Members and Groups directories (work in the block editor and block-based widget areas).
* New: Admin-editable Community Footer — copyright text with {year} placeholder, custom links, contact details, and social icons.
* New: WordPress blog posts can be announced in the activity feed (Settings → Feed).
* Improved: private and hidden groups now require an invite to join.
* Fixed: mobile back button in Messages; group picker dropdown clipping in admin.
* All third-party front-end assets are now bundled locally.

= 1.0.0 =
* Initial release.

== Upgrade Notice ==

= 1.8.0 =
Adds Gutenberg blocks, an editable community footer, and important group-privacy fixes. All external front-end assets are now bundled locally.
