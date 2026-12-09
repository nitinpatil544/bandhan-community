<?php
/**
 * Template: Community footer (rendered by FooterModule on bndc_dashboard_after).
 *
 * Override: {theme}/bandhan-community/partials/footer.php
 *
 * @package Bandhan Community
 * @var array{
 *   copyright: string,
 *   links: array<int, array{label:string, url:string}>,
 *   social: array<int, array{platform:string, url:string, icon:string, label:string}>,
 *   contact: array<string, string>
 * } $bndc_footer Assembled by FooterModule::get_footer_data().
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<footer class="bc-footer" role="contentinfo">
	<div class="bc-footer__inner">

		<?php if ( ! empty( $bndc_footer['links'] ) || ! empty( $bndc_footer['contact'] ) || ! empty( $bndc_footer['social'] ) ) : ?>
			<div class="bc-footer__top">

				<?php if ( ! empty( $bndc_footer['links'] ) ) : ?>
					<nav class="bc-footer__links" aria-label="<?php esc_attr_e( 'Footer links', 'bandhan-community' ); ?>">
						<?php foreach ( $bndc_footer['links'] as $bndc_link ) : ?>
							<a class="bc-footer__link" href="<?php echo esc_url( $bndc_link['url'] ); ?>">
								<?php echo esc_html( $bndc_link['label'] ); ?>
							</a>
						<?php endforeach; ?>
					</nav>
				<?php endif; ?>

				<?php if ( ! empty( $bndc_footer['contact'] ) ) : ?>
					<div class="bc-footer__contact">
						<?php if ( ! empty( $bndc_footer['contact']['email'] ) ) : ?>
							<a class="bc-footer__contact-item" href="mailto:<?php echo esc_attr( $bndc_footer['contact']['email'] ); ?>">
								<?php bndc_icon( 'mail', '', 14 ); ?>
								<span><?php echo esc_html( $bndc_footer['contact']['email'] ); ?></span>
							</a>
						<?php endif; ?>
						<?php if ( ! empty( $bndc_footer['contact']['phone'] ) ) : ?>
							<a class="bc-footer__contact-item" href="tel:<?php echo esc_attr( preg_replace( '/[^0-9+]/', '', $bndc_footer['contact']['phone'] ) ); ?>">
								<?php bndc_icon( 'phone', '', 14 ); ?>
								<span><?php echo esc_html( $bndc_footer['contact']['phone'] ); ?></span>
							</a>
						<?php endif; ?>
						<?php if ( ! empty( $bndc_footer['contact']['address'] ) ) : ?>
							<span class="bc-footer__contact-item">
								<?php bndc_icon( 'map-pin', '', 14 ); ?>
								<span><?php echo esc_html( $bndc_footer['contact']['address'] ); ?></span>
							</span>
						<?php endif; ?>
					</div>
				<?php endif; ?>

				<?php if ( ! empty( $bndc_footer['social'] ) ) : ?>
					<div class="bc-footer__social">
						<?php foreach ( $bndc_footer['social'] as $bndc_social ) : ?>
							<a class="bc-footer__social-link"
								href="<?php echo esc_url( $bndc_social['url'] ); ?>"
								target="_blank" rel="noopener noreferrer"
								aria-label="<?php echo esc_attr( $bndc_social['label'] ); ?>"
								title="<?php echo esc_attr( $bndc_social['label'] ); ?>">
								<?php bndc_icon( $bndc_social['icon'], '', 16 ); ?>
							</a>
						<?php endforeach; ?>
					</div>
				<?php endif; ?>

			</div>
		<?php endif; ?>

		<?php if ( '' !== $bndc_footer['copyright'] ) : ?>
			<div class="bc-footer__copyright">
				<?php echo esc_html( $bndc_footer['copyright'] ); ?>
			</div>
		<?php endif; ?>

	</div>
</footer>
