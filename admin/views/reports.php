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
$offset   = ( $paged - 1 ) * $per_page;
$table    = $wpdb->prefix . 'bndc_reports';

$allowed_statuses = [ 'pending', 'resolved', 'dismissed', 'all' ];
if ( ! in_array( $status, $allowed_statuses, true ) ) $status = 'pending';

$where        = $status !== 'all' ? $wpdb->prepare( 'WHERE r.status = %s', $status ) : '';
$reports      = $wpdb->get_results( "SELECT r.*, u.display_name AS reporter_name FROM {$table} r LEFT JOIN {$wpdb->users} u ON r.reporter_id = u.ID {$where} ORDER BY r.created_at DESC LIMIT {$per_page} OFFSET {$offset}" );
/**
 * Filter the reports about to be listed.
 *
 * Lets a module annotate rows (e.g. attach an AI severity score) and reorder
 * them. Applied to the page that is already loaded rather than to the SQL, so
 * an annotator can sort on data that does not live in bndc_reports.
 *
 * @since 1.0.0
 * @param object[] $reports Rows for this page.
 * @param string   $status  Current tab.
 */
$reports      = (array) apply_filters( 'bndc_admin_reports', (array) $reports, $status );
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
					<?php if ( $pending_count > 0 ) : ?>
					<span class="bc-pill bc-pill--count bc-ml-8 bc-valign-mid"><?php echo esc_html( $pending_count ); ?></span>
					<?php endif; ?>
				</h1>
				<p class="bc-page-header__subtitle"><?php esc_html_e( 'Review and action community reports', 'bandhan-community' ); ?></p>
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
			<span class="bc-pill <?php echo $s === 'pending' ? 'bc-pill--error' : 'bc-pill--neutral'; ?> bc-pill--tight">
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
					<th class="bc-th-checkbox">
						<input type="checkbox" id="cb-select-all" aria-label="<?php esc_attr_e( 'Select all', 'bandhan-community' ); ?>">
					</th>
					<?php
					// Only shown when something actually annotated the rows, so
					// a site without the AI module sees the table exactly as
					// before rather than an empty column with no explanation.
					$bndc_has_severity = (bool) array_filter(
						$reports,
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
				$type     = $obj_type ? ucfirst( $obj_type ) : __( 'Unknown', 'bandhan-community' );
				$snippet  = '';
				$link     = '';
				if ( $obj_id > 0 ) {
					if ( 'activity' === $obj_type ) {
						$raw     = $wpdb->get_var( $wpdb->prepare( "SELECT content FROM {$wpdb->prefix}bndc_activities WHERE id = %d", $obj_id ) );
						$snippet = ( null !== $raw ) ? wp_trim_words( wp_strip_all_tags( (string) $raw ), 16, '…' ) : '';
						$link    = home_url( '/community/?section=feed' ) . '#bc-activity-' . $obj_id;
					} elseif ( 'comment' === $obj_type ) {
						$raw     = $wpdb->get_var( $wpdb->prepare( "SELECT content FROM {$wpdb->prefix}bndc_comments WHERE id = %d", $obj_id ) );
						$snippet = ( null !== $raw ) ? wp_trim_words( wp_strip_all_tags( (string) $raw ), 16, '…' ) : '';
					} elseif ( 'user' === $obj_type ) {
						// Reported MEMBER (front-end "Report" on member cards /
						// profile menus): show who was reported, linked to their
						// profile so moderators can review the account itself.
						$reported_user = get_userdata( $obj_id );
						if ( $reported_user ) {
							$snippet = $reported_user->display_name . ' (@' . $reported_user->user_login . ')';
							$link    = function_exists( 'bndc_member_url' ) ? bndc_member_url( $reported_user->user_login ) : '';
						}
					} elseif ( 'group' === $obj_type ) {
						// Reported GROUP (front-end "Report group" on the group
						// header menu): show the group's name, linked to it.
						$reported_group = $wpdb->get_row( $wpdb->prepare( "SELECT name, slug FROM {$wpdb->prefix}bndc_groups WHERE id = %d", $obj_id ) );
						if ( $reported_group ) {
							$snippet = (string) $reported_group->name;
							$link    = home_url( '/groups/' . $reported_group->slug . '/' );
						}
					}
				}
			?>
			<tr data-report-id="<?php echo esc_attr( $report->id ); ?>">
				<td class="bc-pl-20">
					<input type="checkbox" name="report[]" value="<?php echo esc_attr( $report->id ); ?>">
				</td>
				<?php if ( $bndc_has_severity ) : ?>
					<td class="bc-cell-nowrap">
						<?php if ( isset( $report->ai_score ) ) : ?>
							<?php
							$bndc_score = (float) $report->ai_score;
							// Banded, not just a bare number: a moderator
							// scanning the list needs to see where to look, not
							// to compare decimals.
							// Reuses the pill modifiers this admin CSS already
							// defines rather than inventing danger/muted, which
							// would have rendered as unstyled text.
							$bndc_tone = $bndc_score >= 0.8 ? 'error' : ( $bndc_score >= 0.5 ? 'warning' : 'neutral' );
							$bndc_cats = isset( $report->ai_categories ) ? (array) $report->ai_categories : [];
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
						<?php if ( $obj_id ) : ?>
							<span class="bc-text-faint bc-fw-normal">#<?php echo esc_html( (string) $obj_id ); ?></span>
						<?php endif; ?>
					</div>
					<?php if ( '' !== $snippet ) : ?>
						<div class="bc-text-hint bc-maxw-280">
							<?php if ( $link ) : ?>
								<a class="bc-text-2" href="<?php echo esc_url( $link ); ?>" target="_blank" rel="noopener">“<?php echo esc_html( $snippet ); ?>”</a>
							<?php else : ?>
								“<?php echo esc_html( $snippet ); ?>”
							<?php endif; ?>
						</div>
					<?php elseif ( $obj_id ) : ?>
						<div class="bc-text-faint bc-text-faint--sm bc-italic">
							<?php esc_html_e( '(content removed or unavailable)', 'bandhan-community' ); ?>
						</div>
					<?php endif; ?>
				</td>
				<td>
					<span class="bc-text-13">
						<?php echo esc_html( $report->reporter_name ?? __( 'Unknown', 'bandhan-community' ) ); ?>
					</span>
				</td>
				<td>
					<span class="bc-text-hint">
						<?php echo esc_html( $report->reason ?: '—' ); ?>
					</span>
				</td>
				<td>
					<span class="bc-mod-badge <?php echo esc_attr( $badge_class ); ?>">
						<?php echo esc_html( ucfirst( (string) $report->status ) ); ?>
					</span>
				</td>
				<td class="bc-text-faint bc-text-faint--sm bc-cell-nowrap">
					<?php echo esc_html( date_i18n( get_option( 'date_format' ), strtotime( (string) $report->created_at ) ) ); ?>
				</td>
				<td>
					<?php if ( $report->status === 'pending' ) : ?>
					<div class="bc-btn-group">
						<button class="bc-action-btn bc-action-btn--primary"
							data-bc-mod-action="resolve"
							data-report-id="<?php echo esc_attr( $report->id ); ?>">
							<?php esc_html_e( 'Resolve', 'bandhan-community' ); ?>
						</button>
						<button class="bc-action-btn bc-action-btn--ghost"
							data-bc-mod-action="dismiss"
							data-report-id="<?php echo esc_attr( $report->id ); ?>">
							<?php esc_html_e( 'Dismiss', 'bandhan-community' ); ?>
						</button>
						<?php // "Delete & resolve" only applies to content reports — a reported
						// member has no single piece of content to delete (moderators can
						// review the linked profile and act from Users instead). ?>
						<?php if ( $obj_id && in_array( $obj_type, [ 'activity', 'comment' ], true ) ) : ?>
						<button class="bc-action-btn bc-action-btn--danger"
							data-bc-mod-action="delete_content"
							data-report-id="<?php echo esc_attr( $report->id ); ?>"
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
	<?php if ( $total_pages > 1 ) : ?>
	<div class="bc-row-end bc-mt-16">
		<?php
		echo wp_kses_post( paginate_links( [
			'base'      => add_query_arg( 'paged', '%#%' ),
			'format'    => '',
			'prev_text' => '&laquo; ' . __( 'Prev', 'bandhan-community' ),
			'next_text' => __( 'Next', 'bandhan-community' ) . ' &raquo;',
			'total'     => $total_pages,
			'current'   => $paged,
			'type'      => 'plain',
		] ) );
		?>
	</div>
	<?php endif; ?>

</div>
