@extends('layouts.app')

@section('title', 'Ringkasan Ujian — CBT Pro')

@section('body')
<header class="topbar">
    <div class="topbar-inner">
        <a href="{{ route('student.exams.index') }}" class="brand">
            <span class="brand-mark">CB</span>
            <span>CBT Pro</span>
        </a>
        <a href="{{ route('student.exams.index') }}" class="btn btn-sm btn-secondary">Kembali ke Daftar Ujian</a>
    </div>
</header>

<main class="container" style="max-width:680px;">
    @if(session('status'))
        <div class="alert alert-success">{{ session('status') }}</div>
    @endif

    <div class="card card-pad" style="text-align:center; padding:38px 30px;">
        <span class="badge badge-green" style="margin-bottom:14px;">
            {{ $session->status === 'force_submitted' ? 'Dikumpulkan Otomatis' : 'Berhasil Dikumpulkan' }}
        </span>
        <h1 style="font-size:24px; margin-bottom:6px;">{{ $exam->title }}</h1>
        <p style="margin:0 0 26px; color:var(--text-muted); font-size:14px;">
            {{ auth()->user()->name }} · <span class="mono">{{ auth()->user()->username }}</span>
        </p>

        @if($exam->show_result && $session->score_total !== null)
            @php
                $passed = (float) $session->score_total >= (float) $exam->passing_score;
            @endphp
            <div style="background:var(--surface-subtle); border:1px solid var(--border); border-radius:14px; padding:24px; margin-bottom:22px;">
                <div style="font-size:12.5px; font-weight:700; color:var(--text-muted); text-transform:uppercase; letter-spacing:0.06em;">
                    Nilai Akhir (Skala 0–100)
                </div>
                <div class="mono" style="font-size:46px; font-weight:800; color:{{ $passed ? 'var(--success)' : 'var(--warning)' }}; line-height:1.15; margin:8px 0;">
                    {{ number_format((float) $session->score_total, 2) }}
                </div>
                <span class="badge {{ $passed ? 'badge-green' : 'badge-amber' }}">
                    {{ $passed ? 'Memenuhi KKM' : 'Di Bawah KKM' }} (KKM: {{ number_format((float) $exam->passing_score, 0) }})
                </span>
                @if($hasEssay)
                    <div style="font-size:12.5px; color:var(--text-muted); margin-top:12px;">
                        Nilai akhir dapat diperbarui setelah pengawas selesai mengoreksi jawaban esai.
                    </div>
                @endif
            </div>
        @else
            <div class="alert alert-info" style="text-align:left; margin-bottom:22px;">
                Terima kasih telah menyelesaikan ujian. Nilai akan diumumkan oleh panitia sesuai jadwal.
            </div>
        @endif

        <div class="grid-3" style="margin-bottom:26px; text-align:left;">
            <div style="padding:12px 14px; border:1px solid var(--border); border-radius:10px;">
                <div style="font-size:12px; color:var(--text-muted);">Terjawab</div>
                <div class="mono" style="font-size:18px; font-weight:700;">{{ $session->answered_count }}/{{ $totalQuestions }}</div>
            </div>
            <div style="padding:12px 14px; border:1px solid var(--border); border-radius:10px;">
                <div style="font-size:12px; color:var(--text-muted);">Waktu Selesai</div>
                <div class="mono" style="font-size:15px; font-weight:700;">{{ $session->submitted_at?->format('H:i:s') }}</div>
            </div>
            <div style="padding:12px 14px; border:1px solid var(--border); border-radius:10px;">
                <div style="font-size:12px; color:var(--text-muted);">Pindah Tab</div>
                <div class="mono" style="font-size:18px; font-weight:700;">{{ $session->violation_count }}</div>
            </div>
        </div>

        <a href="{{ route('student.exams.index') }}" class="btn btn-primary btn-lg">Kembali ke Daftar Ujian</a>
    </div>
</main>
@endsection
