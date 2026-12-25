@extends('layouts.admin')

@section('title', 'Ringkasan — Panel Admin CBT Pro')

@section('content')
<div class="page-header">
    <div>
        <h1>Ringkasan Ujian</h1>
        <p class="page-subtitle">Pantau kapasitas peserta, paket ujian aktif, dan status sesi secara langsung.</p>
    </div>
    @if(auth()->user()->isAdmin())
        <a href="{{ route('admin.exams.create') }}" class="btn btn-primary">+ Buat Ujian Baru</a>
    @endif
</div>

<div class="kpi-grid">
    <div class="card kpi-card">
        <div class="kpi-label">Total Peserta</div>
        <div class="kpi-value">{{ number_format($studentCount) }}</div>
    </div>
    <div class="card kpi-card">
        <div class="kpi-label">Paket Ujian</div>
        <div class="kpi-value">{{ number_format($examCount) }}</div>
    </div>
    <div class="card kpi-card">
        <div class="kpi-label">Sedang Mengerjakan</div>
        <div class="kpi-value" style="color:var(--primary);">{{ number_format($activeSessions) }}</div>
    </div>
    <div class="card kpi-card">
        <div class="kpi-label">Sesi Selesai</div>
        <div class="kpi-value" style="color:var(--success);">{{ number_format($completedSessions) }}</div>
    </div>
</div>

<div class="card">
    <div class="card-header">
        <h2 class="card-title">Daftar Ujian Terbaru</h2>
        @if(auth()->user()->isAdmin())
            <a href="{{ route('admin.exams.index') }}" class="btn btn-sm btn-secondary">Kelola Semua</a>
        @endif
    </div>
    <div class="table-wrap">
        <table class="table">
            <thead>
                <tr>
                    <th>Ujian &amp; Mapel</th>
                    <th>Token</th>
                    <th>Status</th>
                    <th>Soal</th>
                    <th>Aktif</th>
                    <th>Selesai</th>
                    <th>Aksi</th>
                </tr>
            </thead>
            <tbody>
                @forelse($exams as $exam)
                    @php
                        $status = $exam->statusLabel();
                        $badge = match($status) {
                            'Aktif' => 'badge-green',
                            'Terjadwal' => 'badge-blue',
                            'Draft' => 'badge-gray',
                            default => 'badge-gray',
                        };
                    @endphp
                    <tr>
                        <td>
                            <div style="font-weight:700;">{{ $exam->title }}</div>
                            <div style="font-size:12px; color:var(--text-muted);">{{ $exam->subject }} · {{ $exam->duration_minutes }} mnt</div>
                        </td>
                        <td><span class="token-chip">{{ $exam->token }}</span></td>
                        <td><span class="badge {{ $badge }}">{{ $status }}</span></td>
                        <td class="mono">{{ $exam->questions_count }}</td>
                        <td class="mono" style="color:var(--primary); font-weight:700;">{{ $exam->active_count }}</td>
                        <td class="mono" style="color:var(--success); font-weight:700;">{{ $exam->submitted_count }}</td>
                        <td>
                            <div class="row-actions">
                                <a href="{{ route('admin.exams.monitor', $exam) }}" class="btn btn-sm btn-primary">Monitor</a>
                                @if(auth()->user()->isAdmin())
                                    <a href="{{ route('admin.exams.questions.index', $exam) }}" class="btn btn-sm btn-secondary">Soal</a>
                                @endif
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" style="text-align:center; padding:32px; color:var(--text-muted);">Belum ada ujian yang dibuat.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
