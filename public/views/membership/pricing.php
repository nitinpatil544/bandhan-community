<?php
/**
 * Template: Membership plans / pricing (Pro)
 *
 * Renders the [bc_membership_plans] shortcode — a comparison grid of every
 * active site-wide plan. Free plans upgrade instantly via REST; paid plans
 * with a linked WooCommerce product go to checkout; paid plans with no
 * linked product show a "contact an administrator" note instead of a dead
 * button, matching rest_upgrade()'s own fallback message.
 *
 * Override this template by copying it to:
 *   {your-theme}/buddycommunity/membership/pricing.php
 *
 * @package BuddyCommunity
 * @var object[] $plans
 * @var object|null $current_plan
 * @var bool   $is_logged_in
 * @var string $rest_url
 * @var string $nonce
 * @var string $login_url
 * @var array<int,string> $buy_urls plan_id => WooCommerce product permalink.
 */

if ( ! defined( 'ABSPATH' ) ) exit;

// Older/direct callers of this template may not pass the checkout-URL map.
$buy_urls = isset( $buy_urls ) && is_array( $buy_urls ) ? $buy_urls : [];

/**
 * Human-readable billing interval label — same source list as the admin
 * Plans form's <select> in views/admin-page.php, kept in sync manually
 * since it's a small, rarely-changed set of options.
 */
if ( ! function_exists( 'bc_membership_billing_label' ) ) {
	function bc_membership_billing_label( string $interval ): string {
		$labels = [
			'one_time' => __( 'one-time', 'buddycommunity-pro' ),
			'monthly'  => __( 'month', 'buddycommunity-pro' ),
			'yearly'   => __( 'year', 'buddycommunity-pro' ),
		];
		return $labels[ $interval ] ?? $interval;
	}
}

if ( ! $plans ) : ?>
	<p class="bc-empty-state"><?php esc_html_e( 'No membership plans are available right now.', 'buddycommunity-pro' ); ?></p>
	<?php return;
endif;

// Same registry the admin Plans form reads to build its capability fields —
// used here just for the human-readable labels.
$bc_capability_registry = (array) apply_filters( 'bc_membership_capabilities', [] );
?>
<div id="bc-membership-plans"
	class="bc-membership-plans"
	data-rest-url="<?php echo esc_url( $rest_url ); ?>"
	data-nonce="<?php echo esc_attr( $nonce ); ?>"
	data-is-logged-in="<?php echo esc_attr( $is_logged_in ? '1' : '0' ); ?>"
	data-login-url="<?php echo esc_url( $login_url ); ?>">

	<?php foreach ( $plans as $plan ) :
		$is_current = $current_plan && (int) $current_plan->id === (int) $plan->id;
		$capabilities = json_decode( (string) $plan->capabilities, true ) ?: [];
		// Checkout URL: the links-table map (source of truth) first, then the
		// plan's own woo_product_id (kept in sync by WooCommerceModule).
		$buy_url = $buy_urls[ (int) $plan->id ]
			?? ( ! empty( $plan->woo_product_id ) ? (string) get_permalink( (int) $plan->woo_product_id ) : '' );
	?>
	<div class="bc-plan-card <?php echo $is_current ? 'bc-plan-card--current' : ''; ?>">
		<?php if ( $is_current ) : ?>
			<span class="bc-plan-card__badge"><?php esc_html_e( 'Current plan', 'buddycommunity-pro' ); ?></span>
		<?php endif; ?>

		<span class="bc-plan-card__name">
			<?php if ( ! empty( $plan->icon ) ) : ?><span aria-hidden="true"><?php echo esc_html( $plan->icon ); ?></span><?php endif; ?>
			<?php echo esc_html( $plan->name ); ?>
		</span>

		<span class="bc-plan-card__price">
			<?php if ( (float) $plan->price > 0 ) : ?>
				<?php echo esc_html( number_format_i18n( (float) $plan->price, 2 ) ); ?>
				<small>/ <?php echo esc_html( bc_membership_billing_label( $plan->billing_interval ) ); ?></small>
			<?php else : ?>
				<?php esc_html_e( 'Free', 'buddycommunity-pro' ); ?>
			<?php endif; ?>
		</span>

		<?php if ( ! empty( $plan->description ) ) : ?>
			<p class="bc-plan-card__desc"><?php echo esc_html( $plan->description ); ?></p>
		<?php endif; ?>

		<?php if ( $capabilities ) : ?>
			<ul style="list-style:none;margin:0;padding:0;display:flex;flex-direction:column;gap:6px;font-size:.8rem;color:var(--bc-text,#111)">
				<?php foreach ( $capabilities as $cap_key => $cap_value ) :
					if ( is_bool( $cap_value ) && ! $cap_value ) { continue; } // Flag explicitly off — nothing to advertise.
					$cap_meta  = $bc_capability_registry[ $cap_key ] ?? [];
					$cap_label = $cap_meta['label'] ?? $cap_key;
					if ( is_bool( $cap_value ) ) {
						$cap_text = $cap_label;
					} elseif ( null === $cap_value ) {
						// int_or_unlimited with no cap set — worth advertising as a perk.
						/* translators: %s = capability label, e.g. "Max groups a member can create" */
						$cap_text = sprintf( __( 'Unlimited %s', 'buddycommunity-pro' ), lcfirst( $cap_label ) );
					} else {
						$cap_text = sprintf( '%s: %s', $cap_label, $cap_value );
					}
				?>
					<li>✓ <?php echo esc_html( $cap_text ); ?></li>
				<?php endforeach; ?>
			</ul>
		<?php endif; ?>

		<?php if ( $is_current ) : ?>
			<button type="button" class="bc-btn bc-btn--ghost" disabled><?php esc_html_e( 'Your current plan', 'buddycommunity-pro' ); ?></button>
		<?php elseif ( (float) $plan->price <= 0 ) : ?>
			<button type="button" class="bc-btn bc-btn--primary" data-bc-upgrade="<?php echo esc_attr( (string) $plan->id ); ?>">
				<?php esc_html_e( 'Switch to this plan', 'buddycommunity-pro' ); ?>
			</button>
		<?php elseif ( $buy_url ) : ?>
			<a class="bc-btn bc-btn--primary" href="<?php echo esc_url( $buy_url ); ?>"><?php esc_html_e( 'Upgrade', 'buddycommunity-pro' ); ?></a>
		<?php else : ?>
			<p style="font-size:.78rem;color:var(--bc-text-muted,#6b7280);margin:0"><?php esc_html_e( 'Contact an administrator to upgrade to this plan.', 'buddycommunity-pro' ); ?></p>
		<?php endif; ?>
	</div>
	<?php endforeach; ?>
</div>
<script>
(function () {
	var root = document.getElementById('bc-membership-plans');
	if (!root) return;
	root.addEventListener('click', function (e) {
		var btn = e.target.closest('[data-bc-upgrade]');
		if (!btn) return;

		if (root.dataset.isLoggedIn !== '1') {
			window.location.href = root.dataset.loginUrl;
			return;
		}

		var planId = parseInt(btn.getAttribute('data-bc-upgrade'), 10);
		btn.disabled = true;
		var original = btn.textContent;
		btn.textContent = '<?php echo esc_js( __( 'Switching…', 'buddycommunity-pro' ) ); ?>';

		fetch(root.dataset.restUrl + '/membership/upgrade', {
			method: 'POST',
			headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': root.dataset.nonce },
			body: JSON.stringify({ plan_id: planId })
		})
			.then(function (res) { return res.json().then(function (json) { return { ok: res.ok, json: json }; }); })
			.then(function (result) {
				if (!result.ok) {
					btn.disabled = false;
					btn.textContent = original;
					alert((result.json && result.json.message) || '<?php echo esc_js( __( 'Something went wrong. Please try again.', 'buddycommunity-pro' ) ); ?>');
					return;
				}
				window.location.reload();
			})
			.catch(function () {
				btn.disabled = false;
				btn.textContent = original;
			});
	});
})();
</script>
