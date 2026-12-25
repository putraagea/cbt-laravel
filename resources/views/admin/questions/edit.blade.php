@extends('layouts.admin')

@section('title', 'Edit Soal — CBT Pro')

@section('content')
<div class="page-header">
    <div>
        <h1>Edit Soal #{{ $question->order_no }}</h1>
        <p class="page-subtitle">{{ $exam->title }}</p>
    </div>
    <a href="{{ route('admin.exams.questions.index', $exam) }}" class="btn btn-secondary">← Kembali</a>
</div>

@php
    $optMap = [];
    foreach (($question->options ?? []) as $o) {
        $optMap[$o['key']] = $o['text'];
    }
@endphp

<form method="POST" action="{{ route('admin.exams.questions.update', [$exam, $question]) }}" enctype="multipart/form-data" class="card card-pad" style="max-width:760px;">
    @csrf
    @method('PUT')

    <div class="grid-3">
        <div class="field">
            <label for="type">Tipe Soal</label>
            <select id="type" name="type" class="select" onchange="toggleEditMcq(this.value)">
                <option value="mcq" {{ old('type', $question->type) === 'mcq' ? 'selected' : '' }}>Pilihan Ganda</option>
                <option value="essay" {{ old('type', $question->type) === 'essay' ? 'selected' : '' }}>Esai</option>
            </select>
        </div>
        <div class="field">
            <label for="points">Bobot Poin</label>
            <input id="points" name="points" type="number" step="0.5" min="0.5" max="100" class="input" value="{{ old('points', (float) $question->points) }}" required>
        </div>
        <div class="field">
            <label for="order_no">Nomor Urut</label>
            <input id="order_no" name="order_no" type="number" min="1" class="input" value="{{ old('order_no', $question->order_no) }}">
        </div>
    </div>

    <div class="field">
        <label for="body">Pertanyaan</label>
        <textarea id="body" name="body" class="textarea" rows="4" required>{{ old('body', $question->body) }}</textarea>
    </div>

    <div class="field">
        <label for="image">Gambar Pendukung</label>
        @if($question->image_path)
            <div style="margin-bottom:8px;">
                <img src="{{ asset('storage/' . $question->image_path) }}" alt="Gambar soal" style="max-height:140px; border-radius:8px; border:1px solid var(--border);">
                <label class="checkbox-row" style="margin-top:6px;">
                    <input type="checkbox" name="remove_image" value="1">
                    <span>Hapus gambar saat ini</span>
                </label>
            </div>
        @endif
        <input id="image" name="image" type="file" accept="image/*" class="input">
    </div>

    <div id="edit-mcq-fields">
        @foreach(['A', 'B', 'C', 'D', 'E'] as $letter)
            <div class="field" style="margin-bottom:10px;">
                <label for="option_{{ strtolower($letter) }}">Pilihan {{ $letter }}</label>
                <input id="option_{{ strtolower($letter) }}" name="option_{{ strtolower($letter) }}" type="text" class="input" value="{{ old('option_' . strtolower($letter), $optMap[$letter] ?? '') }}">
            </div>
        @endforeach
        <div class="field">
            <label for="correct_option">Kunci Jawaban</label>
            <select id="correct_option" name="correct_option" class="select">
                @foreach(['A', 'B', 'C', 'D', 'E'] as $letter)
                    <option value="{{ $letter }}" {{ old('correct_option', $question->correct_option) === $letter ? 'selected' : '' }}>{{ $letter }}</option>
                @endforeach
            </select>
        </div>
    </div>

    <div style="display:flex; gap:10px; justify-content:flex-end;">
        <a href="{{ route('admin.exams.questions.index', $exam) }}" class="btn btn-secondary">Batal</a>
        <button type="submit" class="btn btn-primary">Simpan Perubahan</button>
    </div>
</form>
@endsection

@push('scripts')
<script>
function toggleEditMcq(type) {
    document.getElementById('edit-mcq-fields').style.display = type === 'mcq' ? 'block' : 'none';
}
toggleEditMcq(document.getElementById('type').value);
</script>
@endpush
