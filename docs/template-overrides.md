# Template Overrides

All front-end templates are loaded through `bc_get_template( $template, $args )` (`includes/helpers.php`), which supports theme overrides.

## Override a template in your theme

Copy the file from `public/views/` to `{your-theme}/buddycommunity/` keeping the relative path:

```
your-theme/
└── buddycommunity/
    ├── feed/feed.php        # overrides public/views/feed/feed.php
    └── profile/profile.php  # overrides public/views/profile/profile.php
```

`locate_template()` resolves child theme first, then parent theme, then falls back to the plugin file.

## Programmatic override

```php
add_filter( 'bc_template_path', function ( $file, $template, $args ) {
    if ( 'feed/feed.php' === $template ) {
        return MY_PLUGIN_DIR . 'templates/feed.php';
    }
    return $file;
}, 10, 3 );
```

`$args` are extracted into the template's local scope (`EXTR_SKIP`).
