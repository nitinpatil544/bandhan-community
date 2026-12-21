<?php
/**
 * Admin view: Moderation Queue
 *
 * @package Bandhan Community
 */

if ( ! defined( 'ABSPATH' ) ) exit;
if ( ! current_user_can( 'manage_options' ) ) wp_die( esc_html__( 'Access denied.', 'bandhan-community' ) );

global $wpdb;

$status   = sanitize_key( wp_unslash( $_GET['status'] ?? 'pending' ) );
$paged    = max( 1, absint( wp_unslash( $_GET['paged'] ?? 1 ) ) );
$per_page = 20;
$bndc_offset   = ( $paged - 1 ) * $per_page;
$bndc_table    = $wpdb->prefix . 'bndc_reports';

$bndc_allowed_statuses = [ 'pending', 'resolved', 'dismissed', 'all' ];
if ( ! in_array( $status, $bndc_allowed_statuses, true ) ) $status = 'pending';

// Table names are built from $wpdb->prefix; every value goes through prepare().
if ( 'all' !== $status ) {
	$bndc_reports = $wpdb->get_results( $wpdb->prepare(
		"SELECT r.*, u.display_name AS reporter_name FROM {$bndc_table} r LEFT JOIN {$wpdb->users} u ON r.reporter_id = u.ID WHERE r.status = %s ORDER BY r.created_at DESC LIMIT %d OFFSET %d",
		$status,
		$per_page,
		$bndc_offset
	) );
} else {
	$bndc_reports = $wpdb->get_results( $wpdb->prepare(
		"SELECT r.*, u.display_name AS reporter_name FROM {$bndc_table} r LEFT JOIN {$wpdb->users} u ON r.reporter_id = u.ID ORDER BY r.created_at DESC LIMIT %d OFFSET %d",
		$per_page,
		$bndc_offset
	) );
}
/**
 * Filter the reports about to be listed.
 *
 * Lets a module annotate rows (e.g. attach an AI severity score) and reorder
 * them. Applied to the page that is already loaded rather than to the SQL, so
 * an annotator can sort on data that does not live in bndc_reports.
 *
 * @since 1.0.0
 * @param object[] $bndc_reports Rows for this page.
 * @param string   $status  Current tab.
 */
$bndc_reports      = (array) apply_filters( 'bndc_admin_reports', (array) $bndc_reports, $status );
$bndc_total        = 'all' !== $status
	? (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$bndc_table} WHERE status = %s", $status ) )
	: (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$bndc_table}" );
$bndc_total_pages  = (int) ceil( $bndc_total / $per_page );
$bndc_pending_count= (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$bndc_table} WHERE status='pending'" );

$bndc_tab_counts = [
	'pending'   => $bndc_pending_count,
	'resolved'  => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$bndc_table} WHERE status='resolved'" ),
	'dismissed' => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$bndc_table} WHERE status='dismissed'" ),
	'all'       => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$bndc_table}" ),
];

$bndc_tab_labels = [
	'pending'   => __( 'Pending',   'bandhan-community' ),
	'resolved'  => __( 'Resolved',  'bandhan-community' ),
	'dismissed' => __( 'Dismissed', 'bandhan-community' ),
	'all'       => __( 'All',       'bandhan-community' ),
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
					<?php esc_html_e( 'Moderation Queue', 'bandhan-community' ); ?>
					<?php if ( $bndc_pending_count > 0 ) : ?>
					<span class="bc-pill bc-pill--count bc-ml-8 bc-valign-mid"><?php echo esc_html( $bndc_pending_count ); ?></span>
					<?php endif; ?>
				</h1>
				<p class="bc-page-header__subtitle"><?php esc_html_e( 'Review and action community reports', 'bandhan-community' ); ?></p>
			</div>
		</div>
	</div>

	<!-- Filter tabs -->
	<div class="bc-filter-tabs">
		<?php foreach ( $bndc_tab_labels as $s => $bndc_label ) : ?>
		<a href="<?php echo esc_url( add_query_arg( [ 'status' => $s, 'paged' => 1 ] ) ); ?>"
			class="bc-filter-tab <?php echo $status === $s ? 'bc-filter-tab--active' : ''; ?>">
			<?php echo esc_html( $bndc_label ); ?>
			<?php if ( $bndc_tab_counts[ $s ] > 0 ) : ?>
			<span class="bc-pill <?php echo $s === 'pending' ? 'bc-pill--error' : 'bc-pill--neutral'; ?> bc-pill--tight">
				<?php echo esc_html( $bndc_tab_counts[ $s ] ); ?>
			</span>
			<?php endif; ?>
		</a>
		<?php endforeach; ?>
	</div>

	<?php if ( $bndc_reports ) : ?>

	<div class="bc-card bc-card--flush">
		<table class="bc-admin-table">
			<thead>
				<tr>
					<th class="bc-th-checkbox">
						<input type="checkbox" id="cb-select-all" aria-label="<?php esc_attr_e( 'Select all', 'bandhan-community' ); ?>">
					</th>
					<?php
					// Only shown when something actually annotated the rows, so
					// a site without the AI module sees the table exactly as
					// before rather than an empty column with no explanation.
					$bndc_has_severity = (bool) array_filter(
						$bndc_reports,
						static fn( $r ): bool => isset( $r->ai_score )
					);
					?>
					<?php if ( $bndc_has_severity ) : ?>
						<th title="<?php esc_attr_e( 'How serious the AI judged this report. Advisory only.', 'bandhan-community' ); ?>">
							<?php esc_html_e( 'Severity', 'bandhan-community' ); ?>
						</th>
					<?php endif; ?>
					<th><?php esc_html_e( 'Content', 'bandhan-community' ); ?></th>
					<th><?php esc_html_e( 'Reporter', 'bandhan-community' ); ?></th>
					<th><?php esc_html_e( 'Reason', 'bandhan-community' ); ?></th>
					<th><?php esc_html_e( 'Status', 'bandhan-community' ); ?></th>
					<th><?php esc_html_e( 'Date', 'bandhan-community' ); ?></th>
					<th><?php esc_html_e( 'Actions', 'bandhan-community' ); ?></th>
				</tr>
			</thead>
			<tbody>
			<?php foreach ( $bndc_reports as $bndc_report ) :
				$bndc_badge_class = match( $bndc_report->status ) {
					'resolved'  => 'bc-mod-badge--resolved',
					'dismissed' => 'bc-mod-badge--dismissed',
					default     => 'bc-mod-badge--pending',
				};
				// The DB columns are object_type / object_id. Look up a short preview
				// of the reported content so moderators can review before acting.
				$bndc_obj_type = (string) ( $bndc_report->object_type ?? '' );
				$bndc_obj_id   = (int) ( $bndc_report->object_id ?? 0 );
				$type     = $bndc_obj_type ? ucfirst( $bndc_obj_type ) : __( 'Unknown', 'bandhan-community' );
				$bndc_snippet  = '';
				$link     = '';
				if ( $bndc_obj_id > 0 ) {
					if ( 'activity' === $bndc_obj_type ) {
						$bndc_raw     = $wpdb->get_var( $wpdb->prepare( "SELECT content FROM {$wpdb->prefix}bndc_activities WHERE id = %d", $bndc_obj_id ) );
						$bndc_snippet = ( null !== $bndc_raw ) ? wp_trim_words( wp_strip_all_tags( (string) $bndc_raw ), 16, '…' ) : '';
						$link    = home_url( '/community/?section=feed' ) . '#bc-activity-' . $bndc_obj_id;
					} elseif ( 'comment' === $bndc_obj_type ) {
						$bndc_raw     = $wpdb->get_var( $wpdb->prepare( "SELECT content FROM {$wpdb->prefix}bndc_comments WHERE id = %d", $bndc_obj_id ) );
						$bndc_snippet = ( null !== $bndc_raw ) ? wp_trim_words( wp_strip_all_tags( (string) $bndc_raw ), 16, '…' ) : '';
					} elseif ( 'user' === $bndc_obj_type ) {
						// Reported MEMBER (front-end "Report" on member cards /
						// profile menus): show who was reported, linked to their
						// profile so moderators can review the account itself.
						$bndc_reported_user = get_userdata( $bndc_obj_id );
						if ( $bndc_reported_user ) {
							$bndc_snippet = $bndc_reported_user->display_name . ' (@' . $bndc_reported_user->user_login . ')';
							$link    = function_exists( 'bndc_member_url' ) ? bndc_member_url( $bndc_reported_user->user_login ) : '';
						}
					} elseif ( 'group' === $bndc_obj_type ) {
						// Reported GROUP (front-end "Report group" on the group
						// header menu): show the group's name, linked to it.
						$bndc_reported_group = $wpdb->get_row( $wpdb->prepare( "SELECT name, slug FROM {$wpdb->prefix}bndc_groups WHERE id = %d", $bndc_obj_id ) );
						if ( $bndc_reported_group ) {
							$bndc_snippet = (string) $bndc_reported_group->name;
							$link    = home_url( '/groups/' . $bndc_reported_group->slug . '/' );
						}
					}
				}
			?>
			<tr data-report-id="<?php echo esc_attr( $bndc_report->id ); ?>">
				<td class="bc-pl-20">
					<input type="checkbox" name="report[]" value="<?php echo esc_attr( $bndc_report->id ); ?>">
				</td>
				<?php if ( $bndc_has_severity ) : ?>
					<td class="bc-cell-nowrap">
						<?php if ( isset( $bndc_report->ai_score ) ) : ?>
							<?php
							$bndc_score = (float) $bndc_report->ai_score;
							// Banded, not just a bare number: a moderator
							// scanning the list needs to see where to look, not
							// to compare decimals.
							// Reuses the pill modifiers this admin CSS already
							// defines rather than inventing danger/muted, which
							// would have rendered as unstyled text.
							$bndc_tone = $bndc_score >= 0.8 ? 'error' : ( $bndc_score >= 0.5 ? 'warning' : 'neutral' );
							$bndc_cats = isset( $bndc_report->ai_categories ) ? (array) $bndc_report->ai_categories : [];
							?>
							<span class="bc-pill bc-pill--<?php echo esc_attr( $bndc_tone ); ?>"
								title="<?php echo esc_attr(
									$bndc_cats
										? implode( ', ', $bndc_cats )
										: __( 'Nothing flagged', 'bandhan-community' )
								); ?>">
								<?php echo esc_html( number_format_i18n( $bndc_score, 2 ) ); ?>
							</span>
						<?php else : ?>
							<span class="bc-text-faint" title="<?php esc_attr_e( 'Not scored yet', 'bandhan-community' ); ?>">—</span>
						<?php endif; ?>
					</td>
				<?php endif; ?>
				<td>
					<div class="bc-text-strong-sm">
						<?php echo esc_html( $type ); ?>
						<?php if ( $bndc_obj_id ) : ?>
							<span class="bc-text-faint bc-fw-normal">#<?php echo esc_html( (string) $bndc_obj_id ); ?></span>
						<?php endif; ?>
					</div>
					<?php if ( '' !== $bndc_snippet ) : ?>
						<div class="bc-text-hint bc-maxw-280">
							<?php if ( $link ) : ?>
								<a class="bc-text-2" href="<?php echo esc_url( $link ); ?>" target="_blank" rel="noopener">“<?php echo esc_html( $bndc_snippet ); ?>”</a>
							<?php else : ?>
								“<?php echo esc_html( $bndc_snippet ); ?>”
							<?php endif; ?>
						</div>
					<?php elseif ( $bndc_obj_id ) : ?>
						<div class="bc-text-faint bc-text-faint--sm bc-italic">
							<?php esc_html_e( '(content removed or unavailable)', 'bandhan-community' ); ?>
						</div>
					<?php endif; ?>
				</td>
				<td>
					<span class="bc-text-13">
						<?php echo esc_html( $bndc_report->reporter_name ?? __( 'Unknown', 'bandhan-community' ) ); ?>
					</span>
				</td>
				<td>
					<span class="bc-text-hint">
						<?php echo esc_html( $bndc_report->reason ?: '—' ); ?>
					</span>
				</td>
				<td>
					<span class="bc-mod-badge <?php echo esc_attr( $bndc_badge_class ); ?>">
						<?php echo esc_html( ucfirst( (string) $bndc_report->status ) ); ?>
					</span>
				</td>
				<td class="bc-text-faint bc-text-faint--sm bc-cell-nowrap">
					<?php echo esc_html( date_i18n( get_option( 'date_format' ), strtotime( (string) $bndc_report->created_at ) ) ); ?>
				</td>
				<td>
					<?php if ( $bndc_report->status === 'pending' ) : ?>
					<div class="bc-btn-group">
						<button class="bc-action-btn bc-action-btn--primary"
							data-bc-mod-action="resolve"
							data-report-id="<?php echo esc_attr( $bndc_report->id ); ?>">
							<?php esc_html_e( 'Resolve', 'bandhan-community' ); ?>
						</button>
						<button class="bc-action-btn bc-action-btn--ghost"
							data-bc-mod-action="dismiss"
							data-report-id="<?php echo esc_attr( $bndc_report->id ); ?>">
							<?php esc_html_e( 'Dismiss', 'bandhan-community' ); ?>
						</button>
						<?php // "Delete & resolve" only applies to content reports — a reported
						// member has no single piece of content to delete (moderators can
						// review the linked profile and act from Users instead). ?>
						<?php if ( $bndc_obj_id && in_array( $bndc_obj_type, [ 'activity', 'comment' ], true ) ) : ?>
						<button class="bc-action-btn bc-action-btn--danger"
							data-bc-mod-action="delete_content"
							data-report-id="<?php echo esc_attr( $bndc_report->id ); ?>"
							title="<?php esc_attr_e( 'Delete the reported content and resolve', 'bandhan-community' ); ?>">
							<?php esc_html_e( 'Delete & resolve', 'bandhan-community' ); ?>
						</button>
						<?php endif; ?>
					</div>
					<?php else : ?>
					<span class="bc-text-faint bc-text-faint--sm"><?php esc_html_e( 'Actioned', 'bandhan-community' ); ?></span>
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
				<span class="bc-empty-state__icon dashicons dashicons-yes-alt bc-text-success"></span>
				<h3><?php esc_html_e( 'All clear!', 'bandhan-community' ); ?></h3>
				<p><?php esc_html_e( 'No pending reports. Your community is in good shape.', 'bandhan-community' ); ?></p>
			<?php else : ?>
				<span class="bc-empty-state__icon dashicons dashicons-flag"></span>
				<h3><?php esc_html_e( 'No reports found', 'bandhan-community' ); ?></h3>
				<p><?php esc_html_e( 'No reports match the current filter.', 'bandhan-community' ); ?></p>
			<?php endif; ?>
		</div>
	</div>

	<?php endif; ?>

	<!-- Pagination -->
	<?php if ( $bndc_total_pages > 1 ) : ?>
	<div class="bc-row-end bc-mt-16">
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
