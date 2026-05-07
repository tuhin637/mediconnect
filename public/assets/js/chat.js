/**
 * ============================================================
 *  MediConnect BD — In-App Chat JavaScript
 *  File    : public/assets/js/chat.js
 *  Info    : Doctor ↔ Patient real-time chat (polling-based)
 *            Supports text, emoji, file attachment (image/PDF)
 *  Requires: app.js
 * ============================================================
 */

'use strict';

const Chat = (() => {

    /* ── State ───────────────────────────────────────────── */
    const state = {
        conversationId:  0,
        myUserId:        0,
        peerName:        '',
        peerAvatar:      '',
        messages:        [],
        lastMessageId:   0,
        pollInterval:    null,
        pollMs:          3000,
        isTyping:        false,
        typingTimer:     null,
        emojiOpen:       false,
    };

    /* ── DOM refs ────────────────────────────────────────── */
    const dom = {};

    /* ── Common Emojis ───────────────────────────────────── */
    const EMOJIS = ['😊','😄','👍','🙏','❤️','😢','😂','🤒','💊','🏥',
                    '✅','⚕️','🩺','💉','🩹','😷','🤔','👋','🎉','🔔'];

    /* ═══════════════════════════════════════════════════════
       INIT
       Chat.init({ conversationId, myUserId, peerName, peerAvatar })
       ═══════════════════════════════════════════════════════ */
    function init(cfg) {
        Object.assign(state, {
            conversationId: cfg.conversationId,
            myUserId:       cfg.myUserId,
            peerName:       cfg.peerName,
            peerAvatar:     cfg.peerAvatar || 'default-avatar.png',
        });

        _bindDom();
        _bindEvents();
        _loadHistory();
        _startPolling();
    }

    /* ── Bind DOM ────────────────────────────────────────── */
    function _bindDom() {
        const ids = ['chat-messages', 'chat-input', 'chat-send-btn',
                     'chat-attach-btn', 'chat-file-input', 'chat-emoji-btn',
                     'chat-emoji-picker', 'chat-typing-indicator',
                     'chat-header-status', 'chat-scroll-bottom'];
        ids.forEach(id => { dom[id] = document.getElementById(id); });
    }

    /* ── Bind Events ─────────────────────────────────────── */
    function _bindEvents() {
        /* Send button */
        dom['chat-send-btn']?.addEventListener('click', sendMessage);

        /* Enter to send, Shift+Enter for newline */
        dom['chat-input']?.addEventListener('keydown', e => {
            if (e.key === 'Enter' && !e.shiftKey) {
                e.preventDefault();
                sendMessage();
            }
        });

        /* Typing indicator */
        dom['chat-input']?.addEventListener('input', _onTyping);

        /* Emoji toggle */
        dom['chat-emoji-btn']?.addEventListener('click', _toggleEmoji);

        /* File attach */
        dom['chat-attach-btn']?.addEventListener('click', () => dom['chat-file-input']?.click());
        dom['chat-file-input']?.addEventListener('change', _sendFile);

        /* Scroll to bottom button */
        dom['chat-scroll-bottom']?.addEventListener('click', _scrollToBottom);

        /* Scroll listener — show/hide scroll button */
        dom['chat-messages']?.addEventListener('scroll', _onScroll);

        /* Build emoji picker */
        _buildEmojiPicker();

        /* Close emoji on outside click */
        document.addEventListener('click', e => {
            if (state.emojiOpen &&
                !dom['chat-emoji-picker']?.contains(e.target) &&
                !dom['chat-emoji-btn']?.contains(e.target)) {
                _closeEmoji();
            }
        });
    }

    /* ═══════════════════════════════════════════════════════
       LOAD HISTORY
       ═══════════════════════════════════════════════════════ */
    async function _loadHistory() {
        try {
            const data = await ajax.get('/api/chat.php', {
                action: 'history',
                conversation_id: state.conversationId,
            });
            if (data.messages?.length) {
                state.lastMessageId = data.messages.at(-1).id;
                data.messages.forEach(msg => _appendMessage(msg, false));
                _scrollToBottom(false);
            }
        } catch (e) {
            console.error('[Chat] history error:', e);
        }
    }

    /* ═══════════════════════════════════════════════════════
       POLLING (new messages)
       ═══════════════════════════════════════════════════════ */
    function _startPolling() {
        state.pollInterval = setInterval(_pollNewMessages, state.pollMs);
    }

    function stopPolling() {
        clearInterval(state.pollInterval);
    }

    async function _pollNewMessages() {
        try {
            const data = await ajax.get('/api/chat.php', {
                action:          'new',
                conversation_id: state.conversationId,
                since:           state.lastMessageId,
            });

            if (data.messages?.length) {
                data.messages.forEach(msg => {
                    if (!state.messages.find(m => m.id === msg.id)) {
                        _appendMessage(msg, true);
                        state.messages.push(msg);
                    }
                });
                state.lastMessageId = data.messages.at(-1).id;
            }

            /* Typing indicator */
            const isTyping = data.peer_typing || false;
            if (dom['chat-typing-indicator']) {
                dom['chat-typing-indicator'].style.display = isTyping ? '' : 'none';
            }

        } catch (_) { /* silent */ }
    }

    /* ═══════════════════════════════════════════════════════
       SEND MESSAGE
       ═══════════════════════════════════════════════════════ */
    async function sendMessage() {
        const input = dom['chat-input'];
        const text  = input?.value.trim();
        if (!text) return;
        input.value = '';
        _autoResize(input);

        /* Optimistic UI */
        const tempId = 'temp_' + Date.now();
        const tempMsg = {
            id:        tempId,
            sender_id: state.myUserId,
            message:   text,
            type:      'text',
            created_at: new Date().toISOString(),
            status:    'sending',
        };
        _appendMessage(tempMsg, false);
        _scrollToBottom();

        try {
            const data = await ajax.post('/api/chat.php', {
                action:          'send',
                conversation_id: state.conversationId,
                message:         text,
                type:            'text',
            });

            /* Replace temp with real */
            const tempEl = document.getElementById('msg-' + tempId);
            if (tempEl && data.message_id) {
                tempEl.id = 'msg-' + data.message_id;
                tempEl.querySelector('.msg-status')?.innerHTML = '<i class="fa-solid fa-check-double text-primary" style="font-size:.7rem"></i>';
            }
            state.lastMessageId = Math.max(state.lastMessageId, data.message_id || 0);

        } catch (e) {
            /* Mark failed */
            const tempEl = document.getElementById('msg-' + tempId);
            tempEl?.querySelector('.msg-status')?.innerHTML = '<i class="fa-solid fa-circle-exclamation text-danger" style="font-size:.7rem"></i>';
            Toast.error('বার্তা পাঠানো যায়নি।');
        }
    }

    /* ─ File/Image Send ──────────────────────────────────── */
    async function _sendFile(e) {
        const file = e.target.files[0];
        if (!file) return;
        e.target.value = '';

        const maxSize = 5 * 1024 * 1024;
        if (file.size > maxSize) { Toast.error('ফাইল ৫ MB এর বেশি হতে পারবে না।'); return; }

        const allowedTypes = ['image/jpeg','image/png','image/webp','application/pdf'];
        if (!allowedTypes.includes(file.type)) {
            Toast.error('শুধু JPG, PNG, WebP বা PDF পাঠানো যাবে।');
            return;
        }

        const stopLoad = btnLoading(dom['chat-attach-btn'], '');
        const fd = new FormData();
        fd.append('action',          'send');
        fd.append('conversation_id', state.conversationId);
        fd.append('type',            file.type.startsWith('image') ? 'image' : 'file');
        fd.append('file',            file);

        try {
            const data = await ajax.postForm('/api/chat.php', fd);
            if (data.success) {
                _appendMessage({
                    id:        data.message_id,
                    sender_id: state.myUserId,
                    message:   data.file_url,
                    type:      file.type.startsWith('image') ? 'image' : 'file',
                    file_name: file.name,
                    created_at: new Date().toISOString(),
                }, false);
                _scrollToBottom();
            }
        } catch (_) {
            Toast.error('ফাইল পাঠানো যায়নি।');
        } finally {
            stopLoad();
        }
    }

    /* ═══════════════════════════════════════════════════════
       RENDER MESSAGE
       ═══════════════════════════════════════════════════════ */
    function _appendMessage(msg, animate = true) {
        const container = dom['chat-messages'];
        if (!container) return;

        const isOwn = parseInt(msg.sender_id) === parseInt(state.myUserId);
        const time  = _formatTime(msg.created_at);

        const div = document.createElement('div');
        div.id        = 'msg-' + msg.id;
        div.className = `chat-msg d-flex ${isOwn ? 'justify-content-end' : 'justify-content-start'} mb-2${animate ? ' msg-new' : ''}`;

        let content = '';
        if (msg.type === 'image') {
            content = `<img src="${_escape(msg.message)}" alt="image" class="chat-img rounded" style="max-width:200px;cursor:pointer" onclick="window.open(this.src)">`;
        } else if (msg.type === 'file') {
            content = `<a href="${_escape(msg.message)}" target="_blank" class="btn btn-sm btn-outline-secondary">
                        <i class="fa-solid fa-file-pdf me-1"></i>${_escape(msg.file_name || 'ফাইল')}
                       </a>`;
        } else {
            content = `<span>${_escapeAndLinkify(msg.message)}</span>`;
        }

        div.innerHTML = `
            <div class="chat-bubble ${isOwn ? 'bubble-out' : 'bubble-in'} px-3 py-2">
                ${content}
                <div class="d-flex align-items-center gap-1 mt-1 ${isOwn ? 'justify-content-end' : ''}">
                    <small class="text-muted msg-time" style="font-size:.7rem">${time}</small>
                    ${isOwn ? `<span class="msg-status"><i class="fa-solid fa-check" style="font-size:.7rem;color:#aaa"></i></span>` : ''}
                </div>
            </div>`;

        container.appendChild(div);

        /* Auto-scroll if near bottom */
        const threshold = 120;
        const atBottom  = container.scrollHeight - container.scrollTop - container.clientHeight < threshold;
        if (atBottom || isOwn) _scrollToBottom(true);
        else _showScrollBtn(true);
    }

    /* ── Date divider ────────────────────────────────────── */
    let _lastDate = '';
    function _appendDateDivider(dateStr) {
        const container = dom['chat-messages'];
        const date = dateStr.slice(0, 10);
        if (date === _lastDate) return;
        _lastDate = date;
        const div = document.createElement('div');
        div.className = 'text-center my-3';
        div.innerHTML = `<span class="badge bg-light text-secondary px-3 py-1">${DateHelper.formatBn(date)}</span>`;
        container.appendChild(div);
    }

    /* ═══════════════════════════════════════════════════════
       EMOJI PICKER
       ═══════════════════════════════════════════════════════ */
    function _buildEmojiPicker() {
        const picker = dom['chat-emoji-picker'];
        if (!picker) return;
        picker.innerHTML = EMOJIS.map(e =>
            `<span class="emoji-item" data-emoji="${e}" title="${e}">${e}</span>`
        ).join('');
        picker.addEventListener('click', e => {
            const emoji = e.target.dataset.emoji;
            if (emoji && dom['chat-input']) {
                dom['chat-input'].value += emoji;
                dom['chat-input'].focus();
            }
        });
    }

    function _toggleEmoji() {
        state.emojiOpen = !state.emojiOpen;
        if (dom['chat-emoji-picker']) dom['chat-emoji-picker'].style.display = state.emojiOpen ? '' : 'none';
    }

    function _closeEmoji() {
        state.emojiOpen = false;
        if (dom['chat-emoji-picker']) dom['chat-emoji-picker'].style.display = 'none';
    }

    /* ═══════════════════════════════════════════════════════
       TYPING INDICATOR
       ═══════════════════════════════════════════════════════ */
    function _onTyping() {
        _autoResize(dom['chat-input']);
        if (!state.isTyping) {
            state.isTyping = true;
            ajax.post('/api/chat.php', {
                action: 'typing',
                conversation_id: state.conversationId,
                is_typing: 1,
            }).catch(() => {});
        }
        clearTimeout(state.typingTimer);
        state.typingTimer = setTimeout(() => {
            state.isTyping = false;
            ajax.post('/api/chat.php', {
                action: 'typing',
                conversation_id: state.conversationId,
                is_typing: 0,
            }).catch(() => {});
        }, 2000);
    }

    /* ═══════════════════════════════════════════════════════
       HELPERS
       ═══════════════════════════════════════════════════════ */
    function _scrollToBottom(smooth = true) {
        const el = dom['chat-messages'];
        if (!el) return;
        el.scrollTo({ top: el.scrollHeight, behavior: smooth ? 'smooth' : 'instant' });
        _showScrollBtn(false);
    }

    function _onScroll() {
        const el = dom['chat-messages'];
        if (!el) return;
        const atBottom = el.scrollHeight - el.scrollTop - el.clientHeight < 100;
        _showScrollBtn(!atBottom);
    }

    function _showScrollBtn(show) {
        if (dom['chat-scroll-bottom']) dom['chat-scroll-bottom'].style.display = show ? '' : 'none';
    }

    function _autoResize(el) {
        if (!el) return;
        el.style.height = 'auto';
        el.style.height = Math.min(el.scrollHeight, 120) + 'px';
    }

    function _formatTime(dateStr) {
        return new Date(dateStr).toLocaleTimeString('bn-BD', { hour: '2-digit', minute: '2-digit' });
    }

    function _escape(str) {
        return String(str).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
    }

    function _escapeAndLinkify(str) {
        const escaped = _escape(str);
        // simple URL linkify
        return escaped.replace(
            /(https?:\/\/[^\s]+)/g,
            url => `<a href="${url}" target="_blank" rel="noopener">${url}</a>`
        );
    }

    /* ═══════════════════════════════════════════════════════
       PUBLIC API
       ═══════════════════════════════════════════════════════ */
    return { init, sendMessage, stopPolling };

})();

window.Chat = Chat;