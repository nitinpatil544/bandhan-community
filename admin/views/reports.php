<?php
/**
 * Admin view: Moderation Queue
 *
 * @package BuddyCommunity
 */

if ( ! defined( 'ABSPATH' ) ) exit;
if ( ! current_user_can( 'manage_options' ) ) wp_die( esc_html__( 'Access denied.', 'buddycommunity' ) );

global $wpdb;

$status   = sanitize_key( $_GET['status'] ?? 'pending' );
$paged    = max( 1, (int) ( $_GET['paged'] ?? 1 ) );
$per_page = 20;
$offset   = ( $paged - 1 ) * $per_page;
$table    = $wpdb->prefix . 'bc_reports';

$allowed_statuses = [ 'pending', 'resolved', 'dismissed', 'all' ];
if ( ! in_array( $status, $allowed_statuses, true ) ) $status = 'pending';

$where        = $status !== 'all' ? $wpdb->prepare( 'WHERE r.status = %s', $status ) : '';
$reports      = $wpdb->get_results( "SELECT r.*, u.display_name AS reporter_name FROM {$table} r LEFT JOIN {$wpdb->users} u ON r.reporter_id = u.ID {$where} ORDER BY r.created_at DESC LIMIT {$per_page} OFFSET {$offset}" );
$total        = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} r {$where}" );
$total_pages  = (int) ceil( $total / $per_page );
$pending_count= (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE status='pending'" );

$tab_counts = [
	'pending'   => $pending_count,
	'resolved'  => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE status='resolved'" ),
	'dismissed' => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE status='dismissed'" ),
	'all'       => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" ),
];

$tab_labels = [
	'pending'   => __( 'Pending',   'buddycommunity' ),
	'resolved'  => __( 'Resolved',  'buddycommunity' ),
	'dismissed' => __( 'Dismissed', 'buddycommunity' ),
	'all'       => __( 'All',       'buddycommunity' ),
];
?>
<div class="wrap bc-admin-wrap">

	<!-- Page header -->
	<div class="bc-page-header">
		<div class="bc-page-header__left">
			<div class="bc-page-header__icon">
				<span class="dashicons dashicons-flag"></span>
			</div>
			<div>
				<h1 class="bc-page-header__title">
					<?php esc_html_e( 'Moderation Queue', 'buddycommunity' ); ?>
					<?php if ( $pending_count > 0 ) : ?>
					<span class="bc-pill bc-pill--count" style="vertical-align:middle;margin-left:8px"><?php echo esc_html( $pending_count ); ?></span>
					<?php endif; ?>
				</h1>
				<p class="bc-page-header__subtitle"><?php esc_html_e( 'Review and action community reports', 'buddycommunity' ); ?></p>
			</div>
		</div>
	</div>

	<!-- Filter tabs -->
	<div class="bc-filter-tabs">
		<?php foreach ( $tab_labels as $s => $label ) : ?>
		<a href="<?php echo esc_url( add_query_arg( [ 'status' => $s, 'paged' => 1 ] ) ); ?>"
			class="bc-filter-tab <?php echo $status === $s ? 'bc-filter-tab--active' : ''; ?>">
			<?php echo esc_html( $label ); ?>
			<?php if ( $tab_counts[ $s ] > 0 ) : ?>
			<span class="bc-pill <?php echo $s === 'pending' ? 'bc-pill--error' : 'bc-pill--neutral'; ?>" style="padding:1px 7px">
				<?php echo esc_html( $tab_counts[ $s ] ); ?>
			</span>
			<?php endif; ?>
		</a>
		<?php endforeach; ?>
	</div>

	<?php if ( $reports ) : ?>

	<div class="bc-card bc-card--flush">
		<table class="bc-admin-table">
			<thead>
				<tr>
					<th style="width:36px;padding-left:20px">
						<input type="checkbox" id="cb-select-all" aria-label="<?php esc_attr_e( 'Select all', 'buddycommunity' ); ?>">
					</th>
					<th><?php esc_html_e( 'Content', 'buddycommunity' ); ?></th>
					<th><?php esc_html_e( 'Reporter', 'buddycommunity' ); ?></th>
					<th><?php esc_html_e( 'Reason', 'buddycommunity' ); ?></th>
					<th><?php esc_html_e( 'Status', 'buddycommunity' ); ?></th>
					<th><?php esc_html_e( 'Date', 'buddycommunity' ); ?></th>
					<th><?php esc_html_e( 'Actions', 'buddycommunity' ); ?></th>
				</tr>
			</thead>
			<tbody>
			<?php foreach ( $reports as $report ) :
				$badge_class = match( $report->status ) {
					'resolved'  => 'bc-mod-badge--resolved',
					'dismissed' => 'bc-mod-badge--dismissed',
					default     => 'bc-mod-badge--pending',
				};
				// The DB columns are object_type / object_id. Look up a short preview
				// of the reported content so moderators can review before acting.
				$obj_type = (string) ( $report->object_type ?? '' );
				$obj_id   = (int) ( $report->object_id ?? 0 );
				$type     = $obj_type ? ucfirst( $obj_type ) : __( 'Unknown', 'buddycommunity' );
				$snippet  = '';
				$link     = '';
				if ( $obj_id > 0 ) {
					if ( 'activity' === $obj_type ) {
						$raw     = $wpdb->get_var( $wpdb->prepare( "SELECT content FROM {$wpdb->prefix}bc_activities WHERE id = %d", $obj_id ) );
						$snippet = ( null !== $raw ) ? wp_trim_words( wp_strip_all_tags( (string) $raw ), 16, '…' ) : '';
						$link    = home_url( '/community/?section=feed' ) . '#bc-activity-' . $obj_id;
					} elseif ( 'comment' === $obj_type ) {
						$raw     = $wpdb->get_var( $wpdb->prepare( "SELECT content FROM {$wpdb->prefix}bc_comments WHERE id = %d", $obj_id ) );
						$snippet = ( null !== $raw ) ? wp_trim_words( wp_strip_all_tags( (string) $raw ), 16, '…' ) : '';
					} elseif ( 'user' === $obj_type ) {
						// Reported MEMBER (front-end "Report" on member cards /
						// profile menus): show who was reported, linked to their
						// profile so moderators can review the account itself.
						$reported_user = get_userdata( $obj_id );
						if ( $reported_user ) {
							$snippet = $reported_user->display_name . ' (@' . $reported_user->user_login . ')';
							$link    = function_exists( 'bc_member_url' ) ? bc_member_url( $reported_user->user_login ) : '';
						}
					} elseif ( 'group' === $obj_type ) {
						// Reported GROUP (front-end "Report group" on the group
						// header menu): show the group's name, linked to it.
						$reported_group = $wpdb->get_row( $wpdb->prepare( "SELECT name, slug FROM {$wpdb->prefix}bc_groups WHERE id = %d", $obj_id ) );
						if ( $reported_group ) {
							$snippet = (string) $reported_group->name;
							$link    = home_url( '/groups/' . $reported_group->slug . '/' );
						}
					}
				}
			?>
			<tr data-report-id="<?php echo esc_attr( $report->id ); ?>">
				<td style="padding-left:20px">
					<input type="checkbox" name="report[]" value="<?php echo esc_attr( $report->id ); ?>">
				</td>
				<td>
					<div style="font-size:12px;font-weight:600;color:var(--bc-a-text);margin-bottom:2px">
						<?php echo esc_html( $type ); ?>
						<?php if ( $obj_id ) : ?>
							<span style="color:var(--bc-a-text-3);font-weight:400">#<?php echo esc_html( (string) $obj_id ); ?></span>
						<?php endif; ?>
					</div>
					<?php if ( '' !== $snippet ) : ?>
						<div style="font-size:12px;color:var(--bc-a-text-2);max-width:280px">
							<?php if ( $link ) : ?>
								<a href="<?php echo esc_url( $link ); ?>" target="_blank" rel="noopener" style="color:var(--bc-a-text-2)">“<?php echo esc_html( $snippet ); ?>”</a>
							<?php else : ?>
								“<?php echo esc_html( $snippet ); ?>”
							<?php endif; ?>
						</div>
					<?php elseif ( $obj_id ) : ?>
						<div style="font-size:12px;color:var(--bc-a-text-3);font-style:italic">
							<?php esc_html_e( '(content removed or unavailable)', 'buddycommunity' ); ?>
						</div>
					<?php endif; ?>
				</td>
				<td>
					<span style="font-size:13px;color:var(--bc-a-text)">
						<?php echo esc_html( $report->reporter_name ?? __( 'Unknown', 'buddycommunity' ) ); ?>
					</span>
				</td>
				<td>
					<span style="font-size:12px;color:var(--bc-a-text-2)">
						<?php echo esc_html( $report->reason ?: '—' ); ?>
					</span>
				</td>
				<td>
					<span class="bc-mod-badge <?php echo esc_attr( $badge_class ); ?>">
						<?php echo esc_html( ucfirst( (string) $report->status ) ); ?>
					</span>
				</td>
				<td style="font-size:12px;color:var(--bc-a-text-3);white-space:nowrap">
					<?php echo esc_html( date_i18n( get_option( 'date_format' ), strtotime( (string) $report->created_at ) ) ); ?>
				</td>
				<td>
					<?php if ( $report->status === 'pending' ) : ?>
					<div class="bc-btn-group">
						<button class="bc-action-btn bc-action-btn--primary"
							data-bc-mod-action="resolve"
							data-report-id="<?php echo esc_attr( $report->id ); ?>">
							<?php esc_html_e( 'Resolve', 'buddycommunity' ); ?>
						</button>
						<button class="bc-action-btn bc-action-btn--ghost"
							data-bc-mod-action="dismiss"
							data-report-id="<?php echo esc_attr( $report->id ); ?>">
							<?php esc_html_e( 'Dismiss', 'buddycommunity' ); ?>
						</button>
						<?php // "Delete & resolve" only applies to content reports — a reported
						// member has no single piece of content to delete (moderators can
						// review the linked profile and act from Users instead). ?>
						<?php if ( $obj_id && in_array( $obj_type, [ 'activity', 'comment' ], true ) ) : ?>
						<button class="bc-action-btn bc-action-btn--danger"
							data-bc-mod-action="delete_content"
							data-report-id="<?php echo esc_attr( $report->id ); ?>"
							title="<?php esc_attr_e( 'Delete the reported content and resolve', 'buddycommunity' ); ?>">
							<?php esc_html_e( 'Delete & resolve', 'buddycommunity' ); ?>
						</button>
						<?php endif; ?>
					</div>
					<?php else : ?>
					<span style="font-size:12px;color:var(--bc-a-text-3)"><?php esc_html_e( 'Actioned', 'buddycommunity' ); ?></span>
					<?php endif; ?>
				</td>
			</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
	</div>

	<?php else : ?>

	<div class="bc-card">
		<div class="bc-empty-state">
			<?php if ( $status === 'pending' ) : ?>
				<span class="bc-empty-state__icon dashicons dashicons-yes-alt" style="color:var(--bc-a-success)"></span>
				<h3><?php esc_html_e( 'All clear!', 'buddycommunity' ); ?></h3>
				<p><?php esc_html_e( 'No pending reports. Your community is in good shape.', 'buddycommunity' ); ?></p>
			<?php else : ?>
				<span class="bc-empty-state__icon dashicons dashicons-flag"></span>
				<h3><?php esc_html_e( 'No reports found', 'buddycommunity' ); ?></h3>
				<p><?php esc_html_e( 'No reports match the current filter.', 'buddycommunity' ); ?></p>
			<?php endif; ?>
		</div>
	</div>

	<?php endif; ?>

	<!-- Pagination -->
	<?php if ( $total_pages > 1 ) : ?>
	<div style="display:flex;justify-content:flex-end;margin-top:16px">
		<?php
		echo paginate_links( [
			'base'      => add_query_arg( 'paged', '%#%' ),
			'format'    => '',
			'prev_text' => '&laquo; ' . __( 'Prev', 'buddycommunity' ),
			'next_text' => __( 'Next', 'buddycommunity' ) . ' &raquo;',
			'total'     => $total_pages,
			'current'   => $paged,
			'type'      => 'plain',
		] );
		?>
	</div>
	<?php endif; ?>

</div>
