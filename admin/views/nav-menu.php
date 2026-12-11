<?php
/**
 * Admin view: Settings → Menus.
 *
 * Lets an admin reorder and hide the community's built-in links and add their
 * own, separately for the header bar and the left sidebar. See NavMenu for how
 * the stored lists are reconciled with the sections that actually exist.
 *
 * Order is the order of the rows in the DOM: nav-menu.js moves rows and
 * renumbers the field names on submit, so the server only has to read the
 * rows back in the order they arrive.
 *
 * @package Bandhan Community
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use BandhanCommunity\Core\Dashboard;
use BandhanCommunity\Core\NavMenu;

if ( ! current_user_can( 'manage_options' ) ) {
	wp_die( esc_html__( 'Access denied.', 'bandhan-community' ) );
}

$bndc_sections   = Dashboard::sections();
$bndc_vis_labels = NavMenu::visibility_labels();
$bndc_icons      = NavMenu::icons();

// Validation problems from the last save, shown once.
$bndc_nav_errors = get_transient( 'bndc_nav_menu_errors_' . get_current_user_id() );
if ( $bndc_nav_errors ) {
	delete_transient( 'bndc_nav_menu_errors_' . get_current_user_id() );
}

wp_enqueue_script(
	'bndc-nav-menu',
	BNDC_PLUGIN_URL . 'admin/assets/js/nav-menu.js',
	[],
	BNDC_VERSION,
	[ 'in_footer' => true ]
);

wp_localize_script(
	'bndc-nav-menu',
	'bndcNavMenu',
	[
		'maxHeader'  => NavMenu::MAX_HEADER,
		'maxSidebar' => NavMenu::MAX_SIDEBAR,
		'i18n'       => [
			'moveUp'     => __( 'Move up', 'bandhan-community' ),
			'moveDown'   => __( 'Move down', 'bandhan-community' ),
			'tooMany'    => __( 'This menu is full. Remove or hide an item first.', 'bandhan-community' ),
			'confirmDel' => __( 'Remove this link?', 'bandhan-community' ),
			'untitled'   => __( 'Untitled', 'bandhan-community' ),
			'empty'      => __( 'Nothing to show. Every item is hidden.', 'bandhan-community' ),
		],
	]
);

/**
 * Print one row.
 *
 * @param string $location 'header' or 'sidebar'.
 * @param int|string $index  Row index (a placeholder in the template).
 * @param array  $entry    Entry from NavMenu::entries(), or a blank custom one.
 */
$bndc_render_row = static function ( string $location, $index, array $entry ) use ( $bndc_sections, $bndc_vis_labels, $bndc_icons ): void {
	$is_custom = 'custom' === ( $entry['type'] ?? '' );
	$name      = 'bndc_nav[' . $location . '][' . $index . ']';
	$label     = $is_custom ? (string) ( $entry['label'] ?? '' ) : (string) ( $bndc_sections[ $entry['key'] ?? '' ]['label'] ?? '' );
	?>
	<li class="bc-nav-row <?php echo $is_custom ? 'bc-nav-row--custom' : 'bc-nav-row--builtin'; ?><?php echo ! empty( $entry['hidden'] ) ? ' is-hidden' : ''; ?>" data-row>
		<input type="hidden" name="<?php echo esc_attr( $name ); ?>[type]" value="<?php echo $is_custom ? 'custom' : 'section'; ?>">
		<?php if ( $is_custom ) : ?>
			<input type="hidden" name="<?php echo esc_attr( $name ); ?>[id]" value="<?php echo esc_attr( (string) ( $entry['id'] ?? '' ) ); ?>">
		<?php else : ?>
			<input type="hidden" name="<?php echo esc_attr( $name ); ?>[key]" value="<?php echo esc_attr( (string) ( $entry['key'] ?? '' ) ); ?>">
		<?php endif; ?>

		<div class="bc-nav-row__move">
			<span class="bc-nav-row__grip dashicons dashicons-menu" data-grip title="<?php esc_attr_e( 'Drag to reorder', 'bandhan-community' ); ?>" aria-hidden="true"></span>
			<button type="button" class="button-link bc-nav-row__btn" data-move="up" aria-label="<?php esc_attr_e( 'Move up', 'bandhan-community' ); ?>">
				<span class="dashicons dashicons-arrow-up-alt2" aria-hidden="true"></span>
			</button>
			<button type="button" class="button-link bc-nav-row__btn" data-move="down" aria-label="<?php esc_attr_e( 'Move down', 'bandhan-community' ); ?>">
				<span class="dashicons dashicons-arrow-down-alt2" aria-hidden="true"></span>
			</button>
		</div>

		<?php if ( $is_custom ) : ?>
			<div class="bc-nav-row__fields">
				<label class="bc-nav-field bc-nav-field--label">
					<span class="bc-nav-field__name"><?php esc_html_e( 'Label', 'bandhan-community' ); ?></span>
					<input type="text" class="regular-text" data-label maxlength="<?php echo (int) NavMenu::MAX_LABEL; ?>"
						name="<?php echo esc_attr( $name ); ?>[label]" value="<?php echo esc_attr( $label ); ?>">
				</label>
				<label class="bc-nav-field bc-nav-field--url">
					<span class="bc-nav-field__name"><?php esc_html_e( 'Link', 'bandhan-community' ); ?></span>
					<input type="text" class="regular-text" inputmode="url" autocomplete="off"
						placeholder="<?php esc_attr_e( 'https://… or /page/', 'bandhan-community' ); ?>"
						name="<?php echo esc_attr( $name ); ?>[url]" value="<?php echo esc_attr( (string) ( $entry['url'] ?? '' ) ); ?>">
				</label>
				<label class="bc-nav-field">
					<span class="bc-nav-field__name"><?php esc_html_e( 'Icon', 'bandhan-community' ); ?></span>
					<select name="<?php echo esc_attr( $name ); ?>[icon]">
						<?php foreach ( $bndc_icons as $bndc_icon_key ) : ?>
							<option value="<?php echo esc_attr( $bndc_icon_key ); ?>" <?php selected( (string) ( $entry['icon'] ?? 'external' ), $bndc_icon_key ); ?>>
								<?php echo esc_html( ucwords( str_replace( '-', ' ', $bndc_icon_key ) ) ); ?>
							</option>
						<?php endforeach; ?>
					</select>
				</label>
				<label class="bc-nav-field">
					<span class="bc-nav-field__name"><?php esc_html_e( 'Shown to', 'bandhan-community' ); ?></span>
					<select name="<?php echo esc_attr( $name ); ?>[visibility]">
						<?php foreach ( $bndc_vis_labels as $bndc_vis_key => $bndc_vis_text ) : ?>
							<option value="<?php echo esc_attr( $bndc_vis_key ); ?>" <?php selected( (string) ( $entry['visibility'] ?? 'everyone' ), $bndc_vis_key ); ?>>
								<?php echo esc_html( $bndc_vis_text ); ?>
							</option>
						<?php endforeach; ?>
					</select>
				</label>
				<label class="bc-nav-check">
					<input type="checkbox" name="<?php echo esc_attr( $name ); ?>[new_tab]" value="1" <?php checked( ! empty( $entry['new_tab'] ) ); ?>>
					<?php esc_html_e( 'Open in a new tab', 'bandhan-community' ); ?>
				</label>
			</div>
		<?php else : ?>
			<div class="bc-nav-row__fields bc-nav-row__fields--builtin">
					<span class="bc-nav-row__icon" aria-hidden="true"><?php
					if ( function_exists( 'bndc_icon' ) && ! empty( $bndc_sections[ $entry['key'] ?? '' ]['icon'] ) ) {
						bndc_icon( $bndc_sections[ $entry['key'] ]['icon'], '', 18 );
					}
					?></span>
					<strong class="bc-nav-row__title" data-label><?php echo esc_html( $label ); ?></strong>
				<span class="bc-nav-row__tag"><?php esc_html_e( 'Built-in', 'bandhan-community' ); ?></span>
			</div>
		<?php endif; ?>

		<div class="bc-nav-row__actions">
				<span class="bc-nav-row__hidden-tag"><?php esc_html_e( 'Hidden', 'bandhan-community' ); ?></span>
				<label class="bc-nav-check">
					<input type="checkbox" name="<?php echo esc_attr( $name ); ?>[hidden]" value="1" data-hide <?php checked( ! empty( $entry['hidden'] ) ); ?>>
				<?php esc_html_e( 'Hide', 'bandhan-community' ); ?>
			</label>
			<?php if ( $is_custom ) : ?>
				<button type="button" class="button-link button-link-delete" data-remove>
					<?php esc_html_e( 'Remove', 'bandhan-community' ); ?>
				</button>
			<?php endif; ?>
		</div>
	</li>
	<?php
};

$bndc_blank_custom = [ 'type' => 'custom', 'id' => '', 'label' => '', 'url' => '', 'icon' => 'external', 'visibility' => 'everyone', 'new_tab' => false, 'hidden' => false ];

$bndc_lists = [
	'header'  => [
		'title' => __( 'Header menu', 'bandhan-community' ),
		'help'  => sprintf(
			/* translators: %d: maximum number of header items */
			__( 'The links in the centre of the top bar. Up to %d items.', 'bandhan-community' ),
			NavMenu::MAX_HEADER
		),
		'icon'  => 'dashicons-align-center',
	],
	'sidebar' => [
		'title' => __( 'Sidebar menu', 'bandhan-community' ),
		'help'  => sprintf(
			/* translators: %d: maximum number of sidebar items */
			__( 'The links in the left column. Up to %d items.', 'bandhan-community' ),
			NavMenu::MAX_SIDEBAR
		),
		'icon'  => 'dashicons-align-left',
	],
];
?>

<?php if ( $bndc_nav_errors ) : ?>
	<div class="bc-admin-notice bc-admin-notice--warning" role="alert">
		<div class="bc-admin-notice__body">
			<strong><?php esc_html_e( 'Some items were not saved:', 'bandhan-community' ); ?></strong>
			<ul class="bc-nav-errors">
				<?php foreach ( (array) $bndc_nav_errors as $bndc_nav_error ) : ?>
					<li><?php echo esc_html( (string) $bndc_nav_error ); ?></li>
				<?php endforeach; ?>
			</ul>
		</div>
	</div>
<?php endif; ?>

<form method="post" action="<?php echo esc_url( add_query_arg( [ 'page' => 'bndc-settings', 'tab' => 'menus' ], admin_url( 'admin.php' ) ) ); ?>" id="bc-nav-menu-form">
	<?php wp_nonce_field( 'bndc_save_nav_menu' ); ?>

	<?php foreach ( $bndc_lists as $bndc_location => $bndc_list ) : ?>
		<div class="bc-settings-section" data-list="<?php echo esc_attr( $bndc_location ); ?>">
			<h2 class="bc-settings-section__title">
				<span class="dashicons <?php echo esc_attr( $bndc_list['icon'] ); ?> bc-section-icon"></span>
				<?php echo esc_html( $bndc_list['title'] ); ?>
					<span class="bc-nav-count" data-count aria-live="polite"></span>
				</h2>
			<div class="bc-settings-section__body">
				<p class="description"><?php echo esc_html( $bndc_list['help'] ); ?></p>

				<?php if ( 'header' === $bndc_location ) : ?>
						<div class="bc-nav-preview" aria-hidden="true">
							<span class="bc-nav-preview__label"><?php esc_html_e( 'Preview', 'bandhan-community' ); ?></span>
							<span class="bc-nav-preview__bar" data-preview></span>
						</div>
					<?php endif; ?>

					<ol class="bc-nav-list" data-rows>
					<?php foreach ( NavMenu::entries( $bndc_location, $bndc_sections ) as $bndc_i => $bndc_entry ) : ?>
						<?php $bndc_render_row( $bndc_location, $bndc_i, $bndc_entry ); ?>
					<?php endforeach; ?>
				</ol>

				<p class="bc-nav-add">
					<button type="button" class="button" data-add="<?php echo esc_attr( $bndc_location ); ?>">
						<span class="dashicons dashicons-plus-alt2 bc-nav-add-icon" aria-hidden="true"></span>
						<?php esc_html_e( 'Add a link', 'bandhan-community' ); ?>
					</button>
				</p>

				<?php // Blank row cloned by nav-menu.js. A <template> is inert, so its inputs are never submitted. ?>
				<template data-template="<?php echo esc_attr( $bndc_location ); ?>">
					<?php $bndc_render_row( $bndc_location, '__INDEX__', $bndc_blank_custom ); ?>
				</template>
			</div>
		</div>
	<?php endforeach; ?>

	<div class="bc-py-4 bc-nav-footer">
		<?php submit_button( __( 'Save menus', 'bandhan-community' ), 'primary', 'bndc_save_nav_menu', false ); ?>
		<button type="submit" name="bndc_reset_nav_menu" value="1" class="button button-link-delete bc-nav-reset"
			data-confirm="<?php esc_attr_e( 'Restore the default menus? Your custom links will be removed.', 'bandhan-community' ); ?>">
			<?php esc_html_e( 'Reset to defaults', 'bandhan-community' ); ?>
		</button>
	</div>
</form>
