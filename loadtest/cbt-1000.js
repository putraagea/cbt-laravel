import http from 'k6/http';
import { check, sleep } from 'k6';
import { Rate, Trend } from 'k6/metrics';

/**
 * Simulasi 1.000 peserta CBT bersamaan (Laravel + MySQL + Redis).
 *
 * Persiapan sebelum menjalankan:
 *   php artisan cbt:seed-loadtest --users=1000 --questions=50
 *
 * Jalankan:
 *   k6 run -e BASE_URL=http://localhost:8080 -e EXAM_ID=1 -e TOKEN=LOAD99 loadtest/cbt-1000.js
 */

const BASE_URL = __ENV.BASE_URL || 'http://localhost:8080';
const EXAM_ID = __ENV.EXAM_ID || '1';
const TOKEN = __ENV.TOKEN || 'LOAD99';
const PASSWORD = __ENV.PASSWORD || 'loadtest123';

const syncErrorRate = new Rate('cbt_sync_errors');
const startDuration = new Trend('cbt_start_duration_ms');
const syncDuration = new Trend('cbt_sync_duration_ms');

export const options = {
    stages: [
        { duration: '1m', target: 300 },   // Gelombang awal masuk
        { duration: '1m', target: 1000 },  // Puncak 1.000 peserta bersamaan
        { duration: '3m', target: 1000 },  // Menjawab soal + auto-save batching
        { duration: '30s', target: 0 },    // Selesai & submit bertahap
    ],
    thresholds: {
        http_req_failed: ['rate<0.02'],
        http_req_duration: ['p(95)<1200'],
        cbt_sync_errors: ['rate<0.01'],
    },
};

function extractCsrf(html) {
    const match = html.match(/name="csrf-token" content="([^"]+)"/)
        || html.match(/name="_token" value="([^"]+)"/);
    return match ? match[1] : '';
}

function extractDeviceToken(html) {
    const match = html.match(/deviceToken:\s*"([^"]+)"/);
    return match ? match[1] : '';
}

function extractQuestionIds(html) {
    const match = html.match(/const QUESTIONS = (\[.*?\]);/s);
    if (!match) return [];
    try {
        return JSON.parse(match[1]).map((q) => q.id);
    } catch (_) {
        return [];
    }
}

export default function () {
    const vuIndex = ((__VU - 1) % 1000) + 1;
    const username = 'LT' + String(vuIndex).padStart(4, '0');
    const jar = http.cookieJar();

    // 1. Buka halaman login
    const loginPage = http.get(`${BASE_URL}/`);
    check(loginPage, { 'login page 200': (r) => r.status === 200 });
    let csrf = extractCsrf(loginPage.body);

    // 2. Login peserta
    const loginRes = http.post(`${BASE_URL}/login`, {
        _token: csrf,
        username,
        password: PASSWORD,
    }, { redirects: 5 });
    check(loginRes, { 'login redirected to exams': (r) => r.status === 200 && r.url.includes('/ujian') });
    csrf = extractCsrf(loginRes.body) || csrf;

    // 3. Mulai ujian dengan token (Redis cache hit untuk paket soal)
    const startT0 = Date.now();
    const takePage = http.post(`${BASE_URL}/ujian/mulai/${EXAM_ID}`, {
        _token: csrf,
        token: TOKEN,
    }, { redirects: 5 });
    startDuration.add(Date.now() - startT0);

    const sessionMatch = takePage.url.match(/\/ujian\/sesi\/(\d+)/);
    if (!sessionMatch) {
        syncErrorRate.add(true);
        sleep(2);
        return;
    }
    const sessionId = sessionMatch[1];
    csrf = extractCsrf(takePage.body) || csrf;
    const deviceToken = extractDeviceToken(takePage.body);
    const questionIds = extractQuestionIds(takePage.body);
    const choices = ['A', 'B', 'C', 'D', 'E'];

    // 4. Simulasi batch auto-save (seperti browser tiap beberapa jawaban)
    for (let batch = 0; batch < 4; batch++) {
        sleep(3 + Math.random() * 4);
        const startIdx = batch * 5;
        const payloadAnswers = questionIds.slice(startIdx, startIdx + 5).map((qId, i) => ({
            question_id: qId,
            selected_option: choices[(vuIndex + batch + i) % choices.length],
            essay_answer: null,
            is_flagged: i === 4 && batch === 1,
        }));

        const t0 = Date.now();
        const syncRes = http.post(
            `${BASE_URL}/ujian/sesi/${sessionId}/sync`,
            JSON.stringify({ answers: payloadAnswers }),
            {
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrf,
                    'X-Device-Token': deviceToken,
                },
            }
        );
        syncDuration.add(Date.now() - t0);
        const ok = syncRes.status === 200;
        syncErrorRate.add(!ok);
        check(syncRes, { 'sync ok': (r) => r.status === 200 });
    }

    // 5. Kumpulkan ujian
    const submitRes = http.post(`${BASE_URL}/ujian/sesi/${sessionId}/submit`, {
        _token: csrf,
    }, { redirects: 5 });
    check(submitRes, { 'submit ok': (r) => r.status === 200 && r.url.includes('/hasil') });

    sleep(1);
}
