@php
    $activeNav = $activeNav ?? '';
    $headerClass = $headerClass ?? '';
@endphp

<header class="site-header {{ $headerClass }}">
    @include('partials.brand-logo')

    <nav class="desktop-nav-links" aria-label="Navigasi utama">
        <a href="{{ route('home') }}" class="desktop-nav-link {{ $activeNav === 'home' ? 'is-active' : '' }}">Home</a>
        <a href="{{ route('vehicles.index') }}" class="desktop-nav-link {{ $activeNav === 'vehicles' ? 'is-active' : '' }}">Kendaraanku</a>
        <a href="{{ route('stations.index') }}" class="desktop-nav-link {{ $activeNav === 'stations' ? 'is-active' : '' }}">Daftar Stasiun</a>
        @auth
            <a href="{{ route('profile.index') }}" class="desktop-nav-link {{ $activeNav === 'profile' ? 'is-active' : '' }}">Profil</a>
        @endauth
    </nav>

    <div class="header-right-group">
        <nav class="nav-actions" aria-label="Navigasi akun">
            @auth
                <a href="{{ route('profile.index') }}" class="welcome-user welcome-user-link" title="Buka Profil Saya">Hai, {{ Auth::user()->name }}</a>
                @if (Auth::user()->isAdmin())
                    <a class="nav-admin-btn" href="{{ url('/admin') }}" data-admin-dashboard-btn>Dashboard Admin</a>
                @endif
                <form method="POST" action="{{ route('logout') }}" class="inline-logout-form">
                    @csrf
                    <button class="nav-login-pill" type="submit">Keluar</button>
                </form>
            @else
                <a class="nav-login-pill nav-login" href="{{ route('login') }}">Sign In</a>
                <a class="nav-join" href="{{ route('register') }}">Sign Up</a>
            @endauth
        </nav>

        <button type="button" class="hamburger-btn" aria-label="Buka menu navigasi" aria-expanded="false" data-menu-toggle>
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true">
                <line x1="4" y1="6" x2="20" y2="6"></line>
                <line x1="4" y1="12" x2="20" y2="12"></line>
                <line x1="4" y1="18" x2="20" y2="18"></line>
            </svg>
        </button>
    </div>
</header>

<nav class="mobile-drawer" hidden data-mobile-drawer aria-label="Menu navigasi mobile">
    <div class="mobile-drawer-inner">
        <a href="{{ route('home') }}" class="drawer-link {{ $activeNav === 'home' ? 'is-active' : '' }}">Home</a>
        <a href="{{ route('vehicles.index') }}" class="drawer-link {{ $activeNav === 'vehicles' ? 'is-active' : '' }}">
            Kendaraanku (<span data-active-vehicle-brand>Pilih Kendaraan</span>)
        </a>
        <a href="{{ route('stations.index') }}" class="drawer-link {{ $activeNav === 'stations' ? 'is-active' : '' }}">Daftar Stasiun</a>
        @if ($activeNav === 'stations')
            <button type="button" class="drawer-link drawer-btn" data-vehicle-modal-open>
                Kendaraan Aktif: <span data-active-vehicle-brand>Semua Konektor</span>
            </button>
        @endif
        @auth
            <a href="{{ route('profile.index') }}" class="drawer-link {{ $activeNav === 'profile' ? 'is-active' : '' }}">Profil Saya</a>
            <span class="drawer-user">Masuk sebagai {{ Auth::user()->name }}</span>
            @if (Auth::user()->isAdmin())
                <a href="{{ url('/admin') }}" class="drawer-link drawer-admin-link">Dashboard Admin</a>
            @endif
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit" class="drawer-link drawer-logout">Keluar</button>
            </form>
        @else
            <a href="{{ route('login') }}" class="drawer-link">Sign In</a>
            <a href="{{ route('register') }}" class="drawer-link">Sign Up</a>
        @endauth
    </div>
</nav>
