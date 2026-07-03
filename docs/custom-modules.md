# Registering Custom Modules

Every feature is a module implementing `BuddyCommunity\Core\Module` (`includes/Core/Module.php`):

```php
interface Module {
    public function get_id(): string;                 // unique id, e.g. "my_feature"
    public function register( Loader $loader ): void; // add hooks via $loader, not add_action()
    public function register_rest_routes(): void;     // called on rest_api_init
}
```

## Register a free module

```php
add_filter( 'bc_registered_modules', function ( array $modules, $plugin ) {
    $modules[] = new My_Feature_Module();
    return $modules;
}, 10, 2 );
```

## Register a Pro module

Pro modules are registered by the Pro plugin's `ProLoader` on the `bc_register_pro_modules` action (filter list: `bc_pro_modules`).

## Make the module toggleable

Add it to Settings → Modules via the `bc_toggleable_modules` filter and guard your runtime code with `bc_is_module_enabled( 'my_feature' )`. Disabled ids live in the `bc_disabled_modules` option (opt-out model).

## Conventions (see project rules)

- Feature parity across Member/Group/Single contexts.
- Ship the admin settings tab together with the feature (`bc_admin_settings_tabs`, `bc_admin_settings_tab_nav`, `bc_admin_settings_tab_content`).
- Reuse existing repositories/partials (e.g. the shared composer `views/partials/composer.php`).
