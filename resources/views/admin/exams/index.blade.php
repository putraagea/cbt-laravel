@extends('layouts.admin')

@section('title', 'Paket Ujian — CBT Pro')

@section('content')
<div class="page-header">
    <div>
        <h1>Paket Ujian &amp; Token</h1>
        <p class="page-subtitle">Atur jadwal, durasi, aturan acak soal, token masuk, dan penghangatan cache Redis.</p>
    </div>
    <a href="{{ route('admin.exams.create') }}" class="btn btn-primary">+ Buat Ujian Baru</a>
</div>

<div class="card">
    <div class="table-wrap">
        <table class="table">
            <thead>
                <tr>
                    <th>Ujian</th>
                    <th>Jadwal</th>
                    <th>Token</th>
                    <th>Status</th>
                    <th>Soal / Sesi</th>
                    <th>Aksi</th>
                </tr>
            </thead>
            <tbody>
                @forelse($exams as $exam)
                    <tr>
                        <td>
                            <div style="font-weight:700;">{{ $exam->title }}</div>
                            <div style="font-size:12px; color:var(--text-muted);">
                                {{ $exam->subject }} · {{ $exam->duration_minutes }} mnt · KKM {{ number_format((float) $exam->passing_score, 0) }}
                            </div>
                        </td>
                        <td style="font-size:12.5px; color:var(--text-secondary);">
                            <div>Mulai: <span class="mono">{{ $exam->starts_at->format('d/m/Y H:i') }}</span></div>
                            <div>Tutup: <span class="mono">{{ $exam->ends_at->format('d/m/Y H:i') }}</span></div>
                        </td>
                        <td>
                            <div style="display:flex; align-items:center; gap:6px;">
                                <span class="token-chip">{{ $exam->token }}</span>
                                <form method="POST" action="{{ route('admin.exams.token', $exam) }}">
                                    @csrf
                                    <button type="submit" class="btn btn-sm btn-ghost" title="Acak Token Baru">Acak</button>
                                </form>
                            </div>
                        </td>
                        <td>
                            @php $status = $exam->statusLabel(); @endphp
                            <span class="badge {{ $status === 'Aktif' ? 'badge-green' : ($status === 'Terjadwal' ? 'badge-blue' : 'badge-gray') }}">
                                {{ $status }}
                            </span>
                        </td>
                        <td class="mono">{{ $exam->questions_count }} soal / {{ $exam->sessions_count }} sesi</td>
                        <td>
                            <div class="row-actions">
                                <a href="{{ route('admin.exams.monitor', $exam) }}" class="btn btn-sm btn-primary">Monitor</a>
                                <a href="{{ route('admin.exams.questions.index', $exam) }}" class="btn btn-sm btn-secondary">Soal</a>
                                <form method="POST" action="{{ route('admin.exams.warm-cache', $exam) }}">
                                    @csrf
                                    <button type="submit" class="btn btn-sm btn-secondary" title="Muat ulang paket soal ke Redis sebelum ujian dimulai">Warm Cache</button>
                                </form>
                                <a href="{{ route('admin.exams.edit', $exam) }}" class="btn btn-sm btn-secondary">Edit</a>
                                <form method="POST" action="{{ route('admin.exams.destroy', $exam) }}" onsubmit="return confirm('Hapus ujian ini beserta semua soal dan sesinya?')">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-sm btn-danger-outline">Hapus</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" style="text-align:center; padding:32px; color:var(--text-muted);">Belum ada paket ujian. Klik "+ Buat Ujian Baru".</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if($exams->hasPages())
        <div class="pagination-wrap">{{ $exams->links() }}</div>
    @endif
</div>
@endsection
