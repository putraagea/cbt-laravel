@extends('layouts.admin')

@section('title', 'Bank Soal: ' . $exam->title . ' — CBT Pro')

@section('content')
<div class="page-header">
    <div>
        <h1>Bank Soal — {{ $exam->title }}</h1>
        <p class="page-subtitle">Token: <span class="token-chip">{{ $exam->token }}</span> · Total {{ $exam->total_questions }} soal</p>
    </div>
    <div class="row-actions">
        <a href="{{ route('admin.questions.template') }}" class="btn btn-secondary btn-sm">Unduh Template CSV</a>
        <a href="{{ route('admin.exams.monitor', $exam) }}" class="btn btn-primary btn-sm">Monitor Ujian</a>
        <a href="{{ route('admin.exams.index') }}" class="btn btn-secondary btn-sm">← Kembali</a>
    </div>
</div>

<div class="grid-2" style="align-items:start; margin-bottom:22px;">
    <form method="POST" action="{{ route('admin.exams.questions.store', $exam) }}" enctype="multipart/form-data" class="card card-pad">
        @csrf
        <h2 class="card-title" style="margin-bottom:14px;">Tambah Soal Manual</h2>

        <div class="grid-2">
            <div class="field">
                <label for="type">Tipe Soal</label>
                <select id="type" name="type" class="select" onchange="toggleMcqFields(this.value)">
                    <option value="mcq" {{ old('type', 'mcq') === 'mcq' ? 'selected' : '' }}>Pilihan Ganda</option>
                    <option value="essay" {{ old('type') === 'essay' ? 'selected' : '' }}>Esai</option>
                </select>
            </div>
            <div class="field">
                <label for="points">Bobot Poin</label>
                <input id="points" name="points" type="number" step="0.5" min="0.5" max="100" class="input" value="{{ old('points', 2) }}" required>
            </div>
        </div>

        <div class="field">
            <label for="body">Pertanyaan</label>
            <textarea id="body" name="body" class="textarea" rows="3" placeholder="Tuliskan pertanyaan soal..." required>{{ old('body') }}</textarea>
        </div>

        <div class="field">
            <label for="image">Gambar Pendukung (opsional, maks 2 MB)</label>
            <input id="image" name="image" type="file" accept="image/*" class="input">
        </div>

        <div id="mcq-fields">
            @foreach(['A', 'B', 'C', 'D', 'E'] as $letter)
                <div class="field" style="margin-bottom:10px;">
                    <label for="option_{{ strtolower($letter) }}">Pilihan {{ $letter }}{{ in_array($letter, ['A', 'B']) ? ' *' : '' }}</label>
                    <input id="option_{{ strtolower($letter) }}" name="option_{{ strtolower($letter) }}" type="text" class="input" value="{{ old('option_' . strtolower($letter)) }}">
                </div>
            @endforeach
            <div class="field">
                <label for="correct_option">Kunci Jawaban</label>
                <select id="correct_option" name="correct_option" class="select">
                    @foreach(['A', 'B', 'C', 'D', 'E'] as $letter)
                        <option value="{{ $letter }}" {{ old('correct_option', 'A') === $letter ? 'selected' : '' }}>{{ $letter }}</option>
                    @endforeach
                </select>
            </div>
        </div>

        <button type="submit" class="btn btn-primary btn-block">+ Tambah Soal</button>
    </form>

    <form method="POST" action="{{ route('admin.exams.questions.import', $exam) }}" enctype="multipart/form-data" class="card card-pad">
        @csrf
        <h2 class="card-title" style="margin-bottom:8px;">Impor Soal Massal (CSV)</h2>
        <p style="margin:0 0 14px; font-size:13.5px; color:var(--text-secondary);">
            Impor puluhan hingga ratusan soal sekaligus dari Excel yang disimpan sebagai <strong>CSV (UTF-8)</strong>.
        </p>
        <div class="field">
            <label for="csv_file">Pilih File CSV</label>
            <input id="csv_file" name="csv_file" type="file" accept=".csv,.txt" class="input" required>
            <span class="field-hint">Kolom: <span class="mono">type, body, option_a..e, correct_option, points</span></span>
        </div>
        <button type="submit" class="btn btn-success btn-block">Impor CSV Sekarang</button>
    </form>
</div>

<div class="card">
    <div class="card-header">
        <h2 class="card-title">Daftar Soal ({{ $questions->total() }})</h2>
    </div>
    <div class="table-wrap">
        <table class="table">
            <thead>
                <tr>
                    <th style="width:56px;">No</th>
                    <th>Pertanyaan &amp; Pilihan</th>
                    <th>Tipe</th>
                    <th>Kunci</th>
                    <th>Poin</th>
                    <th>Aksi</th>
                </tr>
            </thead>
            <tbody>
                @forelse($questions as $q)
                    <tr>
                        <td class="mono" style="font-weight:700;">{{ $q->order_no }}</td>
                        <td>
                            <div style="font-weight:600; margin-bottom:4px;">{{ Str::limit($q->body, 160) }}</div>
                            @if($q->image_path)
                                <div style="font-size:12px; color:var(--primary); margin-bottom:4px;">[Ada gambar lampiran]</div>
                            @endif
                            @if($q->type === 'mcq' && is_array($q->options))
                                <div style="font-size:12px; color:var(--text-muted); display:flex; flex-wrap:wrap; gap:6px 14px;">
                                    @foreach($q->options as $opt)
                                        <span style="{{ $opt['key'] === $q->correct_option ? 'color:var(--success); font-weight:700;' : '' }}">
                                            {{ $opt['key'] }}. {{ Str::limit($opt['text'], 36) }}
                                        </span>
                                    @endforeach
                                </div>
                            @endif
                        </td>
                        <td><span class="badge {{ $q->type === 'mcq' ? 'badge-blue' : 'badge-amber' }}">{{ $q->type === 'mcq' ? 'PG' : 'Esai' }}</span></td>
                        <td class="mono" style="font-weight:700; color:var(--success);">{{ $q->correct_option ?? '—' }}</td>
                        <td class="mono">{{ (float) $q->points }}</td>
                        <td>
                            <div class="row-actions">
                                <a href="{{ route('admin.exams.questions.edit', [$exam, $q]) }}" class="btn btn-sm btn-secondary">Edit</a>
                                <form method="POST" action="{{ route('admin.exams.questions.destroy', [$exam, $q]) }}" onsubmit="return confirm('Hapus soal ini?')">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-sm btn-danger-outline">Hapus</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" style="text-align:center; padding:32px; color:var(--text-muted);">Belum ada soal di ujian ini.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if($questions->hasPages())
        <div class="pagination-wrap">{{ $questions->links() }}</div>
    @endif
</div>
@endsection

@push('scripts')
<script>
function toggleMcqFields(type) {
    const wrap = document.getElementById('mcq-fields');
    if (wrap) wrap.style.display = type === 'mcq' ? 'block' : 'none';
}
toggleMcqFields(document.getElementById('type').value);
</script>
@endpush
