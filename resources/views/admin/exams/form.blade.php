@extends('layouts.admin')

@section('title', ($exam->exists ? 'Edit Ujian' : 'Buat Ujian Baru') . ' — CBT Pro')

@section('content')
<div class="page-header">
    <div>
        <h1>{{ $exam->exists ? 'Edit Paket Ujian' : 'Buat Paket Ujian Baru' }}</h1>
        <p class="page-subtitle">Konfigurasi durasi, jadwal buka/tutup, serta aturan keamanan ujian.</p>
    </div>
    <a href="{{ route('admin.exams.index') }}" class="btn btn-secondary">← Kembali</a>
</div>

<form method="POST" action="{{ $exam->exists ? route('admin.exams.update', $exam) : route('admin.exams.store') }}" class="card card-pad" style="max-width:860px;">
    @csrf
    @if($exam->exists)
        @method('PUT')
    @endif

    <div class="grid-2">
        <div class="field">
            <label for="title">Judul Ujian</label>
            <input id="title" name="title" type="text" class="input" value="{{ old('title', $exam->title) }}" placeholder="Contoh: Penilaian Akhir Semester — Matematika" required>
        </div>
        <div class="field">
            <label for="subject">Mata Pelajaran</label>
            <input id="subject" name="subject" type="text" class="input" value="{{ old('subject', $exam->subject) }}" placeholder="Contoh: Matematika" required>
        </div>
    </div>

    <div class="field">
        <label for="description">Petunjuk / Deskripsi Singkat (opsional)</label>
        <textarea id="description" name="description" class="textarea" rows="3" placeholder="Tuliskan aturan singkat atau ruang lingkup materi...">{{ old('description', $exam->description) }}</textarea>
    </div>

    <div class="grid-3">
        <div class="field">
            <label for="duration_minutes">Durasi (menit)</label>
            <input id="duration_minutes" name="duration_minutes" type="number" min="5" max="480" class="input" value="{{ old('duration_minutes', $exam->duration_minutes) }}" required>
        </div>
        <div class="field">
            <label for="passing_score">Nilai KKM (0–100)</label>
            <input id="passing_score" name="passing_score" type="number" step="0.5" min="0" max="100" class="input" value="{{ old('passing_score', $exam->passing_score) }}" required>
        </div>
        <div class="field">
            <label for="max_violations">Batas Pindah Tab (0 = nonaktif)</label>
            <input id="max_violations" name="max_violations" type="number" min="0" max="50" class="input" value="{{ old('max_violations', $exam->max_violations) }}" required>
        </div>
    </div>

    <div class="grid-2">
        <div class="field">
            <label for="starts_at">Jadwal Buka</label>
            <input id="starts_at" name="starts_at" type="datetime-local" class="input" value="{{ old('starts_at', $exam->starts_at?->format('Y-m-d\TH:i')) }}" required>
        </div>
        <div class="field">
            <label for="ends_at">Jadwal Tutup</label>
            <input id="ends_at" name="ends_at" type="datetime-local" class="input" value="{{ old('ends_at', $exam->ends_at?->format('Y-m-d\TH:i')) }}" required>
        </div>
    </div>

    <div style="display:flex; flex-wrap:wrap; gap:16px 28px; padding:14px 16px; background:var(--surface-subtle); border:1px solid var(--border); border-radius:var(--radius-sm); margin-bottom:22px;">
        <label class="checkbox-row">
            <input type="checkbox" name="is_published" value="1" {{ old('is_published', $exam->is_published) ? 'checked' : '' }}>
            <span>Publikasikan ke Peserta</span>
        </label>
        <label class="checkbox-row">
            <input type="checkbox" name="shuffle_questions" value="1" {{ old('shuffle_questions', $exam->shuffle_questions) ? 'checked' : '' }}>
            <span>Acak Urutan Soal</span>
        </label>
        <label class="checkbox-row">
            <input type="checkbox" name="shuffle_options" value="1" {{ old('shuffle_options', $exam->shuffle_options) ? 'checked' : '' }}>
            <span>Acak Pilihan Jawaban</span>
        </label>
        <label class="checkbox-row">
            <input type="checkbox" name="show_result" value="1" {{ old('show_result', $exam->show_result) ? 'checked' : '' }}>
            <span>Tampilkan Nilai Setelah Selesai</span>
        </label>
    </div>

    <div style="display:flex; gap:10px; justify-content:flex-end;">
        <a href="{{ route('admin.exams.index') }}" class="btn btn-secondary">Batal</a>
        <button type="submit" class="btn btn-primary">{{ $exam->exists ? 'Simpan Perubahan' : 'Simpan & Tambah Soal' }}</button>
    </div>
</form>
@endsection
