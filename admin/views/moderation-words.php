<?php
/**
 * Restricted words — term list, allow-list, tester, and the moderation log.
 *
 * Rendered by ModerationModule::render_words_page(), which supplies $view.
 *
 * @package BuddyCommunity\Admin
 */

declare( strict_types=1 );

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** @var string $view */
$view = $view ?? 'terms';

$bc_terms_repo = new \BuddyCommunity\Modules\Moderation\TermRepository();
$bc_log_repo   = new \BuddyCommunity\Modules\Moderation\ModerationLogRepository();

$bc_tabs = [
	'terms' => __( 'Restricted words', 'buddycommunity' ),
	'allow' => __( 'Allowed words', 'buddycommunity' ),
	'log'   => __( 'Log', 'buddycommunity' ),
];

$bc_base    = admin_url( 'admin.php?page=bc-words' );
$bc_action  = admin_url( 'admin-post.php' );
$bc_is_allow = 'allow' === $view;
?>
<div class="wrap bc-admin-wrap">

	<div class="bc-page-header">
		<div class="bc-page-header__left">
			<div class="bc-page-header__icon"><span class="dashicons dashicons-shield"></span></div>
			<div>
				<h1 class="bc-page-header__title"><?php esc_html_e( 'Restricted words', 'buddycommunity' ); ?></h1>
				<p class="bc-page-header__subtitle">
					<?php esc_html_e( 'Words that block, warn or flag content when a member writes them.', 'buddycommunity' ); ?>
				</p>
			</div>
		</div>
	</div>

	<h2 class="nav-tab-wrapper">
		<?php foreach ( $bc_tabs as $bc_slug => $bc_label ) : ?>
			<a class="nav-tab <?php echo $view === $bc_slug ? 'nav-tab-active' : ''; ?>"
				href="<?php echo esc_url( add_query_arg( 'view', $bc_slug, $bc_base ) ); ?>">
				<?php echo esc_html( $bc_label ); ?>
			</a>
		<?php endforeach; ?>
	</h2>

	<?php if ( 'log' === $view ) : ?>

		<?php
		$bc_action_filter = sanitize_key( $_GET['action_filter'] ?? '' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$bc_page          = max( 1, (int) ( $_GET['paged'] ?? 1 ) );      // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$bc_log           = $bc_log_repo->page( $bc_action_filter, 30, $bc_page );
		$bc_counts        = $bc_log_repo->counts();
		?>

		<p style="margin:1em 0">
			<?php
			foreach ( [ '' => __( 'All', 'buddycommunity' ), 'blocked' => __( 'Blocked', 'buddycommunity' ), 'warned' => __( 'Warned', 'buddycommunity' ), 'flagged' => __( 'Flagged', 'buddycommunity' ) ] as $bc_key => $bc_label ) {
				printf(
					'<a href="%s" class="button %s">%s%s</a> ',
					esc_url( add_query_arg( [ 'view' => 'log', 'action_filter' => $bc_key ], $bc_base ) ),
					$bc_action_filter === $bc_key ? 'button-primary' : '',
					esc_html( $bc_label ),
					'' !== $bc_key ? ' (' . (int) ( $bc_counts[ $bc_key ] ?? 0 ) . ')' : ''
				);
			}
			?>
		</p>

		<table class="widefat striped">
			<thead>
				<tr>
					<th><?php esc_html_e( 'When', 'buddycommunity' ); ?></th>
					<th><?php esc_html_e( 'Member', 'buddycommunity' ); ?></th>
					<th><?php esc_html_e( 'Action', 'buddycommunity' ); ?></th>
					<th><?php esc_html_e( 'Rule', 'buddycommunity' ); ?></th>
					<th><?php esc_html_e( 'Where', 'buddycommunity' ); ?></th>
					<th><?php esc_html_e( 'Excerpt', 'buddycommunity' ); ?></th>
				</tr>
			</thead>
			<tbody>
			<?php if ( ! $bc_log['items'] ) : ?>
				<tr><td colspan="6"><?php esc_html_e( 'Nothing logged yet.', 'buddycommunity' ); ?></td></tr>
			<?php endif; ?>
			<?php foreach ( $bc_log['items'] as $bc_row ) :
				$bc_user  = $bc_row->user_id ? get_userdata( (int) $bc_row->user_id ) : null;
				$bc_tone  = [ 'blocked' => '#b32d2e', 'warned' => '#996800', 'flagged' => '#2271b1' ][ $bc_row->action ] ?? '#50575e';
				?>
				<tr>
					<td><?php echo esc_html( get_date_from_gmt( (string) $bc_row->created_at, 'Y-m-d H:i' ) ); ?></td>
					<td><?php echo esc_html( $bc_user ? $bc_user->display_name : __( 'Guest', 'buddycommunity' ) ); ?></td>
					<td><strong style="color:<?php echo esc_attr( $bc_tone ); ?>"><?php echo esc_html( ucfirst( (string) $bc_row->action ) ); ?></strong></td>
					<td>#<?php echo (int) $bc_row->term_id; ?></td>
					<td><code style="font-size:11px"><?php echo esc_html( (string) $bc_row->context ); ?></code></td>
					<?php
					// The excerpt is stored already redacted — the matched term
					// is replaced before it ever reaches this table, so a slur is
					// not reprinted into a screen moderators read all day.
					?>
					<td><?php echo esc_html( (string) $bc_row->excerpt ); ?></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>

		<?php if ( $bc_log['total'] > 30 ) : ?>
			<p style="margin-top:1em">
				<?php
				echo wp_kses_post( paginate_links( [
					'base'    => add_query_arg( [ 'view' => 'log', 'action_filter' => $bc_action_filter, 'paged' => '%#%' ], $bc_base ),
					'format'  => '',
					'current' => $bc_page,
					'total'   => (int) ceil( $bc_log['total'] / 30 ),
				] ) ?? '' );
				?>
			</p>
		<?php endif; ?>

	<?php else : ?>

		<div style="display:flex;gap:24px;align-items:flex-start;flex-wrap:wrap;margin-top:1em">

			<div style="flex:1 1 420px;min-width:320px">
				<table class="widefat striped">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Word or phrase', 'buddycommunity' ); ?></th>
							<?php if ( ! $bc_is_allow ) : ?>
								<th><?php esc_html_e( 'Severity', 'buddycommunity' ); ?></th>
								<th><?php esc_html_e( 'Match', 'buddycommunity' ); ?></th>
							<?php endif; ?>
							<th></th>
						</tr>
					</thead>
					<tbody>
					<?php
					$bc_rows = $bc_terms_repo->all( $bc_is_allow );
					if ( ! $bc_rows ) :
						?>
						<tr><td colspan="4">
							<?php
							echo esc_html(
								$bc_is_allow
									? __( 'No exceptions yet.', 'buddycommunity' )
									: __( 'No restricted words yet. Nothing is blocked until you add some.', 'buddycommunity' )
							);
							?>
						</td></tr>
					<?php endif; ?>
					<?php foreach ( $bc_rows as $bc_row ) : ?>
						<tr>
							<td><code><?php echo esc_html( (string) $bc_row->term ); ?></code></td>
							<?php if ( ! $bc_is_allow ) : ?>
								<td><?php echo esc_html( ucfirst( (string) $bc_row->severity ) ); ?></td>
								<td><?php echo esc_html( (string) $bc_row->match_type ); ?></td>
							<?php endif; ?>
							<td style="text-align:right">
								<form method="post" action="<?php echo esc_url( $bc_action ); ?>" style="display:inline">
									<?php wp_nonce_field( 'bc_mod_term' ); ?>
									<input type="hidden" name="action" value="bc_mod_remove_term">
									<input type="hidden" name="id" value="<?php echo (int) $bc_row->id; ?>">
									<input type="hidden" name="view" value="<?php echo esc_attr( $view ); ?>">
									<button class="button-link delete" type="submit"><?php esc_html_e( 'Remove', 'buddycommunity' ); ?></button>
								</form>
							</td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
			</div>

			<div style="flex:0 1 340px;min-width:300px">

				<div class="card" style="padding:12px 16px;margin-bottom:16px">
					<h3 style="margin-top:0"><?php esc_html_e( 'Add', 'buddycommunity' ); ?></h3>
					<form method="post" action="<?php echo esc_url( $bc_action ); ?>">
						<?php wp_nonce_field( 'bc_mod_term' ); ?>
						<input type="hidden" name="action" value="bc_mod_add_term">
						<input type="hidden" name="is_allow" value="<?php echo $bc_is_allow ? '1' : ''; ?>">

						<p><input type="text" name="term" class="regular-text" required
							placeholder="<?php esc_attr_e( 'word or phrase', 'buddycommunity' ); ?>"></p>

						<?php if ( ! $bc_is_allow ) : ?>
							<p>
								<label><?php esc_html_e( 'Severity', 'buddycommunity' ); ?><br>
									<select name="severity">
										<option value="block"><?php esc_html_e( 'Block — cannot be posted', 'buddycommunity' ); ?></option>
										<option value="warn"><?php esc_html_e( 'Warn — ask them to revise', 'buddycommunity' ); ?></option>
										<option value="flag"><?php esc_html_e( 'Flag — publish, send for review', 'buddycommunity' ); ?></option>
									</select>
								</label>
							</p>
							<p>
								<label><input type="checkbox" name="match_type" value="substring">
									<?php esc_html_e( 'Match inside longer words', 'buddycommunity' ); ?></label>
								<br><span class="description"><?php esc_html_e( 'Off by default. On, this will also match legitimate words that happen to contain it.', 'buddycommunity' ); ?></span>
							</p>
						<?php endif; ?>

						<p><button class="button button-primary" type="submit"><?php esc_html_e( 'Add', 'buddycommunity' ); ?></button></p>
					</form>
				</div>

				<div class="card" style="padding:12px 16px;margin-bottom:16px">
					<h3 style="margin-top:0"><?php esc_html_e( 'Import', 'buddycommunity' ); ?></h3>
					<form method="post" action="<?php echo esc_url( $bc_action ); ?>">
						<?php wp_nonce_field( 'bc_mod_term' ); ?>
						<input type="hidden" name="action" value="bc_mod_import_terms">
						<input type="hidden" name="is_allow" value="<?php echo $bc_is_allow ? '1' : ''; ?>">
						<p><textarea name="terms" rows="5" class="large-text code"
							placeholder="<?php esc_attr_e( "one per line", 'buddycommunity' ); ?>"></textarea></p>
						<?php if ( ! $bc_is_allow ) : ?>
							<p><select name="severity">
								<option value="block"><?php esc_html_e( 'All as: Block', 'buddycommunity' ); ?></option>
								<option value="warn"><?php esc_html_e( 'All as: Warn', 'buddycommunity' ); ?></option>
								<option value="flag"><?php esc_html_e( 'All as: Flag', 'buddycommunity' ); ?></option>
							</select></p>
						<?php endif; ?>
						<p><button class="button" type="submit"><?php esc_html_e( 'Import', 'buddycommunity' ); ?></button></p>
					</form>
				</div>

				<div class="card" style="padding:12px 16px">
					<h3 style="margin-top:0"><?php esc_html_e( 'Test some text', 'buddycommunity' ); ?></h3>
					<p class="description"><?php esc_html_e( 'See what would happen to a member writing this, without posting anything.', 'buddycommunity' ); ?></p>
					<p><textarea id="bc-mod-test" rows="3" class="large-text"></textarea></p>
					<p>
						<button class="button" id="bc-mod-test-go"><?php esc_html_e( 'Check', 'buddycommunity' ); ?></button>
						<span id="bc-mod-test-out" style="margin-left:8px" aria-live="polite"></span>
					</p>
				</div>

			</div>
		</div>

		<script>
		( function () {
			var go = document.getElementById( 'bc-mod-test-go' );
			if ( ! go ) { return; }
			go.addEventListener( 'click', async function ( e ) {
				e.preventDefault();
				var out = document.getElementById( 'bc-mod-test-out' );
				var body = new FormData();
				body.append( 'action', 'bc_mod_test' );
				body.append( 'nonce', <?php echo wp_json_encode( wp_create_nonce( 'bc_mod_test' ) ); ?> );
				body.append( 'text', document.getElementById( 'bc-mod-test' ).value );
				out.textContent = '…';
				try {
					var r = await fetch( <?php echo wp_json_encode( admin_url( 'admin-ajax.php' ) ); ?>, { method: 'POST', body: body, credentials: 'same-origin' } );
					var j = await r.json();
					out.textContent = j.data && j.data.message ? j.data.message : '';
					out.style.color = ( j.data && j.data.action === 'allowed' ) ? '#1a7f37' : '#b32d2e';
				} catch ( err ) {
					out.textContent = <?php echo wp_json_encode( __( 'Could not run the check.', 'buddycommunity' ) ); ?>;
				}
			} );
		}() );
		</script>

	<?php endif; ?>
</div>
