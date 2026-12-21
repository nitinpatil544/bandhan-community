<?php
/**
 * Admin view: Members
 *
 * @package Bandhan Community
 */

use BandhanCommunity\Modules\Auth\AuthModule;

if ( ! defined( 'ABSPATH' ) ) exit;
if ( ! current_user_can( 'manage_options' ) ) wp_die( esc_html__( 'Access denied.', 'bandhan-community' ) );

global $wpdb;

$paged    = max( 1, absint( wp_unslash( $_GET['paged'] ?? 1 ) ) );
$per_page = 20;
$bndc_offset   = ( $paged - 1 ) * $per_page;
$search   = sanitize_text_field( wp_unslash( $_GET['s'] ?? '' ) );
$status   = sanitize_key( wp_unslash( $_GET['status'] ?? 'all' ) );

$bndc_query_args = [
	'number'  => $per_page,
	'offset'  => $bndc_offset,
	'orderby' => 'registered',
	'order'   => 'DESC',
];

if ( $search ) {
	$bndc_query_args['search']         = '*' . $search . '*';
	$bndc_query_args['search_columns'] = [ 'user_login', 'display_name', 'user_email' ];
}

// Filter by approval status.
if ( 'pending' === $status ) {
	$bndc_query_args['meta_key']   = AuthModule::STATUS_META; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
	$bndc_query_args['meta_value'] = AuthModule::STATUS_PENDING; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
}

$bndc_pending_total = AuthModule::pending_count();

$bndc_users       = get_users( $bndc_query_args );
$bndc_total_users = count( get_users( array_merge( $bndc_query_args, [ 'number' => -1, 'offset' => 0, 'fields' => 'ids' ] ) ) );
$bndc_total_pages = (int) ceil( $bndc_total_users / $per_page );
?>
<div class="wrap bc-admin-wrap">

	<!-- Page header -->
	<div class="bc-page-header">
		<div class="bc-page-header__left">
			<div class="bc-page-header__icon">
				<span class="dashicons dashicons-admin-users"></span>
			</div>
			<div>
				<h1 class="bc-page-header__title">
					<?php esc_html_e( 'Members', 'bandhan-community' ); ?>
					<span class="bc-pill bc-pill--primary bc-text-faint--sm bc-ml-8 bc-valign-mid"><?php echo esc_html( number_format_i18n( $bndc_total_users ) ); ?></span>
				</h1>
				<p class="bc-page-header__subtitle"><?php esc_html_e( 'Manage your community members', 'bandhan-community' ); ?></p>
			</div>
		</div>
	</div>

	<?php
	$bndc_done = isset( $_GET['bndc_member_action'] ) ? sanitize_key( wp_unslash( $_GET['bndc_member_action'] ) ) : '';
	if ( 'approved' === $bndc_done ) : ?>
		<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Member approved. They can now log in.', 'bandhan-community' ); ?></p></div>
	<?php elseif ( 'rejected' === $bndc_done ) : ?>
		<div class="notice notice-warning is-dismissible"><p><?php esc_html_e( 'Member rejected. They are blocked from logging in.', 'bandhan-community' ); ?></p></div>
	<?php elseif ( 'verified' === $bndc_done ) : ?>
		<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Member verified. Their badge is now visible across the community.', 'bandhan-community' ); ?></p></div>
	<?php elseif ( 'unverified' === $bndc_done ) : ?>
		<div class="notice notice-warning is-dismissible"><p><?php esc_html_e( 'Verification removed. The record is kept for your audit history.', 'bandhan-community' ); ?></p></div>
	<?php endif; ?>

	<!-- Status filter -->
	<?php
	$bndc_base_url   = admin_url( 'admin.php?page=bndc-members' );
	$bndc_all_url    = $search ? add_query_arg( 's', $search, $bndc_base_url ) : $bndc_base_url;
	$bndc_pend_url   = add_query_arg( 'status', 'pending', $bndc_all_url );
	?>
	<nav class="bc-filter-tabs bc-mb-16">
		<a href="<?php echo esc_url( $bndc_all_url ); ?>"
			class="bc-filter-tab <?php echo 'pending' !== $status ? 'bc-filter-tab--active' : ''; ?>">
			<?php esc_html_e( 'All members', 'bandhan-community' ); ?>
		</a>
		<a href="<?php echo esc_url( $bndc_pend_url ); ?>"
			class="bc-filter-tab <?php echo 'pending' === $status ? 'bc-filter-tab--active' : ''; ?>">
			<?php esc_html_e( 'Pending approval', 'bandhan-community' ); ?>
			<?php if ( $bndc_pending_total > 0 ) : ?>
				<span class="bc-pill bc-pill--warning bc-ml-6"><?php echo esc_html( number_format_i18n( $bndc_pending_total ) ); ?></span>
			<?php endif; ?>
		</a>
	</nav>

	<!-- Search bar -->
	<form method="get">
		<input type="hidden" name="status" value="<?php echo esc_attr( $status ); ?>">
		<input type="hidden" name="page" value="bndc-members">
		<div class="bc-search-row">
			<div class="bc-search-bar">
				<?php bndc_icon( 'search', '', 16 ); ?>
				<input type="search"
					name="s"
					value="<?php echo esc_attr( $search ); ?>"
					placeholder="<?php esc_attr_e( 'Search by name, username, or email…', 'bandhan-community' ); ?>"
					aria-label="<?php esc_attr_e( 'Search members', 'bandhan-community' ); ?>">
			</div>
			<button type="submit" class="bc-action-btn bc-action-btn--primary"><?php esc_html_e( 'Search', 'bandhan-community' ); ?></button>
			<?php if ( $search ) : ?>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=bndc-members' ) ); ?>" class="bc-action-btn bc-action-btn--ghost">
				<?php esc_html_e( 'Clear', 'bandhan-community' ); ?>
			</a>
			<?php endif; ?>
		</div>
	</form>

	<!-- Table -->
	<div class="bc-card bc-card--flush">
		<table class="bc-admin-table" id="bc-members-table">
			<thead>
				<tr>
					<th><?php esc_html_e( 'Member', 'bandhan-community' ); ?></th>
					<th><?php esc_html_e( 'Email', 'bandhan-community' ); ?></th>
					<th class="bc-th-center"><?php esc_html_e( 'Posts', 'bandhan-community' ); ?></th>
					<th class="bc-th-center"><?php esc_html_e( 'Friends', 'bandhan-community' ); ?></th>
					<th><?php esc_html_e( 'Joined', 'bandhan-community' ); ?></th>
					<th><?php esc_html_e( 'Status', 'bandhan-community' ); ?></th>
					<th><?php esc_html_e( 'Actions', 'bandhan-community' ); ?></th>
				</tr>
			</thead>
			<tbody>
			<?php if ( $bndc_users ) : ?>
				<?php foreach ( $bndc_users as $bndc_user ) :
					$bndc_post_count   = (int) $wpdb->get_var( $wpdb->prepare(
						"SELECT COUNT(*) FROM {$wpdb->prefix}bndc_activities WHERE user_id = %d AND status='published' AND deleted_at IS NULL",
						$bndc_user->ID
					) );
					$bndc_friend_count = (int) $wpdb->get_var( $wpdb->prepare(
						"SELECT COUNT(*) FROM {$wpdb->prefix}bndc_friendships WHERE (initiator_id=%d OR friend_id=%d) AND status='accepted'",
						$bndc_user->ID, $bndc_user->ID
					) );
					$bndc_avatar_url   = get_avatar_url( $bndc_user->ID, [ 'size' => 34 ] );
				?>
				<tr>
					<td>
						<div class="bc-member-cell">
							<img src="<?php echo esc_url( $bndc_avatar_url ); ?>"
								alt="<?php echo esc_attr( $bndc_user->display_name ); ?>"
								class="bc-admin-avatar">
							<div>
								<a href="<?php echo esc_url( get_edit_user_link( $bndc_user->ID ) ); ?>" class="bc-member-cell__name">
									<?php echo esc_html( $bndc_user->display_name ); ?>
								</a>
								<div class="bc-member-cell__username">@<?php echo esc_html( $bndc_user->user_login ); ?></div>
							</div>
						</div>
					</td>
					<td class="bc-text-faint bc-text-faint--sm"><?php echo esc_html( $bndc_user->user_email ); ?></td>
					<td class="bc-th-center bc-cell-strong"><?php echo esc_html( number_format_i18n( $bndc_post_count ) ); ?></td>
					<td class="bc-th-center bc-cell-strong"><?php echo esc_html( number_format_i18n( $bndc_friend_count ) ); ?></td>
					<td class="bc-text-faint bc-text-faint--sm bc-cell-nowrap">
						<?php echo esc_html( date_i18n( get_option( 'date_format' ), strtotime( $bndc_user->user_registered ) ) ); ?>
					</td>
					<?php $bndc_status = AuthModule::user_status( $bndc_user->ID ); ?>
					<td>
						<?php if ( AuthModule::STATUS_PENDING === $bndc_status ) : ?>
							<span class="bc-pill bc-pill--warning"><?php esc_html_e( 'Pending', 'bandhan-community' ); ?></span>
						<?php elseif ( AuthModule::STATUS_REJECTED === $bndc_status ) : ?>
							<span class="bc-pill bc-pill--error"><?php esc_html_e( 'Rejected', 'bandhan-community' ); ?></span>
						<?php else : ?>
							<span class="bc-pill bc-pill--success"><?php esc_html_e( 'Approved', 'bandhan-community' ); ?></span>
						<?php endif; ?>
					</td>
					<td>
						<div class="bc-btn-group">
							<?php if ( AuthModule::STATUS_APPROVED !== $bndc_status ) : ?>
								<a href="<?php echo esc_url( AuthModule::action_url( 'approve', $bndc_user->ID ) ); ?>"
									class="bc-action-btn bc-action-btn--primary">
									<?php esc_html_e( 'Approve', 'bandhan-community' ); ?>
								</a>
							<?php endif; ?>
							<?php if ( AuthModule::STATUS_PENDING === $bndc_status ) : ?>
								<a href="<?php echo esc_url( AuthModule::action_url( 'reject', $bndc_user->ID ) ); ?>"
									class="bc-action-btn bc-action-btn--ghost"
									onclick="return confirm('<?php echo esc_js( __( 'Reject this registration? The user will be blocked from logging in.', 'bandhan-community' ) ); ?>');">
									<?php esc_html_e( 'Reject', 'bandhan-community' ); ?>
								</a>
							<?php endif; ?>

							<?php
							/**
							 * Verification (Pro). Guarded on the class rather than only on
							 * bndc_is_pro() so the column degrades quietly if the module is
							 * switched off in Settings → Modules while the licence is active.
							 */
							if ( class_exists( '\BandhanCommunity\Modules\Verification\VerificationModule' ) ) :
								$bndc_verified = bndc_is_user_verified( $bndc_user->ID );
								?>
								<?php if ( $bndc_verified ) : ?>
									<a href="<?php echo esc_url( \BandhanCommunity\Modules\Verification\VerificationModule::action_url( 'unverify', $bndc_user->ID ) ); ?>"
										class="bc-action-btn bc-action-btn--ghost"
										onclick="return confirm('<?php echo esc_js( __( 'Remove this member\'s verified badge?', 'bandhan-community' ) ); ?>');">
										<?php esc_html_e( 'Unverify', 'bandhan-community' ); ?>
									</a>
								<?php else : ?>
									<a href="<?php echo esc_url( \BandhanCommunity\Modules\Verification\VerificationModule::action_url( 'verify', $bndc_user->ID ) ); ?>"
										class="bc-action-btn bc-action-btn--ghost">
										<?php esc_html_e( 'Verify', 'bandhan-community' ); ?>
									</a>
								<?php endif; ?>
							<?php endif; ?>
							<a href="<?php echo esc_url( bndc_member_url( $bndc_user->user_login ) ); ?>"
								target="_blank"
								class="bc-action-btn bc-action-btn--ghost">
								<?php esc_html_e( 'Profile', 'bandhan-community' ); ?>
							</a>
							<a href="<?php echo esc_url( get_edit_user_link( $bndc_user->ID ) ); ?>"
								class="bc-action-btn bc-action-btn--ghost">
								<?php esc_html_e( 'Edit', 'bandhan-community' ); ?>
							</a>
						</div>
					</td>
				</tr>
				<?php endforeach; ?>
			<?php else : ?>
				<tr>
					<td colspan="7">
						<div class="bc-empty-state">
							<span class="bc-empty-state__icon dashicons dashicons-admin-users"></span>
							<h3><?php esc_html_e( 'No members found', 'bandhan-community' ); ?></h3>
							<p><?php echo $search ? esc_html__( 'Try a different search term.', 'bandhan-community' ) : esc_html__( 'No community members yet.', 'bandhan-community' ); ?></p>
						</div>
					</td>
				</tr>
			<?php endif; ?>
			</tbody>
		</table>
	</div>

	<!-- Pagination -->
	<?php if ( $bndc_total_pages > 1 ) : ?>
	<?php bndc_inline_start(); ?>
	.bc-admin-pagination{display:flex;justify-content:flex-end;align-items:center;gap:4px;margin-top:16px;flex-wrap:wrap}
	.bc-admin-pagination .page-numbers{display:inline-flex;align-items:center;justify-content:center;min-width:32px;height:32px;padding:0 8px;border-radius:6px;font-size:13px;font-weight:500;text-decoration:none;line-height:1;border:1px solid #ddd;background:#fff;color:#2271b1;transition:background .15s,color .15s}
	.bc-admin-pagination .page-numbers:hover{background:#f0f6fc;border-color:#2271b1}
	.bc-admin-pagination .page-numbers.current{background:#2271b1;color:#fff;border-color:#2271b1;cursor:default}
	.bc-admin-pagination .page-numbers.dots{border:none;background:none;color:#666;min-width:auto;padding:0 4px}
	<?php bndc_inline_end( 'style' ); ?>
	<div class="bc-admin-pagination">
		<?php
		echo wp_kses_post( paginate_links( [
			'base'      => add_query_arg( 'paged', '%#%' ),
			'format'    => '',
			'prev_text' => '&laquo; ' . __( 'Prev', 'bandhan-community' ),
			'next_text' => __( 'Next', 'bandhan-community' ) . ' &raquo;',
			'total'     => $bndc_total_pages,
			'current'   => $paged,
			'type'      => 'plain',
		] ) );
		?>
	</div>
	<?php endif; ?>

</div>
