<?php
// ============================================================
//  MediConnect BD — WebRTC Video Call Room
//  File : public/video-call.php
// ============================================================
require_once '../config/constants.php';
require_once '../config/database.php';
require_once '../config/webrtc.php';

require_login();

$apptId = (int)($_GET['appt'] ?? 0);
if (!$apptId) {
    set_flash(FLASH_ERROR, 'Appointment ID নেই।');
    redirect('/' . $_SESSION['user_role'] . '/dashboard.php');
}

// Appointment আনো এবং permission check
$appt = db_row(
    "SELECT a.*, 
            pu.name AS patient_name, pu.avatar AS patient_avatar,
            du.name AS doctor_name,  du.avatar AS doctor_avatar,
            d.speciality
     FROM appointments a
     JOIN users pu ON a.patient_id = pu.id
     JOIN doctors d ON a.doctor_id = d.id
     JOIN users du ON d.user_id    = du.id
     WHERE a.id = ? AND a.appt_type = 'online' AND a.status IN ('confirmed','ongoing')",
    [$apptId]
);

if (!$appt) {
    set_flash(FLASH_ERROR, 'Appointment পাওয়া যায়নি বা এটি online appointment নয়।');
    redirect('/' . $_SESSION['user_role'] . '/dashboard.php');
}

// শুধু doctor বা patient নিজেই ঢুকতে পারবে
$isDoctor  = is_role(ROLE_DOCTOR) && (int)$appt['doctor_id'] === (int)db_value("SELECT id FROM doctors WHERE user_id = ?", [$_SESSION['user_id']]);
$isPatient = is_role(ROLE_PATIENT) && (int)$appt['patient_id'] === (int)$_SESSION['user_id'];

if (!$isDoctor && !$isPatient) {
    set_flash(FLASH_ERROR, 'এই call এ access নেই।');
    redirect('/' . $_SESSION['user_role'] . '/dashboard.php');
}

// Status ongoing করো (doctor join করলে)
if ($isDoctor && $appt['status'] === 'confirmed') {
    db_run("UPDATE appointments SET status = 'ongoing', started_at = NOW() WHERE id = ?", [$apptId]);
}

$myName    = $_SESSION['user_name'];
$myAvatar  = $_SESSION['user_avatar'] ?? 'default-avatar.png';
$roomId    = $appt['room_id'];
$iceConfig = webrtc_config_json();
$userRole  = $_SESSION['user_role'];
?>
<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Video Consultation — <?= APP_NAME ?></title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link rel="stylesheet" href="<?= ASSET_URL ?>/css/rtc.css">
    <style>
        body { background: #0a0a0f; color: #fff; height: 100vh; overflow: hidden; }
        .video-container { position: relative; background: #1a1a2e; border-radius: 16px; overflow: hidden; min-height: 420px; }
        #remoteVideo { position: absolute; inset: 0; width: 100%; height: 100%; object-fit: cover; background: #0d0d1a; display: block; }
        #localVideo  { position: absolute; bottom: 16px; right: 16px; width: 180px; height: 130px;
                       object-fit: cover; border-radius: 12px; border: 2px solid rgba(255,255,255,.3); z-index: 10; display: none; }
        .control-bar { background: rgba(255,255,255,.08); backdrop-filter: blur(10px);
                       border-radius: 50px; padding: 12px 24px; }
        .ctrl-btn { width: 52px; height: 52px; border-radius: 50%; border: none; cursor: pointer;
                    font-size: 1.1rem; transition: all .2s; }
        .ctrl-btn:hover { transform: scale(1.1); }
        .ctrl-btn.active   { background: #dc3545; color: #fff; }
        .ctrl-btn.inactive { background: rgba(255,255,255,.15); color: #fff; }
        .chat-panel { background: #12121f; border-radius: 16px; height: calc(100vh - 120px); display: flex; flex-direction: column; }
        .chat-messages { flex: 1; overflow-y: auto; padding: 16px; }
        .chat-bubble { max-width: 85%; padding: 8px 14px; border-radius: 16px; margin-bottom: 8px; font-size: .875rem; }
        .chat-bubble.me  { background: #0d6efd; margin-left: auto; border-bottom-right-radius: 4px; }
        .chat-bubble.them{ background: #2a2a3e; border-bottom-left-radius: 4px; }
        .status-badge { position: absolute; top: 16px; left: 16px; z-index: 10; }
        .avatar-placeholder { position: absolute; inset: 0; display: flex; align-items: center; justify-content: center;
                               flex-direction: column; gap: 12px; z-index: 5; background: #1a1a2e; }
        .denied-overlay { position: absolute; inset: 0; display: none; align-items: center; justify-content: center;
                          flex-direction: column; gap: 14px; z-index: 6; background: #0d0d1a; text-align: center; }
        .denied-overlay.show { display: flex; }
        .denied-icon { width: 72px; height: 72px; background: rgba(220,53,69,.15); border-radius: 50%;
                       display: flex; align-items: center; justify-content: center; font-size: 1.8rem; color: #dc3545; }
        #connectionStatus { font-size: .75rem; }
        .timer { font-variant-numeric: tabular-nums; }
    </style>
</head>
<body>

<div class="container-fluid h-100 py-3 px-4">
    <div class="row h-100 g-3">

        <!-- Main Video Area -->
        <div class="col-lg-9 d-flex flex-column gap-3">

            <!-- Top bar -->
            <div class="d-flex align-items-center justify-content-between px-1">
                <div class="d-flex align-items-center gap-3">
                    <i class="fa-solid fa-stethoscope text-primary fs-5"></i>
                    <span class="fw-medium"><?= APP_NAME ?></span>
                    <span class="badge bg-success" id="connectionStatus">Connecting...</span>
                </div>
                <div class="d-flex align-items-center gap-3 text-white-50 small">
                    <span><?php echo $isDoctor ? 'Dr. ' . h($appt['patient_name']) : 'Dr. ' . h($appt['doctor_name']); ?></span>
                    <span class="timer fw-bold text-white" id="callTimer">00:00</span>
                </div>
            </div>

            <!-- Video -->
            <div class="video-container flex-grow-1 position-relative" style="min-height: 420px;">
                <video id="remoteVideo" autoplay playsinline></video>
                <video id="localVideo"  autoplay playsinline muted></video>

                <!-- Remote avatar placeholder (shown until video connects) -->
                <div class="avatar-placeholder" id="remotePlaceholder">
                    <img src="<?= AVATAR_URL ?>/<?= h($isDoctor ? $appt['patient_avatar'] : $appt['doctor_avatar']) ?>"
                         class="rounded-circle" width="80" height="80" style="object-fit:cover;">
                    <span class="text-white-50">
                        <?= $isDoctor ? h($appt['patient_name']) : 'Dr. ' . h($appt['doctor_name']) ?>
                    </span>
                    <div class="spinner-grow spinner-grow-sm text-primary" role="status"></div>
                </div>

                <!-- Camera/Mic denied overlay -->
                <div class="denied-overlay" id="deniedOverlay">
                    <div class="denied-icon"><i class="fa-solid fa-video-slash"></i></div>
                    <div>
                        <p class="fw-bold text-white mb-1">Camera/Mic Access Denied</p>
                        <p class="text-white-50 small mb-3">Browser এ camera ও microphone permission দিন, তারপর পেজ refresh করুন।</p>
                        <button class="btn btn-sm btn-outline-light" onclick="location.reload()">
                            <i class="fa-solid fa-rotate-right me-1"></i> আবার চেষ্টা করুন
                        </button>
                    </div>
                </div>

                <div class="status-badge">
                    <span class="badge bg-danger" id="recBadge" style="display:none;">
                        <i class="fa-solid fa-circle me-1" style="font-size:8px;"></i> REC
                    </span>
                </div>
            </div>

            <!-- Controls -->
            <div class="d-flex justify-content-center">
                <div class="control-bar d-flex align-items-center gap-3">
                    <button class="ctrl-btn inactive" id="btnMic" title="Mic">
                        <i class="fa-solid fa-microphone"></i>
                    </button>
                    <button class="ctrl-btn inactive" id="btnCam" title="Camera">
                        <i class="fa-solid fa-video"></i>
                    </button>
                    <button class="ctrl-btn inactive" id="btnShare" title="Screen Share">
                        <i class="fa-solid fa-desktop"></i>
                    </button>
                    <button class="ctrl-btn inactive" id="btnRecord" title="Record">
                        <i class="fa-solid fa-circle-dot"></i>
                    </button>
                    <button class="ctrl-btn inactive" id="btnChat" title="Chat">
                        <i class="fa-solid fa-comment"></i>
                    </button>
                    <button class="ctrl-btn active" id="btnEnd" title="End Call"
                            style="width:64px;height:64px;font-size:1.3rem;">
                        <i class="fa-solid fa-phone-slash"></i>
                    </button>
                </div>
            </div>
        </div>

        <!-- Chat Panel -->
        <div class="col-lg-3">
            <div class="chat-panel">
                <div class="p-3 border-bottom border-secondary">
                    <h6 class="mb-0 fw-bold">
                        <i class="fa-solid fa-comments me-2 text-primary"></i>Chat
                    </h6>
                </div>
                <div class="chat-messages" id="chatMessages">
                    <div class="text-center text-white-50 small py-3">
                        Call শুরু হলে chat করুন...
                    </div>
                </div>
                <div class="p-3 border-top border-secondary">
                    <div class="input-group">
                        <input type="text" id="chatInput" class="form-control form-control-sm bg-dark text-white border-secondary"
                               placeholder="Message লিখুন..." maxlength="500">
                        <button class="btn btn-primary btn-sm" id="sendBtn">
                            <i class="fa-solid fa-paper-plane"></i>
                        </button>
                    </div>
                </div>
            </div>
        </div>

    </div>
</div>

<!-- End Call Confirmation Modal -->
<div class="modal fade" id="endCallModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content bg-dark text-white border-secondary">
            <div class="modal-body text-center p-4">
                <i class="fa-solid fa-phone-slash text-danger fs-1 mb-3 d-block"></i>
                <h5>Call শেষ করবেন?</h5>
                <p class="text-white-50 small">Call শেষ হলে উভয় পক্ষ সংযোগ বিচ্ছিন্ন হবে।</p>
                <div class="d-flex gap-2 justify-content-center mt-3">
                    <button class="btn btn-outline-secondary" data-bs-dismiss="modal">ফিরে যাও</button>
                    <button class="btn btn-danger" id="confirmEndCall">
                        <i class="fa-solid fa-phone-slash me-1"></i> Call শেষ করুন
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
// ============================================================
//  MediConnect BD — WebRTC Video Call (HTTP Polling Signaling)
// ============================================================
const ICE_CONFIG = <?= $iceConfig ?>;
const ROOM_ID    = <?= json_encode($roomId) ?>;
const USER_ROLE  = <?= json_encode($userRole) ?>;
const APPT_ID    = <?= $apptId ?>;
const API_BASE   = <?= json_encode(APP_URL) ?>;
const MY_NAME    = <?= json_encode($myName) ?>;

let localStream, peerConnection, mediaRecorder, recordedChunks = [];
let micOn = true, camOn = true, callStartTime = null, timerInterval = null;
let pollInterval = null, lastSignalId = 0, peerConnected = false;

const localVideo  = document.getElementById('localVideo');
const remoteVideo = document.getElementById('remoteVideo');
const placeholder = document.getElementById('remotePlaceholder');
const statusBadge = document.getElementById('connectionStatus');

// ========================
//  HTTP Signaling Helpers
// ========================
async function sendSignal(type, payload) {
    try {
        await fetch(API_BASE + '/api/rtc-signal.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                room:    ROOM_ID,
                role:    USER_ROLE,
                type:    type,
                payload: JSON.stringify(payload)
            })
        });
    } catch(e) { console.error('[Signal] send error:', e); }
}

async function pollSignals() {
    try {
        const res  = await fetch(`${API_BASE}/api/rtc-signal.php?room=${encodeURIComponent(ROOM_ID)}&role=${USER_ROLE}&since=${lastSignalId}`);
        const data = await res.json();
        if (!data.signals || !data.signals.length) return;
        lastSignalId = data.last_id || lastSignalId;
        for (const sig of data.signals) {
            await handleSignal(sig);
        }
    } catch(e) { /* silent — network hiccup */ }
}

async function handleSignal(sig) {
    switch (sig.type) {
        case 'offer':
            if (!peerConnection) createPeer();
            await peerConnection.setRemoteDescription(new RTCSessionDescription(sig.payload.sdp));
            const answer = await peerConnection.createAnswer();
            await peerConnection.setLocalDescription(answer);
            await sendSignal('answer', { sdp: answer });
            break;
        case 'answer':
            if (peerConnection && peerConnection.signalingState !== 'stable') {
                await peerConnection.setRemoteDescription(new RTCSessionDescription(sig.payload.sdp));
            }
            break;
        case 'candidate':
            if (peerConnection && sig.payload.candidate) {
                try { await peerConnection.addIceCandidate(new RTCIceCandidate(sig.payload.candidate)); }
                catch(e) { console.warn('[ICE]', e); }
            }
            break;
        case 'chat':
            appendChat(sig.payload.text, false, sig.payload.name);
            break;
        case 'end':
            updateStatus('Call শেষ হয়েছে', 'secondary');
            setTimeout(() => window.location.href = API_BASE + '/app/views/' + USER_ROLE + '/dashboard.php', 2000);
            break;
    }
}

// ========================
//  Start Local Media
// ========================
async function startMedia() {
    try {
        localStream = await navigator.mediaDevices.getUserMedia({ video: true, audio: true });
        localVideo.srcObject = localStream;
        localVideo.style.display = 'block'; // show local video pip
        updateStatus('অপেক্ষা করুন...', 'warning');

        // Start polling immediately
        pollInterval = setInterval(pollSignals, 1500);

        // Patient joins → doctor কে signal + DB notification পাঠাও
        if (USER_ROLE === 'patient') {
            await sendSignal('joined', { name: MY_NAME, appt_id: APPT_ID });
            try {
                await fetch(API_BASE + '/api/notify.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        type:    'custom',
                        channel: 'db',
                        user_id: <?= (int)db_value("SELECT user_id FROM doctors WHERE id = ?", [$appt['doctor_id']]) ?>,
                        title:   'ভিডিও কল শুরু হচ্ছে',
                        message: '<?= addslashes($appt['patient_name']) ?> video call এ অপেক্ষা করছেন।'
                    })
                });
            } catch(e) { /* silent */ }
        }

        // Doctor creates offer after a short delay (gives patient time to load)
        if (USER_ROLE === 'doctor') {
            setTimeout(async () => {
                createPeer();
                const offer = await peerConnection.createOffer({ offerToReceiveAudio: true, offerToReceiveVideo: true });
                await peerConnection.setLocalDescription(offer);
                await sendSignal('offer', { sdp: offer });
            }, 1500);
        }
    } catch (err) {
        updateStatus('Camera/Mic access denied', 'danger');
        console.error('[Media]', err);
        // Show denied overlay and hide the waiting placeholder
        document.getElementById('deniedOverlay').classList.add('show');
        document.getElementById('remotePlaceholder').style.display = 'none';
    }
}

// ========================
//  PeerConnection
// ========================
function createPeer() {
    if (peerConnection) return; // already created
    peerConnection = new RTCPeerConnection(ICE_CONFIG);
    localStream.getTracks().forEach(t => peerConnection.addTrack(t, localStream));

    peerConnection.ontrack = (event) => {
        remoteVideo.srcObject = event.streams[0];
        remoteVideo.style.display = 'block';
        document.getElementById('remotePlaceholder').style.display = 'none';
        startTimer();
        peerConnected = true;
        updateStatus('সংযুক্ত ✅', 'success');
    };

    peerConnection.onicecandidate = (event) => {
        if (event.candidate) {
            sendSignal('candidate', { candidate: event.candidate });
        }
    };

    peerConnection.onconnectionstatechange = () => {
        const s = peerConnection.connectionState;
        console.log('[RTC] state:', s);
        if (s === 'disconnected' || s === 'failed') {
            updateStatus('সংযোগ বিচ্ছিন্ন', 'secondary');
        } else if (s === 'connected') {
            updateStatus('সংযুক্ত ✅', 'success');
        }
    };
}

// ========================
//  Controls
// ========================
document.getElementById('btnMic').addEventListener('click', () => {
    if (!localStream) return;
    micOn = !micOn;
    localStream.getAudioTracks().forEach(t => t.enabled = micOn);
    toggleBtn('btnMic', micOn, 'fa-microphone', 'fa-microphone-slash');
});

document.getElementById('btnCam').addEventListener('click', () => {
    if (!localStream) return;
    camOn = !camOn;
    localStream.getVideoTracks().forEach(t => t.enabled = camOn);
    toggleBtn('btnCam', camOn, 'fa-video', 'fa-video-slash');
});

document.getElementById('btnShare').addEventListener('click', async () => {
    if (!peerConnection) return;
    try {
        const screen = await navigator.mediaDevices.getDisplayMedia({ video: true });
        const sender = peerConnection.getSenders().find(s => s.track && s.track.kind === 'video');
        if (sender) {
            await sender.replaceTrack(screen.getTracks()[0]);
            screen.getTracks()[0].onended = async () => {
                await sender.replaceTrack(localStream.getVideoTracks()[0]);
            };
        }
    } catch(e) { console.log('Screen share cancelled'); }
});

document.getElementById('btnRecord').addEventListener('click', () => {
    if (!localStream) return;
    if (!mediaRecorder || mediaRecorder.state === 'inactive') {
        recordedChunks = [];
        mediaRecorder = new MediaRecorder(localStream);
        mediaRecorder.ondataavailable = e => { if (e.data.size > 0) recordedChunks.push(e.data); };
        mediaRecorder.onstop = () => {
            const blob = new Blob(recordedChunks, { type: 'video/webm' });
            const a = document.createElement('a');
            a.href = URL.createObjectURL(blob);
            a.download = 'consultation_' + APPT_ID + '.webm';
            a.click();
        };
        mediaRecorder.start();
        document.getElementById('recBadge').style.display = 'inline';
        document.getElementById('btnRecord').classList.replace('inactive', 'active');
    } else {
        mediaRecorder.stop();
        document.getElementById('recBadge').style.display = 'none';
        document.getElementById('btnRecord').classList.replace('active', 'inactive');
    }
});

document.getElementById('btnEnd').addEventListener('click', () => {
    new bootstrap.Modal(document.getElementById('endCallModal')).show();
});

document.getElementById('confirmEndCall').addEventListener('click', async () => {
    await sendSignal('end', {});
    await fetch(API_BASE + '/api/book.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ action: 'end_call', appt_id: APPT_ID })
    }).catch(() => {});
    endCall();
});

function endCall() {
    clearInterval(pollInterval);
    clearInterval(timerInterval);
    peerConnection?.close();
    localStream?.getTracks().forEach(t => t.stop());
    window.location.href = API_BASE + '/app/views/' + USER_ROLE + '/dashboard.php?call_ended=1';
}

window.addEventListener('beforeunload', () => {
    if (peerConnected) sendSignal('end', {});
    clearInterval(pollInterval);
    peerConnection?.close();
    localStream?.getTracks().forEach(t => t.stop());
});

// ========================
//  Chat
// ========================
document.getElementById('sendBtn').addEventListener('click', sendChat);
document.getElementById('chatInput').addEventListener('keydown', e => {
    if (e.key === 'Enter') sendChat();
});

function sendChat() {
    const input = document.getElementById('chatInput');
    const msg   = input.value.trim();
    if (!msg) return;
    appendChat(msg, true, MY_NAME);
    sendSignal('chat', { text: msg, name: MY_NAME });
    input.value = '';
}

function appendChat(message, isMe, senderName = '') {
    const box  = document.getElementById('chatMessages');
    // Remove placeholder text on first message
    const placeholder = box.querySelector('.text-center.text-white-50');
    if (placeholder) placeholder.remove();

    const wrap = document.createElement('div');
    wrap.className = 'd-flex flex-column ' + (isMe ? 'align-items-end' : 'align-items-start') + ' mb-2';
    if (!isMe && senderName) {
        const name = document.createElement('small');
        name.className = 'text-white-50 mb-1 ms-1';
        name.textContent = senderName;
        wrap.appendChild(name);
    }
    const bubble = document.createElement('div');
    bubble.className = 'chat-bubble ' + (isMe ? 'me' : 'them');
    bubble.textContent = message;
    wrap.appendChild(bubble);
    box.appendChild(wrap);
    box.scrollTop = box.scrollHeight;
}

// ========================
//  Helpers
// ========================
function toggleBtn(id, state, iconOn, iconOff) {
    const btn  = document.getElementById(id);
    if (!btn) return;
    const icon = btn.querySelector('i');
    btn.className = 'ctrl-btn ' + (state ? 'inactive' : 'active');
    icon.className = 'fa-solid ' + (state ? iconOn : iconOff);
}

function updateStatus(text, type) {
    statusBadge.className = 'badge bg-' + type;
    statusBadge.textContent = text;
}

function startTimer() {
    if (callStartTime) return;
    callStartTime = Date.now();
    timerInterval = setInterval(() => {
        const elapsed = Math.floor((Date.now() - callStartTime) / 1000);
        const m = String(Math.floor(elapsed / 60)).padStart(2, '0');
        const s = String(elapsed % 60).padStart(2, '0');
        document.getElementById('callTimer').textContent = `${m}:${s}`;
    }, 1000);
}

// ========================
//  Init
// ========================
startMedia();
</script>
</body>
</html>