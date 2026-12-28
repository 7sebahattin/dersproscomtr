<?php
/**
 * watch_api.php — Öğrenci video izleme takibi (gövde: JSON)
 *
 * POST ?action=start     {item_id, duration}                       -> oturum aç, kaldığı yer + oran
 * POST ?action=beat      {session_id, seq, segs, jumps, pos, wall, hidden}
 * POST ?action=external  {item_id}                                 -> "YouTube'da aç" tıklandı
 *
 * Beat, sekme kapanırken navigator.sendBeacon ile de gelir (bkz. student/video_player.php).
 */

if (session_status() === PHP_SESSION_NONE) session_start();
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../youtube_lib.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'student') {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'Öğrenci girişi gerekli.'], JSON_UNESCAPED_UNICODE);
    exit;
}
$sid = (int)$_SESSION['user_id'];
session_write_close();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'POST gerekli.']);
    exit;
}
$b = json_decode((string)file_get_contents('php://input', false, null, 0, 65536), true);
if (!is_array($b)) $b = [];

try {
    switch ($_GET['action'] ?? '') {
        case 'start':    $out = yt_watch_start($pdo, $sid, (int)($b['item_id'] ?? 0), (int)($b['duration'] ?? 0)); break;
        case 'beat':     $out = yt_watch_beat($pdo, $sid, (int)($b['session_id'] ?? 0), $b); break;
        case 'external': $out = yt_watch_opened_external($pdo, $sid, (int)($b['item_id'] ?? 0)); break;
        default: http_response_code(400); $out = ['ok' => false, 'error' => 'Geçersiz işlem.'];
    }
} catch (Throwable $e) {
    error_log('watch_api: ' . $e->getMessage());
    http_response_code(500);
    $out = ['ok' => false, 'error' => 'Sunucu hatası.'];
}
echo json_encode($out, JSON_UNESCAPED_UNICODE);
