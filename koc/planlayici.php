<?php
/**
 * koc/planlayici.php — PLANLAMA STÜDYOSU (Faz A)
 *
 * Mevcut program oluşturmanın tam ekran, sürükle-bırak tabanlı, yüksek hızlı
 * sürümü. koc_paneli.php tarafından include edilir ($sid, $selected_student,
 * $week_dates, $gunlerTR, $raw_items kapsamda olmalı).
 *
 * Tasarım kararları (kullanıcı onaylı):
 *  1) Tam ekran stüdyo (modal değil) — koç ekranı terk etmeden tüm haftayı kurar.
 *  2) "Aktif Kalem" (sticky preset) varsayılan: bırakılan her konu kalemdeki
 *     Tür/Miktar/Saat/Not ile hazır kart olur. Chip sürükleme + karta tıklama
 *     istisnaları düzenlemek içindir.
 *  3) Taslak modeli: her hareket anında localStorage'a yazılır (çevrimdışı
 *     güvenli, Gmail hissi); veritabanına yazma yalnızca "Haftayı Kaydet" ile
 *     tek TRANSACTION'da yapılır (ajax=plan_apply). Yarım plan asla oluşmaz.
 */
if (empty($sid) || empty($selected_student)) return;

// Stüdyo tahtası için hafta verisini derle (program.php ile aynı kimlik kuralları)
$psItems = [];
foreach (($raw_items ?? []) as $it) {
    $eduCat   = $it['edu_category_name'] ?? '';
    $isManual = (empty($eduCat) && empty($it['subject_category']) && (!empty($it['custom_topic']) || !empty($it['custom_subject'])));
    $category = $eduCat ?: ($it['subject_category'] ?? '');
    if ($category === '' && $isManual) $category = 'Diğer';
    $psItems[] = [
        'id'             => (int)$it['id'],
        'date'           => (string)$it['date'],
        'amount'         => (int)($it['amount'] ?? 0),
        'action_type'    => (string)($it['action_type'] ?? 'soru'),
        'status'         => (string)($it['status'] ?? 'bekliyor'),
        'time_note'      => (string)($it['time_note'] ?? ''),
        'task_note'      => (string)($it['task_note'] ?? ''),
        'edu_topic_id'   => $it['edu_topic_id'] ?? null,
        'custom_subject' => (string)($it['custom_subject'] ?? ''),
        'custom_topic'   => (string)($it['custom_topic'] ?? ''),
        'resource_id'    => $it['resource_id'] ?? null,
        'yt_library_id'  => !empty($it['yt_library_id']) ? (int)$it['yt_library_id'] : null,
        'yt_duration'    => (int)($it['yt_duration'] ?? 0),
        'yt_badge'       => (string)($it['yt_badge'] ?? ''),
        'yt_tone'        => (string)($it['yt_tone'] ?? ''),
        'yt_pct'         => (int)($it['yt_pct'] ?? 0),
        'resource_title' => (string)($it['resource_title'] ?? ''),
        'resource_type'  => (string)($it['resource_type'] ?? ''),
        'category'       => (string)$category,
        'subject'        => (string)(($it['edu_subject_name'] ?? '') ?: (!empty($it['topic_name']) ? ($it['subject_name'] ?? '') : ($it['custom_subject'] ?? ''))),
        'topic'          => (string)(($it['edu_topic_name'] ?? '') ?: (!empty($it['topic_name']) ? ($it['topic_name'] ?? '') : ($it['custom_topic'] ?? ''))),
        'item_order'     => (int)($it['item_order'] ?? 0),
        // Öğrencinin girdikleri — yalnız gösterim (Haftayı Kaydet bunları yazmaz)
        'target_amount'        => $it['target_amount'] ?? null,
        'correct_count'        => $it['correct_count'] ?? null,
        'wrong_count'          => $it['wrong_count'] ?? null,
        'student_note'         => (string)($it['student_note'] ?? ''),
        'student_note_at'      => $it['student_note_at'] ?? null,
        'student_note_read_at' => $it['student_note_read_at'] ?? null,
    ];
}

// Bu öğrenciye daha önce verilmiş kütüphane videoları (listede "✓ verildi")
$psYtGiven = [];
try {
    $q = $pdo->prepare("SELECT DISTINCT yt_library_id FROM schedule_items WHERE student_id = ? AND yt_library_id IS NOT NULL");
    $q->execute([$sid]);
    $psYtGiven = array_map('intval', $q->fetchAll(PDO::FETCH_COLUMN));
} catch (Throwable $e) {}
?>
<style>
/* Video izlenme etiketi (planlayıcı + mobil program kartları) */
.yt-tone-ok    { color:#047857; background:#ecfdf5; border-color:#a7f3d0; }
.yt-tone-warn  { color:#b45309; background:#fffbeb; border-color:#fde68a; }
.yt-tone-bad   { color:#b91c1c; background:#fef2f2; border-color:#fecaca; }
.yt-tone-claim { color:#7e22ce; background:#faf5ff; border-color:#e9d5ff; }
/* Hafta tahtasının yatay kaydırma çubuğu — daha belirgin */
#plannerStudio .ps-board-scroll{ scrollbar-width:auto; scrollbar-color:#223488 #e2e8f0; }
#plannerStudio .ps-board-scroll::-webkit-scrollbar{ height:14px; }
#plannerStudio .ps-board-scroll::-webkit-scrollbar-track{ background:#e2e8f0; border-radius:999px; }
#plannerStudio .ps-board-scroll::-webkit-scrollbar-thumb{ background:#223488; border-radius:999px; border:3px solid #e2e8f0; }
#plannerStudio .ps-board-scroll::-webkit-scrollbar-thumb:hover{ background:#314595; }
/* Sürüklerken bırakma yerini gösteren çizgi (yerleşimi oynatmaz) */
#plannerStudio .ps-card, #plannerStudio .ps-drop{ position:relative; }
#plannerStudio .ps-ins-before::before, #plannerStudio .ps-ins-after::after, #plannerStudio .ps-ins-empty::before{
    content:''; position:absolute; left:0; right:0; height:4px; border-radius:999px; background:#ec9731; box-shadow:0 0 0 1px #fff; pointer-events:none; z-index:5; }
#plannerStudio .ps-ins-before::before{ top:-6px; }
#plannerStudio .ps-ins-after::after{ bottom:-6px; }
#plannerStudio .ps-ins-empty::before{ top:6px; left:6px; right:6px; }
</style>
<!-- Masaüstünde üst-barın altına sabitlenen gömülü panel (görünürlük tamamen JS
     style.display ile kontrol edilir; hidden/lg:flex çakışmasından kaçınmak için).
     Mobilde hiç gösterilmez (eski tablo kullanılır). -->
<div id="plannerStudio" class="fixed left-0 right-0 bottom-0 z-[40] flex-col bg-slate-100" style="font-family:'Poppins',sans-serif;top:0;display:none">

    <!-- (Başlık/öğrenci/nav ve Taslak durumu + Sıfırla + Kaydet artık paylaşılan üst barda) -->
    <div class="flex flex-grow min-h-0">

        <!-- ═══ SOL PALET ═══ -->
        <div class="w-[290px] flex-shrink-0 bg-white border-r border-slate-200 flex flex-col min-h-0">

            <!-- Sekmeler -->
            <div class="flex p-1.5 gap-0.5 border-b border-slate-100 flex-shrink-0 text-[10px] font-bold">
                <!-- GÖREV SEÇ = eski Müfredat + Manuel birleşimi (iç ad 'mufredat' korunur) -->
                <button type="button" data-pstab="mufredat" class="ps-tab flex-auto px-1 py-2 rounded-lg whitespace-nowrap tracking-tight bg-[#ec9731] text-white transition">🎯 GÖREV SEÇ</button>
                <button type="button" data-pstab="kaynak"   class="ps-tab flex-auto px-1 py-2 rounded-lg whitespace-nowrap tracking-tight text-slate-500 hover:text-[#223488] transition">🔗 KAYNAK</button>
                <button type="button" data-pstab="youtube"  class="ps-tab flex-auto px-1 py-2 rounded-lg whitespace-nowrap tracking-tight text-slate-500 hover:text-[#223488] transition"><img src="<?php echo BASE_URL; ?>/assets/images/youtube.svg" alt="" class="inline w-3.5 h-3.5 align-[-3px]"> YOUTUBE</button>
                <!-- Sepet: Analiz'den + ile eklenen konular (kompakt, rozetli) -->
                <button type="button" data-pstab="sepet" class="ps-tab relative shrink-0 px-2 py-2 rounded-lg text-slate-500 hover:text-[#223488] transition" title="Sepet — Analiz sekmesinden eklenen konular">
                    🧺<span id="psBasketCount" class="hidden absolute -top-1 -right-1 min-w-[16px] h-4 px-1 rounded-full bg-red-500 text-white text-[9px] font-black leading-4 text-center"></span>
                </button>
            </div>

            <!-- ═══ AKTİF KALEM (sticky preset) — sekmelerin altında, Alan/Ders seçiminin üstünde ═══ -->
            <div id="psPresetBox" class="border-b border-[#223488]/30 bg-[#223488]/5 p-2.5 space-y-2 flex-shrink-0">
                <span id="psPresetLabel" class="text-[9px] font-black text-[#223488] uppercase tracking-wider block">🖊 Aktif Kalem</span>

                <!-- YouTube sekmesinde tür/miktar yerine görünür (video görevde ikisi de sabittir) -->
                <p id="psPresetVideo" class="hidden text-[10px] font-bold text-red-600">🎬 Video görev — tür/miktar sabittir.</p>

                <!-- Tür: tam genişlik, tek-görev modalındaki gibi -->
                <div class="ps-pen-type grid grid-cols-2 gap-1.5">
                    <button type="button" id="psPresetSoru" onclick="psSetPresetType('soru')" class="py-2 rounded-lg text-xs font-black transition bg-[#223488] text-white">❓ Soru</button>
                    <button type="button" id="psPresetKonu" onclick="psSetPresetType('konu')" class="py-2 rounded-lg text-xs font-black transition bg-white border-2 border-slate-200 text-slate-500">📖 Konu</button>
                </div>

                <!-- Hızlı miktar çipleri (Soru/Konu için ayrı setler — JS ile üretilir) -->
                <div id="psAmountChips" class="ps-pen-type flex flex-wrap gap-1"></div>

                <!-- Miktar + Zaman -->
                <div id="psPenRow" class="grid grid-cols-2 gap-1.5">
                    <div class="ps-pen-type">
                        <label class="block text-[8px] font-bold text-slate-400 uppercase mb-0.5">Miktar</label>
                        <input type="number" id="psPresetAmount" min="1" value="20" class="w-full bg-white border border-slate-200 rounded-lg text-[12px] font-black text-slate-800 text-center py-1.5 outline-none focus:border-[#ec9731]">
                    </div>
                    <div>
                        <label class="block text-[8px] font-bold text-slate-400 uppercase mb-0.5">Zaman</label>
                        <input type="time" id="psPresetTime" class="w-full bg-white border border-slate-200 rounded-lg text-[10px] font-bold text-slate-600 text-center py-1.5 outline-none focus:border-[#223488]" title="Saat (opsiyonel) — kart eklendiğinde otomatik sıfırlanır">
                    </div>
                </div>

                <!-- Kısa Not -->
                <input type="text" id="psPresetNote" maxlength="255" placeholder="Not..." class="js-upper w-full bg-white border border-dashed border-[#ec9731]/60 rounded-lg text-[10px] font-medium text-amber-800 px-2 py-1.5 outline-none focus:border-solid focus:border-[#223488]">
            </div>

            <!-- Sekme içerikleri: Alan/Ders (veya Kaynak/Manuel) -->
            <div class="p-2.5 space-y-2 border-b border-slate-100 flex-shrink-0">
                <div class="ps-pane" data-pspane="mufredat">
                    <!-- Ders combobox: yaz → anında eşleş, tıkla → tam liste. Eşleşme yoksa özel ders. -->
                    <div class="relative">
                        <input id="psSubjInput" autocomplete="off" placeholder="Ders yaz veya seç..."
                               class="w-full bg-[#223488]/[0.06] border-2 border-[#223488]/30 rounded-lg text-[11px] font-bold text-[#223488] p-2 pr-6 outline-none focus:bg-white focus:border-[#223488] transition placeholder:text-[#223488]/50">
                        <button type="button" id="psSubjClear" class="hidden absolute right-1.5 top-1.5 text-slate-300 hover:text-red-500 text-xs font-black px-1" title="Ders seçimini temizle">✕</button>
                        <div id="psSubjDrop" class="hidden absolute left-0 right-0 top-full mt-1 max-h-56 overflow-y-auto custom-scrollbar bg-white border border-slate-200 rounded-lg shadow-xl z-[70]"></div>
                    </div>
                </div>
                <div class="ps-pane hidden" data-pspane="kaynak">
                    <select id="psRes" class="w-full bg-slate-50 border border-slate-200 rounded-lg text-[11px] font-semibold text-slate-700 p-2 outline-none focus:border-[#223488]"><option value="" disabled selected>Kaynak seçiniz...</option></select>
                </div>
                <!-- YOUTUBE: ortak video kütüphanesi -->
                <div class="ps-pane hidden space-y-2" data-pspane="youtube">
                    <div id="psYtFilter" class="space-y-1.5">
                        <div class="grid grid-cols-2 gap-1.5">
                            <select id="psYtCat" class="w-full min-w-0 bg-slate-50 border border-slate-200 rounded-lg text-[11px] font-semibold text-slate-700 p-2 outline-none focus:border-[#223488] disabled:opacity-50"><option value="">Alan...</option></select>
                            <select id="psYtSubj" disabled class="w-full min-w-0 bg-slate-50 border border-slate-200 rounded-lg text-[11px] font-semibold text-slate-700 p-2 outline-none focus:border-[#223488] disabled:opacity-50"><option value="">Ders...</option></select>
                        </div>
                    </div>
                    <div id="psYtQuick" class="hidden space-y-1.5 bg-red-50/60 border border-red-100 rounded-lg p-2">
                        <div class="grid grid-cols-2 gap-1.5">
                            <select data-yq="cat" class="w-full min-w-0 bg-white border border-slate-200 rounded-lg text-[11px] font-semibold text-slate-700 p-1.5 outline-none focus:border-[#223488] disabled:opacity-50"></select>
                            <select data-yq="subj" class="w-full min-w-0 bg-white border border-slate-200 rounded-lg text-[11px] font-semibold text-slate-700 p-1.5 outline-none focus:border-[#223488] disabled:opacity-50"></select>
                        </div>
                        <select data-yq="topic" class="w-full min-w-0 bg-white border border-slate-200 rounded-lg text-[11px] font-semibold text-slate-700 p-1.5 outline-none focus:border-[#223488] disabled:opacity-50"></select>
                        <input data-yq="url" type="url" autocomplete="off" placeholder="YouTube video linki" class="w-full min-w-0 bg-white border border-slate-200 rounded-lg text-[11px] font-semibold text-slate-700 p-1.5 outline-none focus:border-[#223488] disabled:opacity-50">
                        <input id="psYtNote" maxlength="255" placeholder="Koç notu (yalnız bu öğrenciye)" class="js-upper w-full min-w-0 bg-white border border-slate-200 rounded-lg text-[11px] font-semibold text-slate-700 p-1.5 outline-none focus:border-[#223488] disabled:opacity-50">
                        <button type="button" data-yq="add" class="w-full py-1.5 rounded-lg bg-red-600 hover:bg-red-700 text-white text-[11px] font-black transition disabled:opacity-50">Ekle</button>
                        <p data-yq="msg" class="hidden text-[10px] font-bold text-red-600"></p>
                        <p class="text-[9px] text-slate-500 leading-snug">Video ortak kütüphaneye de eklenir, tüm koçlar görebilir.</p>
                    </div>
                    <div class="flex items-center justify-between gap-2">
                        <button type="button" id="psYtQuickBtn" class="text-[10px] font-black text-red-600 hover:text-red-700 transition">＋ Hızlı link ekle</button>
                        <label id="psYtMineWrap" class="flex items-center gap-1 text-[10px] font-bold text-slate-500 cursor-pointer select-none"><input type="checkbox" id="psYtMine" class="accent-[#223488]"> Sadece benim</label>
                    </div>
                </div>
                <div class="ps-pane hidden" data-pspane="sepet">
                    <div class="flex items-center justify-between gap-2">
                        <p class="text-[9px] text-slate-400">🧺 Analiz'deki ＋ ile eklenen konular. Güne sürüklenen konu sepetten düşer.</p>
                        <button type="button" onclick="psBasketClear()" class="shrink-0 text-[9px] font-bold text-red-400 hover:text-red-600 transition whitespace-nowrap">🗑 Boşalt</button>
                    </div>
                </div>
            </div>

            <!-- Konu ara -->
            <div class="p-2.5 pb-1.5 flex-shrink-0">
                <input id="psSearch" type="search" placeholder="🔍 Konu yaz..." class="w-full bg-[#ec9731]/[0.07] border-2 border-[#ec9731]/30 rounded-lg text-[11px] font-bold text-[#d68625] p-2 outline-none focus:bg-white focus:border-[#ec9731] transition placeholder:text-[#ec9731]/60">
            </div>

            <!-- Sürüklenebilir konu listesi -->
            <div id="psTopicList" class="flex-grow overflow-y-auto custom-scrollbar p-2 space-y-1 min-h-0">
                <p class="ps-list-hint text-center text-[10px] text-slate-400 font-medium py-8">Ders yazınca/seçince<br>konular burada listelenir.<br><b>Konuyu güne sürükle.</b></p>
            </div>
        </div>

        <!-- ═══ HAFTA TAHTASI ═══ -->
        <div class="flex-grow overflow-x-auto overflow-y-hidden min-w-0 ps-board-scroll">
            <div class="flex gap-2 p-3 h-full min-w-max">
                <?php foreach ($week_dates as $wd):
                    $dayName = $gunlerTR[date('l', strtotime($wd))] ?? '';
                    $isToday = ($wd === date('Y-m-d'));
                ?>
                <div class="ps-col w-[215px] flex-shrink-0 flex flex-col bg-white rounded-2xl border <?php echo $isToday ? 'border-[#ec9731]' : 'border-slate-200'; ?> overflow-hidden h-full" data-date="<?php echo $wd; ?>">
                    <div class="px-3 py-2 bg-gradient-to-r from-[#223488] to-[#314595] text-white flex items-center justify-between flex-shrink-0">
                        <div class="flex items-center gap-2">
                            <span class="font-black text-base leading-none"><?php echo date('d', strtotime($wd)); ?></span>
                            <span class="text-[10px] font-black uppercase"><?php echo htmlspecialchars($dayName); ?></span>
                        </div>
                        <div class="flex items-center gap-1.5">
                            <span class="ps-col-count text-[9px] font-bold bg-white/15 rounded px-1.5 py-0.5">0</span>
                        </div>
                    </div>
                    <div class="ps-drop flex-grow overflow-y-auto custom-scrollbar p-1.5 space-y-1.5 min-h-0 transition-colors" data-date="<?php echo $wd; ?>"></div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
</div>

<!-- 👥 Bu haftayı başka öğrencilere uygula — onay modalı -->
<div id="psMultiModal" class="hidden fixed inset-0 z-[80] items-center justify-center bg-slate-900/60 backdrop-blur-sm p-4">
    <div class="bg-white rounded-2xl w-full max-w-md shadow-2xl overflow-hidden">
        <div class="bg-[#223488] px-6 py-4 flex items-center justify-between">
            <h3 class="font-bold text-white text-base">👥 Başka Öğrencilere Uygula</h3>
            <button type="button" onclick="psMultiClose()" class="text-white/60 hover:text-white rounded-full w-8 h-8 flex items-center justify-center transition">✕</button>
        </div>
        <div class="p-5">
            <p class="text-xs text-slate-500 mb-3">Bu haftadaki <b id="psMultiCount" class="text-[#223488]">0</b> görev, seçtiğin öğrencilere <b>aynı tarihlerle YENİ görev</b> olarak eklenir. Mevcut programlarına dokunulmaz, silme olmaz.</p>
            <div id="psMultiTags" class="hidden flex flex-wrap gap-1.5 mb-2"></div>
            <div id="psMultiList" class="max-h-56 overflow-y-auto custom-scrollbar space-y-1 border border-slate-100 rounded-xl p-2 mb-4"></div>
            <div class="flex gap-2">
                <button type="button" onclick="psMultiClose()" class="flex-1 py-2.5 rounded-xl font-bold text-slate-600 bg-slate-100 hover:bg-slate-200 transition text-sm">Vazgeç</button>
                <button type="button" id="psMultiGo" onclick="psMultiConfirm()" class="flex-[2] py-2.5 rounded-xl font-black text-white bg-[#ec9731] hover:bg-[#d68625] transition text-sm">Uygula</button>
            </div>
        </div>
    </div>
</div>

<script>
(function () {
    'use strict';
    var API = '/ajax/education_api.php';
    var SID = <?php echo (int)$sid; ?>;
    var WEEK = <?php echo json_encode(array_values($week_dates)); ?>;
    var EXISTING = <?php echo json_encode($psItems, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
    // Diğer öğrenciler ("başka öğrencilere uygula" için; mevcut öğrenci hariç)
    var PS_STUDENTS = <?php
        $psOthers = [];
        foreach (($my_students ?? []) as $ms) {
            if ((int)$ms['id'] !== (int)$sid) $psOthers[] = ['id' => (int)$ms['id'], 'name' => trim(($ms['first_name'] ?? '') . ' ' . ($ms['last_name'] ?? ''))];
        }
        echo json_encode($psOthers, JSON_UNESCAPED_UNICODE);
    ?>;
    // Etiketler (S6): çoklu uygulama modalında hızlı grup seçimi
    var PS_TAGS = <?php
        $psTags = [];
        try {
            require_once __DIR__ . '/../tags_lib.php';
            foreach (tags_for_teacher($pdo, (int)$_SESSION['user_id']) as $tg) {
                if ($tg['members']) $psTags[] = ['id' => (int)$tg['id'], 'name' => $tg['name'],
                                                'color' => $tg['color'], 'members' => $tg['members']];
            }
        } catch (Throwable $e) {}
        echo json_encode($psTags, JSON_UNESCAPED_UNICODE);
    ?>;
    var DRAFT_KEY  = 'psDraft:' + SID + ':' + WEEK[0];
    var PRESET_KEY = 'psPreset';
    var YT_KEY     = 'psYt';            // YouTube sekmesinde son seçilen alan/ders
    var YT_GIVEN   = <?php echo json_encode($psYtGiven); ?>;
    var BASKET_KEY = 'psBasket:' + SID; // Analiz'den + ile eklenen konular (haftadan bağımsız)

    // ── SEPET: Analiz sekmesindeki + butonlarıyla dolan, sürüklenince düşen kuyruk ──
    var basket = [];
    try { var bb = JSON.parse(localStorage.getItem(BASKET_KEY) || ''); if (Array.isArray(bb)) basket = bb; } catch(e){}
    function saveBasket(){
        try { basket.length ? localStorage.setItem(BASKET_KEY, JSON.stringify(basket)) : localStorage.removeItem(BASKET_KEY); } catch(e){}
        updateBasketBadge();
    }
    function updateBasketBadge(){
        var el = document.getElementById('psBasketCount');
        if (!el) return;
        el.textContent = basket.length;
        el.classList.toggle('hidden', basket.length === 0);
    }
    window.psBasketHas = function(eduTopicId){
        return basket.some(function(b){ return String(b.edu_topic_id) === String(eduTopicId); });
    };
    window.psBasketAdd = function(item){
        if (!item || !item.edu_topic_id) return false;
        if (window.psBasketHas(item.edu_topic_id)) return false;
        basket.push({ edu_topic_id: item.edu_topic_id, category: item.category || '', subject: item.subject || '', topic: item.topic || '' });
        saveBasket();
        if (typeof renderTopicList === 'function' && activeTab() === 'sepet') renderTopicList();
        return true;
    };
    window.psBasketRemove = function(eduTopicId){
        basket = basket.filter(function(b){ return String(b.edu_topic_id) !== String(eduTopicId); });
        saveBasket();
        if (typeof renderTopicList === 'function' && activeTab() === 'sepet') renderTopicList();
    };
    window.psBasketClear = function(){
        if (basket.length && !confirm('Sepetteki ' + basket.length + ' konu silinecek. Emin misin?')) return;
        basket = []; saveBasket();
        if (typeof renderTopicList === 'function') renderTopicList();
    };
    updateBasketBadge();

    var studio = document.getElementById('plannerStudio');
    if (!studio) return;

    // ── Durum ──
    var cards = [];        // {uid,id,date,category,subject,topic,edu_topic_id,custom_subject,custom_topic,resource_id,yt_library_id,yt_duration,resource_title,resource_type,action_type,amount,time_note,task_note,status,item_order,deleted}
    var original = {};     // id -> ilk sunucu hali (diff için)
    var pills = [];        // manuel haplar (oturumluk)
    var uidSeq = 1;
    var openEditor = null; // açık yerinde-düzenleyici uid

    function esc(s){return String(s==null?'':s).replace(/[&<>"']/g,function(c){return{'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c];});}
    function trUp(s){ return String(s||'').toLocaleUpperCase('tr-TR'); }

    // ── Kalem (sticky preset — oturumlar arası hatırlanır) ──
    // Tür/Miktar bilerek hatırlanır (peş peşe aynı ayarla eklemeyi hızlandırır);
    // Zaman/Not her kart eklendiğinde SIFIRLANIR (bkz. drop handler) — aksi halde
    // 2-3 konu peş peşe sürüklenince hepsine aynı saat/not yapışırdı.
    var preset = { action_type:'soru', amount:20, time_note:'', task_note:'' };
    try { var pp = JSON.parse(localStorage.getItem(PRESET_KEY)||''); if (pp && pp.action_type) preset = pp; } catch(e){}
    // Tek-görev modalındaki (koc/scripts.php updateQuickButtons) ile BİREBİR aynı setler.
    var AMOUNT_SETS = { soru: [10,15,20,25,30,50,75], konu: [20,30,40,50,60,75,90] };
    function renderAmountChips(){
        var list = AMOUNT_SETS[preset.action_type] || AMOUNT_SETS.soru;
        var isKonu = preset.action_type === 'konu';
        var activeCls = isKonu ? 'bg-[#ec9731] border-[#ec9731] text-white' : 'bg-[#223488] border-[#223488] text-white';
        var hoverCls  = isKonu ? 'hover:border-[#ec9731]' : 'hover:border-[#223488]';
        document.getElementById('psAmountChips').innerHTML = list.map(function(q){
            var on = q === preset.amount;
            return '<button type="button" onclick="psSetPresetAmount(' + q + ')" class="ps-amt-chip w-8 h-8 rounded-full border-2 text-[10px] font-black transition ' +
                (on ? activeCls : ('bg-white border-slate-200 ' + hoverCls + ' text-slate-600')) + '">' + q + '</button>';
        }).join('');
    }
    function syncPresetBoxColor(){
        var isKonu = preset.action_type === 'konu';
        document.getElementById('psPresetBox').className = 'border-b p-2.5 space-y-2 flex-shrink-0 ' +
            (isKonu ? 'border-[#ec9731]/40 bg-[#fdf3e7]/60' : 'border-[#223488]/30 bg-[#223488]/5');
        document.getElementById('psPresetLabel').className = 'text-[9px] font-black uppercase tracking-wider block ' + (isKonu ? 'text-[#d68625]' : 'text-[#223488]');
    }
    function syncPresetUI(){
        document.getElementById('psPresetSoru').className = 'py-2 rounded-lg text-xs font-black transition ' + (preset.action_type==='soru' ? 'bg-[#223488] text-white' : 'bg-white border-2 border-slate-200 text-slate-500');
        document.getElementById('psPresetKonu').className = 'py-2 rounded-lg text-xs font-black transition ' + (preset.action_type==='konu' ? 'bg-[#ec9731] text-white' : 'bg-white border-2 border-slate-200 text-slate-500');
        document.getElementById('psPresetAmount').value = preset.amount;
        document.getElementById('psPresetTime').value = preset.time_note || '';
        document.getElementById('psPresetNote').value = preset.task_note || '';
        renderAmountChips();
        syncPresetBoxColor();
    }
    function savePreset(){ try { localStorage.setItem(PRESET_KEY, JSON.stringify(preset)); } catch(e){} }
    window.psSetPresetType = function(t){ preset.action_type = t; savePreset(); syncPresetUI(); };
    window.psSetPresetAmount = function(a){ preset.amount = a; savePreset(); syncPresetUI(); };
    document.getElementById('psPresetAmount').addEventListener('input', function(){ preset.amount = Math.max(1, parseInt(this.value,10)||1); savePreset(); syncPresetUI(); });
    document.getElementById('psPresetTime').addEventListener('input', function(){ preset.time_note = this.value; savePreset(); });
    document.getElementById('psPresetNote').addEventListener('input', function(){ preset.task_note = trUp(this.value.trim()); savePreset(); });

    // ── Gömülü panel: masaüstünde üst-barın altına yerleşir, Program sekmesinde görünür ──
    var DESKTOP = function(){ return window.matchMedia('(min-width:1024px)').matches; };
    var built = false;
    function positionStudio(){
        // Paylaşılan üst bar (öğrenci/tab/nav) altından başlasın
        var anchor = document.getElementById('kocTopBar');
        var top = anchor ? Math.round(anchor.getBoundingClientRect().bottom) : 96;
        studio.style.top = Math.max(0, top) + 'px';
    }
    function studioVisible(){ return studio.style.display !== 'none'; }
    // Üst-bardaki Program'a özel öğeler (takvim navigasyonu + taslak/kaydet):
    // yalnızca Program sekmesinde görünür. Program'da → sınıflara bırak (mobilde
    // 'hidden', masaüstünde 'lg:flex'); diğer sekmelerde → inline 'none' ile gizle.
    function syncProgramBar(onProgram){
        document.querySelectorAll('.ps-progbar').forEach(function(el){
            el.style.display = onProgram ? '' : 'none';
        });
    }
    // scripts.php openTab() bunu çağırır: Program sekmesi masaüstünde stüdyoyu gösterir
    window.psShowStudio = function(show){
        syncProgramBar(!!show);
        if (show && DESKTOP()) {
            if (!built) { buildState(); loadCats(); built = true; }
            positionStudio();
            studio.style.display = 'flex';
        } else {
            studio.style.display = 'none';
        }
    };
    // Eski buton API'si korunur (mobilde çağrılmaz; masaüstünde göster)
    window.openPlannerStudio = function(){ window.psShowStudio(true); };
    window.closePlannerStudio = function(){ window.psShowStudio(false); };

    // Konum güncelle (kaydırma/yeniden boyutlanma); mobile küçülünce gizle
    window.addEventListener('resize', function(){
        if (!DESKTOP()) { studio.style.display = 'none'; return; }
        if (studioVisible()) positionStudio();
    });
    window.addEventListener('scroll', function(){ if (studioVisible()) positionStudio(); }, {passive:true});
    document.addEventListener('keydown', function(e){
        if (e.key === 'Escape' && openEditor && studioVisible()) { openEditor = null; renderBoard(); }
    });

    // Açılışta: Program sekmesi ise üst-bar araçlarını göster; masaüstünde stüdyoyu aç
    window.addEventListener('DOMContentLoaded', function(){
        var sched = document.getElementById('content-schedule');
        var active = sched && !sched.classList.contains('hidden');
        syncProgramBar(!!active);
        if (DESKTOP() && active) window.psShowStudio(true);
    });

    // ── Durumu kur: sunucu hali + varsa taslak ──
    function buildState(){
        cards = []; original = {};
        EXISTING.forEach(function(it){
            original[it.id] = JSON.parse(JSON.stringify(it));
            cards.push(Object.assign({ uid:'e'+it.id, deleted:false }, JSON.parse(JSON.stringify(it))));
        });
        try {
            var d = JSON.parse(localStorage.getItem(DRAFT_KEY)||'');
            if (d && d.v === 1) {
                (d.news||[]).forEach(function(n){ n.uid = 'n'+(uidSeq++); n.id = null; n.status='bekliyor'; n.deleted=false; cards.push(n); });
                Object.keys(d.mods||{}).forEach(function(id){
                    var c = cards.find(function(x){ return x.id == id; });
                    if (c) Object.assign(c, d.mods[id]);
                });
                (d.dels||[]).forEach(function(id){
                    var c = cards.find(function(x){ return x.id == id; });
                    if (c) c.deleted = true;
                });
                // item_order'sız eski taslaklar: güne eklenen/taşınan kart günün sonuna
                Object.keys(d.mods||{}).forEach(function(id){
                    var c = cards.find(function(x){ return x.id == id; });
                    if (c && d.mods[id].date !== undefined && d.mods[id].item_order === undefined) c.item_order = nextOrder(c.date, c);
                });
                cards.forEach(function(c){ if (c.item_order == null) c.item_order = nextOrder(c.date, c); });
            }
        } catch(e){}
        syncPresetUI();
        renderBoard();
    }

    // ── Gün içi sıralama ──
    // Sunucuyla aynı kural: item_order, sonra id. Yeni kartlar (id yok) kayıtta daha
    // büyük id alacağı için eşitlikte sona, kendi aralarında eklenme sırasına göre dizilir.
    function dayCards(date){
        return cards.filter(function(c){ return c.date === date; }).sort(function(a, b){
            return (a.item_order - b.item_order) ||
                   ((a.id && b.id) ? a.id - b.id : (a.id ? -1 : (b.id ? 1 : cards.indexOf(a) - cards.indexOf(b))));
        });
    }
    function isLive(c){ return !c.deleted; }
    // Haftanın silinmemiş kartları, ekranda göründüğü sırayla
    function liveSorted(){
        return WEEK.reduce(function(all, d){ return all.concat(dayCards(d).filter(isLive)); }, []);
    }
    // Günün sonu — diğer kartlara dokunmaz (sadece ekleme yapmak onları "değişmiş" saymasın)
    function nextOrder(date, except){
        return cards.reduce(function(m, c){
            return (c !== except && c.date === date && c.item_order != null) ? Math.max(m, Math.floor(c.item_order)) : m;
        }, 0) + 1;
    }
    // Silinmemişler 1..n; silinmiş (geri alınabilir) kart araya buçuklu değerle oturur, sıra numarası tüketmez
    function renumber(seq){
        var k = 0;
        seq.forEach(function(c){ c.item_order = c.deleted ? k + 0.5 : ++k; });
    }
    // Kartı güne yerleştirir: beforeUid'in önüne, boşsa günün sonuna. Kart listede yoksa ekler.
    function placeCard(c, date, beforeUid){
        if (beforeUid === c.uid) return;
        var same = cards.indexOf(c) !== -1 && c.date === date;
        var seq  = dayCards(date).filter(function(x){ return x !== c; });
        var live = seq.filter(isLive);
        var before = beforeUid ? live.find(function(x){ return x.uid === beforeUid; }) : null;
        if (same && dayCards(date).filter(isLive).indexOf(c) === (before ? live.indexOf(before) : live.length)) return; // yeri değişmedi
        if (cards.indexOf(c) === -1) cards.push(c);
        c.date = date;
        if (!same && !before) { c.item_order = nextOrder(date, c); return; }
        seq.splice(before ? seq.indexOf(before) : seq.length, 0, c);
        renumber(seq);
    }
    function moveCard(c, dir){
        var live = dayCards(c.date).filter(isLive), i = live.indexOf(c);
        if (i < 0 || !live[i + dir]) return;
        var before = dir < 0 ? live[i - 1] : live[i + 2];
        placeCard(c, c.date, before ? before.uid : null);
        renderBoard();
    }
    // Geri alınan kart: silinmişken gün yeniden sıralandıysa göründüğü yere tam sıra numarasıyla girer
    function undoDelete(c){
        c.deleted = false;
        var day = dayCards(c.date);
        var stale = c.item_order % 1 !== 0 || day.some(function(x){
            if (x === c || x.deleted) return false;
            return x.id ? x.item_order !== original[x.id].item_order : x.item_order === c.item_order;
        });
        if (stale) renumber(day);
        renderBoard();
    }

    // ── Diff & taslak ──
    var FIELDS = ['date','amount','action_type','time_note','task_note']; // "DEĞİŞTİ" rozeti yalnız bunlara bakar
    function diff(){
        var news = [], mods = {}, dels = [];
        cards.forEach(function(c){
            if (!c.id) { if (!c.deleted) news.push(c); return; }
            if (c.deleted) { dels.push(c.id); return; }
            var o = original[c.id]; if (!o) return;
            var ch = {};
            FIELDS.forEach(function(f){ if (String(c[f]??'') !== String(o[f]??'')) ch[f] = c[f]; });
            // Gün değiştiyse sıra her zaman yazılır (eski günündeki numarayla tesadüfen aynı olabilir)
            if (ch.date !== undefined || c.item_order !== o.item_order) ch.item_order = c.item_order;
            if (Object.keys(ch).length) mods[c.id] = ch;
        });
        return { news:news, mods:mods, dels:dels };
    }
    var draftTimer = null;
    function saveDraft(){
        clearTimeout(draftTimer);
        setStatus('⏳ Kaydediliyor…', 'bg-white/10');
        draftTimer = setTimeout(writeDraft, 250);
    }
    function writeDraft(){
        draftTimer = null;
        var d = diff();
        var n = d.news.length + Object.keys(d.mods).length + d.dels.length;
        try {
            if (n) localStorage.setItem(DRAFT_KEY, JSON.stringify({ v:1, ts:Date.now(),
                news: d.news.map(function(c){ var x = Object.assign({}, c); delete x.uid; delete x.id; delete x.deleted; delete x.status; return x; }),
                mods: d.mods, dels: d.dels }));
            else localStorage.removeItem(DRAFT_KEY);
            setStatus(navigator.onLine === false ? '⚠ Çevrimdışı — taslak yerelde güvende' : '✓ Taslak kaydedildi', 'bg-white/10');
        } catch(e){ setStatus('⚠ Taslak yazılamadı', 'bg-red-500/30'); }
        updateSaveBtn(n);
    }
    // Bekleyen taslak yazımını hemen tamamla (sayfa yenilenmeden önce çağrılır)
    window.psFlushDraft = function(){ if (draftTimer) { clearTimeout(draftTimer); writeDraft(); } };
    function setStatus(txt, cls){
        var el = document.getElementById('psDraftStatus');
        if (!el) return;
        var tone = 'bg-emerald-50 text-emerald-700 border-emerald-200';
        if (cls && cls.indexOf('red') !== -1)        tone = 'bg-red-50 text-red-600 border-red-200';
        else if (cls && cls.indexOf('amber') !== -1) tone = 'bg-amber-50 text-amber-700 border-amber-200';
        el.textContent = txt;
        el.className = 'hidden lg:inline-flex items-center gap-1.5 text-[10px] font-bold border rounded-lg px-2.5 py-1.5 whitespace-nowrap ' + tone;
    }
    function updateSaveBtn(n){
        var b = document.getElementById('psSaveBtn');
        if (b) b.disabled = !n;
        var c = document.getElementById('psSaveCount');
        if (c) c.textContent = n ? '('+n+')' : '';
    }
    window.psResetDraft = function(){
        if (!confirm('Kaydedilmemiş tüm değişiklikler atılacak ve tablo sunucudaki haline dönecek. Emin misin?')) return;
        localStorage.removeItem(DRAFT_KEY);
        buildState(); saveDraft();
    };

    // ── Tahta render ──
    // Durum renkleri: kenarlık + arka plan birlikte (beyaz üstünde net seçilsin)
    var STATUS_META = {
        bekliyor:  ['⏳', 'border-slate-300 bg-white'],
        yapildi:   ['✅', 'border-green-500 bg-green-100'],
        yarim:     ['⚠️', 'border-orange-500 bg-orange-100'],
        yapilmadi: ['❌', 'border-red-500 bg-red-100']
    };
    function renderBoard(){
        document.querySelectorAll('#plannerStudio .ps-drop').forEach(function(zone){
            var date = zone.dataset.date;
            zone.innerHTML = '';
            var list = dayCards(date), live = list.filter(isLive);
            list.forEach(function(c){ zone.appendChild(cardEl(c, c === live[0], c === live[live.length-1])); });
            var col = zone.closest('.ps-col');
            col.querySelector('.ps-col-count').textContent = live.length;
        });
        saveDraft();
    }

    // Kayıtlı video görevinde öğrencinin izleme durumu. Değer hep sunucudan gelen halden (original) okunur:
    // taslaktaki kopya eskimiş olabilir. Kartın videosu değiştirildiyse gösterilmez.
    function watchHtml(c){
        var o = c.id ? original[c.id] : null;
        if (!o || !o.yt_badge || String(o.yt_library_id || '') !== String(c.yt_library_id || '') || String(o.resource_id || '') !== String(c.resource_id || '')) return '';
        return '<div class="flex items-center gap-1 mt-1">' +
            '<span class="flex-1 h-1 rounded-full bg-slate-200 overflow-hidden"><span class="block h-full rounded-full bg-emerald-500" style="width:' + o.yt_pct + '%"></span></span>' +
            '<span class="yt-tone-' + esc(o.yt_tone) + ' text-[8px] font-black border rounded px-1 shrink-0">' + esc(o.yt_badge) + '</span></div>';
    }

    function cardEl(c, isFirst, isLast){
        var el = document.createElement('div');
        el.dataset.uid = c.uid;
        if (c.deleted) {
            el.className = 'rounded-lg border border-dashed border-red-300 bg-red-50/60 p-2 opacity-70';
            el.innerHTML = '<div class="flex items-center justify-between gap-1">' +
                '<span class="text-[10px] font-bold text-red-400 line-through truncate">' + esc((c.subject||'') + ' › ' + (c.topic||'')) + '</span>' +
                '<button type="button" class="ps-undo text-[9px] font-black text-red-500 hover:text-red-700 whitespace-nowrap">↩ Geri Al</button></div>';
            el.querySelector('.ps-undo').addEventListener('click', function(ev){ ev.stopPropagation(); undoDelete(c); });
            return el;
        }
        var isNew = !c.id;
        var o = c.id ? original[c.id] : null;
        var isMod = o && FIELDS.some(function(f){ return String(c[f]??'') !== String(o[f]??''); });
        var hasNote = !!(c.student_note || '').trim();
        var noteUnread = hasNote && !c.student_note_read_at;
        var sm = STATUS_META[c.status] || STATUS_META.bekliyor;
        var actMeta = { soru:['Soru','bg-[#223488]'], konu:['Dakika','bg-[#ec9731]'], video:['Video','bg-red-600'] };
        var am = actMeta[c.action_type] || actMeta.soru;
        var dur = c.yt_library_id ? window.ytDur(c.yt_duration) : '';
        el.className = 'ps-card group rounded-lg border-l-4 border p-2 shadow-sm cursor-pointer transition hover:shadow-md ' + sm[1] +
                       (isNew ? ' ring-2 ring-indigo-200' : (isMod ? ' ring-2 ring-amber-200' : '')) +
                       (noteUnread ? ' stu-note-ring' : '');
        el.draggable = true;
        el.innerHTML =
            '<div class="flex items-center justify-between gap-1 mb-0.5">' +
                '<span class="text-[8px] font-black uppercase px-1.5 py-0.5 rounded ' + (c.resource_title ? 'bg-red-50 text-red-600 border border-red-200' : 'bg-[#223488] text-white') + ' truncate min-w-0 max-w-[110px]">' + (c.yt_library_id ? '<img src="<?php echo BASE_URL; ?>/assets/images/youtube.svg" alt="" class="inline w-3 h-3 align-[-2px]"> YOUTUBE' : esc(c.resource_title || c.category || 'Diğer')) + '</span>' +
                '<span class="flex items-center gap-1 shrink-0">' +
                    '<button type="button" class="ps-up text-[9px] leading-none px-0.5 py-0.5 rounded text-[#223488] hover:bg-indigo-100 disabled:opacity-20 disabled:cursor-default transition" title="Yukarı taşı" aria-label="Yukarı taşı"' + (isFirst ? ' disabled' : '') + '>▲</button>' +
                    '<button type="button" class="ps-down text-[9px] leading-none px-0.5 py-0.5 rounded text-[#223488] hover:bg-indigo-100 disabled:opacity-20 disabled:cursor-default transition" title="Aşağı taşı" aria-label="Aşağı taşı"' + (isLast ? ' disabled' : '') + '>▼</button>' +
                    (isNew ? '<span class="text-[7px] font-black text-indigo-500 bg-indigo-50 rounded px-1 py-0.5">YENİ</span>' : (isMod ? '<span class="text-[7px] font-black text-amber-600 bg-amber-50 rounded px-1 py-0.5">DEĞİŞTİ</span>' : '')) +
                    (c.id
                        ? '<button type="button" class="ps-status-btn text-[13px] leading-none hover:scale-125 transition" title="Durumu/görevi eski pencerede düzenle">' + sm[0] + '</button>'
                        : '<span class="text-[11px]">' + sm[0] + '</span>') +
                '</span>' +
            '</div>' +
            '<p class="text-[11px] font-extrabold text-slate-900 leading-tight break-words">' + esc(c.subject || '-') + '</p>' +
            '<p class="text-[10px] font-semibold text-[#314595] leading-snug break-words">' + esc(c.topic || '-') + '</p>' +
            (c.yt_library_id && c.resource_title ? '<p class="text-[9px] font-semibold text-slate-600 leading-snug break-words line-clamp-2 mt-0.5" title="' + esc(c.resource_title) + '">' + esc(c.resource_title) + '</p>' : '') +
            watchHtml(c) +
            '<div class="flex items-center gap-1 mt-1 flex-wrap">' +
                '<span class="' + am[1] + ' text-white rounded px-1.5 py-[1px] text-[8px] font-black">' + c.amount + ' ' + am[0] + (dur ? ' · ' + dur : '') + '</span>' +
                (c.time_note ? '<span class="text-[8px] font-bold text-[#ec9731]">⏰' + esc(c.time_note) + '</span>' : '') +
                (c.task_note ? '<span class="text-[8px] font-bold text-amber-700 truncate max-w-[80px]">📝' + esc(c.task_note) + '</span>' : '') +
                // Kapalıyken sağ altta "tıklayınca açılır" ipucu
                (openEditor === c.uid ? '' : '<span class="ml-auto text-[13px] leading-none text-slate-400 group-hover:text-[#223488] transition select-none" title="Düzenlemek için karta tıkla">▾</span>') +
            '</div>' +
            (hasNote ? '<button type="button" class="stu-note-btn mt-1.5 py-1 text-[9px]' + (noteUnread ? ' is-unread' : '') + '">💬 ÖĞRENCİ NOTU</button>' : '') +
            (openEditor === c.uid ? editorHtml(c) : '');
        el.querySelector('.ps-up').addEventListener('click', function(ev){ ev.stopPropagation(); moveCard(c, -1); });
        el.querySelector('.ps-down').addEventListener('click', function(ev){ ev.stopPropagation(); moveCard(c, 1); });
        var noteBtn = el.querySelector('.stu-note-btn');
        if (noteBtn) noteBtn.addEventListener('click', function(ev){ ev.stopPropagation(); window.openStudentNote(original[c.id]); });
        // Sürükleme (gün/sıra değiştirme)
        el.addEventListener('dragstart', function(ev){
            ev.dataTransfer.setData('text/ps-card', c.uid);
            ev.dataTransfer.effectAllowed = 'copyMove';
        });
        el.addEventListener('dragend', clearInsertMark);
        // ⏳ durum ikonu → ESKİ düzenleme penceresi (durum/görev; öğrenci tarafındaki
        // gibi). Yalnızca kayıtlı kartlarda; kartın gövdesine tıklama yerinde
        // düzenleyiciyi açmaya devam eder (o davranış bilerek korundu).
        var stBtn = el.querySelector('.ps-status-btn');
        if (stBtn) stBtn.addEventListener('click', function(ev){
            ev.stopPropagation();
            if (typeof window.openEditModal !== 'function') return;
            window.openEditModal({
                id: c.id, date: c.date, amount: c.amount, status: c.status,
                time_note: c.time_note, action_type: c.action_type, task_note: c.task_note,
                edu_topic_id: c.edu_topic_id,
                custom_subject: c.custom_subject || c.subject, custom_topic: c.custom_topic || c.topic,
                edu_subject_name: c.subject, edu_topic_name: c.topic,
                resource_id: c.resource_id, yt_library_id: c.yt_library_id, resource_title: c.resource_title, resource_type: c.resource_type
            }, c.category || '');
        });
        // Tıkla → yerinde düzenleyici
        el.addEventListener('click', function(ev){
            if (ev.target.closest('.ps-editor') || ev.target.closest('button')) return;
            openEditor = (openEditor === c.uid) ? null : c.uid;
            renderBoard();
        });
        if (openEditor === c.uid) bindEditor(el, c);
        return el;
    }

    // ── Yerinde düzenleyici (karta tıklayınca) ──
    function editorHtml(c){
        var lockType = (c.action_type === 'video');
        return '<div class="ps-editor mt-2 pt-2 border-t border-slate-100 space-y-1.5" onclick="event.stopPropagation()">' +
            (lockType ? '<p class="text-[8px] font-bold text-red-500">🎬 Video görev — tür/miktar sabittir.</p>' :
            '<div class="flex gap-1">' +
                '<button type="button" data-ed="tur-soru" class="flex-1 py-1 rounded text-[9px] font-black ' + (c.action_type==='soru'?'bg-[#223488] text-white':'bg-slate-100 text-slate-500') + '">❓ Soru</button>' +
                '<button type="button" data-ed="tur-konu" class="flex-1 py-1 rounded text-[9px] font-black ' + (c.action_type==='konu'?'bg-[#ec9731] text-white':'bg-slate-100 text-slate-500') + '">📖 Konu</button>' +
                '<input type="number" data-ed="amount" min="1" value="' + c.amount + '" class="w-12 bg-slate-50 border border-slate-200 rounded text-[11px] font-black text-center outline-none focus:border-[#ec9731]">' +
            '</div>') +
            '<div class="flex gap-1">' +
                '<input type="time" data-ed="time" value="' + esc(c.time_note||'') + '" class="w-[80px] bg-slate-50 border border-slate-200 rounded text-[9px] font-bold text-center py-1 outline-none">' +
                '<input type="text" data-ed="note" maxlength="255" value="' + esc(c.task_note||'') + '" placeholder="Kısa not" class="js-upper flex-1 min-w-0 bg-slate-50 border border-slate-200 rounded text-[9px] font-medium px-1.5 py-1 outline-none uppercase">' +
            '</div>' +
            '<div class="flex gap-1 pt-0.5">' +
                '<button type="button" data-ed="del" class="px-2 py-1 rounded bg-red-50 text-red-500 text-[9px] font-black hover:bg-red-500 hover:text-white transition">🗑 Sil</button>' +
                '<button type="button" data-ed="ok" class="flex-1 py-1 rounded bg-[#223488] text-white text-[9px] font-black hover:bg-[#314595] transition">✓ Tamam</button>' +
            '</div></div>';
    }
    function bindEditor(el, c){
        var q = function(s){ return el.querySelector('[data-ed="'+s+'"]'); };
        if (q('tur-soru')) q('tur-soru').addEventListener('click', function(){ c.action_type='soru'; renderBoard(); openEditorKeep(c); });
        if (q('tur-konu')) q('tur-konu').addEventListener('click', function(){ c.action_type='konu'; renderBoard(); openEditorKeep(c); });
        if (q('amount')) q('amount').addEventListener('input', function(){ c.amount = Math.max(1, parseInt(this.value,10)||1); saveDraft(); });
        q('time').addEventListener('input', function(){ c.time_note = this.value; saveDraft(); });
        q('note').addEventListener('input', function(){ c.task_note = trUp(this.value); saveDraft(); });
        q('del').addEventListener('click', function(){
            openEditor = null;
            if (c.id) c.deleted = true; else cards = cards.filter(function(x){ return x.uid !== c.uid; });
            renderBoard();
        });
        q('ok').addEventListener('click', function(){ openEditor = null; renderBoard(); });
    }
    function openEditorKeep(c){ openEditor = c.uid; renderBoard(); }

    // ── Gün sütunlarına bırakma (konu → yeni kart, kart → gün değişimi/Ctrl+kopyalama) ──
    // Ana program sayfasıyla (koc/scripts.php Sortable clone) aynı davranış:
    // Ctrl basılıyken bırakılırsa kart KOPYALANIR, değilse taşınır. Kart, turuncu
    // çizginin gösterdiği sıraya girer; kartların altındaki boşluk = günün sonu.
    function dropTarget(zone, y){ // imlecin altında kalan ilk kart (yoksa null)
        return Array.prototype.find.call(zone.querySelectorAll('.ps-card'), function(el){
            var r = el.getBoundingClientRect();
            return y < r.top + r.height / 2;
        }) || null;
    }
    function clearInsertMark(){
        document.querySelectorAll('#plannerStudio .ps-ins-before, #plannerStudio .ps-ins-after, #plannerStudio .ps-ins-empty').forEach(function(el){
            el.classList.remove('ps-ins-before', 'ps-ins-after', 'ps-ins-empty');
        });
    }
    function showInsertMark(zone, y){
        clearInsertMark();
        var before = dropTarget(zone, y), all = zone.querySelectorAll('.ps-card');
        if (before) before.classList.add('ps-ins-before');
        else if (all.length) all[all.length-1].classList.add('ps-ins-after');
        else zone.classList.add('ps-ins-empty');
    }
    document.querySelectorAll('#plannerStudio .ps-drop').forEach(function(zone){
        zone.addEventListener('dragover', function(ev){
            var t = ev.dataTransfer.types;
            if (t.indexOf('text/ps-topic') !== -1 || t.indexOf('text/ps-card') !== -1) {
                ev.preventDefault();
                zone.classList.add('bg-indigo-50');
                showInsertMark(zone, ev.clientY);
                if (t.indexOf('text/ps-card') !== -1) ev.dataTransfer.dropEffect = ev.ctrlKey ? 'copy' : 'move';
            }
        });
        zone.addEventListener('dragleave', function(ev){
            zone.classList.remove('bg-indigo-50');
            if (!zone.contains(ev.relatedTarget)) clearInsertMark();
        });
        zone.addEventListener('drop', function(ev){
            zone.classList.remove('bg-indigo-50');
            clearInsertMark();
            var target = dropTarget(zone, ev.clientY);
            var beforeUid = target ? target.dataset.uid : null;
            var cardUid = ev.dataTransfer.getData('text/ps-card');
            if (cardUid) {
                ev.preventDefault();
                var c = cards.find(function(x){ return x.uid === cardUid; });
                if (c && !c.deleted) {
                    if (ev.ctrlKey) {
                        var copy = JSON.parse(JSON.stringify(c));
                        copy.uid = 'n'+(uidSeq++); copy.id = null; copy.status = 'bekliyor'; copy.deleted = false;
                        // Öğrencinin girdikleri kopyaya taşınmaz
                        ['target_amount','correct_count','wrong_count','student_note','student_note_at','student_note_read_at'].forEach(function(k){ delete copy[k]; });
                        placeCard(copy, zone.dataset.date, beforeUid);
                    } else {
                        placeCard(c, zone.dataset.date, beforeUid);
                    }
                    renderBoard();
                }
                return;
            }
            var raw = ev.dataTransfer.getData('text/ps-topic');
            if (!raw) return;
            ev.preventDefault();
            var p; try { p = JSON.parse(raw); } catch(e){ return; }
            // Konu grubu bırakıldıysa içindeki videolar sırayla eklenir
            var list = Array.isArray(p.yt_items) ? p.yt_items : [p];
            if (list.length > 10 && !confirm(list.length + ' video bu güne eklenecek. Devam?')) return;
            addFromPalette(list, zone.dataset.date, beforeUid);
            // Sepetten sürüklendiyse konu sepetten düşer (planlama kuyruğu mantığı)
            if (p.fromBasket && p.edu_topic_id) window.psBasketRemove(p.edu_topic_id);
        });
    });

    // Paletten gelen konu/videoları kalemdeki ayarlarla karta çevirip güne ekler
    function addFromPalette(list, date, beforeUid){
        list.forEach(function(p, i){
            var isVideo = !!p.yt_library_id || (p.resource_type === 'video' && !!p.resource_id);
            placeCard({
                uid: 'n'+(uidSeq++), id: null, date: date,
                category: p.category || (p.edu_topic_id ? '' : 'Diğer'),
                subject: p.subject || '', topic: p.topic || '',
                edu_topic_id: p.edu_topic_id || null,
                custom_subject: p.subject || '', custom_topic: p.topic || '',
                resource_id: p.resource_id || null, yt_library_id: p.yt_library_id || null, yt_duration: p.yt_duration || 0,
                resource_title: p.resource_title || '', resource_type: p.resource_type || '',
                action_type: isVideo ? 'video' : preset.action_type,
                amount: isVideo ? 1 : preset.amount,
                // Toplu bırakmada saat yalnız ilk videoya yazılır, not hepsine
                time_note: i ? '' : (preset.time_note || ''), task_note: p.task_note || preset.task_note || '',
                status: 'bekliyor', deleted: false
            }, date, beforeUid);
        });
        // Zaman/Not yalnızca BU bırakma için kullanılsın — peş peşe sürüklemede
        // bir sonraki karta yapışmasın. Tür/Miktar bilerek sıfırlanmaz (sticky).
        preset.time_note = ''; preset.task_note = '';
        savePreset(); syncPresetUI();
        renderBoard();
        if (activeTab() === 'youtube') renderTopicList(); // "✓ verildi" işareti güncellensin
    }

    // ── Palet: sekmeler ──
    var currentTab = 'mufredat';
    document.querySelectorAll('#plannerStudio .ps-tab').forEach(function(btn){
        btn.addEventListener('click', function(){
            currentTab = btn.dataset.pstab;
            document.querySelectorAll('#plannerStudio .ps-tab').forEach(function(b){
                var on = b === btn;
                // Sepet sekmesi kompakt (rozetli); diğerleri tam genişlik
                var base = (b.dataset.pstab === 'sepet') ? 'ps-tab relative shrink-0 px-2 py-2 rounded-lg transition ' : 'ps-tab flex-auto px-1 py-2 rounded-lg whitespace-nowrap tracking-tight transition ';
                b.className = base + (on ? 'bg-[#ec9731] text-white' : 'text-slate-500 hover:text-[#223488]');
            });
            document.querySelectorAll('#plannerStudio .ps-pane').forEach(function(p){ p.classList.toggle('hidden', p.dataset.pspane !== btn.dataset.pstab); });
            var yt = currentTab === 'youtube';
            // Video görevde tür/miktar sabit: kalemde yalnız zaman ve not kalır
            document.querySelectorAll('#plannerStudio .ps-pen-type').forEach(function(el){ el.classList.toggle('hidden', yt); });
            document.getElementById('psPenRow').classList.toggle('grid-cols-2', !yt);
            document.getElementById('psPresetVideo').classList.toggle('hidden', !yt);
            document.getElementById('psSearch').placeholder = yt ? '🔍 Konu, video ya da kanal ara...' : '🔍 Konu yaz...';
            if (currentTab === 'kaynak') loadResources();
            if (yt) loadYtTree();
            renderTopicList();
        });
    });
    function activeTab(){ return currentTab; }

    // ── Palet: GÖREV SEÇ — tüm müfredat ağacı tek istekte, eşleşme anlık/yerel ──
    var treeP = null, resP = null, topics = [], resTopics = [];
    var SUBJ_INDEX = [];   // {id, name, cat, topics:[{id, topic_name}]}
    var selSubj = null;    // {id|null, name, cat} — id=null → özel (custom) ders
    var resSel = document.getElementById('psRes');
    var subjInput = document.getElementById('psSubjInput');
    var subjDrop  = document.getElementById('psSubjDrop');
    var subjClear = document.getElementById('psSubjClear');

    function loadTree(){
        if (treeP) return treeP;
        treeP = fetch(API + '?action=tree', {credentials:'same-origin'}).then(function(r){return r.json();}).then(function(j){
            if (!j.ok) return;
            SUBJ_INDEX = [];
            (j.data || []).forEach(function(c){
                (c.subjects || []).forEach(function(s){
                    SUBJ_INDEX.push({ id: s.id, name: s.lesson_name, cat: c.name, topics: s.topics || [] });
                });
            });
        }).catch(function(){ treeP = null; });
        return treeP;
    }
    // Eski ad korunur (psShowStudio ilk kurulumda çağırır)
    function loadCats(){ return loadTree(); }

    function renderSubjDrop(){
        var q = trUp(subjInput.value.trim());
        var matches = SUBJ_INDEX.filter(function(s){ return !q || trUp(s.name).indexOf(q) !== -1; });
        var html = matches.slice(0, 40).map(function(s, i){
            return '<div class="ps-subj-opt flex items-center justify-between gap-2 px-2.5 py-1.5 cursor-pointer hover:bg-indigo-50 border-b border-slate-50" data-i="' + SUBJ_INDEX.indexOf(s) + '">' +
                '<span class="text-[11px] font-bold text-slate-700 truncate">' + esc(s.name) + '</span>' +
                '<span class="text-[8px] font-black text-slate-400 bg-slate-100 rounded px-1 py-0.5 shrink-0">' + esc(s.cat) + '</span></div>';
        }).join('');
        // Eşleşme yoksa / tam eşleşme yoksa: yazılanı ÖZEL ders olarak kullan
        var exact = q && matches.some(function(s){ return trUp(s.name) === q; });
        if (q && !exact) {
            html += '<div class="ps-subj-custom px-2.5 py-2 cursor-pointer hover:bg-amber-50 text-[10px] font-bold text-amber-700">➕ "' + esc(trUp(subjInput.value.trim())) + '" özel ders olarak kullan</div>';
        }
        if (!html) html = '<p class="text-center text-[10px] text-slate-400 py-3">Ders bulunamadı.</p>';
        subjDrop.innerHTML = html;
        subjDrop.classList.remove('hidden');
        // mousedown: blur'dan önce yakala
        subjDrop.querySelectorAll('.ps-subj-opt').forEach(function(opt){
            opt.addEventListener('mousedown', function(ev){ ev.preventDefault(); selectSubj(SUBJ_INDEX[parseInt(opt.dataset.i, 10)]); });
        });
        var cu = subjDrop.querySelector('.ps-subj-custom');
        if (cu) cu.addEventListener('mousedown', function(ev){ ev.preventDefault(); selectCustomSubj(subjInput.value.trim()); });
    }
    function hideSubjDrop(){ subjDrop.classList.add('hidden'); }
    function selectSubj(s){
        if (!s) return;
        selSubj = { id: s.id, name: s.name, cat: s.cat };
        topics = s.topics.map(function(t){ return { edu_topic_id: t.id, category: s.cat, subject: s.name, topic: t.topic_name }; });
        subjInput.value = s.name + ' — ' + s.cat;
        subjClear.classList.remove('hidden');
        hideSubjDrop();
        document.getElementById('psSearch').value = '';
        renderTopicList();
        document.getElementById('psSearch').focus();
    }
    function selectCustomSubj(name){
        var n = trUp(name);
        if (!n) return;
        selSubj = { id: null, name: n, cat: 'Diğer' };
        topics = [];
        subjInput.value = n + ' — ÖZEL';
        subjClear.classList.remove('hidden');
        hideSubjDrop();
        renderTopicList();
        document.getElementById('psSearch').focus();
    }
    subjInput.addEventListener('focus', function(){
        // Seçim varken tıklanınca yeni arama için temizle
        if (selSubj) { subjInput.value = ''; }
        loadTree().then ? loadTree().then(renderSubjDrop) : renderSubjDrop();
    });
    subjInput.addEventListener('input', function(){
        if (selSubj) { selSubj = null; topics = []; subjClear.classList.add('hidden'); renderTopicList(); }
        renderSubjDrop();
    });
    subjInput.addEventListener('blur', function(){
        setTimeout(function(){
            hideSubjDrop();
            // Boş bırakıldıysa mevcut seçimi geri yaz
            if (selSubj && subjInput.value.trim() === '') subjInput.value = selSubj.name + ' — ' + (selSubj.id ? selSubj.cat : 'ÖZEL');
        }, 150);
    });
    subjInput.addEventListener('keydown', function(e){
        if (e.key === 'Enter') {
            e.preventDefault();
            var q = trUp(subjInput.value.trim());
            if (!q) return;
            var exact = SUBJ_INDEX.find(function(s){ return trUp(s.name) === q; });
            var first = SUBJ_INDEX.find(function(s){ return trUp(s.name).indexOf(q) !== -1; });
            if (exact || first) selectSubj(exact || first); else selectCustomSubj(subjInput.value.trim());
        }
    });
    subjClear.addEventListener('click', function(){
        selSubj = null; topics = []; subjInput.value = '';
        subjClear.classList.add('hidden');
        renderTopicList();
        subjInput.focus();
    });
    function loadResources(){
        if (resP) return resP;
        resP = fetch(API + '?action=resources&per_page=200', {credentials:'same-origin'}).then(function(r){return r.json();}).then(function(j){
            if (!j.ok || !j.data.length) { resSel.innerHTML = '<option value="" disabled selected>Henüz kaynak yok</option>'; return; }
            var ic = {kitap:'📕', deneme:'📝', pdf:'📄', video:'🎬', diger:'📦'};
            resSel.innerHTML = '<option value="" disabled selected>Kaynak seçiniz...</option>' + j.data.map(function(res){
                return '<option value="'+res.id+'" data-title="'+esc(res.title)+'" data-type="'+esc(res.type||'')+'">'+(ic[res.type]||'📦')+' '+esc(res.title)+(res.type==='video'?' [VİDEO]':'')+' ('+(res.topic_count||0)+')</option>';
            }).join('');
        }).catch(function(){ resP = null; });
        return resP;
    }
    resSel.addEventListener('change', function(){
        resTopics = []; renderTopicList(true);
        var o = resSel.options[resSel.selectedIndex];
        fetch(API + '?action=resource_topics&resource_id=' + resSel.value, {credentials:'same-origin'}).then(function(r){return r.json();}).then(function(j){
            if (!j.ok) return;
            resTopics = j.data.map(function(t){ return { edu_topic_id: t.id, category: t.category_name, subject: t.lesson_name, topic: t.topic_name, resource_id: resSel.value, resource_title: o ? o.dataset.title : '', resource_type: o ? o.dataset.type : '' }; });
            renderTopicList();
        }).catch(function(){ renderTopicList(); });
    });

    // ── Palet: YOUTUBE — ortak kütüphane; ders seçilince konu konu video listesi ──
    var ytCat = document.getElementById('psYtCat'), ytSubj = document.getElementById('psYtSubj'), ytMine = document.getElementById('psYtMine');
    var ytTree = [], ytRows = [], ytBusy = false, ytErr = '', ytSeq = 0;
    var ytOpen = {};       // konu id -> açık/kapalı (elle değiştirilenler)
    var ytLast = null;     // hızlı eklenen son video {row, created, day, added}
    var ytPref = {};       // {cat, subj, mine}
    try { ytPref = JSON.parse(localStorage.getItem(YT_KEY) || '') || {}; } catch(e){}
    ytMine.checked = !!ytPref.mine;

    function ytToRow(v){ // kütüphane kaydı → palet satırı (drop yükü)
        return { yt_library_id: v.id, yt_duration: v.duration_sec || 0, edu_topic_id: v.topic_id, category: v.category_name, subject: v.lesson_name, topic: v.topic_name,
                 resource_id: null, resource_title: v.title, resource_type: 'video', channel: v.channel_title || '', maarif: v.is_maarif, playable: v.is_playable };
    }
    function ytFillSubj(){
        var c = ytTree.find(function(x){ return String(x.id) === ytCat.value; });
        ytSubj.innerHTML = window.ytOptions(c ? c.subjects : [], 'Ders...');
        ytSubj.disabled = !c;
    }
    function ytSavePref(){
        ytPref = { cat: ytCat.value || ytPref.cat, subj: ytSubj.value || ytPref.subj, mine: ytMine.checked };
        try { localStorage.setItem(YT_KEY, JSON.stringify(ytPref)); } catch(e){}
    }
    // Ağacı tazeler (YouTube sayfasından yeni video eklenmiş olabilir), son seçimi geri kurar
    function loadYtTree(){
        ytErr = ''; var seq = ++ytSeq;
        ytBusy = !ytRows.length;
        return window.ytGet({ action:'library_tree', scope: ytMine.checked ? 'mine' : 'system' }).then(function(j){
            if (seq !== ytSeq) return;
            if (!j.ok) throw new Error(j.error);
            ytTree = j.data;
            ytCat.innerHTML = window.ytOptions(ytTree, ytTree.length ? 'Alan...' : 'Video yok');
            ytCat.value = String(ytPref.cat || ''); if (ytCat.selectedIndex < 0) ytCat.value = '';
            ytFillSubj();
            ytSubj.value = String(ytPref.subj || ''); if (ytSubj.selectedIndex < 0) ytSubj.value = '';
            loadYtRows();
        }).catch(function(e){ if (seq === ytSeq) { ytBusy = false; ytErr = e.message || 'Bağlantı hatası.'; renderTopicList(); } });
    }
    function loadYtRows(){
        var seq = ++ytSeq;
        if (!ytSubj.value) { ytRows = []; ytBusy = false; renderTopicList(); return; }
        window.ytGet({ action:'library', subject_id: ytSubj.value, scope: ytMine.checked ? 'mine' : 'system' }).then(function(j){
            if (seq !== ytSeq) return;
            if (!j.ok) throw new Error(j.error);
            ytRows = j.data.map(ytToRow); ytBusy = false; renderTopicList();
        }).catch(function(e){ if (seq === ytSeq) { ytBusy = false; ytErr = e.message || 'Bağlantı hatası.'; renderTopicList(); } });
    }
    ytCat.addEventListener('change', function(){ ytFillSubj(); ytPref.subj = ''; ytRows = []; ytErr = ''; ytSavePref(); loadYtRows(); });
    ytSubj.addEventListener('change', function(){ ytRows = []; ytErr = ''; ytBusy = true; ytSavePref(); renderTopicList(); loadYtRows(); });
    ytMine.addEventListener('change', function(){ ytSavePref(); ytRows = []; loadYtTree(); renderTopicList(); });

    // Hızlı link: açıkken filtreler gizlenir (formun kendi alan/ders seçimi var)
    function ytQuickToggle(open){
        document.getElementById('psYtQuick').classList.toggle('hidden', !open);
        document.getElementById('psYtFilter').classList.toggle('hidden', open);
        document.getElementById('psYtMineWrap').classList.toggle('hidden', open);
        document.getElementById('psYtQuickBtn').textContent = open ? '✕ Kapat' : '＋ Hızlı link ekle';
        if (open) ytQuick.open(ytCat.value, ytSubj.value);
    }
    var ytQuick = window.ytQuickForm(document.getElementById('psYtQuick'), function(v, created){
        var noteEl = document.getElementById('psYtNote'), row = ytToRow(v);
        row.task_note = trUp(noteEl.value.trim()); noteEl.value = '';
        ytLast = { row: row, created: created, added: '' };
        ytPref.cat = v.category_id; ytPref.subj = v.subject_id; // liste eklenen dersi göstersin
        ytQuickToggle(false);
        document.getElementById('psSearch').value = '';
        loadYtTree();
        renderTopicList();
        document.getElementById('psTopicList').scrollTop = 0;
    });
    document.getElementById('psYtQuickBtn').addEventListener('click', function(){
        ytQuickToggle(document.getElementById('psYtQuick').classList.contains('hidden'));
    });

    function ytRowEl(t, given){
        var el = document.createElement('div'), dur = window.ytDur(t.yt_duration);
        el.draggable = true;
        el.className = 'ps-yt-row px-2 py-1.5 rounded-lg border border-slate-100 bg-white cursor-grab active:cursor-grabbing transition select-none hover:border-red-300 hover:bg-red-50/40';
        el.title = t.subject + ' › ' + t.topic + '\n' + t.resource_title + (t.playable ? '' : '\n⚠ Bu video site içinde oynatılamıyor.');
        el.innerHTML = '<p class="text-[10px] font-bold text-slate-700 leading-snug break-words line-clamp-2">' + esc(t.resource_title) + '</p>' +
            '<div class="flex items-center gap-1 mt-0.5 text-[9px] font-semibold text-slate-400">' +
                '<span class="truncate min-w-0">' + esc(t.channel) + '</span>' +
                (dur ? '<span class="shrink-0">' + (t.channel ? '· ' : '') + dur + '</span>' : '') +
                '<span class="ml-auto shrink-0 flex items-center gap-1">' +
                    (t.playable ? '' : '<span class="text-amber-600" title="Site içinde oynatılamıyor">⚠</span>') +
                    (t.maarif ? '<span class="font-black text-teal-700 bg-teal-50 border border-teal-100 rounded px-1">Maarif</span>' : '') +
                    (given[t.yt_library_id] ? '<span class="font-black text-emerald-600 bg-emerald-50 border border-emerald-100 rounded px-1">✓ verildi</span>' : '') +
                '</span></div>';
        el.addEventListener('dragstart', function(ev){
            ev.dataTransfer.setData('text/ps-topic', JSON.stringify(t));
            ev.dataTransfer.effectAllowed = 'copy';
        });
        return el;
    }
    // Hızlı eklenen video: sürüklenebilir satır + sürüklemeden güne ekleme
    function ytLastEl(given){
        var box = document.createElement('div'), today = '<?php echo date('Y-m-d'); ?>';
        if (!ytLast.day) ytLast.day = WEEK.indexOf(today) !== -1 ? today : WEEK[0];
        box.className = 'rounded-xl border-2 border-[#ec9731] bg-[#fdf3e7] p-1.5 space-y-1.5 mb-2';
        box.innerHTML = '<div class="flex items-center justify-between gap-1 px-0.5">' +
                '<span class="text-[9px] font-black text-[#d68625]">' + (ytLast.created ? '✓ Kütüphaneye eklendi' : '✓ Kütüphanede zaten vardı') + '</span>' +
                '<button type="button" class="ps-yt-close text-[10px] font-black text-slate-400 hover:text-red-500 px-1" title="Kapat">✕</button></div>' +
            '<div class="ps-yt-slot"></div>' +
            (ytLast.row.task_note ? '<p class="text-[9px] font-bold text-amber-700 px-0.5 break-words">📝 ' + esc(ytLast.row.task_note) + '</p>' : '') +
            '<div class="flex gap-1">' +
                '<select class="ps-yt-day flex-1 min-w-0 bg-white border border-slate-200 rounded-lg text-[10px] font-bold text-slate-700 p-1.5 outline-none">' + WEEK.map(function(d){
                    var dt = new Date(d + 'T12:00:00');
                    return '<option value="' + d + '"' + (d === ytLast.day ? ' selected' : '') + '>' + dt.getDate() + ' ' + esc(dt.toLocaleDateString('tr-TR', { weekday:'long' })) + '</option>';
                }).join('') + '</select>' +
                '<button type="button" class="ps-yt-add shrink-0 px-3 rounded-lg bg-[#ec9731] hover:bg-[#d68625] text-white text-[10px] font-black transition">Güne ekle</button></div>' +
            (ytLast.added ? '<p class="text-[9px] font-bold text-emerald-700 px-0.5">✓ ' + esc(ytLast.added) + '</p>' : '');
        box.querySelector('.ps-yt-slot').appendChild(ytRowEl(ytLast.row, given));
        box.querySelector('.ps-yt-close').addEventListener('click', function(){ ytLast = null; renderTopicList(); });
        var day = box.querySelector('.ps-yt-day');
        day.addEventListener('change', function(){ ytLast.day = day.value; });
        box.querySelector('.ps-yt-add').addEventListener('click', function(){
            ytLast.added = day.options[day.selectedIndex].text + ' gününe eklendi. Haftayı Kaydet ile onayla.';
            addFromPalette([ytLast.row], day.value, null);
        });
        return box;
    }
    function renderYtList(list, q){
        var given = {}, groups = [], last = null, top = list.scrollTop;
        YT_GIVEN.forEach(function(id){ given[id] = 1; });
        cards.forEach(function(c){ if (c.yt_library_id && !c.deleted) given[c.yt_library_id] = 1; });
        list.innerHTML = '';
        if (ytLast) list.appendChild(ytLastEl(given));
        var hint = function(html){ list.insertAdjacentHTML('beforeend', '<p class="ps-list-hint text-center text-[10px] text-slate-400 font-medium py-8">' + html + '</p>'); };
        if (ytErr)  { hint('⚠ ' + esc(ytErr)); return; }
        if (ytBusy) { hint('Yükleniyor...'); return; }
        if (!ytTree.length) {
            hint(ytMine.checked ? 'Henüz kendi eklediğin video yok.' : 'Kütüphanede henüz video yok.<br><a href="<?php echo BASE_URL; ?>/koc/youtube.php" class="font-bold text-red-600 underline">YouTube sayfasından</a> ya da<br><b>＋ Hızlı link ekle</b> ile ekle.');
            return;
        }
        if (!ytSubj.value) { hint('Alan ve ders seçince videolar<br>konu konu burada listelenir.<br><b>Videoyu ya da konu başlığını<br>güne sürükle.</b>'); return; }
        ytRows.forEach(function(t){
            if (q && trUp(t.topic).indexOf(q) === -1 && trUp(t.resource_title).indexOf(q) === -1 && trUp(t.channel).indexOf(q) === -1) return;
            if (!last || last.id !== t.edu_topic_id) groups.push(last = { id: t.edu_topic_id, name: t.topic, rows: [] });
            last.rows.push(t);
        });
        if (!groups.length) { hint(q ? 'Eşleşen video yok.' : 'Bu derste video yok.'); return; }
        groups.forEach(function(g){
            // Az video varsa ya da arama yapılıyorsa gruplar açık gelir
            var open = q ? true : (ytOpen[g.id] !== undefined ? ytOpen[g.id] : ytRows.length <= 15);
            var head = document.createElement('div');
            head.draggable = true;
            head.className = 'ps-yt-head flex items-center gap-1.5 px-2 py-1.5 rounded-lg bg-[#223488]/[0.07] hover:bg-[#223488]/[0.12] cursor-grab active:cursor-grabbing select-none transition';
            head.title = g.name + '\nTıkla: aç/kapat · Güne sürükle: ' + g.rows.length + ' videonun tümünü ekle';
            head.innerHTML = '<span class="text-[9px] text-[#223488]">' + (open ? '▾' : '▸') + '</span>' +
                '<span class="flex-1 min-w-0 truncate text-[10px] font-black text-[#223488]">' + esc(g.name) + '</span>' +
                '<span class="shrink-0 text-[9px] font-black text-[#223488] bg-white rounded px-1.5">' + g.rows.length + '</span>';
            head.addEventListener('click', function(){ if (!q) { ytOpen[g.id] = !open; renderTopicList(); } });
            head.addEventListener('dragstart', function(ev){
                ev.dataTransfer.setData('text/ps-topic', JSON.stringify({ yt_items: g.rows }));
                ev.dataTransfer.effectAllowed = 'copy';
            });
            list.appendChild(head);
            if (open) g.rows.forEach(function(t){ list.appendChild(ytRowEl(t, given)); });
        });
        list.scrollTop = top;
    }

    // ── Özel konu hapları (eski Manuel sekmesinin yerine, Görev Seç içinde) ──
    // Konu arama kutusuna yazılan metin eşleşmezse "＋ özel konu ekle" satırı çıkar.
    function addCustomPill(topicText){
        var t = trUp(topicText.trim());
        if (!t) return;
        pills.push({
            category: selSubj ? (selSubj.id ? selSubj.cat : 'Diğer') : 'Diğer',
            subject:  selSubj ? selSubj.name : '',
            topic:    t
        });
        document.getElementById('psSearch').value = '';
        renderTopicList();
    }

    // ── Palet: konu listesi render (sürüklenebilir satırlar) ──
    // STATS lazy okunur (modals.php window.eduTopicStats'ı bu dosyadan SONRA
    // tanımlayabilir; render anında okuyunca sıralama sorunu olmaz).
    document.getElementById('psSearch').addEventListener('input', function(){ renderTopicList(); });
    function renderTopicList(loading){
        var list = document.getElementById('psTopicList');
        var tab = activeTab();
        var q = trUp(document.getElementById('psSearch').value.trim());
        if (tab === 'youtube') { renderYtList(list, q); return; }
        // Görev Seç: müfredat konuları + özel haplar birlikte listelenir
        var rows = tab === 'mufredat' ? topics.concat(pills) : (tab === 'kaynak' ? resTopics : (tab === 'sepet' ? basket : []));
        list.innerHTML = '';
        if (loading) { list.innerHTML = '<p class="text-center text-[10px] text-slate-400 py-8">Yükleniyor...</p>'; return; }
        if (!rows.length && !(tab === 'mufredat' && q)) {
            list.innerHTML = '<p class="ps-list-hint text-center text-[10px] text-slate-400 font-medium py-8">' +
                (tab === 'mufredat' ? 'Ders yazınca/seçince<br>konular burada listelenir.<br><b>Konuyu güne sürükle.</b>' :
                 tab === 'kaynak' ? 'Kaynak seçince konuları<br>burada listelenir.' :
                 'Sepet boş.<br>Analiz sekmesinde konuların<br>yanındaki <b>＋</b> ile konu ekle.') + '</p>';
            return;
        }
        var STATS = window.eduTopicStats || {};
        rows.forEach(function(t){
            if (q && trUp(t.topic).indexOf(q) === -1 && trUp(t.subject).indexOf(q) === -1) return;
            var st = t.edu_topic_id ? STATS[t.edu_topic_id] : null;
            var badge = '';
            if (st && (st.soru || st.konu || st.video)) {
                var parts = []; if (st.soru) parts.push(st.soru+'s'); if (st.konu) parts.push(st.konu+'k'); if (st.video) parts.push(st.video+'v');
                badge = '<span class="shrink-0 text-[8px] font-bold text-emerald-600 bg-emerald-50 border border-emerald-100 rounded px-1">✓' + parts.join('·') + '</span>';
            }
            var isPill = (tab === 'mufredat' && !t.edu_topic_id); // özel (custom) hap
            var row = document.createElement('div');
            row.draggable = true;
            row.className = 'flex items-center justify-between gap-1.5 px-2 py-1.5 rounded-lg border cursor-grab active:cursor-grabbing transition select-none ' +
                (isPill ? 'border-amber-200 bg-amber-50/60 hover:border-amber-400'
                        : 'border-slate-100 bg-white hover:border-[#223488]/40 hover:bg-indigo-50/50');
            var label = (tab === 'sepet' && t.subject)
                ? '<span class="text-[8px] font-black text-slate-400 shrink-0">' + esc(t.subject) + ' ›</span> ' + esc(t.topic || '')
                : esc(t.topic || t.subject);
            row.innerHTML = '<span class="text-[10px] font-bold ' + (isPill ? 'text-amber-800' : 'text-slate-700') + ' truncate">' +
                (t.resource_type === 'video' ? '🎬 ' : (isPill ? '✏️ ' : '⠿ ')) + label + '</span>' + badge +
                (tab === 'sepet' || isPill ? '<button type="button" class="ps-row-del shrink-0 text-[10px] font-black text-slate-300 hover:text-red-500 transition px-1" title="' + (isPill ? 'Hapı sil' : 'Sepetten çıkar') + '">✕</button>' : '');
            row.title = (t.subject ? t.subject + ' › ' : '') + (t.topic || '') + (isPill ? ' (özel — müfredata bağlı değil)' : '');
            row.addEventListener('dragstart', function(ev){
                var payload = (tab === 'sepet') ? Object.assign({ fromBasket: true }, t) : t;
                ev.dataTransfer.setData('text/ps-topic', JSON.stringify(payload));
                ev.dataTransfer.effectAllowed = 'copy';
            });
            var del = row.querySelector('.ps-row-del');
            if (del) del.addEventListener('click', function(ev){
                ev.stopPropagation();
                if (tab === 'sepet') { window.psBasketRemove(t.edu_topic_id); }
                else { var ix = pills.indexOf(t); if (ix !== -1) { pills.splice(ix, 1); renderTopicList(); } }
            });
            list.appendChild(row);
        });

        // Görev Seç: yazılan konu hiçbir müfredat konusuyla TAM eşleşmiyorsa
        // "özel konu olarak ekle" satırı göster (eski Manuel'in yerine geçer)
        if (tab === 'mufredat' && q) {
            var exactTopic = topics.concat(pills).some(function(t){ return trUp(t.topic || '') === q; });
            if (!exactTopic) {
                var addRow = document.createElement('div');
                addRow.className = 'px-2 py-2 rounded-lg border border-dashed border-amber-300 bg-amber-50/40 text-[10px] font-bold text-amber-700 cursor-pointer hover:bg-amber-50 transition text-center';
                addRow.innerHTML = '➕ "' + esc(q) + '" özel konu olarak ekle' + (selSubj ? ' <span class="text-[8px] text-amber-500">(' + esc(selSubj.name) + ')</span>' : '');
                addRow.addEventListener('click', function(){ addCustomPill(q); });
                list.appendChild(addRow);
            }
        }
    }

    // ── Haftayı Kaydet: tüm diff tek istekte, tek transaction ──
    window.psSaveWeek = function(){
        var d = diff();
        var total = d.news.length + Object.keys(d.mods).length + d.dels.length;
        if (!total) return;
        var btn = document.getElementById('psSaveBtn');
        btn.disabled = true; var old = btn.innerHTML; btn.innerHTML = '⏳ Kaydediliyor...';
        var ops = {
            create: d.news.map(function(c){ return { date:c.date, amount:c.amount, action_type:c.action_type, time_note:c.time_note, task_note:c.task_note, edu_topic_id:c.edu_topic_id, custom_subject:c.custom_subject, custom_topic:c.custom_topic, resource_id:c.resource_id, yt_library_id:c.yt_library_id || null, resource_title:c.resource_title, item_order:c.item_order }; }),
            update: Object.keys(d.mods).map(function(id){
                var c = cards.find(function(x){ return x.id == id; }), ch = d.mods[id];
                // Yalnız gün/sıra değiştiyse konum gönderilir: öğrencinin bu arada girdikleri ezilmez
                if (Object.keys(ch).every(function(f){ return f === 'date' || f === 'item_order'; }))
                    return { id: parseInt(id,10), date:c.date, item_order:ch.item_order };
                return { id: parseInt(id,10), date:c.date, amount:ch.amount, item_order:ch.item_order, action_type:c.action_type, time_note:c.time_note, task_note:c.task_note, edu_topic_id:c.edu_topic_id, custom_subject:c.custom_subject, custom_topic:c.custom_topic, resource_id:c.resource_id, yt_library_id:c.yt_library_id || null, resource_title:c.resource_title };
            }),
            delete: d.dels
        };
        fetch(window.location.href, {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
            body: new URLSearchParams({ ajax: 'plan_apply', ops: JSON.stringify(ops) })
        })
        .then(function(r){ return r.text(); })
        .then(function(t){
            var j; try { j = JSON.parse(t); } catch(e){ throw new Error('Sunucu yanıtı okunamadı — bağlantıyı kontrol edin (taslağın yerelde güvende).'); }
            if (!j.ok) throw new Error(j.error || 'Kaydedilemedi');
            clearTimeout(draftTimer); draftTimer = null;
            localStorage.removeItem(DRAFT_KEY);
            btn.innerHTML = '✅ Kaydedildi (' + (j.created + j.updated + j.deleted) + ')';
            // Reload sonrası masaüstünde stüdyo Program sekmesinde otomatik açılır.
            setTimeout(function(){ window.location.reload(); }, 500);
        })
        .catch(function(err){
            btn.disabled = false; btn.innerHTML = old;
            setStatus('⚠ ' + (err.message || 'Kayıt hatası — taslak yerelde güvende'), 'bg-red-500/40');
        });
    };

    // ════════════════════════════════════════════════════════════════════
    // 🧰 ARAÇLAR: geçen haftayı kopyala / şablonlar / çoklu öğrenciye uygula
    // ════════════════════════════════════════════════════════════════════
    function toolPost(data){
        return fetch(window.location.href, {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
            body: new URLSearchParams(data)
        }).then(function(r){ return r.json(); });
    }
    function closeToolsMenu(){ var m = document.getElementById('psToolsMenu'); if (m) m.classList.add('hidden'); }

    // Getirilen kalemleri (day_offset'li) bu haftanın TASLAĞINA yeni kart olarak ekle
    function addItemsAsCards(items){
        var n = 0;
        (items || []).forEach(function(it){
            var off = parseInt(it.day_offset, 10);
            if (!(off >= 0 && off < WEEK.length)) return;
            placeCard({
                uid: 'n'+(uidSeq++), id: null, date: WEEK[off],
                category: it.category || 'Diğer', subject: it.subject || '', topic: it.topic || '',
                edu_topic_id: it.edu_topic_id || null,
                custom_subject: it.custom_subject || it.subject || '', custom_topic: it.custom_topic || it.topic || '',
                resource_id: it.resource_id || null, yt_library_id: it.yt_library_id || null, resource_title: it.resource_title || '', resource_type: it.resource_type || '',
                action_type: it.action_type || 'soru', amount: parseInt(it.amount, 10) || 1,
                time_note: it.time_note || '', task_note: it.task_note || '',
                status: 'bekliyor', deleted: false
            }, WEEK[off], null);
            n++;
        });
        if (n) renderBoard();
        return n;
    }

    // 📋 Geçen haftayı kopyala → taslağa ekler (Haftayı Kaydet ile onaylanır)
    window.psToolCopyPrevWeek = function(){
        closeToolsMenu();
        var d = new Date(WEEK[0] + 'T12:00:00'); d.setDate(d.getDate() - 7);
        var ws = d.toISOString().slice(0, 10);
        toolPost({ ajax: 'plan_fetch_week', week_start: ws }).then(function(j){
            if (!j.ok) { alert(j.error || 'Hafta okunamadı.'); return; }
            if (!j.items.length) { alert('Geçen hafta boş — kopyalanacak görev yok.'); return; }
            if (!confirm('Geçen haftadan ' + j.items.length + ' görev bu haftanın taslağına eklenecek (durumlar "bekliyor" olarak sıfırlanır). Devam?')) return;
            var n = addItemsAsCards(j.items);
            setStatus('✓ ' + n + ' görev taslağa eklendi — Haftayı Kaydet ile onayla', 'bg-white/10');
        }).catch(function(){ alert('Bağlantı hatası.'); });
    };

    // 💾 Bu haftayı şablon olarak kaydet
    window.psToolSaveTemplate = function(){
        closeToolsMenu();
        var live = liveSorted();
        if (!live.length) { alert('Bu hafta boş — şablona kaydedilecek görev yok.'); return; }
        var name = prompt('Şablon adı:', 'Haftalık Plan');
        if (!name || !name.trim()) return;
        var items = live.map(function(c){
            return { day_offset: WEEK.indexOf(c.date), category: c.category, subject: c.subject, topic: c.topic,
                edu_topic_id: c.edu_topic_id, custom_subject: c.custom_subject || c.subject, custom_topic: c.custom_topic || c.topic,
                resource_id: c.resource_id, yt_library_id: c.yt_library_id || null, resource_title: c.resource_title, resource_type: c.resource_type,
                action_type: c.action_type, amount: c.amount, time_note: c.time_note, task_note: c.task_note };
        });
        toolPost({ ajax: 'tpl_save', name: name.trim(), items: JSON.stringify(items) }).then(function(j){
            alert(j.ok ? '✅ "' + name.trim() + '" şablonu kaydedildi (' + j.items_count + ' görev).' : (j.error || 'Kaydedilemedi.'));
        }).catch(function(){ alert('Bağlantı hatası.'); });
    };

    // 📂 Şablon listesi (menü içinde) — uygula / sil
    window.psToolShowTemplates = function(){
        var box = document.getElementById('psTplList');
        if (!box) return;
        box.classList.toggle('hidden');
        if (box.classList.contains('hidden')) return;
        box.innerHTML = '<p class="text-center text-[10px] text-slate-400 py-2">Yükleniyor...</p>';
        toolPost({ ajax: 'tpl_list' }).then(function(j){
            if (!j.ok) { box.innerHTML = '<p class="text-center text-[10px] text-red-400 py-2">' + esc(j.error || 'Hata') + '</p>'; return; }
            if (!j.templates.length) { box.innerHTML = '<p class="text-center text-[10px] text-slate-400 py-2">Henüz şablon yok.<br>Önce "Haftayı şablon olarak kaydet".</p>'; return; }
            box.innerHTML = j.templates.map(function(t){
                return '<div class="flex items-center gap-1 rounded-lg hover:bg-indigo-50 transition">' +
                    '<button type="button" data-tpl="' + t.id + '" class="ps-tpl-apply flex-1 text-left px-3 py-2 text-[11px] font-bold text-slate-700 truncate">📂 ' + esc(t.name) + ' <span class="text-[9px] text-slate-400 font-semibold">(' + t.items_count + ' görev · ' + t.d + ')</span></button>' +
                    '<button type="button" data-tpl="' + t.id + '" class="ps-tpl-del shrink-0 px-2 py-2 text-[10px] font-black text-slate-300 hover:text-red-500 transition" title="Şablonu sil">✕</button></div>';
            }).join('');
            box.querySelectorAll('.ps-tpl-apply').forEach(function(b){
                b.addEventListener('click', function(){
                    toolPost({ ajax: 'tpl_get', id: b.dataset.tpl }).then(function(g){
                        if (!g.ok) { alert(g.error || 'Şablon okunamadı.'); return; }
                        closeToolsMenu();
                        var n = addItemsAsCards(g.items);
                        setStatus('✓ Şablondan ' + n + ' görev taslağa eklendi — Haftayı Kaydet ile onayla', 'bg-white/10');
                    });
                });
            });
            box.querySelectorAll('.ps-tpl-del').forEach(function(b){
                b.addEventListener('click', function(ev){
                    ev.stopPropagation();
                    if (!confirm('Şablon silinsin mi?')) return;
                    toolPost({ ajax: 'tpl_delete', id: b.dataset.tpl }).then(function(){
                        box.classList.add('hidden');      // kapat...
                        window.psToolShowTemplates();     // ...ve yeniden yükleyerek aç
                    });
                });
            });
        });
    };

    // 👥 Bu haftayı başka öğrencilere uygula
    window.psToolMultiApply = function(){
        closeToolsMenu();
        var live = liveSorted();
        if (!live.length) { alert('Bu hafta boş — uygulanacak görev yok.'); return; }
        if (!PS_STUDENTS.length) { alert('Uygulanacak başka öğrenci yok.'); return; }
        document.getElementById('psMultiCount').textContent = live.length;
        document.getElementById('psMultiList').innerHTML = PS_STUDENTS.map(function(s){
            return '<label class="flex items-center gap-2.5 px-2 py-1.5 rounded-lg hover:bg-slate-50 cursor-pointer">' +
                '<input type="checkbox" class="ps-multi-stu w-4 h-4 accent-[#223488]" value="' + s.id + '">' +
                '<span class="text-xs font-bold text-slate-700">' + esc(s.name) + '</span></label>';
        }).join('');
        // Etiket çipleri (S6): tıkla → üyeleri işaretle/kaldır
        var tagBox = document.getElementById('psMultiTags');
        if (PS_TAGS.length) {
            tagBox.classList.remove('hidden');
            tagBox.innerHTML = PS_TAGS.map(function(t, i){
                return '<button type="button" class="ps-tag-chip text-[10px] font-black px-2.5 py-1 rounded-full border transition" ' +
                    'data-i="' + i + '" data-on="0" ' +
                    'style="border-color:' + esc(t.color) + ';color:' + esc(t.color) + '">' +
                    esc(t.name) + ' (' + t.members.length + ')</button>';
            }).join('');
            tagBox.querySelectorAll('.ps-tag-chip').forEach(function(chip){
                chip.addEventListener('click', function(){
                    var t = PS_TAGS[parseInt(chip.dataset.i, 10)];
                    var on = chip.dataset.on !== '1';
                    chip.dataset.on = on ? '1' : '0';
                    chip.style.background = on ? t.color : '';
                    chip.style.color = on ? '#fff' : t.color;
                    document.querySelectorAll('.ps-multi-stu').forEach(function(cb){
                        if (t.members.indexOf(parseInt(cb.value, 10)) !== -1) cb.checked = on;
                    });
                });
            });
        } else {
            tagBox.classList.add('hidden');
        }
        var m = document.getElementById('psMultiModal');
        m.classList.remove('hidden'); m.classList.add('flex');
    };
    window.psMultiClose = function(){
        var m = document.getElementById('psMultiModal');
        m.classList.add('hidden'); m.classList.remove('flex');
    };
    window.psMultiConfirm = function(){
        var picked = Array.prototype.slice.call(document.querySelectorAll('.ps-multi-stu:checked')).map(function(el){ return parseInt(el.value, 10); });
        if (!picked.length) { alert('En az bir öğrenci seç.'); return; }
        var live = liveSorted();
        var items = live.map(function(c){
            return { date: c.date, action_type: c.action_type, amount: c.amount,
                edu_topic_id: c.edu_topic_id, custom_subject: c.custom_subject || c.subject, custom_topic: c.custom_topic || c.topic,
                resource_id: c.resource_id, yt_library_id: c.yt_library_id || null, resource_title: c.resource_title,
                time_note: c.time_note, task_note: c.task_note };
        });
        if (!confirm(picked.length + ' öğrenciye toplam ' + (items.length * picked.length) + ' görev eklenecek. Bu işlem doğrudan kaydedilir. Devam?')) return;
        var btn = document.getElementById('psMultiGo');
        btn.disabled = true; btn.textContent = '⏳ Uygulanıyor...';
        toolPost({ ajax: 'plan_apply_multi', students: JSON.stringify(picked), items: JSON.stringify(items) }).then(function(j){
            btn.disabled = false; btn.textContent = 'Uygula';
            if (!j.ok) { alert(j.error || 'Uygulanamadı.'); return; }
            window.psMultiClose();
            alert('✅ ' + j.students + ' öğrenciye ' + j.created + ' görev eklendi.' + (j.skipped ? ' (' + j.skipped + ' geçersiz kalem atlandı)' : ''));
        }).catch(function(){ btn.disabled = false; btn.textContent = 'Uygula'; alert('Bağlantı hatası.'); });
    };

    // Not okununca (koc/ogrenci_notu.php) kart rozeti sakinleşir
    document.addEventListener('studentNoteRead', function(ev){
        var id = ev.detail.id;
        cards.forEach(function(c){ if (c.id == id) Object.assign(c, ev.detail.note); });
        if (original[id]) Object.assign(original[id], ev.detail.note);
        if (built) renderBoard();
    });

    // Çevrimiçi/çevrimdışı durum yansıması
    window.addEventListener('offline', function(){ setStatus('⚠ Çevrimdışı — taslak yerelde güvende', 'bg-amber-500/40'); });
    window.addEventListener('online',  function(){ setStatus('✓ Bağlantı geri geldi — taslak hazır', 'bg-white/10'); });
})();
</script>
