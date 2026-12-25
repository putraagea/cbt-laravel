@extends('layouts.app')

@section('title', 'Daftar Ujian — CBT Pro')

@section('body')
<header class="topbar">
    <div class="topbar-inner">
        <a href="{{ route('student.exams.index') }}" class="brand">
            <span class="brand-mark">CB</span>
            <span>CBT Pro</span>
        </a>
        <div style="display:flex; align-items:center; gap:14px;">
            <div style="text-align:right; line-height:1.25;">
                <div style="font-size:13.5px; font-weight:700;">{{ auth()->user()->name }}</div>
                <div style="font-size:12px; color:var(--text-muted);" class="mono">
                    {{ auth()->user()->username }}{{ auth()->user()->classroom ? ' · ' . auth()->user()->classroom : '' }}
                </div>
            </div>
            @if(auth()->user()->isStaff())
                <a href="{{ route('admin.dashboard') }}" class="btn btn-sm btn-secondary">Panel Admin</a>
            @endif
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit" class="btn btn-sm btn-secondary">Keluar</button>
            </form>
        </div>
    </div>
</header>

<main class="container">
    <div class="page-header">
        <div>
            <h1>Daftar Ujian Tersedia</h1>
            <p class="page-subtitle">Masukkan token 6 karakter dari pengawas ruang untuk memulai atau melanjutkan ujian.</p>
        </div>
        <div class="mono" style="font-size:13px; color:var(--text-muted);">
            Waktu Server: {{ $serverNow->format('d M Y, H:i') }}
        </div>
    </div>

    @if(session('status'))
        <div class="alert alert-success">{{ session('status') }}</div>
    @endif

    @if($errors->has('token'))
        <div class="alert alert-danger">{{ $errors->first('token') }}</div>
    @endif

    @if($exams->isEmpty())
        <div class="card card-pad" style="text-align:center; padding:48px 24px;">
            <h3 style="margin-bottom:6px;">Belum ada jadwal ujian</h3>
            <p style="margin:0; color:var(--text-muted);">Silakan tunggu informasi jadwal ujian dari panitia.</p>
        </div>
    @else
        <div class="exam-grid">
            @foreach($exams as $exam)
                @php
                    $sess = $sessions->get($exam->id);
                    $status = $exam->statusLabel();
                    $badgeClass = match($status) {
                        'Aktif' => 'badge-green',
                        'Terjadwal' => 'badge-blue',
                        default => 'badge-gray',
                    };
                @endphp
                <article class="card exam-card">
                    <div style="display:flex; justify-content:space-between; align-items:flex-start; gap:10px;">
                        <div>
                            <div style="font-size:12px; font-weight:700; color:var(--primary); text-transform:uppercase; letter-spacing:0.04em; margin-bottom:4px;">
                                {{ $exam->subject }}
                            </div>
                            <h2 style="font-size:17px;">{{ $exam->title }}</h2>
                        </div>
                        @if($sess && $sess->isFinished())
                            <span class="badge badge-green">Selesai</span>
                        @elseif($sess)
                            <span class="badge badge-amber">Sedang Berjalan</span>
                        @else
                            <span class="badge {{ $badgeClass }}">{{ $status }}</span>
                        @endif
                    </div>

                    @if($exam->description)
                        <p style="margin:0; font-size:13.5px; color:var(--text-secondary);">{{ $exam->description }}</p>
                    @endif

                    <div class="exam-meta-row">
                        <span><strong>{{ $exam->duration_minutes }}</strong> menit</span>
                        <span><strong>{{ $exam->total_questions }}</strong> soal</span>
                        <span>Buka: {{ $exam->starts_at->format('d M H:i') }}</span>
                        <span>Tutup: {{ $exam->ends_at->format('d M H:i') }}</span>
                    </div>

                    @if($sess && $sess->isFinished())
                        <div class="token-form" style="justify-content:space-between; align-items:center;">
                            <span style="font-size:13px; color:var(--text-secondary);">
                                @if($exam->show_result && $sess->score_total !== null)
                                    Nilai: <strong class="mono" style="color:var(--text);">{{ number_format((float) $sess->score_total, 2) }}</strong>
                                @else
                                    Jawaban telah terkumpul
                                @endif
                            </span>
                            <a href="{{ route('student.sessions.result', $sess) }}" class="btn btn-sm btn-secondary">Lihat Ringkasan</a>
                        </div>
                    @elseif($sess)
                        <form method="POST" action="{{ route('student.exams.start', $exam) }}" class="token-form">
                            @csrf
                            <input type="hidden" name="resume" value="1">
                            <span style="font-size:13px; color:var(--text-secondary); align-self:center;">
                                Terjawab: <strong class="mono">{{ $sess->answered_count }}/{{ $exam->total_questions }}</strong>
                            </span>
                            <button type="submit" class="btn btn-primary" style="margin-left:auto;">Lanjutkan Ujian</button>
                        </form>
                    @elseif($exam->isOpenNow() && $exam->total_questions > 0)
                        <form method="POST" action="{{ route('student.exams.start', $exam) }}" class="token-form">
                            @csrf
                            <input
                                type="text"
                                name="token"
                                maxlength="6"
                                class="input token-input"
                                placeholder="TOKEN"
                                autocomplete="off"
                                required
                                aria-label="Masukkan token ujian {{ $exam->title }}"
                                value="{{ old('token') && (int) session('exam_id') === (int) $exam->id ? old('token') : '' }}"
                            >
                            <button type="submit" class="btn btn-primary">Mulai Ujian</button>
                        </form>
                    @else
                        <div class="token-form">
                            <span style="font-size:13px; color:var(--text-muted);">
                                @if($exam->total_questions === 0)
                                    Soal sedang disiapkan panitia.
                                @elseif($status === 'Terjadwal')
                                    Ujian dibuka pada {{ $exam->starts_at->format('d M Y, H:i') }}.
                                @else
                                    Jadwal ujian telah berakhir.
                                @endif
                            </span>
                        </div>
                    @endif
                </article>
            @endforeach
        </div>
    @endif
</main>
@endsection
