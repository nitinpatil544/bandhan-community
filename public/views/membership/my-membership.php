<?php
/**
 * Template: My Membership (Pro)
 *
 * Renders the [bc_membership] shortcode / dashboard "Membership" section —
 * current plan, status, expiry, a short activity log, and a self-service
 * cancel button (reverts to the default/free plan via /membership/cancel).
 *
 * Override this template by copying it to:
 *   {your-theme}/buddycommunity/membership/my-membership.php
 *
 * @package BuddyCommunity
 * @var object|null $member      Row from bc_membership_members joined with plan (plan_name, plan_color, plan_icon, status, expires_at, renews_at) or null.
 * @var object|null $default     The default/free plan row.
 * @var object[]    $log         Recent bc_membership_log rows for this user.
 * @var bool        $is_free     True if the member has no paid plan.
 * @var string      $rest_url
 * @var string      $nonce
 * @var string      $upgrade_url
 */

if ( ! defined( 'ABSPATH' ) ) exit;

if ( ! function_exists( 'bc_membership_event_label' ) ) {
	function bc_membership_event_label( string $event_type ): string {
		$labels = [
			'assigned'  => __( 'Plan assigned', 'buddycommunity-pro' ),
			'cancelled' => __( 'Plan cancelled', 'buddycommunity-pro' ),
			'expired'   => __( 'Plan expired', 'buddycommunity-pro' ),
		];
		return $labels[ $event_type ] ?? ucfirst( str_replace( '_', ' ', $event_type ) );
	}
}

$plan_name = $member->plan_name ?? ( $default->name ?? __( 'Free', 'buddycommunity-pro' ) );
$status    = $member->status ?? 'active';
$status_badge = [
	'active'    => 'bc-badge--success',
	'trialing'  => 'bc-badge--success',
	'expired'   => 'bc-badge--error',
	'cancelled' => 'bc-badge--neutral',
][ $status ] ?? 'bc-badge--neutral';
?>
<div class="bc-my-membership"
	id="bc-my-membership"
	data-rest-url="<?php echo esc_url( $rest_url ); ?>"
	data-nonce="<?php echo esc_attr( $nonce ); ?>">

	<div class="bc-my-membership__card">
		<div class="bc-my-membership__row">
			<span><?php esc_html_e( 'Current plan', 'buddycommunity-pro' ); ?></span>
			<strong>
				<?php if ( ! empty( $member->plan_icon ) ) : ?><span aria-hidden="true"><?php echo esc_html( $member->plan_icon ); ?></span><?php endif; ?>
				<?php echo esc_html( $plan_name ); ?>
			</strong>
		</div>
		<div class="bc-my-membership__row">
			<span><?php esc_html_e( 'Status', 'buddycommunity-pro' ); ?></span>
			<span class="bc-badge <?php echo esc_attr( $status_badge ); ?>"><?php echo esc_html( ucfirst( $status ) ); ?></span>
		</div>
		<?php if ( ! empty( $member->expires_at ) ) : ?>
		<div class="bc-my-membership__row">
			<span><?php esc_html_e( 'Expires', 'buddycommunity-pro' ); ?></span>
			<span><?php echo esc_html( mysql2date( get_option( 'date_format', 'M j, Y' ), $member->expires_at ) ); ?></span>
		</div>
		<?php endif; ?>
		<?php if ( ! empty( $member->renews_at ) ) : ?>
		<div class="bc-my-membership__row">
			<span><?php esc_html_e( 'Renews', 'buddycommunity-pro' ); ?></span>
			<span><?php echo esc_html( mysql2date( get_option( 'date_format', 'M j, Y' ), $member->renews_at ) ); ?></span>
		</div>
		<?php endif; ?>

		<div style="display:flex;gap:8px;margin-top:14px">
			<?php if ( $upgrade_url ) : ?>
				<a class="bc-btn bc-btn--primary bc-btn--sm" href="<?php echo esc_url( $upgrade_url ); ?>">
					<?php echo $is_free ? esc_html__( 'View plans', 'buddycommunity-pro' ) : esc_html__( 'Change plan', 'buddycommunity-pro' ); ?>
				</a>
			<?php endif; ?>
			<?php if ( ! $is_free && 'active' === $status ) : ?>
				<button type="button" id="bc-my-membership-cancel" class="bc-btn bc-btn--ghost bc-btn--sm">
					<?php esc_html_e( 'Cancel plan', 'buddycommunity-pro' ); ?>
				</button>
			<?php endif; ?>
		</div>
	</div>

	<?php if ( $log ) : ?>
	<div>
		<p style="font-weight:600;font-size:13px;margin:0 0 10px"><?php esc_html_e( 'Recent activity', 'buddycommunity-pro' ); ?></p>
		<ul class="bc-my-membership__log">
			<?php foreach ( $log as $entry ) : ?>
				<li>
					<strong><?php echo esc_html( bc_membership_event_label( $entry->event_type ) ); ?></strong>
					— <?php echo esc_html( mysql2date( get_option( 'date_format', 'M j, Y' ) . ' ' . get_option( 'time_format', 'g:i a' ), $entry->created_at ) ); ?>
					<?php if ( ! empty( $entry->note ) ) : ?><br><span><?php echo esc_html( $entry->note ); ?></span><?php endif; ?>
				</li>
			<?php endforeach; ?>
		</ul>
	</div>
	<?php endif; ?>
</div>
<script>
(function () {
	var btn = document.getElementById('bc-my-membership-cancel');
	if (!btn) return;
	var root = document.getElementById('bc-my-membership');

	btn.addEventListener('click', function () {
		if (!window.confirm('<?php echo esc_js( __( 'Cancel your current plan and revert to the free plan?', 'buddycommunity-pro' ) ); ?>')) {
			return;
		}
		btn.disabled = true;

		fetch(root.dataset.restUrl + '/membership/cancel', {
			method: 'POST',
			headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': root.dataset.nonce }
		})
			.then(function (res) { return res.json(); })
			.then(function () { window.location.reload(); })
			.catch(function () { btn.disabled = false; });
	});
})();
</script>
