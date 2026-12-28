<?php
/**
 * student/video_player.php — Video görevi: tam ekran, izleme takipli oynatıcı
 * (student/modals.php tarafından include edilir)
 *
 * Ölçüm: yarım saniyede bir oynatıcının konumu okunur. Konum, geçen süre × hız kadar
 * ilerlediyse o aralık "izlendi"dir; daha fazla sıçradıysa ileri sarmadır ve sayılmaz.
 * Aralıklar 10 sn'de bir ajax/watch_api.php'ye gönderilir (kural ve doğrulama: youtube_lib.php).
 *
 * YouTube şartları gereği oynatıcının üstüne hiçbir şey bindirilmez, kontrolleri
 * kapatılmaz, ileri sarma engellenmez. Bu yüzden bilgi çubukları oynatıcının dışındadır.
 */
?>
<style>
#videoTaskModal{ position:fixed; inset:0; height:100vh; height:100dvh; z-index:9999; display:none; flex-direction:column; background:#0b1020; color:#fff; }
#videoTaskModal.is-open{ display:flex; }
#vtStage{ flex:1 1 auto; min-height:0; display:flex; align-items:center; justify-content:center; background:#000; }
#vtStage iframe, #vtPlayer{ width:100%; height:100%; border:0; }
#vtFoot{ flex:0 0 auto; padding:10px 14px calc(12px + env(safe-area-inset-bottom)); max-height:46vh; overflow-y:auto; }
#vtBar{ display:flex; gap:1px; height:10px; border-radius:6px; overflow:hidden; background:#1e293b; }
#vtBar i{ flex:1; background:#334155; }
#vtBar i.s1{ background:#065f46; } #vtBar i.s2{ background:#10b981; } #vtBar i.s3{ background:#fbbf24; }
/* Yatay tutulan telefon: video olabildiğince büyük, alt bilgi tek satır */
@media (orientation:landscape) and (max-height:500px){
    #vtHead{ padding-top:4px; padding-bottom:4px; } #vtHead .vt-sub{ display:none; }
    #vtFoot{ padding:4px 12px; } #vtFoot .vt-extra{ display:none; }
}
</style>

<div id="videoTaskModal" role="dialog" aria-modal="true" aria-label="Video görevi">
    <div id="vtHead" class="flex-shrink-0 flex items-center gap-3 px-4 py-2.5 bg-[#223488]">
        <div class="min-w-0 flex-1">
            <p id="vtTitle" class="font-black text-sm leading-tight truncate"></p>
            <p id="vtSub" class="vt-sub text-[11px] font-semibold text-blue-100/80 truncate"></p>
        </div>
        <button type="button" id="vtFs" class="hidden shrink-0 rounded-lg bg-white/15 hover:bg-white/25 px-3 py-2 text-xs font-bold transition" title="Tam ekran">⛶ Tam ekran</button>
        <button type="button" id="vtClose" aria-label="Kapat" class="shrink-0 rounded-lg bg-white/15 hover:bg-white/25 w-9 h-9 font-black transition">✕</button>
    </div>

    <div id="vtStage"></div>

    <div id="vtFoot">
        <div class="max-w-4xl mx-auto space-y-2.5">
            <div id="vtTrack" class="hidden">
                <div class="flex items-baseline justify-between gap-3 mb-1">
                    <span class="text-sm font-black"><span id="vtPct">%0</span> <span class="font-semibold text-slate-300">izlendi</span></span>
                    <span id="vtTime" class="text-[11px] font-semibold text-slate-400"></span>
                </div>
                <div id="vtBar" aria-hidden="true"></div>
                <p class="vt-extra text-[11px] text-slate-400 mt-1">Atladığın yerler sayılmaz; dönüp izlersen tamamlanır.</p>
            </div>
            <p id="vtMsg" role="status" class="hidden rounded-xl bg-amber-400/15 border border-amber-300/40 text-amber-100 text-xs font-semibold px-3 py-2"></p>
            <p id="vtNote" class="vt-extra hidden rounded-xl bg-white/10 text-amber-100 text-xs font-semibold px-3 py-2"></p>

            <div id="vtAsk" class="hidden rounded-xl bg-amber-50 text-amber-900 text-xs font-semibold p-3">
                <p id="vtAskText"></p>
                <div class="flex flex-wrap gap-2 mt-2.5">
                    <button type="button" id="vtAskNo" class="flex-1 rounded-lg bg-[#223488] hover:bg-[#314595] text-white font-black px-3 py-2.5 transition"></button>
                    <button type="button" id="vtAskYes" class="flex-1 rounded-lg bg-white border border-amber-300 hover:bg-amber-100 font-bold px-3 py-2.5 transition"></button>
                </div>
            </div>

            <form method="POST" id="vtForm" class="vt-extra flex flex-wrap gap-2">
                <input type="hidden" name="update_status" value="1">
                <input type="hidden" name="schedule_id" id="vtSchedId">
                <input type="hidden" name="status" id="vtStatus" value="yapildi">
                <input type="hidden" name="amount" id="vtAmount" value="1">
                <button type="submit" id="vtDone" class="flex-[2] min-w-[150px] rounded-xl px-4 py-3 text-sm font-black transition"></button>
                <button type="button" id="vtExt" class="flex-1 min-w-[130px] rounded-xl bg-white/10 hover:bg-white/20 px-4 py-3 text-xs font-bold transition"></button>
            </form>
        </div>
    </div>
</div>

<script>
(function () {
    'use strict';
    var API  = <?php echo json_encode((defined('BASE_URL') ? BASE_URL : '') . '/ajax/watch_api.php'); ?>;
    var BEAT = 10000; // ms
    function $(id) { return document.getElementById(id); }
    var modal = $('videoTaskModal');
    var cur = null; // açık görevin tüm durumu
    var lastPos = {}; // görev id -> kalınan saniye (sayfa yenilenmeden yeniden açılırsa)

    // Tek videoyu gösteren YouTube linkinden ID (yalnız liste linki ise null)
    function ytId(u) {
        var m = String(u || '').match(/(?:youtube(?:-nocookie)?\.com\/(?:watch\?(?:[^#]*&)?v=|embed\/|shorts\/|live\/)|youtu\.be\/)([A-Za-z0-9_-]{11})(?![A-Za-z0-9_-])/i);
        return m && m[1] !== 'videoseries' ? m[1] : null;
    }
    function isHttp(u) { return /^https?:\/\//i.test(String(u || '')); }
    function hms(s) {
        s = Math.max(0, Math.round(s));
        var h = Math.floor(s / 3600), m = Math.floor(s % 3600 / 60), x = s % 60, p = function (n) { return (n < 10 ? '0' : '') + n; };
        return h ? h + ':' + p(m) + ':' + p(x) : m + ':' + p(x);
    }
    function show(id, on) { $(id).classList.toggle('hidden', !on); }
    function msg(t) { $('vtMsg').textContent = t || ''; show('vtMsg', !!t); }
    function post(action, body, last) {
        var data = JSON.stringify(body), url = API + '?action=' + action;
        // Sayfa kapanırken normal istek iptal olabilir; sendBeacon garanti teslim eder
        if (last && navigator.sendBeacon) { navigator.sendBeacon(url, new Blob([data], { type: 'application/json' })); return Promise.resolve(null); }
        return fetch(url, { method: 'POST', credentials: 'same-origin', keepalive: true, headers: { 'Content-Type': 'application/json' }, body: data })
            .then(function (r) { return r.json(); });
    }

    // ── YouTube IFrame API (yalnız ilk video açılınca yüklenir) ──
    var apiP = null;
    function loadApi() {
        if (window.YT && window.YT.Player) return Promise.resolve();
        if (!apiP) apiP = new Promise(function (ok, no) {
            window.onYouTubeIframeAPIReady = ok;
            var s = document.createElement('script');
            s.src = 'https://www.youtube.com/iframe_api';
            s.onerror = no; document.head.appendChild(s);
            setTimeout(no, 15000);
        }).catch(function (e) { apiP = null; throw e || new Error('yt'); });
        return apiP;
    }

    // ── Ölçüm ──
    function sample() {
        var c = cur;
        if (!c || !c.player || !c.ready) return;
        var now = performance.now(), pos = c.player.getCurrentTime() || 0, dt = (now - c.at) / 1000;
        c.at = now;
        if (!c.playing) return; // duraklatılmış: c.pos eski yerinde kalır, bu sırada sardıysa ilk oynayışta yakalanır
        if (c.pos === null) c.pos = c.runFrom = pos;
        var dp = pos - c.pos, max = dt * (c.player.getPlaybackRate() || 1) + 1;
        if (dp < 0 || dp > max) {                    // sarma: süren aralığı kapat, yenisini başlat
            closeRun(c);
            // Açılışta oynatıcının kaldığı yere kendi sıçraması atlama değildir
            var resume = c.startAt && c.pos < 2 && Math.abs(pos - c.startAt) < 5;
            if (dp > max && !resume) c.jumps.push([Math.floor(c.pos), Math.floor(pos)]);
            c.runFrom = pos;
        } else if (dp > 0) {
            if (document.hidden) { closeRun(c); c.hidden += dt; c.runFrom = pos; } // görünmüyorken sayılmaz
            c.wall += dt;
        }
        c.pos = pos;
    }
    function closeRun(c) {
        if (c.runFrom === null || c.pos === null) return;
        var a = Math.floor(c.runFrom), b = Math.floor(c.pos);
        if (b > a) { c.segs.push([a, b]); c.runFrom = b; } // tam saniyeler gider, kesir sonraki aralığa kalır
    }
    function pack(c) {
        closeRun(c);
        if (!c.segs.length && !c.jumps.length && c.wall < 1) return null;
        var p = { session_id: c.session, seq: ++c.seq, segs: c.segs, jumps: c.jumps, pos: Math.floor(c.pos || 0), wall: Math.round(c.wall), hidden: Math.round(c.hidden) };
        c.segs = []; c.jumps = []; c.wall = c.hidden = 0;
        return p;
    }
    // Sayfa gizleniyor/kapanıyor: teslim edilmemiş paket + eldeki son aralık beacon ile gider
    function flushLast() {
        var c = cur;
        if (!c || !c.session) return;
        if (c.pending && !c.busy) { post('beat', c.pending, true); c.pending = null; }
        var p = pack(c);
        if (p) post('beat', p, true);
    }
    function flush(c) {
        c = c || cur;
        if (!c || !c.session) return Promise.resolve();
        if (c.busy) return c.busy;
        c.pending = c.pending || pack(c);
        if (!c.pending) return Promise.resolve();
        c.busy = post('beat', c.pending).then(function (j) {
            c.busy = null; c.pending = null;
            if (j.ok) { paintCard(c, j.watch); if (c === cur) paint(j.watch); }
            else if (c === cur) { if (j.gone) takenOver(c); else msg(j.error || 'İzleme kaydedilemedi.'); }
        }, function () { c.busy = null; }); // ağ hatası: aynı paket (aynı seq) sonraki turda yeniden gider
        return c.busy;
    }
    function takenOver(c) {
        c.session = null;
        try { c.player.pauseVideo(); } catch (e) {}
        ask('Bu video başka bir sekmede ya da cihazda açıldı, burada izleme sayılmıyor.', 'Buradan devam et', 'Kapat',
            function () { startSession(c).then(function () { try { c.player.playVideo(); } catch (e) {} }); }, close);
    }
    function paint(w) {
        show('vtTrack', true);
        $('vtPct').textContent = '%' + w.pct;
        $('vtTime').textContent = hms(w.unique_sec) + ' / ' + hms(w.duration);
        $('vtBar').innerHTML = w.bar.replace(/./g, function (d) { return '<i class="s' + (+d) + '"></i>'; });
        cur.pct = w.pct;
    }
    // Program sayfasındaki kartın ilerleme çubuğu + bir sonraki açılış için kalınan yer
    function paintCard(c, w) {
        lastPos[c.item.id] = w.last_pos;
        var card = document.querySelector('[data-vt-card="' + c.item.id + '"]');
        if (card) {
            card.classList.toggle('hidden', w.pct < 1);
            card.querySelector('[data-vt-fill]').style.width = w.pct + '%';
            card.querySelector('[data-vt-pct]').textContent = '%' + w.pct;
        }
    }
    function startSession(c) {
        return post('start', { item_id: +c.item.id, duration: Math.floor(c.player.getDuration() || 0) }).then(function (j) {
            if (c !== cur) return;
            if (!j.ok) { msg((j.error || 'İzleme kaydı başlatılamadı.') + ' Koçun ne kadar izlediğini göremeyebilir.'); return; }
            c.session = j.session_id; c.seq = 0; c.pending = null;
            paint(j.watch);
        }).catch(function () { if (c === cur) msg('İzleme kaydı başlatılamadı. İnternetini kontrol edip videoyu yeniden aç.'); });
    }

    // ── Oynatıcı ──
    function mount(c) {
        var box = document.createElement('div');
        box.id = 'vtPlayer';
        $('vtStage').innerHTML = ''; $('vtStage').appendChild(box);
        loadApi().then(function () {
            if (c !== cur) return;
            c.player = new YT.Player(box, {
                videoId: c.vid, width: '100%', height: '100%',
                playerVars: { playsinline: 1, rel: 0, fs: 1, hl: 'tr', origin: location.origin, start: c.startAt },
                events: {
                    onReady: function () { if (c !== cur) return; c.ready = true; startSession(c); },
                    onStateChange: function (e) {
                        if (c !== cur) return;
                        sample();
                        var was = c.playing;
                        c.playing = e.data === YT.PlayerState.PLAYING;
                        c.at = performance.now();
                        if (was && !c.playing) {
                            if (e.data === YT.PlayerState.ENDED) { c.pos = Math.max(c.pos || 0, c.player.getDuration() || 0); }
                            flush();
                        }
                        if (e.data === YT.PlayerState.ENDED) ended(c);
                        // Süre ancak oynatma başlayınca bilinebildiyse oturumu şimdi aç
                        if (c.playing && !c.session && !c.retried) { c.retried = true; startSession(c); }
                    },
                    onError: function () { if (c === cur) fail('Bu video sitede oynatılamıyor (sahibi izin vermemiş ya da video kaldırılmış). YouTube\'da açıp izledikten sonra "İzledim" diyebilirsin.'); }
                }
            });
        }).catch(function () { if (c === cur) fail('YouTube oynatıcısı yüklenemedi. İnternet bağlantını kontrol edip yeniden dene.'); });
    }
    function fail(t) { cur.failed = true; msg(t); }
    function ended(c) {
        (c.busy || Promise.resolve()).then(function () { return c === cur ? flush(c) : null; }).then(function () {
            if (c === cur && c.item.status !== 'yapildi') {
                msg(c.pct >= 90 ? 'Videoyu bitirdin 👏 Aşağıdan "İzledim" diyerek görevi tamamla.' : 'Video bitti ama %' + c.pct + ' izlenmiş görünüyor. Koyu kalan yerler izlenmedi.');
            }
        });
    }

    // ── Oynatıcı dışı soru kutusu (YouTube'da aç / az izlendi / başka sekme) ──
    var askYes = null, askNo = null;
    function ask(text, no, yes, onNo, onYes) {
        $('vtAskText').textContent = text; $('vtAskNo').textContent = no; $('vtAskYes').textContent = yes;
        askNo = onNo; askYes = onYes; show('vtAsk', true); $('vtAskNo').focus();
    }
    $('vtAskNo').addEventListener('click', function () { show('vtAsk', false); if (askNo) askNo(); });
    $('vtAskYes').addEventListener('click', function () { show('vtAsk', false); if (askYes) askYes(); });

    function open(item) {
        if (cur) close();
        var url = item.yt_video_id ? 'https://www.youtube.com/watch?v=' + item.yt_video_id : (isHttp(item.resource_url) ? item.resource_url : '');
        var vid = item.yt_video_id || ytId(url), done = item.status === 'yapildi';
        cur = { item: item, url: url, vid: vid, player: null, ready: false, playing: false, session: null, seq: 0, pending: null, busy: null,
                pos: null, runFrom: null, at: performance.now(), segs: [], jumps: [], wall: 0, hidden: 0, pct: 0, startAt: 0 };
        // Kaldığı yerden devam; son 15 saniyedeyse baştan
        var lp = lastPos[item.id] !== undefined ? lastPos[item.id] : +(item.yt_last_pos || 0), len = +(item.yt_watch_duration || item.yt_duration || 0);
        if (lp > 10 && lp < len - 15) cur.startAt = lp;

        var subj = item.edu_subject_name || item.custom_subject || item.subject_name || '';
        var top  = item.edu_topic_name || item.custom_topic || item.topic_name || '';
        $('vtTitle').textContent = item.yt_title || item.resource_title || top || 'Video görevi';
        $('vtSub').textContent = [subj, top, item.yt_channel].filter(Boolean).join(' › ');
        $('vtNote').textContent = item.task_note ? '📝 ' + item.task_note : ''; show('vtNote', !!item.task_note);
        $('vtSchedId').value = item.id;
        $('vtStatus').value = done ? 'bekliyor' : 'yapildi';
        // "Geri al"da miktar video hedefi olan 1'dir (0 yazılırsa görev "0 video" görünür)
        $('vtAmount').value = 1;
        $('vtDone').textContent = done ? '↩︎ İzledim işaretini geri al' : '✅ İzledim';
        $('vtDone').className = 'flex-[2] min-w-[150px] rounded-xl px-4 py-3 text-sm font-black transition ' + (done ? 'bg-white/10 hover:bg-white/20 text-white' : 'bg-emerald-500 hover:bg-emerald-600 text-white');
        $('vtExt').textContent = vid ? 'YouTube\'da aç ↗' : '🔗 Videoyu aç ↗';
        show('vtExt', !!url); show('vtAsk', false); show('vtTrack', false); msg('');
        show('vtFs', !!(modal.requestFullscreen || modal.webkitRequestFullscreen));

        modal.classList.add('is-open');
        document.documentElement.style.overflow = 'hidden';
        $('vtStage').innerHTML = '';
        if (vid) { mount(cur); if (cur.startAt) msg('Kaldığın yerden (' + hms(cur.startAt) + ') devam ediyorsun.'); }
        else msg(url ? 'Bu görevde tek bir video yerine liste ya da başka bir bağlantı var; izleme süresi ölçülemez.' : 'Bu göreve bağlantı eklenmemiş, koçuna sorabilirsin.');
        $('vtClose').focus();
    }
    function close() {
        if (!cur) return;
        var c = cur;
        sample(); flush(c).then(function () { return flush(c); });
        try { if (c.player && c.player.destroy) c.player.destroy(); } catch (e) {}
        cur = null;
        $('vtStage').innerHTML = '';
        modal.classList.remove('is-open');
        document.documentElement.style.overflow = '';
        if (document.fullscreenElement || document.webkitFullscreenElement) (document.exitFullscreen || document.webkitExitFullscreen).call(document);
    }

    $('vtClose').addEventListener('click', close);
    $('vtFs').addEventListener('click', function () {
        if (document.fullscreenElement || document.webkitFullscreenElement) (document.exitFullscreen || document.webkitExitFullscreen).call(document);
        else (modal.requestFullscreen || modal.webkitRequestFullscreen).call(modal);
    });
    ['fullscreenchange', 'webkitfullscreenchange'].forEach(function (ev) {
        document.addEventListener(ev, function () { $('vtFs').textContent = (document.fullscreenElement || document.webkitFullscreenElement) ? '⛶ Küçült' : '⛶ Tam ekran'; });
    });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && cur && !document.fullscreenElement) close(); });

    $('vtExt').addEventListener('click', function () {
        var c = cur;
        function go() {
            window.open(c.url, '_blank', 'noopener');
            if (c.vid) post('external', { item_id: +c.item.id }).catch(function () {});
        }
        if (!c.vid || c.failed) { go(); return; }
        try { c.player.pauseVideo(); } catch (e) {}
        ask('⚠️ YouTube\'da izlersen koçun ne kadar izlediğini göremez ve bu görev "izleme verisi yok" diye görünür. Videoyu buradan izlemeni öneriyoruz.',
            'Burada izle', 'Yine de YouTube\'da aç', function () { try { c.player.playVideo(); } catch (e) {} }, go);
    });

    $('vtForm').addEventListener('submit', function (e) {
        e.preventDefault();
        var c = cur, form = this;
        function send() {
            $('vtDone').disabled = true;
            sample();
            // Son izlenen saniyeler de kayda geçsin; ağ yavaşsa en çok 2 sn bekle
            Promise.race([flush(), new Promise(function (r) { setTimeout(r, 2000); })]).then(function () { form.submit(); }, function () { form.submit(); });
        }
        if ($('vtStatus').value !== 'yapildi' || !c.vid || c.pct >= 50) { send(); return; }
        ask('Bu videonun %' + c.pct + '\'i burada izlenmiş görünüyor. YouTube\'da izlediysen yine de işaretleyebilirsin; koçun bunu izleme verisiyle birlikte görür.',
            'İzlemeye devam et', 'Yine de İzledim', null, send);
    });

    setInterval(sample, 500);
    setInterval(function () { flush(); }, BEAT);
    document.addEventListener('visibilitychange', function () {
        if (!document.hidden || !cur) return;
        sample();
        if (cur.playing) { try { cur.player.pauseVideo(); } catch (e) {} } // arka planda oynatma yok
        flushLast();
    });
    window.addEventListener('pagehide', function () { if (cur) { sample(); flushLast(); } });

    window.openVideoTaskModal = open;
    window.closeVideoTaskModal = close;
})();
</script>
