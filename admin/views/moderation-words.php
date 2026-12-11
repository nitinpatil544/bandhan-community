<?php
/**
 * Restricted words — term list, allow-list, tester, log and settings.
 *
 * Uses the plugin's own admin vocabulary (bc-filter-tabs, bc-card,
 * bc-admin-table, bc-pill, bc-action-btn, bc-settings-section) rather than
 * WordPress defaults. The first version of this screen used widefat,
 * nav-tab-wrapper and .card, which work but look like a different plugin
 * bolted on next to the rest of the admin.
 *
 * Rendered by ModerationModule::render_words_page(), which supplies $bndc_view.
 *
 * @package BandhanCommunity\Admin
 */

declare( strict_types=1 );

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** @var string $bndc_view */
$bndc_view = $bndc_view ?? 'terms';

$bndc_terms_repo = new \BandhanCommunity\Modules\Moderation\TermRepository();
$bndc_log_repo   = new \BandhanCommunity\Modules\Moderation\ModerationLogRepository();
$bndc_word_filter = new \BandhanCommunity\Modules\Moderation\WordFilter( $bndc_terms_repo );

$bndc_base     = admin_url( 'admin.php?page=bndc-words' );
$bndc_action   = admin_url( 'admin-post.php' );
$bndc_is_allow = 'allow' === $bndc_view;

$bndc_all_terms = $bndc_terms_repo->all( false );
$bndc_all_allow = $bndc_terms_repo->all( true );
$bndc_counts    = $bndc_log_repo->counts();

$bndc_tabs = [
	'terms'    => [ 'label' => __( 'Restricted words', 'bandhan-community' ), 'count' => count( $bndc_all_terms ) ],
	'allow'    => [ 'label' => __( 'Allowed words', 'bandhan-community' ),    'count' => count( $bndc_all_allow ) ],
	'log'      => [ 'label' => __( 'Log', 'bandhan-community' ),              'count' => array_sum( $bndc_counts ) ],
	'settings' => [ 'label' => __( 'Settings', 'bandhan-community' ),         'count' => 0 ],
];

/** Severity → the pill the rest of the admin already uses for that weight. */
$bndc_sev_pill = [
	'block' => 'bc-pill--error',
	'warn'  => 'bc-pill--warning',
	'flag'  => 'bc-pill--primary',
];
$bndc_sev_label = [
	'block' => __( 'Block', 'bandhan-community' ),
	'warn'  => __( 'Warn', 'bandhan-community' ),
	'flag'  => __( 'Flag', 'bandhan-community' ),
];
?>
<div class="wrap bc-admin-wrap">

	<div class="bc-page-header">
		<div class="bc-page-header__left">
			<div class="bc-page-header__icon"><span class="dashicons dashicons-shield"></span></div>
			<div>
				<h1 class="bc-page-header__title">
					<?php esc_html_e( 'Restricted words', 'bandhan-community' ); ?>
					<?php if ( $bndc_all_terms ) : ?>
						<span class="bc-pill bc-pill--count bc-ml-8 bc-valign-mid"><?php echo esc_html( (string) count( $bndc_all_terms ) ); ?></span>
					<?php endif; ?>
				</h1>
				<p class="bc-page-header__subtitle">
					<?php esc_html_e( 'Words that block, warn or flag content when a member writes them.', 'bandhan-community' ); ?>
				</p>
			</div>
		</div>
	</div>

	<div class="bc-filter-tabs bc-filter-tabs--spaced">
		<?php foreach ( $bndc_tabs as $bndc_slug => $bndc_tab ) : ?>
			<a href="<?php echo esc_url( add_query_arg( 'view', $bndc_slug, $bndc_base ) ); ?>"
				class="bc-filter-tab <?php echo $bndc_view === $bndc_slug ? 'bc-filter-tab--active' : ''; ?>">
				<?php echo esc_html( $bndc_tab['label'] ); ?>
				<?php if ( $bndc_tab['count'] > 0 ) : ?>
					<span class="bc-pill bc-pill--neutral bc-pill--tight"><?php echo esc_html( (string) $bndc_tab['count'] ); ?></span>
				<?php endif; ?>
			</a>
		<?php endforeach; ?>
	</div>

	<?php if ( 'settings' === $bndc_view ) : ?>

		<form method="post" action="<?php echo esc_url( admin_url( 'options.php' ) ); ?>" class="bc-maxw-720">
			<?php settings_fields( 'bndc_settings_words' ); ?>

			<div class="bc-settings-section">
				<h2 class="bc-settings-section__title"><?php esc_html_e( 'Behaviour', 'bandhan-community' ); ?></h2>

				<div class="bc-field-row">
					<div class="bc-field-row__label"><?php esc_html_e( 'Filtering', 'bandhan-community' ); ?></div>
					<div class="bc-field-row__control">
						<label class="bc-check-label">
							<input type="checkbox" name="bndc_moderation_enabled" value="1"
								<?php checked( (bool) get_option( 'bndc_moderation_enabled', true ) ); ?>>
							<?php esc_html_e( 'Check content against the restricted-word list', 'bandhan-community' ); ?>
						</label>
						<p class="bc-field__hint">
							<?php esc_html_e( 'On by default. With an empty word list nothing is affected either way.', 'bandhan-community' ); ?>
						</p>
					</div>
				</div>

				<div class="bc-field-row">
					<div class="bc-field-row__label"><?php esc_html_e( 'Default severity', 'bandhan-community' ); ?></div>
					<div class="bc-field-row__control">
						<?php $bndc_default = (string) get_option( 'bndc_moderation_default_severity', 'block' ); ?>
						<select name="bndc_moderation_default_severity">
							<?php foreach ( $bndc_sev_label as $bndc_key => $bndc_name ) : ?>
								<option value="<?php echo esc_attr( $bndc_key ); ?>" <?php selected( $bndc_default, $bndc_key ); ?>>
									<?php echo esc_html( $bndc_name ); ?>
								</option>
							<?php endforeach; ?>
						</select>
						<p class="bc-field__hint"><?php esc_html_e( 'Pre-selected when you add a word. Existing words keep their own setting.', 'bandhan-community' ); ?></p>
					</div>
				</div>

				<div class="bc-field-row">
					<div class="bc-field-row__label"><?php esc_html_e( 'Exempt roles', 'bandhan-community' ); ?></div>
					<div class="bc-field-row__control">
						<div class="bc-check-stack">
							<?php
							$bndc_exempt = (array) get_option( 'bndc_moderation_exempt_roles', [] );

							foreach ( wp_roles()->get_names() as $bndc_role => $bndc_role_label ) {
								printf(
									'<label class="bc-check-label"><input type="checkbox" name="bndc_moderation_exempt_roles[]" value="%s" %s> %s</label>',
									esc_attr( $bndc_role ),
									checked( in_array( $bndc_role, $bndc_exempt, true ), true, false ),
									esc_html( $bndc_role_label )
								);
							}
							?>
						</div>
						<p class="bc-field__hint">
							<?php esc_html_e( 'Nobody is exempt by default. Exempting administrators sounds harmless, but on a small community it can leave most of the content unchecked.', 'bandhan-community' ); ?>
						</p>
						<p class="bc-field__hint">
							<?php esc_html_e( 'Reporting abuse and searching are never filtered, whatever you choose — a member has to be able to quote what they are reporting.', 'bandhan-community' ); ?>
						</p>
					</div>
				</div>

				<div class="bc-field-row">
					<div class="bc-field-row__label"><?php esc_html_e( 'Notify on flag', 'bandhan-community' ); ?></div>
					<div class="bc-field-row__control">
						<label class="bc-check-label">
							<input type="checkbox" name="bndc_moderation_notify" value="1"
								<?php checked( (bool) get_option( 'bndc_moderation_notify', false ) ); ?>>
							<?php esc_html_e( 'Email administrators when content is flagged', 'bandhan-community' ); ?>
						</label>
						<p class="bc-field__hint">
							<?php esc_html_e( 'Off by default. On a busy community one email per flag becomes a mailbox nobody reads, which is worse than no notification because it looks like coverage.', 'bandhan-community' ); ?>
						</p>
					</div>
				</div>

				<div class="bc-field-row">
					<div class="bc-field-row__label"><?php esc_html_e( 'Keep log entries', 'bandhan-community' ); ?></div>
					<div class="bc-field-row__control">
						<input type="number" min="0" name="bndc_moderation_log_days" class="bc-w-80"
							value="<?php echo esc_attr( (string) get_option( 'bndc_moderation_log_days', 180 ) ); ?>">
						<span class="bc-text-faint"><?php esc_html_e( 'days', 'bandhan-community' ); ?></span>
						<p class="bc-field__hint"><?php esc_html_e( '0 keeps everything.', 'bandhan-community' ); ?></p>
					</div>
				</div>
			</div>

			<button type="submit" class="bc-action-btn bc-action-btn--primary bc-btn--md">
				<?php esc_html_e( 'Save settings', 'bandhan-community' ); ?>
			</button>
		</form>

	<?php elseif ( 'log' === $bndc_view ) : ?>

		<?php
		$bndc_filter = sanitize_key( wp_unslash( $_GET['action_filter'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$bndc_paged  = max( 1, absint( wp_unslash( $_GET['paged'] ?? 1 ) ) );      // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$bndc_log    = $bndc_log_repo->page( $bndc_filter, 30, $bndc_paged );

		$bndc_actions = [
			''        => [ 'label' => __( 'All', 'bandhan-community' ),     'pill' => 'bc-pill--neutral' ],
			'blocked' => [ 'label' => __( 'Blocked', 'bandhan-community' ), 'pill' => 'bc-pill--error' ],
			'warned'  => [ 'label' => __( 'Warned', 'bandhan-community' ),  'pill' => 'bc-pill--warning' ],
			'flagged' => [ 'label' => __( 'Flagged', 'bandhan-community' ), 'pill' => 'bc-pill--primary' ],
		];
		?>

		<div class="bc-filter-tabs bc-mb-16">
			<?php foreach ( $bndc_actions as $bndc_key => $bndc_meta ) : ?>
				<a href="<?php echo esc_url( add_query_arg( [ 'view' => 'log', 'action_filter' => $bndc_key ], $bndc_base ) ); ?>"
					class="bc-filter-tab <?php echo $bndc_filter === $bndc_key ? 'bc-filter-tab--active' : ''; ?>">
					<?php echo esc_html( $bndc_meta['label'] ); ?>
					<?php if ( '' !== $bndc_key && ! empty( $bndc_counts[ $bndc_key ] ) ) : ?>
						<span class="bc-pill <?php echo esc_attr( $bndc_meta['pill'] ); ?> bc-pill--tight">
							<?php echo esc_html( (string) $bndc_counts[ $bndc_key ] ); ?>
						</span>
					<?php endif; ?>
				</a>
			<?php endforeach; ?>
		</div>

		<?php if ( ! $bndc_log['items'] ) : ?>
			<div class="bc-card">
				<div class="bc-empty-state">
					<span class="bc-empty-state__icon dashicons dashicons-yes-alt" aria-hidden="true"></span>
					<h3><?php esc_html_e( 'Nothing logged yet', 'bandhan-community' ); ?></h3>
					<p><?php esc_html_e( 'Blocked, warned and flagged content will appear here.', 'bandhan-community' ); ?></p>
				</div>
			</div>
		<?php else : ?>
			<div class="bc-card bc-card--flush">
				<div class="bc-words-scroll">
				<table class="bc-admin-table">
					<thead>
						<tr>
							<th><?php esc_html_e( 'When', 'bandhan-community' ); ?></th>
							<th><?php esc_html_e( 'Member', 'bandhan-community' ); ?></th>
							<th><?php esc_html_e( 'Action', 'bandhan-community' ); ?></th>
							<th><?php esc_html_e( 'Rule', 'bandhan-community' ); ?></th>
							<th><?php esc_html_e( 'Where', 'bandhan-community' ); ?></th>
							<th><?php esc_html_e( 'Excerpt', 'bandhan-community' ); ?></th>
						</tr>
					</thead>
					<tbody>
					<?php
					foreach ( $bndc_log['items'] as $bndc_row ) :
						$bndc_user = $bndc_row->user_id ? get_userdata( (int) $bndc_row->user_id ) : null;
						$bndc_pill = [
							'blocked' => 'bc-pill--error',
							'warned'  => 'bc-pill--warning',
							'flagged' => 'bc-pill--primary',
						][ $bndc_row->action ] ?? 'bc-pill--neutral';
						?>
						<tr>
							<td class="bc-cell-nowrap bc-cell-dim">
								<?php echo esc_html( get_date_from_gmt( (string) $bndc_row->created_at, 'Y-m-d H:i' ) ); ?>
							</td>
							<td class="bc-cell-strong">
								<?php echo esc_html( $bndc_user ? $bndc_user->display_name : __( 'Guest', 'bandhan-community' ) ); ?>
							</td>
							<td>
								<span class="bc-pill <?php echo esc_attr( $bndc_pill ); ?>">
									<?php echo esc_html( ucfirst( (string) $bndc_row->action ) ); ?>
								</span>
							</td>
							<td class="bc-cell-dim">#<?php echo (int) $bndc_row->term_id; ?></td>
							<td><code class="bc-mono bc-text-11"><?php echo esc_html( (string) $bndc_row->context ); ?></code></td>
							<?php
							// Redacted again on the way out. Entries are already
							// redacted when written, but that cannot heal rows
							// stored before the redaction understood evasions —
							// and this table was printing "you are a r e t a r d"
							// in full because the literal spelling never appeared
							// in the text. Masking at render costs one pass over
							// thirty short strings and makes the screen safe
							// whatever is in the column.
							?>
							<td class="bc-cell-truncate"><?php echo esc_html( $bndc_word_filter->redact_all( (string) $bndc_row->excerpt ) ); ?></td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
				</div>
			</div>

			<?php if ( $bndc_log['total'] > 30 ) : ?>
				<div class="bc-mt-16">
					<?php
					echo wp_kses_post( (string) paginate_links( [
						'base'    => add_query_arg( [ 'view' => 'log', 'action_filter' => $bndc_filter, 'paged' => '%#%' ], $bndc_base ),
						'format'  => '',
						'current' => $bndc_paged,
						'total'   => (int) ceil( $bndc_log['total'] / 30 ),
					] ) );
					?>
				</div>
			<?php endif; ?>
		<?php endif; ?>

	<?php else : ?>

		<div class="bc-admin-grid bc-admin-grid--2col bc-words-grid">

			<div>
				<?php $bndc_rows = $bndc_is_allow ? $bndc_all_allow : $bndc_all_terms; ?>

				<?php if ( ! $bndc_rows ) : ?>
					<div class="bc-card">
						<div class="bc-empty-state">
							<span class="bc-empty-state__icon dashicons dashicons-<?php echo $bndc_is_allow ? 'yes' : 'shield-alt'; ?>" aria-hidden="true"></span>
							<?php if ( $bndc_is_allow ) : ?>
								<h3><?php esc_html_e( 'No exceptions yet', 'bandhan-community' ); ?></h3>
								<p><?php esc_html_e( 'Add ordinary words that should never be matched, such as “class” or “analysis”.', 'bandhan-community' ); ?></p>
							<?php else : ?>
								<h3><?php esc_html_e( 'Nothing is being blocked yet', 'bandhan-community' ); ?></h3>
								<p>
									<?php esc_html_e( 'No words ship with the plugin — what a community treats as unacceptable is its own decision. Add your own, or start from a common English list and edit it.', 'bandhan-community' ); ?>
								</p>
								<form method="post" action="<?php echo esc_url( $bndc_action ); ?>" class="bc-mt-16">
									<?php wp_nonce_field( 'bndc_mod_term' ); ?>
									<input type="hidden" name="action" value="bndc_mod_seed_starter">
									<button type="submit" class="bc-action-btn bc-action-btn--primary bc-btn--md">
										<?php esc_html_e( 'Load a starter list', 'bandhan-community' ); ?>
									</button>
									<p class="bc-field__hint bc-mt-8">
										<?php esc_html_e( 'Slurs blocked, general swearing flagged for review. Edit or remove anything afterwards.', 'bandhan-community' ); ?>
									</p>
								</form>
							<?php endif; ?>
						</div>
					</div>
				<?php else : ?>
					<div class="bc-card bc-card--flush">
						<div class="bc-words-scroll">
						<table class="bc-admin-table">
							<thead>
								<tr>
									<th><?php esc_html_e( 'Word or phrase', 'bandhan-community' ); ?></th>
									<?php if ( ! $bndc_is_allow ) : ?>
										<th><?php esc_html_e( 'Severity', 'bandhan-community' ); ?></th>
										<th><?php esc_html_e( 'Match', 'bandhan-community' ); ?></th>
									<?php endif; ?>
									<th class="bc-th-actions"></th>
								</tr>
							</thead>
							<tbody>
							<?php foreach ( $bndc_rows as $bndc_row ) : ?>
								<tr>
									<td><code class="bc-mono"><?php echo esc_html( (string) $bndc_row->term ); ?></code></td>
									<?php if ( ! $bndc_is_allow ) : ?>
										<td>
											<span class="bc-pill <?php echo esc_attr( $bndc_sev_pill[ $bndc_row->severity ] ?? 'bc-pill--neutral' ); ?>">
												<?php echo esc_html( $bndc_sev_label[ $bndc_row->severity ] ?? (string) $bndc_row->severity ); ?>
											</span>
										</td>
										<td class="bc-cell-dim">
											<?php
											echo esc_html(
												'substring' === $bndc_row->match_type
													? __( 'inside words', 'bandhan-community' )
													: __( 'whole word', 'bandhan-community' )
											);
											?>
										</td>
									<?php endif; ?>
									<td class="bc-cell-actions">
										<form method="post" action="<?php echo esc_url( $bndc_action ); ?>" class="bndc-inline">
											<?php wp_nonce_field( 'bndc_mod_term' ); ?>
											<input type="hidden" name="action" value="bndc_mod_remove_term">
											<input type="hidden" name="id" value="<?php echo (int) $bndc_row->id; ?>">
											<input type="hidden" name="view" value="<?php echo esc_attr( $bndc_view ); ?>">
											<button type="submit" class="bc-action-btn bc-btn--danger-ghost bc-btn--xs">
												<?php esc_html_e( 'Remove', 'bandhan-community' ); ?>
											</button>
										</form>
									</td>
								</tr>
							<?php endforeach; ?>
							</tbody>
						</table>
						</div>
					</div>
				<?php endif; ?>
			</div>

			<div class="bc-stack">

				<div class="bc-card bc-card--flush">
					<div class="bc-card__header bc-card__header--flush"><h2 class="bc-card__title"><?php esc_html_e( 'Add a word', 'bandhan-community' ); ?></h2></div>
					<div class="bc-card-body">
						<form method="post" action="<?php echo esc_url( $bndc_action ); ?>">
							<?php wp_nonce_field( 'bndc_mod_term' ); ?>
							<input type="hidden" name="action" value="bndc_mod_add_term">
							<input type="hidden" name="is_allow" value="<?php echo $bndc_is_allow ? '1' : ''; ?>">

							<div class="bc-field bc-field--full">
								<input type="text" name="term" class="bc-w-full" required
									placeholder="<?php esc_attr_e( 'word or phrase', 'bandhan-community' ); ?>">
							</div>

							<?php if ( ! $bndc_is_allow ) : ?>
								<?php $bndc_default_sev = (string) get_option( 'bndc_moderation_default_severity', 'block' ); ?>
								<div class="bc-field bc-mt-12">
									<label class="bc-field__label"><?php esc_html_e( 'Severity', 'bandhan-community' ); ?></label>
									<select name="severity" class="bc-w-full">
										<option value="block" <?php selected( $bndc_default_sev, 'block' ); ?>><?php esc_html_e( 'Block — cannot be posted', 'bandhan-community' ); ?></option>
										<option value="warn"  <?php selected( $bndc_default_sev, 'warn' ); ?>><?php esc_html_e( 'Warn — ask them to revise', 'bandhan-community' ); ?></option>
										<option value="flag"  <?php selected( $bndc_default_sev, 'flag' ); ?>><?php esc_html_e( 'Flag — publish, send for review', 'bandhan-community' ); ?></option>
									</select>
								</div>

								<div class="bc-field bc-mt-12">
									<label class="bc-check-label">
										<input type="checkbox" name="match_type" value="substring">
										<?php esc_html_e( 'Match inside longer words', 'bandhan-community' ); ?>
									</label>
									<p class="bc-field__hint">
										<?php esc_html_e( 'Off by default. On, this also matches legitimate words that happen to contain it.', 'bandhan-community' ); ?>
									</p>
								</div>
							<?php endif; ?>

							<div class="bc-mt-16">
								<button type="submit" class="bc-action-btn bc-action-btn--primary bc-btn--md">
									<?php esc_html_e( 'Add', 'bandhan-community' ); ?>
								</button>
							</div>
						</form>
					</div>
				</div>

				<div class="bc-card bc-card--flush">
					<div class="bc-card__header bc-card__header--flush"><h2 class="bc-card__title"><?php esc_html_e( 'Import', 'bandhan-community' ); ?></h2></div>
					<div class="bc-card-body">
						<form method="post" action="<?php echo esc_url( $bndc_action ); ?>">
							<?php wp_nonce_field( 'bndc_mod_term' ); ?>
							<input type="hidden" name="action" value="bndc_mod_import_terms">
							<input type="hidden" name="is_allow" value="<?php echo $bndc_is_allow ? '1' : ''; ?>">

							<div class="bc-field bc-field--full">
								<textarea name="terms" rows="5" class="bc-w-full bc-mono bc-resize-y"
									placeholder="<?php esc_attr_e( 'one per line', 'bandhan-community' ); ?>"></textarea>
							</div>

							<?php if ( ! $bndc_is_allow ) : ?>
								<div class="bc-field bc-mt-12">
									<select name="severity" class="bc-w-full">
										<option value="block"><?php esc_html_e( 'Add all as: Block', 'bandhan-community' ); ?></option>
										<option value="warn"><?php esc_html_e( 'Add all as: Warn', 'bandhan-community' ); ?></option>
										<option value="flag"><?php esc_html_e( 'Add all as: Flag', 'bandhan-community' ); ?></option>
									</select>
								</div>
							<?php endif; ?>

							<div class="bc-mt-16">
								<button type="submit" class="bc-action-btn bc-action-btn--ghost bc-btn--md">
									<?php esc_html_e( 'Import', 'bandhan-community' ); ?>
								</button>
							</div>
						</form>
					</div>
				</div>

				<div class="bc-card bc-card--flush">
					<div class="bc-card__header bc-card__header--flush"><h2 class="bc-card__title"><?php esc_html_e( 'Test some text', 'bandhan-community' ); ?></h2></div>
					<div class="bc-card-body">
						<p class="bc-card-desc bc-mb-12">
							<?php esc_html_e( 'See what would happen to a member writing this, without posting anything.', 'bandhan-community' ); ?>
						</p>
						<div class="bc-field bc-field--full">
							<textarea id="bc-mod-test" rows="3" class="bc-w-full bc-resize-y"></textarea>
						</div>
						<div class="bc-mt-12 bc-row-8 bc-row--center">
							<button class="bc-action-btn bc-action-btn--ghost bc-btn--md" id="bc-mod-test-go">
								<?php esc_html_e( 'Check', 'bandhan-community' ); ?>
							</button>
							<span id="bc-mod-test-out" class="bc-text-13" aria-live="polite"></span>
						</div>
					</div>
				</div>

			</div>
		</div>

		<?php bndc_inline_start(); ?>
		( function () {
			var go = document.getElementById( 'bc-mod-test-go' );
			if ( ! go ) { return; }
			go.addEventListener( 'click', async function ( e ) {
				e.preventDefault();
				var out = document.getElementById( 'bc-mod-test-out' );
				var body = new FormData();
				body.append( 'action', 'bndc_mod_test' );
				body.append( 'nonce', <?php echo wp_json_encode( wp_create_nonce( 'bndc_mod_test' ) ); ?> );
				body.append( 'text', document.getElementById( 'bc-mod-test' ).value );
				out.textContent = '…';
				out.className = 'bc-text-13 bc-text-faint';
				try {
					var r = await fetch( <?php echo wp_json_encode( admin_url( 'admin-ajax.php' ) ); ?>, { method: 'POST', body: body, credentials: 'same-origin' } );
					var j = await r.json();
					var action = ( j.data && j.data.action ) || '';
					out.textContent = ( j.data && j.data.message ) ? j.data.message : '';
					out.className = 'bc-text-13 ' + (
						action === 'allowed' ? 'bc-text-success'
						: action === 'flag'  ? 'bc-text-primary'
						: action === 'warn'  ? 'bc-text-warning'
						: 'bc-text-error'
					);
				} catch ( err ) {
					out.textContent = <?php echo wp_json_encode( __( 'Could not run the check.', 'bandhan-community' ) ); ?>;
					out.className = 'bc-text-13 bc-text-error';
				}
			} );
		}() );
		<?php bndc_inline_end( 'script' ); ?>
	<?php endif; ?>
</div>
