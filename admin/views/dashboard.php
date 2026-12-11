<?php
/**
 * Admin view: Dashboard
 *
 * @package Bandhan Community
 */

if ( ! defined( 'ABSPATH' ) ) exit;
if ( ! current_user_can( 'manage_options' ) ) wp_die( esc_html__( 'Access denied.', 'bandhan-community' ) );

global $wpdb;

$bndc_total_posts     = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}bndc_activities WHERE status='published' AND deleted_at IS NULL" );
$bndc_total_groups    = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}bndc_groups WHERE status='active' AND deleted_at IS NULL" );
$bndc_pending_reports = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}bndc_reports WHERE status='pending'" );
$bndc_total_users     = (int) count( get_users( [ 'fields' => 'ids' ] ) );

$bndc_is_pro = bndc_is_pro();

$bndc_stats = [
	[
		'label' => __( 'Members', 'bandhan-community' ),
		'value' => number_format_i18n( $bndc_total_users ),
		'icon'  => 'dashicons-admin-users',
		'color' => '#5B6AF0',
		'stat'  => 'total_users',
	],
	[
		'label' => __( 'Posts', 'bandhan-community' ),
		'value' => number_format_i18n( $bndc_total_posts ),
		'icon'  => 'dashicons-admin-post',
		'color' => '#059669',
		'stat'  => 'total_posts',
	],
	[
		'label' => __( 'Groups', 'bandhan-community' ),
		'value' => number_format_i18n( $bndc_total_groups ),
		'icon'  => 'dashicons-groups',
		'color' => '#D97706',
		'stat'  => 'total_groups',
	],
	[
		'label' => __( 'Pending Reports', 'bandhan-community' ),
		'value' => number_format_i18n( $bndc_pending_reports ),
		'icon'  => 'dashicons-flag',
		'color' => $bndc_pending_reports > 0 ? '#DC2626' : '#059669',
		'stat'  => 'pending_reports',
	],
];

$pages = [
	'bndc_page_feed'          => [ 'label' => __( 'Feed',          'bandhan-community' ), 'code' => '[bndc_feed]' ],
	'bndc_page_members'       => [ 'label' => __( 'Members',       'bandhan-community' ), 'code' => '[bndc_members]' ],
	'bndc_page_groups'        => [ 'label' => __( 'Groups',        'bandhan-community' ), 'code' => '[bndc_groups]' ],
	'bndc_page_messages'      => [ 'label' => __( 'Messages',      'bandhan-community' ), 'code' => '[bndc_messages]' ],
];
?>
<div class="wrap bc-admin-wrap" id="bc-dashboard">

	<!-- Page header -->
	<div class="bc-page-header">
		<div class="bc-page-header__left">
			<div class="bc-page-header__icon bc-page-header__icon--brand">
				<img src="<?php echo esc_url( bndc_brand_mark_url() ); ?>" alt="" width="24" height="24">
			</div>
			<div>
				<h1 class="bc-page-header__title">Bandhan Community</h1>
				<p class="bc-page-header__subtitle">
					<?php printf(
						/* translators: version */
						esc_html__( 'Version %s — your community is live', 'bandhan-community' ),
						esc_html( BNDC_VERSION )
					); ?>
					<?php if ( $bndc_is_pro ) : ?>
						<span class="bc-pill bc-pill--success bc-ml-6">Pro</span>
					<?php endif; ?>
				</p>
			</div>
		</div>
		<div class="bc-row-8">
			<a href="<?php echo esc_url( home_url( '/community/' ) ); ?>" target="_blank" class="bc-action-btn bc-action-btn--ghost">
				<span class="dashicons dashicons-external bc-tab-icon bc-tab-icon--nudge"></span>
				<?php esc_html_e( 'View site', 'bandhan-community' ); ?>
			</a>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=bndc-settings' ) ); ?>" class="bc-action-btn bc-action-btn--primary">
				<span class="dashicons dashicons-admin-settings bc-tab-icon bc-tab-icon--nudge"></span>
				<?php esc_html_e( 'Settings', 'bandhan-community' ); ?>
			</a>
		</div>
	</div>

	<!-- Stats grid -->
	<div class="bc-stats-grid" id="bc-dashboard-stats">
		<?php foreach ( $bndc_stats as $s ) : ?>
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
		<div class="bc-stack">

			<!-- Quick navigation -->
			<div class="bc-card">
				<div class="bc-card__header">
					<h2 class="bc-card__title">
						<span class="dashicons dashicons-menu-alt2 bc-section-icon bc-section-icon--lg"></span>
						<?php esc_html_e( 'Quick Navigation', 'bandhan-community' ); ?>
					</h2>
				</div>
				<div class="bc-quick-links">
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=bndc-settings' ) ); ?>" class="bc-quick-link">
						<span class="dashicons dashicons-admin-settings"></span>
						<?php esc_html_e( 'Settings', 'bandhan-community' ); ?>
					</a>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=bndc-members' ) ); ?>" class="bc-quick-link">
						<span class="dashicons dashicons-admin-users"></span>
						<?php esc_html_e( 'Members', 'bandhan-community' ); ?>
					</a>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=bndc-reports' ) ); ?>" class="bc-quick-link">
						<span class="dashicons dashicons-flag"></span>
						<?php esc_html_e( 'Moderation Queue', 'bandhan-community' ); ?>
						<?php if ( $bndc_pending_reports > 0 ) : ?>
							<span class="bc-pill bc-pill--count bc-ml-auto"><?php echo esc_html( $bndc_pending_reports ); ?></span>
						<?php endif; ?>
					</a>
					<?php if ( $bndc_is_pro ) : ?>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=bndc-pro-license' ) ); ?>" class="bc-quick-link">
						<span class="dashicons dashicons-star-filled"></span>
						<?php esc_html_e( 'Pro License', 'bandhan-community' ); ?>
						<span class="bc-pill bc-pill--success bc-ml-auto"><?php esc_html_e( 'Active', 'bandhan-community' ); ?></span>
					</a>
					<?php endif; ?>
					<a href="<?php echo esc_url( bndc_docs_url() ); ?>" target="_blank" rel="noopener" class="bc-quick-link">
						<span class="dashicons dashicons-book"></span>
						<?php esc_html_e( 'Documentation', 'bandhan-community' ); ?>
					</a>
				</div>
			</div>

			<!-- Community pages status -->
			<div class="bc-card">
				<div class="bc-card__header">
					<h2 class="bc-card__title">
						<span class="dashicons dashicons-admin-page bc-section-icon bc-section-icon--lg"></span>
						<?php esc_html_e( 'Community Pages', 'bandhan-community' ); ?>
					</h2>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=bndc-settings' ) ); ?>" class="bc-action-btn bc-action-btn--ghost bc-btn--xs">
						<?php esc_html_e( 'Manage', 'bandhan-community' ); ?>
					</a>
				</div>
				<div class="bc-page-status-list">
					<?php foreach ( $pages as $bndc_opt => $page ) :
						$bndc_page_id = (int) get_option( $bndc_opt );
					?>
					<div class="bc-page-status-row">
						<span class="bc-page-status-row__label">
							<?php echo esc_html( $page['label'] ); ?>
							<span class="bc-page-status-row__code"><?php echo esc_html( $page['code'] ); ?></span>
						</span>
						<div class="bc-row-8 bc-row--center bc-shrink-0">
							<?php if ( $bndc_page_id ) : ?>
								<span class="bc-pill bc-pill--success">Active</span>
								<a class="bc-link-sm" href="<?php echo esc_url( get_permalink( $bndc_page_id ) ); ?>" target="_blank">View ↗</a>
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
		<div class="bc-stack">

			<?php if ( ! $bndc_is_pro ) : ?>
			<!-- Upgrade CTA -->
			<div class="bc-upgrade-banner">
				<h3>&#x26A1; <?php esc_html_e( 'Upgrade to Pro', 'bandhan-community' ); ?></h3>
				<p><?php esc_html_e( 'Unlock Gamification, Stories, Media uploads, Polls, and WooCommerce integration.', 'bandhan-community' ); ?></p>
				<?php if ( '' !== bndc_pro_url() ) : ?>
				<a href="<?php echo esc_url( bndc_pro_url() ); ?>" target="_blank" rel="noopener" class="button">
					<?php esc_html_e( 'Learn more &#x2192;', 'bandhan-community' ); ?>
				</a>
				<?php endif; ?>
			</div>
			<?php endif; ?>

			<!-- Shortcodes reference -->
			<div class="bc-card">
				<div class="bc-card__header">
					<h2 class="bc-card__title">
						<span class="dashicons dashicons-shortcode bc-section-icon bc-section-icon--lg"></span>
						<?php esc_html_e( 'Shortcodes', 'bandhan-community' ); ?>
					</h2>
				</div>
				<div class="bc-shortcode-list">
					<?php foreach ( [
						'[bndc_feed]'              => __( 'Community feed', 'bandhan-community' ),
						'[bndc_members]'           => __( 'Members directory', 'bandhan-community' ),
						'[bndc_groups]'            => __( 'Groups directory', 'bandhan-community' ),
						'[bndc_messages]'          => __( 'Direct messages', 'bandhan-community' ),
						'[bndc_profile]'           => __( 'User profile', 'bandhan-community' ),
						'[bndc_notifications]'     => __( 'Notifications list', 'bandhan-community' ),
						'[bndc_notification_bell]' => __( 'Notification bell', 'bandhan-community' ),
					] as $bndc_sc => $bndc_desc ) : ?>
					<div class="bc-shortcode-item">
						<code><?php echo esc_html( $bndc_sc ); ?></code>
						<span><?php echo esc_html( $bndc_desc ); ?></span>
					</div>
					<?php endforeach; ?>
				</div>
			</div>

		</div>
	</div>

</div>
