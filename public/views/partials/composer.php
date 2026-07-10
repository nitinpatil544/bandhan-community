<?php
/**
 * Reusable "Create post" composer (modal + toolbar + media/poll/feeling/emoji).
 *
 * Self-contained Alpine component (`bcComposerKit`). It is opened by a window
 * `bc-open-composer` event (so any trigger on the page can open it) and, after
 * a successful post, emits a window `bc-post-created` event carrying the new
 * activity — the host page listens and prepends it to its feed. This keeps the
 * composer fully decoupled from the page's own Alpine component.
 *
 * Expected vars (set by the including template):
 *   $bc_ctx      string  Context slug for the toolbar hook + element scope (e.g. 'group', 'profile').
 *   $bc_group_id int     Group id to post into (0 = not a group post).
 *   $bc_uid      int     Current user id.
 *
 * @package BuddyCommunity
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }
if ( ! is_user_logged_in() ) { return; }

$bc_ctx      = isset( $bc_ctx ) ? sanitize_key( (string) $bc_ctx ) : 'feed';
$bc_group_id = isset( $bc_group_id ) ? (int) $bc_group_id : 0;
$bc_uid      = isset( $bc_uid ) ? (int) $bc_uid : get_current_user_id();
$bc_show_privacy = ( 0 === $bc_group_id ); // Group posts inherit the group audience.
?>
<div
	class="bc-composer-kit"
	data-rest-url="<?php echo esc_url( rest_url( BC_REST_NS ) ); ?>"
	data-nonce="<?php echo esc_attr( wp_create_nonce( 'wp_rest' ) ); ?>"
	data-group-id="<?php echo esc_attr( $bc_group_id ); ?>"
	data-can-feeling="<?php echo apply_filters( 'bc_can_feeling', false ) ? '1' : '0'; ?>"
	data-backgrounds="<?php echo esc_attr( wp_json_encode( bc_post_backgrounds() ) ); ?>"
	data-feelings="<?php echo esc_attr( wp_json_encode( (object) apply_filters( 'bc_composer_feelings', [] ) ) ); ?>"
	data-activities="<?php echo esc_attr( wp_json_encode( (object) apply_filters( 'bc_composer_activities', [] ) ) ); ?>"
	data-allowed-doc-exts="<?php echo bc_media_files_enabled() ? esc_attr( 'pdf,doc,docx,xls,xlsx,ppt,pptx,txt,csv' ) : ''; ?>"
	data-max-media="<?php echo (int) apply_filters( 'bc_max_media_per_post', 10 ); ?>"
	<?php
	// Pro GIF picker: data attributes added by GifModule::add_composer_data().
	$bc_composer_extra = (array) apply_filters( 'bc_composer_data', [] );
	foreach ( $bc_composer_extra as $key => $value ) {
		echo ' data-' . esc_attr( sanitize_key( $key ) ) . '="' . esc_attr( $value ) . '"';
	}
	?>
	x-data="bcComposerKit()"
	x-on:bc-open-composer.window="openComposer()">

	<!-- Create-post modal -->
	<template x-if="composerOpen">
		<div class="bc-overlay" x-on:click.self="closeComposer()" x-on:keydown.escape.window="closeComposer()"
			role="dialog" aria-modal="true" aria-labelledby="bc-<?php echo esc_attr( $bc_ctx ); ?>-composer-title">
			<div class="bc-modal bc-composer-modal">
				<div class="bc-modal__header">
					<h3 class="bc-modal__title" id="bc-<?php echo esc_attr( $bc_ctx ); ?>-composer-title"><?php esc_html_e( 'Create post', 'buddycommunity' ); ?></h3>
					<button class="bc-modal__close" x-on:click="closeComposer()" aria-label="<?php esc_attr_e( 'Close', 'buddycommunity' ); ?>"><?php bc_icon( 'x', '', 18 ); ?></button>
				</div>

				<div class="bc-modal__body">
					<?php do_action( 'bc_composer_before_content', $bc_ctx ); ?>

					<div class="bc-composer__author">
						<?php bc_avatar( $bc_uid, 44, 'bc-composer__avatar' ); ?>
						<div class="bc-composer__author-meta">
							<span class="bc-composer__author-name">
								<?php echo esc_html( wp_get_current_user()->display_name ); ?><template x-if="selectedFeeling"><span class="bc-feeling-inline"><span x-text="feelingText(selectedFeeling)"></span> <span class="bc-feeling-inline__emoji" x-text="selectedFeeling.emoji"></span> <button type="button" class="bc-feeling-inline__clear" x-on:click="clearFeeling()" aria-label="<?php esc_attr_e( 'Remove feeling', 'buddycommunity' ); ?>">&times;</button></span></template>
							</span>
							<?php if ( $bc_show_privacy ) : ?>
							<select x-model="newPostPrivacy" class="bc-select bc-select--sm" aria-label="<?php esc_attr_e( 'Post privacy', 'buddycommunity' ); ?>">
								<option value="public"><?php esc_html_e( 'Public', 'buddycommunity' ); ?></option>
								<option value="friends"><?php esc_html_e( 'Friends only', 'buddycommunity' ); ?></option>
								<option value="private"><?php esc_html_e( 'Only me', 'buddycommunity' ); ?></option>
							</select>
							<?php else : ?>
							<span class="bc-composer__author-sub"><?php esc_html_e( 'Posting to this group', 'buddycommunity' ); ?></span>
							<?php endif; ?>
						</div>
					</div>

					<?php if ( bc_rich_text_enabled() ) : ?>
					<!-- Rich-text formatting toolbar -->
					<div class="bc-rt-toolbar" role="toolbar" aria-label="<?php esc_attr_e( 'Text formatting', 'buddycommunity' ); ?>">
						<button type="button" class="bc-rt-btn" title="<?php esc_attr_e( 'Bold (Ctrl+B)', 'buddycommunity' ); ?>" x-on:click="rtWrap('**')"><strong>B</strong></button>
						<button type="button" class="bc-rt-btn" title="<?php esc_attr_e( 'Italic (Ctrl+I)', 'buddycommunity' ); ?>" x-on:click="rtWrap('*')"><em>I</em></button>
						<button type="button" class="bc-rt-btn bc-rt-btn--code" title="<?php esc_attr_e( 'Code', 'buddycommunity' ); ?>" x-on:click="rtWrap('`')">&lt;/&gt;</button>
						<button type="button" class="bc-rt-btn" title="<?php esc_attr_e( 'Strikethrough', 'buddycommunity' ); ?>" x-on:click="rtWrap('~~')"><s>S</s></button>
						<button type="button" class="bc-rt-btn" title="<?php esc_attr_e( 'Bulleted list', 'buddycommunity' ); ?>" x-on:click="rtList(false)">&bull;&#8211;</button>
						<button type="button" class="bc-rt-btn" title="<?php esc_attr_e( 'Numbered list', 'buddycommunity' ); ?>" x-on:click="rtList(true)">1.</button>
					</div>
					<?php endif; ?>

					<textarea
						class="bc-composer__input bc-composer__input--modal"
						:class="{ 'bc-composer__input--bg': postBg || postBgImage }"
						:style="postBgImage ? { backgroundImage: 'url(' + postBgImage.url + ')', backgroundSize: 'cover', backgroundPosition: 'center', color: '#fff' } : ( postBg ? { background: backgrounds[postBg] } : '' )"
						x-ref="composerText"
						x-model="newPostContent"
						placeholder="<?php esc_attr_e( "What's on your mind?", 'buddycommunity' ); ?>"
						rows="5"
						maxlength="<?php echo esc_attr( get_option( 'bc_max_post_length', 5000 ) ); ?>"
						<?php if ( bc_rich_text_enabled() ) : ?>x-on:keydown="rtKeydown($event)"<?php endif; ?>></textarea>

					<!-- @Mention autocomplete dropdown (Pro: Tag Friends). -->
					<div class="bc-mention-dropdown" x-show="mentionOpen" x-cloak
						x-on:click.outside="closeMention()"
						role="listbox" aria-label="<?php esc_attr_e( 'Mention a member', 'buddycommunity' ); ?>">
						<template x-for="(user, idx) in mentionResults" :key="user.id">
							<button type="button" class="bc-mention-item"
								:class="{ 'is-active': idx === mentionIndex }"
								role="option"
								:aria-selected="idx === mentionIndex ? 'true' : 'false'"
								x-on:click="insertMention(user)"
								x-on:mouseover="mentionIndex = idx">
								<img :src="user.avatar" :alt="user.name" class="bc-mention-item__avatar" width="28" height="28" loading="lazy">
								<span class="bc-mention-item__name" x-text="user.name"></span>
								<span class="bc-mention-item__username" x-text="'@' + user.username"></span>
							</button>
						</template>
					</div>

					<!-- Background swatches (text-only short posts). -->
					<div class="bc-bg-swatches" x-show="attachedMedia.length === 0 && ! showPollComposer" x-cloak>
						<button type="button" class="bc-bg-swatch bc-bg-swatch--none" :class="{ 'is-active': ! postBg && ! postBgImage }"
							x-on:click="postBg = ''; if (postBgImage) { URL.revokeObjectURL(postBgImage.url); postBgImage = null; }" aria-label="<?php esc_attr_e( 'No background', 'buddycommunity' ); ?>">Aa</button>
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
							aria-label="<?php esc_attr_e( 'Image background', 'buddycommunity' ); ?>">
							<svg x-show="! postBgImage" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><polyline points="21 15 16 10 5 21"/></svg>
						</button>
					</div>

					<!-- Hidden file input (opened by the Media toolbar button). -->
					<input id="bc-media-input-composer" type="file" x-ref="mediaInput" class="bc-sr-only" multiple
						accept="<?php echo esc_attr( bc_media_accept_attr() ); ?>"
						x-on:change="handleMediaSelect($event)">

					<!-- Facebook-style photo/video grid preview -->
					<div class="bc-photo-grid"
						x-show="imageMedia.length > 0" x-cloak
						:class="'bc-photo-grid--' + Math.min(imageMedia.length, 5)">
						<template x-for="(media, photoIdx) in imageMedia.slice(0, 5)" :key="media.url">
							<div class="bc-photo-grid__item"
								:class="{ 'bc-photo-grid__item--more': photoIdx === 4 && imageMedia.length > 5 }"
								:data-more="photoIdx === 4 && imageMedia.length > 5 ? '+' + (imageMedia.length - 4) : null">
								<template x-if="! media.isVideo">
									<img :src="media.url" :alt="media.altText || media.name" loading="lazy">
								</template>
								<template x-if="media.isVideo">
									<video :src="media.url" muted playsinline></video>
								</template>
								<template x-if="media.isVideo">
									<div class="bc-photo-grid__play" aria-hidden="true"></div>
								</template>
								<div class="bc-photo-grid__overlay">
									<button type="button" class="bc-photo-grid__edit-btn"
										x-on:click.stop="openMediaEdit(attachedMedia.indexOf(media))"
										:aria-label="'<?php echo esc_js( __( 'Edit', 'buddycommunity' ) ); ?> ' + media.name">
										<svg width="11" height="11" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M11 5l4 4L5 19H1v-4L11 5z"/><path d="M15 1l4 4"/></svg>
										<?php esc_html_e( 'Edit', 'buddycommunity' ); ?>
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

					<!-- Add more button -->
					<label x-show="imageMedia.length > 0 && attachedMedia.length < maxMediaFiles" x-cloak
						class="bc-photo-grid-more-btn" for="bc-media-input-composer" style="display:inline-flex">
						<svg width="13" height="13" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" aria-hidden="true"><line x1="10" y1="3" x2="10" y2="17"/><line x1="3" y1="10" x2="17" y2="10"/></svg>
						<?php esc_html_e( 'Add photos/videos', 'buddycommunity' ); ?>
					</label>

					<!-- Doc-file attachment pills -->
					<div class="bc-docs-list" x-show="docMedia.length > 0" x-cloak>
						<template x-for="(media) in docMedia" :key="media.url">
							<div class="bc-composer__media-thumb bc-composer__media-thumb--file">
								<span class="bc-composer__media-file">
									<span class="bc-composer__media-file-ext" x-text="media.ext"></span>
									<span class="bc-composer__media-file-name" x-text="media.name"></span>
								</span>
								<button type="button" class="bc-composer__media-remove"
									x-on:click="removeMedia(attachedMedia.indexOf(media))"
									:aria-label="removeLabel + ' ' + media.name"><?php bc_icon( 'x', '', 14 ); ?></button>
							</div>
						</template>
					</div>

					<!-- Photo edit modal -->
					<div class="bc-photo-edit-modal" x-show="mediaEditIndex !== null" x-cloak
						x-on:click.self="closeMediaEdit()" role="dialog" aria-modal="true">
						<div class="bc-photo-edit-modal__inner" x-on:keydown.escape.window="closeMediaEdit()">
							<div class="bc-photo-edit-modal__header">
								<span><?php esc_html_e( 'Edit photo', 'buddycommunity' ); ?></span>
								<button type="button" class="bc-photo-edit-modal__close" x-on:click="closeMediaEdit()" aria-label="<?php esc_attr_e( 'Close', 'buddycommunity' ); ?>">
									<svg width="14" height="14" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" aria-hidden="true"><line x1="4" y1="4" x2="16" y2="16"/><line x1="16" y1="4" x2="4" y2="16"/></svg>
								</button>
							</div>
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
							<div class="bc-photo-edit-modal__actions">
								<button type="button" class="bc-photo-edit-action bc-photo-edit-action--danger"
									x-on:click="removeMedia(mediaEditIndex); closeMediaEdit()">
									<svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><polyline points="5 7 5 17 15 17 15 7"/><line x1="3" y1="7" x2="17" y2="7"/><line x1="8" y1="7" x2="8" y2="4"/><line x1="12" y1="7" x2="12" y2="4"/><line x1="8" y1="4" x2="12" y2="4"/></svg>
									<?php esc_html_e( 'Remove', 'buddycommunity' ); ?>
								</button>
							</div>
							<div class="bc-photo-edit-modal__body">
								<label class="bc-photo-edit-modal__label" :for="'bc-alt-c-' + mediaEditIndex">
									<?php esc_html_e( 'Alternative text', 'buddycommunity' ); ?>
								</label>
								<textarea
									:id="'bc-alt-c-' + mediaEditIndex"
									class="bc-input"
									rows="3"
									maxlength="500"
									x-model="mediaEditAlt"
									placeholder="<?php esc_attr_e( 'Describe this photo for people who cannot see it…', 'buddycommunity' ); ?>"></textarea>
								<p class="bc-photo-edit-modal__hint"><?php esc_html_e( 'Alt text helps screen readers and improves accessibility.', 'buddycommunity' ); ?></p>
							</div>
							<div class="bc-photo-edit-modal__footer">
								<button type="button" class="bc-btn bc-btn--ghost" x-on:click="closeMediaEdit()"><?php esc_html_e( 'Cancel', 'buddycommunity' ); ?></button>
								<button type="button" class="bc-btn bc-btn--primary" x-on:click="saveMediaAlt()"><?php esc_html_e( 'Done', 'buddycommunity' ); ?></button>
							</div>
						</div>
					</div>

					<!-- Location search panel (Pro: opens when Location toolbar button is clicked). -->
					<div class="bc-location-panel" x-show="locationOpen" x-cloak x-transition x-on:click.outside="locationOpen = false">
						<div class="bc-location-panel__search">
							<?php bc_icon( 'map-pin', 'bc-location-panel__pin', 16 ); ?>
							<input id="bc-location-search" type="search" class="bc-input bc-location-panel__input"
								x-model="locationQuery"
								x-on:input="handleLocationSearch()"
								placeholder="<?php esc_attr_e( 'Search for a place…', 'buddycommunity' ); ?>"
								autocomplete="off">
						</div>
						<div class="bc-location-panel__results" x-show="locationResults.length > 0 || locationLoading || locationError">
							<div class="bc-location-panel__loading" x-show="locationLoading" x-cloak>
								<span class="bc-spinner"></span>
							</div>
							<div class="bc-notice bc-notice--error bc-notice--sm" x-show="locationError && ! locationLoading" x-text="locationError" role="alert" aria-live="polite" x-cloak></div>
							<template x-for="place in locationResults" :key="place.osm_id">
								<button type="button" class="bc-location-panel__item" x-on:click="pickLocation(place)">
									<?php bc_icon( 'map-pin', 'bc-location-panel__item-pin', 14 ); ?>
									<span class="bc-location-panel__item-name" x-text="place.short || place.name"></span>
									<span class="bc-location-panel__item-full" x-text="place.name"></span>
								</button>
							</template>
						</div>
					</div>

					<!-- Selected location tag (shown below toolbar once a place is picked). -->
					<div class="bc-location-tag" x-show="attachedLocation" x-cloak>
						<?php bc_icon( 'map-pin', 'bc-location-tag__pin', 14 ); ?>
						<span class="bc-location-tag__name" x-text="attachedLocation && (attachedLocation.short || attachedLocation.name)"></span>
						<button type="button" class="bc-location-tag__remove" x-on:click="removeLocation()"
							aria-label="<?php esc_attr_e( 'Remove location', 'buddycommunity' ); ?>"><?php bc_icon( 'x', '', 13 ); ?></button>
					</div>

					<!-- GIF preview (Pro: shown when a GIF is attached). -->
					<div class="bc-composer__gif-preview" x-show="attachedGif" x-cloak x-transition>
						<div class="bc-composer__gif-wrap">
							<img :src="attachedGif && attachedGif.preview" :alt="attachedGif && attachedGif.title" class="bc-composer__gif-img" loading="lazy">
							<button type="button" class="bc-composer__gif-remove" x-on:click="removeGif()"
								aria-label="<?php esc_attr_e( 'Remove GIF', 'buddycommunity' ); ?>"><?php bc_icon( 'x', '', 14 ); ?></button>
						</div>
					</div>

					<!-- GIF picker panel (Pro: opens when toolbar GIF button is clicked). -->
					<div class="bc-gif-picker" x-show="gifOpen" x-cloak x-transition x-on:click.outside="gifOpen = false">
						<div class="bc-gif-picker__search">
							<input type="search" class="bc-input bc-gif-picker__input"
								x-model="gifQuery"
								x-on:input="handleGifSearch()"
								placeholder="<?php esc_attr_e( 'Search GIFs…', 'buddycommunity' ); ?>"
								autocomplete="off">
						</div>
						<div class="bc-gif-picker__label" x-show="! gifQuery" x-text="'<?php echo esc_js( __( 'Trending', 'buddycommunity' ) ); ?>'"></div>
						<div class="bc-gif-picker__label" x-show="gifQuery" x-text="'<?php echo esc_js( __( 'Results', 'buddycommunity' ) ); ?>'"></div>
						<!-- Loading spinner -->
						<div class="bc-gif-picker__loading" x-show="gifLoading" x-cloak>
							<span class="bc-spinner" aria-label="<?php esc_attr_e( 'Loading…', 'buddycommunity' ); ?>"></span>
						</div>
						<!-- Error message -->
						<div class="bc-notice bc-notice--error bc-notice--sm" x-show="gifError && ! gifLoading" x-text="gifError" role="alert" aria-live="polite" x-cloak></div>
						<!-- GIF grid -->
						<div class="bc-gif-picker__grid" x-show="! gifLoading && ! gifError">
							<template x-for="gif in gifResults" :key="gif.id">
								<button type="button" class="bc-gif-picker__item"
									x-on:click="pickGif(gif)"
									:title="gif.title"
									:aria-label="gif.title">
									<img :src="gif.preview" :alt="gif.title" loading="lazy" class="bc-gif-picker__img">
								</button>
							</template>
							<p class="bc-gif-picker__empty" x-show="gifResults.length === 0 && ! gifLoading">
								<?php esc_html_e( 'No GIFs found.', 'buddycommunity' ); ?>
							</p>
						</div>
						<p class="bc-gif-picker__attribution">
							<?php esc_html_e( 'Powered by Tenor', 'buddycommunity' ); ?>
						</p>
					</div>

					<!-- Poll composer -->
					<div class="bc-poll-composer bc-card bc-card--inset" x-show="showPollComposer" x-transition style="margin-top:var(--bc-space-3)" x-cloak>
						<p style="font-weight:600;font-size:var(--bc-text-sm);margin:0 0 var(--bc-space-3)"><?php esc_html_e( 'Create a poll', 'buddycommunity' ); ?></p>
						<input type="text" class="bc-input" style="margin-bottom:var(--bc-space-2)"
							x-model="pollQuestion" maxlength="200"
							placeholder="<?php esc_attr_e( 'Ask a question…', 'buddycommunity' ); ?>">
						<template x-for="(opt, i) in pollOptions" :key="i">
							<div style="display:flex;gap:var(--bc-space-2);margin-bottom:var(--bc-space-2)">
								<input type="text" class="bc-input" :placeholder="'<?php echo esc_js( __( 'Option', 'buddycommunity' ) ); ?> ' + (i+1)" x-model="pollOptions[i]" maxlength="100">
								<button type="button" class="bc-btn bc-btn--ghost bc-btn--icon" x-on:click="pollOptions.splice(i,1)" x-show="pollOptions.length > 2" :aria-label="'<?php echo esc_js( __( 'Remove option', 'buddycommunity' ) ); ?>'"><?php bc_icon( 'x', '', 14 ); ?></button>
							</div>
						</template>
						<button type="button" class="bc-btn bc-btn--secondary bc-btn--sm" x-show="pollOptions.length < 10" x-on:click="pollOptions.push('')" style="margin-bottom:var(--bc-space-3)">
							+ <?php esc_html_e( 'Add option', 'buddycommunity' ); ?>
						</button>
						<div style="display:flex;align-items:center;gap:var(--bc-space-3)">
							<label class="bc-label" style="display:flex;align-items:center;gap:var(--bc-space-2);font-size:var(--bc-text-sm)">
								<input type="checkbox" x-model="pollMultiple"> <?php esc_html_e( 'Allow multiple choices', 'buddycommunity' ); ?>
							</label>
							<button type="button" class="bc-btn bc-btn--ghost bc-btn--sm" style="margin-left:auto" x-on:click="showPollComposer=false;pollQuestion='';pollOptions=['',''];pollMultiple=false">
								<?php esc_html_e( 'Cancel', 'buddycommunity' ); ?>
							</button>
						</div>
					</div>

					<!-- Attach toolbar (Photo / Poll / Feeling / GIF, added by modules) -->
					<div class="bc-composer__toolbar bc-composer__toolbar--modal"
						x-on:click.capture="
							$event.target.closest('#bc-poll-btn')     && (togglePollComposer(), $event.stopPropagation());
							$event.target.closest('#bc-feeling-btn')  && (openFeelingModal(),   $event.stopPropagation());
							$event.target.closest('#bc-gif-btn')      && (toggleGif(),          $event.stopPropagation());
							$event.target.closest('#bc-location-btn') && (toggleLocation(),     $event.stopPropagation());
							$event.target.closest('#bc-emoji-btn')    && (toggleEmoji(),        $event.stopPropagation())
						">
						<?php do_action( 'bc_composer_toolbar_buttons', $bc_ctx ); ?>

						<!-- Emoji picker -->
						<div class="bc-emoji-wrap" x-on:click.outside="showEmoji = false">
							<button type="button" id="bc-emoji-btn" class="bc-composer__tool-btn" x-on:click="toggleEmoji()"
								:class="{ 'is-active': showEmoji }"
								:aria-expanded="showEmoji ? 'true' : 'false'" aria-label="<?php esc_attr_e( 'Add emoji', 'buddycommunity' ); ?>">
								<span class="bc-emoji-btn__face" aria-hidden="true">&#128578;</span>
								<span class="bc-composer__tool-label"><?php esc_html_e( 'Emoji', 'buddycommunity' ); ?></span>
							</button>
							<div class="bc-emoji-pop" x-ref="emojiPop" x-show="showEmoji" x-cloak x-transition.opacity aria-label="<?php esc_attr_e( 'Emoji', 'buddycommunity' ); ?>">
								<emoji-picker class="bc-emoji-picker light" x-on:emoji-click="insertEmoji($event.detail.unicode)"></emoji-picker>
							</div>
						</div>
					</div>

					<?php do_action( 'bc_composer_after_content', $bc_ctx ); ?>
				</div>

				<div class="bc-modal__footer bc-composer-modal__footer">
					<!-- Character ring -->
					<div class="bc-char-ring-wrap" x-show="newPostContent.length > 0" x-cloak>
						<svg class="bc-char-ring" viewBox="0 0 36 36" aria-hidden="true">
							<circle class="bc-char-ring__track" cx="18" cy="18" r="15.9"/>
							<circle class="bc-char-ring__fill"  cx="18" cy="18" r="15.9"
								:style="`stroke-dashoffset: ${100 - Math.min(newPostContent.length / 5000 * 100, 100)}`"
								:class="{ 'bc-char-ring__fill--warn': newPostContent.length > 4500 }"/>
						</svg>
						<span class="bc-char-ring__count"
							x-show="newPostContent.length > 4000"
							x-text="5000 - newPostContent.length"
							:class="{ 'bc-char-ring__count--warn': newPostContent.length > 4500 }"
							x-cloak></span>
					</div>
					<button class="bc-btn bc-btn--primary bc-composer-modal__post-btn"
						:disabled="( ! newPostContent.trim() && attachedMedia.length === 0 && ! attachedGif ) || posting"
						x-on:click="submitPost()"
						:class="{ 'bc-btn--loading': posting }">
						<?php esc_html_e( 'Post', 'buddycommunity' ); ?>
					</button>
				</div>
			</div>
		</div>
	</template>

	<!-- Feeling / activity picker modal -->
	<template x-if="canFeeling && showFeelingModal">
		<div class="bc-modal-overlay" x-on:click.self="closeFeelingModal()" x-transition.opacity
			role="dialog" aria-modal="true" aria-labelledby="bc-<?php echo esc_attr( $bc_ctx ); ?>-feeling-title">
			<div class="bc-modal bc-feeling-modal">
				<div class="bc-modal__header bc-feeling-modal__header">
					<button type="button" class="bc-modal__close" x-on:click="feelingBack()" aria-label="<?php esc_attr_e( 'Back', 'buddycommunity' ); ?>">
						<span x-show="activityDraft">&larr;</span><span x-show="! activityDraft">&times;</span>
					</button>
					<h3 class="bc-modal__title" id="bc-<?php echo esc_attr( $bc_ctx ); ?>-feeling-title"
						x-text="activityDraft ? activityDraft.prompt : (feelingTab === 'activities' ? '<?php echo esc_js( __( 'What are you doing?', 'buddycommunity' ) ); ?>' : '<?php echo esc_js( __( 'How are you feeling?', 'buddycommunity' ) ); ?>')"></h3>
					<span class="bc-feeling-modal__spacer"></span>
				</div>
				<div class="bc-modal__body bc-feeling-modal__body">
					<template x-if="activityDraft">
						<div class="bc-feeling-detail">
							<div class="bc-feeling-detail__head">
								<span class="bc-feeling-detail__emoji" x-text="activityDraft.emoji"></span>
								<span class="bc-feeling-detail__label" x-text="activityDraft.label"></span>
							</div>
							<input type="text" class="bc-input" x-model="activityDetail" :placeholder="activityDraft.prompt"
								x-on:keydown.enter.prevent="confirmActivity()" x-ref="activityInput">
							<button type="button" class="bc-btn bc-btn--primary" x-on:click="confirmActivity()"><?php esc_html_e( 'Done', 'buddycommunity' ); ?></button>
						</div>
					</template>

					<template x-if="! activityDraft">
						<div>
							<div class="bc-feeling-tabs" role="tablist">
								<button type="button" class="bc-feeling-tab" :class="{ 'is-active': feelingTab === 'feelings' }"
									x-on:click="feelingTab = 'feelings'" role="tab"><?php esc_html_e( 'Feelings', 'buddycommunity' ); ?></button>
								<button type="button" class="bc-feeling-tab" :class="{ 'is-active': feelingTab === 'activities' }"
									x-on:click="feelingTab = 'activities'" role="tab"><?php esc_html_e( 'Activities', 'buddycommunity' ); ?></button>
							</div>

							<div class="bc-feeling-search">
								<?php echo bc_icon_html( 'search', 'bc-feeling-search__icon', 16 ); ?>
								<input type="search" class="bc-feeling-search__input" x-model="feelingSearch"
									placeholder="<?php esc_attr_e( 'Search', 'buddycommunity' ); ?>">
							</div>

							<div class="bc-feeling-grid" x-show="feelingTab === 'feelings'">
								<template x-for="f in filteredFeelings" :key="f.key">
									<button type="button" class="bc-feeling-item" x-on:click="pickFeeling(f)">
										<span class="bc-feeling-item__emoji" x-text="f.emoji"></span>
										<span class="bc-feeling-item__label" x-text="f.label"></span>
									</button>
								</template>
								<p class="bc-feeling-empty" x-show="filteredFeelings.length === 0"><?php esc_html_e( 'No matches.', 'buddycommunity' ); ?></p>
							</div>

							<div class="bc-feeling-list" x-show="feelingTab === 'activities'">
								<template x-for="a in filteredActivities" :key="a.key">
									<button type="button" class="bc-feeling-row" x-on:click="startActivity(a)">
										<span class="bc-feeling-row__emoji" x-text="a.emoji"></span>
										<span class="bc-feeling-row__label" x-text="a.label"></span>
										<span class="bc-feeling-row__chev"><?php bc_icon( 'chevron-right', '', 14 ); ?></span>
									</button>
								</template>
								<p class="bc-feeling-empty" x-show="filteredActivities.length === 0"><?php esc_html_e( 'No matches.', 'buddycommunity' ); ?></p>
							</div>
						</div>
					</template>
				</div>
			</div>
		</div>
	</template>
</div>

<?php
// Define the shared Alpine factory exactly once per page, even if the partial
// is included more than once.
if ( ! defined( 'BC_COMPOSER_KIT_PRINTED' ) ) :
	define( 'BC_COMPOSER_KIT_PRINTED', true );
?>
<?php // Emoji-picker web component — same import as in feed.php, loaded once per page. ?>
<script type="module">
	import 'https://cdn.jsdelivr.net/npm/emoji-picker-element@^1/index.js';
</script>

<script>
window.bcComposerKit = function () {
	return {
		// ── Config (from data attributes) ──
		restUrl: '', nonce: '', groupId: 0,
		composerOpen: false, posting: false,
		newPostContent: '', newPostPrivacy: 'public',
		backgrounds: {}, postBg: '', postBgImage: null,

		// Media
		attachedMedia:  [],
		mediaEditIndex: null,
		mediaEditAlt:   '',
		maxMediaFiles: 10,
		maxImageBytes: 8 * 1024 * 1024, maxGifBytes: 5 * 1024 * 1024,
		maxVideoBytes: 100 * 1024 * 1024, maxDocBytes: 10 * 1024 * 1024,
		allowedMediaTypes: ['image/jpeg','image/png','image/webp','image/gif','video/mp4','video/webm','video/ogg'],
		allowedDocExts: [],
		removeLabel: '<?php echo esc_js( __( 'Remove media', 'buddycommunity' ) ); ?>',

		// Poll
		showPollComposer: false, pollQuestion: '', pollOptions: ['', ''], pollMultiple: false,

		// Emoji
		showEmoji: false,

		// Feeling
		canFeeling: false, feelingsList: [], activitiesList: [],
		showFeelingModal: false, feelingTab: 'feelings', feelingSearch: '',
		selectedFeeling: null, activityDraft: null, activityDetail: '',

		// Pro module state (GIF, Location, Tags, etc.) — injected via PHP.
		...<?php echo wp_json_encode( (object) apply_filters( 'bc_composer_component_state', [] ) ); ?>,

		init() {
			const d = this.$el.dataset;
			this.restUrl = d.restUrl || '';
			this.nonce   = d.nonce || '';
			this.groupId = parseInt( d.groupId || '0', 10 ) || 0;
			this.maxMediaFiles = parseInt( d.maxMedia || '10', 10 ) || 10;
			this.allowedDocExts = ( d.allowedDocExts || '' ).split( ',' ).map( s => s.trim() ).filter( Boolean );
			this.canFeeling = d.canFeeling === '1';
			try { this.backgrounds = JSON.parse( d.backgrounds || '{}' ); } catch ( e ) { this.backgrounds = {}; }
			if ( this.canFeeling ) {
				try { this.feelingsList   = this._mapEntries( JSON.parse( d.feelings   || '{}' ) ); } catch ( e ) { this.feelingsList = []; }
				try { this.activitiesList = this._mapEntries( JSON.parse( d.activities || '{}' ) ); } catch ( e ) { this.activitiesList = []; }
			}
			<?php do_action( 'bc_composer_init_tail' ); ?>
		},

		openComposer() {
			this.composerOpen = true;
			this.$nextTick( () => { this.$refs.composerText && this.$refs.composerText.focus(); } );
		},
		closeComposer() { this.composerOpen = false; this.showPollComposer = false; },

		// ── Rich-text formatting toolbar ──
		// A ` marker on a multi-line selection upgrades to a ``` code fence.
		rtWrap( marker ) {
			const ta = this.$refs && this.$refs.composerText;
			if ( ! ta ) return;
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
			this.newPostContent = val.slice( 0, s ) + pre + sel + post + val.slice( e );
			this.$nextTick( () => {
				ta.focus();
				ta.setSelectionRange( s + pre.length, e + pre.length );
			} );
		},
		rtKeydown( e ) {
			if ( ! ( e.ctrlKey || e.metaKey ) ) return;
			const key = e.key.toLowerCase();
			if ( key === 'b' ) { e.preventDefault(); this.rtWrap( '**' ); }
			else if ( key === 'i' ) { e.preventDefault(); this.rtWrap( '*' ); }
		},
		// Prefix each selected line with a list marker ("- " or "1. ").
		rtList( ordered ) {
			const ta = this.$refs && this.$refs.composerText;
			if ( ! ta ) return;
			const s   = ta.selectionStart ?? 0;
			const e   = ta.selectionEnd ?? s;
			const val = ta.value;
			const ls  = val.lastIndexOf( '\n', s - 1 ) + 1;
			let le    = val.indexOf( '\n', e );
			if ( le === -1 ) le = val.length;
			let n = 0;
			const block = val.slice( ls, le ).split( '\n' )
				.map( ( l ) => l.trim() === '' ? l : ( ordered ? ( ++n ) + '. ' : '- ' ) + l )
				.join( '\n' );
			this.newPostContent = val.slice( 0, ls ) + block + val.slice( le );
			this.$nextTick( () => { ta.focus(); ta.setSelectionRange( ls, ls + block.length ); } );
		},

		// ── Media ──
		openMediaPicker() { if ( this.$refs.mediaInput ) this.$refs.mediaInput.click(); },
		handleMediaSelect( event ) {
			const files = Array.from( event.target.files || [] );
			for ( const file of files ) {
				if ( this.attachedMedia.length >= this.maxMediaFiles ) {
					window.bcToast && window.bcToast.warning( '<?php echo esc_js( __( 'You can attach up to', 'buddycommunity' ) ); ?> ' + this.maxMediaFiles + ' <?php echo esc_js( __( 'files.', 'buddycommunity' ) ); ?>' );
					break;
				}
				const ext         = ( file.name.split( '.' ).pop() || '' ).toLowerCase();
				const isMediaType = this.allowedMediaTypes.includes( file.type );
				const isDoc       = ! isMediaType && this.allowedDocExts.includes( ext );
				if ( ! isMediaType && ! isDoc ) {
					window.bcToast && window.bcToast.error( '<?php echo esc_js( __( 'Unsupported file type:', 'buddycommunity' ) ); ?> ' + file.name );
					continue;
				}
				const isVideo  = isMediaType && file.type.indexOf( 'video/' ) === 0;
				const isGif    = file.type === 'image/gif';
				const maxBytes = isDoc ? this.maxDocBytes : ( isVideo ? this.maxVideoBytes : ( isGif ? this.maxGifBytes : this.maxImageBytes ) );
				if ( file.size > maxBytes ) {
					window.bcToast && window.bcToast.error( file.name + ' <?php echo esc_js( __( 'is too large.', 'buddycommunity' ) ); ?>' );
					continue;
				}
				this.attachedMedia.push({ file, url: URL.createObjectURL( file ), isVideo, isDoc, ext: ext.toUpperCase(), name: file.name, altText: '' });
			}
			event.target.value = '';
			if ( this.attachedMedia.length ) {
				this.postBg = '';
				if ( this.postBgImage?.url ) URL.revokeObjectURL( this.postBgImage.url );
				this.postBgImage = null;
			}
		},
		// ── Media getters ─────────────────────────────────────────────────────
		get imageMedia() { return this.attachedMedia.filter( m => ! m.isDoc ); },
		get docMedia()   { return this.attachedMedia.filter( m =>   m.isDoc ); },

		// ── Photo edit modal ──────────────────────────────────────────────────
		openMediaEdit( index ) {
			this.mediaEditIndex = index;
			this.mediaEditAlt   = this.attachedMedia[ index ]?.altText ?? '';
		},
		closeMediaEdit() { this.mediaEditIndex = null; this.mediaEditAlt = ''; },
		saveMediaAlt() {
			if ( this.mediaEditIndex !== null && this.attachedMedia[ this.mediaEditIndex ] ) {
				this.attachedMedia[ this.mediaEditIndex ].altText = this.mediaEditAlt;
			}
			this.closeMediaEdit();
		},

		removeMedia( index ) {
			const m = this.attachedMedia[ index ];
			if ( m && m.url ) URL.revokeObjectURL( m.url );
			this.attachedMedia.splice( index, 1 );
		},
		handleBgImageSelect( event ) {
			const file = event.target?.files?.[0];
			if ( ! file ) return;
			if ( ! file.type.startsWith( 'image/' ) ) {
				window.bcToast && window.bcToast.error( '<?php echo esc_js( __( 'Please select an image file.', 'buddycommunity' ) ); ?>' );
				event.target.value = '';
				return;
			}
			if ( this.postBgImage?.url ) URL.revokeObjectURL( this.postBgImage.url );
			this.postBgImage = { file, url: URL.createObjectURL( file ) };
			this.postBg = '';
			event.target.value = '';
		},
		async uploadBgImage( activityId ) {
			if ( ! this.postBgImage?.file ) return;
			const form = new FormData();
			form.append( 'file', this.postBgImage.file );
			form.append( 'activity_id', activityId );
			form.append( 'is_bg_image', '1' );
			try {
				const res = await fetch( `${this.restUrl}/media`, { method: 'POST', headers: { 'X-WP-Nonce': this.nonce }, body: form } );
				if ( ! res.ok ) {
					const err = await res.json().catch( () => ({}) );
					window.bcToast && window.bcToast.error( err.message || '<?php echo esc_js( __( 'Background image upload failed.', 'buddycommunity' ) ); ?>' );
				}
			} catch ( e ) {
				console.error( 'BuddyCommunity bg image upload error:', e );
			}
		},
		async uploadAttachedMedia( activityId ) {
			for ( const media of this.attachedMedia ) {
				const form = new FormData();
				form.append( 'file', media.file );
				form.append( 'activity_id', activityId );
				if ( media.altText ) form.append( 'alt_text', media.altText );
				try {
					const res = await fetch( `${this.restUrl}/media`, { method: 'POST', headers: { 'X-WP-Nonce': this.nonce }, body: form } );
					if ( ! res.ok ) {
						const err = await res.json().catch( () => ({}) );
						window.bcToast && window.bcToast.error( err.message || ( media.name + ': <?php echo esc_js( __( 'upload failed.', 'buddycommunity' ) ); ?>' ) );
					}
				} catch ( e ) {
					window.bcToast && window.bcToast.error( '<?php echo esc_js( __( 'A media file failed to upload.', 'buddycommunity' ) ); ?>' );
				}
			}
		},

		// ── Poll / emoji ──
		// Close every expandable panel in one call.
		closePanels() {
			this.showPollComposer = false;
			this.showEmoji        = false;
			if ( typeof this.gifOpen      !== 'undefined' ) this.gifOpen      = false;
			if ( typeof this.locationOpen !== 'undefined' ) this.locationOpen = false;
		},
		togglePollComposer() {
			const opening = ! this.showPollComposer;
			this.closePanels();
			if ( opening ) { this.postBg = ''; if ( this.postBgImage?.url ) URL.revokeObjectURL( this.postBgImage.url ); this.postBgImage = null; this.showPollComposer = true; }
		},
		toggleEmoji() {
			const opening = ! this.showEmoji;
			this.closePanels();
			if ( opening ) {
				this.showEmoji = true;
				this.$nextTick( () => {
					this.positionEmojiPop();
					const el = this.$el.querySelector( 'emoji-picker' );
					if ( el ) el.focus();
				} );
			}
		},
		// Keep the emoji popup inside the composer modal (and the viewport),
		// wherever the Emoji button sits in the toolbar — its position shifts
		// as modules add/remove toolbar buttons. The popup is CSS-anchored to
		// the button's right edge; measure and nudge it back inside instead
		// of letting the modal edge clip it. Mirrors bcFeed's implementation.
		positionEmojiPop() {
			const pop = this.$refs.emojiPop;
			if ( ! pop ) return;

			pop.style.transform = '';

			const margin = 12;
			const modal  = pop.closest( '.bc-modal__panel, .bc-modal__dialog, .bc-modal' );
			const rect   = pop.getBoundingClientRect();

			let boundLeft  = margin;
			let boundRight = window.innerWidth - margin;
			if ( modal ) {
				const m    = modal.getBoundingClientRect();
				boundLeft  = Math.max( boundLeft,  m.left  + margin );
				boundRight = Math.min( boundRight, m.right - margin );
			}

			let shiftX = 0;
			if ( rect.left < boundLeft ) {
				shiftX = boundLeft - rect.left;
			} else if ( rect.right > boundRight ) {
				shiftX = boundRight - rect.right;
			}

			let flipY = false;
			if ( rect.top < margin && rect.bottom + rect.height + margin < window.innerHeight ) {
				flipY = true;
			}
			pop.style.bottom = flipY ? 'auto' : '';
			pop.style.top    = flipY ? 'calc(100% + 10px)' : '';

			if ( shiftX ) pop.style.transform = 'translateX(' + Math.round( shiftX ) + 'px)';
		},
		insertEmoji( emo ) {
			const ta = this.$refs.composerText;
			if ( ta && typeof ta.selectionStart === 'number' ) {
				const s = ta.selectionStart, e = ta.selectionEnd;
				this.newPostContent = this.newPostContent.slice( 0, s ) + emo + this.newPostContent.slice( e );
				this.$nextTick( () => { ta.focus(); const p = s + emo.length; ta.setSelectionRange( p, p ); } );
			} else { this.newPostContent += emo; }
		},

		// ── Feeling ──
		_mapEntries( obj ) { return Object.keys( obj || {} ).map( k => ({ key: k, ...obj[k] }) ); },
		get filteredFeelings() { const q = this.feelingSearch.trim().toLowerCase(); return q ? this.feelingsList.filter( f => f.label.toLowerCase().includes( q ) ) : this.feelingsList; },
		get filteredActivities() { const q = this.feelingSearch.trim().toLowerCase(); return q ? this.activitiesList.filter( a => a.label.toLowerCase().includes( q ) ) : this.activitiesList; },
		feelingText( f ) {
			if ( ! f ) return '';
			if ( f.type === 'activity' ) return '<?php echo esc_js( __( 'is', 'buddycommunity' ) ); ?> ' + f.label + ( f.detail ? ' ' + f.detail : '' );
			return '<?php echo esc_js( __( 'is feeling', 'buddycommunity' ) ); ?> ' + f.label;
		},
		openFeelingModal() {
			this.feelingSearch = ''; this.activityDraft = null; this.activityDetail = ''; this.feelingTab = 'feelings';
			this.closePanels();
			this.showFeelingModal = true;
		},
		closeFeelingModal() { this.showFeelingModal = false; },
		feelingBack() { if ( this.activityDraft ) { this.activityDraft = null; this.activityDetail = ''; } else this.closeFeelingModal(); },
		pickFeeling( f ) { this.selectedFeeling = { type: 'feeling', key: f.key, emoji: f.emoji, label: f.label, detail: '' }; this.closeFeelingModal(); },
		startActivity( a ) { this.activityDraft = a; this.activityDetail = ''; this.$nextTick( () => { this.$refs.activityInput && this.$refs.activityInput.focus(); } ); },
		confirmActivity() { if ( ! this.activityDraft ) return; const a = this.activityDraft; this.selectedFeeling = { type: 'activity', key: a.key, emoji: a.emoji, label: a.label, detail: this.activityDetail.trim() }; this.activityDraft = null; this.activityDetail = ''; this.closeFeelingModal(); },
		clearFeeling() { this.selectedFeeling = null; },

		// ── Submit ──
		async submitPost() {
			const hasText  = this.newPostContent.trim().length > 0;
			const hasMedia = this.attachedMedia.length > 0;
			const hasGif   = !! ( this.attachedGif );
			if ( ( ! hasText && ! hasMedia && ! hasGif ) || this.posting ) return;
			this.posting = true;
			try {
				const body = {
					content:    this.newPostContent,
					privacy:    this.newPostPrivacy,
					has_media:  hasMedia || hasGif,
					background: ( hasMedia || hasGif ) ? '' : this.postBg,
					gif:        this.attachedGif || null,
				};
				if ( this.groupId ) body.group_id = this.groupId;
				const res  = await fetch( `${this.restUrl}/feed`, { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': this.nonce }, body: JSON.stringify( body ) } );
				const json = await res.json();
				if ( ! json.success ) {
					window.bcToast && window.bcToast.error( json.message || '<?php echo esc_js( __( 'Could not publish your post.', 'buddycommunity' ) ); ?>' );
					return;
				}
				let activity = json.data;

				if ( this.canFeeling && this.selectedFeeling ) {
					try {
						const fr = await fetch( `${this.restUrl}/feed/${activity.id}/feeling`, { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': this.nonce }, body: JSON.stringify( this.selectedFeeling ) } );
						const fj = await fr.json();
						if ( fj.success ) activity.feeling = fj.data;
					} catch ( e ) {}
				}

				if ( hasMedia ) { await this.uploadAttachedMedia( activity.id ); }
				if ( this.postBgImage ) { await this.uploadBgImage( activity.id ); }

				const hasPoll = this.showPollComposer && this.pollQuestion.trim() && this.pollOptions.filter( o => o.trim() ).length >= 2;
				if ( hasPoll ) {
					const opts = this.pollOptions.map( o => o.trim() ).filter( Boolean );
					try {
						await fetch( `${this.restUrl}/polls`, { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': this.nonce }, body: JSON.stringify({ activity_id: activity.id, question: this.pollQuestion.trim(), options: opts, is_multiple: this.pollMultiple }) } );
					} catch ( e ) {}
				}

				// Pro modules (Location, etc.) run inline awaited code here.
				let _proNeedsRefresh = false;
				<?php do_action( 'bc_composer_after_post_create' ); ?>

				if ( hasMedia || hasPoll || _proNeedsRefresh || this.postBgImage ) {
					try {
						const r2 = await fetch( `${this.restUrl}/feed/${activity.id}`, { headers: { 'X-WP-Nonce': this.nonce } } );
						const j2 = await r2.json();
						if ( j2.success ) activity = { ...activity, ...j2.data };
					} catch ( e ) {}
				}

				// Hand the finished post to the page (group/profile/feed) to display.
				window.dispatchEvent( new CustomEvent( 'bc-post-created', { detail: activity } ) );
				window.bcToast && window.bcToast.success( '<?php echo esc_js( __( 'Posted!', 'buddycommunity' ) ); ?>' );
				this.resetComposer();
			} catch ( e ) {
				window.bcToast && window.bcToast.error( '<?php echo esc_js( __( 'Could not publish your post.', 'buddycommunity' ) ); ?>' );
			} finally {
				this.posting = false;
			}
		},

		resetComposer() {
			this.attachedMedia.forEach( m => m.url && URL.revokeObjectURL( m.url ) );
			this.attachedMedia = [];
			if ( this.postBgImage?.url ) URL.revokeObjectURL( this.postBgImage.url );
			this.postBgImage    = null;
			this.mediaEditIndex = null;
			this.mediaEditAlt   = '';
			this.newPostContent = ''; this.postBg = '';
			this.composerOpen = false; this.showPollComposer = false;
			this.pollQuestion = ''; this.pollOptions = ['', '']; this.pollMultiple = false;
			this.selectedFeeling = null; this.showFeelingModal = false;
			this.activityDraft = null; this.activityDetail = '';
			<?php do_action( 'bc_composer_reset_tail' ); ?>
		},

		// Pro module methods (GIF, Location, Tags, etc.) — injected via PHP.
		<?php do_action( 'bc_composer_component_methods' ); ?>
	};
};
</script>
<?php endif; ?>
