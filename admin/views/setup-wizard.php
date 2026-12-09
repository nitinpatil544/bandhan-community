<?php
/**
 * Setup wizard view.
 *
 * Server-rendered, one form per step. No JavaScript: the wizard is the very
 * first thing an admin sees, and it should work even if an asset fails to load
 * or another plugin breaks the admin's JS.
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

/** @var \BandhanCommunity\Setup\SetupWizard $this */
$bc_wizard  = $this;
$bc_steps   = $bc_wizard->steps();
$bc_current = $bc_wizard->current_step();
$bc_ids     = array_keys( $bc_steps );
$bc_index   = (int) array_search( $bc_current, $bc_ids, true );
?>
<div class="wrap bc-admin-wrap bc-setup">
	<hr class="wp-header-end bc-header-end">

	<div class="bc-setup__head">
		<div>
			<h1 class="bc-setup__title"><?php esc_html_e( 'Set up Bandhan Community', 'bandhan-community' ); ?></h1>
			<p class="bc-setup__subtitle">
				<?php
				printf(
					/* translators: 1: current step number, 2: total steps, 3: step name */
					esc_html__( 'Step %1$d of %2$d — %3$s', 'bandhan-community' ),
					(int) ( $bc_index + 1 ),
					count( $bc_ids ),
					esc_html( $bc_steps[ $bc_current ] )
				);
				?>
			</p>
		</div>
		<a class="bc-setup__skip" href="<?php echo esc_url( admin_url( 'admin.php?page=bandhan-community' ) ); ?>">
			<?php esc_html_e( 'Skip for now', 'bandhan-community' ); ?>
		</a>
	</div>

	<ol class="bc-setup__steps">
		<?php foreach ( $bc_ids as $bc_i => $bc_id ) : ?>
		<li class="bc-setup__step<?php echo $bc_i === $bc_index ? ' is-current' : ''; ?><?php echo $bc_i < $bc_index ? ' is-done' : ''; ?>">
			<span class="bc-setup__step-dot" aria-hidden="true">
				<?php echo $bc_i < $bc_index ? '&#10003;' : (int) ( $bc_i + 1 ); ?>
			</span>
			<span class="bc-setup__step-label"><?php echo esc_html( $bc_steps[ $bc_id ] ); ?></span>
		</li>
		<?php endforeach; ?>
	</ol>

	<div class="bc-card bc-setup__panel">
	<?php if ( 'welcome' === $bc_current ) : ?>

		<h2 class="bc-panel-title bc-mb-12"><?php esc_html_e( 'Your community is ready', 'bandhan-community' ); ?></h2>
		<p class="bc-card-desc">
			<?php esc_html_e( 'The pages your community needs have already been created, and sensible defaults are in place. This short setup lets you turn off anything you do not want before your members ever see it.', 'bandhan-community' ); ?>
		</p>
		<p class="bc-card-desc">
			<?php esc_html_e( 'Everything here can be changed later in Settings, so nothing you choose now is permanent.', 'bandhan-community' ); ?>
		</p>

		<?php if ( $bc_wizard->has_importable_data() ) : ?>
		<p class="bc-inline-warning">
			<?php esc_html_e( 'An existing BuddyPress or BuddyBoss community was detected on this site. There is a step at the end for bringing it across.', 'bandhan-community' ); ?>
		</p>
		<?php endif; ?>

		<form method="post" class="bc-setup__actions">
			<?php wp_nonce_field( 'bc_setup_welcome' ); ?>
			<input type="hidden" name="bc_setup_step" value="welcome">
			<button type="submit" class="button button-primary bc-btn--md"><?php esc_html_e( 'Get started', 'bandhan-community' ); ?></button>
		</form>

	<?php elseif ( 'modules' === $bc_current ) : ?>

		<h2 class="bc-panel-title bc-mb-12"><?php esc_html_e( 'Choose your features', 'bandhan-community' ); ?></h2>
		<p class="bc-card-desc">
			<?php esc_html_e( 'Everything is on by default. Switching a feature off stops it loading at all, so it costs nothing — you can turn it back on whenever you like.', 'bandhan-community' ); ?>
		</p>

		<form method="post">
			<?php wp_nonce_field( 'bc_setup_modules' ); ?>
			<input type="hidden" name="bc_setup_step" value="modules">

			<?php
			$bc_modules = function_exists( 'bc_toggleable_modules' ) ? bc_toggleable_modules() : [];
			$bc_free    = array_filter( $bc_modules, static fn( array $m ): bool => empty( $m['pro'] ) );
			$bc_pro     = array_filter( $bc_modules, static fn( array $m ): bool => ! empty( $m['pro'] ) );

			$bc_render_group = static function ( array $group ): void {
				foreach ( $group as $bc_id => $bc_mod ) :
					$bc_on     = bc_is_module_enabled( (string) $bc_id );
					// Pro modules can't be switched without Pro (same as Settings → Modules).
					$bc_locked = ! empty( $bc_mod['pro'] ) && ! bc_is_pro();
					?>
					<label class="bc-setup__feature<?php echo $bc_locked ? ' is-locked' : ''; ?>"<?php echo $bc_locked ? ' title="' . esc_attr__( 'Requires Pro', 'bandhan-community' ) . '"' : ''; ?>>
						<?php if ( $bc_locked ) : ?>
							<input type="checkbox" disabled <?php checked( $bc_on ); ?> aria-describedby="bc-setup-pro-note">
						<?php else : ?>
							<input type="checkbox" name="bc_modules[]" value="<?php echo esc_attr( $bc_id ); ?>" <?php checked( $bc_on ); ?>>
						<?php endif; ?>
						<span class="bc-setup__feature-icon" aria-hidden="true"><?php echo esc_html( $bc_mod['icon'] ?? '•' ); ?></span>
						<span class="bc-setup__feature-body">
							<strong><?php echo esc_html( $bc_mod['label'] ); ?><?php if ( $bc_locked ) : ?> <span class="bc-module-card__pro">PRO</span><?php endif; ?></strong>
							<span class="bc-text-faint--sm"><?php echo esc_html( $bc_mod['desc'] ); ?></span>
						</span>
					</label>
					<?php
				endforeach;
			};
			?>

			<p class="bc-eyebrow"><?php esc_html_e( 'Included', 'bandhan-community' ); ?></p>
			<div class="bc-setup__features"><?php $bc_render_group( $bc_free ); ?></div>

			<?php if ( $bc_pro ) : ?>
			<p class="bc-eyebrow"><?php esc_html_e( 'Pro features', 'bandhan-community' ); ?></p>
			<?php if ( ! bc_is_pro() ) : ?>
			<p class="bc-text-faint--sm" id="bc-setup-pro-note"><?php esc_html_e( 'These features need Bandhan Community Pro. They can be switched on once Pro is installed and active.', 'bandhan-community' ); ?></p>
			<?php endif; ?>
			<div class="bc-setup__features"><?php $bc_render_group( $bc_pro ); ?></div>
			<?php endif; ?>

			<div class="bc-setup__actions">
				<a class="button bc-btn--md" href="<?php echo esc_url( $bc_wizard->step_url( 'welcome' ) ); ?>"><?php esc_html_e( 'Back', 'bandhan-community' ); ?></a>
				<button type="submit" class="button button-primary bc-btn--md"><?php esc_html_e( 'Continue', 'bandhan-community' ); ?></button>
			</div>
		</form>

	<?php elseif ( 'pages' === $bc_current ) : ?>

		<h2 class="bc-panel-title bc-mb-12"><?php esc_html_e( 'Community pages', 'bandhan-community' ); ?></h2>
		<p class="bc-card-desc">
			<?php esc_html_e( 'These were created when the plugin was activated. Point them somewhere else if you already have pages you would rather use.', 'bandhan-community' ); ?>
		</p>

		<form method="post">
			<?php wp_nonce_field( 'bc_setup_pages' ); ?>
			<input type="hidden" name="bc_setup_step" value="pages">

			<table class="form-table" role="presentation"><tbody>
			<?php foreach ( \BandhanCommunity\Setup\SetupWizard::page_slots() as $bc_option => $bc_label ) :
				$bc_page_id = (int) get_option( $bc_option, 0 );
				?>
				<tr>
					<th scope="row"><label for="<?php echo esc_attr( $bc_option ); ?>"><?php echo esc_html( $bc_label ); ?></label></th>
					<td>
						<?php
						wp_dropdown_pages( [
							'name'              => esc_attr( $bc_option ),
							'id'                => esc_attr( $bc_option ),
							'selected'          => absint( $bc_page_id ),
							'show_option_none'  => esc_html__( '— Not used —', 'bandhan-community' ),
							'option_none_value' => 0,
						] );
						?>
						<?php if ( $bc_page_id && get_post_status( $bc_page_id ) ) : ?>
							<a class="bc-link-sm bc-ml-8" href="<?php echo esc_url( (string) get_permalink( $bc_page_id ) ); ?>" target="_blank" rel="noopener">
								<?php esc_html_e( 'View', 'bandhan-community' ); ?>
							</a>
						<?php endif; ?>
					</td>
				</tr>
			<?php endforeach; ?>
			</tbody></table>

			<div class="bc-setup__actions">
				<a class="button bc-btn--md" href="<?php echo esc_url( $bc_wizard->step_url( 'modules' ) ); ?>"><?php esc_html_e( 'Back', 'bandhan-community' ); ?></a>
				<button type="submit" class="button button-primary bc-btn--md"><?php esc_html_e( 'Continue', 'bandhan-community' ); ?></button>
			</div>
		</form>

	<?php elseif ( 'privacy' === $bc_current ) : ?>

		<h2 class="bc-panel-title bc-mb-12"><?php esc_html_e( 'Who can join and see things', 'bandhan-community' ); ?></h2>
		<p class="bc-card-desc">
			<?php esc_html_e( 'These are the choices that are awkward to change once people have joined, so they are worth a moment now.', 'bandhan-community' ); ?>
		</p>

		<form method="post">
			<?php wp_nonce_field( 'bc_setup_privacy' ); ?>
			<input type="hidden" name="bc_setup_step" value="privacy">

			<label class="bc-setup__choice">
				<input type="checkbox" name="bc_allow_registration" value="1" class="bc-setup__choice-box" <?php checked( (bool) get_option( 'bc_allow_registration', true ) ); ?>>
				<span class="bc-setup__choice-title"><?php esc_html_e( 'Let people sign up', 'bandhan-community' ); ?></span>
				<span class="bc-setup__choice-hint"><?php esc_html_e( 'Turn this off for an invite-only or staff-only community.', 'bandhan-community' ); ?></span>
			</label>

			<label class="bc-setup__choice">
				<input type="checkbox" name="bc_auth_require_approval" value="1" class="bc-setup__choice-box" <?php checked( (bool) get_option( 'bc_auth_require_approval', true ) ); ?>>
				<span class="bc-setup__choice-title"><?php esc_html_e( 'Review new members before they can post', 'bandhan-community' ); ?></span>
				<span class="bc-setup__choice-hint"><?php esc_html_e( 'The single most effective spam defence for a new community. It does mean somebody has to check the queue.', 'bandhan-community' ); ?></span>
			</label>

			<label class="bc-setup__choice">
				<input type="checkbox" name="bc_auth_login_wall" value="1" class="bc-setup__choice-box" <?php checked( (bool) get_option( 'bc_auth_login_wall', true ) ); ?>>
				<span class="bc-setup__choice-title"><?php esc_html_e( 'Require sign-in to view the community', 'bandhan-community' ); ?></span>
				<span class="bc-setup__choice-hint"><?php esc_html_e( 'Leaving this off makes posts publicly readable, which is better for discovery and worse for privacy.', 'bandhan-community' ); ?></span>
			</label>

			<p class="bc-eyebrow"><?php esc_html_e( 'Default audience for a new post', 'bandhan-community' ); ?></p>
			<?php $bc_privacy = (string) get_option( 'bc_default_privacy', 'public' ); ?>
			<select name="bc_default_privacy" class="bc-maxw-280 bc-w-full">
				<option value="public" <?php selected( $bc_privacy, 'public' ); ?>><?php esc_html_e( 'Everyone', 'bandhan-community' ); ?></option>
				<option value="friends" <?php selected( $bc_privacy, 'friends' ); ?>><?php esc_html_e( 'Friends only', 'bandhan-community' ); ?></option>
				<option value="private" <?php selected( $bc_privacy, 'private' ); ?>><?php esc_html_e( 'Only me', 'bandhan-community' ); ?></option>
			</select>
			<p class="bc-text-faint--sm bc-mt-8"><?php esc_html_e( 'Members can change this per post.', 'bandhan-community' ); ?></p>

			<div class="bc-setup__actions">
				<a class="button bc-btn--md" href="<?php echo esc_url( $bc_wizard->step_url( 'pages' ) ); ?>"><?php esc_html_e( 'Back', 'bandhan-community' ); ?></a>
				<button type="submit" class="button button-primary bc-btn--md"><?php esc_html_e( 'Continue', 'bandhan-community' ); ?></button>
			</div>
		</form>

	<?php elseif ( 'import' === $bc_current ) : ?>

		<?php
		$bc_probe   = new \BandhanCommunity\Import\SchemaProbe();
		$bc_runner  = new \BandhanCommunity\Import\ImportRunner();
		$bc_dry     = $bc_runner->dry_run();
		$bc_label   = $bc_probe->source_label();
		?>

		<h2 class="bc-panel-title bc-mb-12">
			<?php
			printf(
				/* translators: %s: BuddyPress or BuddyBoss */
				esc_html__( 'Bring your %s community across', 'bandhan-community' ),
				esc_html( $bc_label )
			);
			?>
		</h2>
		<p class="bc-card-desc">
			<?php esc_html_e( 'Your existing data is only read, never changed. Members keep their accounts, so nobody needs to sign up again.', 'bandhan-community' ); ?>
		</p>

		<ul class="bc-setup__summary">
			<?php foreach ( $bc_dry['steps'] as $bc_step ) : ?>
				<?php if ( ! $bc_step['ready'] || $bc_step['total'] < 1 ) { continue; } ?>
				<li>
					<strong><?php echo esc_html( number_format_i18n( $bc_step['total'] ) ); ?></strong>
					<?php echo esc_html( strtolower( $bc_step['label'] ) ); ?>
				</li>
			<?php endforeach; ?>
		</ul>

		<p class="bc-inline-warning">
			<?php esc_html_e( 'Importing can take a while on a large community and is best done with a database backup in hand. You can start it now or come back to it from the Import screen at any time.', 'bandhan-community' ); ?>
		</p>

		<form method="post" class="bc-setup__actions">
			<?php wp_nonce_field( 'bc_setup_import' ); ?>
			<input type="hidden" name="bc_setup_step" value="import">
			<a class="button bc-btn--md" href="<?php echo esc_url( $bc_wizard->step_url( 'privacy' ) ); ?>"><?php esc_html_e( 'Back', 'bandhan-community' ); ?></a>
			<a class="button button-primary bc-btn--md" href="<?php echo esc_url( admin_url( 'admin.php?page=bc-import' ) ); ?>"><?php esc_html_e( 'Go to import', 'bandhan-community' ); ?></a>
			<button type="submit" class="button bc-btn--md"><?php esc_html_e( 'Skip for now', 'bandhan-community' ); ?></button>
		</form>

	<?php else : ?>

		<?php $bc_feed_id = (int) get_option( 'bc_page_feed', 0 ); ?>

		<h2 class="bc-panel-title bc-mb-12"><?php esc_html_e( 'You are all set', 'bandhan-community' ); ?></h2>
		<p class="bc-card-desc">
			<?php esc_html_e( 'Your community is live. A good next step is to post something yourself — an empty feed is the hardest thing for a first visitor to engage with.', 'bandhan-community' ); ?>
		</p>

		<div class="bc-setup__actions">
			<?php if ( $bc_feed_id && get_post_status( $bc_feed_id ) ) : ?>
			<a class="button button-primary bc-btn--md" href="<?php echo esc_url( (string) get_permalink( $bc_feed_id ) ); ?>">
				<?php esc_html_e( 'Visit your community', 'bandhan-community' ); ?>
			</a>
			<?php endif; ?>
			<a class="button bc-btn--md" href="<?php echo esc_url( admin_url( 'admin.php?page=bc-settings' ) ); ?>">
				<?php esc_html_e( 'All settings', 'bandhan-community' ); ?>
			</a>
		</div>

	<?php endif; ?>
	</div>
</div>
