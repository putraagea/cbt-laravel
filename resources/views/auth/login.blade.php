@extends('layouts.app')

@section('title', 'Masuk — CBT Pro')

@section('body')
<div class="auth-page">
    <div class="auth-shell">
        <section class="auth-aside">
            <div>
                <div class="brand" style="color:#fff; margin-bottom:28px;">
                    <span class="brand-mark">CB</span>
                    <span>CBT Pro</span>
                </div>
                <h1>Ujian Berbasis Komputer Skala 1.000 Peserta</h1>
                <p>Dirancang dengan Laravel, MySQL InnoDB, dan cache memori Redis agar tetap cepat dan stabil saat ratusan hingga ribuan peserta mengerjakan secara bersamaan.</p>

                <div class="auth-feature-list">
                    <div class="auth-feature">
                        <span class="auth-feature-dot">1</span>
                        <span>Paket soal &amp; sesi di-cache di memori tanpa membebani MySQL.</span>
                    </div>
                    <div class="auth-feature">
                        <span class="auth-feature-dot">2</span>
                        <span>Auto-save batching + cadangan lokal browser tahan koneksi putus.</span>
                    </div>
                    <div class="auth-feature">
                        <span class="auth-feature-dot">3</span>
                        <span>Timer tervalidasi server, acak soal/opsi, dan kunci satu perangkat.</span>
                    </div>
                </div>
            </div>
            <div style="font-size:12px; color:#94a3b8;">
                Pastikan menggunakan browser terbaru dan koneksi jaringan yang stabil.
            </div>
        </section>

        <section class="auth-form-pane">
            <h2 style="font-size:22px; margin-bottom:6px;">Masuk ke Portal Ujian</h2>
            <p style="margin:0 0 22px; font-size:14px; color:var(--text-muted);">Gunakan NISN / Username dan kata sandi dari panitia ujian.</p>

            @if(session('status'))
                <div class="alert alert-success">{{ session('status') }}</div>
            @endif

            <form method="POST" action="{{ route('login.attempt') }}" id="login-form">
                @csrf
                <div class="field">
                    <label for="username">Username / NISN</label>
                    <input
                        id="username"
                        name="username"
                        type="text"
                        class="input"
                        value="{{ old('username') }}"
                        placeholder="Contoh: 2026001"
                        autocomplete="username"
                        required
                        autofocus
                    >
                    @error('username')
                        <span class="field-error">{{ $message }}</span>
                    @enderror
                </div>

                <div class="field">
                    <label for="password">Kata Sandi</label>
                    <input
                        id="password"
                        name="password"
                        type="password"
                        class="input"
                        placeholder="Masukkan kata sandi"
                        autocomplete="current-password"
                        required
                    >
                    @error('password')
                        <span class="field-error">{{ $message }}</span>
                    @enderror
                </div>

                <div style="margin: 6px 0 20px;">
                    <label class="checkbox-row">
                        <input type="checkbox" name="remember" value="1">
                        <span>Tetap masuk di perangkat ini</span>
                    </label>
                </div>

                <button type="submit" class="btn btn-primary btn-lg btn-block" id="btn-login">Masuk</button>
            </form>

            @if(app()->environment('local', 'testing'))
                <div class="demo-box">
                    <strong>Akun Demo Lokal:</strong>
                    <div class="demo-grid">
                        <div>Admin: <span class="mono">admin / admin123</span></div>
                        <div>Pengawas: <span class="mono">pengawas / pengawas123</span></div>
                        <div>Peserta: <span class="mono">2026001 / siswa123</span></div>
                        <div>Token aktif: <span class="mono">CBT202</span></div>
                    </div>
                </div>
            @endif
        </section>
    </div>
</div>
@endsection
