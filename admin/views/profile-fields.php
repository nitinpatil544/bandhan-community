<?php
/**
 * Admin view: Profile Fields manager.
 *
 * Rendered by FieldsAdmin::render_page(), which provides:
 * $engine (ProfileFieldsEngine), $fields (all defs), $types (registry),
 * $editing (?object), $show_new (bool), $notice (string), $error (?string),
 * $this = FieldsAdmin.
 *
 * @package BuddyCommunity
 */

if ( ! defined( 'ABSPATH' ) ) exit;

$bc_pf_nonce      = wp_create_nonce( $this->nonce() );
$bc_pf_form_open  = $show_new || $editing;
$bc_pf_groups     = $engine->group_fields( $fields );
$bc_pf_edit_set   = $editing->settings ?? [];
$bc_pf_placements = [
	'register'  => __( 'Registration form', 'buddycommunity' ),
	'edit'      => __( 'Profile edit page', 'buddycommunity' ),
	'public'    => __( 'Public profile (About)', 'buddycommunity' ),
	'directory' => __( 'Member directory', 'buddycommunity' ),
];
?>
<div class="wrap bc-admin-wrap">

	<div class="bc-page-header">
		<div class="bc-page-header__left">
			<div class="bc-page-header__icon"><span class="dashicons dashicons-id-alt"></span></div>
			<div>
				<h1 class="bc-page-header__title"><?php esc_html_e( 'Profile Fields', 'buddycommunity' ); ?></h1>
				<p class="bc-page-header__subtitle"><?php esc_html_e( 'Custom member profile fields — registration, profiles, directory', 'buddycommunity' ); ?></p>
			</div>
		</div>
		<a href="<?php echo esc_url( add_query_arg( [ 'page' => 'bc-profile-fields', 'new' => 1 ], admin_url( 'admin.php' ) ) ); ?>" class="bc-action-btn bc-action-btn--primary">
			<span class="dashicons dashicons-plus-alt2" style="font-size:14px;width:14px;height:14px;line-height:1.4"></span>
			<?php esc_html_e( 'Add field', 'buddycommunity' ); ?>
		</a>
	</div>

	<hr class="wp-header-end" style="margin:0;border:0;height:0">

	<?php if ( 'saved' === $notice || 'deleted' === $notice || 'imported' === $notice ) : ?>
	<div class="bc-admin-notice bc-admin-notice--success" role="status">
		<div class="bc-admin-notice__body"><strong>
			<?php
			if ( 'imported' === $notice ) {
				printf(
					/* translators: 1: created count, 2: updated count */
					esc_html__( 'Import finished — %1$d created, %2$d updated.', 'buddycommunity' ),
					isset( $_GET['created'] ) ? absint( $_GET['created'] ) : 0, // phpcs:ignore WordPress.Security.NonceVerification.Recommended
					isset( $_GET['updated'] ) ? absint( $_GET['updated'] ) : 0  // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				);
			} elseif ( 'deleted' === $notice ) {
				esc_html_e( 'Field deleted.', 'buddycommunity' );
			} else {
				esc_html_e( 'Saved.', 'buddycommunity' );
			}
			?>
		</strong></div>
		<button type="button" class="bc-admin-notice__close" onclick="this.closest('.bc-admin-notice').remove()" aria-label="<?php esc_attr_e( 'Dismiss', 'buddycommunity' ); ?>">&times;</button>
	</div>
	<?php endif; ?>

	<?php if ( $error ) : ?>
	<div class="bc-admin-notice bc-admin-notice--error" role="alert">
		<div class="bc-admin-notice__body"><strong><?php echo esc_html( $error ); ?></strong></div>
		<button type="button" class="bc-admin-notice__close" onclick="this.closest('.bc-admin-notice').remove()" aria-label="<?php esc_attr_e( 'Dismiss', 'buddycommunity' ); ?>">&times;</button>
	</div>
	<?php endif; ?>

	<div class="bc-admin-grid bc-admin-grid--2col">
	<div style="display:flex;flex-direction:column;gap:16px">

		<?php if ( $bc_pf_form_open ) : ?>
		<!-- ── Add / edit form ─────────────────────────────────────────────── -->
		<div class="bc-settings-section">
			<h2 class="bc-settings-section__title">
				<span class="dashicons dashicons-<?php echo $editing ? 'edit' : 'plus-alt2'; ?>" style="font-size:14px;width:14px;height:14px;line-height:1.2;color:var(--bc-a-primary)"></span>
				<?php $editing ? esc_html_e( 'Edit field', 'buddycommunity' ) : esc_html_e( 'New field', 'buddycommunity' ); ?>
				<a href="<?php echo esc_url( add_query_arg( 'page', 'bc-profile-fields', admin_url( 'admin.php' ) ) ); ?>" style="margin-left:auto;font-size:12px"><?php esc_html_e( '← Back to list', 'buddycommunity' ); ?></a>
			</h2>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="padding:16px 20px">
				<input type="hidden" name="action" value="bc_pf_save">
				<input type="hidden" name="field_id" value="<?php echo (int) ( $editing->id ?? 0 ); ?>">
				<?php wp_nonce_field( $this->nonce() ); ?>

				<table class="form-table" role="presentation"><tbody>
					<tr>
						<th scope="row"><label for="pf_name"><?php esc_html_e( 'Name', 'buddycommunity' ); ?></label></th>
						<td>
							<input id="pf_name" name="pf_name" type="text" class="regular-text" required value="<?php echo esc_attr( $editing->name ?? '' ); ?>">
							<p class="description"><?php esc_html_e( 'Shown as the label on forms and profiles.', 'buddycommunity' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="pf_type"><?php esc_html_e( 'Type', 'buddycommunity' ); ?></label></th>
						<td>
							<select id="pf_type" name="pf_type">
								<?php foreach ( $types as $bc_t_id => $bc_t ) : ?>
									<option value="<?php echo esc_attr( $bc_t_id ); ?>" data-has-options="<?php echo empty( $bc_t['has_options'] ) ? '0' : '1'; ?>" <?php selected( $editing->type ?? 'text', $bc_t_id ); ?>>
										<?php echo esc_html( $bc_t['label'] ); ?>
									</option>
								<?php endforeach; ?>
							</select>
							<?php if ( $editing ) : ?>
								<p class="description"><?php esc_html_e( 'Changing the type of a field members already filled in may reformat their stored values.', 'buddycommunity' ); ?></p>
							<?php endif; ?>
						</td>
					</tr>
					<tr id="pf_options_row" hidden>
						<th scope="row"><label for="pf_options"><?php esc_html_e( 'Choices', 'buddycommunity' ); ?></label></th>
						<td>
							<textarea id="pf_options" name="pf_options" rows="4" class="regular-text" placeholder="<?php esc_attr_e( "One choice per line", 'buddycommunity' ); ?>"><?php echo esc_textarea( implode( "\n", $editing->options ?? [] ) ); ?></textarea>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="pf_group"><?php esc_html_e( 'Group', 'buddycommunity' ); ?></label></th>
						<td>
							<input id="pf_group" name="pf_group" type="text" class="regular-text" list="pf_group_list" value="<?php echo esc_attr( $editing->field_group ?? 'general' ); ?>">
							<datalist id="pf_group_list">
								<?php foreach ( array_unique( array_merge( [ 'general', 'personal', 'social', 'professional', 'gaming' ], array_keys( $bc_pf_groups ) ) ) as $bc_g ) : ?>
									<option value="<?php echo esc_attr( $bc_g ); ?>"></option>
								<?php endforeach; ?>
							</datalist>
							<p class="description"><?php esc_html_e( 'Fields are shown under group headings. Type a new key to create a group.', 'buddycommunity' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Show on', 'buddycommunity' ); ?></th>
						<td><fieldset class="bc-check-stack">
							<?php
							$bc_pf_current_placements = $editing->placements ?? [ 'edit', 'public' ];
							foreach ( $bc_pf_placements as $bc_p_key => $bc_p_label ) :
							?>
								<label class="bc-check"><input type="checkbox" name="pf_placements[]" value="<?php echo esc_attr( $bc_p_key ); ?>" <?php checked( in_array( $bc_p_key, $bc_pf_current_placements, true ) ); ?>> <?php echo esc_html( $bc_p_label ); ?></label>
							<?php endforeach; ?>
							<p class="description"><?php esc_html_e( 'Untick everything for an admin-only field (stored, but never shown to members).', 'buddycommunity' ); ?></p>
						</fieldset></td>
					</tr>
					<tr>
						<th scope="row"><label for="pf_privacy"><?php esc_html_e( 'Default visibility', 'buddycommunity' ); ?></label></th>
						<td>
							<select id="pf_privacy" name="pf_privacy">
								<?php foreach ( \BuddyCommunity\Modules\Profile\Fields\FieldRepository::PRIVACY_LEVELS as $bc_lvl ) : ?>
									<option value="<?php echo esc_attr( $bc_lvl ); ?>" <?php selected( $editing->privacy ?? get_option( 'bc_pf_default_privacy', 'public' ), $bc_lvl ); ?>>
										<?php echo esc_html( $engine->privacy_label( $bc_lvl ) ); ?>
									</option>
								<?php endforeach; ?>
							</select>
							<label style="margin-left:14px"><input type="checkbox" name="pf_member_privacy" value="1" <?php checked( ! empty( $editing->member_privacy ) ); ?>> <?php esc_html_e( 'Members may change this for themselves', 'buddycommunity' ); ?></label>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Required', 'buddycommunity' ); ?></th>
						<td>
							<label><input type="checkbox" name="pf_required" value="1" <?php checked( ! empty( $editing->is_required ) ); ?>> <?php esc_html_e( 'This field is required', 'buddycommunity' ); ?></label>
							<select name="pf_required_scope" style="margin-left:10px">
								<option value="always"   <?php selected( $bc_pf_edit_set['required_scope'] ?? 'always', 'always' ); ?>><?php esc_html_e( 'Everywhere', 'buddycommunity' ); ?></option>
								<option value="register" <?php selected( $bc_pf_edit_set['required_scope'] ?? '', 'register' ); ?>><?php esc_html_e( 'Only during registration', 'buddycommunity' ); ?></option>
							</select>
						</td>
					</tr>
				</tbody></table>

				<details <?php echo ( '' !== (string) ( $bc_pf_edit_set['regex'] ?? '' ) || ! empty( $bc_pf_edit_set['unique'] ) || ! empty( $bc_pf_edit_set['min_length'] ) || ! empty( $bc_pf_edit_set['max_length'] ) ) ? 'open' : ''; ?>>
					<summary style="cursor:pointer;font-weight:600;padding:6px 0"><?php esc_html_e( 'Advanced — placeholder, default, validation', 'buddycommunity' ); ?></summary>
					<table class="form-table" role="presentation"><tbody>
						<tr>
							<th scope="row"><label for="pf_placeholder"><?php esc_html_e( 'Placeholder', 'buddycommunity' ); ?></label></th>
							<td><input id="pf_placeholder" name="pf_placeholder" type="text" class="regular-text" value="<?php echo esc_attr( $bc_pf_edit_set['placeholder'] ?? '' ); ?>"></td>
						</tr>
						<tr>
							<th scope="row"><label for="pf_default"><?php esc_html_e( 'Default value', 'buddycommunity' ); ?></label></th>
							<td><input id="pf_default" name="pf_default" type="text" class="regular-text" value="<?php echo esc_attr( $bc_pf_edit_set['default'] ?? '' ); ?>"></td>
						</tr>
						<tr>
							<th scope="row"><label for="pf_description"><?php esc_html_e( 'Help text', 'buddycommunity' ); ?></label></th>
							<td><textarea id="pf_description" name="pf_description" rows="2" class="regular-text"><?php echo esc_textarea( $editing->description ?? '' ); ?></textarea></td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Length', 'buddycommunity' ); ?></th>
							<td>
								<input name="pf_min_length" type="number" min="0" class="small-text" value="<?php echo (int) ( $bc_pf_edit_set['min_length'] ?? 0 ); ?>"> <?php esc_html_e( 'min', 'buddycommunity' ); ?>
								&nbsp; <input name="pf_max_length" type="number" min="0" class="small-text" value="<?php echo (int) ( $bc_pf_edit_set['max_length'] ?? 0 ); ?>"> <?php esc_html_e( 'max (0 = no limit)', 'buddycommunity' ); ?>
							</td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Number range', 'buddycommunity' ); ?></th>
							<td>
								<input name="pf_min" type="number" step="any" class="small-text" value="<?php echo esc_attr( $bc_pf_edit_set['min'] ?? '' ); ?>"> <?php esc_html_e( 'min', 'buddycommunity' ); ?>
								&nbsp; <input name="pf_max" type="number" step="any" class="small-text" value="<?php echo esc_attr( $bc_pf_edit_set['max'] ?? '' ); ?>"> <?php esc_html_e( 'max', 'buddycommunity' ); ?>
								<p class="description"><?php esc_html_e( 'Number fields only.', 'buddycommunity' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="pf_regex"><?php esc_html_e( 'Pattern (regex)', 'buddycommunity' ); ?></label></th>
							<td>
								<input id="pf_regex" name="pf_regex" type="text" class="regular-text" style="font-family:monospace" value="<?php echo esc_attr( $bc_pf_edit_set['regex'] ?? '' ); ?>" placeholder="^[A-Za-z0-9_]+$">
								<label style="margin-left:10px"><input type="checkbox" name="pf_unique" value="1" <?php checked( ! empty( $bc_pf_edit_set['unique'] ) ); ?>> <?php esc_html_e( 'Value must be unique per member', 'buddycommunity' ); ?></label>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="pf_slug"><?php esc_html_e( 'Slug', 'buddycommunity' ); ?></label></th>
							<td>
								<input id="pf_slug" name="pf_slug" type="text" class="regular-text" style="font-family:monospace" value="<?php echo esc_attr( $editing->slug ?? '' ); ?>" placeholder="<?php esc_attr_e( 'auto from name', 'buddycommunity' ); ?>">
								<p class="description"><?php esc_html_e( 'Stable identifier used by import/export and developers. Leave empty to derive from the name.', 'buddycommunity' ); ?></p>
							</td>
						</tr>
					</tbody></table>
				</details>

				<p style="padding-top:10px">
					<input type="hidden" name="pf_enabled" value="<?php echo isset( $editing->is_enabled ) && ! $editing->is_enabled ? '0' : '1'; ?>">
					<button type="submit" class="button button-primary"><?php $editing ? esc_html_e( 'Save field', 'buddycommunity' ) : esc_html_e( 'Create field', 'buddycommunity' ); ?></button>
				</p>
			</form>
		</div>

		<?php else : ?>
		<!-- ── Field list ──────────────────────────────────────────────────── -->
		<div class="bc-settings-section">
			<h2 class="bc-settings-section__title">
				<span class="dashicons dashicons-list-view" style="font-size:14px;width:14px;height:14px;line-height:1.2;color:var(--bc-a-primary)"></span>
				<?php esc_html_e( 'Fields', 'buddycommunity' ); ?>
				<input type="search" id="bc-pf-search" placeholder="<?php esc_attr_e( 'Filter fields…', 'buddycommunity' ); ?>" style="margin-left:auto;font-size:12px;padding:3px 10px;border-radius:6px;border:1px solid var(--bc-a-border)">
			</h2>
			<div style="padding:12px 20px 16px">
				<p style="font-size:13px;color:var(--bc-a-text-2);margin:4px 0 12px">
					<?php esc_html_e( 'Drag rows to reorder. Built-in identity fields (name, bio, website, social links) always appear first on the profile and are managed by the profile itself.', 'buddycommunity' ); ?>
				</p>

				<?php if ( ! $fields ) : ?>
					<p style="font-size:13px;color:var(--bc-a-text-2)"><?php esc_html_e( 'No custom fields yet — click "Add field" to create your first one.', 'buddycommunity' ); ?></p>
				<?php endif; ?>

				<div id="bc-pf-list">
				<?php foreach ( $bc_pf_groups as $bc_group => $bc_group_fields ) : ?>
					<h3 class="bc-module-group-title"><?php echo esc_html( $engine->group_label( (string) $bc_group ) ); ?></h3>
					<?php foreach ( $bc_group_fields as $bc_f ) : ?>
					<div class="bc-pf-row" draggable="true" data-field-id="<?php echo (int) $bc_f->id; ?>" data-search="<?php echo esc_attr( strtolower( $bc_f->name . ' ' . $bc_f->slug . ' ' . $bc_f->type . ' ' . $bc_f->field_group ) ); ?>">
						<span class="bc-pf-row__grip dashicons dashicons-menu" title="<?php esc_attr_e( 'Drag to reorder', 'buddycommunity' ); ?>"></span>
						<span class="bc-pf-row__name">
							<strong><?php echo esc_html( $bc_f->name ); ?></strong>
							<code style="font-size:11px"><?php echo esc_html( $bc_f->slug ); ?></code>
						</span>
						<span class="bc-pf-row__meta">
							<span class="bc-pill bc-pill--primary"><?php echo esc_html( $types[ $bc_f->type ]['label'] ?? $bc_f->type ); ?></span>
							<?php if ( $bc_f->is_required ) : ?><span class="bc-pill bc-pill--warning"><?php esc_html_e( 'Required', 'buddycommunity' ); ?></span><?php endif; ?>
							<span class="bc-pill bc-pill--neutral"><?php echo esc_html( $engine->privacy_label( $bc_f->privacy ) ); ?></span>
							<?php foreach ( $bc_f->placements as $bc_p ) : ?>
								<span class="bc-pill bc-pill--neutral" style="opacity:.75"><?php echo esc_html( $bc_pf_placements[ $bc_p ] ?? $bc_p ); ?></span>
							<?php endforeach; ?>
							<?php if ( ! $bc_f->is_enabled ) : ?><span class="bc-pill bc-pill--warning"><?php esc_html_e( 'Disabled', 'buddycommunity' ); ?></span><?php endif; ?>
						</span>
						<span class="bc-pf-row__actions">
							<a class="bc-pf-iconbtn"
							   href="<?php echo esc_url( add_query_arg( [ 'page' => 'bc-profile-fields', 'edit' => (int) $bc_f->id ], admin_url( 'admin.php' ) ) ); ?>"
							   title="<?php esc_attr_e( 'Edit', 'buddycommunity' ); ?>" aria-label="<?php esc_attr_e( 'Edit field', 'buddycommunity' ); ?>">
								<span class="dashicons dashicons-edit" aria-hidden="true"></span>
							</a>
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline">
								<input type="hidden" name="action" value="bc_pf_toggle"><input type="hidden" name="field_id" value="<?php echo (int) $bc_f->id; ?>">
								<?php wp_nonce_field( $this->nonce() ); ?>
								<button type="submit" class="bc-pf-iconbtn"
									title="<?php $bc_f->is_enabled ? esc_attr_e( 'Disable', 'buddycommunity' ) : esc_attr_e( 'Enable', 'buddycommunity' ); ?>"
									aria-label="<?php $bc_f->is_enabled ? esc_attr_e( 'Disable field', 'buddycommunity' ) : esc_attr_e( 'Enable field', 'buddycommunity' ); ?>">
									<span class="dashicons dashicons-<?php echo $bc_f->is_enabled ? 'hidden' : 'visibility'; ?>" aria-hidden="true"></span>
								</button>
							</form>
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline"
								onsubmit="return confirm('<?php echo esc_js( sprintf(
									/* translators: %d = number of members with a stored value */
									__( 'Delete this field? %d member value(s) will be permanently removed.', 'buddycommunity' ),
									$this->value_count( (int) $bc_f->id )
								) ); ?>');">
								<input type="hidden" name="action" value="bc_pf_delete"><input type="hidden" name="field_id" value="<?php echo (int) $bc_f->id; ?>">
								<?php wp_nonce_field( $this->nonce() ); ?>
								<button type="submit" class="bc-pf-iconbtn bc-pf-iconbtn--danger"
									title="<?php esc_attr_e( 'Delete', 'buddycommunity' ); ?>" aria-label="<?php esc_attr_e( 'Delete field', 'buddycommunity' ); ?>">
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
				<span class="dashicons dashicons-visibility" style="font-size:14px;width:14px;height:14px;line-height:1.2;color:var(--bc-a-primary)"></span>
				<?php esc_html_e( 'Form preview', 'buddycommunity' ); ?>
			</h2>
			<div style="padding:16px 20px" class="bc-pf-preview">
				<p style="font-size:12px;color:var(--bc-a-text-3);margin:0 0 12px"><?php esc_html_e( 'How the enabled fields render on the profile edit form (inputs are inactive here).', 'buddycommunity' ); ?></p>
				<?php foreach ( $engine->group_fields( array_filter( $fields, static fn( $f ) => $f->is_enabled ) ) as $bc_group => $bc_group_fields ) : ?>
					<h4 style="margin:14px 0 8px;font-size:12px;text-transform:uppercase;letter-spacing:.06em;color:var(--bc-a-text-3)"><?php echo esc_html( $engine->group_label( (string) $bc_group ) ); ?></h4>
					<?php foreach ( $bc_group_fields as $bc_f ) : ?>
						<?php echo $engine->renderer->input( $bc_f, 'plain', (string) ( $bc_f->settings['default'] ?? '' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					<?php endforeach; ?>
				<?php endforeach; ?>
			</div>
		</div>
		<?php endif; ?>
		<?php endif; // form vs list ?>

	</div>

	<!-- ── Sidebar: settings + import/export ─────────────────────────────── -->
	<div style="display:flex;flex-direction:column;gap:16px">

		<div class="bc-settings-section">
			<h2 class="bc-settings-section__title">
				<span class="dashicons dashicons-admin-settings" style="font-size:14px;width:14px;height:14px;line-height:1.2;color:var(--bc-a-primary)"></span>
				<?php esc_html_e( 'Settings', 'buddycommunity' ); ?>
			</h2>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="padding:14px 20px">
				<input type="hidden" name="action" value="bc_pf_settings">
				<?php wp_nonce_field( $this->nonce() ); ?>
				<p style="margin:0 0 6px"><label for="pf_default_privacy" style="font-weight:600;font-size:13px"><?php esc_html_e( 'Default visibility for new fields', 'buddycommunity' ); ?></label></p>
				<select id="pf_default_privacy" name="pf_default_privacy">
					<?php foreach ( \BuddyCommunity\Modules\Profile\Fields\FieldRepository::PRIVACY_LEVELS as $bc_lvl ) : ?>
						<option value="<?php echo esc_attr( $bc_lvl ); ?>" <?php selected( get_option( 'bc_pf_default_privacy', 'public' ), $bc_lvl ); ?>><?php echo esc_html( $engine->privacy_label( $bc_lvl ) ); ?></option>
					<?php endforeach; ?>
				</select>
				<p style="margin:14px 0 0"><label><input type="checkbox" name="pf_member_privacy_enabled" value="1" <?php checked( (bool) get_option( 'bc_pf_member_privacy_enabled', true ) ); ?>>
					<?php esc_html_e( 'Let members set their own visibility on eligible fields', 'buddycommunity' ); ?></label></p>
				<p style="margin-top:14px"><button type="submit" class="button button-primary"><?php esc_html_e( 'Save settings', 'buddycommunity' ); ?></button></p>
			</form>
		</div>

		<div class="bc-settings-section">
			<h2 class="bc-settings-section__title">
				<span class="dashicons dashicons-migrate" style="font-size:14px;width:14px;height:14px;line-height:1.2;color:var(--bc-a-primary)"></span>
				<?php esc_html_e( 'Import / Export', 'buddycommunity' ); ?>
			</h2>
			<div style="padding:14px 20px">
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin-bottom:14px">
					<input type="hidden" name="action" value="bc_pf_export">
					<?php wp_nonce_field( $this->nonce() ); ?>
					<button type="submit" class="bc-action-btn bc-action-btn--ghost" style="font-size:12px"><?php esc_html_e( 'Download definitions (JSON)', 'buddycommunity' ); ?></button>
				</form>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="bc-pf-import-form">
					<input type="hidden" name="action" value="bc_pf_import">
					<?php wp_nonce_field( $this->nonce() ); ?>
					<textarea name="pf_import_json" id="bc-pf-import-json" rows="6" style="width:100%;font-family:monospace;font-size:11px"
						placeholder='[{"name":"City","slug":"city","type":"text","placements":["edit","public"],"privacy":"public"}]'></textarea>
					<p id="bc-pf-import-hint" style="display:none;margin:6px 0 0;font-size:11px;color:#d63638" role="alert"></p>
					<p style="margin:8px 0 0;font-size:11px;line-height:1.5;color:var(--bc-a-text-3)">
						<?php esc_html_e( 'Paste a JSON export (from "Download definitions" on any site). Matching slugs are updated, new slugs created. Member values are never touched.', 'buddycommunity' ); ?>
					</p>
					<p style="margin:10px 0 0">
						<button type="submit" class="button button-primary"><?php esc_html_e( 'Import fields', 'buddycommunity' ); ?></button>
					</p>
					<details style="margin-top:8px">
						<summary style="cursor:pointer;font-size:11px;color:var(--bc-a-text-3)"><?php esc_html_e( 'Show a minimal example', 'buddycommunity' ); ?></summary>
						<pre style="font-size:10px;background:var(--bc-a-bg);padding:8px;border-radius:6px;overflow:auto;margin:6px 0 0">[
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
				<script>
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
							msg = <?php echo wp_json_encode( __( 'Paste the JSON export first — the box is empty.', 'buddycommunity' ) ); ?>;
						} else {
							try {
								var parsed = JSON.parse( raw );
								var list   = Array.isArray( parsed ) ? parsed : [ parsed ];
								if ( ! list.length || typeof list[0] !== 'object' ) {
									msg = <?php echo wp_json_encode( __( 'The JSON must be a list of field objects.', 'buddycommunity' ) ); ?>;
								}
							} catch ( err ) {
								msg = <?php echo wp_json_encode( __( 'Invalid JSON: ', 'buddycommunity' ) ); ?> + err.message;
							}
						}
						if ( msg ) {
							e.preventDefault();
							hint.textContent = msg;
							hint.style.display = '';
						}
					} );
				} )();
				</script>
			</div>
		</div>

	</div>
	</div><!-- /grid -->

	<style>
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
	</style>

	<script>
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
			body.append( 'action', 'bc_pf_reorder' );
			body.append( 'nonce', '<?php echo esc_js( $bc_pf_nonce ); ?>' );
			order.forEach( function ( id ) { body.append( 'order[]', id ); } );
			fetch( '<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>', {
				method: 'POST',
				credentials: 'same-origin',
				headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
				body: body.toString()
			} );
		} );
	} )();
	</script>

</div>
