<?php
/**
 * Template: Messages / Direct Chat
 *
 * Override: {theme}/buddycommunity/messages/messages.php
 *
 * @package BuddyCommunity
 */

if ( ! defined( 'ABSPATH' ) ) exit;

if ( ! is_user_logged_in() ) {
	echo '<div class="bc-wrap bc-login-prompt">';
	printf(
		'<a href="%s">%s</a>',
		esc_url( wp_login_url( get_permalink() ) ),
		esc_html__( 'Log in to view your messages.', 'buddycommunity' )
	);
	echo '</div>';
	return;
}

$bc_uid      = bc_current_user_id();
$bc_rest_url = rest_url( BC_REST_NS );
$bc_nonce    = wp_create_nonce( 'wp_rest' );
?>
<div class="bc-wrap" id="bc-messages-app"
	data-nonce="<?php echo esc_attr( $bc_nonce ); ?>"
	data-rest-url="<?php echo esc_attr( esc_url( $bc_rest_url ) ); ?>"
	data-user-id="<?php echo esc_attr( $bc_uid ); ?>"
	x-data="bcMessages()"
	x-init="init()">

	<a class="bc-skip-link" href="#bc-chat-area"><?php esc_html_e( 'Skip to chat', 'buddycommunity' ); ?></a>

	<div class="bc-messages-layout">

		<!-- ── Conversation list ─────────────────────────────── -->
		<aside class="bc-conversations" :class="{ show: ! activeCid }" aria-label="<?php esc_attr_e( 'Conversations', 'buddycommunity' ); ?>">

			<div class="bc-conversations__header">
				<h2 class="bc-conversations__title"><?php esc_html_e( 'Messages', 'buddycommunity' ); ?></h2>
				<button class="bc-btn bc-btn--icon bc-btn--ghost"
					title="<?php esc_attr_e( 'New message', 'buddycommunity' ); ?>"
					aria-label="<?php esc_attr_e( 'Start new conversation', 'buddycommunity' ); ?>"
					x-on:click="newMessageModal = true">✏️</button>
			</div>

			<div class="bc-conversations__search">
				<div class="bc-search-wrap">
					<span class="bc-search-icon" aria-hidden="true">🔍</span>
					<input type="search"
						class="bc-input bc-search-input bc-input--sm"
						placeholder="<?php esc_attr_e( 'Search conversations…', 'buddycommunity' ); ?>"
						x-model.debounce.300ms="searchQuery"
						aria-label="<?php esc_attr_e( 'Search conversations', 'buddycommunity' ); ?>">
				</div>
			</div>

			<nav class="bc-conversations__list" role="list" aria-label="<?php esc_attr_e( 'Conversation list', 'buddycommunity' ); ?>">

				<!-- Skeleton loaders -->
				<template x-if="loadingConversations && conversations.length === 0">
					<div role="listitem">
						<?php for ( $i = 0; $i < 4; $i++ ) : ?>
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
						:class="{ active: activeCid === conv.id }"
						role="listitem"
						tabindex="0"
						x-on:click="openConversation(conv)"
						x-on:keydown.enter="openConversation(conv)"
						:aria-selected="activeCid === conv.id"
						:aria-label="conv.title + (conv.unread_count > 0 ? ', ' + conv.unread_count + ' unread' : '')">

						<div class="bc-avatar-wrap">
							<img :src="conv.other_avatar || '<?php echo esc_js( get_avatar_url( $bc_uid, ['size' => 40] ) ); ?>'"
								:alt="conv.title"
								class="bc-avatar bc-avatar--md"
								loading="lazy" width="40" height="40">
						</div>

						<div class="bc-conversation-item__content">
							<div class="bc-conversation-item__name" x-text="conv.title"></div>
							<div class="bc-conversation-item__preview" x-text="conv.last_preview || '<?php esc_html_e( 'Start a conversation', 'buddycommunity' ); ?>'"></div>
						</div>

						<div class="bc-conversation-item__meta">
							<span class="bc-conversation-item__time" x-text="timeAgo(conv.last_activity_at)"></span>
							<div class="bc-conversation-item__badge" x-show="conv.unread_count > 0" x-text="conv.unread_count" :aria-label="conv.unread_count + ' unread'"></div>
						</div>
					</div>
				</template>

				<!-- Empty state -->
				<template x-if="! loadingConversations && conversations.length === 0">
					<div class="bc-empty-state" role="listitem">
						<div class="bc-empty-state__icon" aria-hidden="true">💬</div>
						<h3><?php esc_html_e( 'No messages yet', 'buddycommunity' ); ?></h3>
						<p><?php esc_html_e( 'Start a conversation by clicking the pencil icon above.', 'buddycommunity' ); ?></p>
					</div>
				</template>
			</nav>
		</aside>

		<!-- ── Chat area ─────────────────────────────────────── -->
		<section class="bc-chat" id="bc-chat-area" aria-label="<?php esc_attr_e( 'Chat area', 'buddycommunity' ); ?>">

			<!-- No conversation selected -->
			<template x-if="! activeCid">
				<div class="bc-chat--empty" aria-label="<?php esc_attr_e( 'No conversation selected', 'buddycommunity' ); ?>">
					<div style="font-size:56px" aria-hidden="true">💬</div>
					<h3 style="margin:0;font-size:var(--bc-text-lg);color:var(--bc-text)"><?php esc_html_e( 'Select a conversation', 'buddycommunity' ); ?></h3>
					<p style="margin:0;font-size:var(--bc-text-sm);color:var(--bc-text-muted)"><?php esc_html_e( 'Choose a conversation from the left or start a new one.', 'buddycommunity' ); ?></p>
					<button class="bc-btn bc-btn--primary bc-btn--sm" x-on:click="newMessageModal = true">
						✏️ <?php esc_html_e( 'New message', 'buddycommunity' ); ?>
					</button>
				</div>
			</template>

			<!-- Active conversation -->
			<template x-if="activeCid">
				<div style="display:flex;flex-direction:column;height:100%">
					<!-- Chat header -->
					<header class="bc-chat__header">
						<button class="bc-btn bc-btn--icon bc-btn--ghost"
							x-on:click="activeCid = null; messages = []"
							aria-label="<?php esc_attr_e( 'Back to conversations', 'buddycommunity' ); ?>"
							style="display:none"
							class="bc-mobile-back">←</button>
						<div class="bc-avatar-wrap">
							<img :src="activeConv?.other_avatar" :alt="activeConv?.title"
								class="bc-avatar bc-avatar--md" loading="lazy" width="40" height="40">
						</div>
						<div class="bc-chat__recipient-name" x-text="activeConv?.title"></div>
					</header>

					<!-- Messages -->
					<div class="bc-chat__messages"
						x-ref="messagesScroll"
						role="log"
						aria-label="<?php esc_attr_e( 'Chat messages', 'buddycommunity' ); ?>"
						aria-live="polite">

						<!-- Load more trigger -->
						<div x-intersect.once="loadMoreMessages()" x-show="msgCursor && ! loadingMessages" aria-hidden="true"></div>

						<!-- Skeleton loaders -->
						<template x-if="loadingMessages && messages.length === 0">
							<div aria-hidden="true">
								<?php for ( $i = 0; $i < 3; $i++ ) : ?>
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
									:aria-label="(msg.is_mine ? '<?php esc_html_e( 'You', 'buddycommunity' ); ?>' : msg.sender_name) + ': ' + msg.content">

									<img x-show="! msg.is_mine"
										:src="msg.sender_avatar" :alt="msg.sender_name"
										class="bc-avatar bc-avatar--sm" loading="lazy" width="32" height="32">

									<div class="bc-message__bubble" x-text="msg.content"></div>
									<time class="bc-message__time" :datetime="msg.created_at" x-text="formatTime(msg.created_at)"></time>
								</div>
							</div>
						</template>

						<!-- Typing indicator -->
						<template x-if="partnerTyping">
							<div class="bc-message bc-message--theirs" aria-live="polite" aria-label="<?php esc_html_e( 'Partner is typing', 'buddycommunity' ); ?>">
								<div class="bc-typing-indicator">
									<div class="bc-typing-dot"></div>
									<div class="bc-typing-dot"></div>
									<div class="bc-typing-dot"></div>
								</div>
							</div>
						</template>
					</div>

					<!-- Input area -->
					<div class="bc-chat__input-area">
						<textarea
							class="bc-textarea bc-chat__input"
							x-model="newMessage"
							x-on:keydown.enter.prevent="if(! $event.shiftKey) sendMessage()"
							x-on:input="handleTyping()"
							placeholder="<?php esc_attr_e( 'Type a message… (Enter to send, Shift+Enter for new line)', 'buddycommunity' ); ?>"
							rows="1"
							aria-label="<?php esc_attr_e( 'Message input', 'buddycommunity' ); ?>"
							:disabled="sending"></textarea>
						<button class="bc-btn bc-btn--primary bc-btn--icon"
							x-on:click="sendMessage()"
							:disabled="! newMessage.trim() || sending"
							aria-label="<?php esc_attr_e( 'Send message', 'buddycommunity' ); ?>">
							<span x-show="! sending">➤</span>
							<span x-show="sending" class="bc-spinner bc-spinner--sm" role="status">
								<span class="bc-sr-only"><?php esc_html_e( 'Sending…', 'buddycommunity' ); ?></span>
							</span>
						</button>
					</div>
				</div>
			</template>
		</section>
	</div>

	<!-- ── New Message Modal ──────────────────────────────────── -->
	<template x-if="newMessageModal">
		<div class="bc-overlay" x-on:click.self="newMessageModal = false" role="dialog" aria-modal="true" aria-labelledby="bc-new-msg-title">
			<div class="bc-modal">
				<div class="bc-modal__header">
					<h3 class="bc-modal__title" id="bc-new-msg-title"><?php esc_html_e( 'New Message', 'buddycommunity' ); ?></h3>
					<button class="bc-modal__close" x-on:click="newMessageModal = false" aria-label="<?php esc_attr_e( 'Close', 'buddycommunity' ); ?>">✕</button>
				</div>
				<div class="bc-modal__body">
					<div class="bc-form-group">
						<label class="bc-label" for="bc-recipient-search"><?php esc_html_e( 'To', 'buddycommunity' ); ?></label>
						<div class="bc-search-wrap">
							<span class="bc-search-icon" aria-hidden="true">🔍</span>
							<input type="search" id="bc-recipient-search"
								class="bc-input bc-search-input"
								placeholder="<?php esc_attr_e( 'Search members…', 'buddycommunity' ); ?>"
								x-model.debounce.300ms="recipientSearch"
								x-on:input="searchRecipients()"
								autocomplete="off"
								aria-label="<?php esc_attr_e( 'Search for a recipient', 'buddycommunity' ); ?>">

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
							<button class="bc-btn bc-btn--ghost bc-btn--xs" x-on:click="selectedRecipient = null">✕</button>
						</div>
					</div>
					<div class="bc-form-group">
						<label class="bc-label" for="bc-first-message"><?php esc_html_e( 'Message', 'buddycommunity' ); ?></label>
						<textarea id="bc-first-message"
							class="bc-textarea"
							x-model="firstMessage"
							rows="4"
							placeholder="<?php esc_attr_e( 'Write your message…', 'buddycommunity' ); ?>"
							:disabled="! selectedRecipient"></textarea>
					</div>
				</div>
				<div class="bc-modal__footer">
					<button class="bc-btn bc-btn--secondary" x-on:click="newMessageModal = false"><?php esc_html_e( 'Cancel', 'buddycommunity' ); ?></button>
					<button class="bc-btn bc-btn--primary"
						x-on:click="startNewConversation()"
						:disabled="! selectedRecipient || ! firstMessage.trim() || sending">
						<?php esc_html_e( 'Send', 'buddycommunity' ); ?>
					</button>
				</div>
			</div>
		</div>
	</template>
</div>

<script>
function bcMessages() {
	return {
		conversations:        [],
		filteredConversations:[],
		messages:             [],
		loadingConversations: false,
		loadingMessages:      false,
		activeCid:            null,
		activeConv:           null,
		newMessage:           '',
		sending:              false,
		msgCursor:            0,
		searchQuery:          '',
		newMessageModal:      false,
		recipientSearch:      '',
		recipientResults:     [],
		selectedRecipient:    null,
		firstMessage:         '',
		partnerTyping:        false,
		userId:               <?php echo (int) $bc_uid; ?>,
		restUrl:              '<?php echo esc_js( rest_url( BC_REST_NS ) ); ?>',
		nonce:                '<?php echo esc_js( wp_create_nonce( 'wp_rest' ) ); ?>',
		adminUrl:             '<?php echo esc_js( admin_url( 'admin-ajax.php' ) ); ?>',

		async init() {
			await this.loadConversations();
			this.filterConversations();
			// Poll for new messages every 8s.
			setInterval( () => {
				this.loadConversations( true );
				if ( this.activeCid ) this.pollMessages();
			}, 8000 );
		},

		async loadConversations( silent = false ) {
			if ( ! silent ) this.loadingConversations = true;
			try {
				const r    = await fetch( `${this.restUrl}/messages`, { headers: { 'X-WP-Nonce': this.nonce } } );
				const json = await r.json();
				if ( json.success ) this.conversations = json.data;
				this.filterConversations();
			} catch(e) {} finally { this.loadingConversations = false; }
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
			await this.loadMessages();
			// Mark as read.
			fetch( `${this.restUrl}/messages/${conv.id}/read`, { method: 'PUT', headers: { 'X-WP-Nonce': this.nonce } } );
			conv.unread_count = 0;
			this.$nextTick( () => { this.scrollToBottom(); } );
		},

		async loadMessages( append = false ) {
			if ( this.loadingMessages ) return;
			this.loadingMessages = true;
			try {
				const params = new URLSearchParams({ per_page: 30 });
				if ( this.msgCursor ) params.append( 'cursor', this.msgCursor );
				const r    = await fetch( bcRest( this.restUrl, `/messages/${this.activeCid}`, `${params}` ), { headers: { 'X-WP-Nonce': this.nonce } } );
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
				const r    = await fetch( bcRest( this.restUrl, `/messages/${this.activeCid}`, `per_page=5` ), { headers: { 'X-WP-Nonce': this.nonce } } );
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

		async sendMessage() {
			const content = this.newMessage.trim();
			if ( ! content || this.sending ) return;
			this.sending = true;
			const recipientId = this.activeConv?.other_user_id;
			try {
				const r    = await fetch( `${this.restUrl}/messages`, {
					method:  'POST',
					headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': this.nonce },
					body:    JSON.stringify({ recipient_id: recipientId, content }),
				} );
				const json = await r.json();
				if ( json.success ) {
					this.messages.push( json.data );
					this.newMessage = '';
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
				const r    = await fetch( bcRest( this.restUrl, `/search/members`, `q=${encodeURIComponent(this.recipientSearch)}` ), { headers: { 'X-WP-Nonce': this.nonce } } );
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
			if ( date.toDateString() === today.toDateString() ) return '<?php esc_html_e( 'Today', 'buddycommunity' ); ?>';
			const yesterday = new Date(today); yesterday.setDate(today.getDate() - 1);
			if ( date.toDateString() === yesterday.toDateString() ) return '<?php esc_html_e( 'Yesterday', 'buddycommunity' ); ?>';
			return date.toLocaleDateString();
		},

		formatTime( d ) {
			return new Date(d).toLocaleTimeString( [], { hour: '2-digit', minute: '2-digit' } );
		},

		timeAgo( d ) {
			if ( ! d ) return '';
			const s = Math.floor( (Date.now() - new Date(d)) / 1000 );
			if ( s < 60 )     return '<?php esc_html_e( 'now', 'buddycommunity' ); ?>';
			if ( s < 3600 )   return Math.floor(s/60)   + '<?php esc_html_e( 'm', 'buddycommunity' ); ?>';
			if ( s < 86400 )  return Math.floor(s/3600)  + '<?php esc_html_e( 'h', 'buddycommunity' ); ?>';
			return Math.floor(s/86400) + '<?php esc_html_e( 'd', 'buddycommunity' ); ?>';
		},
	};
}
</script>
