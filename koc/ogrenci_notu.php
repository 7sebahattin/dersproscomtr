<?php
/**
 * koc/ogrenci_notu.php — ÖĞRENCİ NOTU penceresi
 *
 * Öğrencinin görev kartına bıraktığı notu gösterir, açılınca okundu işaretler ve
 * eksik kalan kısmı aynı ders/konuyla tek tıkta yeni görev olarak ekler.
 * koc_paneli.php bir kez include eder; hem Planlama Stüdyosu (koc/planlayici.php)
 * hem mobil tablo (koc/program.php) window.openStudentNote(gorev) ile açar.
 *
 * Not metni öğrenciden gelir (güvenilmez): ekrana YALNIZCA textContent/value ile yazılır.
 */
if (empty($sid) || empty($selected_student)) return;
?>
<style>
.stu-note-btn{ display:block; width:100%; text-align:center; font-weight:900; letter-spacing:.02em; line-height:1.2; padding-left:6px; padding-right:6px; border-radius:8px; border:1px solid #cbd5e1; background:#f1f5f9; color:#475569; transition:background-color .15s; }
.stu-note-btn:hover{ background:#e2e8f0; }
.stu-note-btn.is-unread{ background:#dc2626; border-color:#b91c1c; color:#fff; animation:stuNotePulse 1.5s ease-in-out infinite; }
.stu-note-btn.is-unread:hover{ background:#b91c1c; }
.stu-note-ring{ outline:3px solid #dc2626; outline-offset:-1px; }
@keyframes stuNotePulse{ 0%,100%{ box-shadow:0 0 0 0 rgba(220,38,38,.55); } 50%{ box-shadow:0 0 0 5px rgba(220,38,38,0); } }
@media (prefers-reduced-motion: reduce){ .stu-note-btn.is-unread{ animation:none; } }
</style>

<div id="stuNoteModal" class="hidden fixed inset-0 z-[9999] items-center justify-center bg-slate-900/60 backdrop-blur-sm p-4" role="dialog" aria-modal="true" aria-labelledby="stuNoteLesson">
    <div class="bg-white rounded-2xl w-full max-w-md shadow-2xl overflow-hidden flex flex-col max-h-[92vh]">
        <div class="bg-[#223488] px-5 py-4 flex items-start justify-between gap-3 flex-shrink-0">
            <div class="min-w-0">
                <p class="text-[10px] font-black text-[#ec9731] uppercase tracking-wider">💬 Öğrenci Notu</p>
                <h3 id="stuNoteLesson" class="font-bold text-white text-base leading-tight break-words"></h3>
                <p id="stuNoteTopic" class="text-xs font-semibold text-white/80 break-words"></p>
            </div>
            <button type="button" id="stuNoteClose" aria-label="Kapat" class="text-white/60 hover:text-white rounded-full w-8 h-8 flex items-center justify-center transition flex-shrink-0">✕</button>
        </div>

        <div class="p-5 overflow-y-auto custom-scrollbar">
            <div class="bg-amber-50 border-l-4 border-[#ec9731] rounded-lg p-3">
                <p id="stuNoteText" class="text-sm font-semibold text-slate-800 whitespace-pre-wrap break-words"></p>
                <p id="stuNoteAt" class="text-[10px] font-bold text-slate-500 mt-2"></p>
            </div>

            <div class="grid grid-cols-5 gap-1.5 mt-3 text-center">
                <?php foreach (['target' => ['Hedef', 'text-[#223488]'], 'done' => ['Yapılan', 'text-slate-800'], 'correct' => ['Doğru', 'text-green-600'], 'wrong' => ['Yanlış', 'text-red-600'], 'remaining' => ['Kalan', 'text-[#d68625]']] as $snKey => $snMeta): ?>
                <div class="bg-slate-50 border border-slate-200 rounded-lg py-2">
                    <p class="text-[9px] font-bold text-slate-500 uppercase"><?php echo $snMeta[0]; ?></p>
                    <p data-sn="<?php echo $snKey; ?>" class="text-base font-black <?php echo $snMeta[1]; ?>"></p>
                </div>
                <?php endforeach; ?>
            </div>

            <form id="stuNoteForm" class="mt-4 pt-4 border-t border-slate-200 space-y-2.5">
                <div>
                    <p class="text-sm font-black text-[#223488]">➕ Eksik kalanı görev olarak ekle</p>
                    <p class="text-[11px] text-slate-500">Aynı ders ve konu kullanılır.</p>
                </div>
                <div class="grid grid-cols-2 gap-2">
                    <label class="block text-[10px] font-bold text-slate-500 uppercase col-span-2">Tarih
                        <input type="date" id="stuNoteDate" required class="mt-0.5 w-full bg-white border border-slate-300 rounded-lg text-sm font-bold text-slate-800 px-2.5 py-2 outline-none focus:border-[#223488]">
                    </label>
                    <label class="block text-[10px] font-bold text-slate-500 uppercase">Tür
                        <select id="stuNoteType" class="mt-0.5 w-full bg-white border border-slate-300 rounded-lg text-sm font-bold text-slate-800 px-2.5 py-2 outline-none focus:border-[#223488] disabled:bg-slate-100"></select>
                    </label>
                    <label class="block text-[10px] font-bold text-slate-500 uppercase"><span id="stuNoteUnit"></span>
                        <input type="number" id="stuNoteAmount" min="1" max="9999" step="1" required class="mt-0.5 w-full bg-white border border-slate-300 rounded-lg text-sm font-bold text-slate-800 px-2.5 py-2 outline-none focus:border-[#ec9731] disabled:bg-slate-100">
                    </label>
                </div>
                <label class="block text-[10px] font-bold text-slate-500 uppercase">Görev notu
                    <input type="text" id="stuNoteTaskNote" maxlength="255" class="mt-0.5 w-full bg-white border border-slate-300 rounded-lg text-sm font-medium text-slate-800 px-2.5 py-2 outline-none focus:border-[#223488]">
                </label>
                <p id="stuNoteMsg" role="status" class="hidden text-xs font-bold rounded-lg px-3 py-2"></p>
                <button type="submit" id="stuNoteAdd" class="w-full py-3 rounded-xl font-black text-white bg-[#ec9731] hover:bg-[#d68625] disabled:opacity-50 disabled:cursor-not-allowed transition text-sm">Görev Olarak Ekle</button>
            </form>
        </div>
    </div>
</div>

<script>
(function () {
    'use strict';
    var TODAY = <?php echo json_encode($today_date); ?>;
    var WEEK  = <?php echo json_encode(array_values($week_dates)); ?>;
    var $ = function(id){ return document.getElementById(id); };
    var modal = $('stuNoteModal'), form = $('stuNoteForm');
    var task = null;    // açık görev
    var dirty = false;  // öğretmen formu elle değiştirdi mi
    var busy = false;   // çift tıklama koruması

    function post(data){
        return fetch(window.location.href, {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
            body: new URLSearchParams(data)
        }).then(function(r){ return r.json(); });
    }
    function num(v){ return (v === null || v === undefined || v === '') ? null : (parseInt(v, 10) || 0); }
    function nextDay(ymd){ // UTC ile hesaplanır: saat dilimi günü kaydırmasın
        var d = new Date(ymd + 'T00:00:00Z'); d.setUTCDate(d.getUTCDate() + 1);
        return d.toISOString().slice(0, 10);
    }
    function dayLabel(ymd){
        return new Date(ymd + 'T00:00:00Z').toLocaleDateString('tr-TR', { timeZone:'UTC', day:'numeric', month:'long', year:'numeric', weekday:'long' });
    }
    function message(txt, ok){
        var el = $('stuNoteMsg');
        el.textContent = txt;
        el.className = (txt ? '' : 'hidden ') + 'text-xs font-bold rounded-lg px-3 py-2 ' + (ok ? 'bg-emerald-50 text-emerald-700' : 'bg-red-50 text-red-600');
    }
    function syncUnit(){ $('stuNoteUnit').textContent = { soru:'Soru sayısı', konu:'Dakika', video:'Video' }[$('stuNoteType').value] || 'Miktar'; }

    function render(){
        var isVideo = task.action_type === 'video';
        var amount = num(task.amount) || 0;
        var target = num(task.target_amount); if (target === null) target = amount;
        var done   = task.status === 'bekliyor' ? 0 : amount;
        var remaining = Math.max(0, target - done);
        var note = String(task.student_note || '');

        // Planlayıcı kartı subject/topic, tablo kartı ham DB alanlarını gönderir
        $('stuNoteLesson').textContent = task.subject || task.edu_subject_name || (task.topic_name ? task.subject_name : task.custom_subject) || '-';
        $('stuNoteTopic').textContent  = task.topic || task.edu_topic_name || task.topic_name || task.custom_topic || '';
        $('stuNoteText').textContent   = note.trim() ? note : 'Öğrenci bu notu kaldırmış.';
        var at = String(task.student_note_at || '').match(/^(\d{4})-(\d{2})-(\d{2})[ T](\d{2}:\d{2})/);
        $('stuNoteAt').textContent = at ? '🕒 ' + at[3] + '.' + at[2] + '.' + at[1] + ' ' + at[4] : '';
        var vals = { target:target, done:done, correct:num(task.correct_count), wrong:num(task.wrong_count), remaining:remaining };
        modal.querySelectorAll('[data-sn]').forEach(function(el){
            var v = vals[el.dataset.sn]; el.textContent = v === null ? '–' : v;
        });

        if (dirty || busy) return; // öğretmenin yazdığını ezme
        var base = String(task.date) > TODAY ? String(task.date) : TODAY;
        $('stuNoteDate').min = TODAY;
        $('stuNoteDate').value = nextDay(base);
        var sel = $('stuNoteType');
        sel.innerHTML = isVideo ? '<option value="video">🎬 Video</option>' : '<option value="soru">❓ Soru</option><option value="konu">📖 Konu</option>';
        sel.value = isVideo ? 'video' : (task.action_type === 'konu' ? 'konu' : 'soru');
        sel.disabled = isVideo;
        $('stuNoteAmount').disabled = isVideo;
        $('stuNoteAmount').value = isVideo ? 1 : Math.min(9999, Math.max(1, remaining || target));
        $('stuNoteTaskNote').value = Array.from(note.replace(/\s+/g, ' ').trim()).slice(0, 255).join('');
        syncUnit();
    }

    function close(){
        if (busy) return;
        modal.classList.add('hidden'); modal.classList.remove('flex');
        task = null;
    }

    // Her iki görünümün tek giriş noktası
    window.openStudentNote = function(t){
        if (!t || !t.id || busy) return;
        task = Object.assign({}, t); dirty = false;
        message('', true);
        render();
        modal.classList.remove('hidden'); modal.classList.add('flex');
        $('stuNoteClose').focus();

        var id = task.id;
        post({ ajax:'student_note_read', schedule_id:id }).then(function(j){
            if (!j || !j.ok) return;
            // Öğrenci bu arada notu/sonucu değiştirdiyse güncel hali gösterilir
            if (task && task.id === id) { Object.assign(task, j.item); render(); }
            document.dispatchEvent(new CustomEvent('studentNoteRead', { detail: { id:id, note: {
                student_note: j.item.student_note || '', student_note_at: j.item.student_note_at, student_note_read_at: j.item.student_note_read_at
            } } }));
        }).catch(function(){ /* okundu işareti yazılamadı: rozet uyarı olarak kalır */ });
    };

    // Tablo kartındaki (koc/program.php) rozeti sakinleştir
    document.addEventListener('studentNoteRead', function(ev){
        document.querySelectorAll('.task-card[data-id="' + parseInt(ev.detail.id, 10) + '"]').forEach(function(card){
            try { card.dataset.item = JSON.stringify(Object.assign(JSON.parse(card.dataset.item), ev.detail.note)); } catch(e){}
            card.classList.remove('stu-note-ring');
            var b = card.querySelector('.stu-note-btn');
            if (b) { b.classList.remove('is-unread'); if (!ev.detail.note.student_note.trim()) b.remove(); }
        });
    });

    $('stuNoteClose').addEventListener('click', close);
    modal.addEventListener('mousedown', function(ev){ if (ev.target === modal) close(); });
    document.addEventListener('keydown', function(ev){ if (ev.key === 'Escape' && task) close(); });
    form.addEventListener('input', function(){ dirty = true; });
    $('stuNoteType').addEventListener('change', syncUnit);

    form.addEventListener('submit', function(ev){
        ev.preventDefault();
        if (busy || !task) return;
        busy = true;
        var btn = $('stuNoteAdd');
        btn.disabled = true; btn.textContent = '⏳ Ekleniyor...';
        message('', true);
        post({
            ajax: 'task_from_note', schedule_id: task.id, date: $('stuNoteDate').value,
            action_type: $('stuNoteType').value, amount: $('stuNoteAmount').value, task_note: $('stuNoteTaskNote').value
        }).then(function(j){
            if (!j || !j.ok) throw new Error((j && j.error) || 'Görev eklenemedi.');
            // Kaydedilmemiş planlayıcı taslağı yenilemede kaybolmasın
            if (typeof window.psFlushDraft === 'function') window.psFlushDraft();
            btn.textContent = '✅ Eklendi';
            var outside = WEEK.indexOf(j.date) === -1;
            message('✅ Görev ' + dayLabel(j.date) + ' gününe eklendi.' + (outside ? ' Bu gün, ekrandaki haftanın dışında.' : ''), true);
            setTimeout(function(){
                if (typeof window.psFlushDraft === 'function') window.psFlushDraft();
                window.location.reload();
            }, outside ? 3000 : 700);
        }).catch(function(err){
            busy = false;
            btn.disabled = false; btn.textContent = 'Görev Olarak Ekle';
            message('⚠ ' + (err instanceof SyntaxError || err instanceof TypeError ? 'Bağlantı hatası — eklenip eklenmediğini kontrol edin.' : err.message), false);
        });
    });
})();
</script>
