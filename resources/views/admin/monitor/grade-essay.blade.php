@extends('layouts.admin')

@section('title', 'Koreksi Esai — CBT Pro')

@section('content')
<div class="page-header">
    <div>
        <h1>Koreksi Jawaban Esai</h1>
        <p class="page-subtitle">
            {{ $session->user->name }} (<span class="mono">{{ $session->user->username }}</span>) · {{ $exam->title }}
        </p>
    </div>
    <a href="{{ route('admin.exams.monitor', $exam) }}" class="btn btn-secondary">← Kembali ke Monitor</a>
</div>

<form method="POST" action="{{ route('admin.sessions.essay.save', $session) }}" style="max-width:860px;">
    @csrf
    @foreach($essayQuestions as $idx => $q)
        @php $ans = $answers->get($q->id); @endphp
        <div class="card card-pad" style="margin-bottom:16px;">
            <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:10px;">
                <span class="badge badge-amber">Esai #{{ $idx + 1 }}</span>
                <span class="mono" style="font-size:12.5px; color:var(--text-muted);">Maksimal: {{ (float) $q->points }} poin</span>
            </div>
            <div style="font-weight:600; margin-bottom:12px;">{{ $q->body }}</div>

            <div style="padding:14px; background:var(--surface-subtle); border:1px solid var(--border); border-radius:8px; margin-bottom:14px; white-space:pre-line; font-size:14px;">
                {{ $ans && filled($ans->essay_answer) ? $ans->essay_answer : '(Peserta tidak menjawab soal ini)' }}
            </div>

            <div style="display:flex; align-items:center; gap:12px;">
                <label for="score_{{ $q->id }}" style="font-size:13.5px; font-weight:600;">Berikan Poin (0–{{ (float) $q->points }}):</label>
                <input
                    id="score_{{ $q->id }}"
                    name="scores[{{ $q->id }}]"
                    type="number"
                    step="0.5"
                    min="0"
                    max="{{ (float) $q->points }}"
                    class="input mono"
                    style="width:120px;"
                    value="{{ old('scores.' . $q->id, $ans?->score_earned !== null ? (float) $ans->score_earned : 0) }}"
                >
            </div>
        </div>
    @endforeach

    <button type="submit" class="btn btn-primary btn-lg">Simpan &amp; Hitung Ulang Nilai Akhir</button>
</form>
@endsection
