/**
 * ============================================================
 *  MediConnect BD — WebRTC Video Call Engine
 *  File    : public/assets/js/webrtc.js
 *  Info    : P2P video call — WebRTC + DB polling signaling,
 *            camera/mic toggle, screen share, chat, recording
 *  Requires: app.js
 * ============================================================
 */

'use strict';

const RTC = (() => {

    /* ── State ───────────────────────────────────────────── */
    const state = {
        pc:            null,    // RTCPeerConnection
        localStream:   null,    // MediaStream (camera+mic)
        screenStream:  null,    // Screen share stream
        roomId:        '',
        role:          '',      // 'doctor' | 'patient'
        myName:        '',
        peerName:      '',
        iceConfig:     {},
        isAudioOn:     true,
        isVideoOn:     true,
        isSharingScreen: false,
        isRecording:   false,
        mediaRecorder: null,
        recordedChunks:[],
        pollInterval:  null,
        lastSignalId:  0,
        chatOpen:      false,
        timerInterval: null,
        callStartTime: null,
        connected:     false,
    };

    /* ── DOM refs ────────────────────────────────────────── */
    const dom = {};

    /* ── ICE config ──────────────────────────────────────── */
    function _iceConfig() {
        return state.iceConfig;
    }

    /* ═══════════════════════════════════════════════════════
       INIT — called from video-call.php
       RTC.init({ roomId, role, myName, peerName, iceConfig })
       ═══════════════════════════════════════════════════════ */
    async function init(cfg) {
        Object.assign(state, {
            roomId:    cfg.roomId,
            role:      cfg.role,
            myName:    cfg.myName,
            peerName:  cfg.peerName,
            iceConfig: cfg.iceConfig || { iceServers: [{ urls: 'stun:stun.l.google.com:19302' }] },
        });

        _bindDom();
        _bindControls();
        _toast(`${state.myName} হিসেবে যুক্ত হচ্ছেন...`, 'info');

        try {
            await _getLocalMedia();
            _createPeerConnection();
            _startPolling();
            if (state.role === 'doctor') await _createOffer();
            _startTimer();
        } catch (err) {
            console.error('[RTC] init error:', err);
            _showError('ক্যামেরা/মাইক্রোফোন access পাওয়া যায়নি। Browser permission দিন।');
        }
    }

    /* ── Bind DOM Elements ───────────────────────────────── */
    function _bindDom() {
        const ids = ['local-video', 'remote-video', 'local-video-pip',
                     'btn-mic', 'btn-cam', 'btn-screen', 'btn-chat',
                     'btn-record', 'btn-participants', 'btn-end',
                     'call-timer', 'rtc-chat-panel', 'chat-messages',
                     'chat-input', 'chat-send', 'rtc-recording-indicator',
                     'rtc-waiting', 'rtc-error-overlay', 'rtc-error-msg',
                     'rtc-retry', 'rtc-screenshare-banner', 'rtc-toasts',
                     'remote-name-label', 'connection-quality'];

        ids.forEach(id => { dom[id] = document.getElementById(id); });
    }

    /* ── Bind Control Buttons ────────────────────────────── */
    function _bindControls() {
        dom['btn-mic']?.addEventListener('click',       toggleAudio);
        dom['btn-cam']?.addEventListener('click',       toggleVideo);
        dom['btn-screen']?.addEventListener('click',    toggleScreen);
        dom['btn-chat']?.addEventListener('click',      toggleChat);
        dom['btn-record']?.addEventListener('click',    toggleRecording);
        dom['btn-end']?.addEventListener('click',       endCall);
        dom['btn-participants']?.addEventListener('click', () => {
            document.querySelector('.rtc-participants')?.classList.toggle('show');
        });
        dom['rtc-retry']?.addEventListener('click', () => window.location.reload());
        dom['chat-send']?.addEventListener('click', sendChatMessage);
        dom['chat-input']?.addEventListener('keydown', e => {
            if (e.key === 'Enter' && !e.shiftKey) {
                e.preventDefault();
                sendChatMessage();
            }
        });
    }

    /* ═══════════════════════════════════════════════════════
       MEDIA
       ═══════════════════════════════════════════════════════ */
    async function _getLocalMedia() {
        state.localStream = await navigator.mediaDevices.getUserMedia({
            video: { width: { ideal: 1280 }, height: { ideal: 720 }, facingMode: 'user' },
            audio: { echoCancellation: true, noiseSuppression: true, sampleRate: 44100 },
        });
        if (dom['local-video'])     dom['local-video'].srcObject = state.localStream;
        if (dom['local-video-pip']) dom['local-video-pip'].srcObject = state.localStream;
    }

    /* ═══════════════════════════════════════════════════════
       PEER CONNECTION
       ═══════════════════════════════════════════════════════ */
    function _createPeerConnection() {
        state.pc = new RTCPeerConnection(_iceConfig());

        /* Add local tracks */
        state.localStream.getTracks().forEach(track => {
            state.pc.addTrack(track, state.localStream);
        });

        /* Remote stream → remote video */
        state.pc.ontrack = (e) => {
            if (dom['remote-video']) {
                dom['remote-video'].srcObject = e.streams[0];
                _hideWaiting();
                state.connected = true;
                _toast(`${state.peerName} সংযুক্ত হয়েছেন ✅`);
            }
        };

        /* ICE candidates → send to signaling */
        state.pc.onicecandidate = (e) => {
            if (e.candidate) {
                _sendSignal('candidate', { candidate: e.candidate });
            }
        };

        /* Connection state */
        state.pc.onconnectionstatechange = () => {
            const s = state.pc.connectionState;
            console.log('[RTC] connection state:', s);
            if (s === 'failed' || s === 'disconnected') {
                _toast('সংযোগ বিচ্ছিন্ন হয়েছে। পুনরায় চেষ্টা করুন।', 'warning');
                _updateQuality('poor');
            } else if (s === 'connected') {
                _updateQuality('good');
            }
        };

        /* ICE state */
        state.pc.oniceconnectionstatechange = () => {
            const s = state.pc.iceConnectionState;
            if (s === 'checking')     _updateQuality('fair');
            else if (s === 'connected' || s === 'completed') _updateQuality('good');
            else if (s === 'failed')  _updateQuality('poor');
        };
    }

    /* ── Offer (Doctor creates) ───────────────────────────── */
    async function _createOffer() {
        const offer = await state.pc.createOffer({
            offerToReceiveAudio: true,
            offerToReceiveVideo: true,
        });
        await state.pc.setLocalDescription(offer);
        await _sendSignal('offer', { sdp: offer });
    }

    /* ── Answer (Patient answers) ─────────────────────────── */
    async function _handleOffer(sdp) {
        await state.pc.setRemoteDescription(new RTCSessionDescription(sdp));
        const answer = await state.pc.createAnswer();
        await state.pc.setLocalDescription(answer);
        await _sendSignal('answer', { sdp: answer });
    }

    /* ── Handle Answer ────────────────────────────────────── */
    async function _handleAnswer(sdp) {
        await state.pc.setRemoteDescription(new RTCSessionDescription(sdp));
    }

    /* ── Handle ICE Candidate ─────────────────────────────── */
    async function _handleCandidate(data) {
        try {
            await state.pc.addIceCandidate(new RTCIceCandidate(data.candidate));
        } catch (e) {
            console.warn('[RTC] ICE error:', e);
        }
    }

    /* ═══════════════════════════════════════════════════════
       SIGNALING (DB polling)
       ═══════════════════════════════════════════════════════ */
    async function _sendSignal(type, payload) {
        try {
            await ajax.post('/api/rtc-signal.php', {
                room:    state.roomId,
                role:    state.role,
                type,
                payload: JSON.stringify(payload),
            });
        } catch (e) {
            console.error('[RTC] signal send error:', e);
        }
    }

    function _startPolling() {
        state.pollInterval = setInterval(_pollSignals, 1500);
    }

    async function _pollSignals() {
        try {
            const data = await ajax.get('/api/rtc-signal.php', {
                room:  state.roomId,
                role:  state.role,
                since: state.lastSignalId,
            });

            if (!data.signals?.length) return;
            state.lastSignalId = data.last_id || state.lastSignalId;

            for (const sig of data.signals) {
                await _handleSignal(sig);
            }
        } catch (_) { /* silent */ }
    }

    async function _handleSignal(sig) {
        switch (sig.type) {
            case 'offer':     await _handleOffer(sig.payload.sdp);     break;
            case 'answer':    await _handleAnswer(sig.payload.sdp);    break;
            case 'candidate': await _handleCandidate(sig.payload);     break;
            case 'chat':      _appendChatMessage(sig.payload.text, sig.payload.name, false); break;
            case 'end':       _onPeerEndedCall();                      break;
        }
    }

    /* ═══════════════════════════════════════════════════════
       CONTROLS
       ═══════════════════════════════════════════════════════ */

    /* Toggle Audio */
    function toggleAudio() {
        if (!state.localStream) return;
        state.isAudioOn = !state.isAudioOn;
        state.localStream.getAudioTracks().forEach(t => { t.enabled = state.isAudioOn; });
        const btn = dom['btn-mic'];
        if (btn) {
            btn.classList.toggle('off', !state.isAudioOn);
            btn.classList.toggle('default', state.isAudioOn);
            btn.querySelector('i').className = state.isAudioOn
                ? 'fa-solid fa-microphone'
                : 'fa-solid fa-microphone-slash';
        }
        _toast(state.isAudioOn ? 'মাইক চালু ✅' : 'মাইক বন্ধ 🔇');
    }

    /* Toggle Video */
    function toggleVideo() {
        if (!state.localStream) return;
        state.isVideoOn = !state.isVideoOn;
        state.localStream.getVideoTracks().forEach(t => { t.enabled = state.isVideoOn; });
        const btn = dom['btn-cam'];
        if (btn) {
            btn.classList.toggle('off', !state.isVideoOn);
            btn.classList.toggle('default', state.isVideoOn);
            btn.querySelector('i').className = state.isVideoOn
                ? 'fa-solid fa-video'
                : 'fa-solid fa-video-slash';
        }
        _showLocalPlaceholder(!state.isVideoOn);
        _toast(state.isVideoOn ? 'ক্যামেরা চালু ✅' : 'ক্যামেরা বন্ধ 📷');
    }

    function _showLocalPlaceholder(show) {
        const placeholder = document.getElementById('local-placeholder');
        const localVid    = dom['local-video'];
        if (placeholder) placeholder.style.display = show ? '' : 'none';
        if (localVid)    localVid.style.display     = show ? 'none' : '';
    }

    /* Screen Share */
    async function toggleScreen() {
        if (!state.isSharingScreen) {
            try {
                state.screenStream = await navigator.mediaDevices.getDisplayMedia({ video: true });
                const screenTrack = state.screenStream.getVideoTracks()[0];

                /* Replace video track in peer connection */
                const sender = state.pc.getSenders().find(s => s.track?.kind === 'video');
                if (sender) await sender.replaceTrack(screenTrack);

                /* Show in local video */
                if (dom['local-video']) dom['local-video'].srcObject = state.screenStream;

                screenTrack.onended = () => stopScreenShare();

                state.isSharingScreen = true;
                dom['btn-screen']?.classList.add('active');
                if (dom['rtc-screenshare-banner']) dom['rtc-screenshare-banner'].style.display = '';
                _toast('Screen share শুরু হয়েছে 🖥️');
            } catch (e) {
                if (e.name !== 'NotAllowedError') Toast.error('Screen share করতে পারলো না।');
            }
        } else {
            stopScreenShare();
        }
    }

    async function stopScreenShare() {
        if (!state.isSharingScreen) return;
        state.screenStream?.getTracks().forEach(t => t.stop());

        /* Restore camera track */
        const cameraTrack = state.localStream.getVideoTracks()[0];
        const sender = state.pc.getSenders().find(s => s.track?.kind === 'video');
        if (sender && cameraTrack) await sender.replaceTrack(cameraTrack);

        if (dom['local-video']) dom['local-video'].srcObject = state.localStream;

        state.isSharingScreen = false;
        dom['btn-screen']?.classList.remove('active');
        if (dom['rtc-screenshare-banner']) dom['rtc-screenshare-banner'].style.display = 'none';
        _toast('Screen share বন্ধ হয়েছে।');
    }

    /* Chat Toggle */
    function toggleChat() {
        state.chatOpen = !state.chatOpen;
        dom['rtc-chat-panel']?.classList.toggle('open', state.chatOpen);
        dom['btn-chat']?.classList.toggle('active', state.chatOpen);
        if (state.chatOpen) dom['chat-input']?.focus();
    }

    /* Recording */
    function toggleRecording() {
        if (!state.isRecording) {
            _startRecording();
        } else {
            _stopRecording();
        }
    }

    function _startRecording() {
        if (!state.localStream) return;
        const tracks = [
            ...state.localStream.getTracks(),
            ...(dom['remote-video']?.srcObject?.getTracks() || [])
        ];
        const combined = new MediaStream(tracks);
        state.recordedChunks = [];
        state.mediaRecorder   = new MediaRecorder(combined, { mimeType: 'video/webm;codecs=vp8,opus' });
        state.mediaRecorder.ondataavailable = e => { if (e.data.size > 0) state.recordedChunks.push(e.data); };
        state.mediaRecorder.start(1000);
        state.isRecording = true;
        dom['btn-record']?.classList.add('off');
        if (dom['rtc-recording-indicator']) dom['rtc-recording-indicator'].classList.add('active');
        _toast('Recording শুরু হয়েছে 🔴');
    }

    function _stopRecording() {
        state.mediaRecorder?.stop();
        state.isRecording = false;
        dom['btn-record']?.classList.remove('off');
        if (dom['rtc-recording-indicator']) dom['rtc-recording-indicator'].classList.remove('active');

        state.mediaRecorder.onstop = () => {
            const blob = new Blob(state.recordedChunks, { type: 'video/webm' });
            const url  = URL.createObjectURL(blob);
            const a    = document.createElement('a');
            a.href     = url;
            a.download = `mediconnect-call-${Date.now()}.webm`;
            a.click();
            URL.revokeObjectURL(url);
            _toast('Recording সেভ হয়েছে ✅');
        };
    }

    /* End Call */
    async function endCall() {
        const ok = await Confirm.show('Call শেষ করবেন?', 'danger', 'Call শেষ করুন');
        if (!ok) return;
        _sendSignal('end', {});
        _cleanup();
        window.location.href = `/${state.role}/dashboard.php`;
    }

    /* ── Peer ended call ─────────────────────────────────── */
    function _onPeerEndedCall() {
        _toast(`${state.peerName} Call শেষ করেছেন।`, 'warning');
        setTimeout(() => {
            window.location.href = `/${state.role}/dashboard.php`;
        }, 3000);
    }

    /* ═══════════════════════════════════════════════════════
       CHAT
       ═══════════════════════════════════════════════════════ */
    function sendChatMessage() {
        const input = dom['chat-input'];
        const text  = input?.value.trim();
        if (!text) return;
        input.value = '';

        _appendChatMessage(text, state.myName, true);
        _sendSignal('chat', { text, name: state.myName });
    }

    function _appendChatMessage(text, name, outgoing) {
        const container = dom['chat-messages'];
        if (!container) return;

        const now = new Date().toLocaleTimeString('bn-BD', { hour: '2-digit', minute: '2-digit' });
        const div = document.createElement('div');
        div.className = `rtc-msg ${outgoing ? 'outgoing' : 'incoming'}`;
        div.innerHTML = `
            <div>${_escapeHtml(text)}</div>
            <div class="rtc-msg-meta">${outgoing ? 'আপনি' : _escapeHtml(name)} · ${now}</div>`;
        container.appendChild(div);
        container.scrollTop = container.scrollHeight;

        /* Unread badge when chat closed */
        if (!outgoing && !state.chatOpen) {
            const badge = document.getElementById('chat-badge');
            if (badge) {
                badge.style.display = '';
                badge.textContent = parseInt(badge.textContent || '0') + 1;
            }
        }
        /* Clear badge when opened */
        if (state.chatOpen) {
            const badge = document.getElementById('chat-badge');
            if (badge) { badge.style.display = 'none'; badge.textContent = '0'; }
        }
    }

    /* ═══════════════════════════════════════════════════════
       TIMER
       ═══════════════════════════════════════════════════════ */
    function _startTimer() {
        state.callStartTime = Date.now();
        state.timerInterval = setInterval(() => {
            const elapsed = Math.floor((Date.now() - state.callStartTime) / 1000);
            const h = String(Math.floor(elapsed / 3600)).padStart(2, '0');
            const m = String(Math.floor((elapsed % 3600) / 60)).padStart(2, '0');
            const s = String(elapsed % 60).padStart(2, '0');
            if (dom['call-timer']) dom['call-timer'].textContent = `${h}:${m}:${s}`;
        }, 1000);
    }

    /* ═══════════════════════════════════════════════════════
       QUALITY INDICATOR
       ═══════════════════════════════════════════════════════ */
    function _updateQuality(level) {
        const el = dom['connection-quality'];
        if (!el) return;
        el.className = 'rtc-quality ' + level;
    }

    /* ═══════════════════════════════════════════════════════
       UI HELPERS
       ═══════════════════════════════════════════════════════ */
    function _hideWaiting() {
        if (dom['rtc-waiting']) dom['rtc-waiting'].style.display = 'none';
    }

    function _showError(msg) {
        if (dom['rtc-error-overlay']) dom['rtc-error-overlay'].classList.add('show');
        if (dom['rtc-error-msg'])     dom['rtc-error-msg'].textContent = msg;
    }

    function _toast(msg, type = 'info') {
        const container = dom['rtc-toasts'];
        if (!container) return;
        const div = document.createElement('div');
        div.className = 'rtc-toast';
        div.innerHTML = `<i class="fa-solid fa-circle-info"></i><span>${_escapeHtml(msg)}</span>`;
        container.appendChild(div);
        setTimeout(() => div.remove(), 3000);
    }

    function _escapeHtml(str) {
        return String(str)
            .replace(/&/g,'&amp;').replace(/</g,'&lt;')
            .replace(/>/g,'&gt;').replace(/"/g,'&quot;');
    }

    /* ═══════════════════════════════════════════════════════
       CLEANUP
       ═══════════════════════════════════════════════════════ */
    function _cleanup() {
        clearInterval(state.pollInterval);
        clearInterval(state.timerInterval);
        state.pc?.close();
        state.localStream?.getTracks().forEach(t => t.stop());
        state.screenStream?.getTracks().forEach(t => t.stop());
    }

    /* Page unload — cleanup */
    window.addEventListener('beforeunload', () => {
        if (state.connected) _sendSignal('end', {});
        _cleanup();
    });

    /* ── Public API ──────────────────────────────────────── */
    return { init, toggleAudio, toggleVideo, toggleScreen, toggleChat, endCall, sendChatMessage };

})();

window.RTC = RTC;