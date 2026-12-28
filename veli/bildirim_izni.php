<?php
// veli/bildirim_izni.php
// Veli panelinde "Bu cihazda bildirimlere izin ver" kutusu (veli_paneli.php içinden include edilir).
// iOS izin isteğini yalnızca kullanıcı dokunuşuyla kabul eder; header.php'deki otomatik istek orada
// sonuçsuz kalır. Akış koc/bildirim_ayarlari.php → teacherEnablePush() ile aynıdır.

// Tercih, izin engellenince push_permission_denied.php tarafından 0 yapılır ve header.php'deki
// initPush() 0 iken abone olmaz. Veli izni ayarlardan geri açarsa aboneliği burası yeniler.
$pushPrefOff = false;
try {
    $prefStmt = $pdo->prepare("SELECT push_notifications_enabled FROM users WHERE id = ?");
    $prefStmt->execute([(int)$_SESSION['user_id']]);
    $pushPrefOff = (string)$prefStmt->fetchColumn() === '0';
} catch (Throwable $e) { /* kolon yoksa açık kabul edilir */ }
?>
<div id="parentPushBox" class="hidden mb-6 bg-white rounded-2xl border border-slate-200 shadow-sm p-5">
    <div id="parentPushAsk" class="hidden flex flex-col sm:flex-row sm:items-center gap-4">
        <div class="flex-1">
            <p class="font-bold text-sm text-slate-800">Haftalık özet bildirimi alın</p>
            <p class="text-xs text-slate-500 mt-1 leading-relaxed">Öğrencinizin haftalık çalışma özetini bu cihaza gönderelim. Her cihazda bir kez izin vermeniz yeterli.</p>
        </div>
        <button type="button" id="parentPushBtn" onclick="parentEnablePush()"
                class="px-5 py-3 bg-indigo-600 text-white rounded-xl text-xs font-bold hover:bg-indigo-700 disabled:opacity-60 transition">
            🔔 Bu cihazda bildirimlere izin ver
        </button>
    </div>

    <div id="parentPushDenied" class="hidden">
        <p class="font-bold text-sm text-slate-800">Bu cihazda bildirimler engellenmiş</p>
        <p id="parentPushHowTo" class="text-xs text-slate-500 mt-1 leading-relaxed"></p>
    </div>

    <div id="parentPushInstall" class="hidden">
        <p class="font-bold text-sm text-slate-800">Bildirim almak için uygulamayı ana ekrana ekleyin</p>
        <p class="text-xs text-slate-500 mt-1 leading-relaxed">iPhone ve iPad'de bildirimler yalnızca ana ekrana eklenen uygulamada çalışır (iOS 16.4 ve sonrası). Safari'de Paylaş menüsünden “Ana Ekrana Ekle”yi seçin, DersPROS'u ana ekrandan açıp bu sayfaya dönün.</p>
    </div>

    <div id="parentPushResult" role="status" class="hidden text-xs rounded-xl border p-3 break-words"></div>
</div>

<script>
(function () {
    'use strict';
    const BASE       = '<?php echo BASE_URL; ?>';
    const PREF_OFF   = <?php echo $pushPrefOff ? 'true' : 'false'; ?>;
    const el         = id => document.getElementById(id);
    const supported  = 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window;
    const isIOS      = /iPhone|iPad|iPod/.test(navigator.userAgent)
                    || (/Macintosh/.test(navigator.userAgent) && navigator.maxTouchPoints > 1);
    const standalone = navigator.standalone === true || window.matchMedia('(display-mode: standalone)').matches;

    // Sunucuda push anahtarı yoksa kutu hiç görünmez
    if (!window.__VAPID_PUB__) return;

    // Kutunun tek bir bölümünü göster (null → bölüm yok; mesaj varsa kutu yine görünür)
    function show(sectionId) {
        ['parentPushAsk', 'parentPushDenied', 'parentPushInstall'].forEach(id =>
            el(id).classList.toggle('hidden', id !== sectionId));
        const hasMsg = !el('parentPushResult').classList.contains('hidden');
        el('parentPushResult').classList.toggle('mt-3', !!sectionId);
        el('parentPushBox').classList.toggle('hidden', !sectionId && !hasMsg);
    }

    function setMsg(msg, ok) {
        const box = el('parentPushResult');
        box.className = (msg ? '' : 'hidden ') + 'text-xs rounded-xl border p-3 break-words ' +
            (ok ? 'bg-green-50 border-green-200 text-green-700' : 'bg-red-50 border-red-200 text-red-700');
        box.textContent = msg;
    }

    function howToUnblock() {
        if (isIOS) return "iPhone'un Ayarlar uygulamasında Bildirimler bölümüne girin, listeden DersPROS'u seçin ve “Bildirimlere İzin Ver”i açın. Sonra buraya dönün.";
        if (/Android/.test(navigator.userAgent)) {
            return standalone
                ? "Telefonunuzun Ayarlar uygulamasında Uygulamalar > DersPROS > Bildirimler'e girip bildirimleri açın. Sonra buraya dönün."
                : "Adres çubuğunun solundaki simgeye dokunun, İzinler > Bildirimler'i açın ve sayfayı yenileyin.";
        }
        return "Adres çubuğunun solundaki simgeye tıklayın, Bildirimler'i “İzin ver” yapın ve sayfayı yenileyin. (Mac'te Safari: Safari > Ayarlar > Web Siteleri > Bildirimler)";
    }

    async function subscribeDevice() {
        const reg = await navigator.serviceWorker.register(BASE + '/sw.js', { scope: BASE + '/' });
        await navigator.serviceWorker.ready;

        let sub = await reg.pushManager.getSubscription();
        if (!sub) {
            const key = window.__VAPID_PUB__;
            const pad = '='.repeat((4 - key.length % 4) % 4);
            const raw = atob((key + pad).replace(/-/g, '+').replace(/_/g, '/'));
            sub = await reg.pushManager.subscribe({
                userVisibleOnly: true,
                applicationServerKey: Uint8Array.from([...raw].map(c => c.charCodeAt(0)))
            });
        }
        const r = await fetch(BASE + '/ajax/push_subscribe.php', {
            method: 'POST', headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ subscription: sub.toJSON(), action: 'subscribe' })
        });
        const j = await r.json();
        if (!j.ok) throw new Error(j.msg || 'Kayıt yapılamadı.');
    }

    // İzin var: cihazı kaydet. Başarılıysa düğme gizlenir, hata olursa tekrar denemek için kalır.
    let saving = null;
    function saveDevice() {
        if (saving) return saving;
        saving = subscribeDevice().then(() => {
            setMsg('✅ Bildirimler bu cihazda açıldı.', true);
            show(null);
        }).catch(e => {
            setMsg('Cihaz kaydedilemedi, düğmeye dokunup tekrar deneyin. (' + (e && e.message ? e.message : 'bilinmeyen hata') + ')', false);
            show('parentPushAsk');
        }).finally(() => { saving = null; });
        return saving;
    }

    window.parentEnablePush = async function () {
        const btn = el('parentPushBtn');
        btn.disabled = true;
        setMsg('', true);
        try {
            // iOS: dokunuş hakkı kaybolmasın diye izin isteğinden önce hiçbir şey beklenmez
            await Notification.requestPermission();
            // Dönen değer yerine gerçek duruma bak: Safari soruyu göstermeden 'denied' döndürebiliyor
            lastPerm = Notification.permission;
            if (lastPerm === 'granted') {
                await saveDevice();
            } else if (lastPerm === 'denied') {
                render();
            } else {
                setMsg('İzin verilmedi. Düğmeye tekrar dokunup çıkan soruda “İzin Ver”i seçin.', false);
                show('parentPushAsk');
            }
        } catch (e) {
            setMsg('Hata: ' + (e && e.message ? e.message : 'izin istenemedi'), false);
            show('parentPushAsk');
        } finally {
            btn.disabled = false;
        }
    };

    function render() {
        if (Notification.permission === 'default') return show('parentPushAsk');
        if (Notification.permission === 'denied') {
            el('parentPushHowTo').textContent = howToUnblock();
            return show('parentPushDenied');
        }
        show(null);
    }

    if (!supported) {
        if (isIOS && !standalone) show('parentPushInstall');
        return;
    }

    let lastPerm = Notification.permission;
    render();
    // İzin açık ama tercih kapalı kalmış: engel ayarlardan kaldırılmış demektir, yeniden abone ol
    if (lastPerm === 'granted' && PREF_OFF) saveDevice();

    // İzin sayfa açıkken değişirse (ayarlardan dönüş ya da header.php'deki otomatik istek) kutuyu güncelle
    function onMaybeChanged() {
        if (Notification.permission === lastPerm) return;
        lastPerm = Notification.permission;
        setMsg('', true);
        if (lastPerm === 'granted') saveDevice(); else render();
    }
    document.addEventListener('visibilitychange', () => { if (!document.hidden) onMaybeChanged(); });
    if (navigator.permissions && navigator.permissions.query) {
        navigator.permissions.query({ name: 'notifications' })
            .then(s => { s.onchange = onMaybeChanged; }).catch(() => {});
    }
})();
</script>
