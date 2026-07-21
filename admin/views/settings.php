<?php
/**
 * Admin view: Settings
 *
 * @package BuddyCommunity
 */

if ( ! defined( 'ABSPATH' ) ) exit;
if ( ! current_user_can( 'manage_options' ) ) wp_die( esc_html__( 'Access denied.', 'buddycommunity' ) );

$saved          = isset( $_GET['settings-updated'] ) && $_GET['settings-updated'];
$pages_created  = isset( $_GET['pages-created'] ) && $_GET['pages-created'];
$demo_installed = isset( $_GET['demo-data-installed'] ) && $_GET['demo-data-installed'];
$demo_removed   = isset( $_GET['demo-data-removed'] ) && $_GET['demo-data-removed'];
$demo_error     = isset( $_GET['demo-data-error'] ) && $_GET['demo-data-error'] ? get_transient( 'bc_demo_data_error' ) : '';
if ( $demo_error ) {
	delete_transient( 'bc_demo_data_error' );
}

/**
 * Filter the list of valid settings tabs. Pro modules (e.g. Forum Pro) add
 * their own tab key here so its content can be rendered below.
 *
 * @since 1.4.0
 * @param string[] $valid_tabs Default tab keys.
 */
$valid_tabs  = (array) apply_filters( 'bc_admin_settings_tabs', [ 'modules', 'pages', 'feed', 'users-groups', 'search', 'moderation', 'notifications', 'appearance', 'footer', 'demo-data', 'advanced' ] );
$active_tab  = isset( $_GET['tab'] ) && in_array( $_GET['tab'], $valid_tabs, true )
	? sanitize_key( $_GET['tab'] )
	: 'modules';

$tab_url = fn( string $tab ) => add_query_arg( [ 'page' => 'bc-settings', 'tab' => $tab ], admin_url( 'admin.php' ) );

// NOTE: form submissions (create pages, page assignments, module toggles) are
// processed earlier on admin_init in Admin::handle_settings_forms() so the
// redirect happens before output — see that method.

// Single source of truth shared with Admin::handle_settings_forms() — see
// bc_community_pages() in includes/helpers.php. Pro modules (e.g. Membership)
// add their own entries here via the bc_community_pages filter, so a newly
// activated module's page shows up in this table automatically.
$page_map = bc_community_pages();

$all_set = true;
foreach ( $page_map as $opt => $p ) {
	if ( ! (int) get_option( $opt ) ) { $all_set = false; break; }
}
?>
<div class="wrap bc-admin-wrap">

	<!-- Page header -->
	<div class="bc-page-header">
		<div class="bc-page-header__left">
			<div class="bc-page-header__icon">
				<span class="dashicons dashicons-admin-settings"></span>
			</div>
			<div>
				<h1 class="bc-page-header__title"><?php esc_html_e( 'Settings', 'buddycommunity' ); ?></h1>
				<p class="bc-page-header__subtitle"><?php esc_html_e( 'Configure your BuddyCommunity installation', 'buddycommunity' ); ?></p>
			</div>
		</div>
	</div>

	<?php
	// Anchor so WordPress stops hoisting admin notices into the middle of the
	// header (between the title and subtitle). Notices land right below this.
	?>
	<hr class="wp-header-end" style="margin:0;border:0;height:0">

	<?php if ( $saved ) : ?>
	<div class="bc-admin-notice bc-admin-notice--success" role="status">
		<span class="bc-admin-notice__icon" aria-hidden="true">
			<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>
		</span>
		<div class="bc-admin-notice__body"><strong><?php esc_html_e( 'Settings saved.', 'buddycommunity' ); ?></strong> <?php esc_html_e( 'Your changes are now live.', 'buddycommunity' ); ?></div>
		<button type="button" class="bc-admin-notice__close" aria-label="<?php esc_attr_e( 'Dismiss', 'buddycommunity' ); ?>" onclick="this.closest('.bc-admin-notice').remove()">&times;</button>
	</div>
	<?php endif; ?>

	<?php if ( $pages_created ) : ?>
	<div class="bc-admin-notice bc-admin-notice--success" role="status">
		<span class="bc-admin-notice__icon" aria-hidden="true">
			<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>
		</span>
		<div class="bc-admin-notice__body"><strong><?php esc_html_e( 'Community pages created successfully!', 'buddycommunity' ); ?></strong></div>
		<button type="button" class="bc-admin-notice__close" aria-label="<?php esc_attr_e( 'Dismiss', 'buddycommunity' ); ?>" onclick="this.closest('.bc-admin-notice').remove()">&times;</button>
	</div>
	<?php endif; ?>

	<?php if ( $demo_installed ) : ?>
	<div class="bc-admin-notice bc-admin-notice--success" role="status">
		<span class="bc-admin-notice__icon" aria-hidden="true">
			<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>
		</span>
		<div class="bc-admin-notice__body"><strong><?php esc_html_e( 'Demo data installed.', 'buddycommunity' ); ?></strong> <?php esc_html_e( 'Sample members, groups, posts and forum content have been added.', 'buddycommunity' ); ?></div>
		<button type="button" class="bc-admin-notice__close" aria-label="<?php esc_attr_e( 'Dismiss', 'buddycommunity' ); ?>" onclick="this.closest('.bc-admin-notice').remove()">&times;</button>
	</div>
	<?php endif; ?>

	<?php if ( $demo_removed ) : ?>
	<div class="bc-admin-notice bc-admin-notice--success" role="status">
		<span class="bc-admin-notice__icon" aria-hidden="true">
			<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>
		</span>
		<div class="bc-admin-notice__body"><strong><?php esc_html_e( 'Demo data removed.', 'buddycommunity' ); ?></strong></div>
		<button type="button" class="bc-admin-notice__close" aria-label="<?php esc_attr_e( 'Dismiss', 'buddycommunity' ); ?>" onclick="this.closest('.bc-admin-notice').remove()">&times;</button>
	</div>
	<?php endif; ?>

	<?php if ( $demo_error ) : ?>
	<div class="bc-admin-notice bc-admin-notice--error" role="alert">
		<span class="bc-admin-notice__icon" aria-hidden="true">
			<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
		</span>
		<div class="bc-admin-notice__body"><strong><?php esc_html_e( 'Could not install demo data.', 'buddycommunity' ); ?></strong> <?php echo esc_html( $demo_error ); ?></div>
		<button type="button" class="bc-admin-notice__close" aria-label="<?php esc_attr_e( 'Dismiss', 'buddycommunity' ); ?>" onclick="this.closest('.bc-admin-notice').remove()">&times;</button>
	</div>
	<?php endif; ?>

	<!-- Sticky topbar: brand, version, instant search, save -->
	<div class="bc-settings-topbar">
		<div class="bc-settings-topbar__brand">
			<span class="bc-settings-topbar__logo dashicons dashicons-groups" aria-hidden="true"></span>
			<strong><?php esc_html_e( 'BuddyCommunity', 'buddycommunity' ); ?></strong>
			<?php if ( defined( 'BC_VERSION' ) ) : ?>
				<span class="bc-pill bc-pill--primary">v<?php echo esc_html( BC_VERSION ); ?></span>
			<?php endif; ?>
		</div>
		<div class="bc-settings-topbar__search">
			<span class="dashicons dashicons-search" aria-hidden="true"></span>
			<input type="search" id="bc-settings-search"
				placeholder="<?php esc_attr_e( 'Search settings…  ( / )', 'buddycommunity' ); ?>"
				aria-label="<?php esc_attr_e( 'Search settings', 'buddycommunity' ); ?>" autocomplete="off">
		</div>
		<button type="button" id="bc-topbar-save" class="bc-action-btn bc-action-btn--primary" style="display:none">
			<?php esc_html_e( 'Save Changes', 'buddycommunity' ); ?>
		</button>
	</div>

	<div class="bc-settings-layout">

	<!-- Left sidebar navigation (same tab links + Pro hook as before) -->
	<aside class="bc-settings-nav">
	<nav class="bc-filter-tabs">
		<a href="<?php echo esc_url( $tab_url( 'modules' ) ); ?>"
		   class="bc-filter-tab <?php echo $active_tab === 'modules' ? 'bc-filter-tab--active' : ''; ?>">
			<span class="dashicons dashicons-screenoptions" style="font-size:14px;width:14px;height:14px;line-height:1.2"></span>
			<?php esc_html_e( 'Modules', 'buddycommunity' ); ?>
		</a>
		<a href="<?php echo esc_url( $tab_url( 'pages' ) ); ?>"
		   class="bc-filter-tab <?php echo $active_tab === 'pages' ? 'bc-filter-tab--active' : ''; ?>">
			<span class="dashicons dashicons-admin-page" style="font-size:14px;width:14px;height:14px;line-height:1.2"></span>
			<?php esc_html_e( 'Pages', 'buddycommunity' ); ?>
		</a>
		<a href="<?php echo esc_url( $tab_url( 'feed' ) ); ?>"
		   class="bc-filter-tab <?php echo $active_tab === 'feed' ? 'bc-filter-tab--active' : ''; ?>">
			<span class="dashicons dashicons-rss" style="font-size:14px;width:14px;height:14px;line-height:1.2"></span>
			<?php esc_html_e( 'Feed', 'buddycommunity' ); ?>
		</a>
		<a href="<?php echo esc_url( $tab_url( 'users-groups' ) ); ?>"
		   class="bc-filter-tab <?php echo $active_tab === 'users-groups' ? 'bc-filter-tab--active' : ''; ?>">
			<span class="dashicons dashicons-admin-users" style="font-size:14px;width:14px;height:14px;line-height:1.2"></span>
			<?php
			// Tab key stays 'users-groups' for URL back-compat; group settings
			// moved to their module panel (Modules → Groups ⚙), so the label
			// now reflects what's actually here.
			esc_html_e( 'Users', 'buddycommunity' );
			?>
		</a>
		<a href="<?php echo esc_url( $tab_url( 'search' ) ); ?>"
		   class="bc-filter-tab <?php echo $active_tab === 'search' ? 'bc-filter-tab--active' : ''; ?>">
			<span class="dashicons dashicons-search" style="font-size:14px;width:14px;height:14px;line-height:1.2"></span>
			<?php esc_html_e( 'Search', 'buddycommunity' ); ?>
		</a>
		<a href="<?php echo esc_url( $tab_url( 'moderation' ) ); ?>"
		   class="bc-filter-tab <?php echo $active_tab === 'moderation' ? 'bc-filter-tab--active' : ''; ?>">
			<span class="dashicons dashicons-shield" style="font-size:14px;width:14px;height:14px;line-height:1.2"></span>
			<?php esc_html_e( 'Moderation', 'buddycommunity' ); ?>
		</a>
		<a href="<?php echo esc_url( $tab_url( 'notifications' ) ); ?>"
		   class="bc-filter-tab <?php echo $active_tab === 'notifications' ? 'bc-filter-tab--active' : ''; ?>">
			<span class="dashicons dashicons-bell" style="font-size:14px;width:14px;height:14px;line-height:1.2"></span>
			<?php esc_html_e( 'Notifications', 'buddycommunity' ); ?>
		</a>
		<a href="<?php echo esc_url( $tab_url( 'appearance' ) ); ?>"
		   class="bc-filter-tab <?php echo $active_tab === 'appearance' ? 'bc-filter-tab--active' : ''; ?>">
			<span class="dashicons dashicons-art" style="font-size:14px;width:14px;height:14px;line-height:1.2"></span>
			<?php esc_html_e( 'Appearance', 'buddycommunity' ); ?>
		</a>
		<a href="<?php echo esc_url( $tab_url( 'footer' ) ); ?>"
		   class="bc-filter-tab <?php echo $active_tab === 'footer' ? 'bc-filter-tab--active' : ''; ?>">
			<span class="dashicons dashicons-editor-insertmore" style="font-size:14px;width:14px;height:14px;line-height:1.2"></span>
			<?php esc_html_e( 'Footer', 'buddycommunity' ); ?>
		</a>
		<a href="<?php echo esc_url( $tab_url( 'demo-data' ) ); ?>"
		   class="bc-filter-tab <?php echo $active_tab === 'demo-data' ? 'bc-filter-tab--active' : ''; ?>">
			<span class="dashicons dashicons-database" style="font-size:14px;width:14px;height:14px;line-height:1.2"></span>
			<?php esc_html_e( 'Demo Data', 'buddycommunity' ); ?>
		</a>
		<a href="<?php echo esc_url( $tab_url( 'advanced' ) ); ?>"
		   class="bc-filter-tab <?php echo $active_tab === 'advanced' ? 'bc-filter-tab--active' : ''; ?>">
			<span class="dashicons dashicons-admin-tools" style="font-size:14px;width:14px;height:14px;line-height:1.2"></span>
			<?php esc_html_e( 'Advanced', 'buddycommunity' ); ?>
		</a>
		<?php
		/**
		 * Render extra settings tab links (Pro modules hook here).
		 *
		 * @since 1.4.0
		 * @param string   $active_tab Currently active tab key.
		 * @param callable $tab_url    Helper that builds a tab URL from a key.
		 */
		do_action( 'bc_admin_settings_tab_nav', $active_tab, $tab_url );
		?>
	</nav>
	</aside>

	<!-- Main content -->
	<div class="bc-settings-main">
	<div class="bc-admin-grid bc-admin-grid--2col">

		<!-- Main column -->
		<div style="display:flex;flex-direction:column;gap:16px">

			<?php if ( $active_tab === 'modules' ) :

				// ── Module settings panel routing ─────────────────────────────
				// ?tab=modules&module={id} opens the module's own settings panel
				// (the gear button on its card). Panels are declared in the
				// bc_module_settings_panels() registry; anything not registered
				// falls through to the grid.
				$bc_all_modules  = bc_toggleable_modules();
				$bc_panels       = bc_module_settings_panels();
				$bc_panel_id     = isset( $_GET['module'] ) ? sanitize_key( wp_unslash( $_GET['module'] ) ) : '';
				// Registry entries with a 'url' deep-link to their own admin
				// screen instead of a convention panel — never route those here.
				if ( '' !== $bc_panel_id && (
					! isset( $bc_panels[ $bc_panel_id ] )
					|| isset( $bc_panels[ $bc_panel_id ]['url'] )
					|| ! isset( $bc_all_modules[ $bc_panel_id ] )
				) ) {
					$bc_panel_id = '';
				}
			?>

			<?php if ( $bc_panel_id ) :
				$bc_panel      = $bc_panels[ $bc_panel_id ];
				$bc_module     = $bc_all_modules[ $bc_panel_id ];
				$bc_is_pro_mod = ! empty( $bc_module['pro'] );
				$bc_locked     = $bc_is_pro_mod && ! bc_is_pro();
				$bc_enabled    = bc_is_module_enabled( $bc_panel_id );
			?>

			<!-- Module settings panel: <?php echo esc_html( $bc_module['label'] ); ?> -->
			<div id="bc-settings-notice" style="display:none" class="notice" role="alert"><p></p></div>

			<div class="bc-module-panel-head">
				<a href="<?php echo esc_url( $tab_url( 'modules' ) ); ?>" class="bc-module-panel-head__back">
					<span class="dashicons dashicons-arrow-left-alt2" aria-hidden="true"></span>
					<?php esc_html_e( 'All modules', 'buddycommunity' ); ?>
				</a>
			</div>

			<div class="bc-settings-section">
				<h2 class="bc-settings-section__title">
					<span aria-hidden="true" style="font-size:16px;line-height:1"><?php echo esc_html( $bc_module['icon'] ); ?></span>
					<?php echo esc_html( $bc_module['label'] ); ?>
					<?php if ( $bc_is_pro_mod ) : ?><span class="bc-module-card__pro">PRO</span><?php endif; ?>
					<?php if ( $bc_enabled ) : ?>
						<span class="bc-pill bc-pill--success" style="margin-left:auto"><?php esc_html_e( 'Enabled', 'buddycommunity' ); ?></span>
					<?php else : ?>
						<span class="bc-pill bc-pill--neutral" style="margin-left:auto"><?php esc_html_e( 'Disabled', 'buddycommunity' ); ?></span>
					<?php endif; ?>
				</h2>
				<div style="padding:16px 20px 8px">
					<p style="font-size:13px;color:var(--bc-a-text-2);margin:0 0 4px">
						<?php echo esc_html( $bc_panel['intro'] ); ?>
						<?php if ( ! $bc_enabled && ! $bc_locked ) : ?>
							<em><?php esc_html_e( 'This module is currently turned off — settings are saved but take effect once it is enabled again.', 'buddycommunity' ); ?></em>
						<?php endif; ?>
					</p>
				</div>

				<?php if ( $bc_locked ) : ?>
					<div style="padding:0 20px 20px">
						<div class="bc-admin-notice bc-admin-notice--warning" role="status" style="margin:0">
							<div class="bc-admin-notice__body">
								<strong><?php esc_html_e( 'This is a Pro feature.', 'buddycommunity' ); ?></strong>
								<?php esc_html_e( 'Upgrade to BuddyCommunity Pro to enable and configure it.', 'buddycommunity' ); ?>
								<a href="https://buddycommunity.io/pro" target="_blank" rel="noopener"><?php esc_html_e( 'Learn more →', 'buddycommunity' ); ?></a>
							</div>
						</div>
					</div>
				<?php else : ?>
					<div class="bc-settings-section__body" style="border-top:1px solid var(--bc-a-border)">
						<form method="post" action="options.php">
							<?php
							settings_fields( 'bc_settings_module_' . $bc_panel_id );
							// Every section registered on this module's settings
							// page renders here (Pro modules append their own
							// sections to the same page — e.g. Forum Pro).
							do_settings_sections( 'bc-settings-module-' . $bc_panel_id );
							submit_button( __( 'Save Settings', 'buddycommunity' ), 'primary', 'submit', true, [ 'style' => 'font-size:13px;padding:8px 20px;height:auto' ] );
							?>
						</form>
					</div>
				<?php endif; ?>
			</div>

			<?php else :

				// ── Modules grid ──────────────────────────────────────────────
				$bc_free_modules = array_filter( $bc_all_modules, static fn( array $m ): bool => empty( $m['pro'] ) );
				$bc_pro_modules  = array_filter( $bc_all_modules, static fn( array $m ): bool => ! empty( $m['pro'] ) );
				$bc_enabled_count  = count( array_filter( array_keys( $bc_all_modules ), 'bc_is_module_enabled' ) );
				$bc_disabled_count = count( $bc_all_modules ) - $bc_enabled_count;

				// Shared card renderer for the Free and Pro groups below —
				// markup (label, switch, names, nonce payload) is identical to
				// the previous single grid, plus the gear link for modules
				// registered in bc_module_settings_panels().
				$bc_render_module_card = static function ( string $bc_mid, array $bc_mod ) use ( $bc_panels ): void {
					$bc_enabled = bc_is_module_enabled( $bc_mid );
					$bc_locked  = ! empty( $bc_mod['pro'] ) && ! bc_is_pro();
					?>
					<label class="bc-module-card bc-module-card--stack <?php echo $bc_locked ? 'is-locked' : ''; ?>"
					       data-bc-tier="<?php echo empty( $bc_mod['pro'] ) ? 'free' : 'pro'; ?>"
					       data-bc-state="<?php echo $bc_enabled ? 'on' : 'off'; ?>">
						<span class="bc-module-card__top">
							<span class="bc-module-card__icon" aria-hidden="true"><?php echo esc_html( $bc_mod['icon'] ); ?></span>
							<span class="bc-module-card__controls">
								<?php if ( isset( $bc_panels[ $bc_mid ] ) && ! $bc_locked ) : ?>
									<a class="bc-module-card__gear" href="<?php echo esc_url( $bc_panels[ $bc_mid ]['url'] ?? bc_module_settings_url( $bc_mid ) ); ?>"
									   title="<?php echo esc_attr( sprintf(
											/* translators: %s = module name */
											__( '%s settings', 'buddycommunity' ),
											$bc_mod['label']
										) ); ?>"
									   aria-label="<?php echo esc_attr( sprintf(
											/* translators: %s = module name */
											__( '%s settings', 'buddycommunity' ),
											$bc_mod['label']
										) ); ?>">
										<span class="dashicons dashicons-admin-generic" aria-hidden="true"></span>
									</a>
								<?php endif; ?>
								<?php if ( $bc_locked ) : ?>
									<?php if ( $bc_enabled ) : ?><input type="hidden" name="bc_modules[]" value="<?php echo esc_attr( $bc_mid ); ?>"><?php endif; ?>
									<span class="bc-switch bc-switch--locked" title="<?php esc_attr_e( 'Requires Pro', 'buddycommunity' ); ?>">
										<input type="checkbox" disabled <?php checked( $bc_enabled ); ?>>
										<span class="bc-switch__track"></span>
									</span>
								<?php else : ?>
									<span class="bc-switch">
										<input type="checkbox" name="bc_modules[]" value="<?php echo esc_attr( $bc_mid ); ?>" <?php checked( $bc_enabled ); ?>>
										<span class="bc-switch__track"></span>
									</span>
								<?php endif; ?>
							</span>
						</span>
						<span class="bc-module-card__name">
							<?php echo esc_html( $bc_mod['label'] ); ?>
							<?php if ( ! empty( $bc_mod['pro'] ) ) : ?><span class="bc-module-card__pro">PRO</span><?php endif; ?>
						</span>
						<span class="bc-module-card__desc"><?php echo esc_html( $bc_mod['desc'] ); ?></span>
					</label>
					<?php
				};
			?>

			<!-- Feature modules -->
			<div class="bc-settings-section">
				<h2 class="bc-settings-section__title">
					<span class="dashicons dashicons-screenoptions" style="font-size:14px;width:14px;height:14px;line-height:1.2;color:var(--bc-a-primary)"></span>
					<?php esc_html_e( 'Feature modules', 'buddycommunity' ); ?>
				</h2>
				<div style="padding:16px 20px 8px">
					<p style="font-size:13px;color:var(--bc-a-text-2);margin:0 0 12px">
						<?php esc_html_e( 'Turn community features on or off. Disabled features are completely removed — their pages, buttons and data interactions stop loading. Core features (feed, profiles, notifications, search, moderation) are always on.', 'buddycommunity' ); ?>
						<?php esc_html_e( 'Modules with a gear icon have their own settings.', 'buddycommunity' ); ?>
					</p>

					<!-- Quick filters (client-side only) -->
					<div class="bc-module-filters" role="group" aria-label="<?php esc_attr_e( 'Filter modules', 'buddycommunity' ); ?>">
						<button type="button" class="bc-module-filter is-active" data-bc-filter="all"><?php esc_html_e( 'All', 'buddycommunity' ); ?> <span class="bc-module-filter__count"><?php echo esc_html( number_format_i18n( count( $bc_all_modules ) ) ); ?></span></button>
						<button type="button" class="bc-module-filter" data-bc-filter="free"><?php esc_html_e( 'Free', 'buddycommunity' ); ?> <span class="bc-module-filter__count"><?php echo esc_html( number_format_i18n( count( $bc_free_modules ) ) ); ?></span></button>
						<button type="button" class="bc-module-filter" data-bc-filter="pro"><?php esc_html_e( 'Pro', 'buddycommunity' ); ?> <span class="bc-module-filter__count"><?php echo esc_html( number_format_i18n( count( $bc_pro_modules ) ) ); ?></span></button>
						<button type="button" class="bc-module-filter" data-bc-filter="on"><?php esc_html_e( 'Enabled', 'buddycommunity' ); ?> <span class="bc-module-filter__count"><?php echo esc_html( number_format_i18n( $bc_enabled_count ) ); ?></span></button>
						<button type="button" class="bc-module-filter" data-bc-filter="off"><?php esc_html_e( 'Disabled', 'buddycommunity' ); ?> <span class="bc-module-filter__count"><?php echo esc_html( number_format_i18n( $bc_disabled_count ) ); ?></span></button>
					</div>

					<form method="post">
						<?php wp_nonce_field( 'bc_save_modules' ); ?>

						<?php if ( $bc_free_modules ) : ?>
							<h3 class="bc-module-group-title" data-bc-group="free"><?php esc_html_e( 'Free features', 'buddycommunity' ); ?></h3>
							<div class="bc-modules-grid" data-bc-group="free">
								<?php foreach ( $bc_free_modules as $bc_mid => $bc_mod ) { $bc_render_module_card( (string) $bc_mid, $bc_mod ); } ?>
							</div>
						<?php endif; ?>

						<?php if ( $bc_pro_modules ) : ?>
							<h3 class="bc-module-group-title" data-bc-group="pro"><?php esc_html_e( 'Pro features', 'buddycommunity' ); ?></h3>
							<div class="bc-modules-grid" data-bc-group="pro">
								<?php foreach ( $bc_pro_modules as $bc_mid => $bc_mod ) { $bc_render_module_card( (string) $bc_mid, $bc_mod ); } ?>
							</div>
						<?php endif; ?>

						<div style="padding:16px 0 4px">
							<button type="submit" name="bc_save_modules" value="1" class="button button-primary">
								<?php esc_html_e( 'Save modules', 'buddycommunity' ); ?>
							</button>
						</div>
					</form>
				</div>
			</div>

			<script>
			// Modules grid quick filters — visual only, never touches form state.
			( function () {
				var chips = document.querySelectorAll( '.bc-module-filter' );
				if ( ! chips.length ) { return; }
				chips.forEach( function ( chip ) {
					chip.addEventListener( 'click', function () {
						chips.forEach( function ( c ) { c.classList.remove( 'is-active' ); } );
						chip.classList.add( 'is-active' );
						var f = chip.getAttribute( 'data-bc-filter' );
						document.querySelectorAll( '.bc-module-card[data-bc-tier]' ).forEach( function ( card ) {
							var show = f === 'all'
								|| ( f === 'free' && card.getAttribute( 'data-bc-tier' ) === 'free' )
								|| ( f === 'pro'  && card.getAttribute( 'data-bc-tier' ) === 'pro' )
								|| ( f === 'on'   && card.getAttribute( 'data-bc-state' ) === 'on' )
								|| ( f === 'off'  && card.getAttribute( 'data-bc-state' ) === 'off' );
							card.style.display = show ? '' : 'none';
						} );
						// Hide a group heading (and its grid) when every card in it is filtered out.
						document.querySelectorAll( '.bc-modules-grid[data-bc-group]' ).forEach( function ( grid ) {
							var any = Array.prototype.some.call(
								grid.querySelectorAll( '.bc-module-card' ),
								function ( c ) { return c.style.display !== 'none'; }
							);
							grid.style.display = any ? '' : 'none';
							var title = document.querySelector( '.bc-module-group-title[data-bc-group="' + grid.getAttribute( 'data-bc-group' ) + '"]' );
							if ( title ) { title.style.display = any ? '' : 'none'; }
						} );
					} );
				} );
				// Keep data-bc-state in sync while toggling (before save), so the
				// Enabled/Disabled filters reflect what the admin is about to save.
				document.querySelectorAll( '.bc-module-card .bc-switch input[type=checkbox]:not([disabled])' ).forEach( function ( cb ) {
					cb.addEventListener( 'change', function () {
						var card = cb.closest( '.bc-module-card' );
						if ( card ) { card.setAttribute( 'data-bc-state', cb.checked ? 'on' : 'off' ); }
					} );
				} );
			} )();
			</script>

			<?php endif; // module panel vs grid ?>

			<?php endif; // modules tab ?>

			<?php if ( $active_tab === 'pages' ) : ?>

			<!-- Community Pages -->
			<div class="bc-settings-section">
				<h2 class="bc-settings-section__title">
					<span class="dashicons dashicons-admin-page" style="font-size:14px;width:14px;height:14px;line-height:1.2;color:var(--bc-a-primary)"></span>
					<?php esc_html_e( 'Community Pages', 'buddycommunity' ); ?>
				</h2>
				<div style="padding:16px 20px 8px">
					<p style="font-size:13px;color:var(--bc-a-text-2);margin:0 0 14px">
						<?php esc_html_e( 'Each community feature needs a dedicated WordPress page with the corresponding shortcode.', 'buddycommunity' ); ?>
					</p>
					<?php if ( ! $all_set ) : ?>
					<form method="post" style="margin-bottom:16px">
						<?php wp_nonce_field( 'bc_create_pages' ); ?>
						<input type="hidden" name="bc_create_pages" value="1">
						<button type="submit" class="bc-action-btn bc-action-btn--primary" style="font-size:13px;padding:8px 16px">
							<?php esc_html_e( 'Create all pages automatically', 'buddycommunity' ); ?>
						</button>
						<span style="color:var(--bc-a-text-3);font-size:12px;margin-left:10px"><?php esc_html_e( 'Recommended for new installs', 'buddycommunity' ); ?></span>
					</form>
					<?php endif; ?>
				</div>
				<form method="post">
					<?php wp_nonce_field( 'bc_page_assignments' ); ?>
					<input type="hidden" name="bc_save_page_assignments" value="1">
					<table class="bc-page-assign-table">
						<?php foreach ( $page_map as $opt => $p ) :
							$page_id = (int) get_option( $opt );
						?>
						<tr>
							<td>
								<span style="font-weight:600;font-size:13px;color:var(--bc-a-text)"><?php echo esc_html( $p['title'] ); ?></span>
								<div style="font-family:monospace;font-size:11px;color:var(--bc-a-primary);margin-top:2px"><?php echo esc_html( $p['shortcode'] ); ?></div>
							</td>
							<td>
								<?php wp_dropdown_pages( [
									'name'              => esc_attr( $opt ),
									'selected'          => $page_id,
									'show_option_none'  => __( '— Not assigned —', 'buddycommunity' ),
									'option_none_value' => '0',
									'class'             => '',
								] ); ?>
							</td>
							<td style="width:80px">
								<?php if ( $page_id ) : ?>
									<span class="bc-pill bc-pill--success"><?php esc_html_e( 'Active', 'buddycommunity' ); ?></span>
								<?php else : ?>
									<span class="bc-pill bc-pill--neutral"><?php esc_html_e( 'Not set', 'buddycommunity' ); ?></span>
								<?php endif; ?>
							</td>
							<td style="width:110px">
								<?php if ( $page_id ) : ?>
									<a href="<?php echo esc_url( get_permalink( $page_id ) ); ?>" target="_blank" rel="noopener"
									   class="bc-action-btn bc-action-btn--ghost" style="font-size:11px;padding:4px 10px;height:auto">
										<span class="dashicons dashicons-external" style="font-size:13px;width:13px;height:13px;line-height:1"></span>
										<?php esc_html_e( 'View', 'buddycommunity' ); ?>
									</a>
								<?php else : ?>
									<button type="submit" name="bc_create_single_page" value="<?php echo esc_attr( $opt ); ?>"
										class="bc-action-btn bc-action-btn--primary" style="font-size:11px;padding:4px 10px;height:auto"
										title="<?php echo esc_attr( sprintf(
											/* translators: %s = page title, e.g. "Membership" */
											__( 'Create the %s page now', 'buddycommunity' ),
											$p['title']
										) ); ?>">
										<span class="dashicons dashicons-plus-alt2" style="font-size:12px;width:12px;height:12px;line-height:1"></span>
										<?php esc_html_e( 'Create', 'buddycommunity' ); ?>
									</button>
								<?php endif; ?>
							</td>
						</tr>
						<?php endforeach; ?>
					</table>
					<div style="padding:14px 20px;border-top:1px solid var(--bc-a-border)">
						<button type="submit" class="bc-action-btn bc-action-btn--primary" style="font-size:13px;padding:8px 16px">
							<?php esc_html_e( 'Save page assignments', 'buddycommunity' ); ?>
						</button>
					</div>
				</form>
			</div>

			<?php endif; // pages ?>

			<?php if ( $active_tab === 'feed' ) : ?>

			<div id="bc-settings-notice" style="display:none" class="notice" role="alert"><p></p></div>
			<form method="post" action="options.php">
				<?php settings_fields( 'bc_settings_feed' ); ?>
				<div class="bc-settings-section">
					<h2 class="bc-settings-section__title">
						<span class="dashicons dashicons-rss" style="font-size:14px;width:14px;height:14px;line-height:1.2;color:var(--bc-a-primary)"></span>
						<?php esc_html_e( 'Feed', 'buddycommunity' ); ?>
					</h2>
					<div class="bc-settings-section__body">
						<table class="form-table" role="presentation"><tbody>
							<?php do_settings_fields( 'bc-settings-feed', 'bc_section_feed' ); ?>
						</tbody></table>
					</div>
				</div>
				<div style="padding:4px 0">
					<?php submit_button( __( 'Save Settings', 'buddycommunity' ), 'primary', 'submit', true, [ 'style' => 'font-size:13px;padding:8px 20px;height:auto' ] ); ?>
				</div>
			</form>

			<?php elseif ( $active_tab === 'users-groups' ) : ?>

			<div id="bc-settings-notice" style="display:none" class="notice" role="alert"><p></p></div>
			<form method="post" action="options.php">
				<?php settings_fields( 'bc_settings_users_groups' ); ?>
				<div class="bc-settings-section">
					<h2 class="bc-settings-section__title">
						<span class="dashicons dashicons-admin-users" style="font-size:14px;width:14px;height:14px;line-height:1.2;color:var(--bc-a-primary)"></span>
						<?php esc_html_e( 'Users', 'buddycommunity' ); ?>
					</h2>
					<div class="bc-settings-section__body">
						<table class="form-table" role="presentation"><tbody>
							<?php do_settings_fields( 'bc-settings-users-groups', 'bc_section_users' ); ?>
						</tbody></table>
						<div class="bc-settings-note" style="display:flex;gap:10px;align-items:flex-start;margin-top:20px;padding:14px 16px;background:var(--bc-a-bg,#f7f8fc);border:1px solid var(--bc-a-border,#e4e7f1);border-radius:10px">
							<span class="dashicons dashicons-info-outline" style="color:var(--bc-a-primary,#5b6af0);font-size:18px;width:18px;height:18px;line-height:1.4;flex:none"></span>
							<div style="font-size:13px;line-height:1.6;color:var(--bc-a-text-2,#6b7094)">
								<p style="margin:0 0 6px">
									<?php
									printf(
										/* translators: %s = link to the Groups module settings panel */
										esc_html__( 'Looking for group settings (limits, privacy, type badges)? They now live with the module: %s.', 'buddycommunity' ),
										'<a href="' . esc_url( bc_module_settings_url( 'groups' ) ) . '">' . esc_html__( 'Modules → Groups', 'buddycommunity' ) . '</a>'
									);
									?>
								</p>
								<p style="margin:0">
									<?php
									printf(
										/* translators: %s = link to the Profile Fields manager */
										esc_html__( 'Custom member profile fields (registration, profiles, directory) are managed under %s.', 'buddycommunity' ),
										'<a href="' . esc_url( add_query_arg( 'page', 'bc-profile-fields', admin_url( 'admin.php' ) ) ) . '">' . esc_html__( 'BuddyCommunity → Profile Fields', 'buddycommunity' ) . '</a>'
									);
									?>
								</p>
							</div>
						</div>
					</div>
				</div>
				<div style="padding:4px 0">
					<?php submit_button( __( 'Save Settings', 'buddycommunity' ), 'primary', 'submit', true, [ 'style' => 'font-size:13px;padding:8px 20px;height:auto' ] ); ?>
				</div>
			</form>

			<?php elseif ( $active_tab === 'search' ) : ?>

			<div id="bc-settings-notice" style="display:none" class="notice" role="alert"><p></p></div>
			<form method="post" action="options.php">
				<?php settings_fields( 'bc_settings_search' ); ?>
				<div class="bc-settings-section">
					<h2 class="bc-settings-section__title">
						<span class="dashicons dashicons-search" style="font-size:14px;width:14px;height:14px;line-height:1.2;color:var(--bc-a-primary)"></span>
						<?php esc_html_e( 'Global Search', 'buddycommunity' ); ?>
					</h2>
					<div style="padding:16px 20px 8px">
						<p style="font-size:13px;color:var(--bc-a-text-2);margin:0 0 16px">
							<?php esc_html_e( 'Choose which content types appear in the site-wide search (the "All" tab on the Search page). Turning a type off removes its section from search results everywhere, without affecting its own dedicated page.', 'buddycommunity' ); ?>
						</p>
					</div>
					<div class="bc-settings-section__body">
						<table class="form-table" role="presentation"><tbody>
							<?php do_settings_fields( 'bc-settings-search', 'bc_section_search' ); ?>
						</tbody></table>
					</div>
				</div>
				<div style="padding:4px 0">
					<?php submit_button( __( 'Save Settings', 'buddycommunity' ), 'primary', 'submit', true, [ 'style' => 'font-size:13px;padding:8px 20px;height:auto' ] ); ?>
				</div>
			</form>

			<?php elseif ( $active_tab === 'moderation' ) : ?>

			<div id="bc-settings-notice" style="display:none" class="notice" role="alert"><p></p></div>
			<form method="post" action="options.php">
				<?php settings_fields( 'bc_settings_moderation' ); ?>
				<div class="bc-settings-section">
					<h2 class="bc-settings-section__title">
						<span class="dashicons dashicons-shield" style="font-size:14px;width:14px;height:14px;line-height:1.2;color:var(--bc-a-primary)"></span>
						<?php esc_html_e( 'Content Moderation', 'buddycommunity' ); ?>
					</h2>
					<div class="bc-settings-section__body">
						<table class="form-table" role="presentation"><tbody>
							<?php do_settings_fields( 'bc-settings-moderation', 'bc_section_moderation' ); ?>
						</tbody></table>
					</div>
				</div>
				<div style="padding:4px 0">
					<?php submit_button( __( 'Save Settings', 'buddycommunity' ), 'primary', 'submit', true, [ 'style' => 'font-size:13px;padding:8px 20px;height:auto' ] ); ?>
				</div>
			</form>

			<?php elseif ( $active_tab === 'notifications' ) : ?>

			<div id="bc-settings-notice" style="display:none" class="notice" role="alert"><p></p></div>
			<form method="post" action="options.php">
				<?php settings_fields( 'bc_settings_notifications' ); ?>
				<div class="bc-settings-section">
					<h2 class="bc-settings-section__title">
						<span class="dashicons dashicons-bell" style="font-size:14px;width:14px;height:14px;line-height:1.2;color:var(--bc-a-primary)"></span>
						<?php esc_html_e( 'Notifications', 'buddycommunity' ); ?>
					</h2>
					<div class="bc-settings-section__body">
						<table class="form-table" role="presentation"><tbody>
							<?php do_settings_fields( 'bc-settings-notifications', 'bc_section_notifications' ); ?>
						</tbody></table>
					</div>
				</div>
				<div style="padding:4px 0">
					<?php submit_button( __( 'Save Settings', 'buddycommunity' ), 'primary', 'submit', true, [ 'style' => 'font-size:13px;padding:8px 20px;height:auto' ] ); ?>
				</div>
			</form>

			<?php elseif ( $active_tab === 'appearance' ) : ?>

			<div id="bc-settings-notice" style="display:none" class="notice" role="alert"><p></p></div>
			<form method="post" action="options.php">
				<?php settings_fields( 'bc_settings_appearance' ); ?>
				<div class="bc-settings-section">
					<h2 class="bc-settings-section__title">
						<span class="dashicons dashicons-art" style="font-size:14px;width:14px;height:14px;line-height:1.2;color:var(--bc-a-primary)"></span>
						<?php esc_html_e( 'Appearance', 'buddycommunity' ); ?>
					</h2>
					<div class="bc-settings-section__body">
						<table class="form-table" role="presentation"><tbody>
							<?php do_settings_fields( 'bc-settings-appearance', 'bc_section_appearance' ); ?>
						</tbody></table>
					</div>
				</div>
				<div style="padding:4px 0">
					<?php submit_button( __( 'Save Settings', 'buddycommunity' ), 'primary', 'submit', true, [ 'style' => 'font-size:13px;padding:8px 20px;height:auto' ] ); ?>
				</div>
			</form>

			<?php elseif ( $active_tab === 'footer' ) : ?>

			<div id="bc-settings-notice" style="display:none" class="notice" role="alert"><p></p></div>
			<form method="post" action="options.php" id="bc-footer-settings-form">
				<?php settings_fields( 'bc_settings_footer' ); ?>
				<div class="bc-settings-section">
					<h2 class="bc-settings-section__title">
						<span class="dashicons dashicons-editor-insertmore" style="font-size:14px;width:14px;height:14px;line-height:1.2;color:var(--bc-a-primary)"></span>
						<?php esc_html_e( 'Community Footer', 'buddycommunity' ); ?>
					</h2>
					<div class="bc-settings-section__body">
						<table class="form-table" role="presentation"><tbody>
							<?php do_settings_fields( 'bc-settings-footer', 'bc_section_footer' ); ?>
						</tbody></table>
					</div>
				</div>
				<div style="padding:4px 0">
					<?php submit_button( __( 'Save Settings', 'buddycommunity' ), 'primary', 'submit', true, [ 'style' => 'font-size:13px;padding:8px 20px;height:auto' ] ); ?>
				</div>
			</form>
			<script>
			// Footer repeaters (links + social): add/remove rows, and serialise
			// all rows into the hidden JSON input on submit. The server-side
			// sanitizers (Admin::sanitize_footer_links/_social) re-validate
			// everything, so this JS is a convenience, not a trust boundary.
			( function () {
				function serialise( repeater ) {
					var rows = [];
					repeater.querySelectorAll( '.bc-footer-repeater__rows .bc-footer-repeater__row' ).forEach( function ( row ) {
						var data = {};
						row.querySelectorAll( '[data-bc-field]' ).forEach( function ( input ) {
							data[ input.getAttribute( 'data-bc-field' ) ] = input.value.trim();
						} );
						// Keep only complete rows — matches the server-side rule.
						var complete = Object.keys( data ).every( function ( k ) { return data[ k ] !== ''; } );
						if ( complete ) rows.push( data );
					} );
					repeater.querySelector( 'input[type="hidden"]' ).value = rows.length ? JSON.stringify( rows ) : '';
				}

				document.querySelectorAll( '.bc-footer-repeater' ).forEach( function ( repeater ) {
					repeater.querySelector( '.bc-footer-repeater__add' ).addEventListener( 'click', function () {
						var tpl = repeater.querySelector( '.bc-footer-repeater__tpl' );
						repeater.querySelector( '.bc-footer-repeater__rows' ).appendChild( tpl.content.cloneNode( true ) );
					} );

					repeater.addEventListener( 'click', function ( e ) {
						var btn = e.target.closest( '.bc-footer-repeater__remove' );
						if ( btn ) btn.closest( '.bc-footer-repeater__row' ).remove();
					} );
				} );

				var form = document.getElementById( 'bc-footer-settings-form' );
				if ( form ) {
					form.addEventListener( 'submit', function () {
						document.querySelectorAll( '.bc-footer-repeater' ).forEach( serialise );
					} );
				}
			} )();
			</script>

			<?php elseif ( $active_tab === 'demo-data' ) :
				$bc_demo_manager      = new \BuddyCommunity\Core\DemoData\DemoDataManager();
				$bc_demo_summary      = $bc_demo_manager->get_summary();
				$bc_demo_full_catalog = bc_demo_data_categories();
				$bc_demo_catalog      = $bc_demo_full_catalog;
				// Pro import categories are only shown at all when Pro is active —
				// free sites never see (or can enable) them, matching the free/Pro
				// split requested for this feature.
				if ( ! bc_is_pro() ) {
					$bc_demo_catalog = array_filter( $bc_demo_catalog, fn( $bc_cat ) => empty( $bc_cat['pro'] ) );
				}
				// Pre-check whatever was installed last time; on a first install,
				// default to every visible category selected.
				$bc_demo_selected = $bc_demo_summary['installed']
					? $bc_demo_summary['categories']
					: array_keys( $bc_demo_catalog );
			?>

			<div class="bc-settings-section">
				<h2 class="bc-settings-section__title">
					<span class="dashicons dashicons-database" style="font-size:14px;width:14px;height:14px;line-height:1.2;color:var(--bc-a-primary)"></span>
					<?php esc_html_e( 'Demo Data', 'buddycommunity' ); ?>
				</h2>
				<div style="padding:16px 20px 8px">
					<p style="font-size:13px;color:var(--bc-a-text-2);margin:0 0 16px">
						<?php esc_html_e( 'Populate the community with realistic sample content so you can test features and demo the plugin without manually creating data. Choose which categories to import below.', 'buddycommunity' ); ?>
					</p>

					<?php if ( $bc_demo_summary['installed'] ) : ?>
						<div class="bc-modules-grid" style="margin-bottom:16px">
							<div class="bc-module-card" style="cursor:default">
								<span class="bc-module-card__icon" aria-hidden="true">👤</span>
								<span class="bc-module-card__body">
									<span class="bc-module-card__name"><?php echo esc_html( number_format_i18n( $bc_demo_summary['users'] ) ); ?> <?php esc_html_e( 'demo members', 'buddycommunity' ); ?></span>
								</span>
							</div>
							<div class="bc-module-card" style="cursor:default">
								<span class="bc-module-card__icon" aria-hidden="true">👥</span>
								<span class="bc-module-card__body">
									<span class="bc-module-card__name"><?php echo esc_html( number_format_i18n( $bc_demo_summary['groups'] ) ); ?> <?php esc_html_e( 'demo groups', 'buddycommunity' ); ?></span>
								</span>
							</div>
							<div class="bc-module-card" style="cursor:default">
								<span class="bc-module-card__icon" aria-hidden="true">📝</span>
								<span class="bc-module-card__body">
									<span class="bc-module-card__name"><?php echo esc_html( number_format_i18n( $bc_demo_summary['activities'] ) ); ?> <?php esc_html_e( 'feed posts', 'buddycommunity' ); ?></span>
								</span>
							</div>
							<div class="bc-module-card" style="cursor:default">
								<span class="bc-module-card__icon" aria-hidden="true">💬</span>
								<span class="bc-module-card__body">
									<span class="bc-module-card__name"><?php echo esc_html( number_format_i18n( $bc_demo_summary['comments'] ) ); ?> <?php esc_html_e( 'comments', 'buddycommunity' ); ?></span>
								</span>
							</div>
						</div>
						<p style="font-size:12px;color:var(--bc-a-text-3);margin:0 0 16px">
							<?php
							if ( $bc_demo_summary['forum_seeded'] ) {
								esc_html_e( 'Forum sample content was also seeded', 'buddycommunity' );
								echo $bc_demo_summary['forum_pro_seeded']
									? ' ' . esc_html__( '(including Forum Pro extras).', 'buddycommunity' )
									: '.';
								echo ' ';
							}

							// List every other installed category by its catalogue label,
							// so this line stays accurate as categories are added later
							// without needing to hand-maintain a list here.
							$bc_demo_shown_elsewhere = [ 'members', 'groups', 'activities', 'forum', 'forum_pro' ];
							$bc_demo_extra_labels    = [];
							foreach ( $bc_demo_summary['categories'] as $bc_cat_id ) {
								if ( in_array( $bc_cat_id, $bc_demo_shown_elsewhere, true ) ) {
									continue;
								}
								if ( isset( $bc_demo_full_catalog[ $bc_cat_id ] ) ) {
									$bc_demo_extra_labels[] = $bc_demo_full_catalog[ $bc_cat_id ]['label'];
								}
							}
							if ( $bc_demo_extra_labels ) {
								printf(
									/* translators: %s = comma-separated list of category names */
									esc_html__( 'Also seeded: %s.', 'buddycommunity' ),
									esc_html( implode( ', ', $bc_demo_extra_labels ) )
								);
								echo ' ';
							}

							if ( $bc_demo_summary['installed_at'] ) {
								printf(
									/* translators: %s = human-readable date/time */
									esc_html__( 'Installed on %s.', 'buddycommunity' ),
									esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $bc_demo_summary['installed_at'] ) )
								);
							}
							?>
						</p>
					<?php endif; ?>

					<form method="post" data-bc-own-submit onsubmit="<?php echo $bc_demo_summary['installed'] ? "return confirm('" . esc_js( __( 'Reinstall demo data? The current demo content will be removed and replaced with the categories selected below.', 'buddycommunity' ) ) . "');" : ''; ?>">
						<?php wp_nonce_field( 'bc_install_demo_data' ); ?>
						<?php if ( $bc_demo_summary['installed'] ) : ?><input type="hidden" name="bc_demo_force" value="1"><?php endif; ?>

						<div class="bc-modules-grid bc-modules-grid--stack" style="margin-bottom:14px">
							<?php foreach ( $bc_demo_catalog as $bc_cat_id => $bc_cat ) :
								$bc_cat_locked   = ! empty( $bc_cat['pro'] ) && ! bc_is_pro();
								$bc_cat_required = ! empty( $bc_cat['required'] );
								$bc_cat_checked  = in_array( $bc_cat_id, $bc_demo_selected, true );
							?>
								<label class="bc-module-card bc-module-card--stack <?php echo $bc_cat_locked ? 'is-locked' : ''; ?>"
								       data-bc-state="<?php echo ( $bc_cat_required || $bc_cat_checked ) ? 'on' : 'off'; ?>">
									<span class="bc-module-card__top">
										<span class="bc-module-card__icon" aria-hidden="true"><?php echo esc_html( $bc_cat['icon'] ); ?></span>
										<span class="bc-module-card__controls">
											<?php if ( $bc_cat_required ) : ?>
												<input type="hidden" name="bc_demo_categories[]" value="<?php echo esc_attr( $bc_cat_id ); ?>">
												<span class="bc-switch bc-switch--locked" title="<?php esc_attr_e( 'Required — every other category attributes content to demo members', 'buddycommunity' ); ?>">
													<input type="checkbox" disabled checked>
													<span class="bc-switch__track"></span>
												</span>
											<?php elseif ( $bc_cat_locked ) : ?>
												<span class="bc-switch bc-switch--locked" title="<?php esc_attr_e( 'Requires Pro', 'buddycommunity' ); ?>">
													<input type="checkbox" disabled>
													<span class="bc-switch__track"></span>
												</span>
											<?php else : ?>
												<span class="bc-switch">
													<input type="checkbox" name="bc_demo_categories[]" value="<?php echo esc_attr( $bc_cat_id ); ?>" <?php checked( $bc_cat_checked ); ?>>
													<span class="bc-switch__track"></span>
												</span>
											<?php endif; ?>
										</span>
									</span>
									<span class="bc-module-card__name">
										<?php echo esc_html( $bc_cat['label'] ); ?>
										<?php if ( ! empty( $bc_cat['pro'] ) ) : ?><span class="bc-module-card__pro">PRO</span><?php endif; ?>
									</span>
									<span class="bc-module-card__desc"><?php echo esc_html( $bc_cat['desc'] ); ?></span>
								</label>
							<?php endforeach; ?>
						</div>

						<div style="display:flex;gap:10px;flex-wrap:wrap">
							<button type="submit" name="bc_install_demo_data" value="1" class="bc-action-btn <?php echo $bc_demo_summary['installed'] ? 'bc-action-btn--ghost' : 'bc-action-btn--primary'; ?>">
								<?php echo $bc_demo_summary['installed'] ? esc_html__( 'Reinstall demo data', 'buddycommunity' ) : esc_html__( 'Install demo data', 'buddycommunity' ); ?>
							</button>
						</div>
					</form>

					<?php if ( $bc_demo_summary['installed'] ) : ?>
						<form method="post" data-bc-own-submit onsubmit="return confirm('<?php echo esc_js( __( 'Remove all demo data? This deletes the demo members, groups, posts and forum content created by this tool. Your real content is not affected.', 'buddycommunity' ) ); ?>');" style="margin-top:10px">
							<?php wp_nonce_field( 'bc_uninstall_demo_data' ); ?>
							<button type="submit" name="bc_uninstall_demo_data" value="1" class="bc-action-btn bc-action-btn--danger">
								<?php esc_html_e( 'Remove demo data', 'buddycommunity' ); ?>
							</button>
						</form>
					<?php endif; ?>

					<?php if ( ! bc_is_pro() ) : ?>
						<p class="description" style="margin-top:14px">
							<?php esc_html_e( 'Upgrade to Pro to unlock additional import categories, such as Forum Pro extras (tags, sticky/locked topics, best answer and subscriptions).', 'buddycommunity' ); ?>
						</p>
					<?php endif; ?>

					<p class="description" style="color:#d63638;margin-top:10px">
						<?php esc_html_e( 'For testing and demo purposes only — use on a staging or development site. Demo members are real WordPress accounts (clearly flagged internally) so every feature behaves normally; removing demo data deletes only those accounts and the content this tool created.', 'buddycommunity' ); ?>
					</p>
				</div>
			</div>

			<?php elseif ( $active_tab === 'advanced' ) : ?>

			<div id="bc-settings-notice" style="display:none" class="notice" role="alert"><p></p></div>
			<form method="post" action="options.php">
				<?php settings_fields( 'bc_settings_advanced' ); ?>
				<div class="bc-settings-section">
					<h2 class="bc-settings-section__title">
						<span class="dashicons dashicons-admin-tools" style="font-size:14px;width:14px;height:14px;line-height:1.2;color:var(--bc-a-warning)"></span>
						<?php esc_html_e( 'Advanced', 'buddycommunity' ); ?>
					</h2>
					<div class="bc-settings-section__body">
						<table class="form-table" role="presentation"><tbody>
							<?php do_settings_fields( 'bc-settings-advanced', 'bc_section_advanced' ); ?>
						</tbody></table>
					</div>
				</div>
				<div style="padding:4px 0">
					<?php submit_button( __( 'Save Settings', 'buddycommunity' ), 'primary', 'submit', true, [ 'style' => 'font-size:13px;padding:8px 20px;height:auto' ] ); ?>
				</div>
			</form>

			<?php endif; // settings tabs ?>

			<?php
			/**
			 * Render extra settings tab content (Pro modules hook here). The
			 * callback should only output when $active_tab matches its own tab.
			 *
			 * @since 1.4.0
			 * @param string $active_tab Currently active tab key.
			 */
			do_action( 'bc_admin_settings_tab_content', $active_tab );
			?>

		</div>

		<!-- Sidebar -->
		<div style="display:flex;flex-direction:column;gap:16px">

			<?php if ( ! bc_is_pro() ) : ?>
			<div class="bc-upgrade-banner">
				<h3>&#x26A1; <?php esc_html_e( 'Upgrade to Pro', 'buddycommunity' ); ?></h3>
				<p><?php esc_html_e( 'Unlock Gamification, Stories, Media uploads, Polls, and WooCommerce integration.', 'buddycommunity' ); ?></p>
				<a href="https://buddycommunity.io/pro" target="_blank" class="button">
					<?php esc_html_e( 'Learn more &#x2192;', 'buddycommunity' ); ?>
				</a>
			</div>
			<?php endif; ?>

			<div class="bc-card">
				<div class="bc-card__header">
					<h2 class="bc-card__title">
						<span class="dashicons dashicons-shortcode" style="color:var(--bc-a-primary);font-size:16px;width:16px;height:16px;line-height:1"></span>
						<?php esc_html_e( 'Shortcodes', 'buddycommunity' ); ?>
					</h2>
				</div>
				<div class="bc-shortcode-list">
					<?php
					/**
					 * Filter the quick-reference shortcode list shown in the
					 * Settings sidebar. Pro modules add their own shortcodes
					 * here (e.g. Membership adds [bc_membership]) so they're
					 * discoverable without a separate manual doc update.
					 *
					 * @since 1.14.0
					 * @param array $shortcodes shortcode => description.
					 */
					$bc_shortcode_reference = (array) apply_filters( 'bc_shortcode_reference', [
						'[bc_feed]'              => __( 'Community feed', 'buddycommunity' ),
						'[bc_members]'           => __( 'Members directory', 'buddycommunity' ),
						'[bc_groups]'            => __( 'Groups directory', 'buddycommunity' ),
						'[bc_forum]'             => __( 'Discussion forum', 'buddycommunity' ),
						'[bc_messages]'          => __( 'Direct messages', 'buddycommunity' ),
						'[bc_profile]'           => __( 'User profile', 'buddycommunity' ),
						'[bc_notifications]'     => __( 'Notifications list', 'buddycommunity' ),
						'[bc_notification_bell]' => __( 'Notification bell', 'buddycommunity' ),
					] );
					foreach ( $bc_shortcode_reference as $sc => $desc ) : ?>
					<div class="bc-shortcode-item">
						<code><?php echo esc_html( $sc ); ?></code>
						<span><?php echo esc_html( $desc ); ?></span>
					</div>
					<?php endforeach; ?>
				</div>
			</div>

		</div>

	</div><!-- /.bc-admin-grid -->

	</div><!-- /.bc-settings-main -->

	</div><!-- /.bc-settings-layout -->

	<script>
	( function () {
		var main    = document.querySelector( '.bc-settings-main' );
		var nav     = document.querySelector( '.bc-settings-nav' );
		var saveBtn = document.getElementById( 'bc-topbar-save' );
		var search  = document.getElementById( 'bc-settings-search' );
		if ( ! main ) { return; }

		// ── Topbar Save: shown only when the active tab has exactly one form,
		//    so multi-form tabs (Pages) keep their own buttons only. Forms
		//    whose button must stay visible (destructive or non-"save" actions
		//    like installing demo data) opt out via data-bc-own-submit —
		//    otherwise a tab that happens to hold just that one form would get
		//    its button hijacked and hidden by the generic topbar Save.
		var forms = Array.prototype.filter.call( main.querySelectorAll( 'form' ), function ( f ) {
			return ! f.hasAttribute( 'data-bc-own-submit' )
				&& f.querySelector( 'input[type=submit], button[type=submit], button[name]' );
		} );
		if ( saveBtn && forms.length === 1 ) {
			saveBtn.style.display = '';
			var formBtn = forms[0].querySelector( 'input[type=submit], button[type=submit], button[name]' );
			saveBtn.addEventListener( 'click', function () {
				var f = forms[0];
				if ( f.requestSubmit ) { f.requestSubmit( formBtn || undefined ); } else { f.submit(); }
			} );
			// The topbar Save replaces the form's own button — hide the
			// duplicate (it still exists in the DOM, so Enter-to-submit and
			// requestSubmit keep working exactly as before).
			if ( formBtn ) {
				var formBtnWrap = formBtn.closest( 'p.submit' ) || formBtn;
				formBtnWrap.style.display = 'none';
			}
		}

		// ── Unsaved-changes detection ──
		var dirty = false;
		function warn( e ) { e.preventDefault(); e.returnValue = ''; }
		function markDirty() {
			if ( dirty ) { return; }
			dirty = true;
			if ( saveBtn ) { saveBtn.classList.add( 'is-dirty' ); }
			window.addEventListener( 'beforeunload', warn );
		}
		forms.forEach( function ( f ) {
			f.addEventListener( 'input',  markDirty );
			f.addEventListener( 'change', markDirty );
			f.addEventListener( 'submit', function () {
				dirty = false;
				window.removeEventListener( 'beforeunload', warn );
			} );
		} );

		// ── Instant search: filters nav sections + setting rows in this tab ──
		if ( search ) {
			search.addEventListener( 'input', function () {
				var q = this.value.trim().toLowerCase();
				if ( nav ) {
					Array.prototype.forEach.call( nav.querySelectorAll( '.bc-filter-tab' ), function ( a ) {
						a.style.display = ( ! q || a.textContent.toLowerCase().indexOf( q ) !== -1 ) ? '' : 'none';
					} );
				}
				var rows = main.querySelectorAll( '.form-table tr, .bc-module-card, .bc-page-assign-table tr' );
				Array.prototype.forEach.call( rows, function ( r ) {
					r.style.display = ( ! q || r.textContent.toLowerCase().indexOf( q ) !== -1 ) ? '' : 'none';
				} );
			} );
			// Press "/" anywhere to focus the search box.
			document.addEventListener( 'keydown', function ( e ) {
				if ( e.key === '/' && ! /input|textarea|select/i.test( document.activeElement.tagName ) ) {
					e.preventDefault();
					search.focus();
				}
			} );
		}
	} )();
	</script>

</div>
