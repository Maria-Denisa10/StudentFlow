/**
 * StudentFlow - Conflict Detector Independent, Offline & Dinamic
 * Scanează în timp real intervalele orare din toate cele 4 pagini:
 * studiu.html, alimentatie.html, munca.html, sport.html
 */

const CONFLICT_PAGES_CONFIG = {
    studiu: { file: 'studiu.html', title: 'Workspace Studiu (Planer)', storageKey: 'studentflow_current_study_simplified' },
    orar: { file: 'studiu.html', title: 'Workspace Studiu (Orar Facultate)', storageKey: 'studentflow_current_orar' },
    alimentatie: { file: 'alimentatie.html', title: 'Workspace Alimentație', storageKey: 'studentflow_current_table' },
    munca: { file: 'munca.html', title: 'Workspace Muncă', storageKey: 'studentflow_work_tasks' },
    sport: { file: 'sport.html', title: 'Workspace Sportiv', storageKey: 'studentflow_current_sport_list' }
};

/**
 * Setează data curentă a sistemului
 */
function getTodayDateString() {
    const d = new Date();
    const year = d.getFullYear();
    const month = String(d.getMonth() + 1).padStart(2, '0');
    const day = String(d.getDate()).padStart(2, '0');
    return `${year}-${month}-${day}`;
}

/**
 * Returnează ziua săptămânii în limba română (pentru verificare orar)
 */
function getTodayDayNameRo() {
    const zile = ["Duminică", "Luni", "Marți", "Miercuri", "Joi", "Vineri", "Sâmbătă"];
    return zile[new Date().getDay()];
}

/**
 * Parsează un interval orar (ex: "08:00 - 09:30") sau o oră fixă (ex: "08:30") în minute
 */
function parseTimeToMinutes(timeStr) {
    if (!timeStr) return null;
    timeStr = timeStr.trim().replace(/\s+/g, '');
    
    if (timeStr.includes('-')) {
        const parts = timeStr.split('-');
        const startParts = parts[0].split(/[:.]/);
        const endParts = parts[1].split(/[:.]/);
        
        if (startParts.length >= 2 && endParts.length >= 2) {
            const start = parseInt(startParts[0]) * 60 + parseInt(startParts[1]);
            const end = parseInt(endParts[0]) * 60 + parseInt(endParts[1]);
            return { start, end };
        }
    }
    
    const singleParts = timeStr.split(/[:.]/);
    if (singleParts.length >= 2) {
        const start = parseInt(singleParts[0]) * 60 + parseInt(singleParts[1]);
        return { start, end: start + 30 }; // Presupunem o durată implicită de 30 minute
    }
    
    return null;
}

/**
 * Verifică suprapunerea a două intervale
 */
function checkTimeOverlap(int1, int2) {
    if (!int1 || !int2) return false;
    return (int1.start < int2.end) && (int2.start < int1.end);
}

/**
 * Scanează toate stocurile din localStorage pentru a detecta primul conflict
 */
function detectGlobalTimeConflict(newTimeStr, currentPageKey, currentItemIndex) {
    const targetInterval = parseTimeToMinutes(newTimeStr);
    if (!targetInterval) return null;

    const todayStr = getTodayDateString();
    const todayDayName = getTodayDayNameRo();

    for (const [pageKey, config] of Object.entries(CONFLICT_PAGES_CONFIG)) {
        const rawData = localStorage.getItem(config.storageKey);
        if (!rawData) continue;

        try {
            const items = JSON.parse(rawData);
            if (!Array.isArray(items)) continue;

            for (let idx = 0; idx < items.length; idx++) {
                // Sărim peste verificarea propriului element editat pe aceeași pagină
                if (pageKey === currentPageKey && idx === currentItemIndex) continue;

                const item = items[idx];
                let itemTimeStr = "";
                let itemTitle = "";
                let dateMatches = true;

                // Mapăm datele în funcție de cheile unice ale fiecărei pagini
                if (pageKey === 'studiu') {
                    itemTimeStr = item.interval;
                    itemTitle = item.materie;
                    // Planerul zilnic este pentru azi, deci dateMatches este implicit adevărat
                } else if (pageKey === 'orar') {
                    itemTimeStr = item.interval;
                    itemTitle = `Curs: ${item.disciplina} (${item.tip})`;
                    // Orarul se potrivește doar dacă este ziua corespunzătoare
                    dateMatches = (item.zi === todayDayName);
                } else if (pageKey === 'alimentatie') {
                    itemTimeStr = item.ora;
                    itemTitle = item.tip;
                } else if (pageKey === 'munca') {
                    itemTimeStr = item.interval_orar;
                    itemTitle = item.nume;
                } else if (pageKey === 'sport') {
                    itemTimeStr = item.ora || item.interval || "";
                    itemTitle = item.tip_activitate;
                    // Verificăm dacă activitatea sportivă este programată pentru azi
                    if (item.data && item.data !== todayStr) {
                        dateMatches = false;
                    }
                }

                if (!itemTimeStr || !itemTitle || !dateMatches) continue;

                const existingInterval = parseTimeToMinutes(itemTimeStr);
                if (existingInterval && checkTimeOverlap(targetInterval, existingInterval)) {
                    return {
                        pageTitle: config.title,
                        file: config.file,
                        taskName: itemTitle,
                        interval: itemTimeStr
                    };
                }
            }
        } catch (e) {
            console.error("Eroare la scanarea conflictelor din " + pageKey, e);
        }
    }
    return null;
}

/**
 * Afișează modalul de conflict generat dinamic cu Tailwind CSS
 */
function showConflictModal(conflict, onContinue, onCancel) {
    const oldModal = document.getElementById('globalConflictModal');
    if (oldModal) oldModal.remove();

    const modalHTML = `
        <div id="globalConflictModal" class="fixed inset-0 bg-black/50 backdrop-blur-xs z-[9999] flex items-center justify-center opacity-0 transition-opacity duration-200">
            <div class="bg-white border border-slate-200 rounded-2xl p-6 max-w-md w-full mx-4 shadow-2xl transform scale-95 transition-transform duration-200">
                <div class="w-12 h-12 rounded-full bg-orange-100 text-[#FC5200] flex items-center justify-center mb-4">
                    <i class="fa-solid fa-triangle-exclamation text-xl animate-bounce"></i>
                </div>
                <h3 class="text-base font-extrabold text-slate-900 mb-2">Suprapunere de Interval Detectată!</h3>
                <p class="text-xs text-slate-600 mb-4 leading-relaxed">
                    Intervalul selectat se suprapune cu sarcina <strong class="text-slate-800">"${conflict.taskName}" (${conflict.interval})</strong> programată deja în secțiunea <strong class="text-[#FC5200]">${conflict.pageTitle}</strong>.
                </p>
                <div class="flex flex-col gap-2 pt-3 border-t border-slate-100">
                    <div class="flex items-center justify-between gap-2">
                        <button id="btnContinueConflict" class="flex-1 px-4 py-2 bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-bold rounded-xl transition duration-200 cursor-pointer">
                            Continuă oricum
                        </button>
                        <button id="btnCancelConflict" class="flex-1 px-4 py-2 bg-red-600 hover:bg-red-700 text-white text-xs font-bold rounded-xl transition duration-200 cursor-pointer">
                            Anulează
                        </button>
                    </div>
                    <a href="${conflict.file}" class="w-full py-2.5 bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold rounded-xl transition duration-200 flex items-center justify-center gap-1.5 shadow-sm shadow-indigo-100">
                        <i class="fa-solid fa-arrow-up-right-from-square"></i> Mergi la pagina respectivă pentru a schimba ora
                    </a>
                </div>
            </div>
        </div>
    `;

    document.body.insertAdjacentHTML('beforeend', modalHTML);
    const modal = document.getElementById('globalConflictModal');
    
    setTimeout(() => {
        modal.classList.remove('opacity-0');
        modal.querySelector('div').classList.remove('scale-95');
    }, 10);

    document.getElementById('btnContinueConflict').addEventListener('click', () => {
        closeGlobalConflictModal();
        if (onContinue) onContinue();
    });

    document.getElementById('btnCancelConflict').addEventListener('click', () => {
        closeGlobalConflictModal();
        if (onCancel) onCancel();
    });
}

function closeGlobalConflictModal() {
    const modal = document.getElementById('globalConflictModal');
    if (!modal) return;
    modal.classList.add('opacity-0');
    modal.querySelector('div').classList.add('scale-95');
    setTimeout(() => modal.remove(), 200);
}