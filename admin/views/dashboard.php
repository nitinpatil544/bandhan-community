<?php
/**
 * Admin view: Dashboard
 *
 * @package BuddyCommunity
 */

if ( ! defined( 'ABSPATH' ) ) exit;
if ( ! current_user_can( 'manage_options' ) ) wp_die( esc_html__( 'Access denied.', 'buddycommunity' ) );

global $wpdb;

$total_posts     = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}bc_activities WHERE status='published' AND deleted_at IS NULL" );
$total_groups    = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}bc_groups WHERE status='active' AND deleted_at IS NULL" );
$pending_reports = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}bc_reports WHERE status='pending'" );
$total_users     = (int) count( get_users( [ 'fields' => 'ids' ] ) );

$is_pro = bc_is_pro();

$stats = [
	[
		'label' => __( 'Members', 'buddycommunity' ),
		'value' => number_format_i18n( $total_users ),
		'icon'  => 'dashicons-admin-users',
		'color' => '#5B6AF0',
		'stat'  => 'total_users',
	],
	[
		'label' => __( 'Posts', 'buddycommunity' ),
		'value' => number_format_i18n( $total_posts ),
		'icon'  => 'dashicons-admin-post',
		'color' => '#059669',
		'stat'  => 'total_posts',
	],
	[
		'label' => __( 'Groups', 'buddycommunity' ),
		'value' => number_format_i18n( $total_groups ),
		'icon'  => 'dashicons-groups',
		'color' => '#D97706',
		'stat'  => 'total_groups',
	],
	[
		'label' => __( 'Pending Reports', 'buddycommunity' ),
		'value' => number_format_i18n( $pending_reports ),
		'icon'  => 'dashicons-flag',
		'color' => $pending_reports > 0 ? '#DC2626' : '#059669',
		'stat'  => 'pending_reports',
	],
];

$pages = [
	'bc_page_feed'          => [ 'label' => __( 'Feed',          'buddycommunity' ), 'code' => '[bc_feed]' ],
	'bc_page_members'       => [ 'label' => __( 'Members',       'buddycommunity' ), 'code' => '[bc_members]' ],
	'bc_page_groups'        => [ 'label' => __( 'Groups',        'buddycommunity' ), 'code' => '[bc_groups]' ],
	'bc_page_messages'      => [ 'label' => __( 'Messages',      'buddycommunity' ), 'code' => '[bc_messages]' ],
];
?>
<div class="wrap bc-admin-wrap" id="bc-dashboard">

	<!-- Page header -->
	<div class="bc-page-header">
		<div class="bc-page-header__left">
			<div class="bc-page-header__icon">
				<span class="dashicons dashicons-groups"></span>
			</div>
			<div>
				<h1 class="bc-page-header__title">BuddyCommunity</h1>
				<p class="bc-page-header__subtitle">
					<?php printf(
						/* translators: version */
						esc_html__( 'Version %s — your community is live', 'buddycommunity' ),
						esc_html( BC_VERSION )
					); ?>
					<?php if ( $is_pro ) : ?>
						<span class="bc-pill bc-pill--success" style="margin-left:6px">Pro</span>
					<?php endif; ?>
				</p>
			</div>
		</div>
		<div style="display:flex;gap:8px">
			<a href="<?php echo esc_url( home_url( '/community/' ) ); ?>" target="_blank" class="bc-action-btn bc-action-btn--ghost">
				<span class="dashicons dashicons-external" style="font-size:14px;width:14px;height:14px;line-height:1;margin-top:-1px"></span>
				<?php esc_html_e( 'View site', 'buddycommunity' ); ?>
			</a>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=bc-settings' ) ); ?>" class="bc-action-btn bc-action-btn--primary">
				<span class="dashicons dashicons-admin-settings" style="font-size:14px;width:14px;height:14px;line-height:1;margin-top:-1px"></span>
				<?php esc_html_e( 'Settings', 'buddycommunity' ); ?>
			</a>
		</div>
	</div>

	<!-- Stats grid -->
	<div class="bc-stats-grid" id="bc-dashboard-stats">
		<?php foreach ( $stats as $s ) : ?>
		<div class="bc-stat-card" style="--bc-stat-color:<?php echo esc_attr( $s['color'] ); ?>">
			<div class="bc-stat-card__icon">
				<span class="dashicons <?php echo esc_attr( $s['icon'] ); ?>"></span>
			</div>
			<span class="bc-stat-card__value" data-stat="<?php echo esc_attr( $s['stat'] ); ?>"><?php echo esc_html( $s['value'] ); ?></span>
			<span class="bc-stat-card__label"><?php echo esc_html( $s['label'] ); ?></span>
		</div>
		<?php endforeach; ?>
	</div>

	<!-- Body grid -->
	<div class="bc-admin-grid bc-admin-grid--2col">

		<!-- Left column -->
		<div style="display:flex;flex-direction:column;gap:16px">

			<!-- Quick navigation -->
			<div class="bc-card">
				<div class="bc-card__header">
					<h2 class="bc-card__title">
						<span class="dashicons dashicons-menu-alt2" style="color:var(--bc-a-primary);font-size:16px;width:16px;height:16px;line-height:1"></span>
						<?php esc_html_e( 'Quick Navigation', 'buddycommunity' ); ?>
					</h2>
				</div>
				<div class="bc-quick-links">
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=bc-settings' ) ); ?>" class="bc-quick-link">
						<span class="dashicons dashicons-admin-settings"></span>
						<?php esc_html_e( 'Settings', 'buddycommunity' ); ?>
					</a>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=bc-members' ) ); ?>" class="bc-quick-link">
						<span class="dashicons dashicons-admin-users"></span>
						<?php esc_html_e( 'Members', 'buddycommunity' ); ?>
					</a>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=bc-reports' ) ); ?>" class="bc-quick-link">
						<span class="dashicons dashicons-flag"></span>
						<?php esc_html_e( 'Moderation Queue', 'buddycommunity' ); ?>
						<?php if ( $pending_reports > 0 ) : ?>
							<span class="bc-pill bc-pill--count" style="margin-left:auto"><?php echo esc_html( $pending_reports ); ?></span>
						<?php endif; ?>
					</a>
					<?php if ( $is_pro ) : ?>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=bc-pro-license' ) ); ?>" class="bc-quick-link">
						<span class="dashicons dashicons-star-filled"></span>
						<?php esc_html_e( 'Pro License', 'buddycommunity' ); ?>
						<span class="bc-pill bc-pill--success" style="margin-left:auto"><?php esc_html_e( 'Active', 'buddycommunity' ); ?></span>
					</a>
					<?php endif; ?>
					<a href="https://buddycommunity.io/docs" target="_blank" class="bc-quick-link">
						<span class="dashicons dashicons-book"></span>
						<?php esc_html_e( 'Documentation', 'buddycommunity' ); ?>
					</a>
				</div>
			</div>

			<!-- Community pages status -->
			<div class="bc-card">
				<div class="bc-card__header">
					<h2 class="bc-card__title">
						<span class="dashicons dashicons-admin-page" style="color:var(--bc-a-primary);font-size:16px;width:16px;height:16px;line-height:1"></span>
						<?php esc_html_e( 'Community Pages', 'buddycommunity' ); ?>
					</h2>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=bc-settings' ) ); ?>" class="bc-action-btn bc-action-btn--ghost" style="font-size:11px;padding:4px 10px">
						<?php esc_html_e( 'Manage', 'buddycommunity' ); ?>
					</a>
				</div>
				<div class="bc-page-status-list">
					<?php foreach ( $pages as $opt => $page ) :
						$page_id = (int) get_option( $opt );
					?>
					<div class="bc-page-status-row">
						<span class="bc-page-status-row__label">
							<?php echo esc_html( $page['label'] ); ?>
							<span class="bc-page-status-row__code"><?php echo esc_html( $page['code'] ); ?></span>
						</span>
						<div style="display:flex;align-items:center;gap:8px;flex-shrink:0">
							<?php if ( $page_id ) : ?>
								<span class="bc-pill bc-pill--success">Active</span>
								<a href="<?php echo esc_url( get_permalink( $page_id ) ); ?>" target="_blank" style="font-size:12px;color:var(--bc-a-primary);text-decoration:none">View ↗</a>
							<?php else : ?>
								<span class="bc-pill bc-pill--error">Not set</span>
							<?php endif; ?>
						</div>
					</div>
					<?php endforeach; ?>
				</div>
			</div>

		</div>

		<!-- Right column (sidebar) -->
		<div style="display:flex;flex-direction:column;gap:16px">

			<?php if ( ! $is_pro ) : ?>
			<!-- Upgrade CTA -->
			<div class="bc-upgrade-banner">
				<h3>&#x26A1; <?php esc_html_e( 'Upgrade to Pro', 'buddycommunity' ); ?></h3>
				<p><?php esc_html_e( 'Unlock Gamification, Stories, Media uploads, Polls, and WooCommerce integration.', 'buddycommunity' ); ?></p>
				<a href="https://buddycommunity.io/pro" target="_blank" class="button">
					<?php esc_html_e( 'Learn more &#x2192;', 'buddycommunity' ); ?>
				</a>
			</div>
			<?php endif; ?>

			<!-- Shortcodes reference -->
			<div class="bc-card">
				<div class="bc-card__header">
					<h2 class="bc-card__title">
						<span class="dashicons dashicons-shortcode" style="color:var(--bc-a-primary);font-size:16px;width:16px;height:16px;line-height:1"></span>
						<?php esc_html_e( 'Shortcodes', 'buddycommunity' ); ?>
					</h2>
				</div>
				<div class="bc-shortcode-list">
					<?php foreach ( [
						'[bc_feed]'              => __( 'Community feed', 'buddycommunity' ),
						'[bc_members]'           => __( 'Members directory', 'buddycommunity' ),
						'[bc_groups]'            => __( 'Groups directory', 'buddycommunity' ),
						'[bc_messages]'          => __( 'Direct messages', 'buddycommunity' ),
						'[bc_profile]'           => __( 'User profile', 'buddycommunity' ),
						'[bc_notifications]'     => __( 'Notifications list', 'buddycommunity' ),
						'[bc_notification_bell]' => __( 'Notification bell', 'buddycommunity' ),
					] as $sc => $desc ) : ?>
					<div class="bc-shortcode-item">
						<code><?php echo esc_html( $sc ); ?></code>
						<span><?php echo esc_html( $desc ); ?></span>
					</div>
					<?php endforeach; ?>
				</div>
			</div>

		</div>
	</div>

</div>
