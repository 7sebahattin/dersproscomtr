<?php
/**
 * youtube_api.php — YouTube modülü (koç/admin tarafı)
 *
 * GET  library_tree   [scope=mine|system] [maarif=1]                 -> alan > ders + sayılar
 * GET  library        [scope] [category_id|subject_id|topic_id] [q] [maarif] -> video listesi
 * POST resolve        input                                          -> kind: videos | channels
 * POST channel        channel_id                                     -> kanalın oynatma listeleri
 * POST playlist       playlist_id                                    -> videolar + tahmini dersler
 * POST classify       videos(json, en çok 40) subject_ids(json) context -> konu eşleştirmesi
 * POST save           items(json, en çok 500)                        -> kütüphaneye ekle
 * POST quick_add      url topic_id [note] [maarif]                   -> tek link ekle, kaydı döndür
 * POST update         id title topic_id [note] [maarif]
 * POST delete         id
 * GET  report         student_id from to
 * GET  report_sessions student_id item_id
 */

if (session_status() === PHP_SESSION_NONE) session_start();
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../youtube_lib.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function yt_out(array $d, int $code = 200): void
{
    http_response_code($code);
    echo json_encode($d, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

if (!education_can_manage_resources()) yt_out(['ok' => false, 'error' => 'Öğretmen girişi gerekli.'], 401);
$uid     = (int)$_SESSION['user_id'];
$isAdmin = education_is_admin();
session_write_close(); // AI/YouTube çağrıları uzun sürebilir; öğretmenin diğer sayfaları kilitlenmesin

$action = (string)($_REQUEST['action'] ?? '');
$str    = fn(string $k): string => is_string($_REQUEST[$k] ?? null) ? trim($_REQUEST[$k]) : '';
$int    = fn(string $k): int => (int)$str($k);
$json   = function (string $k) use ($str): array { $j = json_decode($str($k), true); return is_array($j) ? $j : []; };

$readOnly = ['library_tree', 'library', 'report', 'report_sessions'];
if (!in_array($action, $readOnly, true) && $_SERVER['REQUEST_METHOD'] !== 'POST') yt_out(['ok' => false, 'error' => 'POST gerekli.'], 405);

/** Video listesini arayüz biçimine getirir + "kütüphanede var" bilgisi. */
$present = function (array $videos) use ($pdo): array {
    $ex = yt_library_existing($pdo, array_column($videos, 'video_id'));
    return array_map(fn($v) => $v + ['maarif' => str_contains(yt_norm($v['title']), 'maarif'), 'existing' => $ex[$v['video_id']] ?? []], $videos);
};
/** Başlıklardan ders tahmini (gerekirse AI). */
$detect = function (string $context, array $videos) use ($pdo, $uid, $isAdmin): array {
    $index  = yt_subject_index($pdo, $uid, $isAdmin);
    $titles = array_column($videos, 'title');
    return yt_detect_subjects($index, $context, $titles) ?: yt_detect_subjects_ai($pdo, $index, $context, $titles);
};
$ownStudent = function (int $sid) use ($pdo, $uid, $isAdmin): bool {
    if ($sid <= 0) return false;
    if ($isAdmin) return true;
    $st = $pdo->prepare("SELECT 1 FROM coaching_relationships WHERE teacher_id = ? AND student_id = ? LIMIT 1");
    $st->execute([$uid, $sid]);
    return (bool)$st->fetchColumn();
};

try {
    set_time_limit(120);
    education_ensure_schema($pdo);
    yt_ensure_schema($pdo);

    switch ($action) {

        case 'library_tree':
            yt_out(['ok' => true, 'data' => yt_library_tree($pdo, $uid, $str('scope') === 'mine' ? 'mine' : 'system', $int('maarif') === 1)]);

        case 'library':
            yt_out(['ok' => true, 'is_admin' => $isAdmin, 'data' => yt_library_list($pdo, $uid, [
                'scope' => $str('scope'), 'category_id' => $int('category_id'), 'subject_id' => $int('subject_id'),
                'topic_id' => $int('topic_id'), 'q' => mb_substr($str('q'), 0, 100), 'maarif' => $int('maarif') === 1,
            ])]);

        case 'resolve':
            $p = yt_parse_input($str('input'));
            if ($p['kind'] === 'video') {
                $d = ['video_id' => $p['value']] + yt_one_video($pdo, $p['value']);
                yt_out(['ok' => true, 'kind' => 'videos', 'title' => $d['title'], 'channel' => $d['channel'],
                        'videos' => $present([$d]), 'subject_ids' => $detect($d['title'], [$d]), 'truncated' => false, 'hidden' => 0]);
            }
            if ($p['kind'] === 'playlist') {
                $pl = yt_playlist_videos($pdo, $p['value']);
                yt_out(['ok' => true, 'kind' => 'videos', 'subject_ids' => $detect($pl['title'], $pl['videos']), 'videos' => $present($pl['videos'])] + $pl);
            }
            yt_out(['ok' => true, 'kind' => 'channels', 'channels' => yt_find_channels($pdo, $p)]);

        case 'channel':
            yt_out(['ok' => true, 'playlists' => yt_channel_playlists($pdo, $str('channel_id'))]);

        case 'playlist':
            $pl = yt_playlist_videos($pdo, $str('playlist_id'));
            yt_out(['ok' => true, 'kind' => 'videos', 'subject_ids' => $detect($pl['title'], $pl['videos']), 'videos' => $present($pl['videos'])] + $pl);

        case 'classify':
            $videos = [];
            foreach (array_slice($json('videos'), 0, 40) as $v) {
                if (is_array($v) && preg_match('/^[A-Za-z0-9_-]{11}$/', (string)($v['video_id'] ?? ''))) {
                    $videos[] = ['video_id' => (string)$v['video_id'], 'title' => mb_substr((string)($v['title'] ?? ''), 0, 255)];
                }
            }
            $index = yt_subject_index($pdo, $uid, $isAdmin);
            $subjects = array_intersect_key($index, array_flip(array_slice(array_map('intval', $json('subject_ids')), 0, 6)));
            if (!$videos || !$subjects) yt_out(['ok' => false, 'error' => 'Önce alan ve ders seçilmeli.']);
            $r = yt_classify($pdo, $videos, $subjects, mb_substr($str('context'), 0, 200));
            yt_out(['ok' => true, 'map' => (object)$r['map'], 'source' => $r['source'], 'provider' => $r['provider'], 'ai_error' => $r['ai_error']]);

        case 'save':
            $items = array_slice($json('items'), 0, YT_MAX_IMPORT);
            $valid = []; $topicOk = [];
            foreach ($items as $i => $it) {
                $vid = is_array($it) ? (string)($it['video_id'] ?? '') : ''; $tid = is_array($it) ? (int)($it['topic_id'] ?? 0) : 0;
                if (!preg_match('/^[A-Za-z0-9_-]{11}$/', $vid) || $tid <= 0) continue;
                $topicOk[$tid] ??= yt_topic_visible($pdo, $tid, $uid, $isAdmin);
                if ($topicOk[$tid]) $valid[] = $it + ['sort' => $i];
            }
            if (!$valid) yt_out(['ok' => false, 'error' => 'Kaydedilecek video yok (konusu seçilmemiş olabilir).']);
            // Süre/kanal istemciden değil YouTube'dan alınır (50 video = 1 kota birimi)
            $det = [];
            if (yt_api_key($pdo)) $det = yt_video_details($pdo, array_column($valid, 'video_id'));
            else foreach (array_slice($valid, 0, 5) as $it) { $o = yt_oembed($it['video_id']); if ($o) $det[$it['video_id']] = $o; }
            $added = 0; $dup = 0; $missing = 0;
            $pdo->beginTransaction();
            foreach ($valid as $it) {
                $d = $det[$it['video_id']] ?? null;
                if (!$d) { $missing++; continue; }
                $r = yt_library_add($pdo, $uid, [
                    'video_id' => $it['video_id'], 'topic_id' => (int)$it['topic_id'], 'title' => is_string($it['title'] ?? null) ? $it['title'] : $d['title'],
                    'yt_title' => $d['title'], 'channel' => $d['channel'], 'duration' => $d['duration'], 'playable' => $d['playable'],
                    'maarif' => !empty($it['maarif']), 'note' => is_string($it['note'] ?? null) ? $it['note'] : '', 'sort' => $it['sort'],
                ]);
                $r['created'] ? $added++ : $dup++;
            }
            $pdo->commit();
            yt_out(['ok' => true, 'added' => $added, 'duplicate' => $dup, 'missing' => $missing]);

        case 'quick_add':
            $p = yt_parse_input($str('url'));
            $vid = $p['kind'] === 'video' ? $p['value'] : ($p['video_id'] ?? null);
            if (!$vid) yt_out(['ok' => false, 'error' => 'Tek bir video linki yapıştır. Liste ve kanallar için YouTube sayfasını kullan.']);
            $tid = $int('topic_id');
            if (!yt_topic_visible($pdo, $tid, $uid, $isAdmin)) yt_out(['ok' => false, 'error' => 'Önce alan, ders ve konu seç.']);
            $d = yt_one_video($pdo, $vid);
            $r = yt_library_add($pdo, $uid, ['video_id' => $vid, 'topic_id' => $tid, 'title' => $d['title'], 'yt_title' => $d['title'], 'channel' => $d['channel'],
                'duration' => $d['duration'], 'playable' => $d['playable'], 'note' => $str('note'),
                'maarif' => $int('maarif') === 1 || str_contains(yt_norm($d['title']), 'maarif')]);
            yt_out(['ok' => true, 'created' => $r['created'], 'item' => yt_library_list($pdo, $uid, ['id' => $r['id']])[0] ?? null]);

        case 'update':
            $id = $int('id'); $tid = $int('topic_id'); $title = mb_substr($str('title'), 0, 255);
            if (!yt_library_owned($pdo, $id, $uid, $isAdmin)) yt_out(['ok' => false, 'error' => 'Yalnızca kendi eklediğin videoyu düzenleyebilirsin.'], 403);
            if ($title === '' || !yt_topic_visible($pdo, $tid, $uid, $isAdmin)) yt_out(['ok' => false, 'error' => 'Başlık ve konu zorunlu.']);
            $cl = $pdo->prepare("SELECT o.id, o.is_active FROM yt_library o JOIN yt_library me ON me.video_id = o.video_id AND me.id <> o.id WHERE me.id = ? AND o.edu_topic_id = ?");
            $cl->execute([$id, $tid]);
            if ($o = $cl->fetch(PDO::FETCH_ASSOC)) {
                if ((int)$o['is_active'] === 1) yt_out(['ok' => false, 'error' => 'Bu video o konuda zaten var.']);
                // Silinmiş kayıt konuyu işgal ediyor: ona bağlı görevler bu kayda taşınır, eski satır kalkar
                $pdo->prepare("UPDATE schedule_items SET yt_library_id = ? WHERE yt_library_id = ?")->execute([$id, (int)$o['id']]);
                $pdo->prepare("DELETE FROM yt_library WHERE id = ?")->execute([(int)$o['id']]);
            }
            $pdo->prepare("UPDATE yt_library SET title = ?, edu_topic_id = ?, note = ?, is_maarif = ? WHERE id = ?")
                ->execute([$title, $tid, mb_substr($str('note'), 0, 255) ?: null, $int('maarif') === 1 ? 1 : 0, $id]);
            yt_out(['ok' => true, 'item' => yt_library_list($pdo, $uid, ['id' => $id])[0] ?? null]);

        case 'delete':
            $id = $int('id');
            if (!yt_library_owned($pdo, $id, $uid, $isAdmin)) yt_out(['ok' => false, 'error' => 'Yalnızca kendi eklediğin videoyu silebilirsin.'], 403);
            // Yumuşak silme: daha önce öğrencilere verilmiş görevler oynamaya devam eder
            $pdo->prepare("UPDATE yt_library SET is_active = 0 WHERE id = ?")->execute([$id]);
            yt_out(['ok' => true]);

        case 'report':
            $sid = $int('student_id');
            if (!$ownStudent($sid)) yt_out(['ok' => false, 'error' => 'Öğrenci bulunamadı.'], 403);
            $isDate = fn(string $d): bool => preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) === 1;
            $from = $isDate($str('from')) ? $str('from') : date('Y-m-d', strtotime('-30 days'));
            $to   = $isDate($str('to'))   ? $str('to')   : date('Y-m-d', strtotime('+7 days'));
            yt_out(['ok' => true, 'from' => $from, 'to' => $to] + yt_report($pdo, $sid, $from, $to));

        case 'report_sessions':
            $sid = $int('student_id');
            if (!$ownStudent($sid)) yt_out(['ok' => false, 'error' => 'Öğrenci bulunamadı.'], 403);
            yt_out(['ok' => true, 'data' => yt_report_sessions($pdo, $sid, $int('item_id'))]);

        default:
            yt_out(['ok' => false, 'error' => 'Geçersiz işlem.'], 400);
    }
} catch (YtException $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    yt_out(['ok' => false, 'error' => $e->getMessage()]);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('youtube_api: ' . $e->getMessage());
    yt_out(['ok' => false, 'error' => 'Sunucu hatası.'], 500);
}
