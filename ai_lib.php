<?php
/**
 * ai_lib.php — Yapay zeka katmanı: çok sağlayıcılı, otomatik geçişli (failover)
 *
 * Tüm sağlayıcılar OpenAI uyumlu /chat/completions ucuyla çağrılır (Gemini, Groq,
 * Mistral, OpenRouter, Cerebras ... hepsi bu biçimi destekler). Yeni sağlayıcı
 * eklemek kod değil, admin/ai_ayarlari.php üzerinden kayıt işidir.
 *
 * Geçiş kuralı: sağlayıcılar priority sırasıyla denenir. Limit dolunca (429)
 * ya da hata alınca sağlayıcı bir süre dinlendirilir (cooldown_until) ve istek
 * AYNI ANDA sıradakine gider; çağıran taraf bunu fark etmez.
 *
 * Çağıran modüller yalnızca ai_chat() / ai_chat_json() kullanır (YouTube konu
 * eşleştirme bugün, koç asistanı ileride).
 */

require_once __DIR__ . '/app_settings_lib.php';

function ai_ensure_schema(PDO $pdo): void
{
    static $done = false;
    if ($done) return;
    $pdo->exec("CREATE TABLE IF NOT EXISTS ai_providers (
        id             INT AUTO_INCREMENT PRIMARY KEY,
        name           VARCHAR(60)  NOT NULL,
        base_url       VARCHAR(255) NOT NULL,
        model          VARCHAR(120) NOT NULL,
        api_key_enc    TEXT         NOT NULL,
        priority       INT          NOT NULL DEFAULT 10,
        is_active      TINYINT(1)   NOT NULL DEFAULT 1,
        cooldown_until DATETIME     NULL DEFAULT NULL,
        last_error     VARCHAR(255) NULL DEFAULT NULL,
        last_used_at   DATETIME     NULL DEFAULT NULL,
        usage_date     DATE         NULL DEFAULT NULL,
        ok_today       INT          NOT NULL DEFAULT 0,
        fail_today     INT          NOT NULL DEFAULT 0,
        created_at     DATETIME     DEFAULT CURRENT_TIMESTAMP,
        KEY idx_aip_order (is_active, priority, id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci");
    $done = true;
}

// ── Anahtar saklama ─────────────────────────────────────────────────────────
// API anahtarları DB'de şifreli durur: şifreleme anahtarı secrets.php'deki
// DB_PASSWORD'dan türetilir, yani SQL yedeği tek başına ele geçse bile okunamaz.
// DB şifresi değişirse anahtarların admin panelinden yeniden girilmesi gerekir.

function ai_secret_encrypt(string $plain): string
{
    $key = hash('sha256', 'derspros-ai|' . DB_PASSWORD, true);
    $iv  = random_bytes(12);
    $ct  = openssl_encrypt($plain, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag);
    return base64_encode($iv . $tag . $ct);
}

/** Çözülemezse (DB şifresi değişmiş / bozuk veri) null döner. */
function ai_secret_decrypt(?string $enc): ?string
{
    $raw = base64_decode((string)$enc, true);
    if ($raw === false || strlen($raw) < 29) return null;
    $key = hash('sha256', 'derspros-ai|' . DB_PASSWORD, true);
    $pt  = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', $key, OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16));
    return $pt === false ? null : $pt;
}

/** Ekranda gösterim: yalnız son 4 karakter. */
function ai_secret_mask(?string $enc): string
{
    $p = ai_secret_decrypt($enc);
    return $p === null || $p === '' ? '—' : '••••' . substr($p, -4);
}

// ── Sağlayıcılar ────────────────────────────────────────────────────────────

/** Şu an kullanılabilir sağlayıcılar (aktif + dinlenmede değil), öncelik sırasıyla. */
function ai_available_providers(PDO $pdo): array
{
    ai_ensure_schema($pdo);
    return $pdo->query("SELECT * FROM ai_providers
                        WHERE is_active = 1 AND (cooldown_until IS NULL OR cooldown_until <= NOW())
                        ORDER BY priority, id")->fetchAll(PDO::FETCH_ASSOC);
}

function ai_is_configured(PDO $pdo): bool
{
    try {
        ai_ensure_schema($pdo);
        return (int)$pdo->query("SELECT COUNT(*) FROM ai_providers WHERE is_active = 1")->fetchColumn() > 0;
    } catch (Throwable $e) { return false; }
}

/** Sonucu sayaçlara işler; hata varsa sağlayıcıyı $cooldownSec kadar dinlendirir. */
function ai_mark_result(PDO $pdo, int $id, bool $ok, ?string $error = null, int $cooldownSec = 0): void
{
    try {
        $pdo->prepare("UPDATE ai_providers SET
                ok_today       = IF(usage_date = CURDATE(), ok_today, 0) + ?,
                fail_today     = IF(usage_date = CURDATE(), fail_today, 0) + ?,
                usage_date     = CURDATE(),
                last_used_at   = NOW(),
                last_error     = ?,
                cooldown_until = " . ($cooldownSec > 0 ? "DATE_ADD(NOW(), INTERVAL " . (int)$cooldownSec . " SECOND)" : "NULL") . "
            WHERE id = ?")
            ->execute([$ok ? 1 : 0, $ok ? 0 : 1, $error === null ? null : mb_substr($error, 0, 255), $id]);
    } catch (Throwable $e) { /* sayaç yazılamadı diye istek düşmesin */ }
}

/** HTTP sonucuna göre dinlenme süresi (sn) + okunur hata. */
function ai_classify_failure(int $http, string $body, ?int $retryAfter): array
{
    $msg = '';
    $j = json_decode($body, true);
    if (is_array($j)) {
        $e = $j['error'] ?? ($j[0]['error'] ?? $j);
        $msg = is_string($e) ? $e : (string)($e['message'] ?? ($j['message'] ?? ''));
    }
    $msg = trim(preg_replace('/\s+/', ' ', $msg));

    if ($http === 429) {
        // Günlük kota mı, dakikalık limit mi? Günlükse uzun dinlendir ki her istekte boşa denenmesin.
        $daily = preg_match('/per[\s_-]?day|daily|PerDay|\bRPD\b|\bTPD\b|free-models-per-day/i', $body) === 1;
        $sec   = $retryAfter !== null ? max(5, min($retryAfter, 86400)) : ($daily ? 3 * 3600 : 60);
        if ($daily) $sec = max($sec, 3600);
        return [$sec, ($daily ? 'Günlük limit doldu' : 'Dakikalık limit doldu') . ($msg ? ': ' . $msg : '')];
    }
    if ($http === 401 || $http === 403) return [3600, 'Anahtar geçersiz ya da yetkisiz (HTTP ' . $http . ')' . ($msg ? ': ' . $msg : '')];
    if ($http === 402)                  return [6 * 3600, 'Bakiye/kota yetersiz (HTTP 402)' . ($msg ? ': ' . $msg : '')];
    if ($http === 404)                  return [3600, 'Model ya da adres bulunamadı (HTTP 404)' . ($msg ? ': ' . $msg : '')];
    if ($http === 400 || $http === 413 || $http === 422) return [0, 'İstek reddedildi (HTTP ' . $http . ')' . ($msg ? ': ' . $msg : '')];
    if ($http === 0)                    return [120, 'Bağlantı kurulamadı' . ($body !== '' ? ': ' . mb_substr($body, 0, 120) : '')];
    return [120, 'Sunucu hatası (HTTP ' . $http . ')' . ($msg ? ': ' . $msg : '')];
}

/** Tek sağlayıcıya tek istek. Dönüş: ['ok','http','text','body','retry_after'] */
function ai_http_call(array $provider, array $messages, array $opts): array
{
    $key = ai_secret_decrypt($provider['api_key_enc']);
    if ($key === null || $key === '') {
        return ['ok' => false, 'http' => 401, 'text' => '', 'body' => '{"error":{"message":"Kayıtlı anahtar okunamadı, yeniden girin"}}', 'retry_after' => null];
    }
    $payload = [
        'model'       => $provider['model'],
        'messages'    => $messages,
        'temperature' => $opts['temperature'] ?? 0.1,
    ];
    if (!empty($opts['max_tokens'])) $payload['max_tokens'] = (int)$opts['max_tokens'];
    if (!empty($opts['json']))       $payload['response_format'] = ['type' => 'json_object'];

    $retryAfter = null;
    $ch = curl_init(rtrim($provider['base_url'], '/') . '/chat/completions');
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE),
        CURLOPT_HTTPHEADER     => ['Content-Type: application/json', 'Authorization: Bearer ' . $key],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 8,
        CURLOPT_TIMEOUT        => (int)($opts['timeout'] ?? 45),
        CURLOPT_HEADERFUNCTION => function ($c, $line) use (&$retryAfter) {
            if (preg_match('/^retry-after:\s*(\d+)/i', $line, $m)) $retryAfter = (int)$m[1];
            return strlen($line);
        },
    ]);
    $body = curl_exec($ch);
    $http = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $err  = curl_error($ch);

    if ($body === false) return ['ok' => false, 'http' => 0, 'text' => '', 'body' => $err, 'retry_after' => null];
    $j    = json_decode($body, true);
    $text = $j['choices'][0]['message']['content'] ?? null;
    if (is_array($text)) $text = implode('', array_map(fn($p) => is_array($p) ? (string)($p['text'] ?? '') : (string)$p, $text));
    return ['ok' => $http === 200 && is_string($text) && trim($text) !== '', 'http' => $http,
            'text' => (string)$text, 'body' => (string)$body, 'retry_after' => $retryAfter];
}

/**
 * Sohbet isteği: ilk başarılı sağlayıcının yanıtını döndürür.
 * $opts: json(bool), temperature, max_tokens, timeout, validate(callable(string):mixed|null)
 *   validate null dönerse yanıt kullanılamaz sayılır ve sıradaki sağlayıcı denenir.
 * Dönüş: ['ok'=>bool, 'text', 'data' (validate sonucu), 'provider', 'tried'=>[['name','error'],...], 'error']
 */
function ai_chat(PDO $pdo, array $messages, array $opts = []): array
{
    $tried = [];
    $deadline = microtime(true) + (float)($opts['budget'] ?? 80); // tüm denemeler için toplam süre
    foreach (ai_available_providers($pdo) as $p) {
        $left = $deadline - microtime(true);
        if ($left < 5) break;
        $callOpts = $opts;
        $callOpts['timeout'] = (int)min($opts['timeout'] ?? 45, $left);
        $r = ai_http_call($p, $messages, $callOpts);
        // Bazı modeller response_format desteklemez: 400 alınırsa düz istekle bir kez daha dene
        if (!$r['ok'] && !empty($opts['json']) && in_array($r['http'], [400, 422], true) && $deadline - microtime(true) > 5) {
            $callOpts['json'] = false;
            $callOpts['timeout'] = (int)min($opts['timeout'] ?? 45, $deadline - microtime(true));
            $r = ai_http_call($p, $messages, $callOpts);
        }
        if ($r['ok']) {
            $data = null;
            if (isset($opts['validate'])) {
                $data = $opts['validate']($r['text']);
                if ($data === null) {
                    ai_mark_result($pdo, (int)$p['id'], false, 'Yanıt beklenen biçimde değil');
                    $tried[] = ['name' => $p['name'], 'error' => 'Yanıt beklenen biçimde değil'];
                    continue;
                }
            }
            ai_mark_result($pdo, (int)$p['id'], true);
            return ['ok' => true, 'text' => $r['text'], 'data' => $data, 'provider' => $p['name'], 'tried' => $tried, 'error' => null];
        }
        [$cool, $msg] = $r['http'] === 200
            ? [0, 'Boş yanıt döndü']
            : ai_classify_failure($r['http'], $r['body'], $r['retry_after']);
        ai_mark_result($pdo, (int)$p['id'], false, $msg, $cool);
        $tried[] = ['name' => $p['name'], 'error' => $msg];
    }
    return ['ok' => false, 'text' => '', 'data' => null, 'provider' => null, 'tried' => $tried,
            'error' => $tried ? 'Hiçbir yapay zeka sağlayıcısı yanıt veremedi.' : 'Kullanılabilir yapay zeka sağlayıcısı yok.'];
}

/** Yanıttan JSON ayıklar (```json çitleri ve baş/son metin tolere edilir). */
function ai_extract_json(string $text): ?array
{
    $text = trim(preg_replace('/^```(?:json)?\s*|\s*```$/i', '', trim($text)));
    $j = json_decode($text, true);
    if (is_array($j)) return $j;
    $a = strpos($text, '{'); $b = strrpos($text, '}');
    if ($a === false || $b === false || $b <= $a) return null;
    $j = json_decode(substr($text, $a, $b - $a + 1), true);
    return is_array($j) ? $j : null;
}

/**
 * JSON yanıt isteği. $check(array $json): mixed|null — şema doğrulaması; null = geçersiz.
 * Dönüş ai_chat ile aynı, 'data' doğrulanmış veridir.
 */
function ai_chat_json(PDO $pdo, string $system, string $user, callable $check, array $opts = []): array
{
    return ai_chat($pdo, [
        ['role' => 'system', 'content' => $system],
        ['role' => 'user',   'content' => $user],
    ], $opts + [
        'json'     => true,
        'validate' => function (string $text) use ($check) {
            $j = ai_extract_json($text);
            return $j === null ? null : $check($j);
        },
    ]);
}
