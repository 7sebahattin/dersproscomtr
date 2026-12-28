<?php
// uygulama.php — "Uygulamayı İndir": iPhone/iPad, Android ve bilgisayar için kurulum tarifi.
// Herkese açıktır (giriş gerekmez). Kurulum düğmesini assets/js/uygulama-kur.js yönetir.
include 'header.php';

$siteHost = htmlspecialchars(preg_replace('/[^a-zA-Z0-9.:\-]/', '', $_SERVER['HTTP_HOST'] ?? 'derspros.scai.tr'));

// Tariflerde geçen tarayıcı simgeleri (kullanıcı ekranda aynısını arasın diye çizildi)
function dp_icon(string $name): string {
    $paths = [
        'share' => '<path d="M12 15V3m0 0L8 7m4-4l4 4"/><path d="M8 10H6a1 1 0 00-1 1v9a1 1 0 001 1h12a1 1 0 001-1v-9a1 1 0 00-1-1h-2"/>',
        'more'  => '<circle cx="5" cy="12" r="1.6" fill="currentColor"/><circle cx="12" cy="12" r="1.6" fill="currentColor"/><circle cx="19" cy="12" r="1.6" fill="currentColor"/>',
        'dots'  => '<circle cx="12" cy="5" r="1.6" fill="currentColor"/><circle cx="12" cy="12" r="1.6" fill="currentColor"/><circle cx="12" cy="19" r="1.6" fill="currentColor"/>',
        'add'   => '<rect x="4" y="4" width="16" height="16" rx="3"/><path d="M12 8.5v7M8.5 12h7"/>',
        'pc'    => '<path d="M13 4H5a2 2 0 00-2 2v9a2 2 0 002 2h14a2 2 0 002-2v-3M8 21h8M17 3v7m0 0l-3-3m3 3l3-3"/>',
    ];
    return '<svg class="dp-ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $paths[$name] . '</svg>';
}
$icShare = dp_icon('share'); $icMore = dp_icon('more'); $icDots = dp_icon('dots');
$icAdd   = dp_icon('add');   $icPc   = dp_icon('pc');
?>
<style>
    .dp-page { color: #334155; }
    .dp-page a.dp-link { color: #223488; font-weight: 600; text-decoration: underline; }
    .dp-ic { display: inline-block; width: 1.25em; height: 1.25em; vertical-align: -0.25em; color: #0a6cff; }
    .dp-key { font-weight: 700; color: #0f172a; white-space: nowrap; }

    .dp-tab { color: #475569; border: 1px solid #cbd5e1; background: #fff; }
    .dp-tab[aria-selected="true"] { background: #223488; border-color: #223488; color: #fff; }
    .dp-tab:focus-visible, .dp-page a:focus-visible, .dp-page button:focus-visible, .dp-page summary:focus-visible { outline: 3px solid #ec9731; outline-offset: 2px; }

    .dp-steps { counter-reset: adim; }
    .dp-step { counter-increment: adim; display: grid; grid-template-columns: 2.25rem 1fr; gap: 0 1rem; padding: 1.5rem 0; border-top: 1px solid #e2e8f0; }
    .dp-step:first-child { border-top: 0; }
    .dp-step::before { content: counter(adim); width: 2.25rem; height: 2.25rem; border-radius: 999px; background: #ec9731; color: #1a2866; font-weight: 700; display: flex; align-items: center; justify-content: center; }
    .dp-step h3 { font-weight: 700; color: #0f172a; font-size: 1.05rem; line-height: 2.25rem; }
    .dp-step p, .dp-step li { font-size: .95rem; line-height: 1.65; }
    .dp-step p + p, .dp-step ul + p { margin-top: .5rem; }

    /* Adımda görülecek ekranın sade çizimi */
    .dp-mock { margin-top: 1rem; max-width: 22rem; border: 1px solid #cbd5e1; border-radius: 14px; background: #f1f5f9; padding: .75rem; font-size: .85rem; color: #0f172a; }
    .dp-bar { display: flex; align-items: center; justify-content: space-between; gap: .5rem; background: #fff; border-radius: 10px; padding: .55rem .8rem; }
    .dp-bar + .dp-bar { margin-top: .4rem; }
    .dp-bar .dp-mute { color: #64748b; }
    .dp-hit { box-shadow: 0 0 0 3px #ec9731; border-radius: 10px; }
    span.dp-hit { padding: .15rem .4rem; }
    .dp-switch { width: 2.4rem; height: 1.4rem; border-radius: 999px; background: #34c759; position: relative; flex-shrink: 0; }
    .dp-switch::after { content: ''; position: absolute; right: 2px; top: 2px; width: calc(1.4rem - 4px); height: calc(1.4rem - 4px); border-radius: 999px; background: #fff; }

    html:not(.dp-can-install) .dp-only-can { display: none !important; }
    html:not(.dp-standalone) .dp-only-standalone { display: none !important; }
    .dp-page details summary { cursor: pointer; font-weight: 600; color: #0f172a; padding: 1rem 0; }
    .dp-page details + details { border-top: 1px solid #e2e8f0; }
    .dp-page details p { padding-bottom: 1rem; font-size: .95rem; line-height: 1.65; }
</style>

<div class="dp-page bg-white">
    <div class="max-w-3xl mx-auto px-4 sm:px-6 py-10 sm:py-14">

        <header class="flex items-start gap-4">
            <img src="<?php echo $B; ?>/assets/images/icon-192.png?v=2" alt="" class="w-16 h-16 rounded-2xl shadow-md flex-shrink-0">
            <div>
                <h1 class="text-2xl sm:text-3xl font-bold text-[#223488]">DersPROS'u cihazına indir</h1>
                <p class="mt-2 leading-relaxed">
                    App Store veya Google Play'e girmene gerek yok. DersPROS tarayıcından ücretsiz kurulur,
                    simgesi ana ekranına gelir ve tam ekran açılır. Güncelleme yapman da gerekmez.
                </p>
            </div>
        </header>

        <p class="dp-only-standalone mt-8 p-4 rounded-xl bg-green-50 border border-green-200 text-green-800 font-semibold">
            Şu an zaten DersPROS uygulamasının içindesin. Başka bir cihaza kurmak için aşağıdaki adımları orada izle.
        </p>

        <p id="dpInstalledMsg" role="status" class="hidden mt-8 p-4 rounded-xl bg-green-50 border border-green-200 text-green-800 font-semibold">
            DersPROS kuruldu. Artık simgesine dokunarak açabilirsin.
        </p>

        <div id="dpInApp" class="hidden mt-8 p-4 rounded-xl bg-amber-50 border border-amber-300 text-amber-900">
            <p class="font-bold">Önce sayfayı kendi tarayıcında aç</p>
            <p class="mt-1 text-sm leading-relaxed">
                Bu sayfayı Instagram gibi bir uygulamanın içinden açmışsın, buradan kurulum yapılamaz.
                Adresi kopyala, <strong id="dpInAppBrowser">tarayıcını</strong> aç ve adres çubuğuna yapıştır.
            </p>
            <button type="button" data-dp-copy class="mt-3 px-4 py-2 rounded-lg bg-amber-900 text-white text-sm font-bold">Adresi kopyala</button>
        </div>

        <div class="dp-only-can mt-8 p-5 rounded-2xl bg-[#223488] text-white flex flex-col sm:flex-row sm:items-center gap-4">
            <p class="flex-1">
                <span class="block font-bold text-lg">Bu cihaz kuruluma hazır</span>
                <span class="block text-blue-100 text-sm">Düğmeye bas, açılan pencerede “Yükle”yi seç.</span>
            </p>
            <button type="button" data-dp-install class="bg-[#ec9731] hover:bg-[#d68625] text-[#1a2866] font-bold px-6 py-3 rounded-xl transition">Uygulamayı Yükle</button>
        </div>

        <div class="mt-10 flex gap-2 overflow-x-auto p-1 -mx-1" role="tablist" aria-label="Cihazını seç">
            <button type="button" role="tab" class="dp-tab flex-1 whitespace-nowrap px-3 sm:px-4 py-3 rounded-xl text-sm font-bold" id="tab-iphone" aria-controls="panel-iphone" data-panel="iphone">iPhone / iPad</button>
            <button type="button" role="tab" class="dp-tab flex-1 whitespace-nowrap px-3 sm:px-4 py-3 rounded-xl text-sm font-bold" id="tab-android" aria-controls="panel-android" data-panel="android">Android</button>
            <button type="button" role="tab" class="dp-tab flex-1 whitespace-nowrap px-3 sm:px-4 py-3 rounded-xl text-sm font-bold" id="tab-bilgisayar" aria-controls="panel-bilgisayar" data-panel="bilgisayar">Bilgisayar</button>
        </div>

        <!-- ═══ iPHONE / iPAD ═══ -->
        <section id="panel-iphone" role="tabpanel" aria-labelledby="tab-iphone" class="mt-8">
            <h2 class="text-xl font-bold text-slate-900">iPhone ve iPad'e kurulum</h2>
            <p class="mt-2 leading-relaxed">
                Apple, sitelerin kurulum düğmesi göstermesine izin vermiyor. Bu yüzden iPhone ve iPad'de uygulamayı
                Safari'nin paylaş menüsünden kendin ekliyorsun. Bir dakikadan kısa sürer.
            </p>

            <ol class="dp-steps mt-4">
                <li class="dp-step"><div>
                    <h3>Siteyi Safari'de aç</h3>
                    <p>Safari'yi (mavi pusula simgesi) aç ve adres çubuğuna <span class="dp-key"><?php echo $siteHost; ?></span> yaz.</p>
                    <p><button type="button" data-dp-copy class="px-4 py-2 rounded-lg border border-slate-300 text-sm font-bold text-[#223488] hover:bg-slate-50">Adresi kopyala</button></p>
                </div></li>

                <li class="dp-step"><div>
                    <h3>Paylaş düğmesine dokun <?php echo $icShare; ?></h3>
                    <p>Aradığın simge, içinden yukarı ok çıkan bir karedir. Yeri cihazına göre değişir:</p>
                    <ul class="mt-2 space-y-1.5 list-disc pl-5">
                        <li><strong>iOS 26 ve sonrası:</strong> adres çubuğunun yanındaki üç noktaya <?php echo $icMore; ?> dokun, açılan menüden <span class="dp-key">Paylaş</span>'ı seç.</li>
                        <li><strong>iOS 18 ve öncesi:</strong> ekranın en altındaki çubuğun ortasında. Görünmüyorsa sayfayı biraz yukarı kaydır.</li>
                        <li><strong>iPad:</strong> ekranın sağ üst köşesinde.</li>
                    </ul>
                    <div class="dp-mock" aria-hidden="true">
                        <div class="dp-bar"><span class="dp-mute">iOS 26</span><span><?php echo $siteHost; ?></span><span class="dp-hit"><?php echo $icMore; ?></span></div>
                        <div class="dp-bar"><span class="dp-mute">iOS 18</span><span class="dp-hit"><?php echo $icShare; ?></span><span class="dp-mute">alt çubuk</span></div>
                    </div>
                </div></li>

                <li class="dp-step"><div>
                    <h3>“Ana Ekrana Ekle”yi seç <?php echo $icAdd; ?></h3>
                    <p>Açılan listeyi <strong>aşağı kaydır</strong> ve <span class="dp-key">Ana Ekrana Ekle</span> satırına dokun. Kişilerin ve uygulamaların göründüğü üst bölümde değil, altındaki listededir. Liste kısa görünüyorsa önce listeyi genişleten seçeneğe dokun.</p>
                    <div class="dp-mock" aria-hidden="true">
                        <div class="dp-bar"><span>Kopyala</span></div>
                        <div class="dp-bar"><span>Okuma Listesine Ekle</span></div>
                        <div class="dp-bar dp-hit"><strong>Ana Ekrana Ekle</strong><?php echo $icAdd; ?></div>
                    </div>
                </div></li>

                <li class="dp-step"><div>
                    <h3>“Ekle”ye dokun</h3>
                    <p>Ad olarak <strong>DersPROS</strong> yazılı gelir, değiştirmene gerek yok. Web uygulaması olarak açma anahtarı görünüyorsa <strong>açık kalsın</strong>. Kapatırsan uygulama yerine yalnızca Safari kısayolu eklenir ve bildirim alamazsın. Sonra sağ üstteki <span class="dp-key">Ekle</span>'ye dokun.</p>
                    <div class="dp-mock" aria-hidden="true">
                        <div class="dp-bar"><span class="dp-mute">Vazgeç</span><strong>Ana Ekrana Ekle</strong><span class="dp-hit"><strong>Ekle</strong></span></div>
                        <div class="dp-bar"><span class="flex items-center gap-2"><img src="<?php echo $B; ?>/assets/images/apple-touch-icon.png?v=2" alt="" class="w-7 h-7 rounded-md"> DersPROS</span></div>
                        <div class="dp-bar"><span>Web uygulaması olarak aç</span><span class="dp-switch"></span></div>
                    </div>
                </div></li>

                <li class="dp-step"><div>
                    <h3>Ana ekrandan aç ve giriş yap</h3>
                    <p>Ana ekranındaki DersPROS simgesine dokun. Uygulama Safari'den ayrı çalıştığı için ilk açılışta <strong>yeniden giriş yapman gerekir</strong>. <span class="dp-key">Beni Hatırla</span>'yı işaretlersen her seferinde şifre sormaz.</p>
                </div></li>

                <li class="dp-step"><div>
                    <h3>Bildirimleri aç</h3>
                    <p>iPhone'da bildirimler yalnızca ana ekrana eklenen uygulamada ve iOS 16.4 veya sonrasında çalışır. Uygulamanın içinden:</p>
                    <ul class="mt-2 space-y-1.5 list-disc pl-5">
                        <li><strong>Öğrenci:</strong> Bildirimler sayfasında “Anlık Bildirimler” anahtarını aç. Zaten açık görünüyorsa kapatıp yeniden aç.</li>
                        <li><strong>Koç:</strong> Bildirim Ayarları sayfasında “Bu cihazda bildirimlere izin ver” düğmesine dokun.</li>
                        <li><strong>Veli:</strong> Veli panelinin üstündeki “Bu cihazda bildirimlere izin ver” düğmesine dokun.</li>
                    </ul>
                    <p>Ardından iPhone'un sorduğu soruya <span class="dp-key">İzin Ver</span> de.</p>
                </div></li>
            </ol>

            <div class="mt-4 p-4 rounded-xl bg-slate-50 border border-slate-200">
                <h3 class="font-bold text-slate-900">iPhone'da Chrome kullanıyorsan</h3>
                <p class="mt-1 text-sm leading-relaxed">iOS 16.4 ve sonrasında Chrome'dan da eklenebilir: adres çubuğunun sağındaki paylaş simgesine <?php echo $icShare; ?> dokun, <strong>Ana Ekrana Ekle</strong>'yi seç, <strong>Ekle</strong>'ye bas. Seçeneği bulamazsan Safari'yi kullan.</p>
            </div>

            <h3 class="mt-8 text-lg font-bold text-slate-900">Takıldıysan</h3>
            <div class="mt-1">
                <details><summary>Listede “Ana Ekrana Ekle” yok</summary>
                    <p>Listenin en altına in, <strong>Eylemleri Düzenle</strong>'ye dokun ve <strong>Ana Ekrana Ekle</strong>'nin yanındaki yeşil artıya bas. Yine yoksa sayfayı Instagram gibi bir uygulamanın içinden açmış olabilirsin; adresi kopyalayıp Safari'de aç.</p></details>
                <details><summary>Simge Safari sekmesi olarak açılıyor</summary>
                    <p>Simgeyi basılı tutup sil, sonra adımları tekrarla. 4. adımda web uygulaması anahtarının açık olduğundan emin ol.</p></details>
                <details><summary>Bildirim gelmiyor</summary>
                    <p>iPhone'un Ayarlar uygulamasında Bildirimler bölümüne gir, listeden DersPROS'u seç ve <strong>Bildirimlere İzin Ver</strong>'i aç. DersPROS listede yoksa önce 6. adımı tamamla.</p></details>
                <details><summary>Uygulamayı nasıl silerim?</summary>
                    <p>Simgeyi basılı tut ve silme seçeneğine dokun. Hesabın ve verilerin silinmez, siteden kullanmaya devam edebilirsin.</p></details>
            </div>
        </section>

        <!-- ═══ ANDROID ═══ -->
        <section id="panel-android" role="tabpanel" aria-labelledby="tab-android" class="mt-8">
            <h2 class="text-xl font-bold text-slate-900">Android telefona ve tablete kurulum</h2>
            <p class="dp-only-can mt-2 leading-relaxed">En kısa yol yukarıdaki “Uygulamayı Yükle” düğmesi. İstersen menüden de kurabilirsin:</p>

            <ol class="dp-steps mt-4">
                <li class="dp-step"><div>
                    <h3>Siteyi Chrome'da aç</h3>
                    <p>Adres çubuğuna <span class="dp-key"><?php echo $siteHost; ?></span> yaz.</p>
                </div></li>
                <li class="dp-step"><div>
                    <h3>Üç nokta menüsüne dokun <?php echo $icDots; ?></h3>
                    <p>Chrome'un sağ üst köşesindedir.</p>
                </div></li>
                <li class="dp-step"><div>
                    <h3>“Ana ekrana ekle”yi seç</h3>
                    <p>Bazı sürümlerde bu seçeneğin adı <span class="dp-key">Uygulamayı yükle</span>'dir. Sana sorulursa kısayol oluşturmayı değil, <span class="dp-key">Yükle</span>'yi seç.</p>
                    <div class="dp-mock" aria-hidden="true">
                        <div class="dp-bar"><span><?php echo $siteHost; ?></span><span class="dp-hit"><?php echo $icDots; ?></span></div>
                        <div class="dp-bar dp-hit"><strong>Ana ekrana ekle</strong><?php echo $icAdd; ?></div>
                    </div>
                </div></li>
                <li class="dp-step"><div>
                    <h3>Simgeden aç</h3>
                    <p>DersPROS birkaç saniye içinde ana ekranına veya uygulama listene gelir. Açınca bildirim izni sorulursa <span class="dp-key">İzin ver</span>'i seç.</p>
                </div></li>
            </ol>

            <div class="mt-4 p-4 rounded-xl bg-slate-50 border border-slate-200">
                <h3 class="font-bold text-slate-900">Samsung İnternet kullanıyorsan</h3>
                <p class="mt-1 text-sm leading-relaxed">Sağ alttaki üç çizgili menüyü aç, sayfa ekleme seçeneğine dokun ve <strong>Ana ekran</strong>'ı seç. Adres çubuğunda indirme simgesi görünüyorsa ona dokunman da yeterli.</p>
            </div>
        </section>

        <!-- ═══ BİLGİSAYAR ═══ -->
        <section id="panel-bilgisayar" role="tabpanel" aria-labelledby="tab-bilgisayar" class="mt-8">
            <h2 class="text-xl font-bold text-slate-900">Windows veya Mac bilgisayara kurulum</h2>
            <p class="dp-only-can mt-2 leading-relaxed">En kısa yol yukarıdaki “Uygulamayı Yükle” düğmesi. İstersen tarayıcıdan da kurabilirsin:</p>

            <h3 class="mt-6 font-bold text-slate-900">Chrome veya Edge (Windows ve Mac)</h3>
            <ol class="dp-steps">
                <li class="dp-step"><div>
                    <h3>Siteyi aç</h3>
                    <p>Chrome'da veya Edge'de <span class="dp-key"><?php echo $siteHost; ?></span> adresine git.</p>
                </div></li>
                <li class="dp-step"><div>
                    <h3>Yükleme simgesine tıkla <?php echo $icPc; ?></h3>
                    <p>Adres çubuğunun sağ ucundadır. Göremezsen sağ üstteki menüyü aç: Chrome'da <span class="dp-key">Yayınla, kaydet ve paylaş</span>, Edge'de <span class="dp-key">Uygulamalar</span> altından yükleme seçeneğine tıkla.</p>
                    <div class="dp-mock" aria-hidden="true">
                        <div class="dp-bar"><span><?php echo $siteHost; ?></span><span class="dp-hit"><?php echo $icPc; ?></span></div>
                    </div>
                </div></li>
                <li class="dp-step"><div>
                    <h3>“Yükle”ye tıkla</h3>
                    <p>DersPROS kendi penceresinde açılır. Windows'ta Başlat menüsünden, Mac'te Uygulamalar'dan bulabilirsin. Kolay ulaşmak için görev çubuğuna veya Dock'a sabitle.</p>
                </div></li>
            </ol>

            <h3 class="mt-6 font-bold text-slate-900">Safari (macOS Sonoma 14 ve sonrası)</h3>
            <p class="mt-2 leading-relaxed">Siteyi Safari'de aç, menü çubuğundan <span class="dp-key">Dosya</span> &gt; <span class="dp-key">Dock'a Ekle</span>'yi seç ve <span class="dp-key">Ekle</span>'ye tıkla. İlk açılışta yeniden giriş yapman gerekir.</p>

            <h3 class="mt-6 font-bold text-slate-900">Firefox</h3>
            <p class="mt-2 leading-relaxed">Kurulum için Chrome veya Edge kullanmanı öneririz.</p>
        </section>

        <p class="mt-12 pt-6 border-t border-slate-200 text-sm">
            Hâlâ kuramadın mı? <a class="dp-link" href="<?php echo $B; ?>/destek/iletisim.php">Bize yaz</a>, cihazının modelini de belirt.
        </p>
    </div>
</div>

<script>
(function () {
    'use strict';
    var info = window.DPInstall || { platform: 'bilgisayar', inAppBrowser: false };
    var tabs = Array.prototype.slice.call(document.querySelectorAll('.dp-tab'));

    function select(key, focus) {
        tabs.forEach(function (t) {
            var on = t.dataset.panel === key;
            t.setAttribute('aria-selected', on ? 'true' : 'false');
            t.tabIndex = on ? 0 : -1;
            document.getElementById(t.getAttribute('aria-controls')).hidden = !on;
            if (on && focus) t.focus();
        });
    }
    function fromHash() {
        var h = location.hash.slice(1);
        return tabs.some(function (t) { return t.dataset.panel === h; }) ? h : null;
    }

    tabs.forEach(function (t, i) {
        t.addEventListener('click', function () {
            select(t.dataset.panel);
            history.replaceState(null, '', '#' + t.dataset.panel);
        });
        t.addEventListener('keydown', function (e) {
            var step = e.key === 'ArrowRight' ? 1 : (e.key === 'ArrowLeft' ? -1 : 0);
            if (!step) return;
            e.preventDefault();
            select(tabs[(i + step + tabs.length) % tabs.length].dataset.panel, true);
        });
    });
    window.addEventListener('hashchange', function () { var h = fromHash(); if (h) select(h); });
    select(fromHash() || (info.platform === 'ipad' ? 'iphone' : info.platform));

    if (info.inAppBrowser) {
        document.getElementById('dpInAppBrowser').textContent =
            (info.platform === 'iphone' || info.platform === 'ipad') ? "Safari'yi" : "Chrome'u";
        document.getElementById('dpInApp').classList.remove('hidden');
    }

    document.addEventListener('dp:installed', function () {
        document.getElementById('dpInstalledMsg').classList.remove('hidden');
    });

    document.querySelectorAll('[data-dp-copy]').forEach(function (btn) {
        var label = btn.textContent;
        btn.addEventListener('click', function () {
            var url = location.origin + '<?php echo $B; ?>/uygulama.php';
            function done() {
                btn.textContent = 'Kopyalandı';
                setTimeout(function () { btn.textContent = label; }, 2000);
            }
            // Pano izni yoksa (uygulama içi tarayıcılar) adresi seçilebilir pencerede göster
            function fallback() { window.prompt('Adresi kopyala:', url); }
            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(url).then(done, fallback);
            } else { fallback(); }
        });
    });
})();
</script>

<?php include 'footer.php'; ?>
