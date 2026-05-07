<?php
// ============================================================
//  MediConnect BD — WebRTC Signaling Server
//  File : api/rtc-signal.php
//  Info : WebSocket-based P2P signaling (via Ratchet or raw)
//
//  NOTE: এই file টা HTTP fallback polling mode এ কাজ করে।
//  Production এ Ratchet (PHP WebSocket lib) ব্যবহার করো।
//  composer require cboden/ratchet
// ============================================================
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');

require_once '../config/constants.php';
require_once '../config/database.php';

$method = $_SERVER['REQUEST_METHOD'];
$roomId = trim($_GET['room'] ?? $_POST['room'] ?? '');
$role   = trim($_GET['role'] ?? $_POST['role'] ?? '');

if (empty($roomId)) {
    http_response_code(400);
    echo json_encode(['error' => 'room_id প্রয়োজন']);
    exit;
}

// ========================
//  GET: pending signals poll
// ========================
if ($method === 'GET') {
    $since = (int)($_GET['since'] ?? 0);

    // DB-based signaling (fallback for non-WS servers)
    $signals = db_rows(
        "SELECT id, signal_type, payload, sender_role, created_at
         FROM rtc_signals
         WHERE room_id = ? AND id > ? AND sender_role != ?
         ORDER BY id ASC LIMIT 20",
        [$roomId, $since, $role]
    );

    $lastId = $since;
    $result = [];
    foreach ($signals as $sig) {
        $result[] = [
            'id'      => (int)$sig['id'],
            'type'    => $sig['signal_type'],
            'payload' => json_decode($sig['payload'], true),
            'from'    => $sig['sender_role'],
        ];
        $lastId = max($lastId, (int)$sig['id']);
    }

    echo json_encode(['success' => true, 'signals' => $result, 'last_id' => $lastId]);
    exit;
}

// ========================
//  POST: send signal
// ========================
if ($method === 'POST') {
    $input = json_decode(file_get_contents('php://input'), true);
    if (!$input) $input = $_POST;

    $signalType = $input['type']    ?? '';
    $rawPayload = $input['payload'] ?? '{}';
    $payload    = is_string($rawPayload) ? $rawPayload : json_encode($rawPayload);

    $allowed = ['offer','answer','candidate','chat','bye','end','joined'];
    if (empty($signalType) || !in_array($signalType, $allowed)) {
        echo json_encode(['success' => false, 'message' => 'signal type প্রয়োজন']);
        exit;
    }

    // Cleanup old signals (> 5 minutes)
    db_run("DELETE FROM rtc_signals WHERE room_id = ? AND created_at < DATE_SUB(NOW(), INTERVAL 5 MINUTE)", [$roomId]);

    $id = db_insert(
        "INSERT INTO rtc_signals (room_id, signal_type, payload, sender_role)
         VALUES (?,?,?,?)",
        [$roomId, $signalType, $payload, $role]
    );

    echo json_encode(['success' => true, 'signal_id' => (int)$id]);
    exit;
}

http_response_code(405);
echo json_encode(['error' => 'Method not allowed']);