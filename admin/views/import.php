<?php
/**
 * Import screen — migrate a BuddyPress or BuddyBoss community.
 *
 * Vanilla JS only: Bandhan Community admin screens do not load Alpine, so any
 * x-data here would silently do nothing.
 *
 * @package BandhanCommunity\Admin
 */

declare( strict_types=1 );

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! current_user_can( 'manage_options' ) ) {
	wp_die( esc_html__( 'You do not have permission to view this page.', 'bandhan-community' ) );
}

$bndc_runner  = new \BandhanCommunity\Import\ImportRunner();
$bndc_dry     = $bndc_runner->dry_run();
$bndc_state   = $bndc_runner->state();
$bndc_source  = $bndc_dry['source'] ?: __( 'BuddyPress', 'bandhan-community' );
$bndc_started = $bndc_runner->map()->has_any();
?>
<div class="wrap bc-admin-wrap">
	<hr class="wp-header-end bc-header-end">

	<div class="bc-page-header">
		<div class="bc-page-header__left">
			<span class="bc-page-header__icon"><span class="dashicons dashicons-database-import"></span></span>
			<div>
				<h1 class="bc-page-header__title"><?php esc_html_e( 'Import', 'bandhan-community' ); ?></h1>
				<p class="bc-page-header__subtitle">
					<?php
					printf(
						/* translators: %s: BuddyPress or BuddyBoss */
						esc_html__( 'Bring your %s community across to Bandhan Community', 'bandhan-community' ),
						esc_html( $bndc_source )
					);
					?>
				</p>
			</div>
		</div>
	</div>

	<?php if ( ! $bndc_dry['available'] ) : ?>

		<div class="bc-card">
			<p class="bc-m-0"><?php esc_html_e( 'No BuddyPress or BuddyBoss tables were found on this site, so there is nothing to import.', 'bandhan-community' ); ?></p>
		</div>

	<?php else : ?>

		<div class="bc-admin-grid bc-admin-grid--2col">
			<div class="bc-stack">

				<div class="bc-card bc-card--flush">
					<div class="bc-card__header bc-card__header--flush">
						<h2 class="bc-card__title">
							<span class="dashicons dashicons-list-view bc-section-icon"></span>
							<?php esc_html_e( 'What will be imported', 'bandhan-community' ); ?>
						</h2>
						<span class="bc-pill bc-pill--neutral" id="bc-import-source"><?php echo esc_html( $bndc_source ); ?></span>
					</div>

					<table class="widefat bc-card--bare">
						<thead>
							<tr>
								<th class="bc-th-eyebrow"><?php esc_html_e( 'Content', 'bandhan-community' ); ?></th>
								<th class="bc-th-eyebrow bc-th-center"><?php esc_html_e( 'Found', 'bandhan-community' ); ?></th>
								<th class="bc-th-eyebrow bc-th-center"><?php esc_html_e( 'Imported', 'bandhan-community' ); ?></th>
								<th class="bc-th-eyebrow"><?php esc_html_e( 'Status', 'bandhan-community' ); ?></th>
							</tr>
						</thead>
						<tbody id="bc-import-rows">
							<?php foreach ( $bndc_dry['steps'] as $bndc_step ) : ?>
							<tr data-step="<?php echo esc_attr( $bndc_step['id'] ); ?>">
								<td class="bc-cell-roomy"><strong><?php echo esc_html( $bndc_step['label'] ); ?></strong></td>
								<td class="bc-cell-roomy bc-th-center" data-cell="total"><?php echo esc_html( number_format_i18n( $bndc_step['total'] ) ); ?></td>
								<td class="bc-cell-roomy bc-th-center" data-cell="imported"><?php echo esc_html( number_format_i18n( $bndc_step['imported'] ) ); ?></td>
								<td class="bc-cell-roomy" data-cell="status">
									<?php
									switch ( $bndc_step['status'] ) {
										case 'blocked':
											?>
											<span class="bc-pill bc-pill--warning"><?php esc_html_e( 'Skipped', 'bandhan-community' ); ?></span>
											<p class="bc-text-faint--sm bc-mt-4"><?php echo esc_html( $bndc_step['reason'] ); ?></p>
											<?php
											break;

										case 'empty':
											?>
											<span class="bc-pill bc-pill--neutral"><?php esc_html_e( 'Nothing to import', 'bandhan-community' ); ?></span>
											<?php
											break;

										case 'running':
											?>
											<span class="bc-pill bc-pill--primary"><?php esc_html_e( 'Importing…', 'bandhan-community' ); ?></span>
											<?php
											break;

										case 'done':
											?>
											<span class="bc-pill bc-pill--success"><?php esc_html_e( 'Done', 'bandhan-community' ); ?></span>
											<?php
											// A step can finish having deliberately left rows behind —
											// content whose author no longer exists, most often. Saying so
											// is the difference between a number that does not add up and
											// a number that is explained.
											if ( $bndc_step['skipped'] > 0 ) :
												?>
												<p class="bc-text-faint--sm bc-mt-4">
													<?php
													printf(
														/* translators: %s: number of rows skipped */
														esc_html( _n( '%s row skipped — its author or recipient no longer exists.', '%s rows skipped — their authors or recipients no longer exist.', (int) $bndc_step['skipped'], 'bandhan-community' ) ),
														esc_html( number_format_i18n( $bndc_step['skipped'] ) )
													);
													?>
												</p>
												<?php
											endif;
											break;

										case 'partial':
											?>
											<span class="bc-pill bc-pill--warning"><?php esc_html_e( 'Partly done', 'bandhan-community' ); ?></span>
											<?php
											break;

										default:
											?>
											<span class="bc-pill bc-pill--neutral"><?php esc_html_e( 'Not started', 'bandhan-community' ); ?></span>
											<?php
									}
									?>
								</td>
							</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>

				<div class="bc-card" id="bc-import-progress-card" hidden>
					<div class="bc-card__header">
						<h2 class="bc-card__title">
							<span class="dashicons dashicons-update bc-section-icon"></span>
							<?php esc_html_e( 'Progress', 'bandhan-community' ); ?>
						</h2>
						<span class="bc-pill bc-pill--primary" id="bc-import-current">—</span>
					</div>
					<div class="bc-progress"><div class="bc-progress__bar" id="bc-import-bar"></div></div>
					<p class="bc-text-faint--sm bc-mt-8" id="bc-import-log"></p>
				</div>

			</div>

			<div class="bc-stack">
				<div class="bc-card">
					<div class="bc-card__header">
						<h2 class="bc-card__title"><?php esc_html_e( 'Run the import', 'bandhan-community' ); ?></h2>
					</div>

					<p class="bc-card-desc">
						<?php esc_html_e( 'Your BuddyPress data is only read, never changed or deleted. Members are matched by their WordPress account, so nobody needs to sign up again.', 'bandhan-community' ); ?>
					</p>
					<p class="bc-card-desc">
						<?php esc_html_e( 'Anything already imported is skipped, so it is safe to run this more than once — including after a timeout.', 'bandhan-community' ); ?>
					</p>

					<p class="bc-mb-12">
						<button type="button" class="button button-primary bc-btn--md" id="bc-import-start">
							<?php echo $bndc_started
								? esc_html__( 'Continue import', 'bandhan-community' )
								: esc_html__( 'Start import', 'bandhan-community' ); ?>
						</button>
						<button type="button" class="button bc-btn--md" id="bc-import-stop" hidden>
							<?php esc_html_e( 'Stop', 'bandhan-community' ); ?>
						</button>
					</p>

					<p class="bc-inline-warning">
						<?php esc_html_e( 'Back up your database first. An import writes a lot of rows, and while it can be undone, a backup is the only thing that protects you from the unexpected.', 'bandhan-community' ); ?>
					</p>
				</div>

				<?php if ( $bndc_started ) : ?>
				<div class="bc-card">
					<div class="bc-card__header">
						<h2 class="bc-card__title bc-text-error"><?php esc_html_e( 'Undo', 'bandhan-community' ); ?></h2>
					</div>
					<p class="bc-card-desc">
						<?php esc_html_e( 'Removes everything this importer created, and nothing else. Content written in Bandhan Community since the import is left alone.', 'bandhan-community' ); ?>
					</p>
					<button type="button" class="button bc-btn--md bc-btn--danger-ghost" id="bc-import-rollback">
						<?php esc_html_e( 'Undo import', 'bandhan-community' ); ?>
					</button>
				</div>
				<?php endif; ?>
			</div>
		</div>

	<?php endif; ?>
</div>

<?php bndc_inline_start(); ?>
( function () {
	var root  = '<?php echo esc_js( rest_url( BNDC_REST_NS ) ); ?>';
	var nonce = '<?php echo esc_js( wp_create_nonce( 'wp_rest' ) ); ?>';

	var startBtn = document.getElementById( 'bc-import-start' );
	var stopBtn  = document.getElementById( 'bc-import-stop' );
	var rollBtn  = document.getElementById( 'bc-import-rollback' );
	var card     = document.getElementById( 'bc-import-progress-card' );
	var bar      = document.getElementById( 'bc-import-bar' );
	var log      = document.getElementById( 'bc-import-log' );
	var current  = document.getElementById( 'bc-import-current' );

	if ( ! startBtn ) { return; }

	var running = false;

	function post( path ) {
		return fetch( root + path, {
			method: 'POST',
			headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': nonce }
		} ).then( function ( r ) { return r.json(); } );
	}

	function paint( data ) {
		if ( ! data || ! data.steps ) { return; }

		var total = 0, done = 0, label = '';

		data.steps.forEach( function ( step ) {
			total += step.total;

			// Progress counts source rows *read*, not rows written. Counting
			// writes leaves the bar permanently short of 100% on any community
			// with a deleted member, because those rows are skipped on purpose
			// and no amount of running will ever import them.
			done += Math.min( step.processed || 0, step.total );

			var row = document.querySelector( '[data-step="' + step.id + '"]' );
			if ( ! row ) { return; }

			row.querySelector( '[data-cell="imported"]' ).textContent = step.imported.toLocaleString();

			if ( step.current ) { label = step.label; }

			var status = row.querySelector( '[data-cell="status"]' );
			if ( ! status || ! step.ready ) { return; }

			var pill = function ( kind, text ) {
				status.innerHTML = '<span class="bc-pill bc-pill--' + kind + '">' + text + '</span>';
			};

			if ( step.current ) {
				pill( 'primary', '<?php echo esc_js( __( 'Importing…', 'bandhan-community' ) ); ?>' );
			} else if ( step.total === 0 ) {
				pill( 'neutral', '<?php echo esc_js( __( 'Nothing to import', 'bandhan-community' ) ); ?>' );
			} else if ( ( step.processed || 0 ) >= step.total ) {
				pill( 'success', '<?php echo esc_js( __( 'Done', 'bandhan-community' ) ); ?>' );
			} else if ( ( step.processed || 0 ) > 0 ) {
				pill( 'warning', '<?php echo esc_js( __( 'Partly done', 'bandhan-community' ) ); ?>' );
			}
		} );

		current.textContent = label || '<?php echo esc_js( __( 'Finishing…', 'bandhan-community' ) ); ?>';
		bar.style.width = ( total ? Math.round( ( done / total ) * 100 ) : 100 ) + '%';
		log.textContent = done.toLocaleString() + ' / ' + total.toLocaleString();
	}

	function step() {
		if ( ! running ) { return; }

		post( '/import/batch' ).then( function ( json ) {
			if ( ! json || ! json.success ) {
				running = false;
				log.textContent = ( json && json.message ) || '<?php echo esc_js( __( 'The import stopped unexpectedly.', 'bandhan-community' ) ); ?>';
				finish();
				return;
			}

			paint( json.data );

			if ( json.data.running ) {
				// Yield between batches so the request never runs long enough
				// to hit a server time limit, and the admin stays responsive.
				setTimeout( step, 150 );
			} else {
				running = false;
				current.textContent = '<?php echo esc_js( __( 'Complete', 'bandhan-community' ) ); ?>';
				bar.style.width = '100%';
				finish();
			}
		} ).catch( function () {
			running = false;
			log.textContent = '<?php echo esc_js( __( 'Lost connection. Reload and continue — nothing already imported will be repeated.', 'bandhan-community' ) ); ?>';
			finish();
		} );
	}

	function finish() {
		startBtn.disabled = false;
		startBtn.textContent = '<?php echo esc_js( __( 'Continue import', 'bandhan-community' ) ); ?>';
		stopBtn.hidden = true;
	}

	startBtn.addEventListener( 'click', function () {
		if ( running ) { return; }
		running = true;
		startBtn.disabled = true;
		stopBtn.hidden = false;
		card.hidden = false;
		log.textContent = '<?php echo esc_js( __( 'Starting…', 'bandhan-community' ) ); ?>';

		post( '/import/start' ).then( function ( json ) {
			if ( json && json.success ) { paint( json.data ); step(); }
			else { running = false; finish(); }
		} );
	} );

	stopBtn.addEventListener( 'click', function () {
		running = false;
		post( '/import/stop' ).then( finish );
	} );

	if ( rollBtn ) {
		rollBtn.addEventListener( 'click', function () {
			if ( ! window.confirm( '<?php echo esc_js( __( 'Remove everything this importer created? Content added in Bandhan Community since the import will be kept.', 'bandhan-community' ) ); ?>' ) ) { return; }

			rollBtn.disabled = true;
			card.hidden = false;
			current.textContent = '<?php echo esc_js( __( 'Undoing', 'bandhan-community' ) ); ?>';

			( function sweep() {
				post( '/import/rollback' ).then( function ( json ) {
					if ( ! json || ! json.success ) { rollBtn.disabled = false; return; }

					log.textContent = json.data.remaining.toLocaleString() + ' <?php echo esc_js( __( 'rows left to remove', 'bandhan-community' ) ); ?>';

					if ( json.data.remaining > 0 && json.data.deleted > 0 ) {
						setTimeout( sweep, 150 );
					} else {
						window.location.reload();
					}
				} );
			} )();
		} );
	}
} )();
<?php bndc_inline_end( 'script' ); ?>