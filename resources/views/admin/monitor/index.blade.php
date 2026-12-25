@extends('layouts.admin')

@section('title', 'Monitor: ' . $exam->title . ' — CBT Pro')

@section('content')
<div class="page-header">
    <div>
        <h1>Monitor Pengawas — {{ $exam->title }}</h1>
        <p class="page-subtitle">
            Token aktif: <span class="token-chip">{{ $exam->token }}</span> ·
            Statistik diperbarui otomatis tiap 10 detik (cache Redis 5 detik).
        </p>
    </div>
    <div class="row-actions">
        <a href="{{ route('admin.exams.export', $exam) }}" class="btn btn-success btn-sm">Ekspor Nilai CSV</a>
        @if(auth()->user()->isAdmin())
            <a href="{{ route('admin.exams.questions.index', $exam) }}" class="btn btn-secondary btn-sm">Bank Soal</a>
        @endif
        <a href="{{ route('admin.dashboard') }}" class="btn btn-secondary btn-sm">← Kembali</a>
    </div>
</div>

<div class="kpi-grid kpi-grid-6">
    <div class="card kpi-card">
        <div class="kpi-label">Total Peserta Masuk</div>
        <div class="kpi-value" id="kpi-total">{{ number_format($summary['total_sessions']) }}</div>
    </div>
    <div class="card kpi-card">
        <div class="kpi-label">Online (90 dtk terakhir)</div>
        <div class="kpi-value" id="kpi-online" style="color:var(--success);">{{ number_format($summary['online_now']) }}</div>
    </div>
    <div class="card kpi-card">
        <div class="kpi-label">Sedang Mengerjakan</div>
        <div class="kpi-value" id="kpi-progress" style="color:var(--primary);">{{ number_format($summary['in_progress']) }}</div>
    </div>
    <div class="card kpi-card">
        <div class="kpi-label">Sudah Selesai</div>
        <div class="kpi-value" id="kpi-submitted">{{ number_format($summary['submitted']) }}</div>
    </div>
    <div class="card kpi-card">
        <div class="kpi-label">Rata-rata Nilai</div>
        <div class="kpi-value" id="kpi-avg">{{ $summary['avg_score'] !== null ? number_format($summary['avg_score'], 2) : '—' }}</div>
    </div>
    <div class="card kpi-card">
        <div class="kpi-label">Total Pindah Tab</div>
        <div class="kpi-value" id="kpi-violations" style="color:{{ $summary['total_violations'] > 0 ? 'var(--danger)' : 'var(--text)' }};">
            {{ number_format($summary['total_violations']) }}
        </div>
    </div>
</div>

<div class="card">
    <div class="card-header">
        <h2 class="card-title">Status Peserta ({{ number_format($sessions->total()) }})</h2>
        <form method="GET" action="{{ route('admin.exams.monitor', $exam) }}" class="filter-bar">
            <input type="text" name="q" value="{{ $search }}" class="input" style="width:190px; padding:7px 10px;" placeholder="Cari nama / NISN...">
            <select name="status" class="select" style="width:150px; padding:7px 10px;">
                <option value="">Semua Status</option>
                <option value="in_progress" {{ $statusFilter === 'in_progress' ? 'selected' : '' }}>Mengerjakan</option>
                <option value="submitted" {{ $statusFilter === 'submitted' ? 'selected' : '' }}>Selesai</option>
                <option value="force_submitted" {{ $statusFilter === 'force_submitted' ? 'selected' : '' }}>Paksa Selesai</option>
            </select>
            <button type="submit" class="btn btn-sm btn-secondary">Filter</button>
        </form>
    </div>

    <div class="table-wrap">
        <table class="table">
            <thead>
                <tr>
                    <th>Peserta</th>
                    <th>Status</th>
                    <th>Progress</th>
                    <th>Sisa Waktu</th>
                    <th>Pindah Tab</th>
                    <th>Nilai</th>
                    <th>Terakhir Aktif</th>
                    <th>Kontrol Pengawas</th>
                </tr>
            </thead>
            <tbody>
                @forelse($sessions as $s)
                    <tr>
                        <td>
                            <div style="font-weight:700;">{{ $s->user?->name ?? '-' }}</div>
                            <div style="font-size:12px; color:var(--text-muted);" class="mono">
                                {{ $s->user?->username }} {{ $s->user?->classroom ? '· ' . $s->user->classroom : '' }}
                            </div>
                        </td>
                        <td>
                            @if($s->status === 'in_progress')
                                <span class="badge badge-blue">Mengerjakan</span>
                            @elseif($s->status === 'submitted')
                                <span class="badge badge-green">Selesai</span>
                            @else
                                <span class="badge badge-amber">Otomatis/Paksa</span>
                            @endif
                        </td>
                        <td class="mono">{{ $s->answered_count }}/{{ $exam->total_questions }}</td>
                        <td class="mono">
                            @if($s->isFinished())
                                —
                            @else
                                @php $rem = $s->remainingSeconds(); @endphp
                                {{ sprintf('%02d:%02d', intdiv($rem, 60), $rem % 60) }}
                            @endif
                        </td>
                        <td>
                            <span class="badge {{ $s->violation_count > 0 ? 'badge-red' : 'badge-gray' }}">
                                {{ $s->violation_count }}
                            </span>
                        </td>
                        <td class="mono" style="font-weight:700;">
                            {{ $s->score_total !== null ? number_format((float) $s->score_total, 2) : '—' }}
                        </td>
                        <td style="font-size:12px; color:var(--text-muted);">
                            {{ $s->last_seen_at?->diffForHumans() ?? '—' }}
                        </td>
                        <td>
                            <div class="row-actions">
                                @if(! $s->isFinished())
                                    <form method="POST" action="{{ route('admin.sessions.reset-login', $s) }}">
                                        @csrf
                                        <button type="submit" class="btn btn-sm btn-secondary" title="Izinkan login dari perangkat baru">Reset Login</button>
                                    </form>
                                    <form method="POST" action="{{ route('admin.sessions.extend-time', $s) }}">
                                        @csrf
                                        <input type="hidden" name="minutes" value="10">
                                        <button type="submit" class="btn btn-sm btn-secondary">+10 mnt</button>
                                    </form>
                                    <form method="POST" action="{{ route('admin.sessions.force-submit', $s) }}" onsubmit="return confirm('Paksa selesai sesi ini?')">
                                        @csrf
                                        <button type="submit" class="btn btn-sm btn-danger-outline">Paksa Selesai</button>
                                    </form>
                                @else
                                    @if($hasEssay)
                                        <a href="{{ route('admin.sessions.essay', $s) }}" class="btn btn-sm btn-primary">Koreksi Esai</a>
                                    @endif
                                    <form method="POST" action="{{ route('admin.sessions.reopen', $s) }}" onsubmit="return confirm('Buka kembali sesi peserta ini?')">
                                        @csrf
                                        <button type="submit" class="btn btn-sm btn-secondary">Buka Ulang</button>
                                    </form>
                                @endif
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="8" style="text-align:center; padding:32px; color:var(--text-muted);">Belum ada peserta yang memulai ujian ini.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if($sessions->hasPages())
        <div class="pagination-wrap">{{ $sessions->links() }}</div>
    @endif
</div>
@endsection

@push('scripts')
<script>
(() => {
    const url = @json(route('admin.exams.monitor.stats', $exam));
    const fmt = (n) => new Intl.NumberFormat('id-ID').format(n ?? 0);

    setInterval(async () => {
        try {
            const res = await fetch(url, { headers: { 'Accept': 'application/json' } });
            if (!res.ok) return;
            const d = await res.json();
            document.getElementById('kpi-total').textContent = fmt(d.total_sessions);
            document.getElementById('kpi-online').textContent = fmt(d.online_now);
            document.getElementById('kpi-progress').textContent = fmt(d.in_progress);
            document.getElementById('kpi-submitted').textContent = fmt(d.submitted);
            document.getElementById('kpi-avg').textContent = d.avg_score !== null ? Number(d.avg_score).toFixed(2) : '—';
            document.getElementById('kpi-violations').textContent = fmt(d.total_violations);
        } catch (_) {}
    }, 10000);
})();
</script>
@endpush
