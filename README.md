# Bandhan Community

A modern, hook-driven WordPress community plugin — profiles, feeds, groups, messaging, and more.

## Requirements

- WordPress 6.3+
- PHP 8.1+
- MySQL 8.0+ / MariaDB 10.5+

## Installation

```bash
# 1. Clone the repo into wp-content/plugins/
cd wp-content/plugins
git clone https://github.com/nitinpatil544/bandhan-community.git

# 2. Install PHP dependencies
cd bandhan-community
composer install

# 3. Install JS dependencies and build assets
npm install
npm run build

# 4. Activate the plugin in WordPress Admin → Plugins
```

## Architecture

```
bandhan-community/
├── bandhan-community.php          # Entry point, constants, requirement checks
├── includes/
│   ├── Core/                   # Bootstrap, Loader, Activator, Options, Assets
│   ├── Modules/                # Feature modules (Profile, Feed, Groups…)
│   ├── REST/                   # REST API controllers and middleware
│   ├── Database/               # MigrationRunner, Repositories
│   └── Pro/                    # Pro module loader (licensed)
├── admin/                      # Admin views and assets
├── public/                     # Public views and assets
├── docs/                       # Developer documentation
└── tests/                      # PHPUnit, Jest, Playwright
```

## Developer Documentation

| Document | Description |
|----------|-------------|
| `docs/features/README.md` | **Feature documentation index** — one doc per free & Pro feature (usage + developer reference) |
| `docs/hooks.md` | All action and filter hooks |
| `docs/rest-api.md` | REST API endpoints reference |
| `docs/template-overrides.md` | How to override templates in your theme |
| `docs/custom-modules.md` | How to register custom modules |
| `docs/database.md` | Database schema and Repository API |

## Hooks Quick Start

```php
// Override avatar URL
add_filter( 'bndc_user_avatar_url', function( $url, $user_id, $size ) {
    return my_custom_avatar( $user_id, $size );
}, 10, 3 );

// Fire custom logic after a post is published
add_action( 'bndc_after_activity_posted', function( $activity_id, $data ) {
    my_notify_followers( $data['user_id'] );
}, 10, 2 );
```

## Template Overrides

Copy any template from `public/views/` into your theme under `bandhan-community/`:

```
your-theme/
└── bandhan-community/
    ├── feed/
    │   └── feed.php           # Overrides public/views/feed/feed.php
    └── profile/
        └── profile.php        # Overrides public/views/profile/profile.php
```

## REST API

Base URL: `/wp-json/bandhan-community/v1/`

All write endpoints require a valid nonce or Application Password.

```
GET    /feed                      Get paginated feed
POST   /feed                      Create a post
GET    /feed/{id}                 Get single activity
DELETE /feed/{id}                 Delete activity
GET    /users/{id}/profile        Get profile
PUT    /users/{id}/profile        Update profile
GET    /users/{id}/friends        Get friends list
POST   /users/{id}/friends        Send friend request
GET    /groups                    List groups
POST   /groups                    Create group
GET    /notifications             Get notifications
```

## Running Tests

```bash
# PHP unit tests
composer test

# JavaScript tests
npm run test:js

# End-to-end tests (requires running WordPress)
npm run e2e
```

## Coding Standards

```bash
# Check PHP code
composer lint

# Auto-fix PHP code
composer lint-fix
```

## Changelog

See [CHANGELOG.md](CHANGELOG.md).

## License

GPL-2.0-or-later — see [LICENSE](LICENSE).
