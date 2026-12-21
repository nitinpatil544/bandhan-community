=== Bandhan Community ===
Contributors: nitinp544
Tags: community, social network, activity feed, user profiles, groups
Requires at least: 6.3
Tested up to: 7.2
Requires PHP: 8.1
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

A modern social community plugin — member profiles, activity feeds, groups, friends, private messaging, forums, and notifications.

== Description ==

Bandhan Community turns your WordPress site into a modern social community. It ships with its own clean, theme-independent design (light and dark mode included), so it looks the same on any theme with zero styling work.

**Features**

* **Activity Feed** — text, photo, and video posts with reactions, threaded comments, @mentions, hashtags, and post privacy controls.
* **Member Profiles** — avatars, cover photos, custom profile fields, activity timelines, and per-member privacy settings.
* **Groups** — public, private, and hidden groups with roles, invites, and group feeds.
* **Friends & Follow** — friend requests, followers, mutual-friend display, and blocking.
* **Private Messaging** — one-to-one conversations with unread badges.
* **Forums** — discussion boards with topics and replies.
* **Notifications** — on-site bell with live badge, plus email notifications.
* **Member Search & Directory** — searchable members and groups directories.
* **Community Footer** — admin-editable footer with copyright, links, contact details, and social icons.
* **Gutenberg Blocks** — drop the Members or Groups directory into any page or widget area.
* **Moderation** — content reporting, a moderation queue, member approval, and mute/block controls.
* **Two-factor authentication** — optional authenticator-app (TOTP) 2FA with one-time backup codes, enforced on every login path (community login and wp-login.php).
* **GDPR ready** — integrates with WordPress's personal data export and erasure tools (Tools → Export/Erase Personal Data) and suggests privacy-policy text.
* **Admin Settings** — every feature is configurable from a single settings screen; modules you don't need can be switched off.

**Developer friendly**

Built module-by-module with 100+ documented actions and filters, template overrides via your theme (`{theme}/bandhan-community/`), a versioned REST API, and human-readable source throughout.

The complete development source — including the unbuilt JavaScript/CSS (`src/`) and the Vite build tooling — is publicly available at: https://github.com/nitinpatil544/bandhan-community

**Building from source**

The release package ships built JavaScript and CSS. To rebuild them from the source in the GitHub repository:

1. `composer install --no-dev --optimize-autoloader`
2. `npm ci`
3. `npm run build` (Vite builds `src/` into `public/assets/js/`)

**Third-party libraries**

* Alpine.js and its Collapse and Intersect plugins (MIT), bundled in `public/assets/js/`.
* SystemJS and small browser polyfills (MIT), bundled in `public/assets/js/polyfills-legacy.js` and `bandhan-community-legacy.js` for older browsers.
* emoji-picker-element (Apache License 2.0) and its emoji data from Emojibase (MIT), in `public/assets/vendor/emoji-picker-element/`.
* Inter font (SIL Open Font License 1.1), in `public/assets/fonts/inter/`.

== External services ==

Bandhan Community does not call home, does not collect telemetry, and does not send member data to any service run by the plugin author. All scripts, styles, fonts (Inter), icons, the emoji picker and its emoji data are bundled with the plugin.

The plugin connects to a third-party service only in these cases:

**Embedded maps and videos (only when a member shares one).** If a post contains a location or a video link, the post may show an embedded OpenStreetMap map or a YouTube player. The visitor's browser then loads that content from openstreetmap.org or youtube.com, which receive the visitor's IP address. Nothing is loaded unless such a post is displayed.

**Gravatar (optional).** If an administrator selects "Gravatar" as the avatar fallback in the settings, a member's avatar may be requested from Gravatar (gravatar.com), run by Automattic. The request contains a hash of the member's email address. The default setting ("Local") makes no request. Terms: https://automattic.com/tos/ — Privacy: https://automattic.com/privacy/

**Links opened by the visitor.** When a post has a location, the plugin shows a link to OpenStreetMap (openstreetmap.org). When an event has an "Add to calendar" button, it links to Google Calendar. No data is sent until the visitor clicks the link. OpenStreetMap privacy: https://osmfoundation.org/wiki/Privacy_Policy — Google privacy: https://policies.google.com/privacy

== Installation ==

1. Upload the plugin files to `/wp-content/plugins/bandhan-community/`, or install through the WordPress plugins screen.
2. Activate the plugin through the 'Plugins' screen.
3. On activation the plugin creates its community pages automatically. Visit **Bandhan Community → Settings** to review them and configure features.
4. (Optional) Use **Settings → Demo Data** on a test site to populate the community with sample content.

== Frequently Asked Questions ==

= Does it work with my theme? =

Yes. Community pages render in a standalone, theme-independent shell by default, so they look consistent on any theme. You can switch to embedded rendering (inside your theme's layout) with the `bndc_dashboard_standalone` filter.

= Does it work with page builders? =

Community sections are available as shortcodes (e.g. `[bndc_feed]`, `[bndc_groups]`, `[bndc_members]`) that work in any builder, and as Gutenberg blocks.

= Is my members' data sent anywhere? =

No. All community data is stored in your own WordPress database. The plugin makes no external requests on its own. The only optional service is Gravatar, if you choose it as the avatar fallback (see External services).

= Does it support GDPR data requests? =

Yes. Community data (profiles, posts, comments, messages, connections, group memberships, forum contributions, reports) is registered with WordPress's built-in privacy tools, so Tools → Export Personal Data and Tools → Erase Personal Data cover it. Suggested privacy-policy text is provided under Settings → Privacy.

= Does it delete data when I uninstall it? =

No — by default all community data is kept. If you want a full cleanup, enable **Settings → Advanced → Remove data on uninstall** before deleting the plugin.

= Is it compatible with BuddyPress? =

Bandhan Community is a standalone community plugin — it does not require BuddyPress. It provides similar functionality with its own modern interface.

== Screenshots ==

1. Activity feed with composer, reactions, and comments.
2. Member profile with cover photo and activity timeline.
3. Groups directory.
4. Private messaging.
5. Admin settings screen.

== Changelog ==

= 1.0.0 =
* Initial release — profiles, activity feed, groups, friends & follow, private messaging, forums, notifications, member search, moderation, Gutenberg blocks for the Members and Groups directories, and an admin-editable community footer.

== Upgrade Notice ==

= 1.0.0 =
Initial release.
