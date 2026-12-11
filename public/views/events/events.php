<?php
/**
 * Template: Community Events (Pro)
 *
 * Override this template by copying it to:
 *   {your-theme}/bandhan-community/events/events.php
 *
 * @package Bandhan Community
 * @var array $atts Shortcode attributes.
 */

if ( ! defined( 'ABSPATH' ) ) exit;

$bndc_current_user_id = bndc_current_user_id();
$bndc_is_admin     = current_user_can( 'manage_options' ) ? 'true' : 'false';
$bndc_nonce           = wp_create_nonce( 'wp_rest' );
$bndc_group_id        = isset( $atts['group_id'] ) ? (int) $atts['group_id'] : 0;

// Deep-link support: ?create=1 opens the creator, ?event=ID opens that event.
// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only navigation.
$bndc_open_create = ! empty( $_GET['create'] ) ? '1' : '0';
$bndc_open_event  = isset( $_GET['event'] ) ? (int) $_GET['event'] : 0;
// phpcs:enable
?>
<div id="bc-events-app"
	class="bc-events"
	data-rest-url="<?php echo esc_url( rest_url( BNDC_REST_NS ) ); ?>"
	data-nonce="<?php echo esc_attr( $bndc_nonce ); ?>"
	data-user-id="<?php echo esc_attr( $bndc_current_user_id ); ?>"
	data-is-admin="<?php echo esc_attr( $bndc_is_admin ); ?>"
	data-group-id="<?php echo esc_attr( $bndc_group_id ); ?>"
	data-open-create="<?php echo esc_attr( $bndc_open_create ); ?>"
	data-open-event="<?php echo esc_attr( $bndc_open_event ); ?>"
	x-data="bndcEvents()"
	x-init="init()">

	<!-- Header: tabs + create button -->
	<div class="bc-events__header">
		<div class="bc-events__tabs" role="tablist">
			<button type="button" class="bc-events__tab" :class="{ 'is-active': scope === 'upcoming' }"
				x-on:click="switchScope('upcoming')" role="tab"><?php esc_html_e( 'Upcoming', 'bandhan-community' ); ?></button>
			<button type="button" class="bc-events__tab" :class="{ 'is-active': scope === 'past' }"
				x-on:click="switchScope('past')" role="tab"><?php esc_html_e( 'Past', 'bandhan-community' ); ?></button>
		</div>
		<button type="button" class="bc-btn bc-btn--primary bc-btn--sm" x-on:click="openCreate()">
			<?php bndc_icon( 'plus', '', 16 ); ?>
			<?php esc_html_e( 'Create event', 'bandhan-community' ); ?>
		</button>
	</div>

	<!-- Loading skeletons -->
	<template x-if="loading && events.length === 0">
		<div class="bc-events__grid">
			<?php for ( $bndc_i = 0; $bndc_i < 3; $bndc_i++ ) : ?>
			<div class="bc-card bc-event-skeleton" aria-hidden="true">
				<div class="bc-skeleton bc-event-skeleton__cover"></div>
				<div class="bc-event-skeleton__body">
					<div class="bc-skeleton bc-skeleton__line bc-skeleton__line--title"></div>
					<div class="bc-skeleton bc-skeleton__line bc-skeleton__line--short"></div>
				</div>
			</div>
			<?php endfor; ?>
		</div>
	</template>

	<!-- Empty state -->
	<template x-if="! loading && events.length === 0">
		<div class="bc-empty-state">
			<div class="bc-empty-state__icon" aria-hidden="true"><?php echo bndc_icon_html( 'calendar', '', 40 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
			<h3 x-text="scope === 'past' ? '<?php echo esc_js( __( 'No past events', 'bandhan-community' ) ); ?>' : '<?php echo esc_js( __( 'No upcoming events yet', 'bandhan-community' ) ); ?>'"></h3>
			<p x-show="scope !== 'past'"><?php esc_html_e( 'Create the first one!', 'bandhan-community' ); ?></p>
		</div>
	</template>

	<!-- Events grid -->
	<div class="bc-events__grid" x-show="events.length > 0">
		<template x-for="ev in events" :key="ev.id">
			<article class="bc-card bc-event-card-full" x-on:click="openDetail(ev)">
				<div class="bc-event-card-full__cover" :class="{ 'is-empty': ! ev.cover_url }"
					:style="ev.cover_url ? ('background-image:url(' + ev.cover_url + ')') : ''">
					<span class="bc-event-card-full__date">
						<span class="bc-event-card-full__date-mon" x-text="monthShort(ev.start_at)"></span>
						<span class="bc-event-card-full__date-day" x-text="dayNum(ev.start_at)"></span>
					</span>
				</div>
				<div class="bc-event-card-full__body">
					<h3 class="bc-event-card-full__title" x-text="ev.title"></h3>
					<p class="bc-event-card-full__meta">
						<span x-text="fmtDateTime(ev.start_at)"></span>
					</p>
					<p class="bc-event-card-full__meta bc-event-card-full__loc" x-show="ev.location || ev.location_type === 'online'">
						<span x-text="ev.location_type === 'online' ? '<?php echo esc_js( __( 'Online', 'bandhan-community' ) ); ?>' : ev.location"></span>
					</p>
					<div class="bc-event-card-full__foot">
						<span class="bc-event-card-full__count"><span x-text="ev.going_count"></span> <?php esc_html_e( 'going', 'bandhan-community' ); ?></span>
						<span class="bc-event-rsvp-pill" x-show="ev.viewer_rsvp === 'going'"><?php esc_html_e( 'Going', 'bandhan-community' ); ?></span>
						<span class="bc-event-rsvp-pill bc-event-rsvp-pill--alt" x-show="ev.viewer_rsvp === 'interested'"><?php esc_html_e( 'Interested', 'bandhan-community' ); ?></span>
					</div>
				</div>
			</article>
		</template>
	</div>

	<div class="bc-events__more" x-show="nextCursor">
		<button type="button" class="bc-btn bc-btn--ghost" x-on:click="loadMore()" :disabled="loading">
			<?php esc_html_e( 'Load more', 'bandhan-community' ); ?>
		</button>
	</div>

	<!-- ───────────────────────── Create / Edit modal ───────────────────────── -->
	<template x-if="createOpen">
		<div class="bc-modal-overlay" x-on:click.self="closeCreate()" x-transition.opacity
			role="dialog" aria-modal="true" aria-labelledby="bc-event-form-title">
			<div class="bc-modal bc-event-modal">
				<div class="bc-modal__header">
					<h3 class="bc-modal__title" id="bc-event-form-title"
						x-text="editing ? '<?php echo esc_js( __( 'Edit event', 'bandhan-community' ) ); ?>' : '<?php echo esc_js( __( 'Create event', 'bandhan-community' ) ); ?>'"></h3>
					<button type="button" class="bc-modal__close" x-on:click="closeCreate()" aria-label="<?php esc_attr_e( 'Close', 'bandhan-community' ); ?>">&times;</button>
				</div>
				<div class="bc-modal__body bc-event-modal__body">
					<!-- Cover -->
					<div class="bc-event-form__cover" :class="{ 'is-empty': ! form.cover_url }"
						:style="form.cover_url ? ('background-image:url(' + form.cover_url + ')') : ''">
						<button type="button" class="bc-event-form__cover-btn" x-on:click="$refs.coverInput.click()">
							<?php bndc_icon( 'camera', '', 18 ); ?>
							<span x-text="form.cover_url ? '<?php echo esc_js( __( 'Change cover', 'bandhan-community' ) ); ?>' : '<?php echo esc_js( __( 'Add cover photo', 'bandhan-community' ) ); ?>'"></span>
						</button>
						<span class="bc-event-form__cover-spin" x-show="coverUploading" x-cloak><?php esc_html_e( 'Uploading…', 'bandhan-community' ); ?></span>
						<input type="file" accept="image/*" x-ref="coverInput" class="bc-hidden" x-on:change="uploadCover($event)">
					</div>

					<label class="bc-field">
						<span class="bc-field__label"><?php esc_html_e( 'Event title', 'bandhan-community' ); ?></span>
						<input type="text" class="bc-input" x-model="form.title" maxlength="255"
							placeholder="<?php esc_attr_e( 'e.g. Community meetup', 'bandhan-community' ); ?>">
					</label>

					<div class="bc-field-row">
						<label class="bc-field">
							<span class="bc-field__label"><?php esc_html_e( 'Starts', 'bandhan-community' ); ?></span>
							<input type="datetime-local" class="bc-input" x-model="form.start_at" :min="minDateTime">
						</label>
						<label class="bc-field">
							<span class="bc-field__label"><?php esc_html_e( 'Ends (optional)', 'bandhan-community' ); ?></span>
							<input type="datetime-local" class="bc-input" x-model="form.end_at" :min="form.start_at || minDateTime">
						</label>
					</div>

					<div class="bc-field">
						<span class="bc-field__label"><?php esc_html_e( 'Location', 'bandhan-community' ); ?></span>
						<div class="bc-event-form__loctype">
							<label class="bc-radio"><input type="radio" value="in_person" x-model="form.location_type"> <?php esc_html_e( 'In person', 'bandhan-community' ); ?></label>
							<label class="bc-radio"><input type="radio" value="online" x-model="form.location_type"> <?php esc_html_e( 'Online', 'bandhan-community' ); ?></label>
						</div>
						<input type="text" class="bc-input" x-model="form.location"
							:placeholder="form.location_type === 'online' ? '<?php echo esc_js( __( 'Meeting link (https://…)', 'bandhan-community' ) ); ?>' : '<?php echo esc_js( __( 'Address or venue', 'bandhan-community' ) ); ?>'">
					</div>

					<label class="bc-field">
						<span class="bc-field__label"><?php esc_html_e( 'Description', 'bandhan-community' ); ?></span>
						<textarea class="bc-input bc-textarea" rows="4" x-model="form.description"
							placeholder="<?php esc_attr_e( 'What is this event about?', 'bandhan-community' ); ?>"></textarea>
					</label>
				</div>
				<div class="bc-modal__footer">
					<button type="button" class="bc-btn bc-btn--secondary" x-on:click="closeCreate()"><?php esc_html_e( 'Cancel', 'bandhan-community' ); ?></button>
					<button type="button" class="bc-btn bc-btn--primary" x-on:click="saveEvent()"
						:disabled="! form.title.trim() || ! form.start_at || saving" :class="{ 'bc-btn--loading': saving }">
						<span x-text="editing ? '<?php echo esc_js( __( 'Save changes', 'bandhan-community' ) ); ?>' : '<?php echo esc_js( __( 'Create event', 'bandhan-community' ) ); ?>'"></span>
					</button>
				</div>
			</div>
		</div>
	</template>

	<!-- ───────────────────────── Detail modal ───────────────────────── -->
	<template x-if="detailOpen && detail">
		<div class="bc-modal-overlay" x-on:click.self="closeDetail()" x-transition.opacity
			role="dialog" aria-modal="true" aria-labelledby="bc-event-detail-title">
			<div class="bc-modal bc-event-detail">
				<button type="button" class="bc-modal__close bc-event-detail__close" x-on:click="closeDetail()" aria-label="<?php esc_attr_e( 'Close', 'bandhan-community' ); ?>">&times;</button>
				<div class="bc-event-detail__cover" :class="{ 'is-empty': ! detail.cover_url }"
					:style="detail.cover_url ? ('background-image:url(' + detail.cover_url + ')') : ''"></div>
				<div class="bc-event-detail__body">
					<span class="bc-event-detail__badge" x-show="detail.is_past"><?php esc_html_e( 'Past event', 'bandhan-community' ); ?></span>
					<h2 class="bc-event-detail__title" id="bc-event-detail-title" x-text="detail.title"></h2>

					<div class="bc-event-detail__row">
						<?php bndc_icon( 'calendar', '', 18 ); ?>
						<span x-text="fmtRange(detail.start_at, detail.end_at)"></span>
					</div>
					<div class="bc-event-detail__row" x-show="detail.location || detail.location_type === 'online'">
						<?php bndc_icon( 'globe', '', 18 ); ?>
						<template x-if="detail.location_type === 'online' && isUrl(detail.location)">
							<a :href="detail.location" target="_blank" rel="noopener" x-text="detail.location"></a>
						</template>
						<template x-if="! (detail.location_type === 'online' && isUrl(detail.location))">
							<span x-text="detail.location_type === 'online' ? (detail.location || '<?php echo esc_js( __( 'Online event', 'bandhan-community' ) ); ?>') : detail.location"></span>
						</template>
					</div>
					<div class="bc-event-detail__row bc-event-detail__org">
						<img :src="detail.organizer_avatar" alt="" class="bc-event-detail__org-avatar">
						<span><?php esc_html_e( 'Hosted by', 'bandhan-community' ); ?> <strong x-text="detail.organizer_name"></strong></span>
					</div>

					<!-- RSVP -->
					<div class="bc-event-rsvp" x-show="! detail.is_past">
						<button type="button" class="bc-btn bc-btn--sm" :class="detail.viewer_rsvp === 'going' ? 'bc-btn--primary' : 'bc-btn--ghost'"
							x-on:click="rsvp('going')"><?php esc_html_e( 'Going', 'bandhan-community' ); ?></button>
						<button type="button" class="bc-btn bc-btn--sm" :class="detail.viewer_rsvp === 'interested' ? 'bc-btn--primary' : 'bc-btn--ghost'"
							x-on:click="rsvp('interested')"><?php esc_html_e( 'Interested', 'bandhan-community' ); ?></button>
						<button type="button" class="bc-btn bc-btn--sm" :class="detail.viewer_rsvp === 'declined' ? 'bc-btn--primary' : 'bc-btn--ghost'"
							x-on:click="rsvp('declined')"><?php esc_html_e( "Can't go", 'bandhan-community' ); ?></button>
					</div>

					<p class="bc-event-detail__counts">
						<strong x-text="detail.going_count"></strong> <?php esc_html_e( 'going', 'bandhan-community' ); ?>
						· <strong x-text="detail.interested_count"></strong> <?php esc_html_e( 'interested', 'bandhan-community' ); ?>
					</p>

					<!-- Add to calendar -->
					<div class="bc-event-cal" x-show="! detail.is_past">
						<span class="bc-event-cal__label"><?php esc_html_e( 'Add to calendar:', 'bandhan-community' ); ?></span>
						<a class="bc-btn bc-btn--ghost bc-btn--sm" :href="googleCalUrl(detail)" target="_blank" rel="noopener">
							<?php bndc_icon( 'calendar', '', 14 ); ?> <?php esc_html_e( 'Google', 'bandhan-community' ); ?>
						</a>
						<button type="button" class="bc-btn bc-btn--ghost bc-btn--sm" x-on:click="downloadIcs(detail)">
							<?php bndc_icon( 'calendar', '', 14 ); ?> <?php esc_html_e( '.ics file', 'bandhan-community' ); ?>
						</button>
					</div>

					<!-- Attendees -->
					<div class="bc-event-attendees" x-show="attendees.length > 0">
						<span class="bc-event-attendees__label"><?php esc_html_e( 'Who’s going', 'bandhan-community' ); ?></span>
						<div class="bc-event-attendees__list">
							<template x-for="a in attendees" :key="a.user_id">
								<span class="bc-event-attendee" :title="a.name">
									<img :src="a.avatar_url" :alt="a.name" class="bc-event-attendee__avatar">
									<span class="bc-event-attendee__name" x-text="a.name"></span>
								</span>
							</template>
						</div>
					</div>

					<div class="bc-event-detail__desc" x-show="detail.description" x-html="detail.description"></div>

					<!-- Organizer controls -->
					<div class="bc-event-detail__admin" x-show="detail.can_edit">
						<button type="button" class="bc-btn bc-btn--ghost bc-btn--sm" x-on:click="openEdit(detail)">
							<?php bndc_icon( 'pencil', '', 14 ); ?> <?php esc_html_e( 'Edit', 'bandhan-community' ); ?>
						</button>
						<button type="button" class="bc-btn bc-btn--ghost bc-btn--sm bc-event-detail__delete" x-on:click="deleteEvent(detail)">
							<?php bndc_icon( 'trash', '', 14 ); ?> <?php esc_html_e( 'Delete', 'bandhan-community' ); ?>
						</button>
					</div>
				</div>
			</div>
		</div>
	</template>
</div>

<?php bndc_inline_start(); ?>
	[x-cloak] { display:none !important; }
	.bc-hidden { display:none; }
	.bc-events__header { display:flex; align-items:center; justify-content:space-between; gap:var(--bc-space-3,12px); margin-bottom:var(--bc-space-4,16px); flex-wrap:wrap; }
	.bc-events__tabs { display:inline-flex; gap:4px; background:var(--bc-surface-alt); padding:4px; border-radius:var(--bc-radius-full,999px); }
	.bc-events__tab { border:0; background:transparent; cursor:pointer; padding:.45rem 1rem; border-radius:var(--bc-radius-full,999px); font:inherit; font-size:var(--bc-text-sm,.9rem); font-weight:600; color:var(--bc-text-secondary); }
	.bc-events__tab.is-active { background:var(--bc-surface); color:var(--bc-text); box-shadow:var(--bc-shadow-sm,0 1px 3px rgba(0,0,0,.1)); }
	.bc-events__grid { display:grid; grid-template-columns:repeat(auto-fill,minmax(240px,1fr)); gap:var(--bc-space-4,16px); }
	.bc-event-card-full { overflow:hidden; cursor:pointer; padding:0; transition:transform .12s ease, box-shadow .12s ease; }
	.bc-event-card-full:hover { transform:translateY(-2px); box-shadow:var(--bc-shadow-lg,0 8px 24px rgba(0,0,0,.12)); }
	.bc-event-card-full__cover { position:relative; height:130px; background-size:cover; background-position:center; background-color:var(--bc-surface-alt); }
	.bc-event-card-full__cover.is-empty { background:linear-gradient(135deg,var(--bc-primary,#2563eb),var(--bc-primary-dark,#1e40af)); }
	.bc-event-card-full__date { position:absolute; left:12px; bottom:-18px; width:52px; background:var(--bc-surface); border-radius:var(--bc-radius-md,10px); box-shadow:var(--bc-shadow-md,0 4px 12px rgba(0,0,0,.15)); text-align:center; padding:6px 0; }
	.bc-event-card-full__date-mon { display:block; font-size:11px; font-weight:700; text-transform:uppercase; color:var(--bc-error,#dc2626); }
	.bc-event-card-full__date-day { display:block; font-size:20px; font-weight:800; line-height:1; color:var(--bc-text); }
	.bc-event-card-full__body { padding:26px var(--bc-space-4,16px) var(--bc-space-4,16px); }
	.bc-event-card-full__title { margin:0 0 4px; font-size:var(--bc-text-base,1rem); font-weight:700; color:var(--bc-text); }
	.bc-event-card-full__meta { margin:0; font-size:var(--bc-text-xs,.8rem); color:var(--bc-text-muted); }
	.bc-event-card-full__loc { margin-top:2px; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
	.bc-event-card-full__foot { display:flex; align-items:center; gap:8px; margin-top:10px; }
	.bc-event-card-full__count { font-size:var(--bc-text-xs,.78rem); color:var(--bc-text-secondary); font-weight:600; }
	.bc-event-rsvp-pill { margin-left:auto; font-size:11px; font-weight:700; padding:2px 8px; border-radius:999px; background:var(--bc-primary-faint,#eff6ff); color:var(--bc-primary,#2563eb); }
	.bc-event-rsvp-pill--alt { background:var(--bc-surface-alt); color:var(--bc-text-secondary); }
	.bc-events__more { text-align:center; margin-top:var(--bc-space-4,16px); }
	.bc-event-skeleton { overflow:hidden; padding:0; }
	.bc-event-skeleton__cover { height:130px; border-radius:0; }
	.bc-event-skeleton__body { padding:var(--bc-space-4,16px); }
	/* Form modal */
	.bc-event-modal { max-width:560px; }
	.bc-event-modal__body { display:flex; flex-direction:column; gap:var(--bc-space-3,12px); }
	/* Flex items shrink before their container scrolls. This body is a flex
	   column inside a modal capped at 90vh, so on a phone every field was being
	   squeezed instead of the body scrolling — and the cover, being the only
	   child with a fixed height, took nearly all of it and collapsed to a few
	   pixels. That is what the "red bar with a darker red pill" was: a crushed
	   cover with its button spilling out of it, not two backgrounds.
	   flex-shrink:0 makes the body scroll, which is what overflow-y:auto on
	   .bc-modal__body was always for. */
	.bc-event-modal__body > * { flex-shrink:0; }
	.bc-event-form__cover { position:relative; flex:0 0 150px; height:150px; min-height:150px; border-radius:var(--bc-radius-md,12px); background-size:cover; background-position:center; background-color:var(--bc-surface-alt); display:flex; align-items:center; justify-content:center; overflow:hidden; }
	/* Empty state is a neutral dashed placeholder, not a brand-coloured block.
	   It used to paint a --bc-primary gradient with a rgba(0,0,0,.55) pill on
	   top: legible against the default blue, but on a red brand (#C30404 here)
	   the translucent black pill just reads as a second, darker red rectangle
	   inside the first, which looks like a rendering fault rather than a button.
	   A neutral surface also says "nothing here yet" more clearly than a solid
	   colour block does. */
	.bc-event-form__cover.is-empty { background:var(--bc-surface-alt); border:2px dashed var(--bc-border); }
	.bc-event-form__cover-btn { display:inline-flex; align-items:center; gap:6px; cursor:pointer; background:var(--bc-surface); color:var(--bc-text); border:1px solid var(--bc-border); padding:.5rem .9rem; border-radius:var(--bc-radius-full,999px); font:inherit; font-size:var(--bc-text-sm,.85rem); font-weight:600; box-shadow:0 1px 2px rgba(0,0,0,.06); transition:background var(--bc-duration-fast,120ms) ease, border-color var(--bc-duration-fast,120ms) ease; }
	.bc-event-form__cover-btn:hover { background:var(--bc-surface-alt); border-color:var(--bc-text-muted); }
	/* Once a cover image is set the button sits on top of a photo, where a
	   surface-coloured chip can vanish into a light image — so there, and only
	   there, it keeps the dark translucent treatment. */
	.bc-event-form__cover:not(.is-empty) .bc-event-form__cover-btn { background:rgba(0,0,0,.6); color:#fff; border-color:rgba(255,255,255,.25); }
	.bc-event-form__cover:not(.is-empty) .bc-event-form__cover-btn:hover { background:rgba(0,0,0,.75); }
	.bc-event-form__cover-spin { position:absolute; bottom:8px; right:10px; color:#fff; font-size:12px; background:rgba(0,0,0,.5); padding:2px 8px; border-radius:6px; }
	.bc-field { display:flex; flex-direction:column; gap:5px; }
	.bc-field__label { font-size:var(--bc-text-sm,.85rem); font-weight:600; color:var(--bc-text-secondary); }
	.bc-field-row { display:flex; gap:var(--bc-space-3,12px); }
	.bc-field-row .bc-field { flex:1 1 0; min-width:0; }
	.bc-event-form__loctype { display:flex; gap:var(--bc-space-3,12px); margin-bottom:6px; }
	.bc-radio { display:inline-flex; align-items:center; gap:5px; font-size:var(--bc-text-sm,.9rem); color:var(--bc-text); cursor:pointer; }
	/* Detail modal */
	.bc-event-detail { max-width:560px; padding:0; overflow:hidden; position:relative; }
	.bc-event-detail__close { position:absolute; top:12px; right:12px; z-index:2; background:rgba(0,0,0,.5); color:#fff; }
	.bc-event-detail__cover { height:180px; background-size:cover; background-position:center; background-color:var(--bc-surface-alt); }
	.bc-event-detail__cover.is-empty { background:linear-gradient(135deg,var(--bc-primary,#2563eb),var(--bc-primary-dark,#1e40af)); }
	.bc-event-detail__body { padding:var(--bc-space-5,24px); }
	.bc-event-detail__badge { display:inline-block; font-size:11px; font-weight:700; text-transform:uppercase; color:var(--bc-text-muted); margin-bottom:6px; }
	.bc-event-detail__title { margin:0 0 var(--bc-space-3,12px); font-size:var(--bc-text-xl,1.4rem); font-weight:800; color:var(--bc-text); }
	.bc-event-detail__row { display:flex; align-items:center; gap:10px; margin-bottom:10px; color:var(--bc-text-secondary); font-size:var(--bc-text-sm,.9rem); word-break:break-word; }
	.bc-event-detail__row a { color:var(--bc-primary,#2563eb); }
	.bc-event-detail__org-avatar { width:28px; height:28px; border-radius:50%; object-fit:cover; }
	.bc-event-rsvp { display:flex; gap:8px; margin:var(--bc-space-4,16px) 0 10px; flex-wrap:wrap; }
	.bc-event-detail__counts { font-size:var(--bc-text-sm,.9rem); color:var(--bc-text-muted); margin:0 0 12px; }
	.bc-event-attendees { margin-bottom:var(--bc-space-4,16px); }
	.bc-event-attendees__label { display:block; font-size:var(--bc-text-xs,.78rem); font-weight:700; text-transform:uppercase; letter-spacing:.04em; color:var(--bc-text-muted); margin-bottom:8px; }
	.bc-event-attendees__list { display:flex; flex-wrap:wrap; gap:6px; }
	.bc-event-attendee { display:inline-flex; align-items:center; gap:6px; padding:3px 10px 3px 3px; background:var(--bc-surface-alt); border-radius:var(--bc-radius-full,999px); }
	.bc-event-attendee__avatar { width:24px; height:24px; border-radius:50%; object-fit:cover; flex:0 0 auto; }
	.bc-event-attendee__name { font-size:var(--bc-text-xs,.8rem); font-weight:600; color:var(--bc-text); white-space:nowrap; }
	.bc-event-detail__desc { color:var(--bc-text); line-height:1.6; font-size:var(--bc-text-sm,.95rem); white-space:pre-wrap; }
	.bc-event-detail__admin { display:flex; gap:8px; margin-top:var(--bc-space-4,16px); padding-top:var(--bc-space-3,12px); border-top:1px solid var(--bc-border); }
	.bc-event-detail__delete { color:var(--bc-error,#dc2626); }
	.bc-event-cal { display:flex; align-items:center; gap:8px; flex-wrap:wrap; margin:0 0 var(--bc-space-4,16px); }
	.bc-event-cal__label { font-size:var(--bc-text-sm,.85rem); font-weight:600; color:var(--bc-text-secondary); }
	@media (max-width:520px) {
		.bc-field-row { flex-direction:column; }
	}
<?php bndc_inline_end( 'style' ); ?>
<?php bndc_inline_start(); ?>
function bndcEvents() {
	return {
		restUrl:    '',
		nonce:      '',
		userId:     0,
		isAdmin:    false,
		groupId:    0,
		scope:      'upcoming',
		events:     [],
		loading:    false,
		saving:     false,
		nextCursor: 0,

		createOpen:     false,
		editing:        false,
		editId:         0,
		coverUploading: false,
		form: { title:'', description:'', start_at:'', end_at:'', location_type:'in_person', location:'', cover_url:'' },
		minDateTime: '',

		detailOpen: false,
		detail:     null,
		attendees:  [],

		init() {
			const el = this.$el.dataset;
			this.restUrl = el.restUrl;
			this.nonce   = el.nonce;
			this.userId  = parseInt( el.userId || '0', 10 );
			this.isAdmin = el.isAdmin === 'true';
			this.groupId = parseInt( el.groupId || '0', 10 );
			this.refreshMin();
			this.loadEvents().then( () => {
				// Deep links: ?event=ID opens that event; ?create=1 opens the creator.
				const openEvent = parseInt( el.openEvent || '0', 10 );
				if ( openEvent > 0 ) this.openDetailById( openEvent );
				else if ( el.openCreate === '1' ) this.openCreate();
			} );
		},

		// ── Timezone helpers (store/display in the viewer's timezone) ──────
		_pad: n => String(n).padStart(2, '0'),
		refreshMin() {
			const d = new Date( Date.now() + 60000 );
			this.minDateTime = this._toInput( d );
		},
		_toInput( d ) {
			return `${d.getFullYear()}-${this._pad(d.getMonth()+1)}-${this._pad(d.getDate())}T${this._pad(d.getHours())}:${this._pad(d.getMinutes())}`;
		},
		_inputToIso( v ) { if ( ! v ) return ''; const d = new Date( v ); return isNaN(d) ? '' : d.toISOString(); },
		_fromUtc( utc ) { if ( ! utc ) return null; const d = new Date( utc.replace(' ','T') + 'Z' ); return isNaN(d) ? null : d; },
		_utcToInput( utc ) { const d = this._fromUtc( utc ); return d ? this._toInput( d ) : ''; },
		fmtDateTime( utc ) {
			const d = this._fromUtc( utc ); if ( ! d ) return '';
			return d.toLocaleString( undefined, { weekday:'short', month:'short', day:'numeric', hour:'numeric', minute:'2-digit' } );
		},
		fmtRange( start, end ) {
			const s = this.fmtDateTime( start );
			if ( ! end ) return s;
			const ds = this._fromUtc( start ), de = this._fromUtc( end );
			const sameDay = ds && de && ds.toDateString() === de.toDateString();
			const endStr = sameDay
				? de.toLocaleString( undefined, { hour:'numeric', minute:'2-digit' } )
				: this.fmtDateTime( end );
			return s + ' – ' + endStr;
		},
		monthShort( utc ) { const d = this._fromUtc( utc ); return d ? d.toLocaleString( undefined, { month:'short' } ) : ''; },
		dayNum( utc ) { const d = this._fromUtc( utc ); return d ? d.getDate() : ''; },
		isUrl( v ) { return typeof v === 'string' && /^https?:\/\//i.test( v ); },

		// ── Add to calendar ────────────────────────────────────────────────
		_icsStamp( d ) {
			const p = n => String(n).padStart(2, '0');
			return `${d.getUTCFullYear()}${p(d.getUTCMonth()+1)}${p(d.getUTCDate())}T${p(d.getUTCHours())}${p(d.getUTCMinutes())}${p(d.getUTCSeconds())}Z`;
		},
		_calRange( ev ) {
			const s = this._fromUtc( ev.start_at );
			const e = ev.end_at ? this._fromUtc( ev.end_at ) : new Date( s.getTime() + 3600000 );
			return { s, e };
		},
		_plain( html ) { const d = document.createElement('div'); d.innerHTML = html || ''; return d.textContent || d.innerText || ''; },
		_calLocation( ev ) { return ev.location_type === 'online' ? ( ev.location || 'Online' ) : ( ev.location || '' ); },
		googleCalUrl( ev ) {
			if ( ! ev || ! ev.start_at ) return '#';
			const { s, e } = this._calRange( ev );
			const params = new URLSearchParams({
				action:   'TEMPLATE',
				text:     ev.title || 'Event',
				dates:    `${this._icsStamp(s)}/${this._icsStamp(e)}`,
				details:  this._plain( ev.description ),
				location: this._calLocation( ev ),
			});
			return 'https://calendar.google.com/calendar/render?' + params.toString();
		},
		downloadIcs( ev ) {
			if ( ! ev || ! ev.start_at ) return;
			const { s, e } = this._calRange( ev );
			const esc = t => String(t || '').replace(/([\\,;])/g, '\\$1').replace(/\n/g, '\\n');
			const lines = [
				'BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//Bandhan Community//Events//EN',
				'BEGIN:VEVENT',
				`UID:bc-event-${ev.id}@${location.host}`,
				`DTSTAMP:${this._icsStamp(new Date())}`,
				`DTSTART:${this._icsStamp(s)}`,
				`DTEND:${this._icsStamp(e)}`,
				`SUMMARY:${esc(ev.title)}`,
				`DESCRIPTION:${esc(this._plain(ev.description))}`,
				`LOCATION:${esc(this._calLocation(ev))}`,
				'END:VEVENT', 'END:VCALENDAR',
			].join('\r\n');
			const blob = new Blob([ lines ], { type: 'text/calendar;charset=utf-8' });
			const a = document.createElement('a');
			a.href = URL.createObjectURL( blob );
			a.download = `event-${ev.id}.ics`;
			document.body.appendChild( a ); a.click(); document.body.removeChild( a );
			URL.revokeObjectURL( a.href );
		},

		// ── Data loading ───────────────────────────────────────────────────
		async loadEvents( append = false ) {
			this.loading = true;
			try {
				const params = new URLSearchParams({ scope: this.scope, per_page: 12 });
				if ( this.groupId ) params.set( 'group_id', this.groupId );
				if ( append && this.nextCursor ) params.set( 'cursor', this.nextCursor );
				const res  = await fetch( bndcRest( this.restUrl, `/events`, `${params}` ), { headers: { 'X-WP-Nonce': this.nonce } } );
				const json = await res.json();
				if ( json.success ) {
					this.events     = append ? [ ...this.events, ...json.data ] : json.data;
					this.nextCursor = json.meta ? json.meta.next_cursor : null;
				}
			} catch (e) {
				console.error( 'Bandhan Community events error:', e );
			} finally {
				this.loading = false;
			}
		},
		loadMore() { if ( this.nextCursor ) this.loadEvents( true ); },
		switchScope( s ) {
			if ( this.scope === s ) return;
			this.scope = s; this.nextCursor = 0; this.events = [];
			this.loadEvents();
		},

		// ── Create / edit ──────────────────────────────────────────────────
		openCreate() {
			this.editing = false; this.editId = 0;
			this.refreshMin();
			this.form = { title:'', description:'', start_at:'', end_at:'', location_type:'in_person', location:'', cover_url:'' };
			this.createOpen = true;
		},
		openEdit( ev ) {
			this.editing = true; this.editId = ev.id;
			this.refreshMin();
			this.form = {
				title:         ev.title || '',
				description:   ev.description || '',
				start_at:      this._utcToInput( ev.start_at ),
				end_at:        ev.end_at ? this._utcToInput( ev.end_at ) : '',
				location_type: ev.location_type || 'in_person',
				location:      ev.location || '',
				cover_url:     ev.cover_url || '',
			};
			this.detailOpen = false;
			this.createOpen = true;
		},
		closeCreate() { this.createOpen = false; },

		async uploadCover( event ) {
			const file = event.target.files && event.target.files[0];
			event.target.value = '';
			if ( ! file ) return;
			this.coverUploading = true;
			try {
				const fd = new FormData();
				fd.append( 'cover', file );
				const res  = await fetch( `${this.restUrl}/events/cover`, { method:'POST', headers:{ 'X-WP-Nonce': this.nonce }, body: fd } );
				const json = await res.json();
				if ( json.success && json.data ) this.form.cover_url = json.data.url;
				else window.bndcToast && window.bndcToast.error( json.message || '<?php echo esc_js( __( 'Could not upload the cover.', 'bandhan-community' ) ); ?>' );
			} catch (e) {
				window.bndcToast && window.bndcToast.error( '<?php echo esc_js( __( 'Could not upload the cover.', 'bandhan-community' ) ); ?>' );
			} finally {
				this.coverUploading = false;
			}
		},

		async saveEvent() {
			if ( ! this.form.title.trim() || ! this.form.start_at || this.saving ) return;
			this.saving = true;
			const payload = {
				title:         this.form.title.trim(),
				description:   this.form.description,
				location_type: this.form.location_type,
				location:      this.form.location,
				cover_url:     this.form.cover_url,
				start_at:      this._inputToIso( this.form.start_at ),
				end_at:        this.form.end_at ? this._inputToIso( this.form.end_at ) : '',
			};
			if ( this.groupId ) payload.group_id = this.groupId;
			try {
				const url    = this.editing ? `${this.restUrl}/events/${this.editId}` : `${this.restUrl}/events`;
				const method = this.editing ? 'PUT' : 'POST';
				const res    = await fetch( url, { method, headers:{ 'Content-Type':'application/json', 'X-WP-Nonce': this.nonce }, body: JSON.stringify( payload ) } );
				const json   = await res.json();
				if ( ! json.success ) {
					window.bndcToast && window.bndcToast.error( json.message || '<?php echo esc_js( __( 'Could not save the event.', 'bandhan-community' ) ); ?>' );
					return;
				}
				window.bndcToast && window.bndcToast.success( json.message || '<?php echo esc_js( __( 'Event saved.', 'bandhan-community' ) ); ?>' );
				this.createOpen = false;
				// Refresh the list; if it was an edit and the detail is open, refresh it.
				this.nextCursor = 0;
				await this.loadEvents();
				if ( this.editing && json.data ) { this.detail = json.data; }
			} catch (e) {
				window.bndcToast && window.bndcToast.error( '<?php echo esc_js( __( 'Could not save the event.', 'bandhan-community' ) ); ?>' );
			} finally {
				this.saving = false;
			}
		},

		async deleteEvent( ev ) {
			if ( ! window.confirm( '<?php echo esc_js( __( 'Delete this event? This cannot be undone.', 'bandhan-community' ) ); ?>' ) ) return;
			try {
				const res  = await fetch( `${this.restUrl}/events/${ev.id}`, { method:'DELETE', headers:{ 'X-WP-Nonce': this.nonce } } );
				const json = await res.json();
				if ( json.success ) {
					this.events = this.events.filter( e => e.id !== ev.id );
					this.closeDetail();
				}
			} catch (e) {
				window.bndcToast && window.bndcToast.error( '<?php echo esc_js( __( 'Could not delete the event.', 'bandhan-community' ) ); ?>' );
			}
		},

		// ── Detail + RSVP ──────────────────────────────────────────────────
		async openDetail( ev ) {
			this.detail = ev;
			this.detailOpen = true;
			this.attendees = [];
			this.loadAttendees( ev.id );
		},
		async openDetailById( id ) {
			try {
				const res  = await fetch( `${this.restUrl}/events/${id}`, { headers: { 'X-WP-Nonce': this.nonce } } );
				const json = await res.json();
				if ( json.success ) this.openDetail( json.data );
			} catch (e) { /* ignore */ }
		},
		closeDetail() { this.detailOpen = false; this.detail = null; },

		async loadAttendees( id ) {
			try {
				const res  = await fetch( bndcRest( this.restUrl, `/events/${id}/attendees`, `status=going` ), { headers: { 'X-WP-Nonce': this.nonce } } );
				const json = await res.json();
				if ( json.success ) this.attendees = json.data;
			} catch (e) { /* non-critical */ }
		},

		async rsvp( status ) {
			if ( ! this.detail ) return;
			const id = this.detail.id;
			const clearing = this.detail.viewer_rsvp === status;
			try {
				const res = clearing
					? await fetch( `${this.restUrl}/events/${id}/rsvp`, { method:'DELETE', headers:{ 'X-WP-Nonce': this.nonce } } )
					: await fetch( `${this.restUrl}/events/${id}/rsvp`, { method:'POST', headers:{ 'Content-Type':'application/json', 'X-WP-Nonce': this.nonce }, body: JSON.stringify({ status }) } );
				const json = await res.json();
				if ( json.success && json.data ) {
					this.detail = json.data;
					// Keep the grid card in sync.
					const idx = this.events.findIndex( e => e.id === id );
					if ( idx !== -1 ) this.events[idx] = json.data;
					this.loadAttendees( id );
				}
			} catch (e) {
				window.bndcToast && window.bndcToast.error( '<?php echo esc_js( __( 'Could not update your RSVP.', 'bandhan-community' ) ); ?>' );
			}
		},
	};
}
<?php bndc_inline_end( 'script' ); ?>