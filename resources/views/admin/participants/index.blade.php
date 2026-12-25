@extends('layouts.admin')

@section('title', 'Peserta & Akun — CBT Pro')

@section('content')
<div class="page-header">
    <div>
        <h1>Peserta &amp; Akun Pengguna</h1>
        <p class="page-subtitle">Kelola akun siswa, pengawas, dan admin atau impor 1.000+ peserta sekaligus melalui CSV.</p>
    </div>
    <a href="{{ route('admin.participants.template') }}" class="btn btn-secondary btn-sm">Unduh Template CSV</a>
</div>

<div class="grid-2" style="align-items:start; margin-bottom:22px;">
    <form method="POST" action="{{ route('admin.participants.store') }}" class="card card-pad">
        @csrf
        <h2 class="card-title" style="margin-bottom:14px;">Tambah Akun Manual</h2>
        <div class="grid-2">
            <div class="field">
                <label for="username">Username / NISN</label>
                <input id="username" name="username" type="text" class="input" required placeholder="20260010">
            </div>
            <div class="field">
                <label for="name">Nama Lengkap</label>
                <input id="name" name="name" type="text" class="input" required placeholder="Nama peserta">
            </div>
        </div>
        <div class="grid-3">
            <div class="field">
                <label for="classroom">Kelas / Ruang</label>
                <input id="classroom" name="classroom" type="text" class="input" placeholder="XII-IPA-1">
            </div>
            <div class="field">
                <label for="password">Kata Sandi</label>
                <input id="password" name="password" type="text" class="input" required placeholder="Min. 4 karakter">
            </div>
            <div class="field">
                <label for="role">Peran</label>
                <select id="role" name="role" class="select">
                    <option value="student">Peserta</option>
                    <option value="proctor">Pengawas</option>
                    <option value="admin">Admin</option>
                </select>
            </div>
        </div>
        <button type="submit" class="btn btn-primary">+ Tambah Akun</button>
    </form>

    <form method="POST" action="{{ route('admin.participants.import') }}" enctype="multipart/form-data" class="card card-pad">
        @csrf
        <h2 class="card-title" style="margin-bottom:8px;">Impor Peserta Massal (CSV)</h2>
        <p style="margin:0 0 14px; font-size:13.5px; color:var(--text-secondary);">
            Mendukung 1.000+ peserta dalam sekali unggah menggunakan chunked upsert.
        </p>
        <div class="field">
            <label for="csv_file">Pilih File CSV</label>
            <input id="csv_file" name="csv_file" type="file" accept=".csv,.txt" class="input" required>
            <span class="field-hint">Kolom: <span class="mono">username, name, classroom, password, role</span></span>
        </div>
        <button type="submit" class="btn btn-success btn-block">Impor CSV Peserta</button>
    </form>
</div>

<div class="card">
    <div class="card-header">
        <h2 class="card-title">Daftar Akun ({{ number_format($users->total()) }})</h2>
        <form method="GET" action="{{ route('admin.participants.index') }}" class="filter-bar">
            <input type="text" name="q" value="{{ $search }}" class="input" style="width:200px; padding:7px 10px;" placeholder="Cari nama / NISN...">
            <select name="classroom" class="select" style="width:140px; padding:7px 10px;">
                <option value="">Semua Kelas</option>
                @foreach($classrooms as $c)
                    <option value="{{ $c }}" {{ $classroom === $c ? 'selected' : '' }}>{{ $c }}</option>
                @endforeach
            </select>
            <select name="role" class="select" style="width:120px; padding:7px 10px;">
                <option value="">Semua Peran</option>
                <option value="student" {{ $role === 'student' ? 'selected' : '' }}>Peserta</option>
                <option value="proctor" {{ $role === 'proctor' ? 'selected' : '' }}>Pengawas</option>
                <option value="admin" {{ $role === 'admin' ? 'selected' : '' }}>Admin</option>
            </select>
            <button type="submit" class="btn btn-sm btn-secondary">Filter</button>
        </form>
    </div>
    <div class="table-wrap">
        <table class="table">
            <thead>
                <tr>
                    <th>Username / NISN</th>
                    <th>Nama</th>
                    <th>Kelas</th>
                    <th>Peran</th>
                    <th>Status</th>
                    <th>Aksi</th>
                </tr>
            </thead>
            <tbody>
                @forelse($users as $u)
                    <tr>
                        <td class="mono" style="font-weight:600;">{{ $u->username }}</td>
                        <td>{{ $u->name }}</td>
                        <td>{{ $u->classroom ?? '—' }}</td>
                        <td>
                            <span class="badge {{ $u->role === 'admin' ? 'badge-blue' : ($u->role === 'proctor' ? 'badge-amber' : 'badge-gray') }}">
                                {{ $u->role }}
                            </span>
                        </td>
                        <td>
                            <span class="badge {{ $u->is_active ? 'badge-green' : 'badge-red' }}">
                                {{ $u->is_active ? 'Aktif' : 'Nonaktif' }}
                            </span>
                        </td>
                        <td>
                            @if((int) $u->id !== (int) auth()->id())
                                <form method="POST" action="{{ route('admin.participants.destroy', $u) }}" onsubmit="return confirm('Hapus akun {{ $u->username }}?')">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-sm btn-danger-outline">Hapus</button>
                                </form>
                            @else
                                <span style="font-size:12px; color:var(--text-muted);">Akun Anda</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" style="text-align:center; padding:32px; color:var(--text-muted);">Tidak ada data peserta.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if($users->hasPages())
        <div class="pagination-wrap">{{ $users->links() }}</div>
    @endif
</div>
@endsection
