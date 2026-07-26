<?php
/**
 * Admin view: Types — member types and group types (Pro).
 *
 * @package BuddyCommunity
 */

if ( ! defined( 'ABSPATH' ) ) exit;
if ( ! current_user_can( 'manage_options' ) ) wp_die( esc_html__( 'Access denied.', 'buddycommunity' ) );
if ( ! bc_is_pro() ) wp_die( esc_html__( 'This page requires BuddyCommunity Pro.', 'buddycommunity' ) );

use BuddyCommunity\Modules\MemberTypes\MemberTypeRepository;
use BuddyCommunity\Modules\GroupTypes\GroupTypeRepository;

$valid_tabs = [ 'member-types', 'group-types' ];
$active_tab = isset( $_GET['tab'] ) && in_array( $_GET['tab'], $valid_tabs, true )
	? sanitize_key( $_GET['tab'] )
	: 'member-types';

$tab_url = fn( string $tab ) => add_query_arg( [ 'page' => 'bc-types', 'tab' => $tab ], admin_url( 'admin.php' ) );

$member_repo = new MemberTypeRepository();
$group_repo  = new GroupTypeRepository();

$member_types = $member_repo->all();
$group_types  = $group_repo->all();

$rest_url = esc_url( rest_url( 'buddycommunity/v1' ) );
$nonce    = wp_create_nonce( 'wp_rest' );
?>
<div class="wrap bc-admin-wrap">

	<!-- Page header -->
	<div class="bc-page-header">
		<div class="bc-page-header__left">
			<div class="bc-page-header__icon">
				<span class="dashicons dashicons-tag"></span>
			</div>
			<div>
				<h1 class="bc-page-header__title"><?php esc_html_e( 'Types', 'buddycommunity' ); ?></h1>
				<p class="bc-page-header__subtitle"><?php esc_html_e( 'Manage member types and group types', 'buddycommunity' ); ?></p>
			</div>
		</div>
	</div>

	<!-- Tab nav -->
	<nav class="bc-tab-nav bc-mb-24">
		<a href="<?php echo esc_url( $tab_url( 'member-types' ) ); ?>"
		   class="bc-tab-nav__link <?php echo $active_tab === 'member-types' ? 'bc-tab-nav__link--active' : ''; ?>">
			<?php esc_html_e( 'Member Types', 'buddycommunity' ); ?>
		</a>
		<a href="<?php echo esc_url( $tab_url( 'group-types' ) ); ?>"
		   class="bc-tab-nav__link <?php echo $active_tab === 'group-types' ? 'bc-tab-nav__link--active' : ''; ?>">
			<?php esc_html_e( 'Group Types', 'buddycommunity' ); ?>
		</a>
	</nav>

	<!-- ── MEMBER TYPES tab ──────────────────────────────────────────────── -->
	<?php if ( $active_tab === 'member-types' ) : ?>

	<div class="bc-types-layout bc-grid-split">

		<!-- List -->
		<div class="bc-card bc-card--flush">
			<div class="bc-panel-head">
				<h2 class="bc-panel-title"><?php esc_html_e( 'Member Types', 'buddycommunity' ); ?>
					<span class="bc-pill bc-pill--primary bc-text-11 bc-ml-6 bc-valign-mid"><?php echo count( $member_types ); ?></span>
				</h2>
			</div>

			<?php if ( empty( $member_types ) ) : ?>
			<p class="bc-empty-note">
				<?php esc_html_e( 'No member types yet. Add one using the form.', 'buddycommunity' ); ?>
			</p>
			<?php else : ?>
			<table class="widefat bc-types-table bc-card--bare">
				<thead>
					<tr>
						<th class="bc-th-eyebrow"><?php esc_html_e( 'Type', 'buddycommunity' ); ?></th>
						<th class="bc-th-eyebrow"><?php esc_html_e( 'Slug', 'buddycommunity' ); ?></th>
						<th class="bc-th-eyebrow"><?php esc_html_e( 'Order', 'buddycommunity' ); ?></th>
						<th class="bc-cell-tight"></th>
					</tr>
				</thead>
				<tbody id="bc-mt-list">
				<?php foreach ( $member_types as $mt ) : ?>
					<tr id="bc-mt-row-<?php echo (int) $mt->id; ?>">
						<td class="bc-cell-roomy">
							<span class="bc-inline-row bc-nowrap-row">
								<span style="width:12px;height:12px;border-radius:50%;background:<?php echo esc_attr( $mt->color ); ?>;flex-shrink:0"></span>
								<?php if ( $mt->icon ) : ?>
									<span class="bc-text-16"><?php echo esc_html( $mt->icon ); ?></span>
								<?php endif; ?>
								<strong><?php echo esc_html( $mt->name ); ?></strong>
							</span>
							<?php if ( $mt->description ) : ?>
								<p class="bc-mt-2 bc-text-faint--sm"><?php echo esc_html( $mt->description ); ?></p>
							<?php endif; ?>
						</td>
						<td class="bc-cell-roomy">
							<code class="bc-chip-inline"><?php echo esc_html( $mt->slug ); ?></code>
						</td>
						<td class="bc-cell-roomy bc-cell-dim"><?php echo (int) $mt->sort_order; ?></td>
						<td class="bc-cell-roomy bc-cell-actions">
							<button class="button button-small bc-mt-edit-btn bc-mr-4"
								data-id="<?php echo (int) $mt->id; ?>"
								data-name="<?php echo esc_attr( $mt->name ); ?>"
								data-description="<?php echo esc_attr( $mt->description ?? '' ); ?>"
								data-color="<?php echo esc_attr( $mt->color ); ?>"
								data-icon="<?php echo esc_attr( $mt->icon ); ?>"
								data-sort="<?php echo (int) $mt->sort_order; ?>">
								<?php esc_html_e( 'Edit', 'buddycommunity' ); ?>
							</button>
							<button class="button button-small bc-mt-delete-btn bc-btn--danger-ghost" data-id="<?php echo (int) $mt->id; ?>" data-name="<?php echo esc_attr( $mt->name ); ?>">
								<?php esc_html_e( 'Delete', 'buddycommunity' ); ?>
							</button>
						</td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
			<?php endif; ?>
		</div>

		<!-- Add / Edit form -->
		<div class="bc-card bc-pad-24" id="bc-mt-form-card">
			<h3 class="bc-panel-title bc-mb-20" id="bc-mt-form-title"><?php esc_html_e( 'Add Member Type', 'buddycommunity' ); ?></h3>

			<input type="hidden" id="bc-mt-edit-id" value="">

			<div class="bc-mb-16">
				<label class="bc-field__label" for="bc-mt-name"><?php esc_html_e( 'Name', 'buddycommunity' ); ?> <span class="bc-text-error">*</span></label>
				<input type="text" id="bc-mt-name" class="regular-text bc-w-full" placeholder="<?php esc_attr_e( 'e.g. Student', 'buddycommunity' ); ?>">
			</div>

			<div class="bc-mb-16">
				<label class="bc-field__label" for="bc-mt-description"><?php esc_html_e( 'Description', 'buddycommunity' ); ?></label>
				<textarea class="bc-w-full bc-resize-y" id="bc-mt-description" rows="2" placeholder="<?php esc_attr_e( 'Optional short description', 'buddycommunity' ); ?>"></textarea>
			</div>

			<div class="bc-grid-2 bc-mb-16">
				<div>
					<label class="bc-field__label" for="bc-mt-color"><?php esc_html_e( 'Color', 'buddycommunity' ); ?></label>
					<input class="bc-field__color" type="color" id="bc-mt-color" value="#6366f1">
				</div>
				<div>
					<label class="bc-field__label" for="bc-mt-icon"><?php esc_html_e( 'Icon (emoji)', 'buddycommunity' ); ?></label>
					<input class="bc-w-full" type="text" id="bc-mt-icon" placeholder="🎓" maxlength="4">
				</div>
			</div>

			<div class="bc-mb-20">
				<label class="bc-field__label" for="bc-mt-sort"><?php esc_html_e( 'Sort Order', 'buddycommunity' ); ?></label>
				<input type="number" id="bc-mt-sort" value="0" min="0" class="small-text">
				<p class="bc-mt-4 bc-text-faint--sm"><?php esc_html_e( 'Lower numbers appear first.', 'buddycommunity' ); ?></p>
			</div>

			<div class="bc-row-8">
				<button id="bc-mt-save-btn" class="button button-primary"><?php esc_html_e( 'Save Type', 'buddycommunity' ); ?></button>
				<button id="bc-mt-cancel-btn" class="button" style="display:none"><?php esc_html_e( 'Cancel', 'buddycommunity' ); ?></button>
			</div>

			<div id="bc-mt-notice" style="margin-top:12px;display:none"></div>
		</div>

	</div><!-- /.bc-types-layout -->

	<!-- Member type assignment panel -->
	<?php if ( ! empty( $member_types ) ) : ?>
	<div class="bc-card bc-pad-24 bc-mt-24">
		<h3 class="bc-panel-title bc-mb-4"><?php esc_html_e( 'Assign Type to a Member', 'buddycommunity' ); ?></h3>
		<p class="bc-card-desc bc-card-desc--xl"><?php esc_html_e( 'Search for a member, then add or remove their types.', 'buddycommunity' ); ?></p>

		<div class="bc-grid-search">
			<input type="text" id="bc-mt-user-search" placeholder="<?php esc_attr_e( 'Search by name, username or email…', 'buddycommunity' ); ?>" class="regular-text bc-w-full">
			<button id="bc-mt-user-search-btn" class="button"><?php esc_html_e( 'Search', 'buddycommunity' ); ?></button>
		</div>

		<div id="bc-mt-user-results" style="display:none">
			<!-- Populated by JS -->
		</div>
	</div>
	<?php endif; ?>

	<?php endif; /* member-types tab */ ?>

	<!-- ── GROUP TYPES tab ──────────────────────────────────────────────── -->
	<?php if ( $active_tab === 'group-types' ) : ?>

	<div class="bc-types-layout bc-grid-split">

		<!-- List -->
		<div class="bc-card bc-card--flush">
			<div class="bc-panel-head">
				<h2 class="bc-panel-title"><?php esc_html_e( 'Group Types', 'buddycommunity' ); ?>
					<span class="bc-pill bc-pill--primary bc-text-11 bc-ml-6 bc-valign-mid"><?php echo count( $group_types ); ?></span>
				</h2>
			</div>

			<?php if ( empty( $group_types ) ) : ?>
			<p class="bc-empty-note">
				<?php esc_html_e( 'No group types yet. Add one using the form.', 'buddycommunity' ); ?>
			</p>
			<?php else : ?>
			<table class="widefat bc-types-table bc-card--bare">
				<thead>
					<tr>
						<th class="bc-th-eyebrow"><?php esc_html_e( 'Type', 'buddycommunity' ); ?></th>
						<th class="bc-th-eyebrow"><?php esc_html_e( 'Slug', 'buddycommunity' ); ?></th>
						<th class="bc-th-eyebrow"><?php esc_html_e( 'Groups', 'buddycommunity' ); ?></th>
						<th class="bc-cell-tight"></th>
					</tr>
				</thead>
				<tbody id="bc-gt-list">
				<?php foreach ( $group_types as $gt ) : ?>
					<tr id="bc-gt-row-<?php echo (int) $gt->id; ?>">
						<td class="bc-cell-roomy">
							<span class="bc-inline-row bc-nowrap-row">
								<span style="width:12px;height:12px;border-radius:50%;background:<?php echo esc_attr( $gt->color ); ?>;flex-shrink:0"></span>
								<?php if ( $gt->icon ) : ?>
									<span class="bc-text-16"><?php echo esc_html( $gt->icon ); ?></span>
								<?php endif; ?>
								<strong><?php echo esc_html( $gt->name ); ?></strong>
							</span>
							<?php if ( $gt->description ) : ?>
								<p class="bc-mt-2 bc-text-faint--sm"><?php echo esc_html( $gt->description ); ?></p>
							<?php endif; ?>
						</td>
						<td class="bc-cell-roomy">
							<code class="bc-chip-inline"><?php echo esc_html( $gt->slug ); ?></code>
						</td>
						<td class="bc-cell-roomy bc-cell-dim">
							<?php echo (int) $group_repo->count_groups( (int) $gt->id ); ?>
						</td>
						<td class="bc-cell-roomy bc-cell-actions">
							<button class="button button-small bc-gt-edit-btn bc-mr-4"
								data-id="<?php echo (int) $gt->id; ?>"
								data-name="<?php echo esc_attr( $gt->name ); ?>"
								data-description="<?php echo esc_attr( $gt->description ?? '' ); ?>"
								data-color="<?php echo esc_attr( $gt->color ); ?>"
								data-icon="<?php echo esc_attr( $gt->icon ); ?>"
								data-sort="<?php echo (int) $gt->sort_order; ?>">
								<?php esc_html_e( 'Edit', 'buddycommunity' ); ?>
							</button>
							<button class="button button-small bc-gt-delete-btn bc-btn--danger-ghost" data-id="<?php echo (int) $gt->id; ?>" data-name="<?php echo esc_attr( $gt->name ); ?>">
								<?php esc_html_e( 'Delete', 'buddycommunity' ); ?>
							</button>
						</td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
			<?php endif; ?>
		</div>

		<!-- Add / Edit form -->
		<div class="bc-card bc-pad-24" id="bc-gt-form-card">
			<h3 class="bc-panel-title bc-mb-20" id="bc-gt-form-title"><?php esc_html_e( 'Add Group Type', 'buddycommunity' ); ?></h3>

			<input type="hidden" id="bc-gt-edit-id" value="">

			<div class="bc-mb-16">
				<label class="bc-field__label" for="bc-gt-name"><?php esc_html_e( 'Name', 'buddycommunity' ); ?> <span class="bc-text-error">*</span></label>
				<input type="text" id="bc-gt-name" class="regular-text bc-w-full" placeholder="<?php esc_attr_e( 'e.g. Study Group', 'buddycommunity' ); ?>">
			</div>

			<div class="bc-mb-16">
				<label class="bc-field__label" for="bc-gt-description"><?php esc_html_e( 'Description', 'buddycommunity' ); ?></label>
				<textarea class="bc-w-full bc-resize-y" id="bc-gt-description" rows="2" placeholder="<?php esc_attr_e( 'Optional short description', 'buddycommunity' ); ?>"></textarea>
			</div>

			<div class="bc-grid-2 bc-mb-16">
				<div>
					<label class="bc-field__label" for="bc-gt-color"><?php esc_html_e( 'Color', 'buddycommunity' ); ?></label>
					<input class="bc-field__color" type="color" id="bc-gt-color" value="#10b981">
				</div>
				<div>
					<label class="bc-field__label" for="bc-gt-icon"><?php esc_html_e( 'Icon (emoji)', 'buddycommunity' ); ?></label>
					<input class="bc-w-full" type="text" id="bc-gt-icon" placeholder="📚" maxlength="4">
				</div>
			</div>

			<div class="bc-mb-20">
				<label class="bc-field__label" for="bc-gt-sort"><?php esc_html_e( 'Sort Order', 'buddycommunity' ); ?></label>
				<input type="number" id="bc-gt-sort" value="0" min="0" class="small-text">
				<p class="bc-mt-4 bc-text-faint--sm"><?php esc_html_e( 'Lower numbers appear first.', 'buddycommunity' ); ?></p>
			</div>

			<div class="bc-row-8">
				<button id="bc-gt-save-btn" class="button button-primary"><?php esc_html_e( 'Save Type', 'buddycommunity' ); ?></button>
				<button id="bc-gt-cancel-btn" class="button" style="display:none"><?php esc_html_e( 'Cancel', 'buddycommunity' ); ?></button>
			</div>

			<div id="bc-gt-notice" style="margin-top:12px;display:none"></div>
		</div>

	</div><!-- /.bc-types-layout -->

	<!-- Group type assignment panel -->
	<?php if ( ! empty( $group_types ) ) : ?>
	<div class="bc-card bc-pad-24 bc-mt-24">
		<h3 class="bc-panel-title bc-mb-4"><?php esc_html_e( 'Assign Type to a Group', 'buddycommunity' ); ?></h3>
		<p class="bc-card-desc bc-card-desc--xl"><?php esc_html_e( 'Search for a group, then set or clear its type.', 'buddycommunity' ); ?></p>

		<div class="bc-grid-search">
			<input type="text" id="bc-gt-group-search" placeholder="<?php esc_attr_e( 'Search by group name…', 'buddycommunity' ); ?>" class="regular-text bc-w-full">
			<button id="bc-gt-group-search-btn" class="button"><?php esc_html_e( 'Search', 'buddycommunity' ); ?></button>
		</div>

		<div id="bc-gt-group-results" style="display:none">
			<!-- Populated by JS -->
		</div>
	</div>
	<?php endif; ?>

	<?php endif; /* group-types tab */ ?>

</div><!-- /.wrap -->

<style>
.bc-tab-nav { display:flex; gap:0; border-bottom:2px solid var(--bc-a-border); }
.bc-tab-nav__link { display:inline-block; padding:10px 20px; font-size:13px; font-weight:500; color:var(--bc-a-text-2); text-decoration:none; border-bottom:2px solid transparent; margin-bottom:-2px; transition:color .15s,border-color .15s; }
.bc-tab-nav__link:hover { color:var(--bc-a-primary); }
.bc-tab-nav__link--active { color:var(--bc-a-primary); border-bottom-color:var(--bc-a-primary); font-weight:600; }
.bc-card { background:var(--bc-a-surface); border:1px solid var(--bc-a-border); border-radius:var(--bc-a-radius); box-shadow:var(--bc-a-shadow-xs); }
.bc-types-table tbody tr:hover { background:var(--bc-a-bg); }
.bc-types-table tbody tr { border-bottom:1px solid var(--bc-a-border); }
.bc-types-table tbody tr:last-child { border-bottom:none; }
.bc-notice-success { background:var(--bc-a-success-faint); color:var(--bc-a-success); border:1px solid #a7f3d0; border-radius:var(--bc-a-radius-sm); padding:10px 14px; font-size:13px; }
.bc-notice-error { background:var(--bc-a-error-faint); color:var(--bc-a-error); border:1px solid #fecaca; border-radius:var(--bc-a-radius-sm); padding:10px 14px; font-size:13px; }
</style>

<script>
(function() {
	const REST  = <?php echo wp_json_encode( $rest_url ); ?>;
	const NONCE = <?php echo wp_json_encode( $nonce ); ?>;

	async function apiFetch(path, method = 'GET', body = null) {
		const opts = {
			method,
			headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': NONCE },
		};
		if (body) opts.body = JSON.stringify(body);
		const res = await fetch(REST + path, opts);
		return res.json();
	}

	function showNotice(el, msg, type = 'success') {
		el.className = 'bc-notice-' + type;
		el.textContent = msg;
		el.style.display = 'block';
		setTimeout(() => { el.style.display = 'none'; }, 4000);
	}

	function removeRow(id, prefix) {
		const row = document.getElementById(prefix + id);
		if (row) row.remove();
	}

	// ── MEMBER TYPES ─────────────────────────────────────────────────────
	const mt = {
		saveBtn:   document.getElementById('bc-mt-save-btn'),
		cancelBtn: document.getElementById('bc-mt-cancel-btn'),
		editId:    document.getElementById('bc-mt-edit-id'),
		name:      document.getElementById('bc-mt-name'),
		desc:      document.getElementById('bc-mt-description'),
		color:     document.getElementById('bc-mt-color'),
		icon:      document.getElementById('bc-mt-icon'),
		sort:      document.getElementById('bc-mt-sort'),
		notice:    document.getElementById('bc-mt-notice'),
		title:     document.getElementById('bc-mt-form-title'),
	};

	if (mt.saveBtn) {
		// Populate form for editing.
		document.querySelectorAll('.bc-mt-edit-btn').forEach(btn => {
			btn.addEventListener('click', () => {
				mt.editId.value      = btn.dataset.id;
				mt.name.value        = btn.dataset.name;
				mt.desc.value        = btn.dataset.description;
				mt.color.value       = btn.dataset.color;
				mt.icon.value        = btn.dataset.icon;
				mt.sort.value        = btn.dataset.sort;
				mt.title.textContent = <?php echo wp_json_encode( __( 'Edit Member Type', 'buddycommunity' ) ); ?>;
				mt.saveBtn.textContent = <?php echo wp_json_encode( __( 'Update Type', 'buddycommunity' ) ); ?>;
				mt.cancelBtn.style.display = '';
				mt.name.focus();
			});
		});

		// Cancel edit → reset form.
		mt.cancelBtn.addEventListener('click', () => {
			mt.editId.value = '';
			mt.name.value = mt.desc.value = mt.icon.value = '';
			mt.color.value = '#6366f1';
			mt.sort.value = '0';
			mt.title.textContent = <?php echo wp_json_encode( __( 'Add Member Type', 'buddycommunity' ) ); ?>;
			mt.saveBtn.textContent = <?php echo wp_json_encode( __( 'Save Type', 'buddycommunity' ) ); ?>;
			mt.cancelBtn.style.display = 'none';
		});

		// Save (create or update).
		mt.saveBtn.addEventListener('click', async () => {
			const name = mt.name.value.trim();
			if (!name) { showNotice(mt.notice, <?php echo wp_json_encode( __( 'Name is required.', 'buddycommunity' ) ); ?>, 'error'); return; }

			const body = {
				name,
				description: mt.desc.value.trim(),
				color:       mt.color.value,
				icon:        mt.icon.value.trim(),
				sort_order:  parseInt(mt.sort.value, 10) || 0,
			};

			mt.saveBtn.disabled = true;
			const id = mt.editId.value;
			const result = id
				? await apiFetch('/member-types/' + id, 'POST', body)   // WP treats PUT & POST the same via EDITABLE
				: await apiFetch('/member-types', 'POST', body);

			mt.saveBtn.disabled = false;

			if (!result.success) {
				showNotice(mt.notice, result.message || <?php echo wp_json_encode( __( 'Something went wrong.', 'buddycommunity' ) ); ?>, 'error');
				return;
			}

			showNotice(mt.notice, id
				? <?php echo wp_json_encode( __( 'Type updated.', 'buddycommunity' ) ); ?>
				: <?php echo wp_json_encode( __( 'Type created.', 'buddycommunity' ) ); ?>
			);
			setTimeout(() => location.reload(), 1000);
		});

		// Delete.
		document.querySelectorAll('.bc-mt-delete-btn').forEach(btn => {
			btn.addEventListener('click', async () => {
				if (!confirm(<?php echo wp_json_encode( __( 'Delete this member type? This will remove it from all users.', 'buddycommunity' ) ); ?>)) return;
				const id = btn.dataset.id;
				btn.disabled = true;
				const result = await apiFetch('/member-types/' + id, 'DELETE');
				if (result.success) {
					removeRow(id, 'bc-mt-row-');
				} else {
					alert(result.message || <?php echo wp_json_encode( __( 'Delete failed.', 'buddycommunity' ) ); ?>);
					btn.disabled = false;
				}
			});
		});
	}

	// ── GROUP TYPES ──────────────────────────────────────────────────────
	const gt = {
		saveBtn:   document.getElementById('bc-gt-save-btn'),
		cancelBtn: document.getElementById('bc-gt-cancel-btn'),
		editId:    document.getElementById('bc-gt-edit-id'),
		name:      document.getElementById('bc-gt-name'),
		desc:      document.getElementById('bc-gt-description'),
		color:     document.getElementById('bc-gt-color'),
		icon:      document.getElementById('bc-gt-icon'),
		sort:      document.getElementById('bc-gt-sort'),
		notice:    document.getElementById('bc-gt-notice'),
		title:     document.getElementById('bc-gt-form-title'),
	};

	if (gt.saveBtn) {
		document.querySelectorAll('.bc-gt-edit-btn').forEach(btn => {
			btn.addEventListener('click', () => {
				gt.editId.value      = btn.dataset.id;
				gt.name.value        = btn.dataset.name;
				gt.desc.value        = btn.dataset.description;
				gt.color.value       = btn.dataset.color;
				gt.icon.value        = btn.dataset.icon;
				gt.sort.value        = btn.dataset.sort;
				gt.title.textContent = <?php echo wp_json_encode( __( 'Edit Group Type', 'buddycommunity' ) ); ?>;
				gt.saveBtn.textContent = <?php echo wp_json_encode( __( 'Update Type', 'buddycommunity' ) ); ?>;
				gt.cancelBtn.style.display = '';
				gt.name.focus();
			});
		});

		gt.cancelBtn.addEventListener('click', () => {
			gt.editId.value = '';
			gt.name.value = gt.desc.value = gt.icon.value = '';
			gt.color.value = '#10b981';
			gt.sort.value = '0';
			gt.title.textContent = <?php echo wp_json_encode( __( 'Add Group Type', 'buddycommunity' ) ); ?>;
			gt.saveBtn.textContent = <?php echo wp_json_encode( __( 'Save Type', 'buddycommunity' ) ); ?>;
			gt.cancelBtn.style.display = 'none';
		});

		gt.saveBtn.addEventListener('click', async () => {
			const name = gt.name.value.trim();
			if (!name) { showNotice(gt.notice, <?php echo wp_json_encode( __( 'Name is required.', 'buddycommunity' ) ); ?>, 'error'); return; }

			const body = {
				name,
				description: gt.desc.value.trim(),
				color:       gt.color.value,
				icon:        gt.icon.value.trim(),
				sort_order:  parseInt(gt.sort.value, 10) || 0,
			};

			gt.saveBtn.disabled = true;
			const id = gt.editId.value;
			const result = id
				? await apiFetch('/group-types/' + id, 'POST', body)
				: await apiFetch('/group-types', 'POST', body);

			gt.saveBtn.disabled = false;

			if (!result.success) {
				showNotice(gt.notice, result.message || <?php echo wp_json_encode( __( 'Something went wrong.', 'buddycommunity' ) ); ?>, 'error');
				return;
			}

			showNotice(gt.notice, id
				? <?php echo wp_json_encode( __( 'Type updated.', 'buddycommunity' ) ); ?>
				: <?php echo wp_json_encode( __( 'Type created.', 'buddycommunity' ) ); ?>
			);
			setTimeout(() => location.reload(), 1000);
		});

		document.querySelectorAll('.bc-gt-delete-btn').forEach(btn => {
			btn.addEventListener('click', async () => {
				if (!confirm(<?php echo wp_json_encode( __( 'Delete this group type? Groups using it will be untyped.', 'buddycommunity' ) ); ?>)) return;
				const id = btn.dataset.id;
				btn.disabled = true;
				const result = await apiFetch('/group-types/' + id, 'DELETE');
				if (result.success) {
					removeRow(id, 'bc-gt-row-');
				} else {
					alert(result.message || <?php echo wp_json_encode( __( 'Delete failed.', 'buddycommunity' ) ); ?>);
					btn.disabled = false;
				}
			});
		});
	}

	// ── MEMBER TYPE ASSIGNMENT ────────────────────────────────────────────
	const mtUserSearch    = document.getElementById('bc-mt-user-search');
	const mtUserSearchBtn = document.getElementById('bc-mt-user-search-btn');
	const mtUserResults   = document.getElementById('bc-mt-user-results');

	<?php
	$mt_js = array_map( fn( $t ) => [ 'id' => (int) $t->id, 'name' => $t->name, 'color' => $t->color, 'icon' => $t->icon ], $member_types );
	echo 'const allMemberTypes = ' . wp_json_encode( $mt_js ) . ';';
	?>

	function renderUserCard(user) {
		const typeOptions = allMemberTypes
			.filter(t => !user.member_types.find(ut => ut.id === t.id))
			.map(t => `<option value="${t.id}">${t.name}</option>`)
			.join('');

		const typeBadges = user.member_types.map(t =>
			`<span style="display:inline-flex;align-items:center;gap:4px;background:${t.color}22;color:${t.color};border:1px solid ${t.color}55;border-radius:20px;padding:2px 10px;font-size:12px;font-weight:500">
				${t.icon || ''} ${t.name}
				<button data-user="${user.user_id}" data-type="${t.id}" class="bc-mt-remove-type"
					style="background:none;border:none;cursor:pointer;color:${t.color};font-size:14px;line-height:1;padding:0 0 0 4px">&#x2715;</button>
			</span>`
		).join(' ');

		return `<div class="bc-card bc-pad-16 bc-mb-12">
			<div class="bc-row-12 bc-row--center bc-mb-12">
				<img class="bc-thumb-round" src="${user.avatar_url}" width="40" height="40">
				<div>
					<strong class="bc-text-14">${user.name}</strong>
					<span class="bc-text-faint--sm bc-ml-6">@${user.username}</span>
					<div class="bc-text-faint bc-text-faint--sm">${user.email}</div>
				</div>
			</div>
			<div class="bc-mb-10 bc-minh-24">
				${typeBadges || '<span class="bc-text-faint bc-text-faint--sm"><?php echo esc_js( __( 'No types assigned', 'buddycommunity' ) ); ?></span>'}
			</div>
			${typeOptions ? `<div class="bc-row-8 bc-row--center">
				<select class="bc-mt-type-select bc-flex-1">
					<option value=""><?php echo esc_js( __( '— Select a type —', 'buddycommunity' ) ); ?></option>
					${typeOptions}
				</select>
				<button class="button button-primary bc-mt-assign-btn" data-user="${user.user_id}"><?php echo esc_js( __( 'Assign', 'buddycommunity' ) ); ?></button>
			</div>` : '<p class="bc-text-faint--sm bc-m-0"><?php echo esc_js( __( 'All types already assigned.', 'buddycommunity' ) ); ?></p>'}
		</div>`;
	}

	async function searchUsers() {
		if (!mtUserResults) return;
		const q = mtUserSearch ? mtUserSearch.value.trim() : '';
		const res = await apiFetch('/member-types/admin/search-users?q=' + encodeURIComponent(q));
		if (!res.success) return;
		if (!res.data.length) {
			mtUserResults.style.display = '';
			mtUserResults.innerHTML = '<p class="bc-text-hint bc-text-hint--faint"><?php echo esc_js( __( 'No members found.', 'buddycommunity' ) ); ?></p>';
			return;
		}
		mtUserResults.style.display = '';
		mtUserResults.innerHTML = res.data.map(renderUserCard).join('');

		mtUserResults.querySelectorAll('.bc-mt-assign-btn').forEach(btn => {
			btn.addEventListener('click', async () => {
				const uid    = btn.dataset.user;
				const select = btn.previousElementSibling;
				const typeId = select.value;
				if (!typeId) return;
				btn.disabled = true;
				const r = await apiFetch('/users/' + uid + '/member-types', 'POST', { member_type_id: parseInt(typeId) });
				if (r.success) await searchUsers();
				else { alert(r.message || '<?php echo esc_js( __( 'Failed.', 'buddycommunity' ) ); ?>'); btn.disabled = false; }
			});
		});

		mtUserResults.querySelectorAll('.bc-mt-remove-type').forEach(btn => {
			btn.addEventListener('click', async () => {
				if (!confirm('<?php echo esc_js( __( 'Remove this type from the member?', 'buddycommunity' ) ); ?>')) return;
				const r = await apiFetch('/users/' + btn.dataset.user + '/member-types/' + btn.dataset.type, 'DELETE');
				if (r.success) await searchUsers();
				else alert(r.message || '<?php echo esc_js( __( 'Failed.', 'buddycommunity' ) ); ?>');
			});
		});
	}

	if (mtUserSearchBtn) {
		mtUserSearchBtn.addEventListener('click', searchUsers);
		if (mtUserSearch) mtUserSearch.addEventListener('keydown', e => { if (e.key === 'Enter') searchUsers(); });
		searchUsers();
	}

	// ── GROUP TYPE ASSIGNMENT ─────────────────────────────────────────────
	const gtGroupSearch    = document.getElementById('bc-gt-group-search');
	const gtGroupSearchBtn = document.getElementById('bc-gt-group-search-btn');
	const gtGroupResults   = document.getElementById('bc-gt-group-results');

	<?php
	$gt_js = array_map( fn( $t ) => [ 'id' => (int) $t->id, 'name' => $t->name, 'color' => $t->color, 'icon' => $t->icon ], $group_types );
	echo 'const allGroupTypes = ' . wp_json_encode( $gt_js ) . ';';
	?>

	function renderGroupCard(group) {
		const typeOptions = allGroupTypes
			.map(t => `<option value="${t.id}" ${group.type_id === t.id ? 'selected' : ''}>${t.name}</option>`)
			.join('');

		const typeBadge = group.type
			? `<span style="background:${group.type.color}22;color:${group.type.color};border:1px solid ${group.type.color}55;border-radius:20px;padding:2px 10px;font-size:12px;font-weight:500">${group.type.icon || ''} ${group.type.name}</span>`
			: `<span class="bc-text-faint bc-text-faint--sm"><?php echo esc_js( __( 'No type', 'buddycommunity' ) ); ?></span>`;

		const vis = group.visibility || 'public';
		const visColors = { public: '#059669', private: '#d97706', hidden: '#6b7280' };
		const visLabels = { public: '<?php echo esc_js( __( 'Public', 'buddycommunity' ) ); ?>', private: '<?php echo esc_js( __( 'Private', 'buddycommunity' ) ); ?>', hidden: '<?php echo esc_js( __( 'Hidden', 'buddycommunity' ) ); ?>' };
		const visBadge  = `<span style="background:${visColors[vis] ?? '#6b7280'}18;color:${visColors[vis] ?? '#6b7280'};border:1px solid ${visColors[vis] ?? '#6b7280'}44;border-radius:20px;padding:2px 9px;font-size:11px;font-weight:600;margin-left:8px">${visLabels[vis] ?? vis}</span>`;
		const notPublicNote = vis !== 'public'
			? `<p class="bc-inline-warning"><?php echo esc_js( __( 'Not visible in public listing — change visibility to Public to show on the Groups page.', 'buddycommunity' ) ); ?></p>`
			: '';

		return `<div class="bc-card bc-pad-16 bc-mb-12">
			<div class="bc-row-12 bc-row--center bc-mb-12">
				${group.avatar_url
					? `<img class="bc-thumb-8" src="${group.avatar_url}" width="40" height="40">`
					: `<span class="bc-icon-tile">&#x1f465;</span>`}
				<div>
					<strong class="bc-text-14">${group.name}</strong>
					<span class="bc-text-faint--sm bc-ml-6">${group.slug}</span>
					${visBadge}
				</div>
			</div>
			${notPublicNote}
			<div style="margin-bottom:10px;margin-top:${notPublicNote ? '10px' : '0'}">${typeBadge}</div>
			<div class="bc-row-8 bc-row--center">
				<select class="bc-gt-type-select bc-flex-1">
					<option value=""><?php echo esc_js( __( '— No type (clear) —', 'buddycommunity' ) ); ?></option>
					${typeOptions}
				</select>
				<button class="button button-primary bc-gt-set-btn" data-group="${group.id}"><?php echo esc_js( __( 'Set', 'buddycommunity' ) ); ?></button>
			</div>
		</div>`;
	}

	async function searchGroups() {
		if (!gtGroupResults) return;
		const q = gtGroupSearch ? gtGroupSearch.value.trim() : '';
		const res = await apiFetch('/group-types/admin/search-groups?q=' + encodeURIComponent(q));
		if (!res.success) return;
		if (!res.data.length) {
			gtGroupResults.style.display = '';
			gtGroupResults.innerHTML = '<p class="bc-text-hint bc-text-hint--faint"><?php echo esc_js( __( 'No groups found.', 'buddycommunity' ) ); ?></p>';
			return;
		}
		gtGroupResults.style.display = '';
		gtGroupResults.innerHTML = res.data.map(renderGroupCard).join('');

		gtGroupResults.querySelectorAll('.bc-gt-set-btn').forEach(btn => {
			btn.addEventListener('click', async () => {
				const gid    = btn.dataset.group;
				const select = btn.previousElementSibling;
				const typeId = select.value ? parseInt(select.value) : null;
				btn.disabled = true;
				const r = await apiFetch('/groups/' + gid, 'POST', { type_id: typeId });
				if (r.success) await searchGroups();
				else { alert(r.message || '<?php echo esc_js( __( 'Failed.', 'buddycommunity' ) ); ?>'); btn.disabled = false; }
			});
		});
	}

	if (gtGroupSearchBtn) {
		gtGroupSearchBtn.addEventListener('click', searchGroups);
		if (gtGroupSearch) gtGroupSearch.addEventListener('keydown', e => { if (e.key === 'Enter') searchGroups(); });
		searchGroups();
	}

})();
</script>
