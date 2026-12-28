<?php
// koc/youtube.php — YouTube Kütüphanesi: ortak video kütüphanesi, yapay zeka ile ekleme, öğrenci izleme raporu.
// Tüm veri işlemleri ajax/youtube_api.php üzerinden yapılır.

if (session_status() === PHP_SESSION_NONE) session_start();
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../education_lib.php';

if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role'] ?? '', ['teacher','admin','superuser'], true)) {
    header("Location: ../index.php"); exit;
}
education_ensure_schema($pdo);

$uid = (int)$_SESSION['user_id'];

// Öğrenci takibi: yalnızca bu öğretmene bağlı öğrenciler
$students = [];
try {
    $st = $pdo->prepare("SELECT u.id, u.username, u.first_name, u.last_name FROM users u JOIN coaching_relationships cr ON u.id = cr.student_id WHERE cr.teacher_id = ? ORDER BY u.first_name ASC, u.last_name ASC");
    $st->execute([$uid]);
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $s) {
        $name = trim(($s['first_name'] ?? '') . ' ' . ($s['last_name'] ?? ''));
        $students[(int)$s['id']] = $name !== '' ? $name : (string)$s['username'];
    }
} catch (Throwable $e) {
    error_log('youtube.php students: ' . $e->getMessage());
}

$B = defined('BASE_URL') ? BASE_URL : '';
?>
<?php require_once __DIR__ . '/../header.php'; ?>
<style>
    .yt-btn { display:inline-flex; align-items:center; justify-content:center; gap:.4rem; border-radius:.75rem; padding:.55rem 1rem; font-size:.8125rem; font-weight:700; line-height:1.25rem; transition:background-color .15s, opacity .15s; white-space:nowrap; }
    .yt-btn:disabled { opacity:.55; cursor:not-allowed; }
    .yt-primary { background:#223488; color:#fff; } .yt-primary:hover:not(:disabled) { background:#314595; }
    .yt-accent { background:#ec9731; color:#1f1300; } .yt-accent:hover:not(:disabled) { background:#f2a84d; }
    .yt-ghost { background:#fff; color:#475569; border:1px solid #e2e8f0; } .yt-ghost:hover:not(:disabled) { background:#f8fafc; }
    .yt-danger { background:#fff; color:#dc2626; border:1px solid #fecaca; } .yt-danger:hover:not(:disabled) { background:#fef2f2; }
    .yt-sm { padding:.3rem .65rem; font-size:.75rem; border-radius:.6rem; }
    :where(.yt-input) { width:100%; }
    #yt-app [hidden] { display:none !important; }
    .yt-input { min-width:0; border:1px solid #e2e8f0; border-radius:.75rem; padding:.55rem .75rem; font-size:.875rem; background:#fff; }
    .yt-card { background:#fff; border:1px solid #e0e7ff; border-radius:1rem; box-shadow:0 1px 2px rgba(15,23,42,.05); }
    .yt-badge { display:inline-flex; align-items:center; gap:.25rem; border-radius:999px; padding:.1rem .55rem; font-size:.6875rem; font-weight:700; line-height:1.1rem; }
    .yt-thumb { aspect-ratio:16/9; object-fit:cover; background:#e2e8f0; border-radius:.6rem; flex:none; }
    #yt-app :focus-visible, #yt-edit :focus-visible { outline:3px solid #ec9731; outline-offset:2px; }
    .yt-tab { border-bottom:3px solid transparent; padding:.7rem .25rem; font-size:.875rem; font-weight:700; color:#64748b; white-space:nowrap; }
    @media (max-width:479px) { .yt-tab { font-size:.75rem; flex:1; padding-left:0; padding-right:0; } .yt-tab .yt-ico { display:block; font-size:1rem; } }
    .yt-tab[aria-selected="true"] { color:#223488; border-color:#ec9731; }
    .yt-seg { display:inline-flex; background:#e0e7ff; border-radius:.8rem; padding:.2rem; gap:.2rem; }
    .yt-seg button { border-radius:.65rem; padding:.4rem .8rem; font-size:.75rem; font-weight:700; color:#475569; }
    .yt-seg button[aria-pressed="true"] { background:#fff; color:#223488; box-shadow:0 1px 2px rgba(15,23,42,.12); }
    .yt-spin { width:1em; height:1em; border:2px solid currentColor; border-right-color:transparent; border-radius:50%; animation:yt-rot .7s linear infinite; flex:none; }
    @keyframes yt-rot { to { transform:rotate(360deg); } }
    .yt-rrow { content-visibility:auto; contain-intrinsic-size:auto 90px; }
    #yt-edit::backdrop { background:rgba(15,23,42,.6); }
    summary.yt-sum { list-style:none; cursor:pointer; } summary.yt-sum::-webkit-details-marker { display:none; }
    details[open] > summary .yt-chev { transform:rotate(90deg); }
    .yt-chev { display:inline-block; transition:transform .15s; color:#94a3b8; }
    .yt-strip { display:flex; height:10px; border-radius:999px; overflow:hidden; background:#e2e8f0; }
    .yt-strip i { display:block; height:100%; }
    .c0 { background:#e2e8f0; } .c1 { background:#fcd34d; } .c2 { background:#16a34a; } .c3 { background:#223488; }
    #yt-savebar { bottom:calc(90px + env(safe-area-inset-bottom)); }
    @media (min-width:1024px) { #yt-savebar { bottom:12px; } }
</style>

<div id="yt-app" class="w-full max-w-7xl mx-auto p-4 lg:p-8 min-w-0">
    <div class="mb-4">
        <h1 class="text-2xl font-bold text-slate-800 flex items-center gap-2"><img src="<?= $B ?>/assets/images/youtube.svg" alt="" class="w-8 h-8">YouTube Kütüphanesi</h1>
        <p class="text-sm text-slate-500 mt-1">Ders videolarını konulara ayırıp kütüphaneye ekleyin, öğrencinin ne kadarını izlediğini görün.</p>
    </div>

    <div role="tablist" aria-label="YouTube bölümleri" class="flex gap-2 sm:gap-8 border-b border-indigo-100 mb-5 overflow-x-auto">
        <button type="button" role="tab" class="yt-tab" data-tab="kutuphane" id="tabbtn-kutuphane" aria-controls="tab-kutuphane"><span class="yt-ico" aria-hidden="true">📚</span> Kütüphane</button>
        <button type="button" role="tab" class="yt-tab" data-tab="ekle" id="tabbtn-ekle" aria-controls="tab-ekle"><span class="yt-ico" aria-hidden="true">➕</span> Video Ekle</button>
        <button type="button" role="tab" class="yt-tab" data-tab="takip" id="tabbtn-takip" aria-controls="tab-takip"><span class="yt-ico" aria-hidden="true">📈</span> Öğrenci Takibi</button>
    </div>

    <!-- ═══ KÜTÜPHANE ═══ -->
    <section id="tab-kutuphane" role="tabpanel" aria-labelledby="tabbtn-kutuphane" hidden>
        <div class="flex flex-col md:flex-row md:items-center gap-2 mb-4">
            <div class="yt-seg self-start" role="group" aria-label="Kapsam">
                <button type="button" data-scope="system" aria-pressed="true">Sistem (tüm koçlar)</button>
                <button type="button" data-scope="mine" aria-pressed="false">Benim Eklediklerim</button>
            </div>
            <input id="lib-q" type="search" class="yt-input md:flex-1" placeholder="Video, kanal ya da konu ara…" aria-label="Kütüphanede ara" maxlength="100">
            <label class="inline-flex items-center gap-2 text-sm font-semibold text-slate-600 px-1 cursor-pointer">
                <input id="lib-maarif" type="checkbox" class="w-4 h-4 accent-[#223488]"> Maarif
            </label>
        </div>
        <div id="lib-msg" aria-live="polite"></div>
        <div class="grid grid-cols-1 lg:grid-cols-[240px_minmax(0,1fr)] gap-4 items-start">
            <aside id="lib-aside" class="min-w-0">
                <select id="lib-subject-select" class="yt-input lg:hidden" aria-label="Alan ve ders"></select>
                <nav id="lib-nav" class="yt-card p-2 hidden lg:block" aria-label="Alan ve ders"></nav>
            </aside>
            <div id="lib-list" class="min-w-0 space-y-3"></div>
        </div>
    </section>

    <!-- ═══ VİDEO EKLE ═══ -->
    <section id="tab-ekle" role="tabpanel" aria-labelledby="tabbtn-ekle" hidden>
        <form id="add-form" class="yt-card p-4 mb-4">
            <label for="add-input" class="block text-sm font-bold text-slate-700 mb-2">YouTube'dan ne ekleyeceksiniz?</label>
            <div class="flex flex-col sm:flex-row gap-2">
                <input id="add-input" class="yt-input sm:flex-1" placeholder="YouTube linki, oynatma listesi, kanal linki ya da kanal adı yapıştır" autocomplete="off">
                <button id="add-go" type="submit" class="yt-btn yt-primary">Getir</button>
            </div>
            <p class="text-xs text-slate-400 mt-2">Videolar indirilmez; yalnızca linkleri kaydedilir.</p>
        </form>
        <div id="add-msg" aria-live="polite"></div>
        <div id="add-channels"></div>
        <div id="add-playlists"></div>
        <div id="add-review" hidden>
            <div class="yt-card p-4 mb-3">
                <div id="rv-head"></div>
                <div class="mt-3 pt-3 border-t border-slate-100">
                    <p class="text-xs font-bold text-slate-500 uppercase tracking-wide mb-2">Alan / Ders</p>
                    <div id="rv-chips" class="flex flex-wrap gap-2 mb-2"></div>
                    <div class="flex flex-col sm:flex-row gap-2 sm:items-center">
                        <select id="rv-cat" class="yt-input sm:w-44" aria-label="Alan"></select>
                        <select id="rv-subj" class="yt-input sm:w-60" aria-label="Ders"></select>
                        <button type="button" id="rv-match" class="yt-btn yt-accent" hidden></button>
                    </div>
                    <div id="rv-status" class="mt-2 text-sm" aria-live="polite"></div>
                </div>
            </div>
            <div class="yt-card p-3 mb-3 flex flex-col lg:flex-row lg:flex-wrap lg:items-center gap-2">
                <div class="flex flex-wrap gap-2 items-center">
                    <button type="button" class="yt-btn yt-ghost yt-sm" id="rv-all">Tümünü seç</button>
                    <button type="button" class="yt-btn yt-ghost yt-sm" id="rv-none">Hiçbirini seçme</button>
                    <button type="button" class="yt-btn yt-ghost yt-sm" id="rv-unmatched" aria-pressed="false"></button>
                </div>
                <div class="flex gap-2 items-center lg:ml-auto min-w-0">
                    <select id="rv-bulk-topic" class="yt-input lg:w-64" aria-label="Seçili satırlara konu ata"></select>
                    <button type="button" class="yt-btn yt-ghost yt-sm" id="rv-bulk-apply">Seçililere ata</button>
                </div>
                <label class="inline-flex items-center gap-2 text-sm font-semibold text-slate-600 cursor-pointer">
                    <input type="checkbox" id="rv-maarif-all" class="w-4 h-4 accent-[#223488]"> Tümü Maarif
                </label>
            </div>
            <ul id="rv-rows" class="space-y-2"></ul>
            <div class="h-28 lg:h-24" aria-hidden="true"></div>
            <div id="yt-savebar" class="fixed left-0 right-0 z-40 px-3 pointer-events-none">
                <div class="yt-card max-w-7xl mx-auto p-3 flex items-center justify-between gap-2 pointer-events-auto" style="box-shadow:0 8px 30px rgba(15,23,42,.18)">
                    <div class="min-w-0">
                        <p id="rv-count" class="text-xs sm:text-sm font-bold text-slate-700"></p>
                        <p id="rv-save-err" class="text-xs font-semibold text-red-600" role="alert"></p>
                    </div>
                    <button type="button" id="rv-save" class="yt-btn yt-primary">📚 Kütüphaneye Ekle</button>
                </div>
            </div>
        </div>
    </section>

    <!-- ═══ ÖĞRENCİ TAKİBİ ═══ -->
    <section id="tab-takip" role="tabpanel" aria-labelledby="tabbtn-takip" hidden>
        <?php if (!$students): ?>
            <div class="yt-card p-8 text-center text-sm text-slate-500">Henüz size bağlı öğrenci yok. Öğrenci ekledikten sonra izleme raporunu burada görebilirsiniz.</div>
        <?php else: ?>
        <div class="yt-card p-3 mb-4 flex flex-col md:flex-row md:items-center gap-2">
            <select id="tr-student" class="yt-input md:w-64" aria-label="Öğrenci">
                <option value="">— Öğrenci seç —</option>
                <?php foreach ($students as $id => $name): ?>
                    <option value="<?= $id ?>"><?= htmlspecialchars($name, ENT_QUOTES, 'UTF-8') ?></option>
                <?php endforeach; ?>
            </select>
            <div class="yt-seg self-start md:self-auto" role="group" aria-label="Tarih aralığı">
                <button type="button" data-range="week" aria-pressed="false">Bu hafta</button>
                <button type="button" data-range="30" aria-pressed="true">Son 30 gün</button>
                <button type="button" data-range="all" aria-pressed="false">Tümü</button>
            </div>
            <div class="flex gap-2 md:ml-auto">
                <select id="tr-subject" class="yt-input md:w-48" aria-label="Ders filtresi"><option value="">Tüm dersler</option></select>
                <select id="tr-state" class="yt-input md:w-48" aria-label="Durum filtresi">
                    <option value="">Tüm durumlar</option>
                    <option value="tam">Tam izlenen</option>
                    <option value="kismi">Kısmen</option>
                    <option value="beyan">Beyan</option>
                    <option value="izlenmedi">İzlenmeyen</option>
                    <option value="celiski">⚠ Yapıldı dedi, az izledi</option>
                </select>
            </div>
        </div>
        <div id="tr-msg" aria-live="polite"></div>
        <div id="tr-body"></div>
        <p class="text-[11px] text-slate-400 mt-6">Süreler oynatıcının bildirdiği süredir, dikkat ölçmez.</p>
        <?php endif; ?>
    </section>
</div>

<dialog id="yt-edit" class="rounded-2xl p-0 w-[min(30rem,calc(100vw-1.5rem))] shadow-2xl" aria-labelledby="ed-h">
    <form id="ed-form" class="p-5 space-y-3">
        <h2 id="ed-h" class="text-lg font-bold text-slate-800">Videoyu düzenle</h2>
        <label class="block text-xs font-bold text-slate-500">Başlık<input id="ed-title" class="yt-input mt-1 font-normal text-slate-700" maxlength="255" required></label>
        <label class="block text-xs font-bold text-slate-500">Alan<select id="ed-cat" class="yt-input mt-1 font-normal text-slate-700"></select></label>
        <label class="block text-xs font-bold text-slate-500">Ders<select id="ed-subj" class="yt-input mt-1 font-normal text-slate-700"></select></label>
        <label class="block text-xs font-bold text-slate-500">Konu<select id="ed-topic" class="yt-input mt-1 font-normal text-slate-700" required></select></label>
        <label class="block text-xs font-bold text-slate-500">Not<input id="ed-note" class="yt-input mt-1 font-normal text-slate-700" maxlength="255" placeholder="İsteğe bağlı"></label>
        <label class="inline-flex items-center gap-2 text-sm font-semibold text-slate-600"><input type="checkbox" id="ed-maarif" class="w-4 h-4 accent-[#223488]"> Maarif modeli</label>
        <p id="ed-err" class="text-sm font-semibold text-red-600" role="alert"></p>
        <div class="flex justify-end gap-2 pt-1">
            <button type="button" id="ed-cancel" class="yt-btn yt-ghost">Vazgeç</button>
            <button type="submit" id="ed-save" class="yt-btn yt-primary">Kaydet</button>
        </div>
    </form>
</dialog>

<script>
(() => {
const BASE = <?= json_encode($B) ?>;
const API = BASE + '/ajax/youtube_api.php';
const $ = id => document.getElementById(id);
const $$ = (sel, root = document) => Array.from(root.querySelectorAll(sel));
const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const vidOk = v => /^[A-Za-z0-9_-]{11}$/.test(v || '');

async function getJSON(url, opts = {}) {
    let j = null;
    try {
        const r = await fetch(url, { credentials: 'same-origin', ...opts });
        j = await r.json();
    } catch (e) { /* ağ ya da bozuk yanıt */ }
    if (!j) throw new Error('Sunucuya ulaşılamadı. Bağlantınızı kontrol edip yeniden deneyin.');
    if (!j.ok) throw new Error(j.error || 'İşlem tamamlanamadı.');
    return j;
}
const apiGet = (action, params = {}) => getJSON(API + '?' + new URLSearchParams({ action, ...params }));
const apiPost = (action, params = {}) => getJSON(API + '?action=' + action, { method: 'POST', body: new URLSearchParams(params) });

let treePromise = null;
const curriculum = () => treePromise ||= getJSON(BASE + '/ajax/education_api.php?action=tree')
    .then(j => j.data).catch(e => { treePromise = null; throw e; });

const errBox = m => `<div class="rounded-xl border border-red-200 bg-red-50 text-red-700 text-sm font-semibold px-4 py-3 mb-3" role="alert">${esc(m)}</div>`;
const infoBox = h => `<div class="rounded-xl border border-indigo-200 bg-white text-slate-700 text-sm px-4 py-3 mb-3">${h}</div>`;
const spinner = t => `<div class="flex items-center justify-center gap-2 py-8 text-sm text-slate-500"><span class="yt-spin"></span>${esc(t)}</div>`;
function busy(btn, on, label) {
    if (on) { btn.dataset.html = btn.innerHTML; btn.disabled = true; btn.innerHTML = `<span class="yt-spin"></span>${esc(label || 'Bekleyin…')}`; }
    else { btn.disabled = false; if (btn.dataset.html) btn.innerHTML = btn.dataset.html; }
}
function dur(sec) {
    if (sec === null || sec === undefined || sec <= 0) return '';
    sec = Math.round(sec);
    const h = Math.floor(sec / 3600), m = Math.floor(sec % 3600 / 60);
    if (h) return `${h} sa ${m} dk`;
    return m ? `${m} dk` : `${sec} sn`;
}
const thumb = (vid, cls) => vidOk(vid)
    ? `<img class="yt-thumb ${cls}" src="https://i.ytimg.com/vi/${vid}/mqdefault.jpg" alt="" loading="lazy" onerror="this.onerror=null;this.src='data:image/gif;base64,R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7'">`
    : `<span class="yt-thumb ${cls}"></span>`;

/* ═══ Sekmeler ═══ */
const TABS = ['kutuphane', 'ekle', 'takip'];
let curTab = null;
function showTab() {
    let t = location.hash.slice(1);
    if (!TABS.includes(t)) t = new URLSearchParams(location.search).has('student_id') ? 'takip' : 'kutuphane';
    if (t === curTab) return;
    curTab = t;
    TABS.forEach(n => {
        $('tab-' + n).hidden = n !== t;
        $('tabbtn-' + n).setAttribute('aria-selected', n === t);
    });
    if (t === 'kutuphane') loadLibrary();
    if (t === 'takip') trInit();
    if (t === 'ekle') curriculum().then(rvFillCats).catch(e => { $('add-msg').innerHTML = errBox(e.message); });
}
$$('[data-tab]').forEach(b => b.addEventListener('click', () => { location.hash = b.dataset.tab; }));
addEventListener('hashchange', showTab);

/* ═══ Kütüphane ═══ */
const lib = { scope: 'system', subject: 0, q: '', maarif: false, tree: [], videos: [], isAdmin: false, seq: 0, open: new Map() };

async function loadLibrary() {
    const seq = ++lib.seq;
    $('lib-msg').innerHTML = '';
    if (!$('lib-list').children.length) $('lib-list').innerHTML = spinner('Kütüphane yükleniyor…');
    $('lib-list').setAttribute('aria-busy', 'true');
    try {
        const base = { scope: lib.scope }; if (lib.maarif) base.maarif = 1;
        const tree = (await apiGet('library_tree', base)).data;
        if (seq !== lib.seq) return;
        lib.tree = tree;
        const subjects = tree.flatMap(c => c.subjects);
        if (!subjects.some(s => s.id === lib.subject)) lib.subject = subjects[0]?.id || 0;
        renderNav();
        let res = { data: [], is_admin: lib.isAdmin };
        if (lib.q) res = await apiGet('library', { ...base, q: lib.q });
        else if (lib.subject) res = await apiGet('library', { ...base, subject_id: lib.subject });
        if (seq !== lib.seq) return;
        lib.videos = res.data; lib.isAdmin = !!res.is_admin;
        renderList();
    } catch (e) {
        if (seq !== lib.seq) return;
        $('lib-msg').innerHTML = errBox(e.message);
        $('lib-list').innerHTML = '';
    }
    $('lib-list').removeAttribute('aria-busy');
}

function renderNav() {
    const off = !!lib.q;
    $('lib-aside').hidden = !lib.tree.length;
    $('lib-aside').classList.toggle('opacity-50', off);
    $('lib-nav').innerHTML = (off ? '<p class="text-[11px] text-slate-400 px-2 py-1">Arama tüm derslerde yapılıyor.</p>' : '') + lib.tree.map(c => `
        <div class="mb-2">
            <p class="flex justify-between px-2 pt-2 pb-1 text-xs font-bold text-[#223488] uppercase tracking-wide"><span>${esc(c.name)}</span><span class="text-slate-400">${c.count}</span></p>
            ${c.subjects.map(s => `<button type="button" data-subject="${s.id}" ${!off && s.id === lib.subject ? 'aria-current="true"' : ''}
                class="w-full flex justify-between gap-2 items-center text-left rounded-lg px-3 py-1.5 text-sm ${!off && s.id === lib.subject ? 'bg-[#223488] text-white font-bold' : 'text-slate-600 hover:bg-indigo-50'}">
                <span class="min-w-0 truncate">${esc(s.name)}</span><span class="text-xs opacity-70">${s.count}</span></button>`).join('')}
        </div>`).join('');
    $('lib-subject-select').innerHTML = lib.tree.map(c => `<optgroup label="${esc(c.name)}">${c.subjects.map(s =>
        `<option value="${s.id}" ${s.id === lib.subject ? 'selected' : ''}>${esc(c.name)} › ${esc(s.name)} (${s.count})</option>`).join('')}</optgroup>`).join('');
    $('lib-subject-select').disabled = off;
}

function videoRow(v) {
    const can = v.mine || lib.isAdmin;
    return `<li class="flex flex-col sm:flex-row gap-3 p-3 border-t border-slate-100" data-id="${v.id}">
        <div class="flex gap-3 min-w-0 flex-1">
            ${thumb(v.video_id, 'w-28 sm:w-36 self-start')}
            <div class="min-w-0 flex-1">
                <p class="text-sm font-semibold text-slate-800 break-words">${esc(v.title)}</p>
                <p class="text-xs text-slate-500 mt-0.5 break-words">${esc(v.channel_title)}${v.duration_sec ? ' · ' + dur(v.duration_sec) : ''}</p>
                ${v.note ? `<p class="text-xs text-slate-600 bg-amber-50 rounded-lg px-2 py-1 mt-1 break-words">📝 ${esc(v.note)}</p>` : ''}
                <div class="flex flex-wrap items-center gap-1.5 mt-1.5">
                    ${v.is_maarif ? '<span class="yt-badge bg-indigo-100 text-indigo-800">Maarif</span>' : ''}
                    ${v.is_playable ? '' : '<span class="yt-badge bg-red-100 text-red-700">⚠ Sitede oynatılamıyor</span>'}
                    <span class="text-[11px] text-slate-400">Ekleyen: ${v.mine ? 'Ben' : esc(v.owner_name || 'Bilinmiyor')}</span>
                </div>
            </div>
        </div>
        <div class="flex sm:flex-col gap-1.5 sm:justify-center sm:items-stretch">
            <a class="yt-btn yt-ghost yt-sm" href="https://www.youtube.com/watch?v=${vidOk(v.video_id) ? v.video_id : ''}" target="_blank" rel="noopener">▶ İzle</a>
            ${can ? `<button type="button" class="yt-btn yt-ghost yt-sm" data-edit="${v.id}">Düzenle</button>
            <button type="button" class="yt-btn yt-danger yt-sm" data-del="${v.id}">Sil</button>` : ''}
        </div>
    </li>`;
}

function renderList() {
    const list = $('lib-list');
    if (!lib.videos.length) {
        const what = lib.q ? 'Aramanızla eşleşen video bulunamadı.' : lib.maarif ? 'Maarif etiketli video yok.'
            : lib.scope === 'mine' ? 'Henüz video eklemediniz.' : 'Kütüphane henüz boş.';
        list.innerHTML = `<div class="yt-card p-8 text-center"><p class="text-4xl mb-2">📭</p><p class="text-sm text-slate-600 mb-4">${what}</p>
            <a href="#ekle" class="yt-btn yt-primary">➕ Video ekle</a></div>`;
        return;
    }
    const groups = new Map();
    lib.videos.forEach(v => { if (!groups.has(v.topic_id)) groups.set(v.topic_id, []); groups.get(v.topic_id).push(v); });
    const openAll = !!lib.q || lib.videos.length <= 15;
    let i = 0;
    list.innerHTML = [...groups].map(([tid, vs]) => {
        const first = vs[0];
        const total = vs.reduce((a, v) => a + (v.duration_sec || 0), 0);
        const channels = new Map();
        vs.forEach(v => { const k = v.channel_title || 'Kanal bilinmiyor'; if (!channels.has(k)) channels.set(k, []); channels.get(k).push(v); });
        const body = channels.size > 1
            ? [...channels].map(([name, cv]) => `<p class="px-3 py-1.5 bg-slate-50 border-t border-slate-100 text-xs font-bold text-slate-500"><img src="${BASE}/assets/images/youtube.svg" alt="" class="inline w-4 h-4 align-[-3px]"> ${esc(name)} (${cv.length})</p><ul>${cv.map(videoRow).join('')}</ul>`).join('')
            : `<ul>${vs.map(videoRow).join('')}</ul>`;
        const open = lib.open.has(tid) ? lib.open.get(tid) : (openAll || i === 0);
        i++;
        return `<details class="yt-card overflow-hidden" data-topic="${tid}" ${open ? 'open' : ''}>
            <summary class="yt-sum flex items-center gap-3 px-4 py-3">
                <span class="yt-chev" aria-hidden="true">▶</span>
                <span class="min-w-0 flex-1">
                    ${lib.q ? `<span class="block text-[11px] font-bold text-[#ec9731]">${esc(first.category_name)} › ${esc(first.lesson_name)}</span>` : ''}
                    <span class="block text-sm font-bold text-slate-800 break-words">${esc(first.topic_name)}</span>
                </span>
                <span class="text-xs text-slate-500 text-right">${vs.length} video${total ? '<br class="sm:hidden"><span class="hidden sm:inline"> · </span>' + dur(total) : ''}</span>
            </summary>${body}</details>`;
    }).join('');
}

$('lib-list').addEventListener('toggle', e => { if (e.target.dataset?.topic) lib.open.set(+e.target.dataset.topic, e.target.open); }, true);
$('lib-nav').addEventListener('click', e => {
    const b = e.target.closest('[data-subject]'); if (!b) return;
    if (lib.q) { lib.q = ''; $('lib-q').value = ''; }
    lib.subject = +b.dataset.subject; lib.open.clear(); $('lib-list').innerHTML = ''; loadLibrary();
});
$('lib-subject-select').addEventListener('change', e => { lib.subject = +e.target.value; lib.open.clear(); $('lib-list').innerHTML = ''; loadLibrary(); });
$$('[data-scope]').forEach(b => b.addEventListener('click', () => {
    lib.scope = b.dataset.scope;
    $$('[data-scope]').forEach(x => x.setAttribute('aria-pressed', x === b));
    $('lib-list').innerHTML = ''; loadLibrary();
}));
let qTimer;
$('lib-q').addEventListener('input', e => {
    clearTimeout(qTimer);
    qTimer = setTimeout(() => { const q = e.target.value.trim(); if (q !== lib.q) { lib.q = q; lib.open.clear(); loadLibrary(); } }, 350);
});
$('lib-maarif').addEventListener('change', e => { lib.maarif = e.target.checked; $('lib-list').innerHTML = ''; loadLibrary(); });

$('lib-list').addEventListener('click', async e => {
    const ed = e.target.closest('[data-edit]'), del = e.target.closest('[data-del]');
    if (ed) {
        const v = lib.videos.find(x => x.id === +ed.dataset.edit);
        busy(ed, true, 'Açılıyor');
        try { openEdit(v, await curriculum()); } catch (err) { $('lib-msg').innerHTML = errBox(err.message); }
        busy(ed, false);
    }
    if (del) {
        const v = lib.videos.find(x => x.id === +del.dataset.del);
        if (!confirm(`"${v.title}" kütüphaneden silinsin mi?\n\nDaha önce öğrencilere verilmiş görevler çalışmaya devam eder.`)) return;
        busy(del, true, 'Siliniyor');
        try { await apiPost('delete', { id: v.id }); await loadLibrary(); }
        catch (err) { busy(del, false); $('lib-msg').innerHTML = errBox(err.message); $('lib-msg').scrollIntoView({ block: 'center' }); }
    }
});

/* ── Düzenleme penceresi ── */
let edit = null;
const opt = (v, label, sel) => `<option value="${v}" ${sel ? 'selected' : ''}>${esc(label)}</option>`;
function openEdit(v, tree) {
    // Konu kendi müfredat ağacında yoksa (ör. admin başkasının videosunu düzenliyor) mevcut seçim korunur
    tree = structuredClone(tree);
    let c = tree.find(x => +x.id === v.category_id);
    if (!c) tree.push(c = { id: v.category_id, name: v.category_name, subjects: [] });
    let s = c.subjects.find(x => +x.id === v.subject_id);
    if (!s) c.subjects.push(s = { id: v.subject_id, lesson_name: v.lesson_name, topics: [] });
    if (!s.topics.some(x => +x.id === v.topic_id)) s.topics.push({ id: v.topic_id, topic_name: v.topic_name });
    edit = { v, tree };
    $('ed-title').value = v.title; $('ed-note').value = v.note || ''; $('ed-maarif').checked = !!v.is_maarif; $('ed-err').textContent = '';
    $('ed-cat').innerHTML = tree.map(x => opt(+x.id, x.name, +x.id === v.category_id)).join('');
    edSubjects(v.subject_id, v.topic_id);
    $('yt-edit').showModal();
}
function edSubjects(sid, tid) {
    const c = edit.tree.find(x => +x.id === +$('ed-cat').value);
    $('ed-subj').innerHTML = (c?.subjects || []).map(x => opt(+x.id, x.lesson_name, +x.id === sid)).join('');
    edTopics(tid);
}
function edTopics(tid) {
    const s = edit.tree.find(x => +x.id === +$('ed-cat').value)?.subjects.find(x => +x.id === +$('ed-subj').value);
    $('ed-topic').innerHTML = opt('', '— Konu seç —') + (s?.topics || []).map(x => opt(+x.id, x.topic_name, +x.id === tid)).join('');
}
$('ed-cat').addEventListener('change', () => edSubjects());
$('ed-subj').addEventListener('change', () => edTopics());
$('ed-cancel').addEventListener('click', () => $('yt-edit').close());
$('ed-form').addEventListener('submit', async e => {
    e.preventDefault();
    $('ed-err').textContent = '';
    busy($('ed-save'), true, 'Kaydediliyor');
    try {
        await apiPost('update', { id: edit.v.id, title: $('ed-title').value.trim(), topic_id: $('ed-topic').value, note: $('ed-note').value.trim(), maarif: $('ed-maarif').checked ? 1 : 0 });
        $('yt-edit').close();
        loadLibrary();
    } catch (err) { $('ed-err').textContent = err.message; }
    busy($('ed-save'), false);
});

/* ═══ Video Ekle ═══ */
const add = { gen: 0, tree: null, subjects: new Map(), rows: [], chosen: [], context: '', classifiedFor: null, matching: false, onlyUnmatched: false, playlists: [], channels: [] };

function resetAdd() {
    add.gen++;
    add.rows = []; add.chosen = []; add.classifiedFor = null; add.matching = false; add.onlyUnmatched = false;
    $('add-review').hidden = true; $('rv-rows').innerHTML = ''; $('rv-status').innerHTML = ''; $('rv-maarif-all').checked = false; $('rv-save-err').textContent = '';
    $('add-msg').innerHTML = '';
}
function rvFillCats(tree) {
    if (add.tree) return;
    add.tree = tree;
    tree.forEach(c => c.subjects.forEach(s => {
        if (s.topics.length) add.subjects.set(+s.id, { id: +s.id, name: s.lesson_name, category: c.name, catId: +c.id, topics: new Map(s.topics.map(t => [+t.id, t.topic_name])) });
    }));
    const cats = tree.filter(c => c.subjects.some(s => s.topics.length));
    $('rv-cat').innerHTML = opt('', 'Alan seç…') + cats.map(c => opt(+c.id, c.name)).join('');
    rvFillSubj();
}
function rvFillSubj() {
    const cat = +$('rv-cat').value;
    $('rv-subj').innerHTML = opt('', cat ? 'Ders ekle…' : 'Önce alan seç')
        + [...add.subjects.values()].filter(s => s.catId === cat && !add.chosen.includes(s.id)).map(s => opt(s.id, s.name)).join('');
    $('rv-subj').disabled = !cat || add.chosen.length >= 6;
}
$('rv-cat').addEventListener('change', rvFillSubj);
$('rv-subj').addEventListener('change', e => {
    const id = +e.target.value;
    if (!id || add.chosen.length >= 6) return;
    add.chosen.push(id);
    chosenChanged();
});
$('rv-chips').addEventListener('click', e => {
    const b = e.target.closest('[data-rm]'); if (!b) return;
    add.chosen = add.chosen.filter(id => id !== +b.dataset.rm);
    const allowed = topicSet();
    add.rows.forEach(r => { if (r.topic && !allowed.has(r.topic)) { r.topic = 0; r.checked = false; add.classifiedFor &&= 'eski'; } });
    chosenChanged();
});
const topicSet = () => new Set(add.chosen.flatMap(id => [...add.subjects.get(id).topics.keys()]));
const autoCheck = r => !!r.topic && !r.existing.includes(r.topic) && r.playable;

function renderChips() {
    $('rv-chips').innerHTML = add.chosen.map(id => {
        const s = add.subjects.get(id);
        return `<span class="yt-badge bg-[#223488] text-white !text-xs !py-1 !pl-3">${esc(s.category)} › ${esc(s.name)}
            <button type="button" data-rm="${id}" class="ml-1 rounded-full w-5 h-5 hover:bg-white/20" aria-label="${esc(s.category + ' ' + s.name)} dersini kaldır">✕</button></span>`;
    }).join('') || '<span class="text-sm text-amber-700 font-semibold">Konuları ayırabilmek için önce alan ve ders seçin.</span>';
}
function renderMatchButton() {
    const b = $('rv-match');
    const changed = add.classifiedFor !== add.chosen.join(',');
    b.hidden = add.matching || !add.chosen.length || !changed;
    b.textContent = add.classifiedFor === null ? '🤖 Konuları eşleştir' : '🤖 Yeniden eşleştir';
}
function chosenChanged() {
    renderChips(); rvFillSubj(); renderBulkTopics(); renderRows(); renderMatchButton();
}
const topicGroups = sel => add.chosen.map(id => {
    const s = add.subjects.get(id);
    return `<optgroup label="${esc(s.category + ' ' + s.name)}">${[...s.topics].map(([tid, n]) => opt(tid, n, tid === sel)).join('')}</optgroup>`;
}).join('');
function renderBulkTopics() {
    $('rv-bulk-topic').innerHTML = opt('', 'Seçililere konu ata…') + topicGroups(0);
}
function topicName(tid) {
    for (const id of add.chosen) { const n = add.subjects.get(id).topics.get(tid); if (n) return n; }
    return '';
}

/* Satırdaki konu listesi yalnız açılırken doldurulur (500 satır × yüzlerce konu yavaş olurdu) */
function rowHtml(r, i) {
    return `<li class="yt-card yt-rrow p-3" data-i="${i}">
        <div class="grid grid-cols-[auto_6rem_minmax(0,1fr)] md:grid-cols-[auto_7rem_minmax(0,1fr)_17rem_auto] gap-x-3 gap-y-2 items-center">
            <input type="checkbox" class="rv-check w-5 h-5 accent-[#223488]" ${r.checked ? 'checked' : ''} aria-label="Videoyu seç">
            ${thumb(r.video_id, 'w-full')}
            <div class="min-w-0">
                <textarea class="rv-title yt-input !py-1.5 !text-[13px] leading-5 block resize-none h-[3.4rem] xl:h-[2.1rem]" rows="1" maxlength="255" aria-label="Video başlığı">${esc(r.title)}</textarea>
                <div class="flex flex-wrap gap-1.5 mt-1 items-center">
                    <span class="text-[11px] text-slate-500">${dur(r.duration) || 'süre bilinmiyor'}</span>
                    <span class="rv-exists yt-badge bg-slate-200 text-slate-600" ${r.topic && r.existing.includes(r.topic) ? '' : 'hidden'}>Kütüphanede var</span>
                    ${r.playable ? '' : '<span class="yt-badge bg-red-100 text-red-700">⚠ Sitede oynatılamıyor</span>'}
                </div>
            </div>
            <select class="rv-topic yt-input col-span-3 md:col-span-1 !py-1.5 !text-[13px]" aria-label="Konu">${opt('', '— Konu seçilmedi —', !r.topic)}${r.topic ? opt(r.topic, topicName(r.topic), true) : ''}</select>
            <label class="col-span-3 md:col-span-1 inline-flex items-center gap-1.5 text-xs font-semibold text-slate-600 cursor-pointer">
                <input type="checkbox" class="rv-maarif w-4 h-4 accent-[#223488]" ${r.maarif ? 'checked' : ''}> Maarif</label>
        </div></li>`;
}
function paintRow(li, r) {
    li.classList.toggle('!border-amber-400', !r.topic);
    li.classList.toggle('!bg-amber-50', !r.topic);
    li.classList.toggle('!border-red-300', !r.playable);
}
function renderRows() {
    const ul = $('rv-rows');
    ul.innerHTML = add.rows.map(rowHtml).join('');
    $$('li', ul).forEach((li, i) => paintRow(li, add.rows[i]));
    applyFilter(); updateCount();
}
function updateRow(i) {
    const li = $('rv-rows').children[i], r = add.rows[i];
    li.querySelector('.rv-check').checked = r.checked;
    li.querySelector('.rv-exists').hidden = !(r.topic && r.existing.includes(r.topic));
    li.querySelector('.rv-topic').innerHTML = opt('', '— Konu seçilmedi —', !r.topic) + (r.topic ? opt(r.topic, topicName(r.topic), true) : '');
    paintRow(li, r);
}
function applyFilter() {
    $$('#rv-rows > li').forEach((li, i) => { li.hidden = add.onlyUnmatched && !!add.rows[i].topic; });
    $('rv-unmatched').setAttribute('aria-pressed', add.onlyUnmatched);
    $('rv-unmatched').classList.toggle('!bg-amber-100', add.onlyUnmatched);
}
function updateCount() {
    const n = add.rows.filter(r => r.checked).length;
    const miss = add.rows.filter(r => r.checked && !r.topic).length;
    $('rv-count').textContent = `${n} video kütüphaneye eklenecek`;
    $('rv-save').disabled = !n || add.matching;
    $('rv-unmatched').textContent = `Sadece eşleşmeyenler (${add.rows.filter(r => !r.topic).length})`;
    if (!miss) $('rv-save-err').textContent = '';
}
const fillTopicSelect = e => {
    const sel = e.target;
    if (!sel.classList?.contains('rv-topic') || sel.dataset.full === add.chosen.join(',') && sel.querySelector('optgroup')) return;
    const r = add.rows[+sel.closest('li').dataset.i];
    sel.innerHTML = opt('', '— Konu seçilmedi —', !r.topic) + topicGroups(r.topic);
    sel.dataset.full = add.chosen.join(',');
};
['pointerdown', 'focusin', 'touchstart'].forEach(ev => $('rv-rows').addEventListener(ev, fillTopicSelect, { passive: true }));
$('rv-rows').addEventListener('change', e => {
    const li = e.target.closest('li'); if (!li) return;
    const r = add.rows[+li.dataset.i];
    if (e.target.classList.contains('rv-check')) r.checked = e.target.checked;
    if (e.target.classList.contains('rv-maarif')) r.maarif = e.target.checked;
    if (e.target.classList.contains('rv-topic')) {
        r.topic = +e.target.value || 0; r.checked = autoCheck(r); r.touched = true;
        li.querySelector('.rv-check').checked = r.checked;
        li.querySelector('.rv-exists').hidden = !(r.topic && r.existing.includes(r.topic));
        li.classList.remove('!border-red-500');
        paintRow(li, r);
    }
    updateCount();
});
$('rv-rows').addEventListener('keydown', e => { if (e.key === 'Enter' && e.target.classList.contains('rv-title')) e.preventDefault(); });
$('rv-rows').addEventListener('input', e => {
    if (e.target.classList.contains('rv-title')) add.rows[+e.target.closest('li').dataset.i].title = e.target.value.replace(/\s+/g, ' ');
});
const visibleIdx = () => $$('#rv-rows > li').map((li, i) => li.hidden ? -1 : i).filter(i => i >= 0);
function setChecked(v) { visibleIdx().forEach(i => { add.rows[i].checked = v; $('rv-rows').children[i].querySelector('.rv-check').checked = v; }); updateCount(); }
$('rv-all').addEventListener('click', () => setChecked(true));
$('rv-none').addEventListener('click', () => setChecked(false));
$('rv-unmatched').addEventListener('click', () => { add.onlyUnmatched = !add.onlyUnmatched; applyFilter(); });
$('rv-bulk-apply').addEventListener('click', () => {
    const tid = +$('rv-bulk-topic').value;
    const idx = visibleIdx().filter(i => add.rows[i].checked);
    if (!tid || !idx.length) { $('rv-save-err').textContent = !tid ? 'Önce atanacak konuyu seçin.' : 'Önce satır seçin.'; return; }
    $('rv-save-err').textContent = '';
    idx.forEach(i => { add.rows[i].topic = tid; add.rows[i].touched = true; updateRow(i); });
    updateCount();
});
$('rv-maarif-all').addEventListener('change', e => {
    add.rows.forEach(r => { r.maarif = e.target.checked; });
    $$('#rv-rows .rv-maarif').forEach(c => { c.checked = e.target.checked; });
});

async function classify() {
    const gen = add.gen, ids = add.chosen.slice(), total = add.rows.length;
    if (!ids.length || add.matching) return;
    add.matching = true; renderMatchButton(); updateCount();
    const lock = on => { $('rv-subj').disabled = on; $('rv-cat').disabled = on; $$('#rv-chips [data-rm]').forEach(b => { b.disabled = on; }); };
    lock(true);
    const providers = new Set(); let text = 0, aiErr = null, done = 0, failed = null;
    try {
        for (let from = 0; from < total; from += 25) {
            const part = add.rows.slice(from, from + 25);
            $('rv-status').innerHTML = `<span class="inline-flex items-center gap-2 text-[#223488] font-semibold"><span class="yt-spin"></span>🤖 Konular ayrılıyor ${done}/${total}</span>`;
            const res = await apiPost('classify', { videos: JSON.stringify(part.map(r => ({ video_id: r.video_id, title: r.title }))), subject_ids: JSON.stringify(ids), context: add.context });
            if (gen !== add.gen) return;
            if (res.source === 'ai') providers.add(res.provider); else text++;
            aiErr = res.ai_error || aiErr;
            part.forEach((r, k) => { r.topic = +res.map[r.video_id] || 0; r.checked = autoCheck(r); r.touched = false; updateRow(from + k); });
            done += part.length;
            updateCount();
        }
        add.classifiedFor = ids.join(',');
    } catch (e) {
        if (gen !== add.gen) return;
        failed = e.message;
    }
    add.matching = false;
    lock(false); rvFillSubj(); renderMatchButton(); applyFilter(); updateCount();
    if (failed) { $('rv-status').innerHTML = errBox(failed + ' Yeniden denemek için eşleştir düğmesine basın.'); return; }
    let note;
    if (providers.size && !text) note = `✅ Konular yapay zeka ile ayrıldı (${[...providers].join(', ')}).`;
    else if (providers.size) note = `✅ Bir bölümü yapay zeka (${[...providers].join(', ')}), bir bölümü sözcük eşleşmesiyle ayrıldı.`;
    else note = 'ℹ️ Konular başlıklardaki sözcüklere bakılarak ayrıldı (yapay zeka kullanılmadı).';
    $('rv-status').innerHTML = `<p class="text-slate-600">${esc(note)} Eklemeden önce bir göz atın.</p>`
        + (aiErr ? `<p class="text-xs text-slate-500 mt-1">Yapay zeka bilgisi: ${esc(aiErr)}</p>` : '');
}
$('rv-match').addEventListener('click', classify);

async function startReview(res) {
    const gen = add.gen;
    rvFillCats(await curriculum());
    if (gen !== add.gen) return;
    $('add-channels').innerHTML = ''; $('add-playlists').innerHTML = '';
    add.context = res.title || '';
    add.rows = res.videos.map(v => ({ video_id: v.video_id, title: v.title, duration: v.duration, playable: v.playable !== false,
        maarif: !!v.maarif, existing: (v.existing || []).map(Number), topic: 0, checked: false, note: '' }));
    add.chosen = (res.subject_ids || []).map(Number).filter(id => add.subjects.has(id)).slice(0, 6);
    const notices = [];
    if (res.truncated) notices.push(`Liste çok uzun; ilk ${add.rows.length} video alındı.`);
    if (res.hidden > 0) notices.push(`${res.hidden} video gizli ya da silinmiş olduğu için listede yok.`);
    $('rv-head').innerHTML = `<h2 class="text-base font-bold text-slate-800 break-words">${esc(res.title || 'Videolar')}</h2>
        <p class="text-xs text-slate-500">${res.channel ? `<img src="${BASE}/assets/images/youtube.svg" alt="" class="inline w-4 h-4 align-[-3px]"> ` + esc(res.channel) + ' · ' : ''}${add.rows.length} video</p>
        ${notices.map(n => `<p class="text-xs font-semibold text-amber-700 bg-amber-50 rounded-lg px-2 py-1 mt-2">ℹ️ ${esc(n)}</p>`).join('')}`;
    $('rv-cat').value = ''; $('add-review').hidden = false;
    chosenChanged();
    if (add.chosen.length) await classify();
}

$('add-form').addEventListener('submit', async e => {
    e.preventDefault();
    const input = $('add-input').value.trim();
    if (!input) { $('add-msg').innerHTML = errBox('Bir YouTube linki ya da kanal adı yazın.'); return; }
    resetAdd(); $('add-channels').innerHTML = ''; $('add-playlists').innerHTML = '';
    const gen = add.gen;
    busy($('add-go'), true, 'Getiriliyor');
    $('add-msg').innerHTML = spinner('YouTube\'dan bilgiler alınıyor…');
    try {
        const res = await apiPost('resolve', { input });
        if (gen === add.gen) {
            $('add-msg').innerHTML = '';
            if (res.kind === 'videos') await startReview(res);
            else showChannels(res.channels);
        }
    } catch (err) { if (gen === add.gen) $('add-msg').innerHTML = errBox(err.message); }
    busy($('add-go'), false);
});

function showChannels(channels) {
    add.channels = channels;
    if (channels.length === 1) return openChannel(channels[0]);
    $('add-channels').innerHTML = `<p class="text-sm font-bold text-slate-600 mb-2">Hangi kanal?</p>
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3 mb-4">${channels.map((c, i) => `
        <button type="button" data-channel="${i}" class="yt-card p-3 flex items-center gap-3 text-left hover:border-[#ec9731]">
            ${/^https:\/\//.test(c.thumb) ? `<img src="${esc(c.thumb)}" alt="" loading="lazy" class="w-12 h-12 rounded-full bg-slate-200" onerror="this.style.visibility='hidden'">` : '<span class="w-12 h-12 rounded-full bg-slate-200 flex-none"></span>'}
            <span class="min-w-0"><span class="block text-sm font-bold text-slate-800 truncate">${esc(c.title)}</span><span class="block text-xs text-slate-500 truncate">${esc(c.handle)}</span></span>
        </button>`).join('')}</div>`;
}
$('add-channels').addEventListener('click', e => {
    const b = e.target.closest('[data-channel]'); if (!b) return;
    $$('[data-channel]').forEach(x => x.classList.toggle('!border-[#ec9731]', x === b));
    openChannel(add.channels[+b.dataset.channel]);
});
async function openChannel(channel) {
    resetAdd();
    const gen = add.gen;
    $('add-playlists').innerHTML = spinner('Oynatma listeleri alınıyor…');
    try {
        const res = await apiPost('channel', { channel_id: channel.id });
        if (gen !== add.gen) return;
        add.playlists = res.playlists;
        $('add-playlists').innerHTML = `<div class="yt-card p-4">
            <p class="text-sm font-bold text-slate-800 mb-2 break-words"><img src="${BASE}/assets/images/youtube.svg" alt="" class="inline w-4 h-4 align-[-3px]"> ${esc(channel.title)} · oynatma listeleri (${res.playlists.length})</p>
            <input id="pl-filter" type="search" class="yt-input mb-2" placeholder="Listelerde ara (ör. TYT Fizik)" aria-label="Listelerde ara">
            <ul id="pl-list" class="max-h-[26rem] overflow-y-auto divide-y divide-slate-100"></ul></div>`;
        renderPlaylists('');
        $('pl-filter').addEventListener('input', e => renderPlaylists(e.target.value));
    } catch (err) { if (gen === add.gen) $('add-playlists').innerHTML = errBox(err.message); }
}
function renderPlaylists(filter) {
    const q = filter.trim().toLocaleLowerCase('tr');
    $('pl-list').innerHTML = add.playlists.map((p, i) => ({ p, i })).filter(x => x.p.title.toLocaleLowerCase('tr').includes(q)).map(({ p, i }) => `
        <li><button type="button" data-pl="${i}" class="w-full flex justify-between items-center gap-3 text-left px-2 py-2.5 rounded-lg hover:bg-indigo-50">
            <span class="text-sm text-slate-700 break-words min-w-0">${esc(p.title)}</span>
            <span class="text-xs text-slate-400 whitespace-nowrap">${p.count ? p.count + ' video' : ''} ›</span></button></li>`).join('')
        || '<li class="text-sm text-slate-400 px-2 py-3">Eşleşen liste yok.</li>';
}
$('add-playlists').addEventListener('click', async e => {
    const b = e.target.closest('[data-pl]'); if (!b || b.disabled) return;
    const p = add.playlists[+b.dataset.pl];
    resetAdd();
    const gen = add.gen;
    $$('#pl-list button').forEach(x => { x.disabled = true; });
    $('add-msg').innerHTML = spinner(`"${p.title}" videoları alınıyor…`);
    $('add-msg').scrollIntoView({ block: 'center' });
    try {
        const res = await apiPost('playlist', { playlist_id: p.id });
        if (gen !== add.gen) return;
        $('add-msg').innerHTML = '';
        await startReview(res);
    } catch (err) { if (gen === add.gen) $('add-msg').innerHTML = errBox(err.message); }
    $$('#pl-list button').forEach(x => { x.disabled = false; });
});

$('rv-save').addEventListener('click', async () => {
    const chosen = add.rows.map((r, i) => ({ r, i })).filter(x => x.r.checked);
    const bad = chosen.filter(x => !x.r.topic);
    $$('#rv-rows > li').forEach(li => li.classList.remove('!border-red-500'));
    if (bad.length) {
        $('rv-save-err').textContent = `${bad.length} seçili videonun konusu yok. Konu seçin ya da işaretini kaldırın.`;
        if (add.onlyUnmatched === false) applyFilter();
        bad.forEach(x => $('rv-rows').children[x.i].classList.add('!border-red-500'));
        const li = $('rv-rows').children[bad[0].i];
        li.hidden = false; li.scrollIntoView({ block: 'center', behavior: 'smooth' });
        li.querySelector('.rv-topic').focus({ preventScroll: true });
        return;
    }
    $('rv-save-err').textContent = '';
    busy($('rv-save'), true, 'Ekleniyor');
    try {
        const res = await apiPost('save', { items: JSON.stringify(chosen.map(x => ({ video_id: x.r.video_id, title: x.r.title.trim(), topic_id: x.r.topic, maarif: x.r.maarif ? 1 : 0 }))) });
        // En çok video giden ders, "Kütüphanede gör" hedefi olur
        const count = new Map();
        chosen.forEach(x => add.chosen.forEach(id => { if (add.subjects.get(id).topics.has(x.r.topic)) count.set(id, (count.get(id) || 0) + 1); }));
        const target = [...count].sort((a, b) => b[1] - a[1])[0]?.[0] || 0;
        const s = add.subjects.get(target);
        busy($('rv-save'), false);
        resetAdd(); $('add-input').value = '';
        $('add-msg').innerHTML = infoBox(`<p class="font-bold text-emerald-700">✅ ${res.added} video kütüphaneye eklendi.</p>
            ${res.duplicate ? `<p class="text-xs text-slate-500">${res.duplicate} video zaten kütüphanedeydi.</p>` : ''}
            ${res.missing ? `<p class="text-xs text-amber-700">${res.missing} video YouTube'dan doğrulanamadığı için eklenmedi.</p>` : ''}
            <button type="button" id="add-goto" class="yt-btn yt-primary yt-sm mt-2">📚 Kütüphanede gör${s ? ': ' + esc(s.category + ' › ' + s.name) : ''}</button>`);
        $('add-goto').addEventListener('click', () => {
            lib.scope = 'mine'; lib.subject = target; lib.q = ''; lib.maarif = false; lib.open.clear();
            $('lib-q').value = ''; $('lib-maarif').checked = false; $('lib-list').innerHTML = '';
            $$('[data-scope]').forEach(x => x.setAttribute('aria-pressed', x.dataset.scope === 'mine'));
            location.hash = 'kutuphane';
        });
        scrollTo({ top: 0, behavior: 'smooth' });
    } catch (err) { busy($('rv-save'), false); $('rv-save-err').textContent = err.message; }
});

/* ═══ Öğrenci Takibi ═══ */
const tr = { started: false, range: '30', data: null, seq: 0, sessions: new Map() };
const STATE = { tam: ['Tam izledi', 'bg-emerald-100 text-emerald-800'], kismi: ['Kısmen izledi', 'bg-amber-100 text-amber-800'],
    beyan: ['Beyan (izleme verisi yok)', 'bg-purple-100 text-purple-800'], izlenmedi: ['İzlenmedi', 'bg-slate-200 text-slate-600'] };
const MARK = { bekliyor: 'Bekliyor', yapildi: 'Yapıldı', yarim: 'Yarım', yapilmadi: 'Yapılmadı' };
const isConflict = r => r.trackable && r.state !== 'beyan' && r.status === 'yapildi' && r.pct < 50;
const ymd = d => `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
const trDate = s => { const m = /^(\d{4})-(\d{2})-(\d{2})(?:[ T](\d{2}:\d{2}))?/.exec(s || ''); return m ? `${m[3]}.${m[2]}.${m[1]}${m[4] ? ' ' + m[4] : ''}` : ''; };
function rangeDates() {
    const now = new Date(), a = new Date(now), b = new Date(now);
    if (tr.range === 'week') { a.setDate(now.getDate() - (now.getDay() + 6) % 7); b.setTime(a.getTime()); b.setDate(a.getDate() + 6); }
    else if (tr.range === 'all') { b.setFullYear(now.getFullYear() + 1); return { from: '2020-01-01', to: ymd(b) }; }
    else a.setDate(now.getDate() - 30);
    return { from: ymd(a), to: ymd(b) };
}
function trInit() {
    const sel = $('tr-student');
    if (!sel || tr.started) return;
    tr.started = true;
    const has = v => v && [...sel.options].some(o => o.value === v);
    let want = new URLSearchParams(location.search).get('student_id');
    if (!has(want)) { try { want = localStorage.getItem('yt_last_student'); } catch (e) { want = null; } }
    if (!has(want) && sel.options.length === 2) want = sel.options[1].value;
    if (has(want)) sel.value = want;
    loadReport();
}
async function loadReport() {
    const sid = $('tr-student').value, seq = ++tr.seq;
    $('tr-msg').innerHTML = '';
    tr.data = null; tr.sessions.clear();
    if (!sid) { $('tr-body').innerHTML = '<div class="yt-card p-8 text-center text-sm text-slate-500">İzleme raporu için bir öğrenci seçin.</div>'; return; }
    try { localStorage.setItem('yt_last_student', sid); } catch (e) {}
    $('tr-body').innerHTML = spinner('Rapor hazırlanıyor…');
    try {
        const res = await apiGet('report', { student_id: sid, ...rangeDates() });
        if (seq !== tr.seq) return;
        tr.data = res;
        const prev = $('tr-subject').value;
        $('tr-subject').innerHTML = opt('', 'Tüm dersler') + res.subjects.map(s => opt(esc(s.subject), s.subject, s.subject === prev)).join('');
        renderReport();
    } catch (e) {
        if (seq !== tr.seq) return;
        $('tr-body').innerHTML = '';
        $('tr-msg').innerHTML = errBox(e.message);
    }
}
function strip(bar) {
    // Aynı değerli ardışık dilimler tek parça olur
    const parts = String(bar).match(/0+|1+|2+|3+/g) || [];
    return `<div class="yt-strip" role="img" aria-label="Videonun izlenen bölümleri">${parts.map(p => `<i class="c${p[0]}" style="width:${p.length / bar.length * 100}%"></i>`).join('')}</div>`;
}
function reportRow(r) {
    let [label, cls] = STATE[r.state] || STATE.izlenmedi;
    if (r.state === 'beyan' && r.yt_opened_at) label = 'Beyan (YouTube\'da açtı)';
    const facts = [];
    if (r.sessions) facts.push(`${r.sessions} oturum`);
    if (r.rewatched_sec > 0) facts.push(`Tekrar: ${dur(r.rewatched_sec)}`);
    if (r.skips > 0) facts.push(`${r.skips} kez atladı${r.skipped_sec > 0 ? ', ' + dur(r.skipped_sec) : ''}`);
    if (r.avg_speed !== null && Math.abs(r.avg_speed - 1) >= 0.05) facts.push(`Ort. hız ${String(r.avg_speed).replace('.', ',')}x`);
    if (r.hidden_sec > 60) facts.push(`Sekme arkadayken ${dur(r.hidden_sec)}`);
    if (r.last_at) facts.push(`Son izleme ${trDate(r.last_at)}`);
    if (r.yt_opened_at) facts.push('YouTube\'da açtı');
    const conflict = isConflict(r);
    return `<li class="yt-card ${conflict ? '!border-red-400 !bg-red-50/40' : ''}">
        <button type="button" class="w-full text-left p-3 sm:p-4" data-item="${r.item_id}" aria-expanded="false">
            <span class="flex flex-wrap items-center gap-1.5 mb-1">
                <span class="text-xs font-bold text-slate-500">${trDate(r.date)}</span>
                <span class="text-xs text-[#223488] font-semibold break-words">${esc(r.subject)}${r.topic ? ' › ' + esc(r.topic) : ''}</span>
            </span>
            <span class="flex gap-3 items-start">
                ${thumb(r.video_id, 'w-24 hidden sm:block')}
                <span class="min-w-0 flex-1 block">
                    <span class="block text-sm font-semibold text-slate-800 break-words">${esc(r.title || 'Video görevi')}</span>
                    <span class="flex flex-wrap gap-1.5 mt-1">
                        ${r.trackable ? `<span class="yt-badge ${cls}">${label}</span>` : '<span class="yt-badge bg-slate-200 text-slate-600">Takip edilemiyor</span>'}
                        <span class="yt-badge bg-white border border-slate-200 text-slate-500">Öğrenci: ${esc(MARK[r.status] || r.status || 'Bekliyor')}</span>
                        ${conflict ? `<span class="yt-badge bg-red-600 text-white">⚠ Yapıldı dedi, %${r.pct} izledi</span>` : ''}
                    </span>
                    ${r.trackable ? `<span class="block text-xs font-bold text-slate-700 mt-2 mb-1">%${r.pct} izlendi${r.duration ? ` · ${dur(r.unique_sec) || '0 dk'} / ${dur(r.duration)}` : ''}</span>${strip(r.bar)}` : ''}
                    ${facts.length ? `<span class="flex flex-wrap gap-x-3 gap-y-0.5 text-[11px] text-slate-500 mt-1.5">${facts.map(f => `<span>${esc(f)}</span>`).join('')}</span>` : ''}
                </span>
                <span class="yt-chev" aria-hidden="true">▾</span>
            </span>
        </button>
        <div class="hidden border-t border-slate-100 px-4 py-3 text-xs" data-detail="${r.item_id}"></div></li>`;
}
function renderReport() {
    const d = tr.data; if (!d) return;
    const s = d.summary;
    if (!s.total) {
        $('tr-body').innerHTML = `<div class="yt-card p-8 text-center"><p class="text-4xl mb-2">🎬</p><p class="text-sm text-slate-600">Bu tarih aralığında video görevi yok.</p>
            <p class="text-xs text-slate-400 mt-1">Programdan YouTube görevi verdiğinizde izleme durumu burada görünür.</p></div>`;
        return;
    }
    const cards = [['Verilen video', s.total, 'text-[#223488]'], ['Tam izlenen', s.tam, 'text-emerald-600'], ['Kısmen', s.kismi, 'text-amber-600'],
        ['Beyan (izleme verisi yok)', s.beyan, 'text-purple-600'], ['İzlenmeyen', s.izlenmedi, 'text-slate-500'],
        ['Toplam izleme süresi', dur(s.watched_sec) || '0 dk', 'text-slate-800'], ['Tekrar izlenen', s.rewatched + ' video', 'text-[#223488]']];
    const fs = $('tr-subject').value, ft = $('tr-state').value;
    const rows = d.rows.filter(r => (!fs || r.subject === fs) && (!ft || (ft === 'celiski' ? isConflict(r) : r.trackable && r.state === ft)));
    $('tr-body').innerHTML = `
        <div class="grid grid-cols-2 sm:grid-cols-4 xl:grid-cols-7 gap-2 mb-4">${cards.map(([l, v, c], i) => `
            <div class="yt-card p-3 ${i === 0 ? 'col-span-2 sm:col-span-1' : ''}"><p class="text-[11px] font-semibold text-slate-500 leading-tight">${l}</p><p class="text-xl font-bold mt-1 ${c}">${esc(v)}</p></div>`).join('')}</div>
        <div class="yt-card p-4 mb-4">
            <p class="text-sm font-bold text-slate-700 mb-3">Derslere göre izlenme</p>
            <div class="grid md:grid-cols-2 gap-x-8 gap-y-3">${d.subjects.map(x => {
                const p = x.duration_sec ? Math.min(100, Math.floor(100 * x.unique_sec / x.duration_sec)) : 0;
                return `<div class="min-w-0"><p class="flex justify-between gap-2 text-xs mb-1"><span class="font-semibold text-slate-700 truncate">${esc(x.subject)}</span>
                    <span class="text-slate-500 whitespace-nowrap">%${p} · ${x.tam}/${x.total} tam</span></p>
                    <div class="yt-strip" role="progressbar" aria-valuenow="${p}" aria-valuemin="0" aria-valuemax="100" aria-label="${esc(x.subject)}"><i style="width:${p}%;background:#223488"></i></div></div>`;
            }).join('')}</div>
        </div>
        <div class="flex flex-wrap justify-between items-center gap-2 mb-2">
            <p class="text-sm font-bold text-slate-700">Görevler <span class="font-normal text-slate-400">${rows.length === d.rows.length ? rows.length : rows.length + ' / ' + d.rows.length}</span></p>
            <p class="flex flex-wrap gap-x-3 gap-y-1 text-[11px] text-slate-500">${[['c2', 'izlendi'], ['c3', 'tekrar izlendi'], ['c1', 'kısmen'], ['c0', 'izlenmedi']]
                .map(([c, l]) => `<span class="inline-flex items-center gap-1"><span class="w-3 h-3 rounded ${c}"></span>${l}</span>`).join('')}</p>
        </div>
        <ul class="space-y-2">${rows.map(reportRow).join('') || '<li class="yt-card p-6 text-center text-sm text-slate-500">Bu filtreye uyan görev yok.</li>'}</ul>`;
}
if ($('tr-student')) {
    $('tr-student').addEventListener('change', loadReport);
    $$('[data-range]').forEach(b => b.addEventListener('click', () => {
        tr.range = b.dataset.range;
        $$('[data-range]').forEach(x => x.setAttribute('aria-pressed', x === b));
        loadReport();
    }));
    $('tr-subject').addEventListener('change', renderReport);
    $('tr-state').addEventListener('change', renderReport);
    $('tr-body').addEventListener('click', async e => {
        const b = e.target.closest('[data-item]'); if (!b) return;
        const id = b.dataset.item, box = b.nextElementSibling;
        const open = box.classList.toggle('hidden') === false;
        b.setAttribute('aria-expanded', open);
        if (!open || box.dataset.loaded) return;
        box.dataset.loaded = '1';
        box.innerHTML = '<span class="inline-flex items-center gap-2 text-slate-500"><span class="yt-spin"></span>Oturumlar yükleniyor…</span>';
        try {
            const list = (await apiGet('report_sessions', { student_id: $('tr-student').value, item_id: id })).data;
            box.innerHTML = list.length
                ? `<p class="font-bold text-slate-600 mb-1">İzleme oturumları</p><ul class="divide-y divide-slate-100">${list.map(x =>
                    `<li class="flex justify-between gap-3 py-1"><span class="text-slate-600">${trDate(x.started_at)} – ${esc(String(x.last_at).slice(11, 16))}</span><span class="font-semibold text-slate-700">${dur(+x.watched_sec)} izledi</span></li>`).join('')}</ul>`
                : '<p class="text-slate-500">Sitede kayıtlı izleme oturumu yok.</p>';
        } catch (err) { delete box.dataset.loaded; box.innerHTML = `<p class="text-red-600 font-semibold" role="alert">${esc(err.message)}</p>`; }
    });
}

showTab();
})();
</script>
<?php require_once __DIR__ . '/../footer.php'; ?>
