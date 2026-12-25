@extends('layouts.app')

@section('body')
<div class="admin-shell">
    <aside class="admin-sidebar">
        <a href="{{ route('admin.dashboard') }}" class="brand">
            <span class="brand-mark">CB</span>
            <span>CBT Pro</span>
        </a>

        <nav class="admin-nav" aria-label="Menu Admin">
            <a href="{{ route('admin.dashboard') }}" class="{{ request()->routeIs('admin.dashboard') ? 'active' : '' }}">
                Ringkasan
            </a>
            @if(auth()->user()->isAdmin())
                <a href="{{ route('admin.exams.index') }}" class="{{ request()->routeIs('admin.exams.*') && !request()->routeIs('admin.exams.monitor*') ? 'active' : '' }}">
                    Paket Ujian &amp; Soal
                </a>
                <a href="{{ route('admin.participants.index') }}" class="{{ request()->routeIs('admin.participants.*') ? 'active' : '' }}">
                    Peserta &amp; Akun
                </a>
            @endif
            <a href="{{ route('student.exams.index') }}">
                Tampilan Peserta
            </a>
        </nav>

        <div style="margin-top: auto; padding: 12px 10px 4px; border-top: 1px solid rgba(255,255,255,0.1); font-size: 13px;">
            <div style="color:#fff; font-weight:600;">{{ auth()->user()->name }}</div>
            <div style="color:#94a3b8; font-size:12px; margin-bottom:10px; text-transform:capitalize;">{{ auth()->user()->role }}</div>
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit" class="btn btn-sm btn-secondary btn-block">Keluar</button>
            </form>
        </div>
    </aside>

    <div class="admin-main">
        <header class="admin-topbar">
            <div style="font-size:14px; font-weight:600; color:var(--text-secondary);">
                Panel Pengelolaan &amp; Pengawasan Ujian
            </div>
            <div class="mono" style="font-size:13px; color:var(--text-muted);" id="server-clock">
                {{ now()->format('d M Y, H:i:s') }}
            </div>
        </header>

        <main class="admin-content">
            @if(session('status'))
                <div class="alert alert-success">{{ session('status') }}</div>
            @endif

            @if($errors->any())
                <div class="alert alert-danger">
                    <ul style="margin:0; padding-left:18px;">
                        @foreach($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            @yield('content')
        </main>
    </div>
</div>
@endsection
