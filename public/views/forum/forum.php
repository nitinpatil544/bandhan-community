<?php
/**
 * Template: Forum
 *
 * A single self-contained forum app: forum/category list → topic list →
 * single topic with threaded replies and a reply composer. Driven by Alpine.js
 * (component defined inline below, matching the bndcGroups() convention) and the
 * Bandhan Community REST API under bandhan-community/v1.
 *
 * Override: {theme}/bandhan-community/forum/forum.php
 *
 * @package Bandhan Community
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$bndc_rest_url   = esc_url( rest_url( BNDC_REST_NS ) );
$bndc_nonce      = wp_create_nonce( 'wp_rest' );
$bndc_logged_in  = is_user_logged_in() ? '1' : '0';
$bndc_can_manage = current_user_can( apply_filters( 'bndc_forum_manage_capability', 'manage_options' ) ) ? '1' : '0';

// When embedded for a single (e.g. group) forum, boot straight into it and hide
// the site-wide forum directory.
$bndc_scoped_forum = isset( $atts['forum_id'] ) ? (int) $atts['forum_id'] : 0;
?>
<div id="bc-forum-app"
	class="bc-wrap bc-forum"
	x-data="bndcForum()"
	x-init="init()"
	data-rest="<?php echo $bndc_rest_url; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>"
	data-nonce="<?php echo esc_attr( $bndc_nonce ); ?>"
	data-logged-in="<?php echo esc_attr( $bndc_logged_in ); ?>"
	data-can-manage="<?php echo esc_attr( $bndc_can_manage ); ?>"
	data-forum-id="<?php echo esc_attr( (string) $bndc_scoped_forum ); ?>">

	<!-- ── Breadcrumb ──────────────────────────────────────────────────── -->
	<nav class="bc-forum__crumbs" aria-label="<?php esc_attr_e( 'Breadcrumb', 'bandhan-community' ); ?>">
		<button type="button" class="bc-forum__crumb" x-on:click="goForums()" x-show="!scoped">
			<?php esc_html_e( 'Forums', 'bandhan-community' ); ?>
		</button>
		<template x-if="currentForum">
			<span>
				<span class="bc-forum__crumb-sep" aria-hidden="true">/</span>
				<button type="button" class="bc-forum__crumb" x-on:click="openForum(currentForum)" x-text="currentForum.name"></button>
			</span>
		</template>
		<template x-if="view === 'topic' && currentTopic">
			<span>
				<span class="bc-forum__crumb-sep" aria-hidden="true">/</span>
				<span class="bc-forum__crumb bc-forum__crumb--current" x-text="currentTopic.title"></span>
			</span>
		</template>
	</nav>

	<!-- ════════════════════ VIEW: FORUM LIST ════════════════════ -->
	<div x-show="view === 'forums'" x-cloak>
		<div class="bc-forum__header">
			<h2 class="bc-forum__title"><?php esc_html_e( 'Discussion Forums', 'bandhan-community' ); ?></h2>
			<button type="button" class="bc-btn bc-btn--primary bc-btn--sm" x-show="canManage" x-on:click="showCreateForum = true">
				+ <?php esc_html_e( 'New Forum', 'bandhan-community' ); ?>
			</button>
		</div>

		<template x-if="loading && forums.length === 0">
			<div class="bc-empty-state">
				<div class="bc-empty-state__icon" aria-hidden="true"><?php bndc_icon( 'comment', '', 32 ); ?></div>
				<h3><?php esc_html_e( 'Loading forums…', 'bandhan-community' ); ?></h3>
			</div>
		</template>

		<template x-if="!loading && forums.length === 0">
			<div class="bc-empty-state">
				<div class="bc-empty-state__icon" aria-hidden="true"><?php bndc_icon( 'comment', '', 32 ); ?></div>
				<h3><?php esc_html_e( 'No forums yet.', 'bandhan-community' ); ?></h3>
				<p><?php esc_html_e( 'No discussion forums have been created yet.', 'bandhan-community' ); ?></p>
			</div>
		</template>

		<ul class="bc-forum__list" role="list">
			<template x-for="forum in forums" :key="forum.id">
				<li class="bc-forum__row bc-card" x-on:click="openForum(forum)" tabindex="0"
					x-on:keydown.enter="openForum(forum)" role="button">
					<div class="bc-forum__row-icon" aria-hidden="true">
						<?php echo bndc_icon_html( 'comment', '', 22 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					</div>
					<div class="bc-forum__row-main">
						<h3 class="bc-forum__row-name" x-text="forum.name"></h3>
						<p class="bc-forum__row-desc" x-text="forum.description" x-show="forum.description"></p>
					</div>
					<div class="bc-forum__row-stats">
						<span><strong x-text="forum.topic_count"></strong> <?php esc_html_e( 'topics', 'bandhan-community' ); ?></span>
						<span><strong x-text="forum.reply_count"></strong> <?php esc_html_e( 'replies', 'bandhan-community' ); ?></span>
					</div>
				</li>
			</template>
		</ul>
	</div>

	<!-- ════════════════════ VIEW: TOPIC LIST ════════════════════ -->
	<div x-show="view === 'forum'" x-cloak>
		<div class="bc-forum__header">
			<h2 class="bc-forum__title" x-text="currentForum ? currentForum.name : ''"></h2>
			<button type="button" class="bc-btn bc-btn--primary bc-btn--sm" x-show="loggedIn" x-on:click="showCreateTopic = true">
				+ <?php esc_html_e( 'New Topic', 'bandhan-community' ); ?>
			</button>
		</div>

		<div class="bc-forum__searchbar">
			<input type="search" class="bc-input"
				placeholder="<?php esc_attr_e( 'Search topics…', 'bandhan-community' ); ?>"
				x-model.debounce.400ms="topicSearch" x-on:input="reloadTopics()"
				aria-label="<?php esc_attr_e( 'Search topics', 'bandhan-community' ); ?>">
		</div>

		<template x-if="!loading && topics.length === 0">
			<div class="bc-empty-state">
				<div class="bc-empty-state__icon" aria-hidden="true"><?php bndc_icon( 'comment', '', 32 ); ?></div>
				<h3><?php esc_html_e( 'No topics yet', 'bandhan-community' ); ?></h3>
				<p><?php esc_html_e( 'Be the first to start a discussion!', 'bandhan-community' ); ?></p>
			</div>
		</template>

		<ul class="bc-forum__topics" role="list">
			<template x-for="topic in topics" :key="topic.id">
				<li class="bc-forum__topic bc-card" x-on:click="openTopic(topic)" tabindex="0"
					x-on:keydown.enter="openTopic(topic)" role="button">
					<img class="bc-forum__topic-avatar" :src="topic.author.avatar_url" :alt="topic.author.name" loading="lazy">
					<div class="bc-forum__topic-main">
						<div class="bc-forum__topic-titlerow">
							<span class="bc-forum__badge bc-forum__badge--sticky" x-show="topic.is_sticky"><?php esc_html_e( 'Pinned', 'bandhan-community' ); ?></span>
							<span class="bc-forum__badge bc-forum__badge--locked" x-show="topic.is_locked"><?php esc_html_e( 'Locked', 'bandhan-community' ); ?></span>
							<span class="bc-forum__badge bc-forum__badge--solved" x-show="topic.is_solved"><?php esc_html_e( 'Solved', 'bandhan-community' ); ?></span>
							<h3 class="bc-forum__topic-title" x-text="topic.title"></h3>
						</div>
						<div class="bc-forum__topic-meta">
							<span x-text="topic.author.name"></span>
							<span aria-hidden="true">·</span>
							<span x-text="$timeAgo ? $timeAgo(topic.created_at) : topic.created_at"></span>
						</div>
						<div class="bc-forum__tags" x-show="topic.tags && topic.tags.length">
							<template x-for="t in (topic.tags || [])" :key="t.slug">
								<span class="bc-forum__tag" x-text="t.tag"></span>
							</template>
						</div>
					</div>
					<div class="bc-forum__topic-stats">
						<span><strong x-text="topic.reply_count"></strong> <?php esc_html_e( 'replies', 'bandhan-community' ); ?></span>
						<span><strong x-text="topic.view_count"></strong> <?php esc_html_e( 'views', 'bandhan-community' ); ?></span>
					</div>
				</li>
			</template>
		</ul>

		<div class="bc-forum__loadmore" x-show="nextCursor !== null">
			<button type="button" class="bc-btn bc-btn--ghost" x-on:click="loadMoreTopics()" x-text="loading ? '<?php esc_html_e( 'Loading…', 'bandhan-community' ); ?>' : '<?php esc_html_e( 'Load more', 'bandhan-community' ); ?>'"></button>
		</div>
	</div>

	<!-- ════════════════════ VIEW: SINGLE TOPIC ════════════════════ -->
	<div x-show="view === 'topic'" x-cloak>
		<template x-if="currentTopic">
			<article>
				<div class="bc-forum__post bc-card">
					<div class="bc-forum__post-head">
						<img class="bc-forum__topic-avatar" :src="currentTopic.author.avatar_url" :alt="currentTopic.author.name">
						<div>
							<h1 class="bc-forum__post-title" x-text="currentTopic.title"></h1>
							<div class="bc-forum__topic-meta">
								<span x-text="currentTopic.author.name"></span>
								<span aria-hidden="true">·</span>
								<span x-text="$timeAgo ? $timeAgo(currentTopic.created_at) : currentTopic.created_at"></span>
							</div>
						</div>
						<div class="bc-forum__post-actions" x-show="currentTopic.can_edit">
							<button type="button" class="bc-forum__icon-btn" x-on:click="deleteTopic()" title="<?php esc_attr_e( 'Delete topic', 'bandhan-community' ); ?>" aria-label="<?php esc_attr_e( 'Delete topic', 'bandhan-community' ); ?>"><?php echo bndc_icon_html( 'trash', '', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></button>
						</div>
					</div>
					<div class="bc-forum__post-body" x-html="currentTopic.content_html"></div>
					<template x-if="(currentTopic.media || []).length > 0">
						<div class="bc-comment-media">
							<template x-for="m in currentTopic.media" :key="m.id">
								<a :href="m.url" target="_blank" rel="noopener noreferrer" class="bc-comment-media__item">
									<img x-show="m.type === 'photo' || m.type === 'gif'" :src="m.thumbnail_url || m.url" :alt="m.alt_text || ''" loading="lazy">
									<video x-show="m.type === 'video'" :src="m.url + '#t=0.1'" preload="metadata" muted playsinline></video>
									<span x-show="m.type === 'document'" class="bc-comment-media__doc" x-text="(m.alt_text || 'File')"></span>
								</a>
							</template>
						</div>
					</template>
					<div class="bc-forum__tags" x-show="currentTopic.tags && currentTopic.tags.length">
						<template x-for="t in (currentTopic.tags || [])" :key="t.slug">
							<span class="bc-forum__tag" x-text="t.tag"></span>
						</template>
					</div>
					<!-- Pro extension slot: subscribe / sticky / lock controls render here. -->
					<div class="bc-forum__pro-controls" x-html="proTopicControls"></div>
				</div>

				<h2 class="bc-forum__replies-heading">
					<span x-text="replies.length"></span> <?php esc_html_e( 'Replies', 'bandhan-community' ); ?>
				</h2>

				<template x-if="!loading && replies.length === 0">
					<div class="bc-empty-state">
						<div class="bc-empty-state__icon" aria-hidden="true"><?php bndc_icon( 'comment', '', 40 ); ?></div>
						<h3><?php esc_html_e( 'No replies yet', 'bandhan-community' ); ?></h3>
						<p><?php esc_html_e( 'Be the first to share your thoughts on this topic.', 'bandhan-community' ); ?></p>
					</div>
				</template>

				<ul class="bc-forum__replies" role="list">
					<template x-for="reply in replies" :key="reply.id">
						<li class="bc-forum__reply bc-card" :class="{ 'bc-forum__reply--best': reply.is_best_answer }">
							<img class="bc-forum__reply-avatar" :src="reply.author.avatar_url" :alt="reply.author.name" loading="lazy">
							<div class="bc-forum__reply-main">
								<div class="bc-forum__reply-meta">
									<strong x-text="reply.author.name"></strong>
									<span aria-hidden="true">·</span>
									<span x-text="$timeAgo ? $timeAgo(reply.created_at) : reply.created_at"></span>
									<span class="bc-forum__badge bc-forum__badge--solved" x-show="reply.is_best_answer"><?php esc_html_e( 'Best answer', 'bandhan-community' ); ?></span>
								</div>
								<div class="bc-forum__reply-body" x-html="reply.content_html"></div>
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
								<div class="bc-forum__reply-actions">
									<!-- Pro extension slot: reactions + "mark best answer" render here. -->
									<span x-html="proReplyControls(reply)"></span>
									<button type="button" class="bc-forum__link-btn" x-show="reply.can_edit" x-on:click="deleteReply(reply)"><?php esc_html_e( 'Delete', 'bandhan-community' ); ?></button>
								</div>
							</div>
						</li>
					</template>
				</ul>

				<!-- Reply composer -->
				<div class="bc-forum__composer bc-card" x-show="loggedIn && !currentTopic.is_locked">
					<label class="bc-label" for="bc-forum-reply"><?php esc_html_e( 'Post a reply', 'bandhan-community' ); ?></label>
					<textarea id="bc-forum-reply" class="bc-textarea" rows="4" x-model="newReply"
						placeholder="<?php esc_attr_e( 'Write your reply…', 'bandhan-community' ); ?>"></textarea>
					<div class="bc-comment-media-preview" x-show="newReplyMedia.length > 0" style="padding-left:0;margin-top:var(--bc-space-2)">
						<template x-for="(f, idx) in newReplyMedia" :key="idx">
							<div class="bc-comment-media-preview__chip">
								<img x-show="f.isImage" :src="f.url" alt="">
								<span x-show="! f.isImage" class="bc-comment-media-preview__ext" x-text="f.ext"></span>
								<button type="button" class="bc-comment-media-preview__remove" x-on:click="newReplyMedia.splice(idx, 1)">&times;</button>
							</div>
						</template>
					</div>
					<div class="bc-forum__composer-actions">
						<div class="bc-emoji-wrap" x-on:click.outside="showReplyEmoji = false">
							<button type="button" class="bc-btn bc-btn--secondary bc-btn--sm" x-on:click="showReplyEmoji = ! showReplyEmoji"
								:aria-expanded="showReplyEmoji ? 'true' : 'false'" title="<?php esc_attr_e( 'Add emoji', 'bandhan-community' ); ?>" aria-label="<?php esc_attr_e( 'Add emoji', 'bandhan-community' ); ?>">
								<span class="bc-emoji-btn__face" aria-hidden="true">&#128578;</span>
							</button>
							<div class="bc-emoji-pop" x-show="showReplyEmoji" x-cloak x-transition.opacity aria-label="<?php esc_attr_e( 'Emoji', 'bandhan-community' ); ?>">
								<emoji-picker class="bc-emoji-picker light" data-source="<?php echo esc_attr( BNDC_PLUGIN_URL . 'public/assets/vendor/emoji-picker-element/data.json' ); ?>" x-on:emoji-click="newReply += $event.detail.unicode"></emoji-picker>
							</div>
						</div>
						<button type="button" class="bc-btn bc-btn--secondary bc-btn--sm" x-on:click="$refs.newReplyFile.click()" :disabled="newReplyMedia.length >= 4" title="<?php esc_attr_e( 'Attach a photo, video, or file', 'bandhan-community' ); ?>">
							<?php bndc_icon( 'paperclip', '', 16 ); ?>
						</button>
						<input type="file" class="bc-sr-only" x-ref="newReplyFile" accept="<?php echo esc_attr( bndc_media_accept_attr() ); ?>" x-on:change="addReplyMedia($event)">
						<button type="button" class="bc-btn bc-btn--primary" x-on:click="postReply()" :disabled="posting || (!newReply.trim() && !newReplyMedia.length)"
							x-text="posting ? '<?php esc_html_e( 'Posting…', 'bandhan-community' ); ?>' : '<?php esc_html_e( 'Reply', 'bandhan-community' ); ?>'"></button>
					</div>
				</div>
				<div class="bc-notice bc-notice--warning" x-show="currentTopic.is_locked" role="status">
					<span class="bc-notice__icon" aria-hidden="true"><?php bndc_icon( 'lock', '', 18 ); ?></span>
					<span class="bc-notice__text"><?php esc_html_e( 'This topic is locked. No new replies can be posted.', 'bandhan-community' ); ?></span>
				</div>
				<div class="bc-notice bc-notice--info" x-show="!loggedIn" role="status">
					<span class="bc-notice__icon" aria-hidden="true"><?php bndc_icon( 'info', '', 18 ); ?></span>
					<span class="bc-notice__text"><?php esc_html_e( 'Please log in to reply.', 'bandhan-community' ); ?></span>
				</div>
			</article>
		</template>
	</div>

	<!-- ════════════════════ MODAL: NEW FORUM ════════════════════ -->
	<template x-if="showCreateForum">
		<div class="bc-overlay" x-on:click.self="showCreateForum = false" x-on:keydown.escape.window="showCreateForum = false" role="dialog" aria-modal="true" aria-labelledby="bc-new-forum-title">
			<div class="bc-modal">
				<div class="bc-modal__header">
					<h3 class="bc-modal__title" id="bc-new-forum-title"><?php esc_html_e( 'Create a Forum', 'bandhan-community' ); ?></h3>
					<button class="bc-modal__close" x-on:click="showCreateForum = false" aria-label="<?php esc_attr_e( 'Close', 'bandhan-community' ); ?>"><?php bndc_icon( 'x', '', 18 ); ?></button>
				</div>
				<div class="bc-modal__body">
					<div class="bc-form-row">
						<label class="bc-label"><?php esc_html_e( 'Name', 'bandhan-community' ); ?> <span aria-hidden="true">*</span></label>
						<input type="text" class="bc-input" x-model="newForum.name" maxlength="120">
					</div>
					<div class="bc-form-row">
						<label class="bc-label"><?php esc_html_e( 'Description', 'bandhan-community' ); ?></label>
						<textarea class="bc-textarea" x-model="newForum.description" rows="3"></textarea>
					</div>
					<div class="bc-notice bc-notice--error bc-notice--sm" x-show="formError" x-text="formError" role="alert" aria-live="polite"></div>
				</div>
				<div class="bc-modal__footer">
					<button type="button" class="bc-btn bc-btn--secondary" x-on:click="showCreateForum = false"><?php esc_html_e( 'Cancel', 'bandhan-community' ); ?></button>
					<button type="button" class="bc-btn bc-btn--primary" x-on:click="createForum()" :disabled="saving" :class="{ 'bc-btn--loading': saving }"><?php esc_html_e( 'Create', 'bandhan-community' ); ?></button>
				</div>
			</div>
		</div>
	</template>

	<!-- ════════════════════ MODAL: NEW TOPIC ════════════════════ -->
	<template x-if="showCreateTopic">
		<div class="bc-overlay" x-on:click.self="showCreateTopic = false" x-on:keydown.escape.window="showCreateTopic = false" role="dialog" aria-modal="true" aria-labelledby="bc-new-topic-title">
			<div class="bc-modal">
				<div class="bc-modal__header">
					<h3 class="bc-modal__title" id="bc-new-topic-title"><?php esc_html_e( 'Start a New Topic', 'bandhan-community' ); ?></h3>
					<button class="bc-modal__close" x-on:click="showCreateTopic = false" aria-label="<?php esc_attr_e( 'Close', 'bandhan-community' ); ?>"><?php bndc_icon( 'x', '', 18 ); ?></button>
				</div>
				<div class="bc-modal__body">
					<div class="bc-form-row">
						<label class="bc-label"><?php esc_html_e( 'Title', 'bandhan-community' ); ?> <span aria-hidden="true">*</span></label>
						<input type="text" class="bc-input" x-model="newTopic.title" maxlength="200">
					</div>
					<div class="bc-form-row">
						<label class="bc-label"><?php esc_html_e( 'Content', 'bandhan-community' ); ?> <span aria-hidden="true">*</span></label>
						<textarea class="bc-textarea" x-model="newTopic.content" rows="6"></textarea>
					</div>
					<div class="bc-form-row" style="display:flex;gap:var(--bc-space-2);align-items:center;flex-wrap:wrap">
						<div class="bc-emoji-wrap" x-on:click.outside="showTopicEmoji = false">
							<button type="button" class="bc-btn bc-btn--secondary bc-btn--sm" x-on:click="showTopicEmoji = ! showTopicEmoji"
								:aria-expanded="showTopicEmoji ? 'true' : 'false'" title="<?php esc_attr_e( 'Add emoji', 'bandhan-community' ); ?>" aria-label="<?php esc_attr_e( 'Add emoji', 'bandhan-community' ); ?>">
								<span class="bc-emoji-btn__face" aria-hidden="true">&#128578;</span>
							</button>
							<div class="bc-emoji-pop" x-show="showTopicEmoji" x-cloak x-transition.opacity aria-label="<?php esc_attr_e( 'Emoji', 'bandhan-community' ); ?>">
								<emoji-picker class="bc-emoji-picker light" data-source="<?php echo esc_attr( BNDC_PLUGIN_URL . 'public/assets/vendor/emoji-picker-element/data.json' ); ?>" x-on:emoji-click="newTopic.content += $event.detail.unicode"></emoji-picker>
							</div>
						</div>
						<button type="button" class="bc-btn bc-btn--secondary bc-btn--sm" x-on:click="$refs.newTopicFile.click()" :disabled="newTopicMedia.length >= 4">
							<?php bndc_icon( 'paperclip', '', 16 ); ?>
							<?php esc_html_e( 'Attach media', 'bandhan-community' ); ?>
						</button>
						<input type="file" class="bc-sr-only" x-ref="newTopicFile" accept="<?php echo esc_attr( bndc_media_accept_attr() ); ?>" x-on:change="addTopicMedia($event)">
						<div class="bc-comment-media-preview" x-show="newTopicMedia.length > 0" style="padding-left:0;margin-top:var(--bc-space-2)">
							<template x-for="(f, idx) in newTopicMedia" :key="idx">
								<div class="bc-comment-media-preview__chip">
									<img x-show="f.isImage" :src="f.url" alt="">
									<span x-show="! f.isImage" class="bc-comment-media-preview__ext" x-text="f.ext"></span>
									<button type="button" class="bc-comment-media-preview__remove" x-on:click="newTopicMedia.splice(idx, 1)">&times;</button>
								</div>
							</template>
						</div>
					</div>
					<!-- Pro extension slot: tags field renders here. -->
					<div x-html="proTopicComposer"></div>
					<div class="bc-notice bc-notice--error bc-notice--sm" x-show="formError" x-text="formError" role="alert" aria-live="polite"></div>
				</div>
				<div class="bc-modal__footer">
					<button type="button" class="bc-btn bc-btn--secondary" x-on:click="showCreateTopic = false"><?php esc_html_e( 'Cancel', 'bandhan-community' ); ?></button>
					<button type="button" class="bc-btn bc-btn--primary" x-on:click="createTopic()" :disabled="saving" :class="{ 'bc-btn--loading': saving }"><?php esc_html_e( 'Post Topic', 'bandhan-community' ); ?></button>
				</div>
			</div>
		</div>
	</template>
</div>

<?php bndc_inline_start(); ?>
	/*
	 * All colours come from the shared Bandhan Community design tokens so the forum
	 * automatically follows light / dark mode. Only spacing and font-size tokens
	 * carry literal fallbacks (those values are identical across themes).
	 */
	[x-cloak] { display: none !important; }
	.bc-forum__crumbs { display:flex; align-items:center; gap:.35rem; margin-bottom:var(--bc-space-4,16px); font-size:var(--bc-text-sm,.875rem); flex-wrap:wrap; }
	.bc-forum__crumb { background:none; border:0; cursor:pointer; color:var(--bc-primary); padding:0; font:inherit; }
	.bc-forum__crumb:hover { text-decoration:underline; }
	.bc-forum__crumb--current { color:var(--bc-text-muted); cursor:default; text-decoration:none; }
	.bc-forum__crumb-sep { color:var(--bc-text-muted); margin:0 .15rem; }
	.bc-forum__header { display:flex; align-items:center; justify-content:space-between; margin-bottom:var(--bc-space-5,20px); gap:1rem; }
	.bc-forum__title { margin:0; font-size:var(--bc-text-xl,1.25rem); font-weight:700; color:var(--bc-text); }
	.bc-forum__searchbar { margin-bottom:var(--bc-space-4,16px); }
	.bc-forum__list, .bc-forum__topics, .bc-forum__replies { list-style:none; margin:0; padding:0; display:flex; flex-direction:column; gap:var(--bc-space-3,12px); }
	.bc-forum__row, .bc-forum__topic { display:flex; align-items:center; gap:var(--bc-space-4,16px); padding:var(--bc-space-4,16px); cursor:pointer; transition:transform .12s ease, box-shadow .12s ease, border-color .12s ease; }
	.bc-forum__row:hover, .bc-forum__topic:hover { transform:translateY(-1px); box-shadow:var(--bc-shadow-md); border-color:var(--bc-primary); }
	.bc-forum__row-icon { display:flex; align-items:center; justify-content:center; width:44px; height:44px; border-radius:var(--bc-radius-md,12px); background:var(--bc-primary-faint); color:var(--bc-primary); flex:0 0 auto; }
	.bc-forum__row-main, .bc-forum__topic-main { flex:1 1 auto; min-width:0; }
	.bc-forum__row-name { margin:0; font-size:var(--bc-text-base,1rem); font-weight:600; color:var(--bc-text); }
	.bc-forum__row-desc { margin:.2rem 0 0; color:var(--bc-text-secondary); font-size:var(--bc-text-sm,.875rem); }
	.bc-forum__row-stats, .bc-forum__topic-stats { display:flex; flex-direction:column; align-items:flex-end; gap:.15rem; color:var(--bc-text-muted); font-size:var(--bc-text-xs,.75rem); flex:0 0 auto; }
	.bc-forum__row-stats strong, .bc-forum__topic-stats strong { color:var(--bc-text-secondary); }
	.bc-forum__topic-avatar { width:42px; height:42px; border-radius:var(--bc-radius-full,50%); object-fit:cover; flex:0 0 auto; }
	.bc-forum__topic-titlerow { display:flex; align-items:center; gap:.4rem; flex-wrap:wrap; }
	.bc-forum__topic-title { margin:0; font-size:var(--bc-text-base,1rem); font-weight:600; color:var(--bc-text); }
	.bc-forum__topic-meta, .bc-forum__reply-meta { display:flex; align-items:center; gap:.35rem; color:var(--bc-text-muted); font-size:var(--bc-text-xs,.75rem); margin-top:.2rem; flex-wrap:wrap; }
	.bc-forum__badge { font-size:var(--bc-text-xs,.7rem); font-weight:600; padding:.1rem .45rem; border-radius:var(--bc-radius-full,999px); line-height:1.4; }
	.bc-forum__badge--sticky { background:var(--bc-warning-faint); color:var(--bc-warning); }
	.bc-forum__badge--locked { background:var(--bc-error-faint); color:var(--bc-error); }
	.bc-forum__badge--solved { background:var(--bc-success-faint); color:var(--bc-success); }
	.bc-forum__tags { display:flex; gap:.35rem; flex-wrap:wrap; margin-top:.4rem; margin-bottom:var(--bc-space-3,12px); }
	.bc-forum__tag { background:var(--bc-surface-alt); color:var(--bc-text-secondary); border:1px solid var(--bc-border); font-size:var(--bc-text-xs,.72rem); padding:.1rem .5rem; border-radius:var(--bc-radius-sm,6px); }
	.bc-forum__post { padding:var(--bc-space-5,20px); margin-bottom:var(--bc-space-5,20px); }
	.bc-forum__post-head { display:flex; gap:var(--bc-space-4,16px); align-items:flex-start; }
	.bc-forum__post-title { margin:0; font-size:var(--bc-text-lg,1.125rem); font-weight:700; color:var(--bc-text); }
	.bc-forum__post-actions { margin-left:auto; }
	.bc-forum__post-body, .bc-forum__reply-body { margin-top:var(--bc-space-3,12px); line-height:1.65; word-wrap:break-word; color:var(--bc-text); }
	.bc-forum__replies-heading { font-size:var(--bc-text-base,1rem); margin:var(--bc-space-5,20px) 0 var(--bc-space-4,16px) !important; color:var(--bc-text) !important; }
	.bc-forum__reply { display:flex; gap:var(--bc-space-3,12px); padding:var(--bc-space-4,16px); }
	.bc-forum__reply--best { border:1px solid var(--bc-success); }
	.bc-forum__reply-meta strong { color:var(--bc-text); }
	.bc-forum__reply-avatar { width:36px; height:36px; border-radius:var(--bc-radius-full,50%); object-fit:cover; flex:0 0 auto; }
	.bc-forum__reply-main { flex:1 1 auto; min-width:0; }
	.bc-forum__reply-actions { display:flex; align-items:center; gap:.75rem; margin-top:.5rem; flex-wrap:wrap; }
	/* Pro control slots (subscribe / pin / lock / react) — injected as HTML. */
	.bc-forum__pro-controls:empty { display:none; }
	.bc-forum__pro-controls .bc-forum__reply-actions { margin-top:0; padding-top:var(--bc-space-4,16px); border-top:1px solid var(--bc-border); }
	.bc-forum__action { display:inline-flex; align-items:center; gap:.35rem; padding:.4rem .8rem; font:inherit; font-size:var(--bc-text-sm,.85rem); font-weight:600; line-height:1; color:var(--bc-text-secondary); background:var(--bc-surface); border:1px solid var(--bc-border); border-radius:var(--bc-radius-full,999px); cursor:pointer; transition:background .12s ease, border-color .12s ease, color .12s ease; }
	.bc-forum__action-icon { flex:0 0 auto; }
	.bc-forum__action:hover { border-color:var(--bc-primary); color:var(--bc-primary); }
	.bc-forum__action--active { background:var(--bc-primary-faint); border-color:var(--bc-primary); color:var(--bc-primary); }
	.bc-forum__action--danger:hover { border-color:var(--bc-error); color:var(--bc-error); }
	.bc-forum__action--react.bc-forum__action--active { background:var(--bc-error-faint); border-color:var(--bc-error); color:var(--bc-error); }
	.bc-forum__composer { padding:var(--bc-space-4,16px); margin-top:var(--bc-space-4,16px); }
	.bc-forum__composer-actions { display:flex; justify-content:flex-end; gap:.6rem; margin-top:var(--bc-space-3,12px); }
	.bc-forum__loadmore { text-align:center; margin-top:var(--bc-space-4,16px); }
	/* Scoped (not global .bc-empty-state) so the "No replies yet" card gets
	   breathing room before the locked/login notice below it, without
	   affecting bc-empty-state usage on other pages. */
	.bc-forum .bc-empty-state { margin-bottom:var(--bc-space-4,16px); }
	.bc-forum__icon-btn { background:none; border:0; font-size:1.4rem; line-height:1; cursor:pointer; color:var(--bc-text-muted); }
	.bc-forum__icon-btn:hover { color:var(--bc-error); }
	.bc-forum__link-btn { background:none; border:0; padding:0; cursor:pointer; color:var(--bc-text-muted); font:inherit; font-size:var(--bc-text-sm,.85rem); }
	.bc-forum__link-btn:hover { color:var(--bc-primary); }

	/* Mobile: the forum/topic row has no room for a fixed right-hand stats
	   column once the avatar + title share the same line — the title gets
	   squeezed into 2-3 cramped lines. Below 540px (same phone breakpoint
	   used across the dashboard shell), wrap the stats onto their own
	   full-width row underneath instead, laid out horizontally like the
	   tags row already does. */
	@media (max-width: 540px) {
		.bc-forum__row, .bc-forum__topic { flex-wrap: wrap; }
		.bc-forum__row-stats, .bc-forum__topic-stats {
			flex: 1 0 100%;
			flex-direction: row;
			align-items: center;
			gap: .6rem;
			margin-top: .3rem;
		}
	}
<?php bndc_inline_end( 'style' ); ?>
<?php bndc_inline_start(); ?>
/**
 * bndcForum() — Alpine component for the forum. Self-contained (no bundle
 * dependency); uses window.bndcToast when present. Pro features attach via the
 * `bc:forum:*` DOM events and the proTopicControls/proReplyControls slots.
 */
function bndcForum() {
	return {
		// Config (read from the root element data-* attributes in init()).
		restUrl: '',
		nonce: '',
		loggedIn: false,
		canManage: false,
		scoped: false,        // true when embedded for a single (group) forum
		scopedForumId: 0,

		// View state: 'forums' | 'forum' | 'topic'.
		view: 'forums',
		loading: false,
		saving: false,
		posting: false,
		formError: '',

		forums: [],
		topics: [],
		replies: [],
		currentForum: null,
		currentTopic: null,
		nextCursor: 0,
		topicSearch: '',

		// Emoji popovers (reply composer + new-topic modal).
		showReplyEmoji: false,
		showTopicEmoji: false,

		newForum: { name: '', description: '' },
		newTopic: { title: '', content: '' },
		newTopicMedia: [],
		newReply: '',
		newReplyMedia: [],
		showCreateForum: false,
		showCreateTopic: false,

		// Pro slots (HTML strings). Pro overrides these via bc:forum:ready event.
		proTopicComposer: '',
		proTopicControls: '',

		init() {
			const el = this.$el;
			this.restUrl   = el.dataset.rest;
			this.nonce     = el.dataset.nonce;
			this.loggedIn  = el.dataset.loggedIn === '1';
			this.canManage = el.dataset.canManage === '1';
			this.scopedForumId = parseInt(el.dataset.forumId || '0', 10);
			this.scoped = this.scopedForumId > 0;

			// Let the Pro module know the component is alive so it can inject
			// its UI and behaviour.
			document.dispatchEvent(new CustomEvent('bc:forum:ready', { detail: { forum: this } }));

			// Deep link / refresh restore: ?bndc_topic=123 opens that topic
			// directly (also used by global Search results), ?bndc_forum=45
			// opens that forum's topic list. Written back to the URL by
			// setForumUrl() so refreshing the page stays where you were,
			// instead of always bouncing back to the forum list.
			const params      = new URLSearchParams(window.location.search);
			const topicParam  = parseInt(params.get('bndc_topic') || '0', 10);
			const forumParam  = parseInt(params.get('bndc_forum') || '0', 10);

			if (topicParam > 0) {
				this.openTopicById(topicParam);
			} else if (this.scoped) {
				this.openScopedForum();
			} else if (forumParam > 0) {
				this.openForumById(forumParam);
			} else {
				this.loadForums();
			}
		},

		/**
		 * Reflect the open forum/topic in the URL via history.replaceState —
		 * no page reload, no extra history entries per click — so refreshing
		 * (or sharing/bookmarking the link) returns to the same place.
		 * Scoped (group-embedded) forums don't own the page URL, so this is
		 * a no-op there.
		 */
		setForumUrl({ forum = null, topic = null } = {}) {
			if (this.scoped) return;
			const url = new URL(window.location.href);
			url.searchParams.delete('bndc_forum');
			url.searchParams.delete('bndc_topic');
			if (topic) {
				url.searchParams.set('bndc_topic', topic);
			} else if (forum) {
				url.searchParams.set('bndc_forum', forum);
			}
			window.history.replaceState({}, '', url);
		},

		// Open a forum directly by id (used by the ?bndc_forum= deep link / refresh restore).
		async openForumById(id) {
			try {
				const json = await this.req('GET', `/forums/${id}`);
				this.openForum(json.data);
			} catch (e) {
				this.toast('error', e.message);
				this.view = 'forums';
				this.setForumUrl({}); // Bad/stale id in the URL — drop it so a reload doesn't just fail again.
				this.loadForums();
			}
		},

		// Open a topic directly by id (used by the ?bndc_topic= deep link).
		async openTopicById(id) {
			this.view = 'topic';
			this.currentTopic = null;
			this.replies = [];
			try {
				const json = await this.req('GET', `/topics/${id}`);
				this.currentTopic = json.data.topic;
				this.replies = json.data.replies || [];
				this.setForumUrl({ topic: id });
				document.dispatchEvent(new CustomEvent('bc:forum:topic-loaded', { detail: { forum: this, topic: this.currentTopic } }));
			} catch (e) {
				this.toast('error', e.message);
				this.view = 'forums';
				this.setForumUrl({}); // Bad/stale id in the URL — drop it so a reload doesn't just fail again.
				this.loadForums();
			}
		},

		// Boot straight into a single forum (group forum embed).
		async openScopedForum() {
			try {
				const json = await this.req('GET', `/forums/${this.scopedForumId}`);
				this.openForum(json.data);
			} catch (e) {
				this.toast('error', e.message);
				this.view = 'forum';
			}
		},

		// Pro overrides this; default renders nothing.
		proReplyControls() { return ''; },

		async req(method, path, body) {
			const opts = { method, headers: { 'X-WP-Nonce': this.nonce } };
			if (body) { opts.headers['Content-Type'] = 'application/json'; opts.body = JSON.stringify(body); }
			const res  = await fetch(`${this.restUrl}${path}`, opts);
			const json = await res.json().catch(() => ({}));
			if (!res.ok || json.success === false) {
				throw new Error(json.message || 'Request failed');
			}
			return json;
		},

		toast(type, msg) { if (window.bndcToast && window.bndcToast[type]) window.bndcToast[type](msg); },

		// ── Forums ──────────────────────────────────────────────
		async loadForums() {
			this.loading = true;
			try {
				const json = await this.req('GET', '/forums');
				this.forums = json.data || [];
			} catch (e) { this.toast('error', e.message); }
			finally { this.loading = false; }
		},

		goForums() {
			// In scoped (group) mode there is no site-wide list to return to.
			if (this.scoped) { this.view = 'forum'; this.currentTopic = null; return; }
			this.view = 'forums'; this.currentForum = null; this.currentTopic = null;
			this.setForumUrl({});
		},

		async createForum() {
			this.formError = '';
			if (!this.newForum.name.trim()) { this.formError = '<?php echo esc_js( __( 'Name is required.', 'bandhan-community' ) ); ?>'; return; }
			this.saving = true;
			try {
				const json = await this.req('POST', '/forums', this.newForum);
				this.forums.unshift(json.data);
				this.showCreateForum = false;
				this.newForum = { name: '', description: '' };
				this.toast('success', '<?php echo esc_js( __( 'Forum created!', 'bandhan-community' ) ); ?>');
			} catch (e) { this.formError = e.message; }
			finally { this.saving = false; }
		},

		// ── Topics ──────────────────────────────────────────────
		openForum(forum) {
			this.currentForum = forum;
			this.view = 'forum';
			this.setForumUrl({ forum: forum.id });
			this.reloadTopics();
		},

		reloadTopics() { this.topics = []; this.nextCursor = 0; this.loadMoreTopics(); },

		async loadMoreTopics() {
			if (!this.currentForum) return;
			this.loading = true;
			try {
				const params = new URLSearchParams({ per_page: 20, cursor: this.nextCursor || 0, search: this.topicSearch });
				const json = await this.req('GET', `/forums/${this.currentForum.id}/topics?${params}`);
				this.topics = this.topics.concat(json.data || []);
				this.nextCursor = json.meta ? json.meta.next_cursor : null;
			} catch (e) { this.toast('error', e.message); }
			finally { this.loading = false; }
		},

		/** Stage a file from the "Attach media" button (topic composer or reply box), max 4. */
		addTopicMedia(event) { this._stageMedia(this.newTopicMedia, event); },
		addReplyMedia(event) { this._stageMedia(this.newReplyMedia, event); },
		_stageMedia(list, event) {
			const file = event.target?.files?.[0];
			event.target.value = '';
			if (!file) return;
			if (list.length >= 4) {
				this.toast('warning', '<?php echo esc_js( __( 'You can attach up to 4 files.', 'bandhan-community' ) ); ?>');
				return;
			}
			const isImage = file.type.startsWith('image/');
			list.push({ file, isImage, url: isImage ? URL.createObjectURL(file) : '', ext: (file.name.split('.').pop() || '').toUpperCase() });
		},

		/** Upload every staged file, attaching each to the given topic/reply id. */
		async uploadForumMedia(files, paramName, contextId) {
			const uploaded = [];
			for (const f of files) {
				const form = new FormData();
				form.append('file', f.file);
				form.append(paramName, contextId);
				try {
					const res  = await fetch(`${this.restUrl}/media`, { method: 'POST', headers: { 'X-WP-Nonce': this.nonce }, body: form });
					const json = await res.json().catch(() => ({}));
					if (res.ok && json.success) { uploaded.push(json.data); }
					else { this.toast('error', json.message || '<?php echo esc_js( __( 'A file failed to attach.', 'bandhan-community' ) ); ?>'); }
				} catch (e) { this.toast('error', '<?php echo esc_js( __( 'A file failed to attach.', 'bandhan-community' ) ); ?>'); }
				if (f.url) URL.revokeObjectURL(f.url);
			}
			return uploaded;
		},

		async createTopic() {
			this.formError = '';
			const hasMedia = this.newTopicMedia.length > 0;
			if (!this.newTopic.title.trim() || (!this.newTopic.content.trim() && !hasMedia)) {
				this.formError = '<?php echo esc_js( __( 'Title and content are required.', 'bandhan-community' ) ); ?>'; return;
			}
			this.saving = true;
			try {
				// Pro may have added fields (e.g. tags) onto newTopic.
				const json = await this.req('POST', `/forums/${this.currentForum.id}/topics`, { ...this.newTopic, has_media: hasMedia });
				if (hasMedia) {
					json.data.media = await this.uploadForumMedia(this.newTopicMedia, 'topic_id', json.data.id);
				}
				this.topics.unshift(json.data);
				this.showCreateTopic = false;
				this.newTopic = { title: '', content: '' };
				this.newTopicMedia = [];
				this.toast('success', '<?php echo esc_js( __( 'Topic posted!', 'bandhan-community' ) ); ?>');
				this.openTopic(json.data);
			} catch (e) { this.formError = e.message; }
			finally { this.saving = false; }
		},

		// ── Single topic ────────────────────────────────────────
		async openTopic(topic) {
			this.view = 'topic';
			this.currentTopic = topic;
			this.replies = [];
			this.setForumUrl({ topic: topic.id });
			try {
				const json = await this.req('GET', `/topics/${topic.id}`);
				this.currentTopic = json.data.topic;
				this.replies = json.data.replies || [];
				document.dispatchEvent(new CustomEvent('bc:forum:topic-loaded', { detail: { forum: this, topic: this.currentTopic } }));
			} catch (e) { this.toast('error', e.message); }
		},

		async deleteTopic() {
			if (!confirm('<?php echo esc_js( __( 'Delete this topic and all its replies?', 'bandhan-community' ) ); ?>')) return;
			try {
				await this.req('DELETE', `/topics/${this.currentTopic.id}`);
				this.toast('info', '<?php echo esc_js( __( 'Topic deleted.', 'bandhan-community' ) ); ?>');
				this.openForum(this.currentForum);
			} catch (e) { this.toast('error', e.message); }
		},

		async postReply() {
			const hasMedia = this.newReplyMedia.length > 0;
			if (!this.newReply.trim() && !hasMedia) return;
			this.posting = true;
			try {
				const json = await this.req('POST', `/topics/${this.currentTopic.id}/replies`, { content: this.newReply, has_media: hasMedia });
				if (hasMedia) {
					json.data.media = await this.uploadForumMedia(this.newReplyMedia, 'reply_id', json.data.id);
				}
				this.replies.push(json.data);
				this.newReply = '';
				this.newReplyMedia = [];
				this.currentTopic.reply_count = (this.currentTopic.reply_count || 0) + 1;
				this.toast('success', '<?php echo esc_js( __( 'Reply posted!', 'bandhan-community' ) ); ?>');
			} catch (e) { this.toast('error', e.message); }
			finally { this.posting = false; }
		},

		async deleteReply(reply) {
			if (!confirm('<?php echo esc_js( __( 'Delete this reply?', 'bandhan-community' ) ); ?>')) return;
			try {
				await this.req('DELETE', `/replies/${reply.id}`);
				this.replies = this.replies.filter(r => r.id !== reply.id);
				this.currentTopic.reply_count = Math.max(0, (this.currentTopic.reply_count || 1) - 1);
				this.toast('info', '<?php echo esc_js( __( 'Reply deleted.', 'bandhan-community' ) ); ?>');
			} catch (e) { this.toast('error', e.message); }
		},
	};
}
window.bndcForum = bndcForum;
<?php bndc_inline_end( 'script' ); ?>
<?php // Emoji-picker web component — same locally-bundled copy the feed uses (no CDN, per WP.org guideline 8). ?>
<?php bndc_enqueue_emoji_picker(); ?>
