<?php
/**
 * Admin — registers the BuddyCommunity admin menus and settings pages.
 *
 * @package BuddyCommunity
 */

declare( strict_types=1 );

namespace BuddyCommunity\Admin;

use BuddyCommunity\Core\Options;

class Admin {

	public function __construct( private readonly Options $options ) {}

	/**
	 * Register all admin hooks.
	 */
	public function register(): void {
		add_action( 'admin_menu',            [ $this, 'register_menus' ] );
		add_action( 'admin_init',            [ $this, 'register_settings' ] );
		add_action( 'admin_notices',         [ $this, 'show_welcome_notice' ] );
		add_action( 'wp_ajax_bc_dismiss_welcome', [ $this, 'ajax_dismiss_welcome' ] );
	}

	// -------------------------------------------------------------------------
	// Menu
	// -------------------------------------------------------------------------

	public function register_menus(): void {
		add_menu_page(
			__( 'BuddyCommunity', 'buddycommunity' ),
			__( 'BuddyCommunity', 'buddycommunity' ),
			'manage_options',
			'buddycommunity',
			[ $this, 'render_dashboard' ],
			'dashicons-groups',
			30
		);

		add_submenu_page(
			'buddycommunity',
			__( 'Dashboard', 'buddycommunity' ),
			__( 'Dashboard', 'buddycommunity' ),
			'manage_options',
			'buddycommunity',
			[ $this, 'render_dashboard' ]
		);

		add_submenu_page(
			'buddycommunity',
			__( 'Settings', 'buddycommunity' ),
			__( 'Settings', 'buddycommunity' ),
			'manage_options',
			'bc-settings',
			[ $this, 'render_settings' ]
		);

		add_submenu_page(
			'buddycommunity',
			__( 'Members', 'buddycommunity' ),
			__( 'Members', 'buddycommunity' ),
			'manage_options',
			'bc-members',
			[ $this, 'render_members' ]
		);

		add_submenu_page(
			'buddycommunity',
			__( 'Moderation', 'buddycommunity' ),
			__( 'Moderation', 'buddycommunity' ),
			'manage_options',
			'bc-reports',
			[ $this, 'render_reports' ]
		);
	}

	// -------------------------------------------------------------------------
	// Settings registration
	// -------------------------------------------------------------------------

	public function register_settings(): void {

		// ── Feed ──────────────────────────────────────────────────────────────────
		register_setting( 'bc_settings_feed', 'bc_feed_posts_per_page', [ 'type' => 'integer', 'default' => 20 ] );
		register_setting( 'bc_settings_feed', 'bc_max_post_length',     [ 'type' => 'integer', 'default' => 5000 ] );

		add_settings_section( 'bc_section_feed', __( 'Feed', 'buddycommunity' ), '__return_empty_string', 'bc-settings-feed' );
		add_settings_field( 'bc_feed_posts_per_page', __( 'Posts per page', 'buddycommunity' ),  [ $this, 'field_posts_per_page' ], 'bc-settings-feed', 'bc_section_feed' );
		add_settings_field( 'bc_max_post_length',     __( 'Max post length', 'buddycommunity' ),  [ $this, 'field_max_post_length' ], 'bc-settings-feed', 'bc_section_feed' );

		// ── Users & Groups ────────────────────────────────────────────────────────
		register_setting( 'bc_settings_users_groups', 'bc_allow_registration',   [ 'type' => 'boolean', 'default' => true ] );
		register_setting( 'bc_settings_users_groups', 'bc_profile_bio_limit',    [ 'type' => 'integer', 'default' => 200 ] );
		register_setting( 'bc_settings_users_groups', 'bc_avatar_max_size_kb',   [ 'type' => 'integer', 'default' => 2048 ] );
		register_setting( 'bc_settings_users_groups', 'bc_default_privacy',      [ 'type' => 'string',  'default' => 'public' ] );
		register_setting( 'bc_settings_users_groups', 'bc_free_group_limit',     [ 'type' => 'integer', 'default' => 0 ] );
		register_setting( 'bc_settings_users_groups', 'bc_group_max_members',    [ 'type' => 'integer', 'default' => 0 ] );
		register_setting( 'bc_settings_users_groups', 'bc_allow_private_groups', [ 'type' => 'boolean', 'default' => true ] );

		add_settings_section( 'bc_section_users',  __( 'Users', 'buddycommunity' ),  '__return_empty_string', 'bc-settings-users-groups' );
		add_settings_section( 'bc_section_groups', __( 'Groups', 'buddycommunity' ), '__return_empty_string', 'bc-settings-users-groups' );
		add_settings_field( 'bc_allow_registration',  __( 'Allow registration', 'buddycommunity' ),        [ $this, 'field_allow_registration' ],  'bc-settings-users-groups', 'bc_section_users' );
		add_settings_field( 'bc_profile_bio_limit',   __( 'Bio character limit', 'buddycommunity' ),       [ $this, 'field_profile_bio_limit' ],   'bc-settings-users-groups', 'bc_section_users' );
		add_settings_field( 'bc_avatar_max_size_kb',  __( 'Avatar max size', 'buddycommunity' ),           [ $this, 'field_avatar_max_size' ],     'bc-settings-users-groups', 'bc_section_users' );
		add_settings_field( 'bc_default_privacy',     __( 'Default profile visibility', 'buddycommunity' ),[ $this, 'field_default_privacy' ],     'bc-settings-users-groups', 'bc_section_users' );
		add_settings_field( 'bc_free_group_limit',    __( 'Group limit per member (0 = unlimited)', 'buddycommunity' ),          [ $this, 'field_free_group_limit' ],    'bc-settings-users-groups', 'bc_section_groups' );
		add_settings_field( 'bc_group_max_members',   __( 'Max members per group', 'buddycommunity' ),     [ $this, 'field_group_max_members' ],   'bc-settings-users-groups', 'bc_section_groups' );
		add_settings_field( 'bc_allow_private_groups',__( 'Private & hidden groups', 'buddycommunity' ),  [ $this, 'field_allow_private_groups' ],'bc-settings-users-groups', 'bc_section_groups' );

		// ── Moderation ────────────────────────────────────────────────────────────
		register_setting( 'bc_settings_moderation', 'bc_email_notifications',       [ 'type' => 'boolean', 'default' => true ] );
		register_setting( 'bc_settings_moderation', 'bc_profanity_filter_enabled',  [ 'type' => 'boolean', 'default' => true ] );

		add_settings_section( 'bc_section_moderation', __( 'Moderation', 'buddycommunity' ), '__return_empty_string', 'bc-settings-moderation' );
		add_settings_field( 'bc_email_notifications',      __( 'Email notifications', 'buddycommunity' ), [ $this, 'field_email_notifications' ], 'bc-settings-moderation', 'bc_section_moderation' );
		add_settings_field( 'bc_profanity_filter_enabled', __( 'Profanity filter', 'buddycommunity' ),    [ $this, 'field_profanity_filter' ],    'bc-settings-moderation', 'bc_section_moderation' );

		// ── Advanced ──────────────────────────────────────────────────────────────
		register_setting( 'bc_settings_advanced', 'bc_remove_data_on_uninstall', [ 'type' => 'boolean', 'default' => false ] );

		add_settings_section( 'bc_section_advanced', __( 'Advanced', 'buddycommunity' ), '__return_empty_string', 'bc-settings-advanced' );
		add_settings_field( 'bc_remove_data_on_uninstall', __( 'Remove data on uninstall', 'buddycommunity' ), [ $this, 'field_remove_data' ], 'bc-settings-advanced', 'bc_section_advanced' );
	}

	// -------------------------------------------------------------------------
	// Settings field renderers
	// -------------------------------------------------------------------------

	public function field_posts_per_page(): void {
		$value = $this->options->get_int( 'feed_posts_per_page', 20 );
		echo '<input type="number" name="bc_feed_posts_per_page" value="' . esc_attr( $value ) . '" min="5" max="100" class="small-text"> ';
		echo '<p class="description">' . esc_html__( 'Number of posts loaded per page in the community feed.', 'buddycommunity' ) . '</p>';
	}

	public function field_max_post_length(): void {
		$value = $this->options->get_int( 'max_post_length', 5000 );
		echo '<input type="number" name="bc_max_post_length" value="' . esc_attr( $value ) . '" min="100" max="50000" class="small-text"> ';
		echo '<p class="description">' . esc_html__( 'Maximum number of characters allowed in a post.', 'buddycommunity' ) . '</p>';
	}

	public function field_free_group_limit(): void {
		$value = $this->options->get_int( 'free_group_limit', 0 );
		echo '<input type="number" name="bc_free_group_limit" value="' . esc_attr( $value ) . '" min="0" max="100" class="small-text"> ';
		echo '<p class="description">' . esc_html__( 'Maximum groups a member can create (0 = no limit).', 'buddycommunity' ) . '</p>';
	}

	public function field_allow_registration(): void {
		$value = $this->options->get_bool( 'allow_registration', true );
		echo '<label><input type="checkbox" name="bc_allow_registration" value="1" ' . checked( $value, true, false ) . '> ';
		echo esc_html__( 'Allow new users to register a community account', 'buddycommunity' ) . '</label>';
	}

	public function field_profile_bio_limit(): void {
		$value = $this->options->get_int( 'profile_bio_limit', 200 );
		echo '<input type="number" name="bc_profile_bio_limit" value="' . esc_attr( $value ) . '" min="50" max="2000" class="small-text"> ';
		echo '<p class="description">' . esc_html__( 'Maximum characters allowed in a user bio.', 'buddycommunity' ) . '</p>';
	}

	public function field_avatar_max_size(): void {
		$value = $this->options->get_int( 'avatar_max_size_kb', 2048 );
		echo '<input type="number" name="bc_avatar_max_size_kb" value="' . esc_attr( $value ) . '" min="128" max="10240" class="small-text"> KB';
		echo '<p class="description">' . esc_html__( 'Maximum file size for uploaded avatars.', 'buddycommunity' ) . '</p>';
	}

	public function field_default_privacy(): void {
		$value = $this->options->get_string( 'default_privacy', 'public' );
		?>
		<select name="bc_default_privacy">
			<option value="public"  <?php selected( $value, 'public' ); ?>><?php esc_html_e( 'Public — visible to everyone', 'buddycommunity' ); ?></option>
			<option value="friends" <?php selected( $value, 'friends' ); ?>><?php esc_html_e( 'Friends only', 'buddycommunity' ); ?></option>
		</select>
		<p class="description"><?php esc_html_e( 'Default visibility for new user profiles.', 'buddycommunity' ); ?></p>
		<?php
	}

	public function field_group_max_members(): void {
		$value = $this->options->get_int( 'group_max_members', 0 );
		echo '<input type="number" name="bc_group_max_members" value="' . esc_attr( $value ) . '" min="0" max="100000" class="small-text"> ';
		echo '<p class="description">' . esc_html__( 'Maximum members allowed per group (0 = unlimited).', 'buddycommunity' ) . '</p>';
	}

	public function field_allow_private_groups(): void {
		$value = $this->options->get_bool( 'allow_private_groups', true );
		echo '<label><input type="checkbox" name="bc_allow_private_groups" value="1" ' . checked( $value, true, false ) . '> ';
		echo esc_html__( 'Allow group creators to set groups as private or hidden', 'buddycommunity' ) . '</label>';
	}

	public function field_email_notifications(): void {
		$value = $this->options->get_bool( 'email_notifications', true );
		echo '<label><input type="checkbox" name="bc_email_notifications" value="1" ' . checked( $value, true, false ) . '> ';
		echo esc_html__( 'Send email notifications to users when they have activity (likes, comments, friend requests)', 'buddycommunity' ) . '</label>';
	}

	public function field_profanity_filter(): void {
		$value = $this->options->get_bool( 'profanity_filter_enabled', true );
		echo '<label><input type="checkbox" name="bc_profanity_filter_enabled" value="1" ' . checked( $value, true, false ) . '> ';
		echo esc_html__( 'Automatically filter profanity in posts and comments', 'buddycommunity' ) . '</label>';
	}

	public function field_remove_data(): void {
		$value = $this->options->get_bool( 'remove_data_on_uninstall', false );
		echo '<label><input type="checkbox" name="bc_remove_data_on_uninstall" value="1" ' . checked( $value, true, false ) . '> ';
		echo '<strong>' . esc_html__( 'Delete ALL BuddyCommunity data when the plugin is uninstalled.', 'buddycommunity' ) . '</strong></label>';
		echo '<p class="description" style="color:#d63638">' . esc_html__( 'Warning: This action cannot be undone. All community posts, groups, messages, and member data will be permanently deleted.', 'buddycommunity' ) . '</p>';
	}

	// -------------------------------------------------------------------------
	// Page renderers
	// -------------------------------------------------------------------------

	public function render_dashboard(): void {
		require_once BC_PLUGIN_DIR . 'admin/views/dashboard.php';
	}

	public function render_settings(): void {
		require_once BC_PLUGIN_DIR . 'admin/views/settings.php';
	}

	public function render_members(): void {
		require_once BC_PLUGIN_DIR . 'admin/views/members.php';
	}

	public function render_reports(): void {
		require_once BC_PLUGIN_DIR . 'admin/views/reports.php';
	}

	// -------------------------------------------------------------------------
	// Notices
	// -------------------------------------------------------------------------

	public function show_welcome_notice(): void {
		if ( ! get_transient( 'bc_show_welcome_notice' ) ) return;
		if ( ! current_user_can( 'manage_options' ) ) return;

		$dashboard_url = admin_url( 'admin.php?page=buddycommunity' );
		?>
		<div class="notice notice-success is-dismissible" id="bc-welcome-notice">
			<p>
				<strong><?php esc_html_e( '🎉 BuddyCommunity is now active!', 'buddycommunity' ); ?></strong>
				<?php printf(
					/* translators: Dashboard link */
					esc_html__( 'Visit the %s to get started.', 'buddycommunity' ),
					'<a href="' . esc_url( $dashboard_url ) . '">' . esc_html__( 'dashboard', 'buddycommunity' ) . '</a>'
				); ?>
			</p>
		</div>
		<script>
		document.getElementById('bc-welcome-notice')?.querySelector('.notice-dismiss')?.addEventListener('click', function() {
			fetch('<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>', {
				method: 'POST',
				headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
				body: 'action=bc_dismiss_welcome&nonce=<?php echo esc_js( wp_create_nonce( 'bc_dismiss_welcome' ) ); ?>'
			});
		});
		</script>
		<?php
	}

	public function ajax_dismiss_welcome(): void {
		check_ajax_referer( 'bc_dismiss_welcome', 'nonce' );
		delete_transient( 'bc_show_welcome_notice' );
		wp_send_json_success();
	}
}
