<div id="addModalV3" class="fixed inset-0 z-[9999] flex items-center justify-center bg-[#223488]/20 backdrop-blur-sm p-4 hidden">
    <div class="bg-white rounded-3xl w-full max-w-lg shadow-2xl shadow-[#223488]/20 overflow-hidden relative transform transition-all scale-100 border border-slate-100 flex flex-col max-h-[90vh]">
        
        <div class="relative bg-gradient-to-r from-[#223488] to-[#314595] p-5 flex justify-between items-center text-white flex-shrink-0">
            <div class="absolute left-0 top-0 h-full w-1.5 bg-[#ec9731]"></div>
            <h3 class="font-black text-lg tracking-wide pl-2" id="modalTitleV3">GÖREV EKLE</h3>
            <button type="button" onclick="closeModalV3()" class="bg-white/10 hover:bg-white/20 text-white rounded-full p-1.5 transition duration-200">
                <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                </svg>
            </button>
        </div>

        <div class="overflow-y-auto custom-scrollbar flex-grow p-6">
            <form method="POST" id="scheduleFormV3">
                <!-- Enter'ın varsayılan düğmesi (display:none olursa tarayıcı atlar): yoksa tarayıcı ilk submit olan "Sil"e basar ve görevi siler -->
                <button type="submit" class="sr-only" tabindex="-1" aria-hidden="true" onclick="event.preventDefault(); document.getElementById('saveBtnV3').click();"></button>
                <input type="hidden" name="save_schedule" value="1">
                <input type="hidden" name="schedule_id" id="scheduleIdV3">
                <input type="hidden" name="date" id="modalDateV3">

                <!-- ═══ YENİ İKİ KATMANLI KONU SEÇİCİ (Müfredattan / Kaynaktan / Manuel) ═══
                     #eduSelectorBlock: Toplu Görev modalı açılınca bu blok DOM'da oraya
                     taşınır, kapanınca buraya geri döner. Böylece aynı seçici (ve tüm JS
                     bağları) iki modalda da çalışır; kod kopyalanmaz, ID çakışması olmaz. -->
                <div id="eduSelectorBlock">
                <input type="hidden" name="edu_topic_id" id="eduTopicIdV3">
                <!-- Seçilen konunun okunur adları (görünürlük + eski uyumluluk için) -->
                <input type="hidden" name="custom_subject" id="customSubjectV3">
                <input type="hidden" name="custom_topic"   id="customTopicV3">
                <!-- Kaynaktan seçildiyse kaynak adı (kartta kırmızı rozet olarak gösterilir) -->
                <input type="hidden" name="resource_title" id="resourceTitleV3">
                <!-- Kaynak bağı: video URL/tipi render'da bu id üzerinden canlı gelir -->
                <input type="hidden" name="resource_id" id="resourceIdV3">
                <!-- YouTube kütüphanesinden seçilen video (yt_library.id) -->
                <input type="hidden" name="yt_library_id" id="ytLibraryIdV3">
                <!-- Video görev türü (video kaynak seçilince JS işaretler) -->
                <input type="radio" name="action_type" value="video" id="videoRadioV3" class="sr-only" tabindex="-1">

                <!-- 4 sekme: dar ekranda ikon üstte, ad altta (taşma olmasın) -->
                <div class="flex bg-slate-100 p-1 rounded-xl mb-4 border border-slate-200 text-[9px] sm:text-[11px] font-bold leading-tight">
                    <button type="button" data-etab="mufredat" class="edu-tab flex-1 py-2 sm:py-2.5 rounded-lg whitespace-nowrap bg-[#ec9731] text-white shadow-sm transition"><span class="block sm:inline text-sm sm:text-[11px]">📚</span> MÜFREDATTAN</button>
                    <button type="button" data-etab="kaynak"   class="edu-tab flex-1 py-2 sm:py-2.5 rounded-lg whitespace-nowrap text-slate-500 hover:text-[#223488] transition"><span class="block sm:inline text-sm sm:text-[11px]">🔗</span> KAYNAKTAN</button>
                    <button type="button" data-etab="youtube"  class="edu-tab flex-1 py-2 sm:py-2.5 rounded-lg whitespace-nowrap text-slate-500 hover:text-[#223488] transition"><img src="<?php echo BASE_URL; ?>/assets/images/youtube.svg" alt="" class="block mx-auto sm:inline sm:mx-0 w-[18px] h-[18px] sm:align-[-4px]"> YOUTUBE</button>
                    <button type="button" data-etab="manuel"   class="edu-tab flex-1 py-2 sm:py-2.5 rounded-lg whitespace-nowrap text-slate-500 hover:text-[#223488] transition"><span class="block sm:inline text-sm sm:text-[11px]">✏️</span> MANUEL</button>
                </div>

                <!-- Seçili konu özeti -->
                <div id="eduChosen" class="hidden mb-3 flex items-center gap-2 bg-indigo-50 border border-indigo-100 rounded-xl px-3 py-2 text-xs">
                    <span class="text-indigo-500">✓ Seçilen:</span>
                    <span id="eduChosenText" class="font-bold text-indigo-700 truncate flex-1"></span>
                    <button type="button" id="eduClear" class="text-slate-400 hover:text-red-500 font-bold">✕</button>
                </div>

                <!-- MÜFREDATTAN -->
                <div class="edu-pane" data-epane="mufredat">
                    <div class="grid grid-cols-2 gap-3 mb-3">
                        <select id="eduCatSel" class="w-full bg-slate-50 border border-slate-200 rounded-xl text-sm p-3 font-medium text-slate-700 focus:bg-white focus:border-[#223488] outline-none">
                            <option value="" disabled selected>Kategori...</option>
                        </select>
                        <select id="eduSubjSel" disabled class="w-full bg-slate-50 border border-slate-200 rounded-xl text-sm p-3 font-medium text-slate-700 focus:bg-white focus:border-[#223488] outline-none disabled:opacity-50">
                            <option value="" disabled selected>Ders...</option>
                        </select>
                    </div>
                    <!-- Özel açılır konu seçici (native select yerine — daha şık + geçmiş adetleri gösterir) -->
                    <div class="relative" id="eduTopicWrap">
                        <button type="button" id="eduTopicBtn" disabled
                            class="w-full flex items-center justify-between gap-2 bg-slate-50 border border-slate-200 rounded-xl text-sm p-3 font-medium text-slate-400 focus:bg-white focus:border-[#223488] outline-none disabled:opacity-50 text-left transition">
                            <span id="eduTopicBtnLabel" class="truncate">Önce kategori ve ders seçin...</span>
                            <svg class="w-4 h-4 text-slate-400 shrink-0 transition-transform" id="eduTopicChevron" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>
                        </button>
                        <div id="eduTopicPanel" class="hidden absolute z-[60] left-0 right-0 mt-1 bg-white border border-slate-200 rounded-xl shadow-xl shadow-[#223488]/10 max-h-64 overflow-y-auto custom-scrollbar py-1"></div>
                    </div>
                </div>

                <!-- KAYNAKTAN -->
                <div class="edu-pane hidden" data-epane="kaynak">
                    <select id="eduResourceSelect" class="w-full bg-slate-50 border border-slate-200 rounded-xl text-sm p-3 font-medium text-slate-700 mb-2 outline-none focus:bg-white focus:border-[#223488]">
                        <option value="" disabled selected>Kaynak seçiniz...</option>
                    </select>
                    <select id="eduResourceTopicSel" disabled class="w-full bg-slate-50 border border-slate-200 rounded-xl text-sm p-3 font-medium text-slate-700 focus:bg-white focus:border-[#223488] outline-none disabled:opacity-50">
                        <option value="" disabled selected>Önce kaynak seçin...</option>
                    </select>
                    <p class="text-[10px] text-slate-400 mt-1.5">Kaynak seçince yalnızca o kaynağa bağlı konular listelenir.</p>
                </div>

                <!-- YOUTUBE: ortak video kütüphanesi (konular açılır listede başlık olarak görünür) -->
                <div class="edu-pane hidden" data-epane="youtube">
                    <div class="grid grid-cols-2 gap-3 mb-3">
                        <select id="eduYtCat" class="w-full bg-slate-50 border border-slate-200 rounded-xl text-sm p-3 font-medium text-slate-700 focus:bg-white focus:border-[#223488] outline-none disabled:opacity-50"><option value="">Alan...</option></select>
                        <select id="eduYtSubj" disabled class="w-full bg-slate-50 border border-slate-200 rounded-xl text-sm p-3 font-medium text-slate-700 focus:bg-white focus:border-[#223488] outline-none disabled:opacity-50"><option value="">Ders...</option></select>
                    </div>
                    <select id="eduYtVideo" disabled class="w-full bg-slate-50 border border-slate-200 rounded-xl text-sm p-3 font-medium text-slate-700 focus:bg-white focus:border-[#223488] outline-none disabled:opacity-50"><option value="">Önce alan ve ders seçin...</option></select>
                    <p id="eduYtMsg" class="hidden text-[11px] font-semibold rounded-lg px-3 py-2 mt-2 border"></p>
                    <button type="button" id="eduYtQuickBtn" class="mt-2 text-xs font-bold text-red-600 hover:text-red-700 py-1.5">＋ Hızlı link ekle</button>
                    <div id="eduYtQuick" class="hidden mt-1 space-y-2 bg-red-50/50 border border-red-100 rounded-xl p-3">
                        <div class="grid grid-cols-2 gap-2">
                            <select data-yq="cat" class="w-full bg-white border border-slate-200 rounded-lg text-sm p-2.5 font-medium text-slate-700 focus:border-[#223488] outline-none disabled:opacity-50"></select>
                            <select data-yq="subj" class="w-full bg-white border border-slate-200 rounded-lg text-sm p-2.5 font-medium text-slate-700 focus:border-[#223488] outline-none disabled:opacity-50"></select>
                        </div>
                        <select data-yq="topic" class="w-full bg-white border border-slate-200 rounded-lg text-sm p-2.5 font-medium text-slate-700 focus:border-[#223488] outline-none disabled:opacity-50"></select>
                        <input data-yq="url" type="url" inputmode="url" autocomplete="off" placeholder="YouTube video linki" class="w-full bg-white border border-slate-200 rounded-lg text-sm p-2.5 font-medium text-slate-700 focus:border-[#223488] outline-none disabled:opacity-50">
                        <button type="button" data-yq="add" class="w-full py-2.5 rounded-lg bg-red-600 hover:bg-red-700 text-white text-xs font-black transition disabled:opacity-50">Kütüphaneye ekle ve seç</button>
                        <p data-yq="msg" class="hidden text-[11px] font-semibold text-red-600"></p>
                        <p class="text-[10px] text-slate-500">Video ortak kütüphaneye eklenir, tüm koçlar görebilir. Notun yalnızca bu göreve yazılır.</p>
                    </div>
                </div>

                <!-- MANUEL -->
                <div class="edu-pane hidden space-y-3" data-epane="manuel">
                    <div id="eduManualLockHint" class="hidden bg-amber-50 border border-amber-200 text-amber-700 text-[11px] font-semibold rounded-lg px-3 py-2">
                        🔒 Bu görev müfredat, kaynak ya da videoya bağlı. Ders/konu adını değiştirmek için üstteki <b>✕</b> ile bağlantıyı kaldırın ya da diğer sekmeleri kullanın.
                    </div>
                    <div id="eduManualError" class="hidden bg-red-50 border border-red-200 text-red-700 text-[11px] font-semibold rounded-lg px-3 py-2">
                        ⚠️ Ders adı veya konu boş olamaz. Lütfen doldurun ya da Müfredattan/Kaynaktan seçin.
                    </div>
                    <div>
                        <label class="block text-[10px] font-bold text-[#223488]/70 uppercase mb-1.5 ml-1">Ders Adı</label>
                        <input id="eduManualSubject" placeholder="ÖRN: GEOMETRİ" class="w-full bg-slate-50 border border-slate-200 rounded-xl text-sm p-3 font-medium text-slate-700 uppercase focus:bg-white focus:border-[#223488] outline-none disabled:opacity-60">
                    </div>
                    <div class="relative">
                        <label class="block text-xs font-bold text-slate-500 uppercase mb-1">Konu / Not</label>
                        <input id="eduManualTopic" autocomplete="off" placeholder="ÖRN: ÜÇGENLER TEKRAR" class="w-full bg-slate-50 border border-slate-200 rounded-xl text-sm p-3 font-medium text-slate-700 uppercase focus:bg-white focus:border-[#223488] outline-none disabled:opacity-60">
                        <div id="eduManualAc" class="hidden absolute z-[60] left-0 right-0 mt-1 bg-white border border-slate-200 rounded-xl shadow-xl max-h-56 overflow-y-auto custom-scrollbar"></div>
                    </div>
                    <p class="text-[10px] text-slate-400">Yazarken müfredatta eşleşen konu çıkarsa <b>seç</b> → göreve bağlanır (analizde doğru derste sayılır). Eşleşme yoksa serbest metin olarak kaydedilir.</p>
                </div>

                <!-- Video görev bilgi bandı (video kaynak seçilince görünür) -->
                <div id="videoModeInfo" class="hidden mt-4 flex items-center gap-2 bg-red-50 border border-red-200 rounded-xl px-3 py-2.5 text-xs font-semibold text-red-600">
                    <span aria-hidden="true">🎬</span>
                    <span>Video İzleme görevi</span>
                </div>
                </div><!-- /eduSelectorBlock -->

                <div class="mt-5" id="turSectionV3">
                    <label class="block text-[10px] font-bold text-[#223488]/70 uppercase mb-2 ml-1">Tür</label>
                    <div class="flex gap-3">
                        <label class="cursor-pointer flex-1 group">
                            <input type="radio" name="action_type" value="soru" class="peer sr-only" checked onchange="updateQuickButtons('soru')">
                            <div class="bg-white border-2 border-slate-200 rounded-xl py-2.5 text-center text-xs font-bold text-slate-500 group-hover:border-[#223488]/30 peer-checked:bg-[#223488] peer-checked:text-white peer-checked:border-[#223488] transition-all shadow-sm">
                                ❓ Soru
                            </div>
                        </label>
                        <label class="cursor-pointer flex-1 group">
                            <input type="radio" name="action_type" value="konu" class="peer sr-only" onchange="updateQuickButtons('konu')">
                            <div class="bg-white border-2 border-slate-200 rounded-xl py-2.5 text-center text-xs font-bold text-slate-500 group-hover:border-[#ec9731]/50 peer-checked:bg-[#ec9731] peer-checked:text-white peer-checked:border-[#ec9731] transition-all shadow-sm">
                                📖 Konu
                            </div>
                        </label>
                    </div>
                </div>

                <div class="mt-4" id="quickBtnsWrapV3">
                    <div id="quickButtonsContainer" class="flex gap-2 overflow-x-auto pb-2 custom-scrollbar no-scrollbar touch-pan-x snap-x">
                        </div>
                </div>

                <div class="grid grid-cols-2 gap-4 mt-2">
                    <div id="miktarBoxV3">
                        <label class="block text-[10px] font-bold text-[#223488]/70 uppercase mb-1.5 ml-1">Miktar</label>
                        <div class="relative">
                            <input type="number" name="amount" id="amountInputV3" placeholder="0" class="w-full bg-slate-50 border-2 border-slate-200 rounded-xl text-sm font-black text-slate-800 text-center h-12 focus:bg-white focus:border-[#ec9731] focus:ring-0 outline-none transition-all" required>
                            <span id="amountUnitLabel" class="absolute right-3 top-1/2 -translate-y-1/2 text-[10px] font-bold text-slate-400 pointer-events-none">Adet</span>
                        </div>
                    </div>
                    <div>
                        <label class="block text-[10px] font-bold text-[#223488]/70 uppercase mb-1.5 ml-1">Zaman</label>
                        <input type="time" name="time_note" id="timeInputV3" class="w-full bg-slate-50 border border-slate-200 rounded-xl text-sm text-center h-12 font-bold text-slate-600 focus:bg-white focus:border-[#223488] focus:ring-1 focus:ring-[#223488] outline-none transition-all">
                    </div>
                </div>

                <div class="mt-4">
                    <input type="text" name="task_note" id="taskNoteV3" maxlength="255" placeholder="Kısa Not (opsiyonel)"
                           class="js-upper w-full bg-[#fdf3e7] border border-dashed border-[#ec9731] rounded-xl text-sm p-3 font-medium text-amber-800 placeholder:text-[#ec9731]/70 focus:bg-white focus:border-[#223488] focus:border-solid outline-none transition-all">
                </div>

                <div class="mt-5">
                    <label class="block text-[10px] font-bold text-[#223488]/70 uppercase mb-2 ml-1">Durum</label>
                    <select name="status" id="statusInputV3" onchange="updateSelectColor(this)" class="w-full h-12 px-3 rounded-xl text-sm font-bold border-2 border-slate-200 focus:border-[#223488] focus:ring-0 transition cursor-pointer bg-white text-slate-600 outline-none">
                        <option value="bekliyor">⏳ Bekliyor</option>
                        <option value="yapildi">✅ Yapıldı</option>
                        <option value="yarim">⚠️ Yarım</option>
                        <option value="yapilmadi">❌ Yapılmadı</option>
                    </select>
                </div>

                <div class="flex gap-3 mt-8 pt-5 border-t border-slate-100">
                    <button type="submit" name="delete_schedule" id="deleteBtnV3" class="bg-red-50 text-red-500 border border-red-100 px-4 rounded-xl font-bold text-xs hover:bg-red-500 hover:text-white hover:border-red-500 transition-all hidden">Sil</button>
                    <button type="button" onclick="closeModalV3()" class="flex-1 bg-white border border-slate-200 text-slate-500 py-3.5 rounded-xl font-bold text-sm hover:bg-slate-50 hover:text-slate-700 transition-colors">Vazgeç</button>
                    <button type="submit" id="saveBtnV3" class="flex-[2] bg-[#223488] text-white py-3.5 rounded-xl font-bold text-sm hover:bg-[#314595] transition-all shadow-lg shadow-[#223488]/20 active:scale-[0.98]">
                        KAYDET
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<div id="addStudentModal" class="fixed inset-0 z-[9999] flex items-center justify-center bg-[#223488]/30 backdrop-blur-sm p-4 hidden">
    <div class="bg-white rounded-2xl w-full max-w-md shadow-2xl border border-slate-200 overflow-hidden animate-fadeIn">
        <div class="bg-[#223488] p-4 flex justify-between items-center text-white">
            <h3 class="font-bold text-sm uppercase tracking-wider flex items-center gap-2">
                <span class="bg-white/10 p-1 rounded">👤</span> Yeni Öğrenci Oluştur
            </h3>
            <button onclick="document.getElementById('addStudentModal').classList.add('hidden')" class="hover:bg-white/10 rounded-full p-1 transition">✕</button>
        </div>
        <form method="POST" class="p-5 space-y-4">
            <input type="hidden" name="create_student" value="1">
            <div class="grid grid-cols-2 gap-3">
                <div><label class="text-[10px] font-bold text-slate-500 uppercase">Kullanıcı Adı</label><input type="text" name="username" required class="w-full bg-slate-50 border border-slate-200 rounded-lg p-2.5 text-sm outline-none"></div>
                <div><label class="text-[10px] font-bold text-slate-500 uppercase">Şifre</label><input type="text" name="password" required class="w-full bg-slate-50 border border-slate-200 rounded-lg p-2.5 text-sm outline-none"></div>
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div><label class="text-[10px] font-bold text-slate-500 uppercase">Ad</label><input type="text" name="first_name" required class="js-upper w-full bg-slate-50 border border-slate-200 rounded-lg p-2.5 text-sm outline-none"></div>
                <div><label class="text-[10px] font-bold text-slate-500 uppercase">Soyad</label><input type="text" name="last_name" required class="js-upper w-full bg-slate-50 border border-slate-200 rounded-lg p-2.5 text-sm outline-none"></div>
            </div>
            <div>
                <label class="text-[10px] font-bold text-slate-500 uppercase">Okul Seviyesi</label>
                <select name="school_level" class="w-full bg-slate-50 border border-slate-200 rounded-lg p-2.5 text-sm outline-none">
                    <option value="Lise">Lise</option>
                    <option value="Mezun">Mezun</option>
                    <option value="Ortaokul">Ortaokul (LGS)</option>
                    <option value="Ara Sınıf">Ara Sınıf</option>
                </select>
            </div>
            <div class="pt-2">
                <button type="submit" class="w-full bg-[#ec9731] hover:bg-[#d68625] text-white font-bold py-3 rounded-xl shadow-md transition">OLUŞTUR VE BAĞLA</button>
            </div>
        </form>
    </div>
</div>

<div id="linkStudentModal" class="fixed inset-0 z-[9999] flex items-center justify-center bg-[#223488]/30 backdrop-blur-sm p-4 hidden">
    <div class="bg-white rounded-2xl w-full max-w-sm shadow-2xl border border-slate-200 overflow-hidden animate-fadeIn">
        <div class="bg-[#223488] p-4 flex justify-between items-center text-white">
            <h3 class="font-bold text-sm uppercase tracking-wider flex items-center gap-2">🔗 Mevcut Öğrenciyi Bağla</h3>
            <button onclick="document.getElementById('linkStudentModal').classList.add('hidden')" class="hover:bg-white/10 rounded-full p-1 transition">✕</button>
        </div>
        <form method="POST" class="p-5 space-y-4">
            <input type="hidden" name="link_student" value="1">
            <p class="text-xs text-slate-500">Sistemde kayıtlı bir öğrenciyi listeye eklemek için:</p>
            <div><label class="text-[10px] font-bold text-slate-500 uppercase">Kullanıcı Adı / E-posta</label><input type="text" name="search_term" required class="w-full bg-slate-50 border border-slate-200 rounded-lg p-3 text-sm outline-none font-bold"></div>
            <div class="pt-2"><button type="submit" class="w-full bg-[#223488] hover:bg-[#314595] text-white font-bold py-3 rounded-xl shadow-md transition">BUL VE BAĞLA</button></div>
        </form>
    </div>
</div>

<div id="updateStudentModal" class="fixed inset-0 z-[9999] flex items-center justify-center bg-[#223488]/30 backdrop-blur-sm p-4 hidden">
    <div class="bg-white rounded-2xl w-full max-w-lg shadow-2xl border border-slate-200 overflow-hidden animate-fadeIn">
        <div class="bg-[#223488] p-4 flex justify-between items-center text-white">
            <h3 class="font-bold text-sm uppercase tracking-wider flex items-center gap-2">✏️ Öğrenci Bilgilerini Güncelle</h3>
            <button onclick="document.getElementById('updateStudentModal').classList.add('hidden')" class="hover:bg-white/10 rounded-full p-1 transition">✕</button>
        </div>
        <?php if(isset($selected_student) && $selected_student): ?>
        <form method="POST" class="p-5 space-y-4">
            <input type="hidden" name="update_student_info" value="1">
            <div class="grid grid-cols-2 gap-4">
                <div><label class="text-[10px] font-bold text-slate-500 uppercase">Ad</label><input type="text" name="first_name" value="<?php echo htmlspecialchars($selected_student['first_name'] ?? ''); ?>" class="js-upper w-full bg-slate-50 border border-slate-200 rounded-lg p-2.5 text-sm outline-none"></div>
                <div><label class="text-[10px] font-bold text-slate-500 uppercase">Soyad</label><input type="text" name="last_name" value="<?php echo htmlspecialchars($selected_student['last_name'] ?? ''); ?>" class="js-upper w-full bg-slate-50 border border-slate-200 rounded-lg p-2.5 text-sm outline-none"></div>
            </div>
            <div class="grid grid-cols-2 gap-4">
                <div><label class="text-[10px] font-bold text-slate-500 uppercase">Öğrenci Telefon</label><input type="text" name="student_phone" value="<?php echo htmlspecialchars($selected_student['phone'] ?? ''); ?>" class="w-full bg-slate-50 border border-slate-200 rounded-lg p-2.5 text-sm outline-none"></div>
                <div><label class="text-[10px] font-bold text-slate-500 uppercase">Veli Telefon</label><input type="text" name="parent_phone" value="<?php echo htmlspecialchars($selected_student['parent_phone'] ?? ''); ?>" class="w-full bg-slate-50 border border-slate-200 rounded-lg p-2.5 text-sm outline-none"></div>
            </div>
            <div class="pt-4 flex gap-3">
                 <button type="button" onclick="document.getElementById('updateStudentModal').classList.add('hidden')" class="flex-1 bg-white border border-slate-200 text-slate-500 py-3 rounded-xl font-bold text-sm">İptal</button>
                 <button type="submit" class="flex-[2] bg-[#223488] hover:bg-[#314595] text-white font-bold py-3 rounded-xl shadow-md transition">GÜNCELLE</button>
            </div>
        </form>
        <?php else: ?><div class="p-8 text-center text-slate-500">Önce bir öğrenci seçmelisiniz.</div><?php endif; ?>
    </div>
</div>

<div id="statusModal" class="fixed inset-0 z-[9999] flex items-center justify-center bg-slate-900/70 backdrop-blur-sm p-4 hidden">
    <div class="bg-white rounded-3xl w-full max-w-sm shadow-2xl overflow-hidden relative animate-fadeIn">
        <div class="bg-slate-800 p-4 flex justify-between items-center text-white">
            <h3 class="font-bold text-sm">Durumu Güncelle</h3>
            <button type="button" onclick="document.getElementById('statusModal').classList.add('hidden')" class="bg-white/20 hover:bg-white/30 rounded-full p-1 transition">✕</button>
        </div>
        <form method="POST" class="p-6 space-y-4">
            <input type="hidden" name="update_status" value="1">
            <input type="hidden" name="schedule_id" id="statusSchedId">
            <div><p class="text-xs text-slate-400 uppercase font-bold mb-1">Ders / Konu</p><p id="statusTopicName" class="font-bold text-slate-800 text-lg">-</p></div>
            <div class="grid grid-cols-2 gap-4">
                <div class="bg-slate-100 p-3 rounded-xl border border-slate-200 flex flex-col justify-center text-center">
                    <span class="text-[10px] font-black text-slate-400 uppercase tracking-wider">HEDEF</span>
                    <span id="displayTarget" class="text-2xl font-black text-slate-700 mt-1">0</span>
                    <span class="text-[9px] text-slate-400 font-bold" id="targetUnit">Adet</span>
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-500 mb-1 ml-1 uppercase">YAPILAN</label>
                    <input type="number" name="amount" id="statusAmount" class="w-full border-2 border-slate-200 rounded-xl p-3 text-center font-black text-xl text-[#223488] focus:border-[#ec9731] outline-none">
                </div>
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-500 mb-1 ml-1 uppercase">Durum</label>
                <select name="status" id="statusSelect" class="w-full border border-slate-200 rounded-xl p-3 text-sm outline-none bg-white">
                    <option value="bekliyor">⏳ Bekliyor</option>
                    <option value="yapildi">✅ Yapıldı</option>
                    <option value="yarim">⚠️ Yarım Kaldı</option>
                    <option value="yapilmadi">❌ Yapılmadı</option>
                </select>
            </div>
            <button type="submit" class="w-full bg-indigo-600 text-white py-3 rounded-xl font-bold shadow-lg hover:bg-indigo-700 transition">Kaydet</button>
        </form>
    </div>
</div>
<?php
// Seçili öğrencinin konu bazlı GEÇMİŞ adetleri (yeni müfredat konusu = edu_topic_id).
// Görev Ekle penceresinde her konunun yanında "kaç soru / kaç konu tamamlandı" rozeti için.
$eduTopicStats = [];
if (!empty($sid)) {
    $addStat = function ($id, $soru, $konu, $video = 0) use (&$eduTopicStats) {
        $id = (int)$id;
        if (!isset($eduTopicStats[$id])) $eduTopicStats[$id] = ['soru' => 0, 'konu' => 0, 'video' => 0];
        $eduTopicStats[$id]['soru']  += (int)$soru;
        $eduTopicStats[$id]['konu']  += (int)$konu;
        $eduTopicStats[$id]['video'] += (int)$video;
    };
    // 1) Doğrudan yeni müfredat konusuna bağlı tamamlanmış görevler
    try {
        $qStats = $pdo->prepare("
            SELECT edu_topic_id AS etid,
                   SUM(CASE WHEN action_type='soru' THEN amount ELSE 0 END) AS soru,
                   SUM(CASE WHEN action_type='konu' THEN 1      ELSE 0 END) AS konu,
                   SUM(CASE WHEN action_type='video' THEN 1     ELSE 0 END) AS video
            FROM schedule_items
            WHERE student_id = ? AND status = 'yapildi' AND edu_topic_id IS NOT NULL
            GROUP BY edu_topic_id
        ");
        $qStats->execute([$sid]);
        while ($r = $qStats->fetch(PDO::FETCH_ASSOC)) $addStat($r['etid'], $r['soru'], $r['konu'], $r['video'] ?? 0);
    } catch (Throwable $e) {}
    // 2) Göç haritası varsa: edu_topic_id atanmamış ESKİ koçluk görevlerini de eşleştir
    try {
        $qMap = $pdo->prepare("
            SELECT m.new_topic_id AS etid,
                   SUM(CASE WHEN si.action_type='soru' THEN si.amount ELSE 0 END) AS soru,
                   SUM(CASE WHEN si.action_type='konu' THEN 1        ELSE 0 END) AS konu
            FROM schedule_items si
            JOIN education_topic_map m ON m.old_topic_id = si.topic_id
            WHERE si.student_id = ? AND si.status = 'yapildi' AND si.edu_topic_id IS NULL
            GROUP BY m.new_topic_id
        ");
        $qMap->execute([$sid]);
        while ($r = $qMap->fetch(PDO::FETCH_ASSOC)) $addStat($r['etid'], $r['soru'], $r['konu']);
    } catch (Throwable $e) { /* göç tablosu yoksa yok say */ }
}
?>
<!-- ═══ YENİ İKİ KATMANLI KONU SEÇİCİ — kendi kendine yeten JS (scripts.php'ye bağımsız) ═══ -->
<script>
(function () {
    var API = '/ajax/education_api.php';
    window.eduTopicStats = <?php echo json_encode($eduTopicStats, JSON_UNESCAPED_UNICODE); ?>;
    var eduIdEl   = document.getElementById('eduTopicIdV3');
    if (!eduIdEl) return;
    var csEl      = document.getElementById('customSubjectV3');
    var ctEl      = document.getElementById('customTopicV3');
    var resTitleEl = document.getElementById('resourceTitleV3');
    var resIdEl    = document.getElementById('resourceIdV3');
    var ytIdEl     = document.getElementById('ytLibraryIdV3');
    var chosenBox = document.getElementById('eduChosen');
    var chosenTxt = document.getElementById('eduChosenText');
    var catSel    = document.getElementById('eduCatSel');
    var subjSel   = document.getElementById('eduSubjSel');
    var topicBtn   = document.getElementById('eduTopicBtn');
    var topicLabel = document.getElementById('eduTopicBtnLabel');
    var topicPanel = document.getElementById('eduTopicPanel');
    var topicChev  = document.getElementById('eduTopicChevron');
    var STATS      = window.eduTopicStats || {};
    var resSel    = document.getElementById('eduResourceSelect');
    var resTopicSel = document.getElementById('eduResourceTopicSel');
    var manSubj   = document.getElementById('eduManualSubject');
    var manTopic  = document.getElementById('eduManualTopic');
    var manHint   = document.getElementById('eduManualLockHint');
    var catsPromise = null, resPromise = null; // tekrar tekrar yüklemeyi önleyen önbellekler

    // Manuel alanları kilitle/aç — müfredat/kaynak bağlı bir görev "Manuel" sekmesinde
    // salt-okunur gösterilir; aksi halde metni değiştirmek sessizce bağlantıyı koparıp
    // görevi "Diğer" altına düşürürdü.
    function setManualLock(locked) {
        if (manSubj)  manSubj.disabled  = locked;
        if (manTopic) manTopic.disabled = locked;
        if (manHint)  manHint.classList.toggle('hidden', !locked);
    }

    function esc(s){return String(s==null?'':s).replace(/[&<>"']/g,function(c){return{'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c];});}

    // ── Sekme geçişi ──
    document.querySelectorAll('.edu-tab').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var tab = btn.dataset.etab;
            document.querySelectorAll('.edu-tab').forEach(function (b) {
                var on = b.dataset.etab === tab;
                b.className = 'edu-tab flex-1 py-2 sm:py-2.5 rounded-lg whitespace-nowrap transition ' + (on ? 'bg-[#ec9731] text-white shadow-sm' : 'text-slate-500 hover:text-[#223488]');
            });
            document.querySelectorAll('.edu-pane').forEach(function (p) {
                p.classList.toggle('hidden', p.dataset.epane !== tab);
            });
            if (tab === 'mufredat') loadCats();
            if (tab === 'kaynak')   loadResources();
            if (tab === 'youtube')  loadYtTree();
        });
    });

    // ── Video görev modu: Tür/Miktar gizlenir, miktar=1, video radyosu işaretlenir ──
    function videoMode(on) {
        var tur  = document.getElementById('turSectionV3');
        var mik  = document.getElementById('miktarBoxV3');
        var qb   = document.getElementById('quickBtnsWrapV3');
        var info = document.getElementById('videoModeInfo');
        var vr   = document.getElementById('videoRadioV3');
        var amt  = document.getElementById('amountInputV3');
        if (on) {
            if (vr) vr.checked = true;
            if (amt) amt.value = 1;
            if (tur) tur.classList.add('hidden');
            if (mik) mik.classList.add('hidden');
            if (qb)  qb.classList.add('hidden');
            if (info) info.classList.remove('hidden');
        } else {
            // video radyosu işaretliyken mod kapanıyorsa varsayılana (soru) dön
            if (vr && vr.checked) {
                var s = document.querySelector('input[name="action_type"][value="soru"]');
                if (s) { s.checked = true; if (typeof updateQuickButtons === 'function') updateQuickButtons('soru'); }
            }
            if (tur) tur.classList.remove('hidden');
            if (mik) mik.classList.remove('hidden');
            if (qb)  qb.classList.remove('hidden');
            if (info) info.classList.add('hidden');
        }
    }

    // ── Seçilen konuyu ayarla ──
    // ytId verilmezse YouTube bağı temizlenir: başka kaynaktan seçim videoyu düşürür.
    function setChosen(eduId, subject, topic, resourceTitle, resourceId, resourceType, ytId) {
        eduIdEl.value = eduId || '';
        if (csEl) csEl.value = subject || '';
        if (ctEl) ctEl.value = topic || '';
        if (resTitleEl) resTitleEl.value = resourceTitle || '';
        if (resIdEl) resIdEl.value = resourceId || '';
        if (ytIdEl) ytIdEl.value = ytId || '';
        if (!ytId && ytVid) ytVid.value = '';
        videoMode(!!ytId || (resourceType === 'video' && !!resourceId));
        if (eduId || topic) {
            chosenTxt.textContent = (subject ? subject + ' › ' : '') + (topic || '') + (ytId && resourceTitle ? ' · ▶ ' + resourceTitle : '');
            chosenBox.classList.remove('hidden');
        } else {
            chosenBox.classList.add('hidden');
        }
    }
    window.eduTaskSetChosen = setChosen;
    document.getElementById('eduClear').addEventListener('click', function(){
        setChosen('', '', '');
        setManualLock(false); // bağlantı kaldırıldı -> manuel alanlar artık serbestçe düzenlenebilir
    });

    // ── MÜFREDATTAN ──
    function loadCats() {
        if (catsPromise) return catsPromise;
        catsPromise = fetch(API + '?action=categories', {credentials:'same-origin'}).then(r=>r.json()).then(function(j){
            if (!j.ok) return;
            catSel.innerHTML = '<option value="" disabled selected>Kategori...</option>' + j.data.map(function(c){return '<option value="'+c.id+'">'+esc(c.name)+'</option>';}).join('');
        }).catch(function(){ catsPromise = null; });
        return catsPromise;
    }
    function loadSubjects(catId) {
        subjSel.innerHTML = '<option value="" disabled selected>Yükleniyor...</option>'; subjSel.disabled = true;
        return fetch(API + '?action=subjects&category_id=' + catId, {credentials:'same-origin'}).then(r=>r.json()).then(function(j){
            if (!j.ok) return;
            subjSel.innerHTML = '<option value="" disabled selected>Ders...</option>' + j.data.map(function(s){return '<option value="'+s.id+'">'+esc(s.lesson_name)+'</option>';}).join('');
            subjSel.disabled = false;
        }).catch(function(){});
    }
    catSel.addEventListener('change', function () {
        resetTopicSel('Önce ders seçin...');
        if (!catSel.value) { subjSel.innerHTML = '<option value="" disabled selected>Ders...</option>'; subjSel.disabled = true; return; }
        loadSubjects(catSel.value);
    });
    // ── Özel açılır konu seçici yardımcıları ──
    function topicPanelOpen(open){
        topicPanel.classList.toggle('hidden', !open);
        topicChev.style.transform = open ? 'rotate(180deg)' : '';
    }
    function resetTopicSel(msg){
        topicBtn.disabled = true;
        topicLabel.textContent = msg;
        topicLabel.className = 'truncate text-slate-400';
        topicPanel.innerHTML = '';
        topicPanelOpen(false);
    }
    // Geçmiş adet rozeti (yeni müfredat konusu için)
    function statBadge(topicId){
        var s = STATS[topicId];
        if (!s || (!s.soru && !s.konu && !s.video)) return '';
        var parts = [];
        if (s.soru) parts.push(s.soru + ' soru');
        if (s.konu) parts.push(s.konu + ' konu');
        if (s.video) parts.push(s.video + ' video');
        return '<span class="ml-2 shrink-0 inline-flex items-center gap-1 text-[10px] font-bold text-emerald-600 bg-emerald-50 border border-emerald-100 rounded-md px-1.5 py-0.5">✓ ' + parts.join(' · ') + '</span>';
    }
    // Konu satırını seç
    topicPanel.addEventListener('click', function (e) {
        var row = e.target.closest('[data-topic-id]');
        if (!row) return;
        var id = row.getAttribute('data-topic-id');
        var subj = row.getAttribute('data-subject');
        var top = row.getAttribute('data-topic');
        setChosen(id, subj, top);
        topicLabel.textContent = top;
        topicLabel.className = 'truncate text-slate-700 font-semibold';
        topicPanelOpen(false);
    });
    topicBtn.addEventListener('click', function () {
        if (topicBtn.disabled) return;
        topicPanelOpen(topicPanel.classList.contains('hidden'));
    });
    // Dışarı tıklayınca kapan
    document.addEventListener('click', function (e) {
        var wrap = document.getElementById('eduTopicWrap');
        if (wrap && !wrap.contains(e.target)) topicPanelOpen(false);
    });

    function loadTopics(subjId, subjName) {
        topicBtn.disabled = true;
        topicLabel.textContent = 'Yükleniyor...';
        topicLabel.className = 'truncate text-slate-400';
        return fetch(API + '?action=topics&subject_id=' + subjId + '&per_page=500', {credentials:'same-origin'}).then(r=>r.json()).then(function(j){
            if (!j.ok) { resetTopicSel('Yüklenemedi'); return; }
            if (!j.data.length) { resetTopicSel('Bu derste konu yok'); return; }
            topicPanel.innerHTML = j.data.map(function(t){
                return '<button type="button" data-topic-id="'+t.id+'" data-subject="'+esc(subjName)+'" data-topic="'+esc(t.topic_name)+'" ' +
                    'class="w-full flex items-center justify-between text-left px-3 py-2 text-sm text-slate-700 hover:bg-indigo-50 transition">' +
                    '<span class="truncate">'+esc(t.topic_name)+'</span>' + statBadge(t.id) + '</button>';
            }).join('');
            topicBtn.disabled = false;
            topicLabel.textContent = 'Konu seçiniz...';
            topicLabel.className = 'truncate text-slate-500';
        }).catch(function(){ resetTopicSel('Yüklenemedi'); });
    }
    subjSel.addEventListener('change', function () {
        if (!subjSel.value) { resetTopicSel('Önce ders seçin...'); return; }
        loadTopics(subjSel.value, subjSel.options[subjSel.selectedIndex].text);
    });

    // ── KAYNAKTAN ──
    function loadResources() {
        if (resPromise) return resPromise;
        resPromise = fetch(API + '?action=resources&per_page=200', {credentials:'same-origin'}).then(r=>r.json()).then(function(j){
            if (!j.ok || !j.data.length) { resSel.innerHTML = '<option value="" disabled selected>Henüz kaynak yok</option>'; return; }
            var tIcon = {kitap:'📕', deneme:'📝', pdf:'📄', video:'🎬', diger:'📦'};
            resSel.innerHTML = '<option value="" disabled selected>Kaynak seçiniz...</option>' + j.data.map(function(res){
                var ic = tIcon[res.type] || '📦';
                var vid = res.type === 'video' ? ' [VİDEO]' : '';
                return '<option value="'+res.id+'" data-title="'+esc(res.title)+'" data-type="'+esc(res.type||'')+'">'+ic+' '+esc(res.title)+vid+' ('+(res.topic_count||0)+' konu)</option>';
            }).join('');
        }).catch(function(){ resSel.innerHTML = '<option value="" disabled selected>Yüklenemedi</option>'; resPromise = null; });
        return resPromise;
    }
    function loadResourceTopics(resId) {
        resTopicSel.innerHTML = '<option value="" disabled selected>Yükleniyor...</option>'; resTopicSel.disabled = true;
        return fetch(API + '?action=resource_topics&resource_id=' + resId, {credentials:'same-origin'}).then(r=>r.json()).then(function(j){
            if (!j.ok || !j.data.length) { resTopicSel.innerHTML = '<option value="" disabled selected>Bu kaynağa konu bağlı değil</option>'; return; }
            resTopicSel.innerHTML = '<option value="" disabled selected>Konu seçiniz...</option>' + j.data.map(function(t){
                return '<option value="'+t.id+'" data-subject="'+esc(t.lesson_name)+'" data-topic="'+esc(t.topic_name)+'">'+esc(t.category_name+' › '+t.lesson_name+' › '+t.topic_name)+'</option>';
            }).join('');
            resTopicSel.disabled = false;
        }).catch(function(){ resTopicSel.innerHTML = '<option value="" disabled selected>Yüklenemedi</option>'; });
    }
    resSel.addEventListener('change', function () {
        if (!resSel.value) { resTopicSel.innerHTML = '<option value="" disabled selected>Önce kaynak seçin...</option>'; resTopicSel.disabled = true; return; }
        loadResourceTopics(resSel.value);
    });
    resTopicSel.addEventListener('change', function () {
        var o = resTopicSel.options[resTopicSel.selectedIndex];
        if (!o || !o.value) { setChosen('', '', ''); return; }
        var resOpt = resSel.options[resSel.selectedIndex];
        var resTitle = resOpt ? (resOpt.getAttribute('data-title') || '') : '';
        var resType  = resOpt ? (resOpt.getAttribute('data-type')  || '') : '';
        setChosen(o.value, o.getAttribute('data-subject'), o.getAttribute('data-topic'), resTitle, resSel.value, resType);
    });

    // ── YOUTUBE yardımcıları (Planlama Stüdyosu da kullanır: koc/planlayici.php) ──
    var YT_API = '/ajax/youtube_api.php';
    window.ytGet = function (params) {
        return fetch(YT_API + '?' + new URLSearchParams(params), {credentials:'same-origin'}).then(function(r){ return r.json(); });
    };
    // Saniye → "1:07:52" / "12:05"
    window.ytDur = function (sec) {
        sec = parseInt(sec, 10) || 0;
        if (!sec) return '';
        var h = Math.floor(sec / 3600), m = Math.floor(sec % 3600 / 60), s = sec % 60, p = function(n){ return (n < 10 ? '0' : '') + n; };
        return (h ? h + ':' + p(m) : m) + ':' + p(s);
    };
    // library_tree → Alan/Ders seçenekleri
    window.ytOptions = function (rows, label, nameKey) {
        return '<option value="">' + label + '</option>' + rows.map(function(r){
            return '<option value="' + r.id + '">' + esc(r[nameKey || 'name']) + (r.count ? ' (' + r.count + ')' : '') + '</option>';
        }).join('');
    };
    // Tam müfredat ağacı (hızlı link formunun Alan > Ders > Konu seçimi)
    var ytFullTree = null;
    function ytLoadFullTree() {
        if (!ytFullTree) ytFullTree = fetch(API + '?action=tree', {credentials:'same-origin'}).then(function(r){ return r.json(); })
            .then(function(j){ return j.ok ? (j.data || []) : []; }).catch(function(){ ytFullTree = null; return []; });
        return ytFullTree;
    }
    // Hızlı link formu: box içindeki [data-yq] alanlarını bağlar. onAdd(item, created) eklenen kaydı alır.
    window.ytQuickForm = function (box, onAdd) {
        var q = function(k){ return box.querySelector('[data-yq="' + k + '"]'); };
        var cat = q('cat'), subj = q('subj'), topic = q('topic'), url = q('url'), btn = q('add'), msg = q('msg'), tree = [];
        var find = function(list, id){ return (list || []).find(function(x){ return String(x.id) === String(id); }) || {}; };
        function say(t){ msg.textContent = t || ''; msg.classList.toggle('hidden', !t); }
        function fillTopics(){
            var t = find(find(tree, cat.value).subjects, subj.value).topics || [];
            topic.innerHTML = window.ytOptions(t, 'Konu...', 'topic_name'); topic.disabled = !t.length;
        }
        function fillSubjs(){
            var s = find(tree, cat.value).subjects || [];
            subj.innerHTML = window.ytOptions(s, 'Ders...', 'lesson_name'); subj.disabled = !s.length;
            fillTopics();
        }
        cat.addEventListener('change', fillSubjs);
        subj.addEventListener('change', fillTopics);
        function add(){
            if (btn.disabled) return;
            if (!topic.value) { say('Önce alan, ders ve konu seç.'); return; }
            if (!url.value.trim()) { say('Video linkini yapıştır.'); url.focus(); return; }
            var old = btn.textContent;
            btn.disabled = true; btn.textContent = '⏳ Ekleniyor...'; say('');
            fetch(YT_API, {method:'POST', credentials:'same-origin',
                body: new URLSearchParams({ action:'quick_add', url:url.value.trim(), topic_id:topic.value })
            }).then(function(r){ return r.json(); }).then(function(j){
                if (!j.ok || !j.item) { say(j.error || 'Video eklenemedi.'); return; }
                url.value = '';
                onAdd(j.item, !!j.created);
            }).catch(function(){ say('Bağlantı hatası, yeniden dene.'); }).then(function(){ btn.disabled = false; btn.textContent = old; });
        }
        btn.addEventListener('click', add);
        // Enter dıştaki görev formunu göndermesin
        url.addEventListener('keydown', function(e){ if (e.key === 'Enter') { e.preventDefault(); add(); } });
        return {
            // Formu açarken listede seçili alan/ders hazır gelsin
            open: function(catId, subjId){
                say('');
                ytLoadFullTree().then(function(t){
                    if (!tree.length) { tree = t; cat.innerHTML = window.ytOptions(tree, 'Alan...'); fillSubjs(); }
                    if (catId && !topic.value) {
                        cat.value = String(catId); fillSubjs();
                        if (subjId) { subj.value = String(subjId); fillTopics(); }
                    }
                    if (!tree.length) say('Müfredat yüklenemedi.');
                });
            },
            pending: function(){ return url.value.trim() !== ''; },
            reset: function(){ url.value = ''; topic.value = ''; say(''); }
        };
    };

    // ── YOUTUBE sekmesi ──
    var ytCat = document.getElementById('eduYtCat'), ytSubj = document.getElementById('eduYtSubj'), ytVid = document.getElementById('eduYtVideo');
    var ytMsgEl = document.getElementById('eduYtMsg'), ytQuickBox = document.getElementById('eduYtQuick'), ytQuickBtn = document.getElementById('eduYtQuickBtn');
    var ytTreeData = [], ytVideos = {}, ytSeq = 0;
    function ytSay(t, bad){
        ytMsgEl.textContent = t || '';
        ytMsgEl.className = (t ? '' : 'hidden ') + 'text-[11px] font-semibold rounded-lg px-3 py-2 mt-2 border ' +
            (bad ? 'bg-red-50 border-red-200 text-red-700' : 'bg-emerald-50 border-emerald-200 text-emerald-700');
    }
    function ytFillSubj(){
        var c = ytTreeData.find(function(x){ return String(x.id) === ytCat.value; });
        ytSubj.innerHTML = window.ytOptions(c ? c.subjects : [], 'Ders...');
        ytSubj.disabled = !c;
    }
    function ytResetVideos(msg){
        ytSeq++;
        ytVid.innerHTML = '<option value="">' + esc(msg) + '</option>'; ytVid.disabled = true;
    }
    function loadYtTree(){
        return window.ytGet({ action:'library_tree' }).then(function(j){
            if (!j.ok) { ytSay(j.error || 'Kütüphane yüklenemedi.', true); return; }
            var c = ytCat.value, s = ytSubj.value;
            ytTreeData = j.data;
            ytCat.innerHTML = window.ytOptions(ytTreeData, ytTreeData.length ? 'Alan...' : 'Kütüphane boş');
            ytCat.value = c; if (ytCat.selectedIndex < 0) ytCat.value = '';
            ytFillSubj(); ytSubj.value = s; if (ytSubj.selectedIndex < 0) ytSubj.value = '';
        }).catch(function(){ ytSay('Kütüphane yüklenemedi, bağlantını kontrol et.', true); });
    }
    function loadYtVideos(subjId){
        ytResetVideos('Yükleniyor...');
        var seq = ytSeq;
        return window.ytGet({ action:'library', subject_id:subjId }).then(function(j){
            if (seq !== ytSeq) return;
            if (!j.ok || !j.data.length) { ytResetVideos('Bu derste video yok'); return; }
            var html = '<option value="">Video seçiniz...</option>', last = null;
            ytVideos = {};
            j.data.forEach(function(v){
                ytVideos[v.id] = v;
                if (v.topic_id !== last) { html += (last === null ? '' : '</optgroup>') + '<optgroup label="' + esc(v.topic_name) + '">'; last = v.topic_id; }
                var dur = window.ytDur(v.duration_sec);
                html += '<option value="' + v.id + '">' + (v.is_playable ? '' : '⚠ ') + esc(v.title) + (dur ? ' (' + dur + ')' : '') + '</option>';
            });
            ytVid.innerHTML = html + '</optgroup>'; ytVid.disabled = false;
        }).catch(function(){ if (seq === ytSeq) ytResetVideos('Yüklenemedi'); });
    }
    function ytPick(v){
        setChosen(v.topic_id, v.lesson_name, v.topic_name, v.title, '', 'video', v.id);
        ytSay(v.is_playable ? '' : '⚠ Bu video site içinde oynatılamıyor; öğrenci YouTube\'da açmak zorunda kalır ve izlediği süre görünmez.', true);
    }
    // Videoyu listelerde seçili göster. Kütüphaneden kaldırılmışsa görevdeki kopyası seçenek olarak eklenir.
    function ytSelect(id, catId, subjId, title){
        var seq = prefillSeq;
        return loadYtTree().then(function(){
            if (seq !== prefillSeq) return;
            ytCat.value = String(catId); if (ytCat.selectedIndex < 0) ytCat.value = '';
            ytFillSubj();
            ytSubj.value = String(subjId); if (ytSubj.selectedIndex < 0) ytSubj.value = '';
            return loadYtVideos(subjId);
        }).then(function(){
            if (seq !== prefillSeq || ytIdEl.value !== String(id)) return;
            ytVid.value = String(id);
            if (ytVid.value !== String(id)) {
                ytVid.insertAdjacentHTML('afterbegin', '<option value="' + id + '">' + esc(title || 'Seçili video') + '</option>');
                ytVid.value = String(id);
            }
        });
    }
    ytCat.addEventListener('change', function(){ ytFillSubj(); ytResetVideos('Önce ders seçin...'); });
    ytSubj.addEventListener('change', function(){ if (ytSubj.value) loadYtVideos(ytSubj.value); else ytResetVideos('Önce ders seçin...'); });
    ytVid.addEventListener('change', function(){
        if (ytVideos[ytVid.value]) ytPick(ytVideos[ytVid.value]);
        else if (!ytVid.value) { setChosen('', '', ''); ytSay(''); }
    });
    function ytQuickToggle(open){
        ytQuickBox.classList.toggle('hidden', !open);
        ytQuickBtn.textContent = open ? '✕ Hızlı eklemeyi kapat' : '＋ Hızlı link ekle';
        if (open) ytQuick.open(ytCat.value, ytSubj.value);
    }
    var ytQuick = window.ytQuickForm(ytQuickBox, function(v, created){
        ytPick(v);
        ytQuickToggle(false);
        if (v.is_playable) ytSay(created ? '✓ Kütüphaneye eklendi ve bu görev için seçildi.' : '✓ Bu video kütüphanede zaten vardı, seçildi.');
        ytSelect(v.id, v.category_id, v.subject_id, v.title);
    });
    ytQuickBtn.addEventListener('click', function(){ ytQuickToggle(ytQuickBox.classList.contains('hidden')); });

    // ── MANUEL (serbest metin → edu_topic_id boş) ──
    // Türkçe büyük/küçük harf eşleşme sorununu önlemek için (İ/I, ı/I vb.)
    // yazılan her şey Türkçe kurallarına göre büyük harfe çevrilir.
    function turkishUpper(el) {
        var start = el.selectionStart, end = el.selectionEnd;
        var upper = el.value.toLocaleUpperCase('tr-TR');
        if (upper !== el.value) {
            el.value = upper;
            try { el.setSelectionRange(start, end); } catch (e) {}
        }
    }
    var manError = document.getElementById('eduManualError');
    function manualSync(){
        turkishUpper(manSubj);
        turkishUpper(manTopic);
        if (manError) manError.classList.add('hidden');
        setChosen('', manSubj.value.trim(), manTopic.value.trim());
    }
    manSubj.addEventListener('input', manualSync);
    manTopic.addEventListener('input', manualSync);

    // ── MANUEL akıllı eşleşme: yazınca müfredatta ara, seçince göreve bağla ──
    // (Yeni "Görev Seç" combobox'ıyla aynı mantık — manuel giriş artık "Diğer"
    //  yerine mümkünse edu_topic_id'ye bağlanır; istatistikler doğru sayılır.)
    var manAc = document.getElementById('eduManualAc');
    var MAN_TOPICS = null, manTreePromise = null;
    function manNorm(s){ return String(s==null?'':s).replace(/İ/g,'i').replace(/I/g,'ı').toLocaleLowerCase('tr-TR').replace(/\s+/g,' ').trim(); }
    function loadManTree(){
        if (manTreePromise) return manTreePromise;
        manTreePromise = fetch(API + '?action=tree', {credentials:'same-origin'}).then(r=>r.json()).then(function(j){
            MAN_TOPICS = [];
            if (j.ok) (j.data||[]).forEach(function(c){ (c.subjects||[]).forEach(function(s){ (s.topics||[]).forEach(function(t){
                MAN_TOPICS.push({ id:t.id, t:t.topic_name, s:s.lesson_name, c:c.name, tn:manNorm(t.topic_name), sn:manNorm(s.lesson_name) });
            }); }); });
        }).catch(function(){ manTreePromise = null; });
        return manTreePromise;
    }
    function manAcHide(){ if (manAc){ manAc.classList.add('hidden'); manAc.innerHTML = ''; } }
    function manAcRender(){
        if (!manAc || !MAN_TOPICS) return;
        var q = manNorm(manTopic.value);
        if (q.length < 1 || manTopic.disabled) { manAcHide(); return; }
        var subjQ = manNorm(manSubj.value);
        var matches = MAN_TOPICS.filter(function(x){ return x.tn.indexOf(q) !== -1 && (!subjQ || x.sn.indexOf(subjQ) !== -1); });
        if (!matches.length && subjQ) matches = MAN_TOPICS.filter(function(x){ return x.tn.indexOf(q) !== -1; });
        if (!matches.length) { manAcHide(); return; }
        manAc.innerHTML = matches.slice(0,25).map(function(x){
            return '<button type="button" data-i="'+MAN_TOPICS.indexOf(x)+'" class="man-ac-opt w-full flex items-center justify-between gap-2 text-left px-3 py-2 text-xs hover:bg-indigo-50 border-b border-slate-50">' +
                '<span class="font-bold text-slate-700 truncate">'+esc(x.t)+'</span>' +
                '<span class="text-[9px] font-black text-slate-400 bg-slate-100 rounded px-1 py-0.5 shrink-0">'+esc(x.c+' › '+x.s)+'</span></button>';
        }).join('');
        manAc.classList.remove('hidden');
        manAc.querySelectorAll('.man-ac-opt').forEach(function(opt){
            opt.addEventListener('mousedown', function(ev){ ev.preventDefault(); manAcPick(MAN_TOPICS[parseInt(opt.dataset.i,10)]); });
        });
    }
    function manAcPick(x){
        if (!x) return;
        setChosen(x.id, x.s, x.t);   // edu_topic_id bağlanır — artık orphan/"Diğer" değil
        manSubj.value  = x.s.toLocaleUpperCase('tr-TR');
        manTopic.value = x.t.toLocaleUpperCase('tr-TR');
        manAcHide();
    }
    manTopic.addEventListener('focus', function(){ loadManTree().then(manAcRender); });
    manTopic.addEventListener('input', function(){ loadManTree().then(manAcRender); });
    manSubj.addEventListener('input', function(){ if (manAc && !manAc.classList.contains('hidden')) manAcRender(); });
    manTopic.addEventListener('blur', function(){ setTimeout(manAcHide, 150); });

    // YouTube sekmesinde seçim bitmeden Kaydet'e basıldıysa (link yazılmış ama eklenmemiş olabilir)
    // tarayıcının "Miktar" uyarısından önce sekmede uyar
    var saveBtn = document.getElementById('saveBtnV3');
    if (saveBtn) saveBtn.addEventListener('click', function (e) {
        if (ytVid.closest('.edu-pane').classList.contains('hidden')) return;
        var pending = !ytQuickBox.classList.contains('hidden') && ytQuick.pending();
        if (!pending && (ytIdEl.value || eduIdEl.value)) return;
        e.preventDefault();
        ytSay(pending ? 'Linki yapıştırdın ama eklemedin: önce "Kütüphaneye ekle ve seç"e bas.' : 'Önce bir video seç ya da hızlı link ekle.', true);
        ytMsgEl.scrollIntoView({ block:'center', behavior:'smooth' });
    });

    // ── İsimsiz görev kaydını engelle ──
    // Ne müfredat/kaynak bağlantısı ne de manuel ders/konu adı varsa kaydetme.
    var scheduleFormEl = document.getElementById('scheduleFormV3');
    if (scheduleFormEl) {
        scheduleFormEl.addEventListener('submit', function (e) {
            var hasEdu = !!eduIdEl.value;
            // Güvenlik ağı: manuel yazılan konu müfredatla TAM eşleşiyorsa otomatik
            // bağla — öğretmen listeden seçmeyi unutsa bile orphan kayıt oluşmaz.
            if (!hasEdu && MAN_TOPICS && (ctEl.value || '').trim()) {
                var qn = manNorm(ctEl.value), sn = manNorm(csEl.value);
                var exact = MAN_TOPICS.find(function(x){ return x.tn === qn && (!sn || x.sn === sn); })
                         || MAN_TOPICS.find(function(x){ return x.tn === qn; });
                if (exact) { setChosen(exact.id, exact.s, exact.t); hasEdu = true; }
            }
            var hasManual = (csEl.value || '').trim() !== '' || (ctEl.value || '').trim() !== '';
            if (!hasEdu && !hasManual) {
                e.preventDefault();
                var mtab = document.querySelector('.edu-tab[data-etab="manuel"]');
                if (mtab) mtab.click();
                if (manError) manError.classList.remove('hidden');
                if (manSubj) manSubj.focus();
            }
        });
    }

    // ── scripts.php'nin çağıracağı global yardımcılar ──
    window.eduTaskReset = function () {
        setChosen('', '', '');
        setManualLock(false);
        if (manError) manError.classList.add('hidden');
        if (catSel) catSel.value = '';
        if (subjSel) { subjSel.innerHTML = '<option value="" disabled selected>Ders...</option>'; subjSel.disabled = true; }
        resetTopicSel('Önce kategori ve ders seçin...');
        if (resSel) resSel.value = '';
        if (resTopicSel) { resTopicSel.innerHTML = '<option value="" disabled selected>Önce kaynak seçin...</option>'; resTopicSel.disabled = true; }
        ytCat.value = ''; ytFillSubj(); ytResetVideos('Önce alan ve ders seçin...');
        ytSay(''); ytQuick.reset(); ytQuickToggle(false);
        if (manSubj) manSubj.value = '';
        if (manTopic) manTopic.value = '';
        var tnEl = document.getElementById('taskNoteV3');
        if (tnEl) tnEl.value = '';
        videoMode(false);
        // Varsayılan sekme: Müfredattan
        var first = document.querySelector('.edu-tab[data-etab="mufredat"]');
        if (first) first.click();
    };
    // Düzenlemede: görevi KÖKENİNE GÖRE doğru sekmede, seçimleri dolu aç.
    //   YouTube videosu -> YouTube sekmesi (alan + ders + video seçili)
    //   kaynak bağlı  -> Kaynaktan sekmesi (kaynak + konu seçili)
    //   müfredat bağlı -> Müfredattan sekmesi (kategori/ders/konu seçili)
    //   manuel        -> Manuel sekmesi (alanlar serbestçe düzenlenebilir)
    var prefillSeq = 0; // hızlı ardışık açılışlarda bayat fetch'in seçimi ezmesini önler
    window.eduTaskPrefill = function (item) {
        window.eduTaskReset();
        var seq = ++prefillSeq;
        var eduId = item.edu_topic_id || '';
        var subj, top;
        if (eduId) {
            // Müfredat/kaynak bağlı — okunur adları önce edu alanlarından al (otorite kaynağı)
            subj = item.edu_subject_name || item.custom_subject || item.subject_name || '';
            top  = item.edu_topic_name   || item.custom_topic   || item.topic_name   || '';
        } else {
            subj = item.custom_subject || item.subject_name || '';
            top  = item.custom_topic  || item.topic_name   || '';
        }
        setChosen(eduId, subj, top, item.resource_title || '', item.resource_id || '', item.resource_type || '', item.yt_library_id || '');
        if (manSubj)  manSubj.value  = subj;
        if (manTopic) manTopic.value = top;
        var tnEl = document.getElementById('taskNoteV3');
        if (tnEl) tnEl.value = item.task_note || '';
        // Kayıt video göreviyse (resource_type gelmese bile) video modunu koru
        if (item.action_type === 'video') videoMode(true);
        setManualLock(!!eduId); // bağlıyken Manuel sekmesine geçilirse alanlar kilitli görünür

        if (item.yt_library_id) {
            // YOUTUBE: videonun alan/dersi konusundan bulunur
            var ytab = document.querySelector('.edu-tab[data-etab="youtube"]');
            if (ytab) ytab.click();
            fetch(API + '?action=topic_info&topic_id=' + encodeURIComponent(eduId), {credentials:'same-origin'})
                .then(function(r){ return r.json(); })
                .then(function (j) {
                    if (seq !== prefillSeq || !j.ok || !j.data) return;
                    return ytSelect(item.yt_library_id, j.data.category_id, j.data.subject_id, item.resource_title);
                }).catch(function(){});
        } else if (item.resource_id) {
            // KAYNAKTAN: sekmeyi aç, kaynağı ve konusunu önceden seç
            var ktab = document.querySelector('.edu-tab[data-etab="kaynak"]');
            if (ktab) ktab.click();
            loadResources().then(function () {
                if (seq !== prefillSeq) return;
                resSel.value = String(item.resource_id);
                if (resSel.value !== String(item.resource_id)) return; // kaynak listede yok (silinmiş olabilir)
                return loadResourceTopics(item.resource_id).then(function () {
                    if (seq !== prefillSeq || !eduId) return;
                    resTopicSel.value = String(eduId);
                });
            });
        } else if (eduId) {
            // MÜFREDATTAN: (reset zaten bu sekmeyi açtı) kategori/ders/konuyu önceden seç
            fetch(API + '?action=topic_info&topic_id=' + encodeURIComponent(eduId), {credentials:'same-origin'})
                .then(function(r){ return r.json(); })
                .then(function (j) {
                    if (seq !== prefillSeq || !j.ok || !j.data) return;
                    var info = j.data;
                    return loadCats().then(function () {
                        if (seq !== prefillSeq) return;
                        catSel.value = String(info.category_id);
                        return loadSubjects(info.category_id);
                    }).then(function () {
                        if (seq !== prefillSeq) return;
                        subjSel.value = String(info.subject_id);
                        return loadTopics(info.subject_id, info.lesson_name);
                    }).then(function () {
                        if (seq !== prefillSeq) return;
                        topicLabel.textContent = info.topic_name;
                        topicLabel.className = 'truncate text-slate-700 font-semibold';
                    });
                }).catch(function(){});
        } else {
            // MANUEL: alanlar açık, doğrudan düzenlenebilir
            var mtab = document.querySelector('.edu-tab[data-etab="manuel"]');
            if (mtab) mtab.click();
        }
    };

    loadCats(); // ilk açılış için hazırla
})();
</script>
