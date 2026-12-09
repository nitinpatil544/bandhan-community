# Birthdays (Free)

A "Birthdays" card in the dashboard's right sidebar showing whose birthday is today and who's coming up next, so members never miss one. Free for every site, no licence required.

## How to use

- **Members:** open your profile → **Edit Profile** → **Birthday**, set your month and day (year is optional), choose who can see it, and optionally show your birth year so friends see your age. Leave the month blank to remove your birthday entirely.
- **Everyone:** the "Birthdays" card appears automatically in the dashboard sidebar once at least one visible birthday is today or coming up. It's hidden completely when there's nothing to show.
- Also available as a classic widget ("Bandhan Community: Birthdays") for theme sidebars, and via the `[bndc_birthdays]` shortcode.

## Privacy

Each member controls their own visibility, independent of the site-wide toggle:

- **Everyone** — visible to all visitors, including logged-out ones.
- **Friends only** (default) — visible only to accepted friends. You always see your own birthday regardless of this setting.
- **Only me** — never shown to anyone else, anywhere.

Birth year is never shown unless the member explicitly turns on "Show my birth year."

## Admin settings

- Settings → Modules → **Birthdays** — turns the whole feature off (removes the widget, shortcode, classic widget, and the Edit Profile fields).
- `bndc_birthday_upcoming_days` — how many days ahead "Upcoming" looks (default 7).
- `bndc_birthday_widget_limit` — max entries shown per section (default 6).

## Developer reference

- Table: `bndc_member_birthdays` (migration 0023), one row per user, indexed on `(birth_month, birth_day)`.
- No dedicated REST routes — birthday fields ride along on the existing `PUT /users/{id}/profile` request and are persisted via the `bndc_after_profile_update` action.
- Actions: `bndc_birthday_saved`.
- Filters: `bndc_birthday_should_save`, `bndc_birthday_upcoming_days`, `bndc_birthday_widget_limit`.
- Shortcode: `[bndc_birthdays]`.
- Widget: `BandhanCommunity\Modules\Birthdays\BirthdayWidget`.
