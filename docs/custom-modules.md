# Registering Custom Modules

Every feature is a module implementing `BandhanCommunity\Core\Module` (`includes/Core/Module.php`):

```php
interface Module {
    public function get_id(): string;                 // unique id, e.g. "my_feature"
    public function register( Loader $loader ): void; // add hooks via $loader, not add_action()
    public function register_rest_routes(): void;     // called on rest_api_init
}
```

## Register a free module

```php
add_filter( 'bndc_registered_modules', function ( array $modules, $plugin ) {
    $modules[] = new My_Feature_Module();
    return $modules;
}, 10, 2 );
```

## Register a Pro module

Pro modules are registered by the Pro plugin's `ProLoader` on the `bndc_register_pro_modules` action (filter list: `bndc_pro_modules`).

## Make the module toggleable

Add it to Settings → Modules via the `bndc_toggleable_modules` filter and guard your runtime code with `bndc_is_module_enabled( 'my_feature' )`. Disabled ids live in the `bndc_disabled_modules` option (opt-out model).

## Give the module its own settings panel

Modules get a gear button on their Settings → Modules card that opens a
dedicated settings panel (`?page=bndc-settings&tab=modules&module={id}`).
Register the panel and its fields — everything else (routing, header, save
form) is generic:

```php
// 1. Panel entry (id must match your bndc_toggleable_modules id).
add_filter( 'bndc_module_settings_panels', function ( array $panels ): array {
	$panels['my_feature'] = [
		'dashicon' => 'admin-generic',
		'intro'    => __( 'One-line description shown at the top of the panel.', 'my-textdomain' ),
		// Optional: 'url' => admin_url( 'admin.php?page=my-screen' )
		// makes the gear deep-link to your own admin screen instead.
	];
	return $panels;
} );

// 2. Fields, by convention (on admin_init):
//    group   bndc_settings_module_my_feature
//    page    bc-settings-module-my_feature
//    section bndc_section_module_my_feature
register_setting( 'bndc_settings_module_my_feature', 'bndc_my_option', [ /* … */ ] );
add_settings_section( 'bndc_section_module_my_feature', '', '__return_empty_string', 'bc-settings-module-my_feature' );
add_settings_field( 'bndc_my_option', __( 'My option', 'my-textdomain' ), $render_cb, 'bc-settings-module-my_feature', 'bndc_section_module_my_feature' );
```

If your module previously had its own sidebar tab, map the old tab key to the
panel via `bndc_settings_legacy_tab_aliases` so old URLs redirect.

## Conventions (see project rules)

- Feature parity across Member/Group/Single contexts.
- Ship the module settings panel together with the feature (see above) —
  the legacy `bndc_admin_settings_tabs` / `bndc_admin_settings_tab_nav` /
  `bndc_admin_settings_tab_content` hooks still exist for full custom tabs,
  but per-module panels are the standard.
- Every option must be wired to a runtime read point — never ship a dead setting.
- Reuse existing repositories/partials (e.g. the shared composer `views/partials/composer.php`).
