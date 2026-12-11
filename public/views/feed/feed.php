<?php
/**
 * Template: Community Feed
 *
 * Override this template by copying it to:
 *   {your-theme}/bandhan-community/feed/feed.php
 *
 * @package Bandhan Community
 * @var array $atts Shortcode attributes.
 */

if ( ! defined( 'ABSPATH' ) ) exit;

$bndc_current_user_id = bndc_current_user_id();
$bndc_current_uid  = $bndc_current_user_id; // Alias used in inline x-show expressions below.
$bndc_is_admin     = current_user_can( 'manage_options' ) ? 'true' : 'false';
$bndc_nonce           = wp_create_nonce( 'wp_rest' );

/**
 * Available post reactions. Defaults to a single "Like"; the Pro Reactions
 * module replaces this with the admin-managed set via the filter.
 *
 * @since 1.6.0
 * @param array<int,array{slug:string,label:string,emoji:string,color:string}> $reactions
 */
$bndc_reaction_types = (array) apply_filters( 'bndc_feed_reaction_types', [
	[ 'slug' => 'like', 'label' => __( 'Like', 'bandhan-community' ), 'emoji' => '', 'color' => '' ],
] );
?>
<div id="bc-feed-app"
	class="bc-feed-container"
	data-user-id="<?php echo esc_attr( $bndc_current_user_id ); ?>"
	data-nonce="<?php echo esc_attr( $bndc_nonce ); ?>"
	data-rest-url="<?php echo esc_url( rest_url( BNDC_REST_NS ) ); ?>"
	data-reactions="<?php echo esc_attr( wp_json_encode( array_values( $bndc_reaction_types ) ) ); ?>"
	data-backgrounds="<?php echo esc_attr( wp_json_encode( bndc_post_backgrounds() ) ); ?>"
	data-can-reshare="<?php echo apply_filters( 'bndc_reshare_enabled', is_user_logged_in() ) ? '1' : '0'; ?>"
	data-can-schedule="<?php echo apply_filters( 'bndc_can_schedule_posts', false ) ? '1' : '0'; ?>"
	data-can-feeling="<?php echo apply_filters( 'bndc_can_feeling', false ) ? '1' : '0'; ?>"
	data-feelings="<?php echo esc_attr( wp_json_encode( (object) apply_filters( 'bndc_composer_feelings', [] ) ) ); ?>"
	data-activities="<?php echo esc_attr( wp_json_encode( (object) apply_filters( 'bndc_composer_activities', [] ) ) ); ?>"
	<?php // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only filter. ?>
	data-hashtag="<?php echo esc_attr( isset( $_GET['hashtag'] ) ? sanitize_title( wp_unslash( $_GET['hashtag'] ) ) : '' ); ?>"
	data-bookmarks="<?php echo apply_filters( 'bndc_feed_bookmarks_view', false ) ? '1' : '0'; ?>"
	data-can-pin="<?php echo apply_filters( 'bndc_pin_enabled', false ) ? '1' : '0'; ?>"
	<?php // Base URL used to build single-post permalinks (?bndc_post=ID). Strips any existing bndc_post. ?>
	data-base="<?php echo esc_url( remove_query_arg( array( 'bndc_post' ) ) ); ?>"
	x-data="bndcFeed()"
	x-init="init()">

	<?php
	/**
	 * Fires before the feed composer.
	 *
	 * @since 1.0.0
	 * @param int $user_id Current user ID.
	 */
	do_action( 'bndc_before_feed', $bndc_current_user_id, 'global' );
	?>

	<!-- Saved view banner (Pro Bookmarks). -->
	<template x-if="bookmarksView">
		<div class="bc-saved-banner bc-card">
			<span class="bc-saved-banner__label">
				<?php esc_html_e( 'Your saved posts', 'bandhan-community' ); ?>
			</span>
		</div>
	</template>

	<!-- Single-post (permalink) view: back link to the full feed. -->
	<template x-if="singlePostId">
		<a class="bc-single-back" :href="baseUrl">
			<svg class="bc-single-back__icon" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M19 12H5"/><path d="M12 19l-7-7 7-7"/></svg>
			<span><?php esc_html_e( 'Back to feed', 'bandhan-community' ); ?></span>
		</a>
	</template>

	<?php if ( is_user_logged_in() ) : ?>
	<!-- Composer trigger — opens the create-post modal (Facebook style). Hidden in the Saved and single-post views. -->
	<div class="bc-composer-trigger bc-card" x-show="! bookmarksView && ! singlePostId">
		<?php bndc_avatar( $bndc_current_user_id, 44, 'bc-composer-trigger__avatar' ); ?>
		<button type="button" class="bc-composer-trigger__input" x-on:click="openComposer()">
			<?php esc_html_e( "What's on your mind?", 'bandhan-community' ); ?>
		</button>
		<!-- Scheduled posts manager entry (Pro: scheduling). -->
		<template x-if="canSchedule">
			<button type="button" class="bc-composer-trigger__scheduled" x-on:click="openScheduledManager()"
				:title="'<?php echo esc_js( __( 'Scheduled posts', 'bandhan-community' ) ); ?>'">
				<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>
				<span x-show="scheduledCount > 0" class="bc-composer-trigger__badge" x-text="scheduledCount"></span>
				<span class="bc-sr-only"><?php esc_html_e( 'Scheduled posts', 'bandhan-community' ); ?></span>
			</button>
		</template>
	</div>

	<!-- Create-post modal -->
	<template x-if="composerOpen">
		<div class="bc-overlay" x-on:click.self="closeComposer()" x-on:keydown.escape.window="closeComposer()"
			role="dialog" aria-modal="true" aria-labelledby="bc-composer-title">
			<div class="bc-modal bc-composer-modal">
				<div class="bc-modal__header">
					<h3 class="bc-modal__title" id="bc-composer-title"><?php esc_html_e( 'Create post', 'bandhan-community' ); ?></h3>
					<button class="bc-modal__close" x-on:click="closeComposer()" aria-label="<?php esc_attr_e( 'Close', 'bandhan-community' ); ?>"><?php bndc_icon( 'x', '', 18 ); ?></button>
				</div>

				<div class="bc-modal__body">
					<?php do_action( 'bndc_composer_before_content', 'feed' ); ?>

					<!-- Author + privacy -->
					<div class="bc-composer__author">
						<?php bndc_avatar( $bndc_current_user_id, 44, 'bc-composer__avatar' ); ?>
						<div class="bc-composer__author-meta">
							<span class="bc-composer__author-name">
								<?php echo esc_html( wp_get_current_user()->display_name ); ?><template x-if="selectedFeeling"><span class="bc-feeling-inline"><span x-text="feelingText(selectedFeeling)"></span> <span class="bc-feeling-inline__emoji" x-text="selectedFeeling.emoji"></span> <button type="button" class="bc-feeling-inline__clear" x-on:click="clearFeeling()" aria-label="<?php esc_attr_e( 'Remove feeling', 'bandhan-community' ); ?>">&times;</button></span></template>
							</span>
							<select x-model="newPostPrivacy" class="bc-select bc-select--sm" aria-label="<?php esc_attr_e( 'Post privacy', 'bandhan-community' ); ?>">
								<option value="public"><?php esc_html_e( 'Public', 'bandhan-community' ); ?></option>
								<option value="friends"><?php esc_html_e( 'Friends only', 'bandhan-community' ); ?></option>
								<option value="private"><?php esc_html_e( 'Only me', 'bandhan-community' ); ?></option>
							</select>
						</div>
					</div>

					<?php if ( bndc_rich_text_enabled() ) : ?>
					<!-- Rich-text formatting toolbar -->
					<div class="bc-rt-toolbar" role="toolbar" aria-label="<?php esc_attr_e( 'Text formatting', 'bandhan-community' ); ?>">
						<button type="button" class="bc-rt-btn" title="<?php esc_attr_e( 'Bold (Ctrl+B)', 'bandhan-community' ); ?>" x-on:click="rtWrap('**')"><strong>B</strong></button>
						<button type="button" class="bc-rt-btn" title="<?php esc_attr_e( 'Italic (Ctrl+I)', 'bandhan-community' ); ?>" x-on:click="rtWrap('*')"><em>I</em></button>
						<button type="button" class="bc-rt-btn bc-rt-btn--code" title="<?php esc_attr_e( 'Code', 'bandhan-community' ); ?>" x-on:click="rtWrap('`')">&lt;/&gt;</button>
						<button type="button" class="bc-rt-btn" title="<?php esc_attr_e( 'Strikethrough', 'bandhan-community' ); ?>" x-on:click="rtWrap('~~')"><s>S</s></button>
						<button type="button" class="bc-rt-btn" title="<?php esc_attr_e( 'Bulleted list', 'bandhan-community' ); ?>" x-on:click="rtList(false)">&bull;&#8211;</button>
						<button type="button" class="bc-rt-btn" title="<?php esc_attr_e( 'Numbered list', 'bandhan-community' ); ?>" x-on:click="rtList(true)">1.</button>
					</div>
					<?php endif; ?>

					<textarea
						class="bc-composer__input bc-composer__input--modal"
						:class="{ 'bc-composer__input--bg': postBg || postBgImage }"
						:style="postBgImage ? { backgroundImage: 'url(' + postBgImage.url + ')', backgroundSize: 'cover', backgroundPosition: 'center', color: '#fff' } : ( postBg ? { background: backgrounds[postBg] } : '' )"
						x-ref="composerText"
						x-model="newPostContent"
						placeholder="<?php esc_attr_e( "What's on your mind?", 'bandhan-community' ); ?>"
						rows="5"
						maxlength="<?php echo esc_attr( get_option( 'bndc_max_post_length', 5000 ) ); ?>"
						<?php if ( bndc_rich_text_enabled() ) : ?>x-on:keydown="rtKeydown($event)"<?php endif; ?>
							x-on:input="moderationNotice = ''"></textarea>

					<?php
					// Inline, under the field, and persistent — not a toast.
					// A member whose post was refused needs the reason to still
					// be on screen while they edit it; a message that fades
					// after four seconds leaves them looking at a composer that
					// simply refused to work.
					?>
					<div class="bc-composer__notice"
						:class="moderationSeverity === 'warn' ? 'bc-composer__notice--warn' : 'bc-composer__notice--block'"
						x-show="moderationNotice" x-cloak role="alert" aria-live="polite">
						<span class="bc-composer__notice-icon" aria-hidden="true">
							<?php bndc_icon( 'alert-circle', '', 16 ); ?>
						</span>
						<span x-text="moderationNotice"></span>
					</div>

					<!-- Background ("status card") swatches — text-only short posts. -->
					<div class="bc-bg-swatches" x-show="attachedMedia.length === 0 && ! showPollComposer" x-cloak>
						<button type="button" class="bc-bg-swatch bc-bg-swatch--none" :class="{ 'is-active': ! postBg && ! postBgImage }"
							x-on:click="postBg = ''; if (postBgImage) { URL.revokeObjectURL(postBgImage.url); postBgImage = null; }" aria-label="<?php esc_attr_e( 'No background', 'bandhan-community' ); ?>">Aa</button>
						<template x-for="(css, key) in backgrounds" :key="key">
							<button type="button" class="bc-bg-swatch" :class="{ 'is-active': postBg === key && ! postBgImage }"
								:style="{ background: css }" x-on:click="postBg = key; if (postBgImage) { URL.revokeObjectURL(postBgImage.url); postBgImage = null; }" :aria-label="key"></button>
						</template>
						<!-- Image background picker -->
						<input type="file" x-ref="bgImageInput" class="bc-sr-only" accept="image/*" x-on:change="handleBgImageSelect($event)">
						<button type="button" class="bc-bg-swatch bc-bg-swatch--image"
							:class="{ 'is-active': !! postBgImage }"
							:style="postBgImage ? { backgroundImage: 'url(' + postBgImage.url + ')' } : ''"
							x-on:click="$refs.bgImageInput.click()"
							aria-label="<?php esc_attr_e( 'Image background', 'bandhan-community' ); ?>">
							<svg x-show="! postBgImage" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><polyline points="21 15 16 10 5 21"/></svg>
						</button>
					</div>

					<!-- Hidden file input (opened by the Media module's toolbar button). -->
					<input
						id="bc-media-input-feed"
						type="file"
						x-ref="mediaInput"
						class="bc-sr-only"
						multiple
						accept="<?php echo esc_attr( bndc_media_accept_attr() ); ?>"
						x-on:change="handleMediaSelect($event)">

					<!-- Facebook-style photo/video grid preview -->
					<div class="bc-photo-grid"
						x-show="imageMedia.length > 0" x-cloak
						:class="'bc-photo-grid--' + Math.min(imageMedia.length, 5)">
						<template x-for="(media, photoIdx) in imageMedia.slice(0, 5)" :key="media.url">
							<div class="bc-photo-grid__item"
								:class="{ 'bc-photo-grid__item--more': photoIdx === 4 && imageMedia.length > 5 }"
								:data-more="photoIdx === 4 && imageMedia.length > 5 ? '+' + (imageMedia.length - 4) : null">
								<!-- Image -->
								<template x-if="! media.isVideo">
									<img :src="media.url" :alt="media.altText || media.name" loading="lazy">
								</template>
								<!-- Video -->
								<template x-if="media.isVideo">
									<video :src="media.url" muted playsinline></video>
								</template>
								<!-- Video play badge -->
								<template x-if="media.isVideo">
									<div class="bc-photo-grid__play" aria-hidden="true"></div>
								</template>
								<!-- Hover overlay -->
								<div class="bc-photo-grid__overlay">
									<button type="button" class="bc-photo-grid__edit-btn"
										x-on:click.stop="openMediaEdit(attachedMedia.indexOf(media))"
										:aria-label="'<?php echo esc_js( __( 'Edit', 'bandhan-community' ) ); ?> ' + media.name">
										<svg width="11" height="11" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M11 5l4 4L5 19H1v-4L11 5z"/><path d="M15 1l4 4"/></svg>
										<?php esc_html_e( 'Edit', 'bandhan-community' ); ?>
									</button>
									<button type="button" class="bc-photo-grid__remove-btn"
										x-on:click.stop="removeMedia(attachedMedia.indexOf(media))"
										:aria-label="removeLabel + ' ' + media.name">
										<svg width="12" height="12" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" aria-hidden="true"><line x1="4" y1="4" x2="16" y2="16"/><line x1="16" y1="4" x2="4" y2="16"/></svg>
									</button>
								</div>
							</div>
						</template>
					</div>

					<!-- Add more button (below grid, when images are attached but under limit) -->
					<label x-show="imageMedia.length > 0 && attachedMedia.length < maxMediaFiles" x-cloak
						class="bc-photo-grid-more-btn" for="bc-media-input-feed" style="display:inline-flex">
						<svg width="13" height="13" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" aria-hidden="true"><line x1="10" y1="3" x2="10" y2="17"/><line x1="3" y1="10" x2="17" y2="10"/></svg>
						<?php esc_html_e( 'Add photos/videos', 'bandhan-community' ); ?>
					</label>

					<!-- Doc-file attachment pills -->
					<div class="bc-docs-list" x-show="docMedia.length > 0" x-cloak>
						<template x-for="(media, index) in docMedia" :key="media.url">
							<div class="bc-composer__media-thumb bc-composer__media-thumb--file">
								<span class="bc-composer__media-file">
									<span class="bc-composer__media-file-ext" x-text="media.ext"></span>
									<span class="bc-composer__media-file-name" x-text="media.name"></span>
								</span>
								<button type="button" class="bc-composer__media-remove"
									x-on:click="removeMedia(attachedMedia.indexOf(media))"
									:aria-label="removeLabel + ' ' + media.name"><?php bndc_icon( 'x', '', 14 ); ?></button>
							</div>
						</template>
					</div>

					<!-- Photo edit modal -->
					<div class="bc-photo-edit-modal" x-show="mediaEditIndex !== null" x-cloak
						x-on:click.self="closeMediaEdit()" role="dialog" aria-modal="true"
						:aria-label="'<?php echo esc_js( __( 'Edit photo', 'bandhan-community' ) ); ?>'">
						<div class="bc-photo-edit-modal__inner" x-on:keydown.escape.window="closeMediaEdit()">
							<!-- Header -->
							<div class="bc-photo-edit-modal__header">
								<span><?php esc_html_e( 'Edit photo', 'bandhan-community' ); ?></span>
								<button type="button" class="bc-photo-edit-modal__close" x-on:click="closeMediaEdit()" aria-label="<?php esc_attr_e( 'Close', 'bandhan-community' ); ?>">
									<svg width="14" height="14" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" aria-hidden="true"><line x1="4" y1="4" x2="16" y2="16"/><line x1="16" y1="4" x2="4" y2="16"/></svg>
								</button>
							</div>
							<!-- Image preview -->
							<template x-if="mediaEditIndex !== null && attachedMedia[mediaEditIndex]">
								<div class="bc-photo-edit-modal__preview">
									<template x-if="! attachedMedia[mediaEditIndex].isVideo">
										<img :src="attachedMedia[mediaEditIndex].url" :alt="attachedMedia[mediaEditIndex].altText || ''" style="max-height:280px;max-width:100%;object-fit:contain">
									</template>
									<template x-if="attachedMedia[mediaEditIndex].isVideo">
										<video :src="attachedMedia[mediaEditIndex].url" controls muted style="max-height:280px;max-width:100%"></video>
									</template>
								</div>
							</template>
							<!-- Quick actions -->
							<div class="bc-photo-edit-modal__actions">
								<button type="button" class="bc-photo-edit-action bc-photo-edit-action--danger"
									x-on:click="removeMedia(mediaEditIndex); closeMediaEdit()">
									<svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><polyline points="5 7 5 17 15 17 15 7"/><line x1="3" y1="7" x2="17" y2="7"/><line x1="8" y1="7" x2="8" y2="4"/><line x1="12" y1="7" x2="12" y2="4"/><line x1="8" y1="4" x2="12" y2="4"/></svg>
									<?php esc_html_e( 'Remove', 'bandhan-community' ); ?>
								</button>
							</div>
							<!-- Alt text -->
							<div class="bc-photo-edit-modal__body">
								<label class="bc-photo-edit-modal__label" :for="'bc-alt-' + mediaEditIndex">
									<?php esc_html_e( 'Alternative text', 'bandhan-community' ); ?>
								</label>
								<textarea
									:id="'bc-alt-' + mediaEditIndex"
									class="bc-input"
									rows="3"
									maxlength="500"
									x-model="mediaEditAlt"
									placeholder="<?php esc_attr_e( 'Describe this photo for people who cannot see it…', 'bandhan-community' ); ?>"></textarea>
								<p class="bc-photo-edit-modal__hint"><?php esc_html_e( 'Alt text helps screen readers and improves accessibility.', 'bandhan-community' ); ?></p>
							</div>
							<!-- Footer -->
							<div class="bc-photo-edit-modal__footer">
								<button type="button" class="bc-btn bc-btn--ghost" x-on:click="closeMediaEdit()"><?php esc_html_e( 'Cancel', 'bandhan-community' ); ?></button>
								<button type="button" class="bc-btn bc-btn--primary" x-on:click="saveMediaAlt()"><?php esc_html_e( 'Done', 'bandhan-community' ); ?></button>
							</div>
						</div>
					</div>

					<!-- Poll composer -->
					<div class="bc-poll-composer bc-card bc-card--inset" x-show="showPollComposer" x-transition style="margin-top:var(--bc-space-3)" x-cloak>
						<p style="font-weight:600;font-size:var(--bc-text-sm);margin:0 0 var(--bc-space-3)"><?php esc_html_e( 'Create a poll', 'bandhan-community' ); ?></p>
						<input type="text" class="bc-input" style="margin-bottom:var(--bc-space-2)"
							x-model="pollQuestion"
							maxlength="200"
							placeholder="<?php esc_attr_e( 'Ask a question…', 'bandhan-community' ); ?>">
						<template x-for="(opt, i) in pollOptions" :key="i">
							<div style="display:flex;gap:var(--bc-space-2);margin-bottom:var(--bc-space-2)">
								<input type="text" class="bc-input" :placeholder="'<?php echo esc_js( __( 'Option', 'bandhan-community' ) ); ?> ' + (i+1)" x-model="pollOptions[i]" maxlength="100">
								<button type="button" class="bc-btn bc-btn--ghost bc-btn--icon" x-on:click="pollOptions.splice(i,1)" x-show="pollOptions.length > 2" :aria-label="'<?php echo esc_js( __( 'Remove option', 'bandhan-community' ) ); ?>'"><?php bndc_icon( 'x', '', 14 ); ?></button>
							</div>
						</template>
						<button type="button" class="bc-btn bc-btn--secondary bc-btn--sm" x-show="pollOptions.length < 10" x-on:click="pollOptions.push('')" style="margin-bottom:var(--bc-space-3)">
							+ <?php esc_html_e( 'Add option', 'bandhan-community' ); ?>
						</button>
						<div style="display:flex;align-items:center;gap:var(--bc-space-3)">
							<label class="bc-label" style="display:flex;align-items:center;gap:var(--bc-space-2);font-size:var(--bc-text-sm)">
								<input type="checkbox" x-model="pollMultiple"> <?php esc_html_e( 'Allow multiple choices', 'bandhan-community' ); ?>
							</label>
							<button type="button" class="bc-btn bc-btn--ghost bc-btn--sm" style="margin-left:auto" x-on:click="showPollComposer=false;pollQuestion='';pollOptions=['',''];pollMultiple=false">
								<?php esc_html_e( 'Cancel', 'bandhan-community' ); ?>
							</button>
						</div>
					</div>

					<!-- Attach toolbar (Photo / Poll / GIF / Location, added by modules) -->
					<div class="bc-composer__toolbar bc-composer__toolbar--modal <?php echo 'icon_text' === get_option( 'bndc_composer_toolbar_style', 'icon' ) ? 'bc-composer__toolbar--labels' : ''; ?>"
						x-on:click.capture="
							$event.target.closest('#bc-poll-btn')     && (togglePollComposer(), $event.stopPropagation());
							$event.target.closest('#bc-feeling-btn')  && (openFeelingModal(),   $event.stopPropagation());
							$event.target.closest('#bc-gif-btn')      && (toggleGif(),          $event.stopPropagation());
							$event.target.closest('#bc-location-btn') && (toggleLocation(),     $event.stopPropagation())
						">
						<?php do_action( 'bndc_composer_toolbar_buttons', 'feed' ); ?>

						<!-- Emoji picker -->
						<div class="bc-emoji-wrap" x-on:click.outside="showEmoji = false">
							<button type="button" id="bc-emoji-btn" class="bc-composer__tool-btn" x-on:click="toggleEmoji()"
								:class="{ 'is-active': showEmoji }"
								:aria-expanded="showEmoji ? 'true' : 'false'" aria-label="<?php esc_attr_e( 'Add emoji', 'bandhan-community' ); ?>">
								<span class="bc-emoji-btn__face" aria-hidden="true">&#128578;</span>
								<span class="bc-composer__tool-label"><?php esc_html_e( 'Emoji', 'bandhan-community' ); ?></span>
							</button>
							<div class="bc-emoji-pop" x-show="showEmoji" x-cloak x-transition.opacity aria-label="<?php esc_attr_e( 'Emoji', 'bandhan-community' ); ?>">
								<emoji-picker class="bc-emoji-picker light" data-source="<?php echo esc_attr( BNDC_PLUGIN_URL . 'public/assets/vendor/emoji-picker-element/data.json' ); ?>" x-on:emoji-click="insertEmoji($event.detail.unicode)"></emoji-picker>
							</div>
						</div>

						<!-- Schedule toggle (Pro: scheduling). -->
						<template x-if="canSchedule">
							<button type="button" id="bc-schedule-btn" class="bc-composer__tool-btn" :class="{ 'is-active': showSchedule || scheduledAt }"
								x-on:click="toggleSchedule()" :aria-expanded="showSchedule ? 'true' : 'false'"
								aria-label="<?php esc_attr_e( 'Schedule post', 'bandhan-community' ); ?>">
								<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>
								<span class="bc-composer__tool-label"><?php esc_html_e( 'Schedule', 'bandhan-community' ); ?></span>
							</button>
						</template>
					</div>

					<!-- Schedule picker panel (Pro: scheduling). -->
					<template x-if="canSchedule">
						<div class="bc-schedule-panel bc-card bc-card--inset" x-show="showSchedule" x-transition x-cloak>
							<label class="bc-schedule-panel__label" for="bc-schedule-input">
								<?php esc_html_e( 'Publish on', 'bandhan-community' ); ?>
							</label>
							<div class="bc-schedule-panel__row">
								<input type="datetime-local" id="bc-schedule-input" class="bc-input bc-schedule-panel__input"
									x-model="scheduledAt" :min="scheduleMin">
								<button type="button" class="bc-btn bc-btn--ghost bc-btn--sm" x-show="scheduledAt"
									x-on:click="clearSchedule()"><?php esc_html_e( 'Clear', 'bandhan-community' ); ?></button>
							</div>
							<p class="bc-schedule-panel__hint" x-show="scheduledAt" x-cloak>
								<?php esc_html_e( 'This post will be published automatically at the time you choose.', 'bandhan-community' ); ?>
							</p>
						</div>
					</template>

					<?php
					/**
					 * bndc_composer_panels — Pro modules inject their UI panels here
					 * (GIF picker, location search, mention dropdown, etc.).
					 * Only fires when the relevant Pro module is active, which ensures
					 * no Alpine expressions reference undefined state.
					 */
					do_action( 'bndc_composer_panels', 'feed' );
					?>

					<?php do_action( 'bndc_composer_after_content', 'feed' ); ?>
				</div>

				<div class="bc-modal__footer bc-composer-modal__footer">
					<!-- Character ring + count -->
					<div class="bc-char-ring-wrap" x-show="newPostContent.length > 0" x-cloak>
						<svg class="bc-char-ring" viewBox="0 0 36 36" aria-hidden="true">
							<circle class="bc-char-ring__track" cx="18" cy="18" r="15.9"/>
							<circle class="bc-char-ring__fill"  cx="18" cy="18" r="15.9"
								:style="`stroke-dashoffset: ${100 - Math.min(newPostContent.length / maxLength * 100, 100)}`"
								:class="{ 'bc-char-ring__fill--warn': newPostContent.length > maxLength * 0.9 }"/>
						</svg>
						<span class="bc-char-ring__count"
							x-show="newPostContent.length > maxLength * 0.8"
							x-text="maxLength - newPostContent.length"
							:class="{ 'bc-char-ring__count--warn': newPostContent.length > maxLength * 0.9 }"
							x-cloak></span>
					</div>

					<button
						class="bc-btn bc-btn--primary bc-composer-modal__post-btn"
						:disabled="( ! newPostContent.trim() && attachedMedia.length === 0 ) || posting"
						x-on:click="submitPost()"
						:class="{ 'bc-btn--loading': posting }">
						<span x-show="! scheduledAt"><?php esc_html_e( 'Post', 'bandhan-community' ); ?></span>
						<span x-show="scheduledAt" x-cloak><?php esc_html_e( 'Schedule', 'bandhan-community' ); ?></span>
					</button>
				</div>
			</div>
		</div>
	</template>

	<!-- Scheduled posts manager modal (Pro: scheduling). -->
	<template x-if="canSchedule && showScheduledManager">
		<div class="bc-modal-overlay" x-on:click.self="closeScheduledManager()" x-transition.opacity
			role="dialog" aria-modal="true" aria-labelledby="bc-scheduled-title">
			<div class="bc-modal bc-scheduled-modal">
				<div class="bc-modal__header">
					<h3 class="bc-modal__title" id="bc-scheduled-title"><?php esc_html_e( 'Scheduled posts', 'bandhan-community' ); ?></h3>
					<button type="button" class="bc-modal__close" x-on:click="closeScheduledManager()"
						aria-label="<?php esc_attr_e( 'Close', 'bandhan-community' ); ?>">&times;</button>
				</div>
				<div class="bc-modal__body bc-scheduled-modal__body">
					<template x-if="scheduledLoading">
						<p class="bc-scheduled-empty"><?php esc_html_e( 'Loading…', 'bandhan-community' ); ?></p>
					</template>
					<template x-if="! scheduledLoading && scheduledPosts.length === 0">
						<p class="bc-scheduled-empty"><?php esc_html_e( 'You have no scheduled posts.', 'bandhan-community' ); ?></p>
					</template>
					<template x-for="post in scheduledPosts" :key="post.id">
						<div class="bc-scheduled-item">
							<div class="bc-scheduled-item__main">
								<p class="bc-scheduled-item__excerpt" x-text="post.excerpt || '<?php echo esc_js( __( '(media / no text)', 'bandhan-community' ) ); ?>'"></p>
								<p class="bc-scheduled-item__time">
									<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>
									<span x-text="post._displayLocal"></span>
								</p>
								<div class="bc-scheduled-item__edit" x-show="post._editing" x-cloak>
									<input type="datetime-local" class="bc-input" x-model="post._newAt" :min="scheduleMin">
									<button type="button" class="bc-btn bc-btn--primary bc-btn--sm" x-on:click="saveReschedule(post)"><?php esc_html_e( 'Save', 'bandhan-community' ); ?></button>
									<button type="button" class="bc-btn bc-btn--ghost bc-btn--sm" x-on:click="post._editing = false"><?php esc_html_e( 'Cancel', 'bandhan-community' ); ?></button>
								</div>
							</div>
							<div class="bc-scheduled-item__actions" x-show="! post._editing">
								<button type="button" class="bc-btn bc-btn--ghost bc-btn--sm" x-on:click="post._newAt = post._inputLocal; post._editing = true"><?php esc_html_e( 'Reschedule', 'bandhan-community' ); ?></button>
								<button type="button" class="bc-btn bc-btn--ghost bc-btn--sm" x-on:click="publishNow(post)"><?php esc_html_e( 'Publish now', 'bandhan-community' ); ?></button>
								<button type="button" class="bc-btn bc-btn--ghost bc-btn--sm bc-scheduled-item__cancel" x-on:click="cancelScheduled(post)"><?php esc_html_e( 'Cancel', 'bandhan-community' ); ?></button>
							</div>
						</div>
					</template>
				</div>
			</div>
		</div>
	</template>

	<!-- Feeling / activity picker (Pro: feelings). -->
	<template x-if="canFeeling && showFeelingModal">
		<div class="bc-modal-overlay" x-on:click.self="closeFeelingModal()" x-transition.opacity
			role="dialog" aria-modal="true" aria-labelledby="bc-feeling-title">
			<div class="bc-modal bc-feeling-modal">
				<div class="bc-modal__header bc-feeling-modal__header">
					<button type="button" class="bc-modal__close" x-on:click="feelingBack()" aria-label="<?php esc_attr_e( 'Back', 'bandhan-community' ); ?>">
						<span x-show="activityDraft">&larr;</span><span x-show="! activityDraft">&times;</span>
					</button>
					<h3 class="bc-modal__title" id="bc-feeling-title"
						x-text="activityDraft ? activityDraft.prompt : (feelingTab === 'activities' ? '<?php echo esc_js( __( 'What are you doing?', 'bandhan-community' ) ); ?>' : '<?php echo esc_js( __( 'How are you feeling?', 'bandhan-community' ) ); ?>')"></h3>
					<span class="bc-feeling-modal__spacer"></span>
				</div>
				<div class="bc-modal__body bc-feeling-modal__body">
					<!-- Activity detail step -->
					<template x-if="activityDraft">
						<div class="bc-feeling-detail">
							<div class="bc-feeling-detail__head">
								<span class="bc-feeling-detail__emoji" x-text="activityDraft.emoji"></span>
								<span class="bc-feeling-detail__label" x-text="activityDraft.label"></span>
							</div>
							<input type="text" class="bc-input" x-model="activityDetail" :placeholder="activityDraft.prompt"
								x-on:keydown.enter.prevent="confirmActivity()" x-ref="activityInput">
							<button type="button" class="bc-btn bc-btn--primary" x-on:click="confirmActivity()"><?php esc_html_e( 'Done', 'bandhan-community' ); ?></button>
						</div>
					</template>

					<!-- Tabs + list -->
					<template x-if="! activityDraft">
						<div>
							<div class="bc-feeling-tabs" role="tablist">
								<button type="button" class="bc-feeling-tab" :class="{ 'is-active': feelingTab === 'feelings' }"
									x-on:click="feelingTab = 'feelings'" role="tab"><?php esc_html_e( 'Feelings', 'bandhan-community' ); ?></button>
								<button type="button" class="bc-feeling-tab" :class="{ 'is-active': feelingTab === 'activities' }"
									x-on:click="feelingTab = 'activities'" role="tab"><?php esc_html_e( 'Activities', 'bandhan-community' ); ?></button>
							</div>

							<div class="bc-feeling-search">
								<?php bndc_icon( 'search', 'bc-feeling-search__icon', 16 ); ?>
								<input type="search" class="bc-feeling-search__input" x-model="feelingSearch"
									placeholder="<?php esc_attr_e( 'Search', 'bandhan-community' ); ?>">
							</div>

							<!-- Feelings grid -->
							<div class="bc-feeling-grid" x-show="feelingTab === 'feelings'">
								<template x-for="f in filteredFeelings" :key="f.key">
									<button type="button" class="bc-feeling-item" x-on:click="pickFeeling(f)">
										<span class="bc-feeling-item__emoji" x-text="f.emoji"></span>
										<span class="bc-feeling-item__label" x-text="f.label"></span>
									</button>
								</template>
								<p class="bc-feeling-empty" x-show="filteredFeelings.length === 0"><?php esc_html_e( 'No matches.', 'bandhan-community' ); ?></p>
							</div>

							<!-- Activities list -->
							<div class="bc-feeling-list" x-show="feelingTab === 'activities'">
								<template x-for="a in filteredActivities" :key="a.key">
									<button type="button" class="bc-feeling-row" x-on:click="startActivity(a)">
										<span class="bc-feeling-row__emoji" x-text="a.emoji"></span>
										<span class="bc-feeling-row__label" x-text="a.label"></span>
										<span class="bc-feeling-row__chev"><?php bndc_icon( 'chevron-right', '', 14 ); ?></span>
									</button>
								</template>
								<p class="bc-feeling-empty" x-show="filteredActivities.length === 0"><?php esc_html_e( 'No matches.', 'bandhan-community' ); ?></p>
							</div>
						</div>
					</template>
				</div>
			</div>
		</div>
	</template>
	<?php endif; ?>

	<!-- Hashtag filter banner -->
	<template x-if="hashtag">
		<div class="bc-hashtag-banner bc-card">
			<span class="bc-hashtag-banner__label">
				<?php esc_html_e( 'Posts tagged', 'bandhan-community' ); ?>
				<strong x-text="'#' + hashtag"></strong>
			</span>
			<a class="bc-hashtag-banner__clear" href="<?php echo esc_url( remove_query_arg( 'hashtag' ) ); ?>">
				<?php esc_html_e( 'Clear', 'bandhan-community' ); ?>
			</a>
		</div>
	</template>

	<?php
	// Feed filter tabs (Settings → Feed). Hidden in Saved and single-post views.
	$bndc_tabs_enabled = (bool) get_option( 'bndc_feed_filter_tabs', true );
	$bndc_tabs         = [];
	if ( $bndc_tabs_enabled ) {
		if ( get_option( 'bndc_feed_tab_following', true ) && is_user_logged_in() && get_option( 'bndc_enable_follow', true ) ) {
			$bndc_tabs['following'] = __( 'Following', 'bandhan-community' );
		}
		if ( get_option( 'bndc_feed_tab_trending', true ) ) {
			$bndc_tabs['trending'] = __( 'Trending', 'bandhan-community' );
		}
		if ( get_option( 'bndc_feed_tab_media', true ) ) {
			$bndc_tabs['media'] = __( 'Media', 'bandhan-community' );
		}
	}
	?>
	<?php if ( $bndc_tabs ) : ?>
	<div class="bc-feed-tabs" role="tablist" aria-label="<?php esc_attr_e( 'Filter feed', 'bandhan-community' ); ?>"
		x-show="! bookmarksView && ! singlePostId && ! hashtag" x-cloak>
		<button type="button" class="bc-feed-tabs__tab" role="tab"
			:class="{ 'is-active': ! feedFilter }" :aria-selected="! feedFilter"
			x-on:click="setFeedFilter('')"><?php esc_html_e( 'All', 'bandhan-community' ); ?></button>
		<?php foreach ( $bndc_tabs as $bndc_tab_key => $bndc_tab_label ) : ?>
		<button type="button" class="bc-feed-tabs__tab" role="tab"
			:class="{ 'is-active': feedFilter === '<?php echo esc_js( $bndc_tab_key ); ?>' }"
			:aria-selected="feedFilter === '<?php echo esc_js( $bndc_tab_key ); ?>'"
			x-on:click="setFeedFilter('<?php echo esc_js( $bndc_tab_key ); ?>')"><?php echo esc_html( $bndc_tab_label ); ?></button>
		<?php endforeach; ?>
	</div>
	<?php endif; ?>

	<!-- Feed items -->
	<div class="bc-feed" role="feed" aria-label="<?php esc_attr_e( 'Community feed', 'bandhan-community' ); ?>">

		<!-- Skeleton loaders while loading -->
		<template x-if="loading && activities.length === 0">
			<div>
				<?php for ( $bndc_i = 0; $bndc_i < 3; $bndc_i++ ) : ?>
				<div class="bc-card bc-skeleton-card" aria-hidden="true">
					<div class="bc-skeleton bc-skeleton__avatar"></div>
					<div class="bc-skeleton__body">
						<div class="bc-skeleton bc-skeleton__line bc-skeleton__line--title"></div>
						<div class="bc-skeleton bc-skeleton__line"></div>
						<div class="bc-skeleton bc-skeleton__line bc-skeleton__line--short"></div>
					</div>
				</div>
				<?php endfor; ?>
			</div>
		</template>

		<!-- New posts banner (auto-polled) -->
		<div class="bc-newposts" x-show="newPosts.length > 0" x-transition x-cloak>
			<button type="button" class="bc-newposts__btn" x-on:click="showNewPosts()">
				<?php bndc_icon( 'arrow-right', 'bc-newposts__icon', 16 ); ?>
				<span x-text="newPosts.length === 1
					? '<?php echo esc_js( __( 'Show 1 new post', 'bandhan-community' ) ); ?>'
					: '<?php echo esc_js( __( 'Show', 'bandhan-community' ) ); ?> ' + newPosts.length + ' <?php echo esc_js( __( 'new posts', 'bandhan-community' ) ); ?>'"></span>
			</button>
		</div>

		<!-- Activity items. display:contents wrapper: x-for needs one root, but
		     an item renders as EITHER a normal activity article OR a sponsored
		     card (Pro Ads module injects is_ad pseudo-items via bndc_feed_response). -->
		<template x-for="activity in activities" :key="activity.id">
			<div style="display:contents">

			<!-- Sponsored card (Pro Ads) -->
			<template x-if="activity.is_ad">
				<div class="bc-card bc-ad-card" x-init="activity.ad_impression_url && fetch(activity.ad_impression_url, { method: 'POST', credentials: 'same-origin' }).catch(function(){})">
					<div class="bc-ad-card__badge"><?php esc_html_e( 'Sponsored', 'bandhan-community' ); ?></div>
					<template x-if="activity.ad_image">
						<a :href="activity.ad_click_url || null" target="_blank" rel="noopener nofollow sponsored">
							<img class="bc-ad-card__image" :src="activity.ad_image" :alt="activity.ad_alt || activity.ad_title" loading="lazy">
						</a>
					</template>
					<template x-if="activity.ad_html">
						<div class="bc-ad-card__html" x-html="activity.ad_html"></div>
					</template>
					<template x-if="activity.ad_title">
						<div class="bc-ad-card__title">
							<template x-if="activity.ad_click_url">
								<a :href="activity.ad_click_url" target="_blank" rel="noopener nofollow sponsored" x-text="activity.ad_title"></a>
							</template>
							<template x-if="!activity.ad_click_url">
								<span x-text="activity.ad_title"></span>
							</template>
						</div>
					</template>
				</div>
			</template>

			<template x-if="!activity.is_ad">
			<article class="bc-card bc-activity-item" :data-id="activity.id">

				<?php do_action( 'bndc_before_activity_item', null ); ?>

				<!-- Pinned badge (Pro) — shown when the post has been pinned by an admin or group admin -->
				<template x-if="activity.is_pinned">
					<div class="bc-pin-badge" role="note">
						<svg width="12" height="12" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M16 12V4h1V2H7v2h1v8l-2 2v2h5.2v6h1.6v-6H18v-2l-2-2z"/></svg>
						<?php esc_html_e( 'Pinned post', 'bandhan-community' ); ?>
					</div>
				</template>

				<!-- Header -->
				<div class="bc-activity-item__header">
					<img
						:src="activity.author_avatar"
						:alt="activity.author_name"
						class="bc-avatar bc-avatar--md"
						loading="lazy"
						width="40"
						height="40">
					<div class="bc-activity-item__meta">
						<span class="bc-activity-item__authorrow">
								<a :href="'/members/' + activity.author_username + '/'" class="bc-activity-item__author" x-text="activity.author_name"></a>
								<!-- "in [Group Name]" badge: visible when the post came from a group. -->
								<template x-if="activity.group_id && activity.group_name">
									<span class="bc-activity-item__in-group">
										<svg width="10" height="10" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="9 18 15 12 9 6"/></svg>
										<a :href="activity.group_url" class="bc-activity-item__group-link" x-text="activity.group_name"></a>
									</span>
								</template>
								<template x-if="activity.feeling"><span class="bc-activity-feeling"><span x-text="feelingText(activity.feeling)"></span> <span x-text="activity.feeling.emoji"></span></span></template>
								<span class="bc-activity-item__action" x-show="activity.is_stream" x-html="activity.content" x-cloak></span>
							</span>
							<div class="bc-activity-item__byline">
							<a class="bc-activity-item__time" :href="postUrl(activity.id)" title="<?php esc_attr_e( 'Open this post', 'bandhan-community' ); ?>" x-text="timeAgo(activity.created_at)"></a>
							<template x-if="activity.is_edited">
								<span style="display:contents">
									<span class="bc-activity-item__dot" aria-hidden="true">·</span>
									<span class="bc-activity-item__edited"><?php esc_html_e( 'Edited', 'bandhan-community' ); ?></span>
								</span>
							</template>
							<!-- Location badge (Pro) — click to open map popup -->
							<template x-if="activity.location && activity.location.name">
								<span>
									<span class="bc-activity-item__dot" aria-hidden="true">·</span>
									<span class="bc-location-badge" x-data="{ mapOpen: false }">
										<button type="button" class="bc-activity-location"
											x-on:click.stop="mapOpen = !mapOpen"
											:aria-expanded="mapOpen"
											:title="activity.location.name">
											<?php bndc_icon( 'map-pin', '', 14 ); ?> <span x-text="activity.location.short || activity.location.name"></span>
										</button>
										<div class="bc-location-map-popup" x-show="mapOpen" x-cloak
											x-transition:enter="bc-popup-enter" x-transition:enter-start="bc-popup-enter-start" x-transition:enter-end="bc-popup-enter-end"
											x-transition:leave="bc-popup-leave" x-transition:leave-start="bc-popup-leave-start" x-transition:leave-end="bc-popup-leave-end"
											x-on:click.outside="mapOpen = false"
											role="dialog" :aria-label="activity.location.name">
											<!-- Map iframe: only mounted when open to avoid loading all maps on page load -->
											<template x-if="mapOpen && activity.location.embed_url">
												<iframe class="bc-location-map-popup__iframe"
													:src="activity.location.embed_url"
													loading="lazy"
													:title="'<?php echo esc_js( __( 'Map of', 'bandhan-community' ) ); ?> ' + (activity.location.short || activity.location.name)"
													frameborder="0" scrolling="no"
													marginheight="0" marginwidth="0"></iframe>
											</template>
											<div class="bc-location-map-popup__footer">
												<p class="bc-location-map-popup__name" x-text="activity.location.name"></p>
												<div class="bc-location-map-popup__links">
													<a :href="activity.location.gmap_url"
														class="bc-location-map-popup__link bc-location-map-popup__link--gmap"
														target="_blank" rel="noopener noreferrer"
														x-on:click.stop>
														<?php esc_html_e( 'Google Maps', 'bandhan-community' ); ?>
													</a>
													<a :href="'https://www.openstreetmap.org/' + activity.location.osm_type + '/' + activity.location.osm_id"
														class="bc-location-map-popup__link bc-location-map-popup__link--osm"
														target="_blank" rel="noopener noreferrer"
														x-on:click.stop>
														<?php esc_html_e( 'OpenStreetMap', 'bandhan-community' ); ?>
													</a>
												</div>
											</div>
										</div>
									</span>
								</span>
							</template>
							<span class="bc-activity-item__dot" aria-hidden="true">·</span>
							<span class="bc-activity-item__privacy" x-cloak
								x-show="(activity.privacy || 'public') === 'public'"
								title="<?php esc_attr_e( 'Public', 'bandhan-community' ); ?>"
								aria-label="<?php esc_attr_e( 'Public', 'bandhan-community' ); ?>" role="img">
								<?php bndc_icon( 'globe', '', 12 ); ?>
							</span>
							<span class="bc-activity-item__privacy" x-cloak
								x-show="activity.privacy === 'friends'"
								title="<?php esc_attr_e( 'Friends', 'bandhan-community' ); ?>"
								aria-label="<?php esc_attr_e( 'Friends', 'bandhan-community' ); ?>" role="img">
								<?php bndc_icon( 'users', '', 12 ); ?>
							</span>
							<span class="bc-activity-item__privacy" x-cloak
								x-show="activity.privacy === 'private'"
								title="<?php esc_attr_e( 'Only me', 'bandhan-community' ); ?>"
								aria-label="<?php esc_attr_e( 'Only me', 'bandhan-community' ); ?>" role="img">
								<?php bndc_icon( 'lock', '', 12 ); ?>
							</span>
						</div>
					</div>
					<?php if ( is_user_logged_in() ) : ?>
					<div class="bc-activity-item__menu bc-dropdown">
						<button class="bc-btn bc-btn--ghost bc-btn--icon"
							:aria-label="'<?php esc_attr_e( 'Options', 'bandhan-community' ); ?>'"
							:aria-expanded="activity.showMenu ? 'true' : 'false'"
							x-on:click="toggleMenu(activity)">
							<?php bndc_icon( 'dots' ); ?>
						</button>
						<div class="bc-dropdown__menu" x-show="activity.showMenu" x-transition x-cloak
							x-on:click.outside="activity.showMenu = false">
							<button type="button" class="bc-dropdown__item"
								x-show="canManage(activity) && ! activity.is_stream"
								x-on:click="startEdit(activity)">
								<?php bndc_icon( 'pencil', '', 15 ); ?> <?php esc_html_e( 'Edit post', 'bandhan-community' ); ?>
							</button>
							<button type="button" class="bc-dropdown__item bc-dropdown__item--danger"
								x-show="canManage(activity)"
								x-on:click="deletePost(activity)">
								<?php bndc_icon( 'trash', '', 15 ); ?> <?php esc_html_e( 'Delete post', 'bandhan-community' ); ?>
							</button>
							<button type="button" class="bc-dropdown__item"
								x-show="activity.user_id !== currentUserId"
								x-on:click="reportPost(activity)">
								<?php bndc_icon( 'flag', '', 15 ); ?> <?php esc_html_e( 'Report post', 'bandhan-community' ); ?>
							</button>
							<!-- Pin/Unpin (Pro) — shown only when bndc_pin_enabled filter returns true
							     and the current user has permission to pin this specific post.
							     activity.can_pin is set per-post by PinModule via bndc_activity_formatted. -->
							<button type="button" class="bc-dropdown__item"
								x-show="canPin && activity.can_pin && ! activity.is_pinned && ! activity.is_stream"
								x-on:click="pinPost(activity)">
								<svg width="14" height="14" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true" style="flex-shrink:0"><path d="M16 12V4h1V2H7v2h1v8l-2 2v2h5.2v6h1.6v-6H18v-2l-2-2z"/></svg>
								<?php esc_html_e( 'Pin post', 'bandhan-community' ); ?>
							</button>
							<button type="button" class="bc-dropdown__item"
								x-show="canPin && activity.can_pin && activity.is_pinned"
								x-on:click="unpinPost(activity)">
								<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" style="flex-shrink:0"><line x1="2" y1="2" x2="22" y2="22"/><path d="M16 12V4h1V2H7v2h1v5.17"/><path d="M13.2 18H18v-2l-2-2v-1.83M8 2H7v2h1v.83"/><path d="M12 20v-6H9.8"/></svg>
								<?php esc_html_e( 'Unpin post', 'bandhan-community' ); ?>
							</button>
						</div>
					</div>
					<?php endif; ?>
				</div>

				<!-- Tagged users row (Pro: shown when activity.tags is non-empty) -->
				<template x-if="activity.tags && activity.tags.length">
					<div class="bc-activity-tags">
						<span class="bc-activity-tags__with"><?php esc_html_e( 'with', 'bandhan-community' ); ?></span>
						<template x-for="(tag, idx) in activity.tags" :key="tag.id">
							<span>
								<a :href="'/members/' + tag.username + '/'" class="bc-activity-tags__link" x-text="tag.name"></a><span x-show="idx < activity.tags.length - 1">,&nbsp;</span>
							</span>
						</template>
					</div>
				</template>

				<!-- Content -->
				<div class="bc-activity-item__content" x-html="activity.content" x-show="! activity.editing && ! activity.is_stream && activity.content" x-on:click="onMediaClick($event)"></div>

				<!-- GIF attachment (Pro) -->
				<template x-if="activity.gif && activity.gif.url">
					<div class="bc-activity-gif">
						<img
							:src="activity.gif.url"
							:alt="activity.gif.title || 'GIF'"
							class="bc-activity-gif__img"
							loading="lazy">
					</div>
				</template>

				<!-- Link preview card (Pro) — shown when the post contains a URL and no media -->
				<template x-if="activity.link_preview">
					<div class="bc-link-preview" x-data="bndcVideoCard(activity.link_preview)" x-init="init()">

						<!-- A recognised video: the thumbnail becomes a play button.
						     In click mode the player is not loaded until it is
						     pressed, so a feed full of videos costs nothing and the
						     provider is not contacted for people who never watch. -->
						<template x-if="activity.link_preview.embed && ! playing">
							<button type="button" class="bc-link-preview__play-btn"
								x-on:click.stop="play()"
								:aria-label="'<?php echo esc_js( __( 'Play', 'bandhan-community' ) ); ?> ' + activity.link_preview.title">
								<img class="bc-link-preview__image" :src="activity.link_preview.image" alt="" loading="lazy">
								<span class="bc-link-preview__play" aria-hidden="true">
									<svg viewBox="0 0 24 24" width="30" height="30"><path d="M8 5.5v13l11-6.5-11-6.5Z" fill="currentColor"/></svg>
								</span>
							</button>
						</template>

						<template x-if="activity.link_preview.embed && playing">
							<div class="bc-link-preview__frame">
								<iframe :src="frameSrc"
									:title="activity.link_preview.title"
									frameborder="0" allowfullscreen
									allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture"
									referrerpolicy="strict-origin-when-cross-origin"></iframe>
							</div>
						</template>

						<!-- Anything else keeps the plain image. -->
						<template x-if="! activity.link_preview.embed && activity.link_preview.image">
							<a :href="activity.link_preview.url" target="_blank" rel="noopener noreferrer nofollow" x-on:click.stop>
								<img class="bc-link-preview__image" :src="activity.link_preview.image" alt="" loading="lazy">
							</a>
						</template>

						<a class="bc-link-preview__body" :href="activity.link_preview.url"
							target="_blank" rel="noopener noreferrer nofollow" x-on:click.stop>
							<span class="bc-link-preview__site" x-text="activity.link_preview.site"></span>
							<span class="bc-link-preview__title" x-text="activity.link_preview.title"></span>
							<span class="bc-link-preview__desc" x-show="activity.link_preview.description" x-text="activity.link_preview.description"></span>
						</a>
					</div>
				</template>

				<!-- Inline map card (Pro) — shown when post has location with embed URL -->
				<template x-if="activity.location && activity.location.embed_url">
					<div class="bc-activity-map-card" x-data="{ mapLoaded: false }">
						<div class="bc-activity-map-card__placeholder" x-show="! mapLoaded" x-on:click="mapLoaded = true" role="button" tabindex="0" x-on:keydown.enter="mapLoaded = true">
							<?php bndc_icon( 'map-pin', 'bc-activity-map-card__pin', 20 ); ?>
							<div class="bc-activity-map-card__info">
								<span class="bc-activity-map-card__label" x-text="activity.location.short || activity.location.name"></span>
								<span class="bc-activity-map-card__hint"><?php esc_html_e( 'Tap to view map', 'bandhan-community' ); ?></span>
							</div>
						</div>
						<template x-if="mapLoaded">
							<div class="bc-activity-map-card__frame-wrap">
								<iframe
									:src="activity.location.embed_url"
									class="bc-activity-map-card__iframe"
									loading="lazy"
									frameborder="0" scrolling="no"
									marginheight="0" marginwidth="0"
									:title="'<?php echo esc_js( __( 'Map of', 'bandhan-community' ) ); ?> ' + (activity.location.short || activity.location.name)">
								</iframe>
								<div class="bc-activity-map-card__footer">
									<a :href="activity.location.gmap_url" class="bc-activity-map-card__link" target="_blank" rel="noopener noreferrer" x-on:click.stop><?php esc_html_e( 'Google Maps', 'bandhan-community' ); ?></a>
									<a :href="'https://www.openstreetmap.org/' + activity.location.osm_type + '/' + activity.location.osm_id" class="bc-activity-map-card__link" target="_blank" rel="noopener noreferrer" x-on:click.stop><?php esc_html_e( 'OpenStreetMap', 'bandhan-community' ); ?></a>
								</div>
							</div>
						</template>
					</div>
				</template>

				<!-- Reshared (embedded original) post -->
				<template x-if="activity.is_share && activity.shared">
					<div class="bc-reshare">
						<template x-if="activity.shared.available">
							<div class="bc-reshare__inner">
								<div class="bc-reshare__header">
									<img :src="activity.shared.author_avatar" :alt="activity.shared.author_name"
										class="bc-avatar bc-avatar--sm" width="32" height="32" loading="lazy">
									<div class="bc-reshare__meta">
										<a :href="'/members/' + activity.shared.author_username + '/'"
											class="bc-reshare__author" x-text="activity.shared.author_name"></a>
										<span class="bc-reshare__time" x-text="timeAgo(activity.shared.created_at)"></span>
									</div>
								</div>
								<div class="bc-reshare__content" x-html="activity.shared.content" x-on:click="onMediaClick($event)"></div>

								<!-- Stream card embedded in a reshare (group join/create, friendship) -->
								<template x-if="activity.shared.is_stream && activity.shared.stream_card && activity.shared.stream_card.kind === 'group'">
									<div class="bc-groupcard bc-groupcard--shared"
										:style="'--bc-groupcard-cover:' + (activity.shared.stream_card.color || '') + ';--bc-groupcard-avatar:' + (activity.shared.stream_card.avatar_color || '')">
										<a class="bc-groupcard__cover" :href="activity.shared.stream_card.url"
											:style="activity.shared.stream_card.cover ? ('background-image:url(' + activity.shared.stream_card.cover + ')') : ''"></a>
										<div class="bc-groupcard__body">
											<a class="bc-groupcard__avatar" :href="activity.shared.stream_card.url">
												<img x-show="activity.shared.stream_card.avatar" :src="activity.shared.stream_card.avatar" alt="" loading="lazy">
												<span x-show="! activity.shared.stream_card.avatar" class="bc-groupcard__avatar-fallback"
													x-text="(activity.shared.stream_card.name || '?').charAt(0).toUpperCase()"></span>
											</a>
											<div class="bc-groupcard__meta">
												<a class="bc-groupcard__name" :href="activity.shared.stream_card.url" x-text="activity.shared.stream_card.name"></a>
												<span class="bc-groupcard__sub">
													<?php bndc_icon( 'globe', '', 12 ); ?>
													<span x-text="(activity.shared.stream_card.members || 0) + ' <?php echo esc_js( __( 'members', 'bandhan-community' ) ); ?>'"></span>
												</span>
											</div>
											<a class="bc-groupcard__btn" :href="activity.shared.stream_card.url"><?php esc_html_e( 'View group', 'bandhan-community' ); ?></a>
										</div>
									</div>
								</template>
								<template x-if="activity.shared.is_stream && activity.shared.stream_card && activity.shared.stream_card.kind === 'user'">
									<div class="bc-usercard" style="margin-top:8px">
										<a class="bc-usercard__avatar" :href="activity.shared.stream_card.url">
											<img :src="activity.shared.stream_card.avatar" :alt="activity.shared.stream_card.name" loading="lazy">
										</a>
										<div class="bc-usercard__meta">
											<a class="bc-usercard__name" :href="activity.shared.stream_card.url" x-text="activity.shared.stream_card.name"></a>
											<span class="bc-usercard__sub" x-text="'@' + activity.shared.stream_card.username"></span>
										</div>
										<a class="bc-usercard__btn" :href="activity.shared.stream_card.url"><?php esc_html_e( 'View profile', 'bandhan-community' ); ?></a>
									</div>
								</template>
								<!-- Stream card embedded in a reshare (WordPress post) -->
								<template x-if="activity.shared.is_stream && activity.shared.stream_card && activity.shared.stream_card.kind === 'post'">
									<a class="bc-postcard" style="margin-top:8px" :href="activity.shared.stream_card.url">
										<div class="bc-postcard__cover" x-show="activity.shared.stream_card.cover" :style="activity.shared.stream_card.cover ? ('background-image:url(' + activity.shared.stream_card.cover + ')') : ''"></div>
										<div class="bc-postcard__body">
											<span class="bc-postcard__badge"><?php bndc_icon( 'pencil', '', 12 ); ?> <?php esc_html_e( 'Blog Post', 'bandhan-community' ); ?></span>
											<span class="bc-postcard__title" x-text="activity.shared.stream_card.name"></span>
											<span class="bc-postcard__excerpt" x-show="activity.shared.stream_card.excerpt" x-text="activity.shared.stream_card.excerpt"></span>
										</div>
									</a>
								</template>
								<!-- Plugin card (bndc_add_activity): any plugin's object, badge text supplied by the plugin -->
								<template x-if="activity.shared.is_stream && activity.shared.stream_card && activity.shared.stream_card.kind === 'link'">
									<a class="bc-postcard bc-postcard--link" style="margin-top:8px" :href="activity.shared.stream_card.url">
										<div class="bc-postcard__cover" x-show="activity.shared.stream_card.cover" :style="activity.shared.stream_card.cover ? ('background-image:url(' + activity.shared.stream_card.cover + ')') : ''"></div>
										<div class="bc-postcard__body">
											<span class="bc-postcard__badge" x-show="activity.shared.stream_card.badge" x-text="activity.shared.stream_card.badge"></span>
											<span class="bc-postcard__title" x-text="activity.shared.stream_card.name"></span>
											<span class="bc-postcard__excerpt" x-show="activity.shared.stream_card.excerpt" x-text="activity.shared.stream_card.excerpt"></span>
										</div>
									</a>
								</template>
							</div>
						</template>
						<template x-if="! activity.shared.available">
							<div class="bc-reshare__unavailable">
								<?php bndc_icon( 'eye', '', 18 ); ?>
								<span><?php esc_html_e( 'This post is no longer available.', 'bandhan-community' ); ?></span>
							</div>
						</template>
					</div>
				</template>

				<!-- Activity-stream image (cover / profile photo update) -->
				<div class="bc-activity-item__stream-media"
					:class="{
						'bc-activity-item__stream-media--avatar': activity.type === 'profile_photo',
						'bc-activity-item__stream-media--cover': activity.type === 'cover_photo'
					}"
					x-show="activity.is_stream && activity.stream_image" x-cloak>
					<img :src="activity.stream_image" alt="" loading="lazy">
				</div>

				<!-- Activity-stream friend card -->
				<template x-if="activity.is_stream && activity.stream_card && activity.stream_card.kind === 'user'">
					<div class="bc-usercard">
						<a class="bc-usercard__avatar" :href="activity.stream_card.url">
							<img :src="activity.stream_card.avatar" :alt="activity.stream_card.name" loading="lazy">
						</a>
						<div class="bc-usercard__meta">
							<a class="bc-usercard__name" :href="activity.stream_card.url" x-text="activity.stream_card.name"></a>
							<span class="bc-usercard__sub" x-text="'@' + activity.stream_card.username"></span>
						</div>
						<a class="bc-usercard__btn" :href="activity.stream_card.url"><?php esc_html_e( 'View profile', 'bandhan-community' ); ?></a>
					</div>
				</template>

				<!-- Activity-stream group card (join / create) -->
				<template x-if="activity.is_stream && activity.stream_card && activity.stream_card.kind === 'group'">
					<div class="bc-groupcard"
						:style="'--bc-groupcard-cover:' + (activity.stream_card.color || '') + ';--bc-groupcard-avatar:' + (activity.stream_card.avatar_color || '')">
						<a class="bc-groupcard__cover" :href="activity.stream_card.url"
							:style="activity.stream_card.cover ? ('background-image:url(' + activity.stream_card.cover + ')') : ''"></a>
						<div class="bc-groupcard__body">
							<a class="bc-groupcard__avatar" :href="activity.stream_card.url">
								<img x-show="activity.stream_card.avatar" :src="activity.stream_card.avatar" alt="" loading="lazy">
								<span x-show="! activity.stream_card.avatar" class="bc-groupcard__avatar-fallback"
									x-text="(activity.stream_card.name || '?').charAt(0).toUpperCase()"></span>
							</a>
							<div class="bc-groupcard__meta">
								<a class="bc-groupcard__name" :href="activity.stream_card.url" x-text="activity.stream_card.name"></a>
								<span class="bc-groupcard__sub">
									<?php bndc_icon( 'globe', '', 12 ); ?>
									<span x-text="(activity.stream_card.members || 0) + ' <?php echo esc_js( __( 'members', 'bandhan-community' ) ); ?>'"></span>
								</span>
							</div>
							<a class="bc-groupcard__btn" :href="activity.stream_card.url"><?php esc_html_e( 'View group', 'bandhan-community' ); ?></a>
						</div>
					</div>
				</template>

				<!-- Activity-stream WordPress post card -->
				<template x-if="activity.is_stream && activity.stream_card && activity.stream_card.kind === 'post'">
					<a class="bc-postcard" :href="activity.stream_card.url">
						<div class="bc-postcard__cover" x-show="activity.stream_card.cover" :style="activity.stream_card.cover ? ('background-image:url(' + activity.stream_card.cover + ')') : ''"></div>
						<div class="bc-postcard__body">
							<span class="bc-postcard__badge"><?php bndc_icon( 'pencil', '', 12 ); ?> <?php esc_html_e( 'Blog Post', 'bandhan-community' ); ?></span>
							<span class="bc-postcard__title" x-text="activity.stream_card.name"></span>
							<span class="bc-postcard__excerpt" x-show="activity.stream_card.excerpt" x-text="activity.stream_card.excerpt"></span>
						</div>
					</a>
				</template>
				<!-- Plugin card (bndc_add_activity): any plugin's object, badge text supplied by the plugin -->
				<template x-if="activity.is_stream && activity.stream_card && activity.stream_card.kind === 'link'">
					<a class="bc-postcard bc-postcard--link" :href="activity.stream_card.url">
						<div class="bc-postcard__cover" x-show="activity.stream_card.cover" :style="activity.stream_card.cover ? ('background-image:url(' + activity.stream_card.cover + ')') : ''"></div>
						<div class="bc-postcard__body">
							<span class="bc-postcard__badge" x-show="activity.stream_card.badge" x-text="activity.stream_card.badge"></span>
							<span class="bc-postcard__title" x-text="activity.stream_card.name"></span>
							<span class="bc-postcard__excerpt" x-show="activity.stream_card.excerpt" x-text="activity.stream_card.excerpt"></span>
						</div>
					</a>
				</template>

				<template x-if="activity.is_stream && activity.stream_card && activity.stream_card.kind === 'wc'">
					<a class="bc-postcard bc-postcard--wc" :href="activity.stream_card.url">
						<div class="bc-postcard__cover" x-show="activity.stream_card.cover" :style="activity.stream_card.cover ? ('background-image:url(' + activity.stream_card.cover + ')') : ''"></div>
						<div class="bc-postcard__body">
							<span class="bc-postcard__badge">
								<template x-if="activity.stream_card.rating > 0">
									<span class="bc-wc-stars" :aria-label="activity.stream_card.rating + ' / 5'"><span class="bc-wc-stars__on" :style="'width:' + (activity.stream_card.rating * 20) + '%'">★★★★★</span><span class="bc-wc-stars__off">★★★★★</span></span>
								</template>
								<template x-if="! (activity.stream_card.rating > 0)">
									<span><?php bndc_icon( 'bookmark', '', 12 ); ?> <?php esc_html_e( 'Purchased', 'bandhan-community' ); ?></span>
								</template>
							</span>
							<span class="bc-postcard__title" x-text="activity.stream_card.name"></span>
							<span class="bc-postcard__excerpt" x-show="activity.stream_card.excerpt" x-text="activity.stream_card.excerpt"></span>
						</div>
					</a>
				</template>

				<!-- Content (edit mode) -->
				<div class="bc-activity-item__edit" x-show="activity.editing" x-cloak style="margin-bottom:var(--bc-space-4)">
					<?php if ( bndc_rich_text_enabled() ) : ?>
					<div class="bc-rt-toolbar" role="toolbar" aria-label="<?php esc_attr_e( 'Text formatting', 'bandhan-community' ); ?>">
						<button type="button" class="bc-rt-btn" title="<?php esc_attr_e( 'Bold', 'bandhan-community' ); ?>" x-on:click="rtWrapEdit(activity, $event, '**')"><strong>B</strong></button>
						<button type="button" class="bc-rt-btn" title="<?php esc_attr_e( 'Italic', 'bandhan-community' ); ?>" x-on:click="rtWrapEdit(activity, $event, '*')"><em>I</em></button>
						<button type="button" class="bc-rt-btn bc-rt-btn--code" title="<?php esc_attr_e( 'Code', 'bandhan-community' ); ?>" x-on:click="rtWrapEdit(activity, $event, '`')">&lt;/&gt;</button>
						<button type="button" class="bc-rt-btn" title="<?php esc_attr_e( 'Strikethrough', 'bandhan-community' ); ?>" x-on:click="rtWrapEdit(activity, $event, '~~')"><s>S</s></button>
						<button type="button" class="bc-rt-btn" title="<?php esc_attr_e( 'Bulleted list', 'bandhan-community' ); ?>" x-on:click="rtListEdit(activity, $event, false)">&bull;&#8211;</button>
						<button type="button" class="bc-rt-btn" title="<?php esc_attr_e( 'Numbered list', 'bandhan-community' ); ?>" x-on:click="rtListEdit(activity, $event, true)">1.</button>
					</div>
					<?php endif; ?>
					<textarea class="bc-textarea" x-model="activity.editContent" rows="3"
						maxlength="<?php echo (int) get_option( 'bndc_max_post_length', 5000 ); ?>"></textarea>
					<div style="display:flex;gap:var(--bc-space-2);justify-content:flex-end;margin-top:var(--bc-space-2)">
						<button class="bc-btn bc-btn--ghost bc-btn--sm" x-on:click="cancelEdit(activity)">
							<?php esc_html_e( 'Cancel', 'bandhan-community' ); ?>
						</button>
						<button class="bc-btn bc-btn--primary bc-btn--sm"
							:disabled="activity._saving || ! activity.editContent?.trim()"
							x-on:click="saveEdit(activity)">
							<span x-show="! activity._saving"><?php esc_html_e( 'Save', 'bandhan-community' ); ?></span>
							<span x-show="activity._saving">…</span>
						</button>
					</div>
				</div>

				<!-- Reaction bar -->
				<div class="bc-activity-item__reactions">
					<span class="bc-reaction-count" x-show="activity.reaction_count > 0"
						x-on:click="showReactors(activity)"
						role="button" tabindex="0"
						x-on:keydown.enter="showReactors(activity)"
						title="<?php esc_attr_e( 'See who reacted', 'bandhan-community' ); ?>">
						<?php bndc_icon( 'heart' ); ?>
						<span x-text="activity.reaction_count"></span>
					</span>
					<div class="bc-reactions-right">
						<span class="bc-comment-count" x-show="activity.comment_count > 0"
							x-on:click="activity.showComments = ! activity.showComments; if ( activity.showComments ) loadComments( activity )"
							x-text="activity.comment_count + ' ' + ( activity.comment_count == 1 ? '<?php echo esc_js( __( 'comment', 'bandhan-community' ) ); ?>' : '<?php echo esc_js( __( 'comments', 'bandhan-community' ) ); ?>' )"></span>
						<span class="bc-share-count" x-show="activity.share_count > 0"
							x-text="activity.share_count + ' ' + ( activity.share_count == 1 ? '<?php echo esc_js( __( 'share', 'bandhan-community' ) ); ?>' : '<?php echo esc_js( __( 'shares', 'bandhan-community' ) ); ?>' )"></span>
					</div>
				</div>

				<!-- Action buttons -->
				<div class="bc-activity-item__actions">
					<?php do_action( 'bndc_activity_item_actions', null ); ?>

					<!-- Hover opens the picker with a mouse. A touch screen has no
					     hover, so it needs a long press — the same gesture the
					     picker uses in every app people already know. -->
					<div class="bc-reaction-wrap"
						x-on:mouseenter="openPicker(activity)"
						x-on:mouseleave="closePicker()"
						x-on:touchstart="pickerTouchStart(activity)"
						x-on:touchend="pickerTouchEnd()"
						x-on:touchmove="pickerTouchCancel()"
						x-on:touchcancel="pickerTouchCancel()">

						<!-- Reaction picker (Pro: shown when more than one reaction exists) -->
						<div class="bc-reaction-picker" x-show="reactionPickerId === activity.id" x-cloak
							x-transition.opacity
							role="menu" aria-label="<?php esc_attr_e( 'Pick a reaction', 'bandhan-community' ); ?>">
							<template x-for="rt in pickerReactions" :key="rt.slug">
								<button type="button" class="bc-reaction-picker__btn"
									:class="{ 'bc-reaction-picker__btn--active': activity.user_reaction === rt.slug }"
									x-on:click="react(activity, rt.slug)"
									:aria-label="rt.label" role="menuitem">
									<span class="bc-reaction-picker__tip" x-text="rt.label" aria-hidden="true"></span>
									<span class="bc-reaction-picker__emoji" x-text="rt.emoji"></span>
								</button>
							</template>
						</div>

						<button
							class="bc-btn bc-btn--ghost bc-reaction-btn"
							:class="{ 'bc-btn--reacted': activity.user_reacted }"
							:style="activity.user_reacted && activity.user_reaction ? ('color:' + ((reactionBySlug(activity.user_reaction)||{}).color || '')) : ''"
							x-on:click="primaryReaction(activity)"
							:aria-pressed="activity.user_reacted"
							:aria-label="reactionLabel(activity)">
							<span x-show="! activity.user_reacted"><?php bndc_icon( 'heart' ); ?></span>

							<!-- Reacted state needs its own icon.
							     The outline heart above is hidden once a member has
							     reacted, and under 480px the text label is hidden
							     too, so without this the button rendered completely
							     empty on a phone as soon as you liked something. -->
							<span x-show="activity.user_reacted" x-cloak x-text="reactionEmoji(activity.user_reaction)"></span>

							<span class="bc-btn__label" x-text="reactionLabel(activity)"></span>
						</button>
					</div>

					<button
						class="bc-btn bc-btn--ghost"
						x-on:click="activity.showComments = ! activity.showComments; if(activity.showComments) loadComments(activity)"
						:aria-expanded="String(activity.showComments)"
						aria-label="<?php esc_attr_e( 'Comment', 'bandhan-community' ); ?>">
						<?php bndc_icon( 'comment' ); ?>
						<span class="bc-btn__label"><?php esc_html_e( 'Comment', 'bandhan-community' ); ?></span>
					</button>

					<?php if ( is_user_logged_in() ) : ?>
					<button
						class="bc-btn bc-btn--ghost bc-share-btn"
						x-show="canReshare"
						:class="{ 'bc-btn--reacted': activity.user_shared }"
						x-on:click="openShare(activity)"
						:aria-pressed="activity.user_shared"
						aria-label="<?php esc_attr_e( 'Share', 'bandhan-community' ); ?>">
						<?php bndc_icon( 'share' ); ?>
						<span class="bc-btn__label"><?php esc_html_e( 'Share', 'bandhan-community' ); ?></span>
					</button>
					<?php endif; ?>

					<?php
					/**
					 * Fires at the end of an activity's action bar (after Share).
					 *
					 * Rendered once inside the Alpine x-for loop, so the Alpine
					 * `activity` scope is available to injected markup. Pro modules
					 * (e.g. Bookmarks) use this to add extra post actions.
					 *
					 * @since 1.9.1
					 * @param string $alpine_var The Alpine x-for loop variable name.
					 */
					do_action( 'bndc_activity_item_actions_end', 'activity' );
					?>
				</div>

				<!-- Comments section -->
				<div class="bc-comments" x-show="activity.showComments" x-transition>

					<!-- Skeleton while loading -->
					<template x-if="! activity._commentsLoaded">
						<div style="padding:var(--bc-space-3) 0">
							<div class="bc-skeleton bc-skeleton__line" style="width:70%;margin-bottom:8px"></div>
							<div class="bc-skeleton bc-skeleton__line bc-skeleton__line--short"></div>
						</div>
					</template>

					<div class="bc-comments__list">
						<template x-for="comment in (activity.comments || [])" :key="comment.id">
							<div class="bc-comment-thread">

								<!-- Top-level comment -->
								<div class="bc-comment">
									<img :src="comment.author_avatar" :alt="comment.author_name"
										class="bc-avatar bc-avatar--sm" loading="lazy" width="32" height="32">
									<div class="bc-comment__body">
										<div class="bc-comment__bubble">
											<div class="bc-comment__meta">
												<a :href="'/members/' + comment.author_username + '/'"
													class="bc-comment__author"
													x-text="comment.author_name"></a><?php bndc_verified_badge_alpine( 'comment.author_verified', 13 ); ?>
												<span class="bc-comment__time"
													x-text="timeAgo(comment.created_at)"></span>
											</div>
											<p class="bc-comment__text" x-html="comment.content_html" x-show="comment.content_html"></p><p class="bc-comment__text" x-text="comment.content" x-show="! comment.content_html"></p>
											<template x-if="(comment.media || []).length > 0">
												<div class="bc-comment-media">
													<template x-for="m in comment.media" :key="m.id">
														<a :href="m.url" target="_blank" rel="noopener noreferrer" class="bc-comment-media__item">
															<img x-show="m.type === 'photo' || m.type === 'gif'" :src="m.thumbnail_url || m.url" :alt="m.alt_text || ''" loading="lazy">
															<video x-show="m.type === 'video'" :src="m.url + '#t=0.1'" preload="metadata" muted playsinline></video>
															<span x-show="m.type === 'document'" class="bc-comment-media__doc" x-text="(m.alt_text || 'File')"></span>
														</a>
													</template>
												</div>
											</template>
										</div>
										<div class="bc-comment__actions">
											<?php if ( is_user_logged_in() ) : ?>
											<button class="bc-comment__action"
												x-on:click="comment.showReplyBox = ! comment.showReplyBox">
												<?php esc_html_e( 'Reply', 'bandhan-community' ); ?>
											</button>
											<?php endif; ?>
											<button class="bc-comment__action bc-comment__action--delete"
												x-show="comment.user_id === <?php echo (int) $bndc_current_uid; ?> || <?php echo current_user_can( 'manage_options' ) ? 'true' : 'false'; ?>"
												x-on:click="deleteComment(activity, comment)"
												aria-label="<?php esc_attr_e( 'Delete', 'bandhan-community' ); ?>">
												<?php esc_html_e( 'Delete', 'bandhan-community' ); ?>
											</button>
										</div>

										<!-- Inline reply composer -->
										<?php if ( is_user_logged_in() ) : ?>
										<div class="bc-comment-composer bc-comment-composer--reply" x-show="comment.showReplyBox" x-transition>
											<?php bndc_avatar( $bndc_current_user_id, 24, 'bc-avatar--xs' ); ?>
											<input type="text" class="bc-input bc-input--sm"
												x-model="comment.replyText"
												placeholder="<?php echo esc_attr( sprintf( /* translators: %s: placeholder replaced at runtime. */ __( 'Reply to %s…', 'bandhan-community' ), '' ) ); ?>"
												:placeholder="'<?php echo esc_js( __( 'Reply to', 'bandhan-community' ) ); ?> ' + comment.author_name + '…'"
												:disabled="comment._replying"
												x-on:keydown.enter.prevent="replyToComment(activity, comment)"
												x-ref="'reply_' + comment.id">
											<button class="bc-btn bc-btn--primary bc-btn--sm"
												:disabled="! comment.replyText?.trim() || comment._replying"
												x-on:click="replyToComment(activity, comment)">
												<span x-show="! comment._replying"><?php esc_html_e( 'Reply', 'bandhan-community' ); ?></span>
												<span x-show="comment._replying">…</span>
											</button>
											<button class="bc-btn bc-btn--ghost bc-btn--sm"
												x-on:click="comment.showReplyBox = false; comment.replyText = ''">
												<?php esc_html_e( 'Cancel', 'bandhan-community' ); ?>
											</button>
										</div>
										<?php endif; ?>
									</div>
								</div>

								<!-- Replies (depth=1) -->
								<template x-if="(comment.replies || []).length > 0">
									<div class="bc-replies">
										<template x-for="reply in (comment.replies || [])" :key="reply.id">
											<div class="bc-comment bc-comment--reply">
												<img :src="reply.author_avatar" :alt="reply.author_name"
													class="bc-avatar bc-avatar--xs" loading="lazy" width="24" height="24">
												<div class="bc-comment__body">
													<div class="bc-comment__bubble">
														<div class="bc-comment__meta">
															<a :href="'/members/' + reply.author_username + '/'"
																class="bc-comment__author"
																x-text="reply.author_name"></a><?php bndc_verified_badge_alpine( 'reply.author_verified', 13 ); ?>
															<span class="bc-comment__time"
																x-text="timeAgo(reply.created_at)"></span>
														</div>
														<p class="bc-comment__text" x-html="reply.content_html" x-show="reply.content_html"></p><p class="bc-comment__text" x-text="reply.content" x-show="! reply.content_html"></p>
														<template x-if="(reply.media || []).length > 0">
															<div class="bc-comment-media">
																<template x-for="m in reply.media" :key="m.id">
																	<a :href="m.url" target="_blank" rel="noopener noreferrer" class="bc-comment-media__item">
																		<img x-show="m.type === 'photo' || m.type === 'gif'" :src="m.thumbnail_url || m.url" :alt="m.alt_text || ''" loading="lazy">
																		<video x-show="m.type === 'video'" :src="m.url + '#t=0.1'" preload="metadata" muted playsinline></video>
																		<span x-show="m.type === 'document'" class="bc-comment-media__doc" x-text="(m.alt_text || 'File')"></span>
																	</a>
																</template>
															</div>
														</template>
													</div>
													<div class="bc-comment__actions">
														<button class="bc-comment__action bc-comment__action--delete"
															x-show="reply.user_id === <?php echo (int) $bndc_current_uid; ?> || <?php echo current_user_can( 'manage_options' ) ? 'true' : 'false'; ?>"
															x-on:click="deleteComment(activity, reply)"
															aria-label="<?php esc_attr_e( 'Delete', 'bandhan-community' ); ?>">
															<?php esc_html_e( 'Delete', 'bandhan-community' ); ?>
														</button>
													</div>
												</div>
											</div>
										</template>
									</div>
								</template>

							</div>
						</template>

						<template x-if="activity._commentsLoaded && (activity.comments || []).length === 0">
							<p style="font-size:var(--bc-text-sm);color:var(--bc-text-muted);padding:var(--bc-space-2) 0;margin:0">
								<?php esc_html_e( 'No comments yet. Be the first!', 'bandhan-community' ); ?>
							</p>
						</template>
					</div>

					<?php if ( is_user_logged_in() ) : ?>
					<div class="bc-comment-composer-wrap">
						<template x-if="(activity.newCommentMedia || []).length > 0">
							<div class="bc-comment-media-preview">
								<template x-for="(f, idx) in activity.newCommentMedia" :key="idx">
									<div class="bc-comment-media-preview__chip">
										<img x-show="f.isImage" :src="f.url" alt="">
										<span x-show="! f.isImage" class="bc-comment-media-preview__ext" x-text="f.ext"></span>
										<button type="button" class="bc-comment-media-preview__remove"
											x-on:click="activity.newCommentMedia.splice(idx, 1)"
											aria-label="<?php esc_attr_e( 'Remove', 'bandhan-community' ); ?>">&times;</button>
									</div>
								</template>
							</div>
						</template>
						<div class="bc-comment-composer">
							<?php bndc_avatar( $bndc_current_user_id, 32, 'bc-avatar--sm' ); ?>
							<label class="bc-comment-composer__attach"
								:class="{ 'is-disabled': (activity.newCommentMedia || []).length >= 4 }"
								title="<?php esc_attr_e( 'Attach a photo, video, or file', 'bandhan-community' ); ?>"
								aria-label="<?php esc_attr_e( 'Attach media', 'bandhan-community' ); ?>">
								<?php bndc_icon( 'paperclip', '', 18 ); ?>
								<input type="file" class="bc-sr-only"
									accept="<?php echo esc_attr( bndc_media_accept_attr() ); ?>"
									:disabled="(activity.newCommentMedia || []).length >= 4"
									x-on:change="addCommentMedia(activity, $event)">
							</label>
							<div class="bc-emoji-wrap" x-on:click.outside="activity._showEmoji = false">
								<button type="button" class="bc-comment-composer__attach"
									x-on:click="activity._showEmoji = ! activity._showEmoji"
									:aria-expanded="activity._showEmoji ? 'true' : 'false'"
									title="<?php esc_attr_e( 'Add emoji', 'bandhan-community' ); ?>"
									aria-label="<?php esc_attr_e( 'Add emoji', 'bandhan-community' ); ?>">
									<span class="bc-emoji-btn__face" aria-hidden="true">&#128578;</span>
								</button>
								<?php // x-if (not x-show): pickers render per activity, so only mount the heavy web component while open. ?>
								<template x-if="activity._showEmoji">
									<div class="bc-emoji-pop" aria-label="<?php esc_attr_e( 'Emoji', 'bandhan-community' ); ?>">
										<emoji-picker class="bc-emoji-picker light" data-source="<?php echo esc_attr( BNDC_PLUGIN_URL . 'public/assets/vendor/emoji-picker-element/data.json' ); ?>" x-on:emoji-click="activity.newComment = ( activity.newComment || '' ) + $event.detail.unicode"></emoji-picker>
									</div>
								</template>
							</div>
							<input
								type="text"
								class="bc-input"
								x-model="activity.newComment"
								placeholder="<?php esc_attr_e( 'Write a comment…', 'bandhan-community' ); ?>"
								:disabled="activity._commenting"
								x-on:keydown.enter.prevent="submitComment(activity)">
							<button class="bc-btn bc-btn--primary bc-btn--sm"
								:disabled="(! activity.newComment?.trim() && ! (activity.newCommentMedia || []).length) || activity._commenting"
								x-on:click="submitComment(activity)"
								style="flex-shrink:0">
								<?php esc_html_e( 'Send', 'bandhan-community' ); ?>
							</button>
						</div>
					</div>
					<?php endif; ?>
				</div>

				<?php do_action( 'bndc_after_activity_item', null ); ?>

			</article>
			</template><!-- /x-if !activity.is_ad -->

			</div><!-- /display:contents item wrapper -->
		</template>

		<!-- Empty state (feed list only — not the single-post view). -->
		<template x-if="! loading && activities.length === 0 && ! singlePostId">
			<div class="bc-empty-state">
				<svg width="80" height="80" viewBox="0 0 80 80" fill="none" aria-hidden="true">
					<circle cx="40" cy="40" r="38" stroke="var(--bc-border)" stroke-width="2"/>
					<path d="M24 32h32M24 40h24M24 48h16" stroke="var(--bc-primary)" stroke-width="2.5" stroke-linecap="round"/>
				</svg>
				<h3><?php esc_html_e( 'Nothing here yet', 'bandhan-community' ); ?></h3>
				<p><?php esc_html_e( 'Be the first to post something!', 'bandhan-community' ); ?></p>
			</div>
		</template>

		<!-- Single-post not-found state. -->
		<template x-if="! loading && singlePostId && singleNotFound">
			<div class="bc-empty-state">
				<svg width="80" height="80" viewBox="0 0 80 80" fill="none" aria-hidden="true">
					<circle cx="40" cy="40" r="38" stroke="var(--bc-border)" stroke-width="2"/>
					<path d="M28 28l24 24M52 28L28 52" stroke="var(--bc-primary)" stroke-width="2.5" stroke-linecap="round"/>
				</svg>
				<h3><?php esc_html_e( 'Post not found', 'bandhan-community' ); ?></h3>
				<p><?php esc_html_e( 'This post may have been removed or is not available.', 'bandhan-community' ); ?></p>
				<a class="bc-btn bc-btn--primary" :href="baseUrl"><?php esc_html_e( 'Back to feed', 'bandhan-community' ); ?></a>
			</div>
		</template>

		<!-- Load more (admin setting: infinite scroll or button) -->
		<?php if ( 'button' === get_option( 'bndc_feed_pagination', 'infinite' ) ) : ?>
		<div class="bc-load-more bc-load-more--button" x-show="nextCursor && ! loading">
			<button type="button" class="bc-btn bc-btn--secondary" x-on:click="loadMore()"><?php esc_html_e( 'Load more posts', 'bandhan-community' ); ?></button>
		</div>
		<?php else : ?>
		<div class="bc-load-more" x-intersect="loadMore()" x-show="nextCursor && ! loading"></div>
		<?php endif; ?>

		<!-- Loading indicator -->
		<div class="bc-feed__loading" x-show="loading && activities.length > 0" aria-live="polite">
			<div class="bc-spinner" role="status"><span class="screen-reader-text"><?php esc_html_e( 'Loading more posts…', 'bandhan-community' ); ?></span></div>
		</div>
	</div>

	<?php do_action( 'bndc_after_feed', $bndc_current_user_id, 'global' ); ?>

	<!-- Reshare modal -->
	<template x-if="shareOpen">
		<div class="bc-overlay" x-on:click.self="closeShare()" x-on:keydown.escape.window="closeShare()"
			role="dialog" aria-modal="true" aria-labelledby="bc-share-title">
			<div class="bc-modal bc-composer-modal">
				<div class="bc-modal__header">
					<h3 class="bc-modal__title" id="bc-share-title"><?php esc_html_e( 'Reshare post', 'bandhan-community' ); ?></h3>
					<button class="bc-modal__close" x-on:click="closeShare()" aria-label="<?php esc_attr_e( 'Close', 'bandhan-community' ); ?>"><?php bndc_icon( 'x', '', 18 ); ?></button>
				</div>

				<div class="bc-modal__body">
					<!-- Author + privacy -->
					<div class="bc-composer__author">
						<?php bndc_avatar( $bndc_current_user_id, 44, 'bc-composer__avatar' ); ?>
						<div class="bc-composer__author-meta">
							<span class="bc-composer__author-name"><?php echo esc_html( wp_get_current_user()->display_name ); ?></span>
							<select x-model="sharePrivacy" class="bc-select bc-select--sm" aria-label="<?php esc_attr_e( 'Post privacy', 'bandhan-community' ); ?>">
								<option value="public"><?php esc_html_e( 'Public', 'bandhan-community' ); ?></option>
								<option value="friends"><?php esc_html_e( 'Friends only', 'bandhan-community' ); ?></option>
								<option value="private"><?php esc_html_e( 'Only me', 'bandhan-community' ); ?></option>
							</select>
						</div>
					</div>

					<textarea
						class="bc-composer__input bc-composer__input--modal"
						x-ref="shareText"
						x-model="shareComment"
						placeholder="<?php esc_attr_e( 'Say something about this… (optional)', 'bandhan-community' ); ?>"
						rows="3"
						maxlength="<?php echo esc_attr( get_option( 'bndc_max_post_length', 5000 ) ); ?>"></textarea>

					<!-- Preview of the original being reshared -->
					<template x-if="sharePreview">
						<div class="bc-reshare bc-reshare--preview">
							<div class="bc-reshare__inner">
								<div class="bc-reshare__header">
									<img :src="sharePreview.author_avatar" :alt="sharePreview.author_name"
										class="bc-avatar bc-avatar--sm" width="32" height="32" loading="lazy">
									<div class="bc-reshare__meta">
										<span class="bc-reshare__author" x-text="sharePreview.author_name"></span>
										<span class="bc-reshare__time" x-text="timeAgo(sharePreview.created_at)"></span>
									</div>
								</div>
								<div class="bc-reshare__content" x-html="sharePreview.content"></div>
							</div>
						</div>
					</template>
				</div>

				<div class="bc-modal__footer bc-composer-modal__footer">
					<button
						class="bc-btn bc-btn--primary"
						:disabled="sharing"
						x-on:click="submitShare()"
						:class="{ 'bc-btn--loading': sharing }">
						<span x-show="! sharing"><?php esc_html_e( 'Reshare', 'bandhan-community' ); ?></span>
						<span x-show="sharing" x-cloak><?php esc_html_e( 'Resharing…', 'bandhan-community' ); ?></span>
					</button>
				</div>
			</div>
		</div>
	</template>

	<!-- Report post modal -->
	<template x-if="reportOpen">
		<div class="bc-modal-overlay" x-on:click.self="closeReport()" x-on:keydown.escape.window="closeReport()"
			role="dialog" aria-modal="true" aria-labelledby="bc-report-title">
			<div class="bc-modal bc-card">
				<h3 id="bc-report-title" style="margin-top:0"><?php esc_html_e( 'Report post', 'bandhan-community' ); ?></h3>
				<p style="color:var(--bc-text-secondary);font-size:var(--bc-text-sm);margin-top:0">
					<?php esc_html_e( 'Why are you reporting this post? (e.g. spam, abuse, inappropriate content)', 'bandhan-community' ); ?>
				</p>

				<div class="bc-form-row">
					<textarea class="bc-textarea" x-model="reportReason" rows="3"
						maxlength="500"
						x-ref="reportInput"
						x-init="$nextTick(() => $refs.reportInput?.focus())"
						placeholder="<?php esc_attr_e( 'Describe the issue…', 'bandhan-community' ); ?>"
						aria-label="<?php esc_attr_e( 'Reason for reporting', 'bandhan-community' ); ?>"></textarea>
				</div>

				<div style="display:flex;gap:var(--bc-space-3);justify-content:flex-end;margin-top:var(--bc-space-4)">
					<button type="button" class="bc-btn bc-btn--secondary" x-on:click="closeReport()">
						<?php esc_html_e( 'Cancel', 'bandhan-community' ); ?>
					</button>
					<button type="button" class="bc-btn bc-btn--primary"
						:disabled="! reportReason.trim() || reportSubmitting"
						x-on:click="submitReport()">
						<span x-show="! reportSubmitting"><?php esc_html_e( 'Submit report', 'bandhan-community' ); ?></span>
						<span x-show="reportSubmitting"><?php esc_html_e( 'Submitting…', 'bandhan-community' ); ?></span>
					</button>
				</div>
			</div>
		</div>
	</template>

	<!-- People who reacted modal -->
	<template x-if="reactorsOpen">
		<div class="bc-modal-overlay" x-on:click.self="closeReactors()" x-on:keydown.escape.window="closeReactors()"
			role="dialog" aria-modal="true" aria-label="<?php esc_attr_e( 'People who reacted', 'bandhan-community' ); ?>">
			<div class="bc-modal bc-card bc-reactors">
				<div class="bc-reactors__head">
					<h3 class="bc-reactors__title">
						<span class="bc-reactors__title-icon" aria-hidden="true"><?php bndc_icon( 'heart', '', 15 ); ?></span>
						<span x-text="reactors.length"></span> <?php esc_html_e( 'Reactions', 'bandhan-community' ); ?>
					</h3>
					<button type="button" class="bc-btn bc-btn--ghost bc-btn--icon" x-on:click="closeReactors()" aria-label="<?php esc_attr_e( 'Close', 'bandhan-community' ); ?>"><?php bndc_icon( 'x' ); ?></button>
				</div>
				<div class="bc-reactors__list">
					<template x-if="reactorsLoading">
						<div style="padding:var(--bc-space-5);text-align:center"><span class="bc-spinner" role="status"></span></div>
					</template>
					<template x-if="! reactorsLoading && reactors.length === 0">
						<p style="padding:var(--bc-space-4);color:var(--bc-text-muted);text-align:center"><?php esc_html_e( 'No reactions yet.', 'bandhan-community' ); ?></p>
					</template>
					<template x-for="u in reactors" :key="u.user_id">
						<a :href="'/members/' + u.username + '/'" class="bc-reactor-row">
							<span class="bc-reactor-row__avatar">
								<img :src="u.avatar_url" :alt="u.name" class="bc-avatar" width="44" height="44" loading="lazy">
								<span class="bc-reactor-row__badge bc-reactor-row__badge--emoji" aria-hidden="true" x-text="reactionEmoji(u.reaction_type)"></span>
							</span>
							<span class="bc-reactor-row__meta">
								<span class="bc-reactor-row__name" x-text="u.name"></span>
								<span class="bc-reactor-row__handle" x-text="'@' + u.username"></span>
							</span>
						</a>
					</template>
				</div>
			</div>
		</div>
	</template>

	<!-- Media lightbox — Facebook-style (stage left, comments right) -->
	<template x-if="feedLb.open">
		<div class="bc-media-lightbox bc-media-lightbox--fb"
			x-on:keydown.escape.window="closeFeedLb()"
			x-on:keydown.arrow-left.window="prevFeedLb()"
			x-on:keydown.arrow-right.window="nextFeedLb()"
			role="dialog" aria-modal="true" aria-label="<?php esc_attr_e( 'Media viewer', 'bandhan-community' ); ?>">

			<!-- Left: dark media stage (click backdrop to close) -->
			<div class="bc-media-lightbox__stage-area" style="height:100%" x-on:click.self="closeFeedLb()">
				<button type="button" class="bc-media-lightbox__close" x-on:click="closeFeedLb()" aria-label="<?php esc_attr_e( 'Close', 'bandhan-community' ); ?>"><?php bndc_icon( 'x', '', 20 ); ?></button>
				<button type="button" class="bc-media-lightbox__nav bc-media-lightbox__nav--prev" x-show="feedLb.items.length > 1" x-on:click.stop="prevFeedLb()" aria-label="<?php esc_attr_e( 'Previous', 'bandhan-community' ); ?>"><?php bndc_icon( 'chevron-left', '', 24 ); ?></button>
				<div class="bc-media-lightbox__stage">
					<template x-if="feedLbItem && feedLbItem.type === 'video'">
						<video :src="feedLbItem.url" controls autoplay playsinline style="max-width:100%;max-height:100%;display:block"></video>
					</template>
					<template x-if="feedLbItem && feedLbItem.type !== 'video'">
						<img :src="feedLbItem.url" :alt="feedLbItem.alt || ''" style="max-width:100%;max-height:100%;object-fit:contain;display:block">
					</template>
				</div>
				<button type="button" class="bc-media-lightbox__nav bc-media-lightbox__nav--next" x-show="feedLb.items.length > 1" x-on:click.stop="nextFeedLb()" aria-label="<?php esc_attr_e( 'Next', 'bandhan-community' ); ?>"><?php bndc_icon( 'chevron-right', '', 24 ); ?></button>
				<span class="bc-media-lightbox__counter" x-show="feedLb.items.length > 1" x-text="(feedLb.index + 1) + ' / ' + feedLb.items.length"></span>
			</div>

			<!-- Right: author + comments + reactions panel -->
			<div class="bc-media-lightbox__panel" x-show="feedLbActivity" x-cloak>

				<!-- Author header (with close button on mobile) -->
				<div class="bc-media-lightbox__panel-top">
					<template x-if="feedLbActivity">
						<div class="bc-lb-author">
							<img :src="feedLbActivity.author_avatar" :alt="feedLbActivity.author_name" class="bc-lb-author__avatar" width="40" height="40">
							<div style="flex:1;min-width:0">
								<a :href="'/members/' + feedLbActivity.author_username + '/'" class="bc-lb-author__name" x-text="feedLbActivity.author_name"></a>
								<div class="bc-lb-author__time" x-text="timeAgo(feedLbActivity.created_at)"></div>
							</div>
							<button type="button" class="bc-lb-panel-close" x-on:click="closeFeedLb()" aria-label="<?php esc_attr_e( 'Close', 'bandhan-community' ); ?>"><?php bndc_icon( 'x', '', 18 ); ?></button>
						</div>
					</template>
				</div>

				<!-- Scrollable comments list -->
				<div class="bc-media-lightbox__panel-comments">
					<template x-if="feedLbActivity && feedLbActivity._commentsLoaded">
						<div>
							<template x-for="comment in (feedLbActivity.comments || [])" :key="comment.id">
								<div>
									<!-- Root comment -->
									<div class="bc-lb-comment">
										<img :src="comment.author_avatar" :alt="comment.author_name" class="bc-lb-comment__avatar" width="32" height="32">
										<div class="bc-lb-comment__bubble">
											<span class="bc-lb-comment__name" x-text="comment.author_name"></span><?php bndc_verified_badge_alpine( 'comment.author_verified', 13 ); ?>
											<span x-html="comment.content_html" x-show="comment.content_html"></span><span x-text="comment.content" x-show="! comment.content_html"></span>
										</div>
									</div>
									<!-- Replies to this comment -->
									<template x-if="(comment.replies || []).length > 0">
										<div class="bc-lb-replies">
											<template x-for="reply in (comment.replies || [])" :key="reply.id">
												<div class="bc-lb-comment bc-lb-comment--reply">
													<img :src="reply.author_avatar" :alt="reply.author_name" class="bc-lb-comment__avatar bc-lb-comment__avatar--sm" width="24" height="24">
													<div class="bc-lb-comment__bubble">
														<span class="bc-lb-comment__name" x-text="reply.author_name"></span><?php bndc_verified_badge_alpine( 'reply.author_verified', 13 ); ?>
														<span x-html="reply.content_html" x-show="reply.content_html"></span><span x-text="reply.content" x-show="! reply.content_html"></span>
													</div>
												</div>
											</template>
										</div>
									</template>
								</div>
							</template>
							<template x-if="feedLbActivity && !(feedLbActivity.comments || []).length">
								<p class="bc-lb-empty"><?php esc_html_e( 'No comments yet. Be the first!', 'bandhan-community' ); ?></p>
							</template>
						</div>
					</template>
					<template x-if="feedLbActivity && !feedLbActivity._commentsLoaded">
						<p class="bc-lb-empty"><?php esc_html_e( 'Loading comments…', 'bandhan-community' ); ?></p>
					</template>
				</div>

				<!-- Footer: reactions + comment form -->
				<div class="bc-media-lightbox__panel-footer">
					<template x-if="feedLbActivity">
						<div>
							<!-- Reaction count -->
							<div class="bc-lb-reaction-count" x-show="feedLbActivity.reaction_count > 0">
								<span x-text="feedLbActivity.reaction_count + ' ' + (feedLbActivity.reaction_count === 1 ? '<?php echo esc_js( __( 'reaction', 'bandhan-community' ) ); ?>' : '<?php echo esc_js( __( 'reactions', 'bandhan-community' ) ); ?>')"></span>
							</div>
							<!-- Like button row -->
							<div class="bc-lb-actions">
								<div class="bc-reaction-wrap bc-lb-reaction-wrap"
									x-on:mouseenter="openPicker(feedLbActivity)"
									x-on:mouseleave="closePicker()">

									<!-- Reaction picker -->
									<div class="bc-reaction-picker" x-show="reactionPickerId === feedLbActivity.id" x-cloak
										x-transition.opacity
										role="menu" aria-label="<?php esc_attr_e( 'Pick a reaction', 'bandhan-community' ); ?>">
										<template x-for="rt in pickerReactions" :key="rt.slug">
											<button type="button" class="bc-reaction-picker__btn"
												:class="{ 'bc-reaction-picker__btn--active': feedLbActivity.user_reaction === rt.slug }"
												x-on:click="react(feedLbActivity, rt.slug)"
												:aria-label="rt.label" role="menuitem">
												<span class="bc-reaction-picker__tip" x-text="rt.label" aria-hidden="true"></span>
												<span class="bc-reaction-picker__emoji" x-text="rt.emoji"></span>
											</button>
										</template>
									</div>

									<button class="bc-btn bc-btn--ghost bc-reaction-btn bc-lb-like-btn"
											:class="{ 'bc-btn--reacted': feedLbActivity.user_reacted }"
											:style="feedLbActivity.user_reacted && feedLbActivity.user_reaction ? 'color:' + ((reactionBySlug(feedLbActivity.user_reaction)||{}).color||'') : ''"
											x-on:click="primaryReaction(feedLbActivity)"
											:aria-pressed="feedLbActivity.user_reacted">
										<span x-show="! feedLbActivity.user_reacted"><?php bndc_icon( 'heart', '', 16 ); ?></span>
										<span x-show="feedLbActivity.user_reacted" x-cloak x-text="reactionEmoji(feedLbActivity.user_reaction)"></span>
										<span x-text="reactionLabel(feedLbActivity)"></span>
									</button>
								</div>
							</div>
							<!-- Comment form -->
							<?php if ( is_user_logged_in() ) : ?>
							<div class="bc-lb-comment-form">
								<textarea class="bc-input bc-lb-comment-form__input"
										x-model="feedLbActivity.newComment"
										rows="2"
										placeholder="<?php esc_attr_e( 'Write a comment…', 'bandhan-community' ); ?>"
										x-on:keydown.enter.prevent="if(! $event.shiftKey) submitComment(feedLbActivity)"></textarea>
								<div class="bc-emoji-wrap" x-on:click.outside="feedLbActivity._showEmoji = false">
									<button type="button" class="bc-comment-composer__attach"
										x-on:click="feedLbActivity._showEmoji = ! feedLbActivity._showEmoji"
										:aria-expanded="feedLbActivity._showEmoji ? 'true' : 'false'"
										title="<?php esc_attr_e( 'Add emoji', 'bandhan-community' ); ?>"
										aria-label="<?php esc_attr_e( 'Add emoji', 'bandhan-community' ); ?>">
										<span class="bc-emoji-btn__face" aria-hidden="true">&#128578;</span>
									</button>
									<template x-if="feedLbActivity._showEmoji">
										<div class="bc-emoji-pop" aria-label="<?php esc_attr_e( 'Emoji', 'bandhan-community' ); ?>">
											<emoji-picker class="bc-emoji-picker light" data-source="<?php echo esc_attr( BNDC_PLUGIN_URL . 'public/assets/vendor/emoji-picker-element/data.json' ); ?>" x-on:emoji-click="feedLbActivity.newComment = ( feedLbActivity.newComment || '' ) + $event.detail.unicode"></emoji-picker>
										</div>
									</template>
								</div>
								<button class="bc-btn bc-btn--primary bc-btn--sm"
										:disabled="! feedLbActivity.newComment?.trim() || feedLbActivity._commenting"
										x-on:click="submitComment(feedLbActivity)">
									<?php esc_html_e( 'Send', 'bandhan-community' ); ?>
								</button>
							</div>
							<?php endif; ?>
						</div>
					</template>
				</div>

			</div><!-- /.bc-media-lightbox__panel -->
		</div>
	</template>
</div>

<?php
// Full searchable emoji picker (same web component as the Reactions admin).
// Bundled locally (public/assets/vendor/emoji-picker-element/, Apache-2.0) —
// WordPress.org guideline 8 forbids loading JS from third-party CDNs. The
// matching <emoji-picker> tags set data-source to the bundled data.json so
// the component never falls back to its default jsDelivr data URL either.
?>
<?php bndc_enqueue_emoji_picker(); ?>

<?php bndc_inline_start(); ?>
	/**
	 * A shared-video card in the feed.
	 *
	 * Three playback modes, chosen by the site owner in
	 * Settings -> Modules -> Link previews:
	 *
	 *   click     nothing is requested from the provider until the member
	 *             presses play. The lightest option, and the only one where
	 *             people who scroll past are never disclosed to YouTube.
	 *   embed     the player loads with the post; the member presses play
	 *             inside it.
	 *   autoplay  plays muted once the card is on screen, and unloads again
	 *             when it leaves.
	 */
	function bndcVideoCard( preview ) {
		return {
			mode:     ( preview && preview.playback ) || 'click',
			playing:  false,
			muted:    false,
			_observer: null,

			init() {
				if ( ! preview || ! preview.embed ) return;

				if ( 'embed' === this.mode ) {
					this.playing = true;
					return;
				}

				if ( 'autoplay' !== this.mode ) return;

				// Someone who has asked their system to reduce motion should not
				// have video start on its own; they get click-to-play instead.
				if ( window.matchMedia && window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches ) {
					return;
				}

				if ( ! ( 'IntersectionObserver' in window ) ) return;

				// Load only while on screen, and tear the player down on the way
				// out. Without that, scrolling a long feed would leave a stack of
				// players running behind you.
				this._observer = new IntersectionObserver( ( entries ) => {
					entries.forEach( ( entry ) => {
						if ( entry.isIntersecting && ! this.playing ) {
							this.muted   = true;
							this.playing = true;
						} else if ( ! entry.isIntersecting && this.playing && this.muted ) {
							this.playing = false;
						}
					} );
				}, { threshold: 0.6 } );

				this._observer.observe( this.$el );
			},

			destroy() {
				if ( this._observer ) this._observer.disconnect();
			},

			// Autoplay only works muted — browsers block it otherwise. Pressing
			// play is an explicit action, so that path keeps sound.
			get frameSrc() {
				const base = ( preview && preview.embed ) || '';
				if ( ! base ) return '';
				if ( 'autoplay' === this.mode && this.muted ) return base + '&mute=1';
				if ( 'embed' === this.mode ) return base.replace( 'autoplay=1', 'autoplay=0' );
				return base;
			},

			// Pressing play on an autoplaying muted video should unmute it.
			play() {
				this.muted   = false;
				this.playing = true;
			},
		};
	}

function bndcFeed() {
	return {
		activities:      [],
		newPosts:        [],
		feedFilter:      '',      // Filter tab: '' (All) | following | trending | media.
		loading:         false,
		nextCursor:      0,
		hashtag:         '',
		bookmarksView:   false,   // "Saved" view (Pro Bookmarks module).
		singlePostId:    0,       // Single-post (permalink) view: ?bndc_post=ID.
		singleNotFound:  false,   // True when the requested single post is missing.
		baseUrl:         '',      // Base URL for building single-post permalinks.
		newPostContent:  '',
		newPostPrivacy:  'public',
		composerExpanded:false,
		composerOpen:    false,
		posting:         false,

		// Moderation refusal shown under the composer field. Kept as state
		// rather than a toast so it stays visible while the member edits.
		moderationNotice:   '',
		moderationSeverity: '',
		maxLength:       <?php echo (int) get_option( 'bndc_max_post_length', 5000 ); ?>,

		// Status-card backgrounds (key => CSS), parsed from data-backgrounds.
		backgrounds:  {},
		postBg:       '',
		postBgImage:  null, // { file, url } — image background (blob URL for preview)

		// Scheduling (Pro). canSchedule is read from data-can-schedule.
		canSchedule:         false,
		showSchedule:        false,
		scheduledAt:         '',    // datetime-local value (site timezone)
		scheduleMin:         '',    // min attr for the picker (now + 1 min)
		showScheduledManager:false,
		scheduledPosts:      [],
		scheduledCount:      0,
		scheduledLoading:    false,

		// Feeling / activity (Pro).
		canFeeling:       false,
		feelingsList:     [],
		activitiesList:   [],
		showFeelingModal: false,
		feelingTab:       'feelings',
		feelingSearch:    '',
		selectedFeeling:  null,   // { type, key, emoji, label, detail }
		activityDraft:    null,   // activity being detailed
		activityDetail:   '',

		// Reactors ("who liked") modal state.
		reactorsOpen:     false,
		reactors:         [],
		reactorsLoading:  false,

		// Custom reactions (Pro). Defaults to a single "Like".
		reactionTypes:    [],
		reactionPickerId: null,   // activity id whose picker is open
		_pickerHold: null,        // long-press timer (touch)
		_pickerLongPress: false,  // suppresses the click a long press ends with
		_pickerTimer:     null,

		// Report-post modal state.
		reportOpen:       false,
		reportTarget:     null,
		reportReason:     '',
		reportSubmitting: false,

		// Reshare modal state.
		canReshare:   false,
		shareOpen:    false,

		// Pin Posts (Pro). canPin = feature active for this user; pin state is
		// per-activity via activity.can_pin and activity.is_pinned.
		canPin:       false,
		shareTarget:  null,   // the activity the user clicked "Share" on
		shareComment: '',
		sharePrivacy: 'public',
		sharing:      false,
		restUrl:         '<?php echo esc_url( rest_url( BNDC_REST_NS ) ); ?>',
		nonce:           '<?php echo esc_js( wp_create_nonce( 'wp_rest' ) ); ?>',
		currentUserId:   <?php echo (int) $bndc_current_uid; ?>,
		isAdmin:         <?php echo esc_js( $bndc_is_admin ); ?>,

		// Media attachments (handled by the Media module when active).
		attachedMedia:     [],
		mediaEditIndex:    null,  // index into attachedMedia being edited in the modal
		mediaEditAlt:      '',
		maxMediaFiles:     <?php echo (int) apply_filters( 'bndc_max_media_per_post', 10 ); ?>,
		maxImageBytes:     8 * 1024 * 1024,
		maxGifBytes:       5 * 1024 * 1024,
		maxVideoBytes:     100 * 1024 * 1024,
		maxDocBytes:       10 * 1024 * 1024,
		allowedMediaTypes: ['image/jpeg','image/png','image/webp','image/gif','video/mp4','video/webm','video/ogg'],
		// Document extensions accepted in addition to the MIME list above (Office
		// files like .docx are ZIP containers, so their browser MIME is unreliable).
		allowedDocExts:    <?php echo wp_json_encode( bndc_media_document_types()['extensions'] ); ?>,
		removeLabel:       '<?php echo esc_js( __( 'Remove media', 'bandhan-community' ) ); ?>',

		// Feed media lightbox (Facebook-style gallery viewer).
		feedLb: { open: false, items: [], index: 0, activityId: 0 },

		// Poll composer state (Polls Pro module).
		showPollComposer: false,
		pollQuestion:     '',
		pollOptions:      ['', ''],
		pollMultiple:     false,

		// Emoji picker.
		showEmoji: false,
		emojis: ['😀','😄','😁','😆','😅','😂','🙂','😉','😊','😍','😘','😎','🤩','🤔','😴','😮','😢','😭','😡','🥳','🤗','🙄','😬','🤝','👍','👎','👏','🙌','🙏','💪','✌️','👋','🔥','❤️','🧡','💛','💚','💙','💜','💯','✨','⭐','🌟','🎉','🎊','🚀','🏆','🎁','☕','🍕'],

		// Pro module state — injected directly from PHP so Alpine never evaluates
		// a template expression referencing an undefined reactive property.
		// Each active Pro module adds its defaults via the bndc_feed_component_state filter.
		...<?php echo wp_json_encode( (object) apply_filters( 'bndc_feed_component_state', [] ) ); ?>,

		// Pro module methods — each active module outputs its JS methods here via PHP.
		// This guarantees methods exist before Alpine initialises any expression referencing them.
		// ── Media getters ────────────────────────────────────────────────────────
		get imageMedia() {
			// Non-document media (photos + videos) — returns same object refs for indexOf().
			return this.attachedMedia.filter( m => ! m.isDoc );
		},
		get docMedia() {
			return this.attachedMedia.filter( m => m.isDoc );
		},

		// ── Photo edit modal ──────────────────────────────────────────────────────
		openMediaEdit( index ) {
			this.mediaEditIndex = index;
			this.mediaEditAlt   = this.attachedMedia[ index ]?.altText ?? '';
		},
		closeMediaEdit() {
			this.mediaEditIndex = null;
			this.mediaEditAlt   = '';
		},
		saveMediaAlt() {
			if ( this.mediaEditIndex !== null && this.attachedMedia[ this.mediaEditIndex ] ) {
				this.attachedMedia[ this.mediaEditIndex ].altText = this.mediaEditAlt;
			}
			this.closeMediaEdit();
		},

		<?php do_action( 'bndc_feed_component_methods' ); ?>

		async init() {
			// Load admin-defined reactions from the root element.
			try {
				this.reactionTypes = JSON.parse(this.$el.dataset.reactions || '[]');
			} catch (e) { this.reactionTypes = []; }
			try {
				this.backgrounds = JSON.parse(this.$el.dataset.backgrounds || '{}');
			} catch (e) { this.backgrounds = {}; }
			this.canReshare = this.$el.dataset.canReshare === '1';
			this.canPin     = this.$el.dataset.canPin     === '1';
			this.canSchedule = this.$el.dataset.canSchedule === '1';
			if ( this.canSchedule ) {
				this.refreshScheduleMin();
				this.loadScheduledCount();
			}
			this.hashtag = this.$el.dataset.hashtag || '';
			this.bookmarksView = this.$el.dataset.bookmarks === '1';
			this.baseUrl = this.$el.dataset.base || window.location.pathname;
			this.canFeeling = this.$el.dataset.canFeeling === '1';
			if ( this.canFeeling ) {
				try { this.feelingsList   = this._mapEntries( JSON.parse( this.$el.dataset.feelings   || '{}' ) ); } catch (e) { this.feelingsList = []; }
				try { this.activitiesList = this._mapEntries( JSON.parse( this.$el.dataset.activities || '{}' ) ); } catch (e) { this.activitiesList = []; }
			}

			// Single-post (permalink) view: ?bndc_post=ID shows just one post.
			const urlParams = new URLSearchParams( window.location.search );
			this.singlePostId = parseInt( urlParams.get( 'bndc_post' ) || '0', 10 ) || 0;

			// Filter tab from the URL (?filter=), validated against known values.
			const urlFilter = urlParams.get( 'filter' ) || '';
			this.feedFilter = [ 'following', 'trending', 'media' ].includes( urlFilter ) ? urlFilter : '';

			if ( this.singlePostId ) {
				await this.loadSinglePost();
				this._initPollVoting();
				return; // No feed list, no new-post polling in single view.
			}

			await this.loadFeed();
			this._initPollVoting();
			<?php $bndc_poll_interval = max( 0, min( 600, (int) get_option( 'bndc_feed_poll_interval', 20 ) ) ); ?>
			<?php if ( $bndc_poll_interval > 0 ) : ?>
			// Auto-check for new activity (admin-configurable; paused when tab hidden).
			setInterval( () => this.pollNew(), <?php echo (int) $bndc_poll_interval * 1000; ?> );
			<?php endif; ?>

			// Pro module init hooks (e.g. register bc-post-created listeners, bind events).
			<?php do_action( 'bndc_feed_init_tail' ); ?>
		},

		// Build the permalink URL for a single post.
		postUrl( id ) {
			const b = this.baseUrl || window.location.pathname;
			return b + ( b.indexOf( '?' ) === -1 ? '?' : '&' ) + 'bndc_post=' + id;
		},

		// Load one post by id for the single-post (permalink) view.
		async loadSinglePost() {
			if ( this.loading ) return;
			this.loading = true;
			try {
				const res  = await fetch( `${this.restUrl}/feed/${this.singlePostId}`, { headers: { 'X-WP-Nonce': this.nonce } } );
				const json = await res.json();

				if ( json && json.success && json.data ) {
					const item = this.decorate( json.data );
					item.showComments = true;          // Comments expanded by default on a permalink.
					this.activities   = [ item ];
					this.loadComments( item );
				} else {
					this.singleNotFound = true;
				}
			} catch (e) {
				console.error( 'Bandhan Community single post error:', e );
				this.singleNotFound = true;
			} finally {
				this.loading = false;
			}
		},

		// ── Feeling / activity (Pro) ──────────────────────────────────────

		// Turn a { key: {emoji,label,...} } map into an array with the key kept.
		_mapEntries( obj ) {
			return Object.keys( obj || {} ).map( k => ({ key: k, ...obj[k] }) );
		},

		get filteredFeelings() {
			const q = this.feelingSearch.trim().toLowerCase();
			return q ? this.feelingsList.filter( f => f.label.toLowerCase().includes( q ) ) : this.feelingsList;
		},
		get filteredActivities() {
			const q = this.feelingSearch.trim().toLowerCase();
			return q ? this.activitiesList.filter( a => a.label.toLowerCase().includes( q ) ) : this.activitiesList;
		},

		// Display text like "is feeling happy" / "is watching The Office".
		feelingText( f ) {
			if ( ! f ) return '';
			if ( f.type === 'activity' ) {
				return '<?php echo esc_js( __( 'is', 'bandhan-community' ) ); ?> ' + f.label + ( f.detail ? ' ' + f.detail : '' );
			}
			return '<?php echo esc_js( __( 'is feeling', 'bandhan-community' ) ); ?> ' + f.label;
		},

		openFeelingModal() {
			this.feelingSearch  = '';
			this.activityDraft  = null;
			this.activityDetail = '';
			this.feelingTab     = 'feelings';
			// Close the other composer panels so only the feeling picker shows.
			this.showEmoji        = false;
			this.showPollComposer = false;
			this.showSchedule     = false;
			this.showFeelingModal = true;
		},
		closeFeelingModal() { this.showFeelingModal = false; },
		feelingBack() {
			if ( this.activityDraft ) { this.activityDraft = null; this.activityDetail = ''; }
			else this.closeFeelingModal();
		},
		pickFeeling( f ) {
			this.selectedFeeling = { type: 'feeling', key: f.key, emoji: f.emoji, label: f.label, detail: '' };
			this.closeFeelingModal();
		},
		startActivity( a ) {
			this.activityDraft  = a;
			this.activityDetail = '';
			this.$nextTick( () => { this.$refs.activityInput && this.$refs.activityInput.focus(); } );
		},
		confirmActivity() {
			if ( ! this.activityDraft ) return;
			const a = this.activityDraft;
			this.selectedFeeling = { type: 'activity', key: a.key, emoji: a.emoji, label: a.label, detail: this.activityDetail.trim() };
			this.activityDraft  = null;
			this.activityDetail = '';
			this.closeFeelingModal();
		},
		clearFeeling() { this.selectedFeeling = null; },

		// ── Scheduling (Pro) ──────────────────────────────────────────────

		// Build the picker's min attribute (now + 1 min) in local "YYYY-MM-DDTHH:MM".
		refreshScheduleMin() {
			const d = new Date( Date.now() + 60000 );
			this.scheduleMin = this._toLocalInput( d );
		},

		// ── Timezone helpers ──────────────────────────────────────────────
		// The <input type="datetime-local"> value is in the BROWSER's timezone.
		// We always send the server an absolute UTC instant (ISO 8601) so the
		// publish moment matches the user's wall clock regardless of the site's
		// WordPress timezone setting, and we format times back in the browser tz.

		// "YYYY-MM-DDTHH:MM" (browser-local) for a datetime-local input.
		_toLocalInput( d ) {
			const pad = n => String(n).padStart(2, '0');
			return `${d.getFullYear()}-${pad(d.getMonth()+1)}-${pad(d.getDate())}T${pad(d.getHours())}:${pad(d.getMinutes())}`;
		},

		// A picker value (browser-local) -> absolute UTC ISO string for the API.
		_localInputToUtcIso( value ) {
			if ( ! value ) return '';
			const d = new Date( value ); // parsed as browser-local time
			return isNaN( d ) ? '' : d.toISOString();
		},

		// A server UTC datetime ("YYYY-MM-DD HH:MM:SS") -> JS Date.
		_utcToDate( utc ) {
			if ( ! utc ) return null;
			const d = new Date( utc.replace( ' ', 'T' ) + 'Z' );
			return isNaN( d ) ? null : d;
		},

		// Human display of a server UTC datetime, in the browser timezone.
		fmtScheduled( utc ) {
			const d = this._utcToDate( utc );
			if ( ! d ) return '';
			return d.toLocaleString( undefined, { year: 'numeric', month: 'short', day: 'numeric', hour: 'numeric', minute: '2-digit' } );
		},

		// datetime-local input value (browser tz) for a server UTC datetime.
		utcToLocalInput( utc ) {
			const d = this._utcToDate( utc );
			return d ? this._toLocalInput( d ) : '';
		},

		// Close every expandable composer panel in one call.
		closePanels() {
			this.showPollComposer = false;
			this.showEmoji        = false;
			this.showSchedule     = false;
			if ( typeof this.gifOpen      !== 'undefined' ) this.gifOpen      = false;
			if ( typeof this.locationOpen !== 'undefined' ) this.locationOpen = false;
		},

		toggleSchedule() {
			this.refreshScheduleMin();
			const opening = ! this.showSchedule;
			this.closePanels();
			if ( opening ) this.showSchedule = true;
		},

		// Emoji picker toggle — closes all other composer panels when opened.
		// Positioning is pure CSS: .bc-emoji-pop anchors to the full-width
		// toolbar row (not the button), so it stays inside the modal wherever
		// the Emoji button sits.
		toggleEmoji() {
			const opening = ! this.showEmoji;
			this.closePanels();
			if ( opening ) this.showEmoji = true;
		},

		clearSchedule() {
			this.scheduledAt  = '';
			this.showSchedule = false;
		},

		async loadScheduledCount() {
			try {
				const res  = await fetch( `${this.restUrl}/feed/scheduled`, { headers: { 'X-WP-Nonce': this.nonce } } );
				const json = await res.json();
				if ( json.success ) this.scheduledCount = json.data.length;
			} catch (e) { /* non-critical */ }
		},

		async openScheduledManager() {
			this.showScheduledManager = true;
			this.scheduledLoading     = true;
			this.refreshScheduleMin();
			try {
				const res  = await fetch( `${this.restUrl}/feed/scheduled`, { headers: { 'X-WP-Nonce': this.nonce } } );
				const json = await res.json();
				this.scheduledPosts = json.success
					? json.data.map( p => ({
						...p,
						_editing:      false,
						_displayLocal: this.fmtScheduled( p.publish_at ),
						_inputLocal:   this.utcToLocalInput( p.publish_at ),
						_newAt:        this.utcToLocalInput( p.publish_at ),
					}) )
					: [];
				this.scheduledCount = this.scheduledPosts.length;
			} catch (e) {
				this.scheduledPosts = [];
			} finally {
				this.scheduledLoading = false;
			}
		},

		closeScheduledManager() {
			this.showScheduledManager = false;
		},

		async saveReschedule(post) {
			if ( ! post._newAt ) return;
			try {
				const res  = await fetch( `${this.restUrl}/feed/${post.id}/reschedule`, {
					method:  'PUT',
					headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': this.nonce },
					body:    JSON.stringify({ publish_at: this._localInputToUtcIso( post._newAt ) }),
				} );
				const json = await res.json();
				if ( json.success && json.data ) {
					post.publish_at    = json.data.publish_at;
					post._displayLocal = this.fmtScheduled( json.data.publish_at );
					post._inputLocal   = this.utcToLocalInput( json.data.publish_at );
					post._editing      = false;
					window.bndcToast && window.bndcToast.success( json.message || '<?php echo esc_js( __( 'Schedule updated.', 'bandhan-community' ) ); ?>' );
				} else {
					window.bndcToast && window.bndcToast.error( json.message || '<?php echo esc_js( __( 'Could not update the schedule.', 'bandhan-community' ) ); ?>' );
				}
			} catch (e) {
				window.bndcToast && window.bndcToast.error( '<?php echo esc_js( __( 'Could not update the schedule.', 'bandhan-community' ) ); ?>' );
			}
		},

		async publishNow(post) {
			try {
				const res  = await fetch( `${this.restUrl}/feed/${post.id}/reschedule`, {
					method:  'PUT',
					headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': this.nonce },
					body:    JSON.stringify({ publish_now: true }),
				} );
				const json = await res.json();
				if ( json.success ) {
					this.scheduledPosts = this.scheduledPosts.filter( p => p.id !== post.id );
					this.scheduledCount = this.scheduledPosts.length;
					window.bndcToast && window.bndcToast.success( json.message || '<?php echo esc_js( __( 'Post published!', 'bandhan-community' ) ); ?>' );
					this.loadFeed();
				}
			} catch (e) {
				window.bndcToast && window.bndcToast.error( '<?php echo esc_js( __( 'Could not publish the post.', 'bandhan-community' ) ); ?>' );
			}
		},

		async cancelScheduled(post) {
			if ( ! window.confirm( '<?php echo esc_js( __( 'Cancel this scheduled post? This cannot be undone.', 'bandhan-community' ) ); ?>' ) ) return;
			try {
				const res  = await fetch( `${this.restUrl}/feed/${post.id}`, {
					method:  'DELETE',
					headers: { 'X-WP-Nonce': this.nonce },
				} );
				const json = await res.json();
				if ( json.success ) {
					this.scheduledPosts = this.scheduledPosts.filter( p => p.id !== post.id );
					this.scheduledCount = this.scheduledPosts.length;
				}
			} catch (e) {
				window.bndcToast && window.bndcToast.error( '<?php echo esc_js( __( 'Could not cancel the post.', 'bandhan-community' ) ); ?>' );
			}
		},

		// Reactions shown in the picker — only those with an emoji set.
		get pickerReactions() {
			return (this.reactionTypes || []).filter(r => r.emoji && r.emoji.trim() !== '');
		},

		// True when more than one selectable reaction exists.
		get hasMultiReactions() {
			return this.pickerReactions.length > 1;
		},

		// Look up a reaction definition by slug.
		reactionBySlug(slug) {
			return (this.reactionTypes || []).find(r => r.slug === slug) || null;
		},

		// The emoji for a reaction slug (used in the reactors popup).
		reactionEmoji(slug) {
			const r = this.reactionBySlug(slug);
			return (r && r.emoji) ? r.emoji : '❤️';
		},

		// Text only. The emoji is rendered as the button's icon, so including it
		// here as well showed it twice wherever the label is visible.
		reactionLabel(activity) {
			const r = activity.user_reaction ? this.reactionBySlug(activity.user_reaction) : null;
			if (r && r.label) return r.label;
			return '<?php echo esc_js( __( 'Like', 'bandhan-community' ) ); ?>';
		},

		openPicker(activity) {
			if (!this.hasMultiReactions) return;
			clearTimeout(this._pickerTimer);
			this.reactionPickerId = activity.id;
		},

		// ---- Long press opens the picker on a touch screen ----
		//
		// Held for 450ms: long enough not to fire while scrolling past, short
		// enough not to feel stuck. Any movement cancels it, so a scroll that
		// starts on the button never opens the picker.
		pickerTouchStart(activity) {
			if (!this.hasMultiReactions) return;
			this._pickerLongPress = false;
			clearTimeout(this._pickerHold);
			this._pickerHold = setTimeout(() => {
				this._pickerLongPress = true;
				this.openPicker(activity);
			}, 450);
		},

		pickerTouchEnd() {
			clearTimeout(this._pickerHold);
			// A long press already opened the picker, so the tap that ends it
			// must not also toggle the like. Cleared on the next tick, after the
			// click event this touch produces has been and gone.
			if (this._pickerLongPress) {
				setTimeout(() => { this._pickerLongPress = false; }, 0);
			}
		},

		pickerTouchCancel() {
			clearTimeout(this._pickerHold);
		},
		closePicker() {
			this._pickerTimer = setTimeout(() => { this.reactionPickerId = null; }, 250);
		},

		// Set (or switch) a reaction via the Pro endpoint with accurate counts.
		async react(activity, slug) {
			this.reactionPickerId = null;
			try {
				const res  = await fetch(`${this.restUrl}/reactions/react`, {
					method:  'POST',
					headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': this.nonce },
					body:    JSON.stringify({ object_type: 'activity', object_id: activity.id, reaction: slug }),
				});
				const json = await res.json();
				if (json.success) {
					activity.reaction_count = json.data.count;
					activity.user_reacted   = true;
					activity.user_reaction  = json.data.reaction;
				}
			} catch (e) {}
		},

		async unreact(activity) {
			try {
				const res  = await fetch(`${this.restUrl}/reactions/react`, {
					method:  'DELETE',
					headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': this.nonce },
					body:    JSON.stringify({ object_type: 'activity', object_id: activity.id }),
				});
				const json = await res.json();
				if (json.success) {
					activity.reaction_count = json.data.count;
					activity.user_reacted   = false;
					activity.user_reaction  = '';
				}
			} catch (e) {}
		},

		// Main button click: toggle off if reacted, else react with the first
		// (default) reaction. Falls back to the legacy like when Pro is inactive.
		primaryReaction(activity) {
			// A long press opens the picker and ends in a tap, which the browser
			// reports as a click on this button. Without this guard, opening the
			// picker on a phone would also like the post.
			if (this._pickerLongPress) return;

			const list = this.pickerReactions;
			if (list.length === 0) return this.toggleReaction(activity);
			if (activity.user_reacted) return this.unreact(activity);
			return this.react(activity, list[0].slug);
		},

		// Poll vote delegation — handles clicks on poll option buttons injected
		// via bndc_activity_content filter (server-side HTML inside x-html="activity.content").
		_initPollVoting() {
			document.getElementById('bc-feed-app')?.addEventListener('click', async (e) => {
				const btn = e.target.closest('.bc-poll__vote-btn');
				if ( ! btn ) return;
				e.preventDefault();
				const pollId   = btn.dataset.pollId;
				const optionId = btn.dataset.optionId;
				const rest     = btn.dataset.rest || this.restUrl;
				const nonce    = btn.dataset.nonce || this.nonce;
				if ( btn.disabled ) return;
				btn.disabled = true;
				try {
					const res  = await fetch(`${rest}/polls/${pollId}/vote`, {
						method:  'POST',
						headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': nonce },
						body:    JSON.stringify({ option_ids: [ parseInt(optionId, 10) ] }),
					});
					const json = await res.json();
					if ( json.success ) {
						// Re-fetch the activity to get the updated poll HTML.
						const actIdx = this.activities.findIndex(a => {
							const el = document.querySelector(`[data-id="${a.id}"] .bc-poll__vote-btn[data-poll-id="${pollId}"]`);
							return !!el;
						});
						if ( actIdx !== -1 ) {
							const r2   = await fetch(`${rest}/feed/${this.activities[actIdx].id}`, { headers: { 'X-WP-Nonce': nonce } });
							const j2   = await r2.json();
							if ( j2.success ) this.activities[actIdx] = j2.data;
						}
					} else {
						window.bndcToast?.error(json.message || '<?php echo esc_js( __( 'Could not record vote.', 'bandhan-community' ) ); ?>');
						btn.disabled = false;
					}
				} catch(err) {
					btn.disabled = false;
				}
			});
		},

		async loadFeed( append = false ) {
			if ( this.loading ) return;
			this.loading = true;
			try {
				const params = new URLSearchParams({ per_page: 20 });
				if ( this.nextCursor ) params.append( 'cursor', this.nextCursor );
				if ( this.hashtag ) params.append( 'hashtag', this.hashtag );
				if ( this.bookmarksView ) params.append( 'bookmarks', '1' );
				if ( this.feedFilter ) params.append( 'filter', this.feedFilter );

				const res  = await fetch( bndcRest( this.restUrl, `/feed`, `${params}` ), { headers: { 'X-WP-Nonce': this.nonce } } );
				const json = await res.json();

				if ( json.success ) {
					const items = json.data.map( a => this.decorate( a ) );
					this.activities  = append ? [ ...this.activities, ...items ] : items;
					this.nextCursor  = json.meta?.next_cursor ?? null;
				} else {
					console.error( 'Bandhan Community feed error:', json );
					window.bndcToast?.error( json.message || '<?php echo esc_js( __( 'Could not load the feed.', 'bandhan-community' ) ); ?>' );
				}
			} catch (e) {
				console.error( 'Bandhan Community feed error:', e );
				window.bndcToast?.error( '<?php echo esc_js( __( 'Could not load the feed.', 'bandhan-community' ) ); ?>' );
			} finally {
				this.loading = false;
			}
		},

		// Add the per-item view state used by the template.
		decorate( a ) {
			return {
				...a,
				showComments:    false,
				comments:        [],
				newComment:      '',
				_commentsLoaded: false,
				_commenting:     false,
				showMenu:        false,
				editing:         false,
				editContent:     '',
				_saving:         false,
			};
		},

		async loadMore() {
			if ( this.nextCursor ) await this.loadFeed( true );
		},

		// Poll for activity newer than what's shown, buffering it behind a banner
		// so the user's scroll position isn't disrupted.
		async pollNew() {
			// No polling in the Saved (bookmarks) view or on filter tabs:
			// Saved only changes through the user's own actions, and the
			// Following/Trending/Media tabs have different membership and
			// ordering semantics — polling the general feed would inject
			// posts that don't belong to the current view.
			if ( document.hidden || this.loading || this.bookmarksView || this.feedFilter ) return;
			const topId = this.activities.length ? Math.max( ...this.activities.map( a => a.id ) ) : 0;
			try {
				const pollParams = new URLSearchParams({ per_page: 20 });
				if ( this.hashtag ) pollParams.append( 'hashtag', this.hashtag );
				const res  = await fetch( bndcRest( this.restUrl, `/feed`, `${pollParams}` ), { headers: { 'X-WP-Nonce': this.nonce } } );
				const json = await res.json();
				if ( ! json.success ) return;
				const seen  = new Set( [ ...this.activities, ...this.newPosts ].map( a => a.id ) );
				const fresh = json.data.filter( a => a.id > topId && ! seen.has( a.id ) ).map( a => this.decorate( a ) );
				if ( fresh.length ) {
					// Newest first.
					this.newPosts = [ ...fresh.sort( ( a, b ) => b.id - a.id ), ...this.newPosts ];
				}
			} catch (e) {}
		},

		// ── Rich-text formatting (composer + edit form) ─────────────────────
		// Wrap the selection in `ta` with marker pairs; returns the new value
		// and caret positions so callers can sync their own x-model.
		// A ` marker on a multi-line selection upgrades to a ``` code fence.
		_rtApply( ta, marker ) {
			const s   = ta.selectionStart ?? 0;
			const e   = ta.selectionEnd ?? s;
			const val = ta.value;
			const sel = val.slice( s, e );
			let pre   = marker;
			let post  = marker;
			if ( marker === '`' && sel.includes( '\n' ) ) {
				pre  = '```\n';
				post = '\n```';
			}
			return {
				value: val.slice( 0, s ) + pre + sel + post + val.slice( e ),
				start: s + pre.length,
				end:   e + pre.length,
			};
		},

		// Toolbar buttons in the create-post modal.
		rtWrap( marker ) {
			const ta = this.$refs && this.$refs.composerText;
			if ( ! ta ) return;
			const r = this._rtApply( ta, marker );
			this.newPostContent = r.value;
			this.$nextTick( () => { ta.focus(); ta.setSelectionRange( r.start, r.end ); } );
		},

		// Ctrl/Cmd+B → bold, Ctrl/Cmd+I → italic (composer textarea).
		rtKeydown( e ) {
			if ( ! ( e.ctrlKey || e.metaKey ) ) return;
			const key = e.key.toLowerCase();
			if ( key === 'b' ) { e.preventDefault(); this.rtWrap( '**' ); }
			else if ( key === 'i' ) { e.preventDefault(); this.rtWrap( '*' ); }
		},

		// Toolbar buttons in the inline edit form (textarea found relative to
		// the clicked button, since edit forms live inside the x-for loop).
		rtWrapEdit( activity, ev, marker ) {
			const ta = ev.target.closest( '.bc-activity-item__edit' )?.querySelector( 'textarea' );
			if ( ! ta ) return;
			const r = this._rtApply( ta, marker );
			activity.editContent = r.value;
			this.$nextTick( () => { ta.focus(); ta.setSelectionRange( r.start, r.end ); } );
		},

		// Prefix each selected line with a list marker ("- " or "1. ").
		_rtListApply( ta, ordered ) {
			const s   = ta.selectionStart ?? 0;
			const e   = ta.selectionEnd ?? s;
			const val = ta.value;
			// Expand the selection to whole lines.
			const ls  = val.lastIndexOf( '\n', s - 1 ) + 1;
			let le    = val.indexOf( '\n', e );
			if ( le === -1 ) le = val.length;
			let n = 0;
			const block = val.slice( ls, le ).split( '\n' )
				.map( ( l ) => l.trim() === '' ? l : ( ordered ? ( ++n ) + '. ' : '- ' ) + l )
				.join( '\n' );
			return { value: val.slice( 0, ls ) + block + val.slice( le ), start: ls, end: ls + block.length };
		},

		rtList( ordered ) {
			const ta = this.$refs && this.$refs.composerText;
			if ( ! ta ) return;
			const r = this._rtListApply( ta, ordered );
			this.newPostContent = r.value;
			this.$nextTick( () => { ta.focus(); ta.setSelectionRange( r.start, r.end ); } );
		},

		rtListEdit( activity, ev, ordered ) {
			const ta = ev.target.closest( '.bc-activity-item__edit' )?.querySelector( 'textarea' );
			if ( ! ta ) return;
			const r = this._rtListApply( ta, ordered );
			activity.editContent = r.value;
			this.$nextTick( () => { ta.focus(); ta.setSelectionRange( r.start, r.end ); } );
		},

		// Switch feed filter tab and reload the list from the top.
		async setFeedFilter( filter ) {
			if ( this.loading || filter === this.feedFilter ) return;
			this.feedFilter = filter;
			this.nextCursor = null;
			this.newPosts   = [];

			// Keep the URL shareable/reload-safe (same pattern as ?hashtag=).
			const url = new URL( window.location.href );
			if ( filter ) url.searchParams.set( 'filter', filter );
			else url.searchParams.delete( 'filter' );
			window.history.replaceState( {}, '', url );

			await this.loadFeed();
		},

		// Reveal buffered new posts at the top of the feed.
		showNewPosts() {
			if ( ! this.newPosts.length ) return;
			this.activities = [ ...this.newPosts, ...this.activities ];
			this.newPosts   = [];
			window.scrollTo( { top: 0, behavior: 'smooth' } );
		},

		async submitPost() {
			const hasText  = this.newPostContent.trim().length > 0;
			const hasMedia = this.attachedMedia.length > 0;
			const hasGif   = !! this.attachedGif;
			if ( ( ! hasText && ! hasMedia && ! hasGif ) || this.posting ) return;
			this.posting = true;
			try {
				// has_media is also true when a GIF is attached so the server's
				// "empty post" guard passes for GIF-only posts.
				const postBody = {
					content:    this.newPostContent,
					privacy:    this.newPostPrivacy,
					has_media:  hasMedia || hasGif,
					background: ( hasMedia || hasGif ) ? '' : this.postBg,
					gif:        this.attachedGif || null,
				};
				if ( this.canSchedule && this.scheduledAt ) {
					postBody.publish_at = this._localInputToUtcIso( this.scheduledAt );
				}
				const res  = await fetch( `${this.restUrl}/feed`, {
					method:  'POST',
					headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': this.nonce },
					body:    JSON.stringify( postBody ),
				} );
				const json = await res.json();
				if ( ! json.success ) {
					// A moderation refusal is shown under the field and left
					// there. It is the one failure the member can actually act
					// on, and they need to read it while editing — unlike a
					// network error, which a toast is fine for.
					//
					// Note the response shape: WP_Error from the REST guard has
					// no `success` key at all, so this branch catches it, and
					// json.code is what distinguishes it from a genuine failure.
					if ( json.code === 'bndc_content_blocked' || json.code === 'bndc_content_warned' ) {
						this.moderationSeverity = ( json.code === 'bndc_content_warned' ) ? 'warn' : 'block';
						this.moderationNotice   = json.message || '';
						this.$nextTick( () => { this.$refs.composerText && this.$refs.composerText.focus(); } );
						return;
					}

					window.bndcToast && window.bndcToast.error( json.message || '<?php echo esc_js( __( 'Could not publish your post.', 'bandhan-community' ) ); ?>' );
					return;
				}

				this.moderationNotice   = '';
				this.moderationSeverity = '';

				let activity = { ...json.data, showComments: false, comments: [], newComment: '', _commentsLoaded: false, _commenting: false, showMenu: false, editing: false, editContent: '', _saving: false };

				// Allow Pro modules (GIF, location, etc.) to attach their metadata
				// inline — awaited — before the activity appears in the feed.
				// Each module outputs its JS here via the bndc_feed_after_post_create action.
				// A module sets _proNeedsRefresh = true only when it cannot patch
				// `activity` directly (i.e. when it needs a full server re-fetch).
				let _proNeedsRefresh = false;
				<?php do_action( 'bndc_feed_after_post_create' ); ?>

				// Attach a feeling / activity if one was chosen.
				if ( this.canFeeling && this.selectedFeeling ) {
					try {
						const fr = await fetch( `${this.restUrl}/feed/${activity.id}/feeling`, {
							method:  'POST',
							headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': this.nonce },
							body:    JSON.stringify( this.selectedFeeling ),
						} );
						const fj = await fr.json();
						if ( fj.success ) activity.feeling = fj.data;
					} catch (e) { /* non-critical */ }
				}

				// Upload any attached media linked to the new post, then refresh.
				if ( hasMedia ) {
					await this.uploadAttachedMedia( activity.id );
				}

				// Upload background image (if chosen) — stored as activity meta.
				if ( this.postBgImage ) {
					await this.uploadBgImage( activity.id );
				}

				// Create poll if one was composed.
				const hasPoll = this.showPollComposer && this.pollQuestion.trim() && this.pollOptions.filter(o => o.trim()).length >= 2;
				if ( hasPoll ) {
					const opts = this.pollOptions.map(o => o.trim()).filter(Boolean);
					const pr   = await fetch(`${this.restUrl}/polls`, {
						method:  'POST',
						headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': this.nonce },
						body:    JSON.stringify({ activity_id: activity.id, question: this.pollQuestion.trim(), options: opts, is_multiple: this.pollMultiple }),
					});
					await pr.json(); // fire and forget; re-fetch refreshes HTML
				}

				// Scheduled posts stay out of the live feed — confirm and bump the
				// manager count instead of inserting the (hidden) activity.
				if ( activity.is_scheduled ) {
					this.scheduledCount += 1;
					window.bndcToast && window.bndcToast.success(
						json.message || '<?php echo esc_js( __( 'Post scheduled!', 'bandhan-community' ) ); ?>'
					);
					this.resetComposer();
					return;
				}

				// Refresh the activity so rendered content includes media / poll HTML,
				// or when a Pro module signals it needs a server re-fetch.
				if ( hasMedia || hasPoll || _proNeedsRefresh || this.postBgImage ) {
					try {
						const r2 = await fetch( `${this.restUrl}/feed/${activity.id}`, { headers: { 'X-WP-Nonce': this.nonce } } );
						const j2 = await r2.json();
						if ( j2.success ) activity = { ...activity, ...j2.data };
					} catch (e) { /* keep original */ }
				}

				this.activities.unshift( activity );
				this.resetComposer();
			} catch (e) {
				console.error( 'Bandhan Community post error:', e );
				window.bndcToast && window.bndcToast.error( '<?php echo esc_js( __( 'Could not publish your post.', 'bandhan-community' ) ); ?>' );
			} finally {
				this.posting = false;
			}
		},

		// ── Media upload ──────────────────────────────────────────────────

		openMediaPicker() {
			if ( this.$refs.mediaInput ) this.$refs.mediaInput.click();
		},

		handleMediaSelect( event ) {
			const files = Array.from( event.target.files || [] );
			for ( const file of files ) {
				if ( this.attachedMedia.length >= this.maxMediaFiles ) {
					window.bndcToast && window.bndcToast.warning(
						'<?php echo esc_js( __( 'You can attach up to', 'bandhan-community' ) ); ?> ' + this.maxMediaFiles + ' <?php echo esc_js( __( 'files.', 'bandhan-community' ) ); ?>'
					);
					break;
				}

				const ext        = ( file.name.split( '.' ).pop() || '' ).toLowerCase();
				const isMediaType = this.allowedMediaTypes.includes( file.type );
				const isDoc       = ! isMediaType && this.allowedDocExts.includes( ext );

				if ( ! isMediaType && ! isDoc ) {
					window.bndcToast && window.bndcToast.error(
						'<?php echo esc_js( __( 'Unsupported file type:', 'bandhan-community' ) ); ?> ' + file.name
					);
					continue;
				}

				const isVideo  = isMediaType && file.type.indexOf( 'video/' ) === 0;
				const isGif    = file.type === 'image/gif';
				const maxBytes = isDoc ? this.maxDocBytes
					: ( isVideo ? this.maxVideoBytes : ( isGif ? this.maxGifBytes : this.maxImageBytes ) );
				if ( file.size > maxBytes ) {
					window.bndcToast && window.bndcToast.error(
						file.name + ' <?php echo esc_js( __( 'is too large.', 'bandhan-community' ) ); ?>'
					);
					continue;
				}

				this.attachedMedia.push({
					file,
					url:     URL.createObjectURL( file ),
					isVideo,
					isDoc,
					ext:     ext.toUpperCase(),
					name:    file.name,
					altText: '',
				});
			}
			event.target.value = ''; // allow re-selecting the same file
			this.composerExpanded = true;
			if ( this.attachedMedia.length ) {
				this.postBg = ''; // backgrounds are text-only
				if ( this.postBgImage?.url ) URL.revokeObjectURL( this.postBgImage.url );
				this.postBgImage = null;
			}
		},

		removeMedia( index ) {
			const media = this.attachedMedia[ index ];
			if ( media && media.url ) URL.revokeObjectURL( media.url );
			this.attachedMedia.splice( index, 1 );
		},

		handleBgImageSelect( event ) {
			const file = event.target?.files?.[0];
			if ( ! file ) return;
			// Accept images only.
			if ( ! file.type.startsWith( 'image/' ) ) {
				window.bndcToast && window.bndcToast.error( '<?php echo esc_js( __( 'Please select an image file.', 'bandhan-community' ) ); ?>' );
				event.target.value = '';
				return;
			}
			if ( this.postBgImage?.url ) URL.revokeObjectURL( this.postBgImage.url );
			this.postBgImage      = { file, url: URL.createObjectURL( file ) };
			this.postBg           = ''; // clear colour preset
			this.composerExpanded = true;
			event.target.value    = '';
		},

		async uploadBgImage( activityId ) {
			if ( ! this.postBgImage?.file ) return;
			const form = new FormData();
			form.append( 'file', this.postBgImage.file );
			form.append( 'activity_id', activityId );
			form.append( 'is_bg_image', '1' );
			try {
				const res = await fetch( `${this.restUrl}/media`, {
					method:  'POST',
					headers: { 'X-WP-Nonce': this.nonce },
					body:    form,
				} );
				if ( ! res.ok ) {
					const err = await res.json().catch( () => ({}) );
					window.bndcToast && window.bndcToast.error( err.message || '<?php echo esc_js( __( 'Background image upload failed.', 'bandhan-community' ) ); ?>' );
				}
			} catch ( e ) {
				console.error( 'Bandhan Community bg image upload error:', e );
			}
		},

		// ── Feed gallery lightbox ─────────────────────────────────────────
		onMediaClick( event ) {
			const tile = event.target.closest( '.bc-media-gallery__item' );
			if ( ! tile ) return;
			const gallery = tile.closest( '.bc-media-gallery' );
			if ( ! gallery ) return;
			let items = [];
			try { items = JSON.parse( gallery.dataset.bcMedia || '[]' ); } catch ( e ) { items = []; }
			if ( ! items.length ) return;
			event.preventDefault();
			const index      = parseInt( tile.dataset.index || '0', 10 );
			const activityId = parseInt( gallery.dataset.activityId || '0', 10 );
			this.feedLb = { open: true, items, index: Math.min( index, items.length - 1 ), activityId };
			// Auto-load comments for the right panel.
			const activity = this.activities.find( a => a.id === activityId );
			if ( activity && ! activity._commentsLoaded ) {
				this.loadComments( activity );
			}
		},
		get feedLbItem() { return this.feedLb.items[ this.feedLb.index ] ?? null; },
		get feedLbActivity() {
			if ( ! this.feedLb.activityId ) return null;
			return this.activities.find( a => a.id === this.feedLb.activityId ) ?? null;
		},
		closeFeedLb() { this.feedLb = { open: false, items: [], index: 0, activityId: 0 }; },
		prevFeedLb() { const n = this.feedLb.items.length; this.feedLb.index = ( this.feedLb.index - 1 + n ) % n; },
		nextFeedLb() { const n = this.feedLb.items.length; this.feedLb.index = ( this.feedLb.index + 1 ) % n; },

		async uploadAttachedMedia( activityId ) {
			for ( const media of this.attachedMedia ) {
				const form = new FormData();
				form.append( 'file', media.file );
				form.append( 'activity_id', activityId );
				if ( media.altText ) form.append( 'alt_text', media.altText );
				try {
					// No Content-Type header — the browser sets the multipart boundary.
					const res  = await fetch( `${this.restUrl}/media`, {
						method:  'POST',
						headers: { 'X-WP-Nonce': this.nonce },
						body:    form,
					} );
					if ( ! res.ok ) {
						const err = await res.json().catch( () => ({}) );
						window.bndcToast && window.bndcToast.error( err.message || ( media.name + ': <?php echo esc_js( __( 'upload failed.', 'bandhan-community' ) ); ?>' ) );
					}
				} catch (e) {
					console.error( 'Bandhan Community media upload error:', e );
					window.bndcToast && window.bndcToast.error( '<?php echo esc_js( __( 'A media file failed to upload.', 'bandhan-community' ) ); ?>' );
				}
			}
		},

		resetComposer() {
			this.attachedMedia.forEach( m => m.url && URL.revokeObjectURL( m.url ) );
			this.attachedMedia = [];
			if ( this.postBgImage?.url ) URL.revokeObjectURL( this.postBgImage.url );
			this.postBgImage      = null;
			this.mediaEditIndex   = null;
			this.mediaEditAlt     = '';
			this.newPostContent   = '';
			this.postBg           = '';
			this.composerExpanded = false;
			this.composerOpen     = false;
			this.showPollComposer = false;
			this.pollQuestion     = '';
			this.pollOptions      = ['', ''];
			this.pollMultiple     = false;
			this.scheduledAt      = '';
			this.showSchedule     = false;
			this.selectedFeeling  = null;
			this.showFeelingModal = false;
			this.activityDraft    = null;
			this.activityDetail   = '';
			// Pro module reset hooks (clear attachedGif, attachedLocation, mentionOpen, etc.).
			<?php do_action( 'bndc_feed_reset_tail' ); ?>
		},

		// Open / close the create-post modal.
		openComposer() {
			this.composerOpen     = true;
			this.composerExpanded = true;
			this.$nextTick( () => { this.$refs.composerText && this.$refs.composerText.focus(); } );
		},
		closeComposer() {
			this.composerOpen     = false;
			this.showPollComposer = false;
		},

		togglePollComposer() {
			const opening = ! this.showPollComposer;
			this.closePanels();
			this.composerExpanded = true;
			if ( opening ) { this.postBg = ''; if ( this.postBgImage?.url ) URL.revokeObjectURL( this.postBgImage.url ); this.postBgImage = null; this.showPollComposer = true; }
		},

		// Insert an emoji into the post at the caret (or append).
		insertEmoji( emo ) {
			const ta = this.$refs.composerText;
			if ( ta && typeof ta.selectionStart === 'number' ) {
				const s = ta.selectionStart, e = ta.selectionEnd;
				this.newPostContent = this.newPostContent.slice( 0, s ) + emo + this.newPostContent.slice( e );
				this.$nextTick( () => { ta.focus(); const p = s + emo.length; ta.setSelectionRange( p, p ); } );
			} else {
				this.newPostContent += emo;
			}
			this.composerExpanded = true;
		},

		async toggleReaction( activity ) {
			const res  = await fetch( `${this.restUrl}/reactions`, {
				method:  activity.user_reacted ? 'DELETE' : 'POST',
				headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': this.nonce },
				body:    JSON.stringify({ object_type: 'activity', object_id: activity.id, reaction: 'like' }),
			} );
			if ( (await res.json()).success ) {
				activity.user_reacted    = ! activity.user_reacted;
				activity.reaction_count += activity.user_reacted ? 1 : -1;
			}
		},

		async loadComments( activity ) {
			if ( activity._commentsLoaded ) return;
			activity._commentsLoaded = true;
			try {
				const r    = await fetch( `${this.restUrl}/feed/${activity.id}/comments`, { headers: { 'X-WP-Nonce': this.nonce } } );
				const json = await r.json();
				if ( json.success ) activity.comments = this._buildTree( json.data );
			} catch(e) {}
		},

		_buildTree( flat ) {
			const normalize = c => ({ ...c, replies: [], showReplyBox: false, replyText: '', _replying: false });
			const roots   = flat.filter( c => ! c.parent_id ).map( normalize );
			const replies = flat.filter( c =>   c.parent_id ).map( normalize );
			roots.forEach( r => { r.replies = replies.filter( rep => rep.parent_id === r.id ); } );
			return roots;
		},

		/** Stage a file picked from the comment composer's attach button (max 4). */
		addCommentMedia( activity, event ) {
			const file = event.target?.files?.[0];
			event.target.value = '';
			if ( ! file ) return;
			if ( ! Array.isArray( activity.newCommentMedia ) ) activity.newCommentMedia = [];
			if ( activity.newCommentMedia.length >= 4 ) {
				window.bndcToast?.warning( '<?php echo esc_js( __( 'You can attach up to 4 files.', 'bandhan-community' ) ); ?>' );
				return;
			}
			const isImage = file.type.startsWith( 'image/' );
			activity.newCommentMedia.push({
				file,
				isImage,
				url: isImage ? URL.createObjectURL( file ) : '',
				ext: ( file.name.split('.').pop() || '' ).toUpperCase(),
			});
		},

		/** Upload every staged file for a comment/reply, attaching each to the given id. */
		async uploadCommentMedia( files, paramName, contextId ) {
			const uploaded = [];
			for ( const f of files ) {
				const form = new FormData();
				form.append( 'file', f.file );
				form.append( paramName, contextId );
				try {
					const res  = await fetch( `${this.restUrl}/media`, { method: 'POST', headers: { 'X-WP-Nonce': this.nonce }, body: form } );
					const json = await res.json().catch( () => ({}) );
					if ( res.ok && json.success ) {
						uploaded.push( json.data );
					} else {
						window.bndcToast?.error( json.message || '<?php echo esc_js( __( 'A file failed to attach.', 'bandhan-community' ) ); ?>' );
					}
				} catch ( e ) {
					window.bndcToast?.error( '<?php echo esc_js( __( 'A file failed to attach.', 'bandhan-community' ) ); ?>' );
				}
				if ( f.url ) URL.revokeObjectURL( f.url );
			}
			return uploaded;
		},

		async submitComment( activity ) {
			const text  = activity.newComment?.trim();
			const files = activity.newCommentMedia || [];
			if ( ( ! text && ! files.length ) || activity._commenting ) return;
			activity._commenting = true;
			try {
				const r    = await fetch( `${this.restUrl}/feed/${activity.id}/comments`, {
					method:  'POST',
					headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': this.nonce },
					body:    JSON.stringify({ content: text, has_media: files.length > 0 }),
				} );
				const json = await r.json();
				if ( json.success ) {
					const newComment = { ...json.data, replies: [], showReplyBox: false, replyText: '', _replying: false, media: [] };
					if ( files.length ) {
						newComment.media = await this.uploadCommentMedia( files, 'comment_id', json.data.id );
					}
					if ( ! Array.isArray( activity.comments ) ) activity.comments = [];
					activity.comments.push( newComment );
					activity.comment_count++;
					activity.newComment      = '';
					activity.newCommentMedia = [];
				} else {
					window.bndcToast?.error( json.message || '<?php echo esc_js( __( 'Could not post comment.', 'bandhan-community' ) ); ?>' );
				}
			} catch(e) {
				window.bndcToast?.error( '<?php echo esc_js( __( 'Could not post comment.', 'bandhan-community' ) ); ?>' );
			} finally {
				activity._commenting = false;
			}
		},

		async replyToComment( activity, comment ) {
			const text = comment.replyText?.trim();
			if ( ! text || comment._replying ) return;
			comment._replying = true;
			try {
				const r    = await fetch( `${this.restUrl}/feed/${activity.id}/comments`, {
					method:  'POST',
					headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': this.nonce },
					body:    JSON.stringify({ content: text, parent_id: comment.id }),
				} );
				const json = await r.json();
				if ( json.success ) {
					comment.replies.push({ ...json.data, replies: [], showReplyBox: false, replyText: '', _replying: false });
					comment.replyText    = '';
					comment.showReplyBox = false;
					activity.comment_count++;
				} else {
					window.bndcToast?.error( json.message || '<?php echo esc_js( __( 'Could not post reply.', 'bandhan-community' ) ); ?>' );
				}
			} catch(e) {} finally { comment._replying = false; }
		},

		async deleteComment( activity, comment ) {
			if ( ! confirm( '<?php echo esc_js( __( 'Delete this comment?', 'bandhan-community' ) ); ?>' ) ) return;
			try {
				const r = await fetch( `${this.restUrl}/comments/${comment.id}`, { method: 'DELETE', headers: { 'X-WP-Nonce': this.nonce } } );
				if ( (await r.json()).success ) {
					const before = activity.comments.length;
					// Remove if it is a top-level comment.
					activity.comments = activity.comments.filter( c => c.id !== comment.id );
					// Otherwise remove it from its parent comment's replies.
					if ( activity.comments.length === before ) {
						activity.comments.forEach( c => {
							if ( Array.isArray( c.replies ) ) c.replies = c.replies.filter( rep => rep.id !== comment.id );
						} );
					}
					activity.comment_count = Math.max( 0, activity.comment_count - 1 );
				}
			} catch(e) {}
		},

		toggleMenu( activity ) {
			const willOpen = ! activity.showMenu;
			// Close any other open menus first.
			this.activities.forEach( a => { a.showMenu = false; } );
			activity.showMenu = willOpen;
		},

		canManage( activity ) {
			return activity.user_id === this.currentUserId || this.isAdmin;
		},

		startEdit( activity ) {
			activity.showMenu    = false;
			activity.editContent = activity.raw_content ?? '';
			activity.editing     = true;
		},

		cancelEdit( activity ) {
			activity.editing = false;
		},

		async saveEdit( activity ) {
			const text = activity.editContent?.trim();
			if ( ! text || activity._saving ) return;
			activity._saving = true;
			try {
				const r = await fetch( `${this.restUrl}/feed/${activity.id}`, {
					method:  'PUT',
					headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': this.nonce },
					body:    JSON.stringify({ content: text }),
				} );
				const json = await r.json();
				if ( json.success ) {
					// Re-fetch so the rendered content (with any media / poll) is current.
					try {
						const r2 = await fetch( `${this.restUrl}/feed/${activity.id}`, { headers: { 'X-WP-Nonce': this.nonce } } );
						const j2 = await r2.json();
						if ( j2.success ) {
							activity.content     = j2.data.content;
							activity.raw_content = j2.data.raw_content;
							activity.is_edited   = !! j2.data.is_edited;
						}
					} catch (e) { activity.content = text; }
					activity.editing = false;
					window.bndcToast?.success( '<?php echo esc_js( __( 'Post updated.', 'bandhan-community' ) ); ?>' );
				} else {
					window.bndcToast?.error( json.message || '<?php echo esc_js( __( 'Could not update post.', 'bandhan-community' ) ); ?>' );
				}
			} catch (e) {
				window.bndcToast?.error( '<?php echo esc_js( __( 'Could not update post.', 'bandhan-community' ) ); ?>' );
			} finally {
				activity._saving = false;
			}
		},

		async deletePost( activity ) {
			activity.showMenu = false;
			if ( ! confirm( '<?php echo esc_js( __( 'Delete this post? This cannot be undone.', 'bandhan-community' ) ); ?>' ) ) return;
			try {
				const r = await fetch( `${this.restUrl}/feed/${activity.id}`, { method: 'DELETE', headers: { 'X-WP-Nonce': this.nonce } } );
				if ( (await r.json()).success ) {
					// If a reshare is removed, keep the original's count in sync.
					if ( activity.is_share && activity.shared && activity.shared.id ) {
						const origId = activity.shared.id;
						this.activities.forEach( a => {
							if ( a.id === origId ) {
								a.share_count = Math.max( 0, ( a.share_count || 0 ) - 1 );
								a.user_shared = false;
							}
						} );
					}
					this.activities = this.activities.filter( a => a.id !== activity.id );
					window.bndcToast?.success( '<?php echo esc_js( __( 'Post deleted.', 'bandhan-community' ) ); ?>' );
				} else {
					window.bndcToast?.error( '<?php echo esc_js( __( 'Could not delete post.', 'bandhan-community' ) ); ?>' );
				}
			} catch (e) {
				window.bndcToast?.error( '<?php echo esc_js( __( 'Could not delete post.', 'bandhan-community' ) ); ?>' );
			}
		},

		// ── Pin / Unpin (Pro) ──────────────────────────────────────────────────
		// These methods are no-ops in the free plugin — they exist so the
		// x-on:click bindings in the dropdown never throw a "not a function"
		// error when the Pro plugin is inactive. The Pro PinModule overwrites
		// canPin (via data-can-pin='1') so the buttons stay hidden in the free build.

		async pinPost( activity ) {
			if ( ! this.canPin ) return;
			activity.showMenu = false;
			try {
				const r    = await fetch( `${this.restUrl}/feed/${activity.id}/pin`, { method: 'POST', headers: { 'X-WP-Nonce': this.nonce } } );
				const json = await r.json();
				if ( json.success ) {
					// Update the local activity state so the badge and button swap immediately.
					activity.is_pinned = true;
					// Move pinned post to the top of the visible list.
					this.activities = [ activity, ...this.activities.filter( a => a.id !== activity.id ) ];
					window.bndcToast?.success( json.message || '<?php echo esc_js( __( 'Post pinned.', 'bandhan-community' ) ); ?>' );
				} else {
					window.bndcToast?.error( json.message || '<?php echo esc_js( __( 'Could not pin post.', 'bandhan-community' ) ); ?>' );
				}
			} catch (e) {
				window.bndcToast?.error( '<?php echo esc_js( __( 'Could not pin post.', 'bandhan-community' ) ); ?>' );
			}
		},

		async unpinPost( activity ) {
			if ( ! this.canPin ) return;
			activity.showMenu = false;
			try {
				const r    = await fetch( `${this.restUrl}/feed/${activity.id}/pin`, { method: 'DELETE', headers: { 'X-WP-Nonce': this.nonce } } );
				const json = await r.json();
				if ( json.success ) {
					activity.is_pinned = false;
					window.bndcToast?.success( json.message || '<?php echo esc_js( __( 'Post unpinned.', 'bandhan-community' ) ); ?>' );
				} else {
					window.bndcToast?.error( json.message || '<?php echo esc_js( __( 'Could not unpin post.', 'bandhan-community' ) ); ?>' );
				}
			} catch (e) {
				window.bndcToast?.error( '<?php echo esc_js( __( 'Could not unpin post.', 'bandhan-community' ) ); ?>' );
			}
		},

		reportPost( activity ) {
			activity.showMenu = false;
			this.reportTarget = activity;
			this.reportReason = '';
			this.reportOpen   = true;
		},

		// ── Reshare ───────────────────────────────────────────────────────

		// The original post shown in the reshare modal preview. When the user
		// reshares a reshare, preview the underlying original instead.
		get sharePreview() {
			const t = this.shareTarget;
			if ( ! t ) return null;
			if ( t.is_share && t.shared && t.shared.available ) return t.shared;
			return {
				author_name:     t.author_name,
				author_avatar:   t.author_avatar,
				author_username: t.author_username,
				content:         t.content,
				created_at:      t.created_at,
			};
		},

		openShare( activity ) {
			if ( ! this.canReshare ) return;
			activity.showMenu = false;
			this.shareTarget  = activity;
			this.shareComment = '';
			this.sharePrivacy = 'public';
			this.shareOpen    = true;
			this.$nextTick( () => { this.$refs.shareText && this.$refs.shareText.focus(); } );
		},

		closeShare() {
			this.shareOpen    = false;
			this.shareTarget  = null;
			this.shareComment = '';
		},

		async submitShare() {
			if ( ! this.shareTarget || this.sharing ) return;
			this.sharing = true;
			try {
				const r = await fetch( `${this.restUrl}/feed/${this.shareTarget.id}/share`, {
					method:  'POST',
					headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': this.nonce },
					body:    JSON.stringify({ content: this.shareComment, privacy: this.sharePrivacy }),
				} );
				const json = await r.json();
				if ( json.success ) {
					// Keep the original's share count + button state in sync. The
					// server collapses nesting, so the true original is shared.id.
					const sharedId = json.data.shared && json.data.shared.id;
					this.activities.forEach( a => {
						if ( a.id === this.shareTarget.id || a.id === sharedId ) {
							a.share_count = ( a.share_count || 0 ) + 1;
							a.user_shared = true;
						}
					} );
					this.activities.unshift( this.decorate( json.data ) );
					this.closeShare();
					window.scrollTo( { top: 0, behavior: 'smooth' } );
					window.bndcToast && window.bndcToast.success( json.message || '<?php echo esc_js( __( 'Post reshared!', 'bandhan-community' ) ); ?>' );
				} else {
					window.bndcToast && window.bndcToast.error( json.message || '<?php echo esc_js( __( 'Could not reshare this post.', 'bandhan-community' ) ); ?>' );
				}
			} catch (e) {
				window.bndcToast && window.bndcToast.error( '<?php echo esc_js( __( 'Could not reshare this post.', 'bandhan-community' ) ); ?>' );
			} finally {
				this.sharing = false;
			}
		},

		async showReactors( activity ) {
			if ( ! activity || activity.reaction_count < 1 ) return;
			this.reactorsOpen    = true;
			this.reactorsLoading = true;
			this.reactors        = [];
			try {
				const r    = await fetch( `${this.restUrl}/reactions/${activity.id}/users`, { headers: { 'X-WP-Nonce': this.nonce } } );
				const json = await r.json();
				if ( json.success ) {
					this.reactors = json.data;
					// Keep the post badge in sync with the real number of reactors.
					activity.reaction_count = this.reactors.length;
				}
			} catch (e) {} finally { this.reactorsLoading = false; }
		},
		closeReactors() { this.reactorsOpen = false; this.reactors = []; },

		closeReport() {
			this.reportOpen   = false;
			this.reportTarget = null;
			this.reportReason = '';
		},

		async submitReport() {
			const reason = this.reportReason.trim();
			if ( ! reason || ! this.reportTarget || this.reportSubmitting ) return;
			this.reportSubmitting = true;
			try {
				const r = await fetch( `${this.restUrl}/reports`, {
					method:  'POST',
					headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': this.nonce },
					body:    JSON.stringify({ object_type: 'activity', object_id: this.reportTarget.id, reason }),
				} );
				const json = await r.json();
				if ( json.success ) {
					window.bndcToast?.success( json.message || '<?php echo esc_js( __( 'Report submitted.', 'bandhan-community' ) ); ?>' );
					this.closeReport();
				} else {
					window.bndcToast?.error( json.message || '<?php echo esc_js( __( 'Could not submit report.', 'bandhan-community' ) ); ?>' );
				}
			} catch (e) {
				window.bndcToast?.error( '<?php echo esc_js( __( 'Could not submit report.', 'bandhan-community' ) ); ?>' );
			} finally {
				this.reportSubmitting = false;
			}
		},

		timeAgo( dateStr ) {
			const diff = Math.floor( ( Date.now() - new Date(dateStr) ) / 1000 );
			if ( diff < 60 ) return '<?php esc_html_e( 'Just now', 'bandhan-community' ); ?>';
			if ( diff < 3600 ) return Math.floor(diff/60) + '<?php esc_html_e( 'm ago', 'bandhan-community' ); ?>';
			if ( diff < 86400 ) return Math.floor(diff/3600) + '<?php esc_html_e( 'h ago', 'bandhan-community' ); ?>';
			return Math.floor(diff/86400) + '<?php esc_html_e( 'd ago', 'bandhan-community' ); ?>';
		},
	};
}
<?php bndc_inline_end( 'script' ); ?>