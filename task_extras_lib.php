<?php
/**
 * task_extras_lib.php — Görev kartı ekleri (schedule_items)
 *
 *  1) Öğrenci notu: öğrenci, görev girişinde öğretmenine not bırakır.
 *     student_note          notun kendisi (NULL = not yok)
 *     student_note_at       notun yazıldığı / son değiştiği an
 *     student_note_read_at  öğretmenin okuduğu an (NULL = okunmadı → kartta uyarı)
 *  2) Gün içi sıralama: yeni görev her zaman günün SONUNA eklenir (item_order).
 */

const STUDENT_NOTE_MAX = 500;

/** Kolonları garanti eder (idempotent). Hata sayfayı düşürmez. */
function task_extras_ensure_schema(PDO $pdo): void
{
    $cols = [
        'item_order'           => 'INT DEFAULT 0',
        'student_note'         => 'VARCHAR(' . STUDENT_NOTE_MAX . ') NULL DEFAULT NULL',
        'student_note_at'      => 'DATETIME NULL DEFAULT NULL',
        'student_note_read_at' => 'DATETIME NULL DEFAULT NULL',
    ];
    try {
        $have = $pdo->query("SHOW COLUMNS FROM schedule_items")->fetchAll(PDO::FETCH_COLUMN);
        foreach ($cols as $name => $def) {
            if (!in_array($name, $have, true)) {
                $pdo->exec("ALTER TABLE schedule_items ADD COLUMN $name $def");
            }
        }
    } catch (Throwable $e) { /* sayfa eski alanlarla çalışmaya devam eder */ }
}

/** Öğrencinin o günündeki bir sonraki sıra numarası (günün sonu). */
function schedule_next_order(PDO $pdo, int $studentId, string $date): int
{
    $q = $pdo->prepare("SELECT COALESCE(MAX(item_order), 0) + 1 FROM schedule_items WHERE student_id = ? AND date = ?");
    $q->execute([$studentId, $date]);
    return (int)$q->fetchColumn();
}
