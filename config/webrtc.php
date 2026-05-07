<?php
// ============================================================
//  MediConnect BD — WebRTC / TURN Server Configuration
//  File : config/webrtc.php
// ============================================================
require_once __DIR__ . '/constants.php';

/**
 * ICE Server config — STUN + TURN
 * Frontend JS এ এই array টা JSON হিসেবে পাঠানো হবে
 */
function get_ice_servers(): array {
    return [
        // Google STUN (free, public)
        [
            'urls' => STUN_SERVER,
        ],
        // TURN server (NAT traversal এর জন্য দরকার)
        [
            'urls'       => TURN_SERVER_URL,
            'username'   => TURN_USERNAME,
            'credential' => TURN_CREDENTIAL,
        ],
    ];
}

/**
 * Unique video room ID তৈরি করা
 * Usage: $roomId = create_room_id($appointmentId);
 */
function create_room_id(int $appointmentId): string {
    return WEBRTC_ROOM_PREFIX . $appointmentId . '_' . generate_token(8);
}

/**
 * Room এর ICE config JSON return করে (API endpoint এ ব্যবহার)
 */
function webrtc_config_json(): string {
    return json_encode([
        'iceServers' => get_ice_servers(),
        'iceCandidatePoolSize' => 10,
    ], JSON_PRETTY_PRINT);
}