# Template Overrides

All front-end templates are loaded through `bndc_get_template( $template, $args )` (`includes/helpers.php`), which supports theme overrides.

## Override a template in your theme

Copy the file from `public/views/` to `{your-theme}/bandhan-community/` keeping the relative path:

```
your-theme/
└── bandhan-community/
    ├── feed/feed.php        # overrides public/views/feed/feed.php
    └── profile/profile.php  # overrides public/views/profile/profile.php
```

`locate_template()` resolves child theme first, then parent theme, then falls back to the plugin file.

## Programmatic override

```php
add_filter( 'bndc_template_path', function ( $file, $template, $args ) {
    if ( 'feed/feed.php' === $template ) {
        return MY_PLUGIN_DIR . 'templates/feed.php';
    }
    return $file;
}, 10, 3 );
```

`$args` are extracted into the template's local scope (`EXTR_SKIP`).
