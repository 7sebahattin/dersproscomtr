<?php
// admin/ai_ayarlari.php — YouTube Data API anahtarı + yapay zeka sağlayıcıları
// Anahtarlar DB'de şifreli durur (ai_secret_encrypt), ekrana yalnız maske basılır.
// Tüm değişiklikler POST + oturum CSRF jetonu ile; sonrasında yönlendirme (PRG).

if (session_status() === PHP_SESSION_NONE) session_start();
require_once '../db.php';
require_once '../education_lib.php';
require_once '../app_settings_lib.php';
require_once '../ai_lib.php';
require_once '../youtube_lib.php';

if (!education_is_admin()) { header("Location: ../index.php"); exit; }

date_default_timezone_set('Europe/Istanbul');
ai_ensure_schema($pdo);

if (empty($_SESSION['csrf_ai'])) $_SESSION['csrf_ai'] = bin2hex(random_bytes(32));
$csrf = $_SESSION['csrf_ai'];

$gemNote = "Google'ın ücretsiz Gemini şartları, 18 yaş altına yönelik hizmetlerde kullanımı kısıtlıyor; kullanmadan önce şartları kontrol et. Sisteme yalnızca video başlıkları ve konu adları gönderilir.";
$presets = [
    'groq'       => ['Groq', 'Groq', 'https://api.groq.com/openai/v1', 'openai/gpt-oss-120b', 'https://console.groq.com/keys'],
    'groq_fast'  => ['Groq (hızlı)', 'Groq (hızlı)', 'https://api.groq.com/openai/v1', 'openai/gpt-oss-20b', 'https://console.groq.com/keys'],
    'gemini'     => ['Google Gemini', 'Google Gemini', 'https://generativelanguage.googleapis.com/v1beta/openai', 'gemini-3.5-flash-lite', 'https://aistudio.google.com/apikey'],
    'openrouter' => ['OpenRouter', 'OpenRouter', 'https://openrouter.ai/api/v1', 'google/gemma-4-26b-a4b-it:free', 'https://openrouter.ai/keys'],
    'mistral'    => ['Mistral', 'Mistral', 'https://api.mistral.ai/v1', 'mistral-small-latest', 'https://console.mistral.ai'],
    'custom'     => ['Özel (OpenAI uyumlu)', '', '', '', ''],
];

function h($s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

/** Adresin "sunucu:port" kısmı; kabul edilmeyen adreste null. */
function ai_admin_host(string $url): ?string
{
    if (!preg_match('~^https://([a-z0-9.-]+)(?::(\d{1,5}))?(/[a-z0-9._\~/-]*)?$~iD', $url, $m)) return null;
    $host = strtolower($m[1]);
    // Alan adı olmalı: IP, localhost ve iç ağ adları reddedilir
    if (!filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)) return null;
    if (!preg_match('/\.[a-z][a-z0-9-]*[a-z0-9]$/D', $host)) return null;
    if (preg_match('/(^|\.)(localhost|local|internal|localdomain)$/D', $host)) return null;
    $port = isset($m[2]) && $m[2] !== '' ? (int)$m[2] : 443;
    return $port >= 1 && $port <= 65535 ? $host . ':' . $port : null;
}

/** Sağlayıcıyı küçük bir JSON isteğiyle dener; [başarılı mı, mesaj] döner. */
function ai_admin_test(PDO $pdo, array $p): array
{
    $messages = [
        ['role' => 'system', 'content' => 'Yalnızca geçerli JSON döndür.'],
        ['role' => 'user',   'content' => 'Bağlantı testi. Şunu döndür: {"ok":true}'],
    ];
    $opts  = ['json' => true, 'timeout' => 25, 'max_tokens' => 500];
    $start = microtime(true);
    $r = ai_http_call($p, $messages, $opts);
    // ai_chat ile aynı: response_format desteklemeyen modele düz istekle bir kez daha
    if (!$r['ok'] && in_array($r['http'], [400, 422], true)) {
        $r = ai_http_call($p, $messages, ['json' => false] + $opts);
    }
    $ms = (int)round((microtime(true) - $start) * 1000);

    // Bazı servisler hata metninde anahtarı geri yazar: ekrana ve DB'ye sızmasın
    $key = (string)ai_secret_decrypt($p['api_key_enc']);
    $scrub = fn(string $s) => $key === '' ? $s : str_replace($key, '••••', $s);

    if ($r['ok'] && ai_extract_json($r['text']) !== null) {
        ai_mark_result($pdo, (int)$p['id'], true);
        $short = mb_substr(trim(preg_replace('/\s+/', ' ', $scrub($r['text']))), 0, 120);
        return [true, "{$p['name']} çalışıyor ({$ms} ms). Yanıt: {$short}"];
    }
    if ($r['ok'])              [$cool, $msg] = [0, 'Yanıt beklenen biçimde değil'];
    elseif ($r['http'] === 200) [$cool, $msg] = [0, 'Boş yanıt döndü'];
    else                        [$cool, $msg] = ai_classify_failure($r['http'], $r['body'], $r['retry_after']);
    $msg = $scrub($msg);
    ai_mark_result($pdo, (int)$p['id'], false, $msg, $cool);
    return [false, "{$p['name']} yanıt vermedi ({$ms} ms): " . mb_substr($msg, 0, 300)];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $str    = fn(string $k) => is_string($_POST[$k] ?? null) ? trim($_POST[$k]) : '';
    $action = $str('action');
    $id     = (int)$str('id');
    $flash  = null; // [başarılı mı, mesaj]
    $back   = 'ai_ayarlari.php';

    $row = null;
    if ($id > 0) {
        $st = $pdo->prepare("SELECT * FROM ai_providers WHERE id = ?");
        $st->execute([$id]);
        $row = $st->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    if (!hash_equals($csrf, $str('csrf'))) {
        $flash = [false, 'Oturum doğrulaması başarısız; sayfayı yenileyip tekrar dene.'];
    } elseif ($action === 'yt_save') {
        $key = $str('yt_key');
        if (!preg_match('/^[\x21-\x7e]{6,150}$/D', $key)) {
            $flash = [false, 'Anahtar boş ya da biçimi hatalı (boşluk içermemeli).'];
        } else {
            app_setting_set($pdo, 'yt_api_key_enc', ai_secret_encrypt($key));
            $flash = [true, 'YouTube API anahtarı kaydedildi. "Test et" ile doğrulayabilirsin.'];
        }
    } elseif ($action === 'yt_delete') {
        app_setting_set($pdo, 'yt_api_key_enc', '');
        $flash = [true, 'YouTube API anahtarı silindi.'];
    } elseif ($action === 'yt_test') {
        try {
            yt_api($pdo, 'videos', ['part' => 'id', 'id' => 'dQw4w9WgXcQ']);
            $flash = [true, 'YouTube API anahtarı çalışıyor.'];
        } catch (YtException $e) {
            $flash = [false, $e->getMessage()];
        }
    } elseif ($action === 'save') {
        $name  = $str('name');
        $url   = rtrim($str('base_url'), '/');
        $model = $str('model');
        $key   = $str('api_key');
        $host  = ai_admin_host($url);
        $errors = [];
        if ($id > 0 && !$row) $errors[] = 'Sağlayıcı bulunamadı.';
        if ($name === '' || mb_strlen($name) > 60) $errors[] = 'Ad 1-60 karakter olmalı.';
        if ($host === null || strlen($url) > 255)  $errors[] = 'Adres https:// ile başlayan geçerli bir alan adı olmalı (IP ve localhost kabul edilmez).';
        if ($model === '' || mb_strlen($model) > 120) $errors[] = 'Model adı 1-120 karakter olmalı.';
        if ($key !== '' && !preg_match('/^[\x21-\x7e]{8,500}$/D', $key)) $errors[] = 'API anahtarı 8-500 karakter olmalı ve boşluk içermemeli.';
        if ($key === '') {
            if (!$row) $errors[] = 'API anahtarı gerekli.';
            // Kayıtlı anahtar yeni bir sunucuya gönderilmesin
            elseif ($host !== null && $host !== ai_admin_host($row['base_url'])) $errors[] = 'Sunucu adresi değiştiği için API anahtarını yeniden girmelisin.';
        }
        if ($errors) {
            $flash = [false, implode(' ', $errors)];
            $_SESSION['ai_form'] = ['name' => $name, 'base_url' => $url, 'model' => $model];
            $back .= ($row ? '?edit=' . $id : '') . '#form';
        } elseif ($row) {
            $pdo->prepare("UPDATE ai_providers SET name = ?, base_url = ?, model = ?, api_key_enc = ?, cooldown_until = NULL, last_error = NULL WHERE id = ?")
                ->execute([$name, $url, $model, $key === '' ? $row['api_key_enc'] : ai_secret_encrypt($key), $id]);
            $flash = [true, "$name güncellendi."];
        } else {
            $prio = (int)$pdo->query("SELECT COALESCE(MAX(priority), 0) + 10 FROM ai_providers")->fetchColumn();
            $pdo->prepare("INSERT INTO ai_providers (name, base_url, model, api_key_enc, priority) VALUES (?, ?, ?, ?, ?)")
                ->execute([$name, $url, $model, ai_secret_encrypt($key), $prio]);
            $flash = [true, "$name eklendi. \"Test et\" ile doğrulayabilirsin."];
        }
    } elseif (!$row) {
        $flash = [false, 'Sağlayıcı bulunamadı.'];
    } elseif ($action === 'up' || $action === 'down') {
        $ids = array_map('intval', $pdo->query("SELECT id FROM ai_providers ORDER BY priority, id")->fetchAll(PDO::FETCH_COLUMN));
        $i = array_search($id, $ids, true);
        $j = $action === 'up' ? $i - 1 : $i + 1;
        if ($i !== false && isset($ids[$j])) {
            [$ids[$i], $ids[$j]] = [$ids[$j], $ids[$i]];
            $up = $pdo->prepare("UPDATE ai_providers SET priority = ? WHERE id = ?");
            foreach ($ids as $n => $pid) $up->execute([($n + 1) * 10, $pid]);
            $flash = [true, 'Sıra güncellendi.'];
        }
    } elseif ($action === 'toggle') {
        $pdo->prepare("UPDATE ai_providers SET is_active = 1 - is_active WHERE id = ?")->execute([$id]);
        $flash = [true, $row['name'] . ($row['is_active'] ? ' kapatıldı.' : ' açıldı.')];
    } elseif ($action === 'wake') {
        $pdo->prepare("UPDATE ai_providers SET cooldown_until = NULL, last_error = NULL WHERE id = ?")->execute([$id]);
        $flash = [true, $row['name'] . ' için dinlenme kaldırıldı.'];
    } elseif ($action === 'delete') {
        $pdo->prepare("DELETE FROM ai_providers WHERE id = ?")->execute([$id]);
        $flash = [true, $row['name'] . ' silindi.'];
    } elseif ($action === 'test') {
        $flash = ai_admin_test($pdo, $row);
    }

    $_SESSION['ai_flash'] = $flash;
    header('Location: ' . $back);
    exit;
}

$flash = $_SESSION['ai_flash'] ?? null;
$old   = $_SESSION['ai_form'] ?? null;
unset($_SESSION['ai_flash'], $_SESSION['ai_form']);

$ytEnc = app_setting_get($pdo, 'yt_api_key_enc');
// Süreler DB saatinde hesaplanır; PHP ile DB saat dilimi farklı olabilir
$providers = $pdo->query("SELECT *, TIMESTAMPDIFF(SECOND, NOW(), cooldown_until) AS rest_sec, (usage_date = CURDATE()) AS used_today
                          FROM ai_providers ORDER BY priority, id")->fetchAll(PDO::FETCH_ASSOC);

$edit = null;
foreach ($providers as $p) if ((int)$p['id'] === (int)($_GET['edit'] ?? 0)) $edit = $p;
$form = $old ?? ($edit ?: ['name' => '', 'base_url' => '', 'model' => '']);
$isGemini = str_contains((string)$form['base_url'], 'generativelanguage.googleapis.com');

/** Tek düğmelik POST formu. */
$btn = function (string $action, string $label, int $id = 0, string $class = 'off', string $confirm = '', string $title = '', bool $disabled = false) use ($csrf) {
    echo '<form method="POST"' . ($confirm !== '' ? ' data-confirm="' . h($confirm) . '" onsubmit="return confirm(this.dataset.confirm)"' : '') . '>'
       . '<input type="hidden" name="csrf" value="' . h($csrf) . '"><input type="hidden" name="id" value="' . $id . '">'
       . '<button class="btn sm ' . $class . '" name="action" value="' . h($action) . '"' . ($title !== '' ? ' title="' . h($title) . '" aria-label="' . h($title) . '"' : '') . ($disabled ? ' disabled' : '') . '>' . h($label) . '</button></form>';
};
?>
<!doctype html>
<html lang="tr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>AI &amp; YouTube Ayarları</title>
<style>
  body{font-family:system-ui,Segoe UI,Arial,sans-serif;max-width:720px;margin:48px auto;padding:0 20px;color:#1e293b;line-height:1.6}
  h1{font-size:1.3rem} h2{font-size:1.1rem;margin-top:34px}
  .box{background:#f8fafc;border:1px solid #e2e8f0;border-radius:14px;padding:16px 18px;margin:12px 0}
  .head{display:flex;align-items:center;gap:10px;flex-wrap:wrap}
  .head b{flex:1;min-width:0;overflow-wrap:anywhere}
  .desc{color:#64748b;font-size:.82rem;overflow-wrap:anywhere}
  .err{color:#9a3412;font-size:.82rem;overflow-wrap:anywhere}
  .actions{display:flex;flex-wrap:wrap;gap:8px;margin-top:10px}
  .actions form{margin:0}
  .btn{display:inline-block;background:#223488;color:#fff;font-weight:700;padding:9px 18px;border-radius:10px;border:0;cursor:pointer;font-size:.85rem;text-decoration:none;font-family:inherit;line-height:1.4}
  .btn:hover{background:#314595}
  .btn.sm{padding:6px 12px;font-size:.8rem}
  .btn.off{background:#e2e8f0;color:#475569}
  .btn.off:hover{background:#cbd5e1}
  .btn.danger{background:#fef2f2;color:#b91c1c}
  .btn.danger:hover{background:#fee2e2}
  .btn:disabled{opacity:.35;cursor:default}
  .state{font-weight:800;font-size:.78rem;border-radius:999px;padding:3px 12px;border:1px solid}
  .state.on{background:#f0fdf4;color:#166534;border-color:#bbf7d0}
  .state.off{background:#f1f5f9;color:#64748b;border-color:#e2e8f0}
  .state.rest{background:#fff7ed;color:#9a3412;border-color:#fed7aa}
  .ok{background:#f0fdf4;border:1px solid #bbf7d0;color:#166534;border-radius:10px;padding:10px 14px;font-size:.9rem;margin:14px 0;overflow-wrap:anywhere}
  .warn{background:#fff7ed;border:1px solid #fed7aa;color:#9a3412;border-radius:10px;padding:10px 14px;font-size:.85rem;margin:14px 0;overflow-wrap:anywhere}
  .muted{color:#64748b;font-size:.85rem}
  label{display:block;font-weight:700;font-size:.82rem;margin:10px 0 4px}
  input,select{box-sizing:border-box;width:100%;padding:9px 12px;border:1px solid #cbd5e1;border-radius:10px;font-size:.9rem;font-family:inherit;background:#fff}
  .row{display:flex;gap:8px;flex-wrap:wrap;align-items:center}
  .row input{flex:1;min-width:200px;width:auto}
  ol{padding-left:20px;font-size:.85rem;color:#475569}
  a{color:#223488}
  [hidden]{display:none}
</style>
</head>
<body>
  <h1>🤖 AI &amp; YouTube Ayarları</h1>
  <p class="muted">Anahtarlar veritabanında şifreli saklanır; ekranda yalnızca son 4 karakteri görünür.</p>

  <?php if ($flash): ?><div class="<?php echo $flash[0] ? 'ok' : 'warn'; ?>" role="status"><?php echo ($flash[0] ? '✅ ' : '❌ ') . h($flash[1]); ?></div><?php endif; ?>

  <h2><img src="../assets/images/youtube.svg" alt="" width="24" height="24" style="vertical-align:-6px"> YouTube API anahtarı</h2>
  <div class="box">
    <div class="head">
      <b><?php echo $ytEnc ? 'Kayıtlı anahtar: ' . h(ai_secret_mask($ytEnc)) : 'Anahtar tanımlı değil'; ?></b>
      <span class="state <?php echo $ytEnc ? 'on' : 'off'; ?>"><?php echo $ytEnc ? 'TANIMLI' : 'YOK'; ?></span>
    </div>
    <form method="POST" class="row" style="margin-top:10px">
      <input type="hidden" name="csrf" value="<?php echo h($csrf); ?>">
      <input type="password" name="yt_key" autocomplete="new-password" required maxlength="150" aria-label="YouTube API anahtarı" placeholder="<?php echo $ytEnc ? 'Yeni anahtar (değiştirmek için)' : 'AIza...'; ?>">
      <button class="btn" name="action" value="yt_save">Kaydet</button>
    </form>
    <?php if ($ytEnc): ?>
    <div class="actions">
      <?php $btn('yt_test', 'Test et'); $btn('yt_delete', 'Sil', 0, 'danger', 'YouTube API anahtarı silinsin mi?'); ?>
    </div>
    <?php endif; ?>
  </div>
  <ol>
    <li><a href="https://console.cloud.google.com/apis/library/youtube.googleapis.com" target="_blank" rel="noopener">Google Cloud Console</a>'da bir proje seç, <b>YouTube Data API v3</b>'ü etkinleştir.</li>
    <li>"Kimlik bilgileri" bölümünden <b>API anahtarı</b> oluştur.</li>
    <li>Anahtarı yalnızca <b>YouTube Data API v3</b> ile kısıtla.</li>
    <li>Ücretsizdir; günlük kota 10.000 birimdir.</li>
  </ol>

  <h2>🧠 Yapay zeka sağlayıcıları</h2>
  <p class="muted">Sağlayıcılar yukarıdan aşağıya sırayla denenir; birinin limiti dolunca otomatik olarak bir sonraki kullanılır.</p>

  <?php if (!$providers): ?><div class="warn">Henüz sağlayıcı yok. Aşağıdaki formdan en az bir tane ekle.</div><?php endif; ?>

  <?php foreach ($providers as $i => $p):
      $pid  = (int)$p['id'];
      $rest = (int)$p['rest_sec'];
      if (!$p['is_active'])  { $cls = 'off';  $state = 'Kapalı'; }
      elseif ($rest > 0)     { $cls = 'rest'; $until = time() + $rest; $state = 'Dinleniyor · bitiş ' . date(date('Ymd', $until) === date('Ymd') ? 'H:i' : 'd.m H:i', $until); }
      else                   { $cls = 'on';   $state = 'Hazır'; }
  ?>
  <div class="box provider" data-name="<?php echo h($p['name']); ?>">
    <div class="head">
      <b><?php echo ($i + 1) . '. ' . h($p['name']); ?></b>
      <span class="state <?php echo $cls; ?>"><?php echo h($state); ?></span>
    </div>
    <div class="desc">
      Model: <?php echo h($p['model']); ?> · Anahtar: <?php echo h(ai_secret_mask($p['api_key_enc'])); ?>
      · Bugün: <?php echo $p['used_today'] ? (int)$p['ok_today'] : 0; ?> başarılı, <?php echo $p['used_today'] ? (int)$p['fail_today'] : 0; ?> hatalı
    </div>
    <?php if ($p['last_error']): ?><div class="err">Son hata: <?php echo h($p['last_error']); ?></div><?php endif; ?>
    <div class="actions">
      <?php
        $btn('up', '↑', $pid, 'off', '', 'Yukarı taşı', $i === 0);
        $btn('down', '↓', $pid, 'off', '', 'Aşağı taşı', $i === count($providers) - 1);
        $btn('test', 'Test et', $pid, '');
        $btn('toggle', $p['is_active'] ? 'Kapat' : 'Aç', $pid);
      ?>
      <a class="btn sm off" href="?edit=<?php echo $pid; ?>#form">Düzenle</a>
      <?php
        if ($rest > 0) $btn('wake', 'Dinlenmeyi kaldır', $pid);
        $btn('delete', 'Sil', $pid, 'danger', $p['name'] . ' silinsin mi?');
      ?>
    </div>
  </div>
  <?php endforeach; ?>

  <h2 id="form"><?php echo $edit ? '✏️ Sağlayıcıyı düzenle: ' . h($edit['name']) : '➕ Sağlayıcı ekle'; ?></h2>
  <div class="box">
    <form method="POST" id="providerForm">
      <input type="hidden" name="csrf" value="<?php echo h($csrf); ?>">
      <input type="hidden" name="id" value="<?php echo $edit ? (int)$edit['id'] : 0; ?>">
      <label for="preset">Hazır ayar</label>
      <select id="preset">
        <option value="">— seç (alanları doldurur) —</option>
        <?php foreach ($presets as $k => [$label, $pname, $purl, $pmodel, $plink]): ?>
        <option value="<?php echo h($k); ?>" data-name="<?php echo h($pname); ?>" data-url="<?php echo h($purl); ?>" data-model="<?php echo h($pmodel); ?>" data-link="<?php echo h($plink); ?>"><?php echo h($label); ?></option>
        <?php endforeach; ?>
      </select>
      <p class="muted" id="keyLink" hidden style="margin:6px 0 0">Anahtar almak için: <a target="_blank" rel="noopener"></a></p>
      <div class="warn" id="gemNote"<?php echo $isGemini ? '' : ' hidden'; ?>>⚠️ <?php echo h($gemNote); ?></div>

      <label for="f_name">Ad</label>
      <input id="f_name" name="name" required maxlength="60" value="<?php echo h($form['name']); ?>">
      <label for="f_url">Adres (base URL)</label>
      <input id="f_url" name="base_url" type="url" required maxlength="255" placeholder="https://..." value="<?php echo h($form['base_url']); ?>">
      <label for="f_model">Model</label>
      <input id="f_model" name="model" required maxlength="120" value="<?php echo h($form['model']); ?>">
      <div class="desc">Sağlayıcılar model adlarını zaman zaman değiştirir; test başarısız olursa bu alanı güncelle.</div>
      <label for="f_key">API anahtarı</label>
      <input id="f_key" name="api_key" type="password" autocomplete="new-password" maxlength="500"<?php echo $edit ? '' : ' required'; ?> placeholder="<?php echo $edit ? 'Boş bırakırsan eski anahtar korunur (' . h(ai_secret_mask($edit['api_key_enc'])) . ')' : ''; ?>">
      <div class="actions">
        <button class="btn" name="action" value="save"><?php echo $edit ? 'Değişiklikleri kaydet' : 'Ekle'; ?></button>
        <?php if ($edit): ?><a class="btn off" href="ai_ayarlari.php">Vazgeç</a><?php endif; ?>
      </div>
    </form>
  </div>

  <p style="margin-top:26px"><a href="index.php">← Admin panele dön</a></p>

<script>
document.getElementById('preset').addEventListener('change', function () {
  var o = this.options[this.selectedIndex], link = document.getElementById('keyLink'), a = link.querySelector('a');
  if (this.value && this.value !== 'custom') {
    document.getElementById('f_name').value = o.dataset.name;
    document.getElementById('f_url').value = o.dataset.url;
    document.getElementById('f_model').value = o.dataset.model;
  } else if (this.value === 'custom') {
    document.getElementById('f_url').value = '';
    document.getElementById('f_model').value = '';
  }
  link.hidden = !o.dataset.link;
  if (o.dataset.link) { a.href = o.dataset.link; a.textContent = o.dataset.link; }
  document.getElementById('gemNote').hidden = this.value !== 'gemini';
});
</script>
</body>
</html>
