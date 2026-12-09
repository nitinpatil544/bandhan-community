<?php
/**
 * Admin view: Profile Fields manager.
 *
 * Rendered by FieldsAdmin::render_page(), which provides:
 * $engine (ProfileFieldsEngine), $fields (all defs), $types (registry),
 * $editing (?object), $show_new (bool), $notice (string), $error (?string),
 * $this = FieldsAdmin.
 *
 * @package Bandhan Community
 */

if ( ! defined( 'ABSPATH' ) ) exit;

$bndc_pf_nonce      = wp_create_nonce( $this->nonce() );
$bndc_pf_form_open  = $show_new || $editing;
$bndc_pf_groups     = $engine->group_fields( $fields );
$bndc_pf_edit_set   = $editing->settings ?? [];
$bndc_pf_placements = [
	'register'  => __( 'Registration form', 'bandhan-community' ),
	'edit'      => __( 'Profile edit page', 'bandhan-community' ),
	'public'    => __( 'Public profile (About)', 'bandhan-community' ),
	'directory' => __( 'Member directory', 'bandhan-community' ),
];
?>
<div class="wrap bc-admin-wrap">

	<div class="bc-page-header">
		<div class="bc-page-header__left">
			<div class="bc-page-header__icon"><span class="dashicons dashicons-id-alt"></span></div>
			<div>
				<h1 class="bc-page-header__title"><?php esc_html_e( 'Profile Fields', 'bandhan-community' ); ?></h1>
				<p class="bc-page-header__subtitle"><?php esc_html_e( 'Custom member profile fields — registration, profiles, directory', 'bandhan-community' ); ?></p>
			</div>
		</div>
		<a href="<?php echo esc_url( add_query_arg( [ 'page' => 'bndc-profile-fields', 'new' => 1 ], admin_url( 'admin.php' ) ) ); ?>" class="bc-action-btn bc-action-btn--primary">
			<span class="dashicons dashicons-plus-alt2 bc-tab-icon"></span>
			<?php esc_html_e( 'Add field', 'bandhan-community' ); ?>
		</a>
	</div>

	<hr class="wp-header-end bc-header-end">

	<?php if ( 'saved' === $notice || 'deleted' === $notice || 'imported' === $notice ) : ?>
	<div class="bc-admin-notice bc-admin-notice--success" role="status">
		<div class="bc-admin-notice__body"><strong>
			<?php
			if ( 'imported' === $notice ) {
				printf(
					/* translators: 1: created count, 2: updated count */
					esc_html__( 'Import finished — %1$d created, %2$d updated.', 'bandhan-community' ),
					isset( $_GET['created'] ) ? absint( $_GET['created'] ) : 0, // phpcs:ignore WordPress.Security.NonceVerification.Recommended
					isset( $_GET['updated'] ) ? absint( $_GET['updated'] ) : 0  // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				);
			} elseif ( 'deleted' === $notice ) {
				esc_html_e( 'Field deleted.', 'bandhan-community' );
			} else {
				esc_html_e( 'Saved.', 'bandhan-community' );
			}
			?>
		</strong></div>
		<button type="button" class="bc-admin-notice__close" onclick="this.closest('.bc-admin-notice').remove()" aria-label="<?php esc_attr_e( 'Dismiss', 'bandhan-community' ); ?>">&times;</button>
	</div>
	<?php endif; ?>

	<?php if ( $error ) : ?>
	<div class="bc-admin-notice bc-admin-notice--error" role="alert">
		<div class="bc-admin-notice__body"><strong><?php echo esc_html( $error ); ?></strong></div>
		<button type="button" class="bc-admin-notice__close" onclick="this.closest('.bc-admin-notice').remove()" aria-label="<?php esc_attr_e( 'Dismiss', 'bandhan-community' ); ?>">&times;</button>
	</div>
	<?php endif; ?>

	<div class="bc-admin-grid bc-admin-grid--2col">
	<div class="bc-stack">

		<?php if ( $bndc_pf_form_open ) : ?>
		<!-- ── Add / edit form ─────────────────────────────────────────────── -->
		<div class="bc-settings-section">
			<h2 class="bc-settings-section__title">
				<span class="dashicons dashicons-<?php echo $editing ? 'edit' : 'plus-alt2'; ?> bc-section-icon"></span>
				<?php $editing ? esc_html_e( 'Edit field', 'bandhan-community' ) : esc_html_e( 'New field', 'bandhan-community' ); ?>
				<a class="bc-push-end" href="<?php echo esc_url( add_query_arg( 'page', 'bndc-profile-fields', admin_url( 'admin.php' ) ) ); ?>"><?php esc_html_e( '← Back to list', 'bandhan-community' ); ?></a>
			</h2>
			<form class="bc-card-body" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="bndc_pf_save">
				<input type="hidden" name="field_id" value="<?php echo (int) ( $editing->id ?? 0 ); ?>">
				<?php wp_nonce_field( $this->nonce() ); ?>

				<table class="form-table" role="presentation"><tbody>
					<tr>
						<th scope="row"><label for="pf_name"><?php esc_html_e( 'Name', 'bandhan-community' ); ?></label></th>
						<td>
							<input id="pf_name" name="pf_name" type="text" class="regular-text" required value="<?php echo esc_attr( $editing->name ?? '' ); ?>">
							<p class="description"><?php esc_html_e( 'Shown as the label on forms and profiles.', 'bandhan-community' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="pf_type"><?php esc_html_e( 'Type', 'bandhan-community' ); ?></label></th>
						<td>
							<select id="pf_type" name="pf_type">
								<?php foreach ( $types as $bndc_t_id => $bndc_t ) : ?>
									<option value="<?php echo esc_attr( $bndc_t_id ); ?>" data-has-options="<?php echo empty( $bndc_t['has_options'] ) ? '0' : '1'; ?>" <?php selected( $editing->type ?? 'text', $bndc_t_id ); ?>>
										<?php echo esc_html( $bndc_t['label'] ); ?>
									</option>
								<?php endforeach; ?>
							</select>
							<?php if ( $editing ) : ?>
								<p class="description"><?php esc_html_e( 'Changing the type of a field members already filled in may reformat their stored values.', 'bandhan-community' ); ?></p>
							<?php endif; ?>
						</td>
					</tr>
					<tr id="pf_options_row" hidden>
						<th scope="row"><label for="pf_options"><?php esc_html_e( 'Choices', 'bandhan-community' ); ?></label></th>
						<td>
							<textarea id="pf_options" name="pf_options" rows="4" class="regular-text" placeholder="<?php esc_attr_e( "One choice per line", 'bandhan-community' ); ?>"><?php echo esc_textarea( implode( "\n", $editing->options ?? [] ) ); ?></textarea>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="pf_group"><?php esc_html_e( 'Group', 'bandhan-community' ); ?></label></th>
						<td>
							<input id="pf_group" name="pf_group" type="text" class="regular-text" list="pf_group_list" value="<?php echo esc_attr( $editing->field_group ?? 'general' ); ?>">
							<datalist id="pf_group_list">
								<?php foreach ( array_unique( array_merge( [ 'general', 'personal', 'social', 'professional', 'gaming' ], array_keys( $bndc_pf_groups ) ) ) as $bndc_g ) : ?>
									<option value="<?php echo esc_attr( $bndc_g ); ?>"></option>
								<?php endforeach; ?>
							</datalist>
							<p class="description"><?php esc_html_e( 'Fields are shown under group headings. Type a new key to create a group.', 'bandhan-community' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Show on', 'bandhan-community' ); ?></th>
						<td><fieldset class="bc-check-stack">
							<?php
							$bndc_pf_current_placements = $editing->placements ?? [ 'edit', 'public' ];
							foreach ( $bndc_pf_placements as $bndc_p_key => $bndc_p_label ) :
							?>
								<label class="bc-check"><input type="checkbox" name="pf_placements[]" value="<?php echo esc_attr( $bndc_p_key ); ?>" <?php checked( in_array( $bndc_p_key, $bndc_pf_current_placements, true ) ); ?>> <?php echo esc_html( $bndc_p_label ); ?></label>
							<?php endforeach; ?>
							<p class="description"><?php esc_html_e( 'Untick everything for an admin-only field (stored, but never shown to members).', 'bandhan-community' ); ?></p>
						</fieldset></td>
					</tr>
					<tr>
						<th scope="row"><label for="pf_privacy"><?php esc_html_e( 'Default visibility', 'bandhan-community' ); ?></label></th>
						<td>
							<select id="pf_privacy" name="pf_privacy">
								<?php foreach ( \BandhanCommunity\Modules\Profile\Fields\FieldRepository::PRIVACY_LEVELS as $bndc_lvl ) : ?>
									<option value="<?php echo esc_attr( $bndc_lvl ); ?>" <?php selected( $editing->privacy ?? get_option( 'bndc_pf_default_privacy', 'public' ), $bndc_lvl ); ?>>
										<?php echo esc_html( $engine->privacy_label( $bndc_lvl ) ); ?>
									</option>
								<?php endforeach; ?>
							</select>
							<label class="bc-ml-14"><input type="checkbox" name="pf_member_privacy" value="1" <?php checked( ! empty( $editing->member_privacy ) ); ?>> <?php esc_html_e( 'Members may change this for themselves', 'bandhan-community' ); ?></label>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Required', 'bandhan-community' ); ?></th>
						<td>
							<label><input type="checkbox" name="pf_required" value="1" <?php checked( ! empty( $editing->is_required ) ); ?>> <?php esc_html_e( 'This field is required', 'bandhan-community' ); ?></label>
							<select class="bc-ml-10" name="pf_required_scope">
								<option value="always"   <?php selected( $bndc_pf_edit_set['required_scope'] ?? 'always', 'always' ); ?>><?php esc_html_e( 'Everywhere', 'bandhan-community' ); ?></option>
								<option value="register" <?php selected( $bndc_pf_edit_set['required_scope'] ?? '', 'register' ); ?>><?php esc_html_e( 'Only during registration', 'bandhan-community' ); ?></option>
							</select>
						</td>
					</tr>
				</tbody></table>

				<details <?php echo ( '' !== (string) ( $bndc_pf_edit_set['regex'] ?? '' ) || ! empty( $bndc_pf_edit_set['unique'] ) || ! empty( $bndc_pf_edit_set['min_length'] ) || ! empty( $bndc_pf_edit_set['max_length'] ) ) ? 'open' : ''; ?>>
					<summary class="bc-summary-toggle"><?php esc_html_e( 'Advanced — placeholder, default, validation', 'bandhan-community' ); ?></summary>
					<table class="form-table" role="presentation"><tbody>
						<tr>
							<th scope="row"><label for="pf_placeholder"><?php esc_html_e( 'Placeholder', 'bandhan-community' ); ?></label></th>
							<td><input id="pf_placeholder" name="pf_placeholder" type="text" class="regular-text" value="<?php echo esc_attr( $bndc_pf_edit_set['placeholder'] ?? '' ); ?>"></td>
						</tr>
						<tr>
							<th scope="row"><label for="pf_default"><?php esc_html_e( 'Default value', 'bandhan-community' ); ?></label></th>
							<td><input id="pf_default" name="pf_default" type="text" class="regular-text" value="<?php echo esc_attr( $bndc_pf_edit_set['default'] ?? '' ); ?>"></td>
						</tr>
						<tr>
							<th scope="row"><label for="pf_description"><?php esc_html_e( 'Help text', 'bandhan-community' ); ?></label></th>
							<td><textarea id="pf_description" name="pf_description" rows="2" class="regular-text"><?php echo esc_textarea( $editing->description ?? '' ); ?></textarea></td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Length', 'bandhan-community' ); ?></th>
							<td>
								<input name="pf_min_length" type="number" min="0" class="small-text" value="<?php echo (int) ( $bndc_pf_edit_set['min_length'] ?? 0 ); ?>"> <?php esc_html_e( 'min', 'bandhan-community' ); ?>
								&nbsp; <input name="pf_max_length" type="number" min="0" class="small-text" value="<?php echo (int) ( $bndc_pf_edit_set['max_length'] ?? 0 ); ?>"> <?php esc_html_e( 'max (0 = no limit)', 'bandhan-community' ); ?>
							</td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Number range', 'bandhan-community' ); ?></th>
							<td>
								<input name="pf_min" type="number" step="any" class="small-text" value="<?php echo esc_attr( $bndc_pf_edit_set['min'] ?? '' ); ?>"> <?php esc_html_e( 'min', 'bandhan-community' ); ?>
								&nbsp; <input name="pf_max" type="number" step="any" class="small-text" value="<?php echo esc_attr( $bndc_pf_edit_set['max'] ?? '' ); ?>"> <?php esc_html_e( 'max', 'bandhan-community' ); ?>
								<p class="description"><?php esc_html_e( 'Number fields only.', 'bandhan-community' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="pf_regex"><?php esc_html_e( 'Pattern (regex)', 'bandhan-community' ); ?></label></th>
							<td>
								<input id="pf_regex" name="pf_regex" type="text" class="regular-text bc-mono" value="<?php echo esc_attr( $bndc_pf_edit_set['regex'] ?? '' ); ?>" placeholder="^[A-Za-z0-9_]+$">
								<label class="bc-ml-10"><input type="checkbox" name="pf_unique" value="1" <?php checked( ! empty( $bndc_pf_edit_set['unique'] ) ); ?>> <?php esc_html_e( 'Value must be unique per member', 'bandhan-community' ); ?></label>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="pf_slug"><?php esc_html_e( 'Slug', 'bandhan-community' ); ?></label></th>
							<td>
								<input id="pf_slug" name="pf_slug" type="text" class="regular-text bc-mono" value="<?php echo esc_attr( $editing->slug ?? '' ); ?>" placeholder="<?php esc_attr_e( 'auto from name', 'bandhan-community' ); ?>">
								<p class="description"><?php esc_html_e( 'Stable identifier used by import/export and developers. Leave empty to derive from the name.', 'bandhan-community' ); ?></p>
							</td>
						</tr>
					</tbody></table>
				</details>

				<p class="bc-pt-10">
					<input type="hidden" name="pf_enabled" value="<?php echo isset( $editing->is_enabled ) && ! $editing->is_enabled ? '0' : '1'; ?>">
					<button type="submit" class="button button-primary"><?php $editing ? esc_html_e( 'Save field', 'bandhan-community' ) : esc_html_e( 'Create field', 'bandhan-community' ); ?></button>
				</p>
			</form>
		</div>

		<?php else : ?>
		<!-- ── Field list ──────────────────────────────────────────────────── -->
		<div class="bc-settings-section">
			<h2 class="bc-settings-section__title">
				<span class="dashicons dashicons-list-view bc-section-icon"></span>
				<?php esc_html_e( 'Fields', 'bandhan-community' ); ?>
				<input class="bc-ml-auto bc-outline-chip" type="search" id="bc-pf-search" placeholder="<?php esc_attr_e( 'Filter fields…', 'bandhan-community' ); ?>">
			</h2>
			<div class="bc-card-body--last">
				<p class="bc-card-desc bc-card-desc--offset">
					<?php esc_html_e( 'Drag rows to reorder. Built-in identity fields (name, bio, website, social links) always appear first on the profile and are managed by the profile itself.', 'bandhan-community' ); ?>
				</p>

				<?php if ( ! $fields ) : ?>
					<p class="bc-text-hint bc-text-hint--lg"><?php esc_html_e( 'No custom fields yet — click "Add field" to create your first one.', 'bandhan-community' ); ?></p>
				<?php endif; ?>

				<div id="bc-pf-list">
				<?php foreach ( $bndc_pf_groups as $bndc_group => $bndc_group_fields ) : ?>
					<h3 class="bc-module-group-title"><?php echo esc_html( $engine->group_label( (string) $bndc_group ) ); ?></h3>
					<?php foreach ( $bndc_group_fields as $bndc_f ) : ?>
					<div class="bc-pf-row" draggable="true" data-field-id="<?php echo (int) $bndc_f->id; ?>" data-search="<?php echo esc_attr( strtolower( $bndc_f->name . ' ' . $bndc_f->slug . ' ' . $bndc_f->type . ' ' . $bndc_f->field_group ) ); ?>">
						<span class="bc-pf-row__grip dashicons dashicons-menu" title="<?php esc_attr_e( 'Drag to reorder', 'bandhan-community' ); ?>"></span>
						<span class="bc-pf-row__name">
							<strong><?php echo esc_html( $bndc_f->name ); ?></strong>
							<code class="bc-text-11"><?php echo esc_html( $bndc_f->slug ); ?></code>
						</span>
						<span class="bc-pf-row__meta">
							<span class="bc-pill bc-pill--primary"><?php echo esc_html( $types[ $bndc_f->type ]['label'] ?? $bndc_f->type ); ?></span>
							<?php if ( $bndc_f->is_required ) : ?><span class="bc-pill bc-pill--warning"><?php esc_html_e( 'Required', 'bandhan-community' ); ?></span><?php endif; ?>
							<span class="bc-pill bc-pill--neutral"><?php echo esc_html( $engine->privacy_label( $bndc_f->privacy ) ); ?></span>
							<?php foreach ( $bndc_f->placements as $bndc_p ) : ?>
								<span class="bc-pill bc-pill--neutral bc-dim"><?php echo esc_html( $bndc_pf_placements[ $bndc_p ] ?? $bndc_p ); ?></span>
							<?php endforeach; ?>
							<?php if ( ! $bndc_f->is_enabled ) : ?><span class="bc-pill bc-pill--warning"><?php esc_html_e( 'Disabled', 'bandhan-community' ); ?></span><?php endif; ?>
						</span>
						<span class="bc-pf-row__actions">
							<a class="bc-pf-iconbtn"
							   href="<?php echo esc_url( add_query_arg( [ 'page' => 'bndc-profile-fields', 'edit' => (int) $bndc_f->id ], admin_url( 'admin.php' ) ) ); ?>"
							   title="<?php esc_attr_e( 'Edit', 'bandhan-community' ); ?>" aria-label="<?php esc_attr_e( 'Edit field', 'bandhan-community' ); ?>">
								<span class="dashicons dashicons-edit" aria-hidden="true"></span>
							</a>
							<form class="bndc-inline" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
								<input type="hidden" name="action" value="bndc_pf_toggle"><input type="hidden" name="field_id" value="<?php echo (int) $bndc_f->id; ?>">
								<?php wp_nonce_field( $this->nonce() ); ?>
								<button type="submit" class="bc-pf-iconbtn"
									title="<?php $bndc_f->is_enabled ? esc_attr_e( 'Disable', 'bandhan-community' ) : esc_attr_e( 'Enable', 'bandhan-community' ); ?>"
									aria-label="<?php $bndc_f->is_enabled ? esc_attr_e( 'Disable field', 'bandhan-community' ) : esc_attr_e( 'Enable field', 'bandhan-community' ); ?>">
									<span class="dashicons dashicons-<?php echo $bndc_f->is_enabled ? 'hidden' : 'visibility'; ?>" aria-hidden="true"></span>
								</button>
							</form>
							<form class="bndc-inline" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"
								onsubmit="return confirm('<?php echo esc_js( sprintf(
									/* translators: %d = number of members with a stored value */
									__( 'Delete this field? %d member value(s) will be permanently removed.', 'bandhan-community' ),
									$this->value_count( (int) $bndc_f->id )
								) ); ?>');">
								<input type="hidden" name="action" value="bndc_pf_delete"><input type="hidden" name="field_id" value="<?php echo (int) $bndc_f->id; ?>">
								<?php wp_nonce_field( $this->nonce() ); ?>
								<button type="submit" class="bc-pf-iconbtn bc-pf-iconbtn--danger"
									title="<?php esc_attr_e( 'Delete', 'bandhan-community' ); ?>" aria-label="<?php esc_attr_e( 'Delete field', 'bandhan-community' ); ?>">
									<span class="dashicons dashicons-trash" aria-hidden="true"></span>
								</button>
							</form>
						</span>
					</div>
					<?php endforeach; ?>
				<?php endforeach; ?>
				</div>
			</div>
		</div>

		<!-- ── Live preview ─────────────────────────────────────────────────── -->
		<?php if ( $fields ) : ?>
		<div class="bc-settings-section">
			<h2 class="bc-settings-section__title">
				<span class="dashicons dashicons-visibility bc-section-icon"></span>
				<?php esc_html_e( 'Form preview', 'bandhan-community' ); ?>
			</h2>
			<div class="bc-pf-preview bc-card-body">
				<p class="bc-text-faint--sm bc-mb-12"><?php esc_html_e( 'How the enabled fields render on the profile edit form (inputs are inactive here).', 'bandhan-community' ); ?></p>
				<?php foreach ( $engine->group_fields( array_filter( $fields, static fn( $f ) => $f->is_enabled ) ) as $bndc_group => $bndc_group_fields ) : ?>
					<h4 class="bc-eyebrow"><?php echo esc_html( $engine->group_label( (string) $bndc_group ) ); ?></h4>
					<?php foreach ( $bndc_group_fields as $bndc_f ) : ?>
						<?php echo $engine->renderer->input( $bndc_f, 'plain', (string) ( $bndc_f->settings['default'] ?? '' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					<?php endforeach; ?>
				<?php endforeach; ?>
			</div>
		</div>
		<?php endif; ?>
		<?php endif; // form vs list ?>

	</div>

	<!-- ── Sidebar: settings + import/export ─────────────────────────────── -->
	<div class="bc-stack">

		<div class="bc-settings-section">
			<h2 class="bc-settings-section__title">
				<span class="dashicons dashicons-admin-settings bc-section-icon"></span>
				<?php esc_html_e( 'Settings', 'bandhan-community' ); ?>
			</h2>
			<form class="bc-card-body--sm" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="bndc_pf_settings">
				<?php wp_nonce_field( $this->nonce() ); ?>
				<p class="bc-mb-6"><label class="bc-label-13" for="pf_default_privacy"><?php esc_html_e( 'Default visibility for new fields', 'bandhan-community' ); ?></label></p>
				<select id="pf_default_privacy" name="pf_default_privacy">
					<?php foreach ( \BandhanCommunity\Modules\Profile\Fields\FieldRepository::PRIVACY_LEVELS as $bndc_lvl ) : ?>
						<option value="<?php echo esc_attr( $bndc_lvl ); ?>" <?php selected( get_option( 'bndc_pf_default_privacy', 'public' ), $bndc_lvl ); ?>><?php echo esc_html( $engine->privacy_label( $bndc_lvl ) ); ?></option>
					<?php endforeach; ?>
				</select>
				<p class="bc-mt-14"><label><input type="checkbox" name="pf_member_privacy_enabled" value="1" <?php checked( (bool) get_option( 'bndc_pf_member_privacy_enabled', true ) ); ?>>
					<?php esc_html_e( 'Let members set their own visibility on eligible fields', 'bandhan-community' ); ?></label></p>
				<p class="bc-mt-14"><button type="submit" class="button button-primary"><?php esc_html_e( 'Save settings', 'bandhan-community' ); ?></button></p>
			</form>
		</div>

		<div class="bc-settings-section">
			<h2 class="bc-settings-section__title">
				<span class="dashicons dashicons-migrate bc-section-icon"></span>
				<?php esc_html_e( 'Import / Export', 'bandhan-community' ); ?>
			</h2>
			<div class="bc-card-body--sm">
				<form class="bc-mb-14" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="bndc_pf_export">
					<?php wp_nonce_field( $this->nonce() ); ?>
					<button type="submit" class="bc-action-btn bc-action-btn--ghost bc-text-12"><?php esc_html_e( 'Download definitions (JSON)', 'bandhan-community' ); ?></button>
				</form>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="bc-pf-import-form">
					<input type="hidden" name="action" value="bndc_pf_import">
					<?php wp_nonce_field( $this->nonce() ); ?>
					<textarea class="bc-w-full bc-mono bc-text-xs" name="pf_import_json" id="bc-pf-import-json" rows="6"
						placeholder='[{"name":"City","slug":"city","type":"text","placements":["edit","public"],"privacy":"public"}]'></textarea>
					<p id="bc-pf-import-hint" style="display:none;margin:6px 0 0;font-size:11px;color:#d63638" role="alert"></p>
					<p class="bc-text-faint bc-mt-8 bc-leading">
						<?php esc_html_e( 'Paste a JSON export (from "Download definitions" on any site). Matching slugs are updated, new slugs created. Member values are never touched.', 'bandhan-community' ); ?>
					</p>
					<p class="bc-mt-10">
						<button type="submit" class="button button-primary"><?php esc_html_e( 'Import fields', 'bandhan-community' ); ?></button>
					</p>
					<details class="bc-mt-8">
						<summary class="bc-summary-toggle--sm"><?php esc_html_e( 'Show a minimal example', 'bandhan-community' ); ?></summary>
						<pre class="bc-code-block">[
  {
    "name": "City",
    "slug": "city",
    "type": "text",
    "field_group": "personal",
    "placements": ["register", "edit", "public"],
    "privacy": "public",
    "is_required": false
  },
  {
    "name": "Skill",
    "slug": "skill",
    "type": "select",
    "options": ["Design", "Development", "Marketing"],
    "placements": ["edit", "public", "directory"],
    "privacy": "public"
  }
]</pre>
					</details>
				</form>
				<?php bndc_inline_start(); ?>
				( function () {
					var form = document.getElementById( 'bc-pf-import-form' );
					var box  = document.getElementById( 'bc-pf-import-json' );
					var hint = document.getElementById( 'bc-pf-import-hint' );
					if ( ! form || ! box || ! hint ) { return; }
					form.addEventListener( 'submit', function ( e ) {
						hint.style.display = 'none';
						var raw = box.value.trim();
						var msg = '';
						if ( ! raw ) {
							msg = <?php echo wp_json_encode( __( 'Paste the JSON export first — the box is empty.', 'bandhan-community' ) ); ?>;
						} else {
							try {
								var parsed = JSON.parse( raw );
								var list   = Array.isArray( parsed ) ? parsed : [ parsed ];
								if ( ! list.length || typeof list[0] !== 'object' ) {
									msg = <?php echo wp_json_encode( __( 'The JSON must be a list of field objects.', 'bandhan-community' ) ); ?>;
								}
							} catch ( err ) {
								msg = <?php echo wp_json_encode( __( 'Invalid JSON: ', 'bandhan-community' ) ); ?> + err.message;
							}
						}
						if ( msg ) {
							e.preventDefault();
							hint.textContent = msg;
							hint.style.display = '';
						}
					} );
				} )();
				<?php bndc_inline_end( 'script' ); ?>
			</div>
		</div>

	</div>
	</div><!-- /grid -->

	<?php bndc_inline_start(); ?>
	.bc-pf-row { display:flex; align-items:center; gap:10px; padding:9px 10px; border:1px solid var(--bc-a-border); border-radius:8px; margin-bottom:6px; background:var(--bc-a-surface); }
	.bc-pf-row.is-dragging { opacity:.4; }
	.bc-pf-row.is-dropover { border-color: var(--bc-a-primary); }
	.bc-pf-row__grip { color:var(--bc-a-text-3); cursor:grab; }
	.bc-pf-row__name { min-width:180px; display:flex; align-items:center; gap:8px; }
	.bc-pf-row__meta { flex:1; display:flex; flex-wrap:wrap; gap:4px; }
	.bc-pf-row__actions { display:flex; gap:4px; align-items:center; }
	.bc-pf-iconbtn {
		display:inline-flex; align-items:center; justify-content:center;
		width:30px; height:30px; padding:0;
		border:1px solid transparent; border-radius:7px;
		background:none; color:var(--bc-a-text-3);
		cursor:pointer; text-decoration:none;
		transition:color .12s ease, background .12s ease, border-color .12s ease;
	}
	.bc-pf-iconbtn .dashicons { font-size:16px; width:16px; height:16px; }
	.bc-pf-row:hover .bc-pf-iconbtn { border-color:var(--bc-a-border); }
	.bc-pf-iconbtn:hover, .bc-pf-iconbtn:focus {
		color:var(--bc-a-primary); background:var(--bc-a-primary-faint);
		border-color:transparent; outline:none;
	}
	.bc-pf-iconbtn--danger:hover, .bc-pf-iconbtn--danger:focus {
		color:#d63638; background:#fcebeb;
	}
	.bc-pf-preview .bc-pf-group { margin-bottom:12px; }
	.bc-pf-preview .bc-label { display:block; font-weight:600; font-size:12px; margin-bottom:4px; }
	.bc-pf-preview .bc-input, .bc-pf-preview .bc-textarea { width:100%; max-width:360px; pointer-events:none; background:var(--bc-a-bg); border:1px solid var(--bc-a-border); border-radius:6px; padding:6px 10px; font-size:13px; }
	.bc-pf-preview .bc-pf-desc { font-size:11px; color:var(--bc-a-text-3); margin:4px 0 0; }
	.bc-pf-preview .bc-pf-choices { display:flex; flex-wrap:wrap; gap:10px; }
	.bc-pf-preview .bc-pf-choice, .bc-pf-preview .bc-pf-toggle { font-size:13px; pointer-events:none; }
	.bc-pf-preview .bc-pf-required { color:#d63638; }
	<?php bndc_inline_end( 'style' ); ?>
	<?php bndc_inline_start(); ?>
	( function () {
		var typeSelect = document.getElementById( 'pf_type' );
		var optionsRow = document.getElementById( 'pf_options_row' );
		function syncOptionsRow() {
			if ( ! typeSelect || ! optionsRow ) { return; }
			var opt = typeSelect.options[ typeSelect.selectedIndex ];
			optionsRow.hidden = ! opt || opt.getAttribute( 'data-has-options' ) !== '1';
		}
		if ( typeSelect ) { typeSelect.addEventListener( 'change', syncOptionsRow ); syncOptionsRow(); }

		var search = document.getElementById( 'bc-pf-search' );
		if ( search ) {
			search.addEventListener( 'input', function () {
				var q = this.value.trim().toLowerCase();
				document.querySelectorAll( '.bc-pf-row' ).forEach( function ( row ) {
					row.style.display = ( ! q || ( row.getAttribute( 'data-search' ) || '' ).indexOf( q ) !== -1 ) ? '' : 'none';
				} );
			} );
		}

		var list = document.getElementById( 'bc-pf-list' );
		if ( ! list ) { return; }
		var dragged = null;
		list.addEventListener( 'dragstart', function ( e ) {
			dragged = e.target.closest( '.bc-pf-row' );
			if ( dragged ) { dragged.classList.add( 'is-dragging' ); e.dataTransfer.effectAllowed = 'move'; }
		} );
		list.addEventListener( 'dragend', function () {
			if ( dragged ) { dragged.classList.remove( 'is-dragging' ); dragged = null; }
			list.querySelectorAll( '.is-dropover' ).forEach( function ( r ) { r.classList.remove( 'is-dropover' ); } );
		} );
		list.addEventListener( 'dragover', function ( e ) {
			e.preventDefault();
			var over = e.target.closest( '.bc-pf-row' );
			list.querySelectorAll( '.is-dropover' ).forEach( function ( r ) { r.classList.remove( 'is-dropover' ); } );
			if ( over && over !== dragged ) { over.classList.add( 'is-dropover' ); }
		} );
		list.addEventListener( 'drop', function ( e ) {
			e.preventDefault();
			var over = e.target.closest( '.bc-pf-row' );
			if ( ! dragged || ! over || over === dragged ) { return; }
			var rows = Array.prototype.slice.call( list.querySelectorAll( '.bc-pf-row' ) );
			if ( rows.indexOf( dragged ) < rows.indexOf( over ) ) { over.after( dragged ); } else { over.before( dragged ); }

			var order = Array.prototype.map.call( list.querySelectorAll( '.bc-pf-row' ), function ( r ) {
				return r.getAttribute( 'data-field-id' );
			} );
			var body = new URLSearchParams();
			body.append( 'action', 'bndc_pf_reorder' );
			body.append( 'nonce', '<?php echo esc_js( $bndc_pf_nonce ); ?>' );
			order.forEach( function ( id ) { body.append( 'order[]', id ); } );
			fetch( '<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>', {
				method: 'POST',
				credentials: 'same-origin',
				headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
				body: body.toString()
			} );
		} );
	} )();
	<?php bndc_inline_end( 'script' ); ?>
</div>
