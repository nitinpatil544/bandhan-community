<?php
/**
 * Template: Messages / Direct Chat
 *
 * Override: {theme}/bandhan-community/messages/messages.php
 *
 * @package Bandhan Community
 */

if ( ! defined( 'ABSPATH' ) ) exit;

if ( ! is_user_logged_in() ) {
	echo '<div class="bc-wrap bc-login-prompt">';
	printf(
		'<a href="%s">%s</a>',
		esc_url( wp_login_url( get_permalink() ) ),
		esc_html__( 'Log in to view your messages.', 'bandhan-community' )
	);
	echo '</div>';
	return;
}

$bndc_uid      = bndc_current_user_id();
$bndc_rest_url = rest_url( BNDC_REST_NS );
$bndc_nonce    = wp_create_nonce( 'wp_rest' );
?>
<div class="bc-wrap" id="bc-messages-app"
	data-nonce="<?php echo esc_attr( $bndc_nonce ); ?>"
	data-rest-url="<?php echo esc_attr( esc_url( $bndc_rest_url ) ); ?>"
	data-user-id="<?php echo esc_attr( $bndc_uid ); ?>"
	x-data="bndcMessages()"
	x-init="init()">

	<a class="bc-skip-link" href="#bc-chat-area"><?php esc_html_e( 'Skip to chat', 'bandhan-community' ); ?></a>

	<div class="bc-messages-layout">

		<!-- ── Conversation list ─────────────────────────────── -->
		<aside class="bc-conversations" :class="{ show: ! activeCid }" aria-label="<?php esc_attr_e( 'Conversations', 'bandhan-community' ); ?>">

			<div class="bc-conversations__header">
				<h2 class="bc-conversations__title"><?php esc_html_e( 'Messages', 'bandhan-community' ); ?></h2>
				<button class="bc-btn bc-btn--icon bc-btn--ghost"
					title="<?php esc_attr_e( 'New message', 'bandhan-community' ); ?>"
					aria-label="<?php esc_attr_e( 'Start new conversation', 'bandhan-community' ); ?>"
					x-on:click="newMessageModal = true"><?php bndc_icon( 'pencil', '', 18 ); ?></button>
			</div>

			<!-- Inbox / Archived tabs (shown only when archiving is available) -->
			<div class="bc-conv-tabs" role="tablist" x-show="archiveEnabled" x-cloak
				aria-label="<?php esc_attr_e( 'Conversation folders', 'bandhan-community' ); ?>"
				x-on:keydown.arrow-right.prevent="setView( 'archived' )"
				x-on:keydown.arrow-left.prevent="setView( 'inbox' )">
				<button type="button" role="tab" class="bc-conv-tab" :class="{ 'is-active': view === 'inbox' }"
					:aria-selected="view === 'inbox' ? 'true' : 'false'" x-on:click="setView( 'inbox' )">
					<?php esc_html_e( 'Inbox', 'bandhan-community' ); ?>
				</button>
				<button type="button" role="tab" class="bc-conv-tab" :class="{ 'is-active': view === 'archived' }"
					:aria-selected="view === 'archived' ? 'true' : 'false'" x-on:click="setView( 'archived' )">
					<?php esc_html_e( 'Archived', 'bandhan-community' ); ?>
					<span class="bc-conv-tab__count" x-show="archivedCount > 0" x-text="archivedCount"></span>
				</button>
			</div>

			<div class="bc-conversations__search">
				<div class="bc-search-wrap">
					<span class="bc-search-icon" aria-hidden="true"><?php bndc_icon( 'search', '', 16 ); ?></span>
					<input type="search"
						class="bc-input bc-search-input bc-input--sm"
						placeholder="<?php esc_attr_e( 'Search conversations…', 'bandhan-community' ); ?>"
						x-model.debounce.300ms="searchQuery"
						aria-label="<?php esc_attr_e( 'Search conversations', 'bandhan-community' ); ?>">
				</div>
			</div>

			<!-- Bulk selection bar -->
			<div class="bc-bulkbar" x-show="conversations.length > 0" x-cloak
				:class="{ 'is-active': selectedConvs.length > 0 }">
				<label class="bc-bulkbar__all">
					<input type="checkbox" :checked="allConvSelected" x-on:change="toggleSelectAllConvs()">
					<span x-text="selectedConvs.length > 0 ? selectedConvs.length + ' <?php echo esc_js( __( 'selected', 'bandhan-community' ) ); ?>' : '<?php echo esc_js( __( 'Select all', 'bandhan-community' ) ); ?>'"></span>
				</label>
				<div class="bc-bulkbar__actions" x-show="selectedConvs.length > 0">
					<button class="bc-btn bc-btn--xs bc-btn--secondary" x-on:click="bulkMarkRead()" :disabled="bulkBusy">
						<?php bndc_icon( 'check', '', 14 ); ?> <?php esc_html_e( 'Mark read', 'bandhan-community' ); ?>
					</button>
					<button class="bc-btn bc-btn--xs bc-btn--secondary" x-show="archiveEnabled" x-cloak x-on:click="bulkArchive()" :disabled="bulkBusy">
						<span x-show="view !== 'archived'"><?php bndc_icon( 'archive', '', 14 ); ?> <?php esc_html_e( 'Archive', 'bandhan-community' ); ?></span>
						<span x-show="view === 'archived'" x-cloak><?php bndc_icon( 'inbox', '', 14 ); ?> <?php esc_html_e( 'Move to inbox', 'bandhan-community' ); ?></span>
					</button>
					<button class="bc-btn bc-btn--xs bc-btn--danger" x-on:click="bulkDeleteConvs()" :disabled="bulkBusy">
						<?php bndc_icon( 'trash', '', 14 ); ?> <?php esc_html_e( 'Delete', 'bandhan-community' ); ?>
					</button>
					<button class="bc-btn bc-btn--xs bc-btn--ghost" x-on:click="clearConvSelection()"><?php esc_html_e( 'Clear', 'bandhan-community' ); ?></button>
				</div>
			</div>

			<nav class="bc-conversations__list" role="list" aria-label="<?php esc_attr_e( 'Conversation list', 'bandhan-community' ); ?>">

				<!-- Skeleton loaders -->
				<template x-if="loadingConversations && conversations.length === 0">
					<div role="listitem">
						<?php for ( $bndc_i = 0; $bndc_i < 4; $bndc_i++ ) : ?>
						<div class="bc-conversation-item" aria-hidden="true">
							<div class="bc-skeleton bc-skeleton__avatar bc-avatar--md"></div>
							<div class="bc-skeleton__body">
								<div class="bc-skeleton bc-skeleton__line bc-skeleton__line--title"></div>
								<div class="bc-skeleton bc-skeleton__line bc-skeleton__line--short"></div>
							</div>
						</div>
						<?php endfor; ?>
					</div>
				</template>

				<!-- Conversations -->
				<template x-for="conv in filteredConversations" :key="conv.id">
					<div class="bc-conversation-item"
						:class="{ active: activeCid === conv.id, 'is-selected': isConvSelected(conv.id) }"
						role="listitem"
						tabindex="0"
						x-on:click="openConversation(conv)"
						x-on:keydown.enter="openConversation(conv)"
						:aria-selected="activeCid === conv.id"
						:aria-label="conv.title + (conv.unread_count > 0 ? ', ' + conv.unread_count + ' unread' : '')">

						<label class="bc-conversation-item__check" x-on:click.stop>
							<input type="checkbox" :checked="isConvSelected(conv.id)" x-on:change="toggleConv(conv.id)"
								:aria-label="'<?php echo esc_js( __( 'Select conversation', 'bandhan-community' ) ); ?>'">
						</label>

						<div class="bc-avatar-wrap">
							<img :src="conv.other_avatar || '<?php echo esc_js( get_avatar_url( $bndc_uid, ['size' => 40] ) ); ?>'"
								:alt="conv.title"
								class="bc-avatar bc-avatar--md"
								loading="lazy" width="40" height="40">
						</div>

						<div class="bc-conversation-item__content">
							<div class="bc-conversation-item__name" x-text="conv.title"></div>
							<div class="bc-conversation-item__preview" x-text="conv.last_preview || '<?php esc_html_e( 'Start a conversation', 'bandhan-community' ); ?>'"></div>
						</div>

						<!-- Time + badge -->
						<div class="bc-conversation-item__meta">
							<span class="bc-conversation-item__time" x-text="timeAgo(conv.last_activity_at)"></span>
							<div class="bc-conversation-item__badge" x-show="conv.unread_count > 0" x-text="conv.unread_count" :aria-label="conv.unread_count + ' unread'"></div>
						</div>

						<!-- Trash icon (appears on hover, opens confirm modal) -->
						<div class="bc-conv-actions" x-on:click.stop>
							<button class="bc-conv-delete-btn bc-conv-archive-btn"
								x-show="archiveEnabled" x-cloak
								x-on:click.stop="view === 'archived' ? unarchiveConversation( conv ) : archiveConversation( conv )"
								:aria-label="view === 'archived' ? '<?php echo esc_js( __( 'Move to inbox', 'bandhan-community' ) ); ?>' : '<?php echo esc_js( __( 'Archive conversation', 'bandhan-community' ) ); ?>'">
								<span x-show="view !== 'archived'"><?php bndc_icon( 'archive', '', 14 ); ?></span>
								<span x-show="view === 'archived'" x-cloak><?php bndc_icon( 'inbox', '', 14 ); ?></span>
							</button>
							<button class="bc-conv-delete-btn"
								x-on:click.stop="deletingCid = conv.id"
								title="<?php esc_attr_e( 'Delete conversation', 'bandhan-community' ); ?>"
								aria-label="<?php esc_attr_e( 'Delete conversation', 'bandhan-community' ); ?>">
								<?php bndc_icon( 'trash', '', 14 ); ?>
							</button>
						</div>
					</div>
				</template>

				<!-- Empty state -->
				<!-- Empty state: Archived -->
				<template x-if="! loadingConversations && conversations.length === 0 && view === 'archived'">
					<div class="bc-empty-state bc-empty-state--flat" role="listitem">
						<div class="bc-empty-state__icon" aria-hidden="true"><?php bndc_icon( 'archive', '', 40 ); ?></div>
						<h3><?php esc_html_e( 'No archived conversations', 'bandhan-community' ); ?></h3>
						<p><?php esc_html_e( 'Archived conversations are kept here. Use the archive button on a conversation to move it out of your inbox.', 'bandhan-community' ); ?></p>
					</div>
				</template>

				<template x-if="! loadingConversations && conversations.length === 0 && view === 'inbox'">
					<div class="bc-empty-state bc-empty-state--flat" role="listitem">
						<div class="bc-empty-state__icon" aria-hidden="true"><?php bndc_icon( 'comment', '', 40 ); ?></div>
						<h3><?php esc_html_e( 'No messages yet', 'bandhan-community' ); ?></h3>
						<p><?php esc_html_e( 'Start a conversation by clicking the pencil icon above.', 'bandhan-community' ); ?></p>
					<p x-show="archiveEnabled && archivedCount > 0" x-cloak>
						<button type="button" class="bc-btn bc-btn--ghost bc-btn--xs" x-on:click="setView( 'archived' )"><?php esc_html_e( 'View archived conversations', 'bandhan-community' ); ?></button>
					</p>
					</div>
				</template>
			</nav>
		</aside>

		<!-- ── Chat area ─────────────────────────────────────── -->
		<section class="bc-chat" :class="{ show: activeCid }" id="bc-chat-area" aria-label="<?php esc_attr_e( 'Chat area', 'bandhan-community' ); ?>">

			<!-- No conversation selected -->
			<template x-if="! activeCid">
				<div class="bc-chat--empty" aria-label="<?php esc_attr_e( 'No conversation selected', 'bandhan-community' ); ?>">
					<div aria-hidden="true" style="color:var(--bc-text-muted)"><?php bndc_icon( 'comment', '', 56 ); ?></div>
					<h3 style="margin:0;font-size:var(--bc-text-lg);color:var(--bc-text)"><?php esc_html_e( 'Select a conversation', 'bandhan-community' ); ?></h3>
					<p style="margin:0;font-size:var(--bc-text-sm);color:var(--bc-text-muted)"><?php esc_html_e( 'Choose a conversation from the left or start a new one.', 'bandhan-community' ); ?></p>
					<button class="bc-btn bc-btn--primary bc-btn--sm" x-on:click="newMessageModal = true">
						<?php bndc_icon( 'pencil', '', 16 ); ?> <?php esc_html_e( 'New message', 'bandhan-community' ); ?>
					</button>
				</div>
			</template>

			<!-- Active conversation -->
			<template x-if="activeCid">
				<div style="display:flex;flex-direction:column;height:100%">
					<!-- Chat header -->
					<header class="bc-chat__header">
						<button class="bc-btn bc-btn--icon bc-btn--ghost bc-mobile-back"
							x-on:click="closeConversation()"
							aria-label="<?php esc_attr_e( 'Back to conversations', 'bandhan-community' ); ?>"><?php bndc_icon( 'arrow-right', '', 18 ); ?><span class="bc-sr-only"><?php esc_html_e( 'Back', 'bandhan-community' ); ?></span></button>
						<div class="bc-avatar-wrap">
							<img :src="activeConv?.other_avatar" :alt="activeConv?.title"
								class="bc-avatar bc-avatar--md" loading="lazy" width="40" height="40">
						</div>
						<div class="bc-chat__recipient-name" x-text="activeConv?.title"></div>
						<button type="button" class="bc-btn bc-btn--icon bc-btn--ghost bc-chat__archive"
							x-show="archiveEnabled" x-cloak
							x-on:click="activeConv?.is_archived ? unarchiveConversation( activeConv ) : archiveConversation( activeConv )"
							:title="activeConv?.is_archived ? '<?php echo esc_js( __( 'Move to inbox', 'bandhan-community' ) ); ?>' : '<?php echo esc_js( __( 'Archive conversation', 'bandhan-community' ) ); ?>'"
							:aria-label="activeConv?.is_archived ? '<?php echo esc_js( __( 'Move to inbox', 'bandhan-community' ) ); ?>' : '<?php echo esc_js( __( 'Archive conversation', 'bandhan-community' ) ); ?>'">
							<span x-show="! activeConv?.is_archived"><?php bndc_icon( 'archive', '', 18 ); ?></span>
							<span x-show="activeConv?.is_archived" x-cloak><?php bndc_icon( 'inbox', '', 18 ); ?></span>
						</button>
					</header>

					<!-- Archived notice -->
					<div class="bc-archived-banner" x-show="activeConv?.is_archived" x-cloak role="status">
						<span><?php esc_html_e( 'This conversation is archived. Sending a message moves it back to your inbox.', 'bandhan-community' ); ?></span>
						<button type="button" class="bc-btn bc-btn--xs bc-btn--secondary" x-on:click="unarchiveConversation( activeConv )"><?php esc_html_e( 'Move to inbox', 'bandhan-community' ); ?></button>
					</div>

					<!-- Messages -->
					<div class="bc-chat__messages"
						x-ref="messagesScroll"
						role="log"
						aria-label="<?php esc_attr_e( 'Chat messages', 'bandhan-community' ); ?>"
						aria-live="polite">

						<!-- Load more trigger -->
						<div x-intersect.once="loadMoreMessages()" x-show="msgCursor && ! loadingMessages" aria-hidden="true"></div>

						<!-- Skeleton loaders -->
						<template x-if="loadingMessages && messages.length === 0">
							<div aria-hidden="true">
								<?php for ( $bndc_i = 0; $bndc_i < 3; $bndc_i++ ) : ?>
								<div class="bc-message bc-message--theirs">
									<div class="bc-skeleton bc-skeleton__avatar bc-avatar--sm"></div>
									<div class="bc-skeleton bc-skeleton__line" style="width:160px;height:36px;border-radius:var(--bc-radius-lg)"></div>
								</div>
								<div class="bc-message bc-message--mine">
									<div class="bc-skeleton bc-skeleton__line" style="width:120px;height:36px;border-radius:var(--bc-radius-lg)"></div>
								</div>
								<?php endfor; ?>
							</div>
						</template>

						<!-- Message list -->
						<template x-for="(msg, idx) in messages" :key="msg.id">
							<div>
								<!-- Date separator -->
								<template x-if="shouldShowDate(messages, idx)">
									<div class="bc-message-separator" role="separator" :aria-label="formatDate(msg.created_at)">
										<span x-text="formatDate(msg.created_at)"></span>
									</div>
								</template>

								<div class="bc-message"
									:class="msg.is_mine ? 'bc-message--mine' : 'bc-message--theirs'"
									:aria-label="(msg.is_mine ? '<?php esc_html_e( 'You', 'bandhan-community' ); ?>' : msg.sender_name) + ': ' + msg.content">

									<img x-show="! msg.is_mine"
										:src="msg.sender_avatar" :alt="msg.sender_name"
										class="bc-avatar bc-avatar--sm" loading="lazy" width="32" height="32">

									<div class="bc-message__bubble" x-show="msg.content" x-text="msg.content"></div>
									<template x-if="(msg.media || []).length > 0">
										<div class="bc-comment-media">
											<template x-for="m in msg.media" :key="m.id">
												<a :href="m.url" target="_blank" rel="noopener noreferrer" class="bc-comment-media__item"
													data-broken-label="<?php esc_attr_e( 'Image unavailable', 'bandhan-community' ); ?>">
													<img x-show="m.type === 'photo' || m.type === 'gif'" :src="m.thumbnail_url || m.url" :alt="m.alt_text || ''" loading="lazy"
														x-on:error="$el.closest( '.bc-comment-media__item' ).classList.add( 'is-broken' )">
													<video x-show="m.type === 'video'" :src="m.url + '#t=0.1'" preload="metadata" muted playsinline></video>
													<span x-show="m.type === 'document'" class="bc-comment-media__doc" x-text="(m.alt_text || 'File')"></span>
												</a>
											</template>
										</div>
									</template>
									<time class="bc-message__time" :datetime="msg.created_at" x-text="formatTime(msg.created_at)"></time>
								</div>
							</div>
						</template>

						<!-- Typing indicator -->
						<template x-if="partnerTyping">
							<div class="bc-message bc-message--theirs" aria-live="polite" aria-label="<?php esc_html_e( 'Partner is typing', 'bandhan-community' ); ?>">
								<div class="bc-typing-indicator">
									<div class="bc-typing-dot"></div>
									<div class="bc-typing-dot"></div>
									<div class="bc-typing-dot"></div>
								</div>
							</div>
						</template>
					</div>

					<!-- Input area -->
					<div class="bc-chat__input-wrap">
						<template x-if="newMessageMedia.length > 0">
							<div class="bc-comment-media-preview" style="padding-left:0">
								<template x-for="(f, idx) in newMessageMedia" :key="idx">
									<div class="bc-comment-media-preview__chip">
										<img x-show="f.isImage" :src="f.url" alt="">
										<span x-show="! f.isImage" class="bc-comment-media-preview__ext" x-text="f.ext"></span>
										<button type="button" class="bc-comment-media-preview__remove" x-on:click="newMessageMedia.splice(idx, 1)">&times;</button>
									</div>
								</template>
							</div>
						</template>
						<div class="bc-chat__input-area">
							<button type="button" class="bc-comment-composer__attach"
								x-on:click="$refs.msgFile.click()"
								:disabled="newMessageMedia.length >= 4"
								title="<?php esc_attr_e( 'Attach a photo, video, or file', 'bandhan-community' ); ?>"
								aria-label="<?php esc_attr_e( 'Attach media', 'bandhan-community' ); ?>">
								<?php bndc_icon( 'paperclip', '', 18 ); ?>
							</button>
							<input type="file" class="bc-sr-only" x-ref="msgFile"
								accept="<?php echo esc_attr( bndc_media_accept_attr() ); ?>"
								x-on:change="addMessageMedia($event)">
							<div class="bc-emoji-wrap" x-on:click.outside="showEmoji = false">
								<button type="button" class="bc-comment-composer__attach"
									x-on:click="showEmoji = ! showEmoji"
									:aria-expanded="showEmoji ? 'true' : 'false'"
									title="<?php esc_attr_e( 'Add emoji', 'bandhan-community' ); ?>"
									aria-label="<?php esc_attr_e( 'Add emoji', 'bandhan-community' ); ?>">
									<span class="bc-emoji-btn__face" aria-hidden="true">&#128578;</span>
								</button>
								<div class="bc-emoji-pop" x-show="showEmoji" x-cloak x-transition.opacity aria-label="<?php esc_attr_e( 'Emoji', 'bandhan-community' ); ?>">
									<emoji-picker class="bc-emoji-picker light" data-source="<?php echo esc_attr( BNDC_PLUGIN_URL . 'public/assets/vendor/emoji-picker-element/data.json' ); ?>" x-on:emoji-click="newMessage += $event.detail.unicode"></emoji-picker>
								</div>
							</div>
							<textarea
								class="bc-textarea bc-chat__input"
								x-model="newMessage"
								x-on:keydown.enter.prevent="if(! $event.shiftKey) sendMessage()"
								x-on:input="handleTyping()"
								placeholder="<?php esc_attr_e( 'Type a message…', 'bandhan-community' ); ?>"
								title="<?php esc_attr_e( 'Enter to send, Shift+Enter for a new line', 'bandhan-community' ); ?>"
								rows="1"
								aria-label="<?php esc_attr_e( 'Message input', 'bandhan-community' ); ?>"
								:disabled="sending"></textarea>
							<button class="bc-btn bc-btn--primary bc-btn--icon"
								x-on:click="sendMessage()"
								:disabled="(! newMessage.trim() && ! newMessageMedia.length) || sending"
								aria-label="<?php esc_attr_e( 'Send message', 'bandhan-community' ); ?>">
								<span x-show="! sending"><?php bndc_icon( 'send', '', 18 ); ?></span>
								<span x-show="sending" class="bc-spinner bc-spinner--sm" role="status">
									<span class="bc-sr-only"><?php esc_html_e( 'Sending…', 'bandhan-community' ); ?></span>
								</span>
							</button>
						</div>
					</div>
				</div>
			</template>
		</section>
	</div>

	<!-- ── Delete Conversation Modal ────────────────────────────── -->
	<template x-if="deletingCid !== null">
		<div class="bc-overlay" x-on:click.self="deletingCid = null" role="dialog" aria-modal="true" aria-labelledby="bc-delete-conv-title">
			<div class="bc-modal bc-modal--sm">
				<div class="bc-modal__header">
					<h3 class="bc-modal__title" id="bc-delete-conv-title">
						<?php bndc_icon( 'trash', '', 18 ); ?>
						<?php esc_html_e( 'Delete conversation', 'bandhan-community' ); ?>
					</h3>
					<button class="bc-modal__close" x-on:click="deletingCid = null" aria-label="<?php esc_attr_e( 'Close', 'bandhan-community' ); ?>"><?php bndc_icon( 'x', '', 18 ); ?></button>
				</div>
				<div class="bc-modal__body">
					<p class="bc-delete-conv-modal__msg">
						<?php esc_html_e( 'This conversation will be permanently deleted from your inbox. The other person will still be able to see it.', 'bandhan-community' ); ?>
					</p>
				</div>
				<div class="bc-modal__footer">
					<button class="bc-btn bc-btn--secondary" x-on:click="deletingCid = null" :disabled="deleteConvBusy">
						<?php esc_html_e( 'Cancel', 'bandhan-community' ); ?>
					</button>
					<button class="bc-btn bc-btn--danger" x-on:click="deleteConversation(deletingCid)" :disabled="deleteConvBusy">
						<span x-show="! deleteConvBusy"><?php bndc_icon( 'trash', '', 14 ); ?> <?php esc_html_e( 'Delete', 'bandhan-community' ); ?></span>
						<span x-show="deleteConvBusy" class="bc-spinner bc-spinner--sm" role="status">
							<span class="bc-sr-only"><?php esc_html_e( 'Deleting…', 'bandhan-community' ); ?></span>
						</span>
					</button>
				</div>
			</div>
		</div>
	</template>

	<!-- ── New Message Modal ──────────────────────────────────── -->
	<template x-if="newMessageModal">
		<div class="bc-overlay" x-on:click.self="newMessageModal = false" role="dialog" aria-modal="true" aria-labelledby="bc-new-msg-title">
			<div class="bc-modal">
				<div class="bc-modal__header">
					<h3 class="bc-modal__title" id="bc-new-msg-title"><?php esc_html_e( 'New Message', 'bandhan-community' ); ?></h3>
					<button class="bc-modal__close" x-on:click="newMessageModal = false" aria-label="<?php esc_attr_e( 'Close', 'bandhan-community' ); ?>"><?php bndc_icon( 'x', '', 18 ); ?></button>
				</div>
				<div class="bc-modal__body">
					<div class="bc-form-group">
						<label class="bc-label" for="bc-recipient-search"><?php esc_html_e( 'To', 'bandhan-community' ); ?></label>
						<div class="bc-search-wrap">
							<span class="bc-search-icon" aria-hidden="true"><?php bndc_icon( 'search', '', 16 ); ?></span>
							<input type="search" id="bc-recipient-search"
								class="bc-input bc-search-input"
								placeholder="<?php esc_attr_e( 'Search members…', 'bandhan-community' ); ?>"
								x-model.debounce.300ms="recipientSearch"
								x-on:input="searchRecipients()"
								autocomplete="off"
								aria-label="<?php esc_attr_e( 'Search for a recipient', 'bandhan-community' ); ?>">

							<div class="bc-search-results" x-show="recipientResults.length > 0" role="listbox">
								<template x-for="user in recipientResults" :key="user.user_id">
									<div class="bc-search-result" role="option" tabindex="0"
										x-on:click="selectRecipient(user)"
										x-on:keydown.enter="selectRecipient(user)">
										<img :src="user.avatar_url" :alt="user.name"
											class="bc-avatar bc-avatar--sm" loading="lazy" width="32" height="32">
										<div class="bc-search-result__info">
											<div class="bc-search-result__name" x-text="user.name"></div>
											<div class="bc-search-result__sub" x-text="'@' + user.username"></div>
										</div>
									</div>
								</template>
							</div>
						</div>
						<div x-show="selectedRecipient" style="display:flex;align-items:center;gap:var(--bc-space-2);margin-top:var(--bc-space-2)">
							<div class="bc-badge bc-badge--primary" x-text="selectedRecipient?.name"></div>
							<button class="bc-btn bc-btn--ghost bc-btn--xs" x-on:click="selectedRecipient = null" aria-label="<?php esc_attr_e( 'Remove', 'bandhan-community' ); ?>"><?php bndc_icon( 'x', '', 14 ); ?></button>
						</div>
					</div>
					<div class="bc-form-group">
						<label class="bc-label" for="bc-first-message"><?php esc_html_e( 'Message', 'bandhan-community' ); ?></label>
						<textarea id="bc-first-message"
							class="bc-textarea"
							x-model="firstMessage"
							rows="4"
							placeholder="<?php esc_attr_e( 'Write your message…', 'bandhan-community' ); ?>"
							:disabled="! selectedRecipient"></textarea>
						<div class="bc-emoji-wrap" style="margin-top:var(--bc-space-2)" x-on:click.outside="showFirstEmoji = false">
							<button type="button" class="bc-btn bc-btn--secondary bc-btn--sm"
								x-on:click="showFirstEmoji = ! showFirstEmoji"
								:aria-expanded="showFirstEmoji ? 'true' : 'false'"
								title="<?php esc_attr_e( 'Add emoji', 'bandhan-community' ); ?>" aria-label="<?php esc_attr_e( 'Add emoji', 'bandhan-community' ); ?>">
								<span class="bc-emoji-btn__face" aria-hidden="true">&#128578;</span>
							</button>
							<div class="bc-emoji-pop" x-show="showFirstEmoji" x-cloak x-transition.opacity aria-label="<?php esc_attr_e( 'Emoji', 'bandhan-community' ); ?>">
								<emoji-picker class="bc-emoji-picker light" data-source="<?php echo esc_attr( BNDC_PLUGIN_URL . 'public/assets/vendor/emoji-picker-element/data.json' ); ?>" x-on:emoji-click="firstMessage += $event.detail.unicode"></emoji-picker>
							</div>
						</div>
					</div>
				</div>
				<div class="bc-modal__footer">
					<button class="bc-btn bc-btn--secondary" x-on:click="newMessageModal = false"><?php esc_html_e( 'Cancel', 'bandhan-community' ); ?></button>
					<button class="bc-btn bc-btn--primary"
						x-on:click="startNewConversation()"
						:disabled="! selectedRecipient || ! firstMessage.trim() || sending">
						<?php esc_html_e( 'Send', 'bandhan-community' ); ?>
					</button>
				</div>
			</div>
		</div>
	</template>
</div>

<?php bndc_inline_start(); ?>
function bndcMessages() {
	return {
		conversations:        [],
		filteredConversations:[],
		messages:             [],
		loadingConversations: false,
		loadingMessages:      false,
		activeCid:            null,
		activeConv:           null,
		newMessage:           '',
		newMessageMedia:      [],
		showEmoji:            false,  // chat composer emoji popover
		showFirstEmoji:       false,  // new-conversation modal emoji popover
		sending:              false,
		msgCursor:            0,
		searchQuery:          '',
		newMessageModal:      false,
		recipientSearch:      '',
		recipientResults:     [],
		selectedRecipient:    null,
		firstMessage:         '',
		partnerTyping:        false,
		selectedConvs:        [],
		bulkBusy:             false,
		deletingCid:          null,   // conv.id currently showing delete confirm
		deleteConvBusy:       false,
		view:                 'inbox',  // 'inbox' | 'archived'
		archiveEnabled:       false,    // set from the API (false until the first list loads)
		archivedCount:        0,
		archiveBusy:          false,
		_listSeq:             0,        // bumped on every local change so stale in-flight list loads are ignored
		userId:               <?php echo (int) $bndc_uid; ?>,
		restUrl:              '<?php echo esc_js( rest_url( BNDC_REST_NS ) ); ?>',
		nonce:                '<?php echo esc_js( wp_create_nonce( 'wp_rest' ) ); ?>',
		adminUrl:             '<?php echo esc_js( admin_url( 'admin-ajax.php' ) ); ?>',

		get allConvSelected() {
			return this.filteredConversations.length > 0 && this.selectedConvs.length === this.filteredConversations.length;
		},
		isConvSelected( id ) { return this.selectedConvs.includes( id ); },
		toggleConv( id ) {
			const i = this.selectedConvs.indexOf( id );
			if ( i === -1 ) this.selectedConvs.push( id );
			else this.selectedConvs.splice( i, 1 );
		},
		toggleSelectAllConvs() {
			this.selectedConvs = this.allConvSelected ? [] : this.filteredConversations.map( c => c.id );
		},
		clearConvSelection() { this.selectedConvs = []; },

		async bulkMarkRead() {
			if ( ! this.selectedConvs.length || this.bulkBusy ) return;
			this.bulkBusy = true;
			const ids = [ ...this.selectedConvs ];
			try {
				await Promise.all( ids.map( id =>
					fetch( `${this.restUrl}/messages/${id}/read`, { method: 'PUT', headers: { 'X-WP-Nonce': this.nonce } } )
				) );
				this.conversations.forEach( c => { if ( ids.includes( c.id ) ) c.unread_count = 0; } );
				this.clearConvSelection();
			} catch(e) {} finally { this.bulkBusy = false; }
		},

		async setView( view ) {
			if ( this.view === view ) return;
			this.view = view;
			this._listSeq++;
			this.clearConvSelection();
			this.conversations         = [];
			this.filteredConversations = [];
			await this.loadConversations();
			this.loadingConversations = false;
		},

		/** Archive one conversation (private to this member). Optimistic, rolls back on failure. */
		async archiveConversation( conv ) {
			if ( ! conv || this.archiveBusy ) return;
			this.archiveBusy = true;
			this._listSeq++;
			const snapshot  = [ ...this.conversations ];
			const wasActive = this.activeCid === conv.id;
			this.conversations = this.conversations.filter( c => c.id !== conv.id );
			this.filterConversations();
			this.selectedConvs = this.selectedConvs.filter( id => id !== conv.id );
			try {
				const r    = await fetch( `${this.restUrl}/messages/${conv.id}/archive`, { method: 'PUT', headers: { 'X-WP-Nonce': this.nonce } } );
				const json = await r.json().catch( () => ( {} ) );
				if ( ! r.ok || ! json.success ) throw new Error( json.message || '' );
				conv.is_archived   = true;
				this.archivedCount = json.meta?.archived_count ?? this.archivedCount + 1;
				if ( wasActive ) this.closeConversation();
				window.bndcToast?.success( '<?php echo esc_js( __( 'Conversation archived', 'bandhan-community' ) ); ?>' );
			} catch ( e ) {
				this.conversations = snapshot;
				this.filterConversations();
				window.bndcToast?.error( e.message || '<?php echo esc_js( __( 'Could not archive the conversation. Please try again.', 'bandhan-community' ) ); ?>' );
			} finally { this.archiveBusy = false; }
		},

		/** Move one conversation back to the inbox. */
		async unarchiveConversation( conv ) {
			if ( ! conv || this.archiveBusy ) return;
			this.archiveBusy = true;
			this._listSeq++;
			const snapshot = [ ...this.conversations ];
			if ( this.view === 'archived' ) {
				this.conversations = this.conversations.filter( c => c.id !== conv.id );
				this.filterConversations();
			}
			this.selectedConvs = this.selectedConvs.filter( id => id !== conv.id );
			try {
				const r    = await fetch( `${this.restUrl}/messages/${conv.id}/unarchive`, { method: 'PUT', headers: { 'X-WP-Nonce': this.nonce } } );
				const json = await r.json().catch( () => ( {} ) );
				if ( ! r.ok || ! json.success ) throw new Error( json.message || '' );
				conv.is_archived   = false;
				this.archivedCount = json.meta?.archived_count ?? Math.max( 0, this.archivedCount - 1 );
				window.bndcToast?.success( '<?php echo esc_js( __( 'Moved to your inbox', 'bandhan-community' ) ); ?>' );
			} catch ( e ) {
				this.conversations = snapshot;
				this.filterConversations();
				window.bndcToast?.error( e.message || '<?php echo esc_js( __( 'Could not move the conversation. Please try again.', 'bandhan-community' ) ); ?>' );
			} finally { this.archiveBusy = false; }
		},

		/** Archive (inbox view) or move to inbox (archived view) for all selected conversations. */
		async bulkArchive() {
			if ( ! this.selectedConvs.length || this.bulkBusy ) return;
			this.bulkBusy = true;
			this._listSeq++;
			const ids    = [ ...this.selectedConvs ];
			const action = this.view === 'archived' ? 'unarchive' : 'archive';
			try {
				const results = await Promise.all( ids.map( async id => {
					try {
						const r    = await fetch( `${this.restUrl}/messages/${id}/${action}`, { method: 'PUT', headers: { 'X-WP-Nonce': this.nonce } } );
						const json = await r.json().catch( () => ( {} ) );
						return ( r.ok && json.success ) ? id : null;
					} catch ( e ) { return null; }
				} ) );
				const done   = results.filter( id => id !== null );
				const failed = ids.length - done.length;
				this.conversations = this.conversations.filter( c => ! done.includes( c.id ) );
				this.filterConversations();
				if ( this.activeConv && done.includes( this.activeConv.id ) ) {
					this.activeConv.is_archived = ( 'archive' === action );
					if ( 'archive' === action ) this.closeConversation();
				}
				this.selectedConvs = ids.filter( id => ! done.includes( id ) );
				if ( failed ) {
					window.bndcToast?.error( '<?php echo esc_js( __( 'Some conversations could not be updated.', 'bandhan-community' ) ); ?>' );
				} else {
					window.bndcToast?.success( 'archive' === action
						? '<?php echo esc_js( __( 'Conversations archived', 'bandhan-community' ) ); ?>'
						: '<?php echo esc_js( __( 'Moved to your inbox', 'bandhan-community' ) ); ?>' );
				}
				await this.loadConversations( true );   // refresh the Archived count
			} finally { this.bulkBusy = false; }
		},

		async deleteConversation( convId ) {
			if ( this.deleteConvBusy ) return;
			this.deleteConvBusy = true;
			try {
				const r    = await fetch( `${this.restUrl}/messages/${convId}`, { method: 'DELETE', headers: { 'X-WP-Nonce': this.nonce } } );
				const json = await r.json();
				if ( json.success ) {
					this._listSeq++;
					if ( this.view === 'archived' ) this.archivedCount = Math.max( 0, this.archivedCount - 1 );
					this.conversations = this.conversations.filter( c => c.id !== convId );
					this.filterConversations();
					if ( this.activeCid === convId ) {
						this.closeConversation();
					}
					this.deletingCid = null;
				}
			} catch(e) {} finally { this.deleteConvBusy = false; }
		},

		async bulkDeleteConvs() {
			if ( ! this.selectedConvs.length || this.bulkBusy ) return;
			this.bulkBusy = true;
			const ids = [ ...this.selectedConvs ];
			try {
				await Promise.all( ids.map( id =>
					fetch( `${this.restUrl}/messages/${id}`, { method: 'DELETE', headers: { 'X-WP-Nonce': this.nonce } } )
				) );
				this._listSeq++;
				if ( this.view === 'archived' ) this.archivedCount = Math.max( 0, this.archivedCount - ids.length );
				this.conversations = this.conversations.filter( c => ! ids.includes( c.id ) );
				this.filterConversations();
				if ( ids.includes( this.activeCid ) ) {
					this.closeConversation();
				}
				this.clearConvSelection();
			} catch(e) {} finally { this.bulkBusy = false; }
		},

		async init() {
			await this.loadConversations();
			this.filterConversations();
			// Deep-link: open a specific conversation from ?conversation=ID.
			const _cid = parseInt( new URLSearchParams( window.location.search ).get( 'conversation' ) || '0', 10 );
			if ( _cid ) {
				let _conv = this.conversations.find( c => c.id === _cid );
			// Not in the inbox: it may be archived (e.g. an old link or email).
			if ( ! _conv && this.archiveEnabled && this.archivedCount > 0 ) {
				await this.setView( 'archived' );
				_conv = this.conversations.find( c => c.id === _cid );
				if ( ! _conv ) await this.setView( 'inbox' );
			}
				if ( _conv ) this.openConversation( _conv );
			}
			// Poll for new messages every 8s.
			setInterval( () => {
				this.loadConversations( true );
				if ( this.activeCid ) this.pollMessages();
			}, 8000 );
		},

		async loadConversations( silent = false ) {
			const seq    = ++this._listSeq;
			const status = this.view;
			if ( ! silent ) this.loadingConversations = true;
			try {
				const r    = await fetch( `${this.restUrl}/messages?per_page=20&status=${status}`, { headers: { 'X-WP-Nonce': this.nonce } } );
				const json = await r.json();
				if ( seq !== this._listSeq ) return;   // a newer load or a local change made this result stale
				if ( json.success ) {
					this.conversations   = json.data;
					this.archiveEnabled  = !! json.meta?.archive_enabled;
					this.archivedCount   = json.meta?.archived_count ?? 0;
				}
				this.filterConversations();
			} catch(e) {} finally { if ( seq === this._listSeq ) this.loadingConversations = false; }
		},

		filterConversations() {
			const q = this.searchQuery.toLowerCase();
			this.filteredConversations = q
				? this.conversations.filter( c => c.title.toLowerCase().includes(q) )
				: this.conversations;
		},

		async openConversation( conv ) {
			this.activeCid  = conv.id;
			this.activeConv = conv;
			this.messages   = [];
			this.msgCursor  = 0;
			this.setConversationUrl( conv.id );
			await this.loadMessages();
			// Mark as read.
			fetch( `${this.restUrl}/messages/${conv.id}/read`, { method: 'PUT', headers: { 'X-WP-Nonce': this.nonce } } );
			conv.unread_count = 0;
			this.$nextTick( () => { this.scrollToBottom(); } );
		},

		/** Close the active conversation and clear its id from state + URL. */
		closeConversation() {
			this.activeCid  = null;
			this.activeConv = null;
			this.messages   = [];
			this.setConversationUrl( null );
		},

		/**
		 * Reflect the open conversation in the URL (?conversation=ID) via
		 * history.replaceState — no page reload, no extra history entries per
		 * click — so refreshing the page (or sharing/bookmarking the link)
		 * returns to the same conversation instead of the conversation list.
		 */
		setConversationUrl( conversationId ) {
			const url = new URL( window.location.href );
			if ( conversationId ) {
				url.searchParams.set( 'conversation', conversationId );
			} else {
				url.searchParams.delete( 'conversation' );
			}
			window.history.replaceState( {}, '', url );
		},

		async loadMessages( append = false ) {
			if ( this.loadingMessages ) return;
			this.loadingMessages = true;
			try {
				const params = new URLSearchParams({ per_page: 30 });
				if ( this.msgCursor ) params.append( 'cursor', this.msgCursor );
				const r    = await fetch( bndcRest( this.restUrl, `/messages/${this.activeCid}`, `${params}` ), { headers: { 'X-WP-Nonce': this.nonce } } );
				const json = await r.json();
				if ( json.success ) {
					this.messages   = append ? [ ...json.data, ...this.messages ] : json.data;
					this.msgCursor  = json.meta?.next_cursor ?? null;
				}
			} catch(e) {} finally { this.loadingMessages = false; }
		},

		async loadMoreMessages() { if ( this.msgCursor ) await this.loadMessages( true ); },

		async pollMessages() {
			if ( ! this.activeCid ) return;
			try {
				const r    = await fetch( bndcRest( this.restUrl, `/messages/${this.activeCid}`, `per_page=5` ), { headers: { 'X-WP-Nonce': this.nonce } } );
				const json = await r.json();
				if ( json.success ) {
					const newIds   = new Set( this.messages.map( m => m.id ) );
					const newMsgs  = json.data.filter( m => ! newIds.has( m.id ) );
					if ( newMsgs.length ) {
						this.messages = [ ...this.messages, ...newMsgs ];
						this.$nextTick( () => { this.scrollToBottom(); } );
					}
				}
			} catch(e) {}
		},

		/** Stage a file from the message input's attach button, max 4. */
		addMessageMedia( event ) {
			const file = event.target?.files?.[0];
			event.target.value = '';
			if ( ! file ) return;
			if ( this.newMessageMedia.length >= 4 ) {
				window.bndcToast?.warning( '<?php echo esc_js( __( 'You can attach up to 4 files.', 'bandhan-community' ) ); ?>' );
				return;
			}
			const isImage = file.type.startsWith( 'image/' );
			this.newMessageMedia.push({ file, isImage, url: isImage ? URL.createObjectURL( file ) : '', ext: ( file.name.split('.').pop() || '' ).toUpperCase() });
		},

		async uploadMessageMedia( files, messageId ) {
			const uploaded = [];
			for ( const f of files ) {
				const form = new FormData();
				form.append( 'file', f.file );
				form.append( 'message_id', messageId );
				try {
					const res  = await fetch( `${this.restUrl}/media`, { method: 'POST', headers: { 'X-WP-Nonce': this.nonce }, body: form } );
					const json = await res.json().catch( () => ({}) );
					if ( res.ok && json.success ) { uploaded.push( json.data ); }
					else { window.bndcToast?.error( json.message || '<?php echo esc_js( __( 'A file failed to attach.', 'bandhan-community' ) ); ?>' ); }
				} catch ( e ) { window.bndcToast?.error( '<?php echo esc_js( __( 'A file failed to attach.', 'bandhan-community' ) ); ?>' ); }
				if ( f.url ) URL.revokeObjectURL( f.url );
			}
			return uploaded;
		},

		async sendMessage() {
			const content   = this.newMessage.trim();
			const hasMedia  = this.newMessageMedia.length > 0;
			if ( ( ! content && ! hasMedia ) || this.sending ) return;
			this.sending = true;
			const recipientId = this.activeConv?.other_user_id;
			try {
				const r    = await fetch( `${this.restUrl}/messages`, {
					method:  'POST',
					headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': this.nonce },
					body:    JSON.stringify({ recipient_id: recipientId, content, has_media: hasMedia }),
				} );
				const json = await r.json();
				if ( json.success ) {
					if ( hasMedia ) {
						json.data.media = await this.uploadMessageMedia( this.newMessageMedia, json.data.id );
					}
					this.messages.push( json.data );
					if ( json.conversation_unarchived && this.activeConv ) {
						// The server moved it back to the inbox because we replied.
						this.activeConv.is_archived = false;
						if ( this.view === 'archived' ) this.setView( 'inbox' );
						window.bndcToast?.info( '<?php echo esc_js( __( 'Moved back to your inbox', 'bandhan-community' ) ); ?>' );
					}
					this.newMessage      = '';
					this.newMessageMedia = [];
					this.$nextTick( () => { this.scrollToBottom(); } );
				}
			} catch(e) {} finally { this.sending = false; }
		},

		async startNewConversation() {
			if ( ! this.selectedRecipient || ! this.firstMessage.trim() ) return;
			this.sending = true;
			try {
				const r    = await fetch( `${this.restUrl}/messages`, {
					method:  'POST',
					headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': this.nonce },
					body:    JSON.stringify({ recipient_id: this.selectedRecipient.user_id, content: this.firstMessage }),
				} );
				const json = await r.json();
				if ( json.success ) {
					await this.loadConversations();
					if ( this.view !== 'inbox' ) { this.view = 'inbox'; await this.loadConversations(); }
					const conv = this.conversations.find( c => c.id === json.conversation_id );
					if ( conv ) await this.openConversation( conv );
					this.newMessageModal  = false;
					this.selectedRecipient = null;
					this.firstMessage      = '';
				}
			} catch(e) {} finally { this.sending = false; }
		},

		async searchRecipients() {
			if ( this.recipientSearch.length < 2 ) { this.recipientResults = []; return; }
			try {
				const r    = await fetch( bndcRest( this.restUrl, `/search/members`, `q=${encodeURIComponent(this.recipientSearch)}` ), { headers: { 'X-WP-Nonce': this.nonce } } );
				const json = await r.json();
				if ( json.success ) this.recipientResults = json.data.filter( u => u.user_id !== this.userId );
			} catch(e) {}
		},

		selectRecipient( user ) {
			this.selectedRecipient = user;
			this.recipientSearch   = '';
			this.recipientResults  = [];
		},

		scrollToBottom() {
			const el = this.$refs.messagesScroll;
			if ( el ) el.scrollTop = el.scrollHeight;
		},

		handleTyping() {
			// Auto resize textarea.
			const el = this.$el.querySelector('.bc-chat__input');
			if ( el ) { el.style.height = 'auto'; el.style.height = Math.min( el.scrollHeight, 120 ) + 'px'; }
		},

		shouldShowDate( messages, idx ) {
			if ( idx === 0 ) return true;
			const prev = new Date( messages[idx-1].created_at ).toDateString();
			const curr = new Date( messages[idx].created_at ).toDateString();
			return prev !== curr;
		},

		formatDate( d ) {
			const date = new Date(d);
			const today = new Date();
			if ( date.toDateString() === today.toDateString() ) return '<?php esc_html_e( 'Today', 'bandhan-community' ); ?>';
			const yesterday = new Date(today); yesterday.setDate(today.getDate() - 1);
			if ( date.toDateString() === yesterday.toDateString() ) return '<?php esc_html_e( 'Yesterday', 'bandhan-community' ); ?>';
			return date.toLocaleDateString();
		},

		formatTime( d ) {
			return new Date(d).toLocaleTimeString( [], { hour: '2-digit', minute: '2-digit' } );
		},

		timeAgo( d ) {
			if ( ! d ) return '';
			const s = Math.floor( (Date.now() - new Date(d)) / 1000 );
			if ( s < 60 )     return '<?php esc_html_e( 'now', 'bandhan-community' ); ?>';
			if ( s < 3600 )   return Math.floor(s/60)   + '<?php esc_html_e( 'm', 'bandhan-community' ); ?>';
			if ( s < 86400 )  return Math.floor(s/3600)  + '<?php esc_html_e( 'h', 'bandhan-community' ); ?>';
			return Math.floor(s/86400) + '<?php esc_html_e( 'd', 'bandhan-community' ); ?>';
		},
	};
}
<?php bndc_inline_end( 'script' ); ?>
<?php // Emoji-picker web component — same locally-bundled copy the feed uses (no CDN, per WP.org guideline 8). ?>
<?php bndc_enqueue_emoji_picker(); ?>
