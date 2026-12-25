@extends('layouts.app')

@section('title', $exam->title . ' — Ruang Ujian')

@section('body')
<header class="exam-topbar">
    <div style="display:flex; align-items:center; gap:12px; min-width:0;">
        <span class="brand-mark" style="width:30px; height:30px; font-size:12px;">CB</span>
        <div style="min-width:0;">
            <div style="font-weight:700; font-size:14.5px; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; max-width:340px;">
                {{ $exam->title }}
            </div>
            <div style="font-size:12px; color:var(--text-muted);">
                {{ auth()->user()->name }} · <span class="mono">{{ auth()->user()->username }}</span>
            </div>
        </div>
    </div>

    <div style="display:flex; align-items:center; gap:10px; flex-wrap:wrap;">
        <span id="sync-status" class="sync-pill" role="status" aria-live="polite">Tersimpan</span>
        @if($exam->max_violations > 0)
            <span id="violation-badge" class="badge badge-gray" title="Batas pindah tab">
                Tab: <span id="violation-count" class="mono">{{ $session->violation_count }}</span>/{{ $exam->max_violations }}
            </span>
        @endif
        <div id="exam-timer" class="exam-timer" aria-label="Sisa waktu">--:--:--</div>
        <button type="button" class="btn btn-success btn-sm" id="btn-open-submit">Selesai</button>
    </div>
</header>

<div id="warning-banner" class="alert alert-warning" style="display:none; max-width:1280px; margin:14px auto 0; border-radius:10px;"></div>

<main class="exam-layout">
    <section class="card question-card" aria-live="polite">
        <div class="question-header">
            <div class="question-number-badge">
                <span class="question-number-pill" id="q-number-pill">Soal 1</span>
                <span style="color:var(--text-muted); font-weight:500; font-size:13.5px;" id="q-meta"></span>
            </div>
            <button type="button" class="btn btn-warning btn-sm" id="btn-flag">
                Ragu-ragu
            </button>
        </div>

        <div id="q-body" class="question-body"></div>
        <img id="q-image" class="question-image" alt="Gambar soal" style="display:none;">

        <div id="q-options" class="options-list"></div>

        <div id="q-essay-wrap" style="display:none;">
            <label for="q-essay-input" style="display:block; font-size:13px; font-weight:600; color:var(--text-secondary); margin-bottom:8px;">
                Tuliskan jawaban esai Anda:
            </label>
            <textarea id="q-essay-input" class="textarea" rows="7" placeholder="Ketik jawaban dengan jelas dan terstruktur..."></textarea>
            <div class="field-hint" style="margin-top:6px;">Jawaban tersimpan otomatis di perangkat dan disinkronkan berkala ke server.</div>
        </div>

        <div class="question-footer">
            <button type="button" class="btn btn-secondary" id="btn-prev">← Sebelumnya</button>
            <div style="font-size:12px; color:var(--text-muted);" class="hide-sm">
                Pintasan: <span class="mono">A-E</span> pilih · <span class="mono">R</span> ragu-ragu · <span class="mono">←/→</span> pindah soal
            </div>
            <button type="button" class="btn btn-primary" id="btn-next">Berikutnya →</button>
        </div>
    </section>

    <aside class="card nav-panel" aria-label="Navigasi Nomor Soal">
        <div style="display:flex; justify-content:space-between; align-items:center;">
            <strong style="font-size:14.5px;">Navigasi Soal</strong>
            <span class="mono" style="font-size:12.5px; color:var(--text-secondary);" id="progress-label">0/{{ count($questions) }}</span>
        </div>
        <div class="progress-track">
            <div class="progress-fill" id="progress-fill" style="width:0%;"></div>
        </div>

        <div class="nav-grid" id="nav-grid"></div>

        <div class="nav-legend">
            <div class="legend-item"><span class="legend-swatch answered"></span> Terjawab</div>
            <div class="legend-item"><span class="legend-swatch flagged"></span> Ragu-ragu</div>
            <div class="legend-item"><span class="legend-swatch current"></span> Dibuka</div>
            <div class="legend-item"><span class="legend-swatch"></span> Kosong</div>
        </div>

        <button type="button" class="btn btn-success btn-block" id="btn-sidebar-submit">
            Kumpulkan Ujian
        </button>
    </aside>
</main>

<!-- Confirmation Modal -->
<div class="modal-backdrop" id="submit-modal" role="dialog" aria-modal="true" aria-labelledby="submit-modal-title">
    <div class="modal-card">
        <h2 id="submit-modal-title" style="font-size:20px; margin-bottom:6px;">Konfirmasi Selesai Ujian</h2>
        <p style="margin:0; font-size:14px; color:var(--text-secondary);">
            Periksa kembali ringkasan jawaban Anda sebelum mengumpulkan. Setelah dikumpulkan, jawaban tidak dapat diubah.
        </p>

        <div class="modal-stats">
            <div class="modal-stat">
                <strong id="stat-answered" style="color:var(--success);">0</strong>
                <span>Terjawab</span>
            </div>
            <div class="modal-stat">
                <strong id="stat-flagged" style="color:var(--warning);">0</strong>
                <span>Ragu-ragu</span>
            </div>
            <div class="modal-stat">
                <strong id="stat-blank" style="color:var(--danger);">0</strong>
                <span>Kosong</span>
            </div>
        </div>

        <div style="display:flex; gap:10px; justify-content:flex-end;">
            <button type="button" class="btn btn-secondary" id="btn-cancel-submit">Kembali Mengerjakan</button>
            <form method="POST" action="{{ route('student.sessions.submit', $session) }}" id="submit-form">
                @csrf
                <input type="hidden" name="answers_json" id="submit-answers-json" value="[]">
                <button type="submit" class="btn btn-success" id="btn-confirm-submit">Ya, Kumpulkan</button>
            </form>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
(() => {
    const CONFIG = {
        sessionId: @json($session->id),
        deviceToken: @json($deviceToken),
        csrfToken: @json(csrf_token()),
        syncUrl: @json(route('student.sessions.sync', $session)),
        violationUrl: @json(route('student.sessions.violation', $session)),
        maxViolations: @json((int) $exam->max_violations),
        serverNowMs: Date.parse(@json($serverNowIso)),
        expiresAtMs: Date.parse(@json($expiresAtIso)),
        storageKey: 'cbt_session_' + @json($session->id),
    };

    const QUESTIONS = @json($questions);
    const INITIAL_ANSWERS = @json($existingAnswers);

    // Server clock offset keeps countdown immune to client clock adjustments
    let serverOffsetMs = CONFIG.serverNowMs - Date.now();
    let expiresAtMs = CONFIG.expiresAtMs;
    let currentIndex = 0;
    let answers = {};
    let dirtyIds = new Set();
    let syncTimer = null;
    let isSyncing = false;
    let isSubmitting = false;
    let lastViolationAt = 0;

    // Load server answers first, then merge any newer unsynced localStorage backup
    for (const q of QUESTIONS) {
        const init = INITIAL_ANSWERS[q.id] || {};
        answers[q.id] = {
            question_id: q.id,
            selected_option: init.selected_option || null,
            essay_answer: init.essay_answer || '',
            is_flagged: Boolean(init.is_flagged),
        };
    }

    try {
        const cached = JSON.parse(localStorage.getItem(CONFIG.storageKey) || 'null');
        if (cached && cached.answers) {
            for (const qId of (cached.dirtyIds || [])) {
                if (answers[qId] && cached.answers[qId]) {
                    answers[qId] = { ...answers[qId], ...cached.answers[qId], question_id: Number(qId) };
                    dirtyIds.add(Number(qId));
                }
            }
            if (typeof cached.currentIndex === 'number' && cached.currentIndex >= 0 && cached.currentIndex < QUESTIONS.length) {
                currentIndex = cached.currentIndex;
            }
        }
    } catch (_) {}

    const el = (id) => document.getElementById(id);
    const syncPill = el('sync-status');
    const timerEl = el('exam-timer');
    const warningBanner = el('warning-banner');
    const navGrid = el('nav-grid');

    function persistLocal() {
        try {
            localStorage.setItem(CONFIG.storageKey, JSON.stringify({
                answers,
                dirtyIds: Array.from(dirtyIds),
                currentIndex,
                updatedAt: Date.now(),
            }));
        } catch (_) {}
    }

    function setSyncState(label, cls) {
        syncPill.textContent = label;
        syncPill.className = 'sync-pill' + (cls ? ' ' + cls : '');
    }

    function showWarning(msg) {
        warningBanner.textContent = msg;
        warningBanner.style.display = 'block';
    }

    function isAnswered(q) {
        const a = answers[q.id];
        if (!a) return false;
        if (q.type === 'mcq') return Boolean(a.selected_option);
        return Boolean(a.essay_answer && a.essay_answer.trim().length > 0);
    }

    function computeStats() {
        let answered = 0;
        let flagged = 0;
        for (const q of QUESTIONS) {
            if (isAnswered(q)) answered++;
            if (answers[q.id]?.is_flagged) flagged++;
        }
        return {
            answered,
            flagged,
            blank: Math.max(0, QUESTIONS.length - answered),
        };
    }

    function buildNavGrid() {
        const frag = document.createDocumentFragment();
        QUESTIONS.forEach((q, idx) => {
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'nav-btn';
            btn.textContent = String(idx + 1);
            btn.dataset.index = String(idx);
            btn.addEventListener('click', () => goToQuestion(idx));
            frag.appendChild(btn);
        });
        navGrid.innerHTML = '';
        navGrid.appendChild(frag);
        updateNavGrid();
    }

    function updateNavGrid() {
        const buttons = navGrid.querySelectorAll('.nav-btn');
        QUESTIONS.forEach((q, idx) => {
            const btn = buttons[idx];
            if (!btn) return;
            btn.classList.toggle('current', idx === currentIndex);
            btn.classList.toggle('answered', isAnswered(q));
            btn.classList.toggle('flagged', Boolean(answers[q.id]?.is_flagged));
        });
        const stats = computeStats();
        el('progress-label').textContent = `${stats.answered}/${QUESTIONS.length}`;
        const pct = QUESTIONS.length ? Math.round((stats.answered / QUESTIONS.length) * 100) : 0;
        el('progress-fill').style.width = pct + '%';
    }

    function renderQuestion() {
        const q = QUESTIONS[currentIndex];
        if (!q) return;
        const a = answers[q.id];

        el('q-number-pill').textContent = `Soal ${currentIndex + 1} / ${QUESTIONS.length}`;
        el('q-meta').textContent = `${q.type === 'mcq' ? 'Pilihan Ganda' : 'Esai'} · Bobot ${q.points} poin`;
        el('q-body').textContent = q.body;

        const img = el('q-image');
        if (q.image_url) {
            img.src = q.image_url;
            img.style.display = 'block';
        } else {
            img.style.display = 'none';
            img.removeAttribute('src');
        }

        const flagBtn = el('btn-flag');
        flagBtn.classList.toggle('active', Boolean(a.is_flagged));
        flagBtn.textContent = a.is_flagged ? '✓ Ragu-ragu' : 'Ragu-ragu';

        const optionsWrap = el('q-options');
        const essayWrap = el('q-essay-wrap');

        if (q.type === 'mcq') {
            optionsWrap.style.display = 'flex';
            essayWrap.style.display = 'none';
            optionsWrap.innerHTML = '';

            (q.options || []).forEach((opt) => {
                const btn = document.createElement('button');
                btn.type = 'button';
                btn.className = 'option-item' + (a.selected_option === opt.key ? ' selected' : '');
                btn.dataset.key = opt.key;
                btn.dataset.display = opt.display;

                const letter = document.createElement('span');
                letter.className = 'option-letter';
                letter.textContent = opt.display;

                const txt = document.createElement('span');
                txt.style.flex = '1';
                txt.textContent = opt.text;

                btn.appendChild(letter);
                btn.appendChild(txt);
                btn.addEventListener('click', () => selectOption(q.id, opt.key));
                optionsWrap.appendChild(btn);
            });
        } else {
            optionsWrap.style.display = 'none';
            essayWrap.style.display = 'block';
            const textarea = el('q-essay-input');
            textarea.value = a.essay_answer || '';
        }

        el('btn-prev').disabled = currentIndex === 0;
        el('btn-next').textContent = currentIndex === QUESTIONS.length - 1 ? 'Selesai & Kumpulkan' : 'Berikutnya →';
        updateNavGrid();
        persistLocal();
    }

    function markDirty(questionId) {
        dirtyIds.add(questionId);
        persistLocal();
        setSyncState('Menyimpan...', 'saving');
        scheduleSync(1800);
    }

    function selectOption(questionId, key) {
        answers[questionId].selected_option = key;
        markDirty(questionId);
        const buttons = el('q-options').querySelectorAll('.option-item');
        buttons.forEach((b) => b.classList.toggle('selected', b.dataset.key === key));
        updateNavGrid();
    }

    function toggleFlag() {
        const q = QUESTIONS[currentIndex];
        if (!q) return;
        answers[q.id].is_flagged = !answers[q.id].is_flagged;
        markDirty(q.id);
        renderQuestion();
    }

    function goToQuestion(idx) {
        if (idx < 0 || idx >= QUESTIONS.length) return;
        currentIndex = idx;
        renderQuestion();
    }

    function scheduleSync(delayMs) {
        if (syncTimer) clearTimeout(syncTimer);
        syncTimer = setTimeout(() => flushSync(false), delayMs);
    }

    async function flushSync(forceHeartbeat = false) {
        if (isSyncing || isSubmitting) return;
        if (dirtyIds.size === 0 && !forceHeartbeat) return;

        const batchIds = Array.from(dirtyIds);
        const payloadAnswers = batchIds.map((id) => answers[id]).filter(Boolean);

        isSyncing = true;
        try {
            const res = await fetch(CONFIG.syncUrl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': CONFIG.csrfToken,
                    'X-Device-Token': CONFIG.deviceToken,
                },
                body: JSON.stringify({ answers: payloadAnswers }),
            });

            const data = await res.json().catch(() => ({}));

            if (res.status === 410 || res.status === 409) {
                isSubmitting = true;
                try { localStorage.removeItem(CONFIG.storageKey); } catch (_) {}
                window.location.href = data.redirect || window.location.href;
                return;
            }
            if (res.status === 423) {
                setSyncState('Terkunci', 'error');
                showWarning(data.message || 'Sesi ujian Anda sedang aktif di perangkat lain.');
                return;
            }
            if (!res.ok) {
                throw new Error('Sync failed');
            }

            for (const id of batchIds) {
                // Only clear dirty flag if value wasn't modified while request was in flight
                const sent = payloadAnswers.find((x) => x.question_id === id);
                const cur = answers[id];
                if (sent && cur &&
                    sent.selected_option === cur.selected_option &&
                    sent.essay_answer === cur.essay_answer &&
                    sent.is_flagged === cur.is_flagged) {
                    dirtyIds.delete(id);
                }
            }

            if (data.server_now) {
                serverOffsetMs = Date.parse(data.server_now) - Date.now();
            }
            if (data.expires_at) {
                expiresAtMs = Date.parse(data.expires_at);
            }

            persistLocal();
            setSyncState(dirtyIds.size === 0 ? 'Tersimpan' : 'Menyimpan...', dirtyIds.size === 0 ? '' : 'saving');
        } catch (_) {
            setSyncState('Offline (lokal aman)', 'offline');
            scheduleSync(6000);
        } finally {
            isSyncing = false;
        }
    }

    function updateTimer() {
        if (isSubmitting) return;
        const nowServer = Date.now() + serverOffsetMs;
        const remSec = Math.max(0, Math.floor((expiresAtMs - nowServer) / 1000));
        const h = String(Math.floor(remSec / 3600)).padStart(2, '0');
        const m = String(Math.floor((remSec % 3600) / 60)).padStart(2, '0');
        const s = String(remSec % 60).padStart(2, '0');
        timerEl.textContent = `${h}:${m}:${s}`;

        timerEl.classList.toggle('warning', remSec <= 600 && remSec > 180);
        timerEl.classList.toggle('danger', remSec <= 180);

        if (remSec === 0 && !isSubmitting) {
            isSubmitting = true;
            el('submit-answers-json').value = JSON.stringify(Object.values(answers));
            try { localStorage.removeItem(CONFIG.storageKey); } catch (_) {}
            el('submit-form').submit();
        }
    }

    function openSubmitModal() {
        const stats = computeStats();
        el('stat-answered').textContent = String(stats.answered);
        el('stat-flagged').textContent = String(stats.flagged);
        el('stat-blank').textContent = String(stats.blank);
        el('submit-modal').classList.add('open');
    }

    async function reportViolation(type) {
        if (CONFIG.maxViolations <= 0 || isSubmitting) return;
        const now = Date.now();
        if (now - lastViolationAt < 3500) return;
        lastViolationAt = now;

        try {
            const res = await fetch(CONFIG.violationUrl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': CONFIG.csrfToken,
                },
                body: JSON.stringify({ type }),
            });
            const data = await res.json().catch(() => ({}));
            if (typeof data.violation_count === 'number') {
                const vc = el('violation-count');
                if (vc) vc.textContent = String(data.violation_count);
                showWarning(`Peringatan: Terdeteksi berpindah tab/aplikasi (${data.violation_count}/${CONFIG.maxViolations}). Harap tetap berada di halaman ujian.`);
            }
            if (data.force_submitted && data.redirect) {
                isSubmitting = true;
                try { localStorage.removeItem(CONFIG.storageKey); } catch (_) {}
                window.location.href = data.redirect;
            }
        } catch (_) {}
    }

    // Bind UI controls
    el('btn-flag').addEventListener('click', toggleFlag);
    el('btn-prev').addEventListener('click', () => goToQuestion(currentIndex - 1));
    el('btn-next').addEventListener('click', () => {
        if (currentIndex === QUESTIONS.length - 1) openSubmitModal();
        else goToQuestion(currentIndex + 1);
    });
    el('btn-open-submit').addEventListener('click', openSubmitModal);
    el('btn-sidebar-submit').addEventListener('click', openSubmitModal);
    el('btn-cancel-submit').addEventListener('click', () => el('submit-modal').classList.remove('open'));

    el('q-essay-input').addEventListener('input', (e) => {
        const q = QUESTIONS[currentIndex];
        if (!q || q.type !== 'essay') return;
        answers[q.id].essay_answer = e.target.value;
        markDirty(q.id);
        updateNavGrid();
    });

    el('submit-form').addEventListener('submit', () => {
        isSubmitting = true;
        el('submit-answers-json').value = JSON.stringify(Object.values(answers));
        el('btn-confirm-submit').disabled = true;
        el('btn-confirm-submit').textContent = 'Mengumpulkan...';
        try { localStorage.removeItem(CONFIG.storageKey); } catch (_) {}
    });

    // Keyboard shortcuts
    document.addEventListener('keydown', (e) => {
        if (['TEXTAREA', 'INPUT'].includes(document.activeElement?.tagName)) return;
        if (el('submit-modal').classList.contains('open')) return;

        const key = e.key.toUpperCase();
        if (e.key === 'ArrowRight') goToQuestion(currentIndex + 1);
        else if (e.key === 'ArrowLeft') goToQuestion(currentIndex - 1);
        else if (key === 'R') toggleFlag();
        else if (['A', 'B', 'C', 'D', 'E'].includes(key)) {
            const q = QUESTIONS[currentIndex];
            if (q && q.type === 'mcq') {
                const match = (q.options || []).find((o) => o.display === key);
                if (match) selectOption(q.id, match.key);
            }
        }
    });

    // Anti-cheat tab switch detection
    document.addEventListener('visibilitychange', () => {
        if (document.hidden) reportViolation('tab_switch');
    });

    // Heartbeat sync every 30s (keeps live proctor "online_now" accurate & flushes any pending edits)
    setInterval(() => flushSync(true), 30000);
    setInterval(updateTimer, 1000);

    // Retry immediately when network returns
    window.addEventListener('online', () => flushSync(true));
    window.addEventListener('beforeunload', (e) => {
        if (!isSubmitting && dirtyIds.size > 0) {
            e.preventDefault();
            e.returnValue = '';
        }
    });

    buildNavGrid();
    renderQuestion();
    updateTimer();
    if (dirtyIds.size > 0) {
        scheduleSync(1000);
    }
})();
</script>
@endpush
