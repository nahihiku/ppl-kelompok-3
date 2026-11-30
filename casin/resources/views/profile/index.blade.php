<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#ffffff">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="casin-user-id" content="{{ Auth::id() ?? '' }}">
    <title>Profil Saya - CasIn.id</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="profile-page" data-profile-page>
    @include('partials.site-header', ['activeNav' => 'profile'])

    @if (session('status'))
        <div class="site-status-banner" role="status">
            <span>{{ session('status') }}</span>
        </div>
    @endif

    @if ($errors->any())
        <div class="site-error-banner" role="alert">
            <span>{{ $errors->first() }}</span>
        </div>
    @endif

    @php
        $myVehicles = isset($userVehicles) ? collect($userVehicles) : collect();
        $activeCount = $myVehicles->filter(fn (array $v): bool => ! empty($v['is_active']))->count();
        $ownedMasterSet = collect($ownedMasterIds ?? []);
        $nameParts = preg_split('/\s+/', trim((string) $user->name)) ?: ['U'];
        $initials = strtoupper(
            mb_substr($nameParts[0], 0, 1) . (isset($nameParts[1]) ? mb_substr($nameParts[1], 0, 1) : '')
        );
    @endphp

    <main class="profile-main">
        <section class="profile-hero-card" aria-labelledby="profile-heading">
            <div class="profile-identity">
                <div class="profile-avatar" aria-hidden="true">{{ $initials ?: 'U' }}</div>
                <div class="profile-identity-meta">
                    <div class="profile-name-row">
                        <h1 id="profile-heading" class="profile-name">{{ $user->name }}</h1>
                        <span class="profile-role-pill {{ $user->isAdmin() ? 'is-admin' : '' }}">
                            {{ $user->isAdmin() ? 'Administrator' : 'Pengguna EV' }}
                        </span>
                        @if (! empty($user->google_id))
                            <span class="profile-google-pill">Akun Google Terhubung</span>
                        @endif
                    </div>
                    <p class="profile-email">{{ $user->email }}</p>
                    <p class="profile-submeta">
                        <span>No. HP: {{ $user->phone ?: 'Belum diatur' }}</span>
                        <span>&middot;</span>
                        <span>Bergabung {{ $user->created_at ? $user->created_at->format('d M Y') : '-' }}</span>
                    </p>
                </div>
            </div>

            <div class="profile-stats-row">
                <a href="#kendaraan" class="profile-stat-chip">
                    <strong>{{ $myVehicles->count() }}</strong>
                    <span>Kendaraan Saya</span>
                </a>
                <a href="#kendaraan" class="profile-stat-chip">
                    <strong>{{ $activeCount }}</strong>
                    <span>Aktif di Filter</span>
                </a>
                <a href="#favorit" class="profile-stat-chip">
                    <strong>{{ $favorites->count() }}</strong>
                    <span>Stasiun Favorit</span>
                </a>
                <a href="#ulasan" class="profile-stat-chip">
                    <strong>{{ $reviews->count() }}</strong>
                    <span>Ulasan Saya</span>
                </a>
            </div>
        </section>

        {{-- Section 1: Garasi Kendaraan Saya (Pakai Data User, Pilih 1 atau Lebih) --}}
        <section id="kendaraan" class="profile-section-card" aria-labelledby="profile-vehicles-heading">
            <div class="profile-section-head">
                <div>
                    <h2 id="profile-vehicles-heading" class="profile-section-title">Kendaraan Saya (Pilih 1 atau Lebih)</h2>
                    <p class="profile-section-subtitle">
                        Kelola mobil dan motor listrik pada akun Anda. Anda dapat menambahkan 1 atau lebih kendaraan dari katalog dan memilih 1 atau lebih kendaraan aktif untuk menyaring titik SPKLU secara otomatis.
                    </p>
                </div>
                <a href="{{ route('stations.index') }}" class="btn-outline-pill">Cari Stasiun Sesuai Kendaraan</a>
            </div>

            <div class="profile-garage-grid">
                {{-- Sub-section A: Kendaraan yang Sudah Dimiliki User --}}
                <div class="profile-subcard">
                    <div class="profile-subcard-head">
                        <h3>Daftar Kendaraan di Profil Anda</h3>
                        <span class="profile-count-badge">{{ $myVehicles->count() }} Terdaftar</span>
                    </div>

                    @if ($myVehicles->isNotEmpty())
                        <form method="POST" action="{{ route('profile.vehicles.activate') }}" class="profile-active-vehicles-form">
                            @csrf
                            <p class="profile-helper-text">Centang 1 atau lebih kendaraan di bawah ini untuk dijadikan kendaraan aktif pada filter peta dan daftar stasiun.</p>
                            <div class="profile-owned-list">
                                @foreach ($myVehicles as $uv)
                                    @php
                                        $isMotor = str_contains(strtolower((string) $uv['category']), 'motor');
                                    @endphp
                                    <div class="profile-owned-item {{ !empty($uv['is_active']) ? 'is-active' : '' }}" data-profile-owned-item>
                                        <label class="profile-owned-check">
                                            <input
                                                type="checkbox"
                                                name="active_vehicle_ids[]"
                                                value="{{ $uv['user_vehicle_id'] }}"
                                                @checked(!empty($uv['is_active']))
                                            >
                                            <span class="profile-owned-body">
                                                <span class="profile-owned-title">
                                                    <strong>{{ $uv['brand'] }} {{ $uv['model'] }}</strong>
                                                    @if (!empty($uv['is_active']))
                                                        <span class="vehicle-active-tag">Aktif</span>
                                                    @endif
                                                </span>
                                                <span class="profile-owned-specs">
                                                    <span class="vehicle-type-badge {{ $isMotor ? 'is-motor' : 'is-mobil' }}">{{ $uv['category'] }}</span>
                                                    <span>{{ number_format((float) $uv['battery_capacity_kwh'], 1, ',', '.') }} kWh</span>
                                                    <span>&middot;</span>
                                                    <span>Konektor {{ $uv['default_connector_type'] }}</span>
                                                </span>
                                            </span>
                                        </label>

                                        <button
                                            type="submit"
                                            form="delete-profile-vehicle-{{ $uv['user_vehicle_id'] }}"
                                            class="profile-delete-btn"
                                            title="Hapus kendaraan dari profil"
                                        >
                                            Hapus
                                        </button>
                                    </div>
                                @endforeach
                            </div>

                            <div class="profile-owned-actions">
                                <button type="submit" class="btn-gradient-pill">Simpan Pilihan Kendaraan Aktif</button>
                                <button type="submit" name="single_vehicle_id" value="reset" class="btn-outline-pill">Nonaktifkan Semua Filter</button>
                            </div>
                        </form>

                        @foreach ($myVehicles as $uv)
                            <form
                                id="delete-profile-vehicle-{{ $uv['user_vehicle_id'] }}"
                                method="POST"
                                action="{{ route('profile.vehicles.destroy', $uv['user_vehicle_id']) }}"
                                hidden
                            >
                                @csrf
                                @method('DELETE')
                            </form>
                        @endforeach
                    @else
                        <div class="profile-empty-box">
                            <p>Belum ada kendaraan tersimpan di akun Anda. Silakan pilih 1 atau lebih kendaraan dari katalog di samping untuk menambahkannya.</p>
                        </div>
                    @endif
                </div>

                {{-- Sub-section B: Tambah 1 atau Lebih Kendaraan dari Katalog --}}
                <div class="profile-subcard">
                    <div class="profile-subcard-head">
                        <h3>Tambah Kendaraan ke Profil</h3>
                        <span class="profile-count-badge is-accent" data-profile-selected-count>0 dipilih</span>
                    </div>

                    <div class="profile-catalog-controls">
                        <input
                            type="search"
                            class="profile-search-input"
                            placeholder="Cari merek, model, atau konektor..."
                            data-profile-vehicle-search
                            aria-label="Cari kendaraan di katalog"
                        >
                        <div class="profile-cat-tabs" role="group" aria-label="Filter kategori kendaraan">
                            <button type="button" class="profile-cat-btn is-active" data-profile-cat-filter="">Semua</button>
                            <button type="button" class="profile-cat-btn" data-profile-cat-filter="mobil">Mobil Listrik</button>
                            <button type="button" class="profile-cat-btn" data-profile-cat-filter="motor">Motor Listrik</button>
                        </div>
                    </div>

                    <form method="POST" action="{{ route('profile.vehicles.store') }}" class="profile-add-vehicles-form" data-profile-add-form>
                        @csrf
                        <div class="profile-catalog-checklist" data-profile-catalog-list>
                            @foreach ($vehicles as $vehicle)
                                @php
                                    $alreadyOwned = $ownedMasterSet->contains((string) $vehicle['id']);
                                    $catLower = strtolower((string) $vehicle['category']);
                                @endphp
                                <label
                                    class="profile-catalog-item {{ $alreadyOwned ? 'is-owned' : '' }}"
                                    data-profile-catalog-item
                                    data-search="{{ strtolower($vehicle['brand'].' '.$vehicle['model'].' '.$vehicle['category'].' '.$vehicle['default_connector_type']) }}"
                                    data-category="{{ str_contains($catLower, 'motor') ? 'motor' : 'mobil' }}"
                                >
                                    <input
                                        type="checkbox"
                                        name="vehicle_ids[]"
                                        value="{{ $vehicle['id'] }}"
                                        data-profile-vehicle-checkbox
                                    >
                                    <span class="profile-catalog-info">
                                        <strong>{{ $vehicle['brand'] }} {{ $vehicle['model'] }}</strong>
                                        <small>{{ $vehicle['category'] }} &middot; {{ number_format((float) $vehicle['battery_capacity_kwh'], 1, ',', '.') }} kWh &middot; {{ $vehicle['default_connector_type'] }}</small>
                                    </span>
                                    @if ($alreadyOwned)
                                        <span class="profile-owned-badge">Sudah di Profil</span>
                                    @else
                                        <span class="profile-conn-pill">{{ $vehicle['default_connector_type'] }}</span>
                                    @endif
                                </label>
                            @endforeach
                        </div>

                        <label class="profile-activate-toggle">
                            <input type="checkbox" name="activate_selected" value="1" checked>
                            <span>Aktifkan kendaraan yang baru ditambahkan untuk filter SPKLU</span>
                        </label>

                        <button type="submit" class="btn-kendaraanku-submit">
                            Tambahkan Kendaraan Terpilih ke Profil
                        </button>
                    </form>
                </div>
            </div>
        </section>

        {{-- Section 2: Stasiun Favorit Saya --}}
        <section id="favorit" class="profile-section-card" aria-labelledby="profile-favorites-heading">
            <div class="profile-section-head">
                <div>
                    <h2 id="profile-favorites-heading" class="profile-section-title">Stasiun Favorit Saya</h2>
                    <p class="profile-section-subtitle">Daftar titik SPKLU yang Anda simpan untuk akses cepat perjalanan berikutnya.</p>
                </div>
            </div>

            @if ($favorites->isNotEmpty())
                <div class="profile-favorites-grid">
                    @foreach ($favorites as $fav)
                        <article class="profile-favorite-card">
                            <div class="profile-favorite-top">
                                <div class="station-badges">
                                    <span class="badge-operator">{{ $fav['operator_badge'] }}</span>
                                    <span class="badge-status badge-status-{{ $fav['current_status'] }}">
                                        <span class="badge-status-dot" aria-hidden="true"></span>
                                        {{ $fav['status_label'] }}
                                    </span>
                                </div>
                                @if ($fav['reviews_count'] > 0)
                                    <span class="badge-rating">
                                        <svg viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                                            <path d="M9.049 2.927c.3-.921 1.603-.921 1.902 0l1.286 3.957a1 1 0 00.95.69h4.162c.969 0 1.371 1.24.588 1.81l-3.368 2.448a1 1 0 00-.364 1.118l1.287 3.957c.3.921-.755 1.688-1.54 1.118l-3.368-2.448a1 1 0 00-1.176 0l-3.368 2.448c-.784.57-1.838-.197-1.539-1.118l1.287-3.957a1 1 0 00-.364-1.118L2.067 9.384c-.783-.57-.38-1.81.588-1.81h4.162a1 1 0 00.95-.69l1.282-3.957z"/>
                                        </svg>
                                        <span>{{ number_format((float) $fav['rating_average'], 1) }}</span>
                                    </span>
                                @endif
                            </div>

                            <h3>{{ $fav['name'] }}</h3>
                            <p class="profile-fav-address">{{ $fav['address'] }}</p>
                            <p class="profile-fav-meta">
                                Konektor: <strong>{{ $fav['connectors'] }}</strong>
                                &middot;
                                {{ $fav['price_per_kwh'] > 0 ? 'Rp '.number_format($fav['price_per_kwh'], 0, ',', '.').'/kWh' : 'Tarif belum diketahui' }}
                            </p>

                            <div class="profile-fav-actions">
                                <a href="{{ $fav['detail_url'] }}" class="btn-gradient-pill">Lihat Detail</a>
                                @if (! empty($fav['direct_nav_url']))
                                    <a href="{{ $fav['direct_nav_url'] }}" target="_blank" rel="noopener noreferrer" class="btn-outline-pill">Navigate</a>
                                @endif
                                <form method="POST" action="{{ route('stations.favorite', $fav['id']) }}" class="inline-form">
                                    @csrf
                                    <button type="submit" class="profile-delete-btn">Hapus</button>
                                </form>
                            </div>
                        </article>
                    @endforeach
                </div>
            @else
                <div class="profile-empty-box">
                    <p>Anda belum menyimpan stasiun favorit. Buka halaman detail stasiun lalu tekan ikon hati untuk menyimpannya di sini.</p>
                </div>
            @endif
        </section>

        {{-- Section 3: Riwayat Rating & Ulasan Saya --}}
        <section id="ulasan" class="profile-section-card" aria-labelledby="profile-reviews-heading">
            <div class="profile-section-head">
                <div>
                    <h2 id="profile-reviews-heading" class="profile-section-title">Riwayat Rating &amp; Ulasan Saya</h2>
                    <p class="profile-section-subtitle">Penilaian dan komentar yang telah Anda kirimkan untuk stasiun pengisian daya.</p>
                </div>
            </div>

            @if ($reviews->isNotEmpty())
                <div class="reviews-list">
                    @foreach ($reviews as $rev)
                        <article class="review-card">
                            <div class="review-card-top">
                                <a href="{{ $rev['detail_url'] }}" class="profile-review-station-link">
                                    <strong>{{ $rev['station_name'] }}</strong>
                                </a>
                                <span>{{ $rev['time'] }} &middot; {{ $rev['rating'] }}/5</span>
                            </div>
                            <div class="review-card-stars" aria-label="Rating {{ $rev['rating'] }} dari 5">
                                @for ($i = 1; $i <= 5; $i++)
                                    <svg class="star-icon-sm {{ $i <= $rev['rating'] ? 'is-filled' : 'is-empty' }}" viewBox="0 0 20 20" fill="{{ $i <= $rev['rating'] ? 'currentColor' : 'none' }}" stroke="currentColor" stroke-width="1.6" aria-hidden="true">
                                        <path d="M9.049 2.927c.3-.921 1.603-.921 1.902 0l1.286 3.957a1 1 0 00.95.69h4.162c.969 0 1.371 1.24.588 1.81l-3.368 2.448a1 1 0 00-.364 1.118l1.287 3.957c.3.921-.755 1.688-1.54 1.118l-3.368-2.448a1 1 0 00-1.176 0l-3.368 2.448c-.784.57-1.838-.197-1.539-1.118l1.287-3.957a1 1 0 00-.364-1.118L2.067 9.384c-.783-.57-.38-1.81.588-1.81h4.162a1 1 0 00.95-.69l1.282-3.957z"/>
                                    </svg>
                                @endfor
                            </div>
                            @if (!empty($rev['comment']))
                                <p>{{ $rev['comment'] }}</p>
                            @endif
                            <div class="review-owner-actions">
                                <a href="{{ $rev['detail_url'] }}" class="review-link-btn">Lihat di Stasiun</a>
                                <form method="POST" action="{{ route('stations.reviews.destroy', [$rev['station_id'], $rev['id']]) }}" class="inline-form">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="review-link-btn is-danger">Hapus Ulasan</button>
                                </form>
                            </div>
                        </article>
                    @endforeach
                </div>
            @else
                <div class="profile-empty-box">
                    <p>Anda belum memberikan ulasan pada stasiun mana pun.</p>
                </div>
            @endif
        </section>

        {{-- Section 4: Pengaturan Akun Profil --}}
        <section id="akun" class="profile-section-card" aria-labelledby="profile-account-heading">
            <div class="profile-section-head">
                <div>
                    <h2 id="profile-account-heading" class="profile-section-title">Pengaturan Akun</h2>
                    <p class="profile-section-subtitle">Perbarui nama, nomor HP, atau kata sandi akun CasIn.id Anda.</p>
                </div>
            </div>

            <form method="POST" action="{{ route('profile.update') }}" class="profile-account-form">
                @csrf
                @method('PATCH')

                <div class="profile-form-grid">
                    <div class="field-group">
                        <label for="profile-name">Nama Lengkap</label>
                        <input id="profile-name" name="name" type="text" value="{{ old('name', $user->name) }}" required>
                    </div>

                    <div class="field-group">
                        <label for="profile-email">Email Terdaftar</label>
                        <input id="profile-email" type="email" value="{{ $user->email }}" readonly class="is-readonly">
                    </div>

                    <div class="field-group">
                        <label for="profile-phone">Nomor HP Aktif</label>
                        <input id="profile-phone" name="phone" type="tel" value="{{ old('phone', $user->phone) }}" placeholder="Contoh: +628123456789">
                    </div>

                    <div class="field-group">
                        <label for="profile-password">Kata Sandi Baru (Opsional)</label>
                        <input id="profile-password" name="password" type="password" minlength="8" placeholder="Kosongkan jika tidak diubah">
                    </div>

                    <div class="field-group">
                        <label for="profile-password-confirm">Konfirmasi Kata Sandi Baru</label>
                        <input id="profile-password-confirm" name="password_confirmation" type="password" minlength="8" placeholder="Ulangi kata sandi baru">
                    </div>
                </div>

                <div class="profile-form-footer">
                    <button type="submit" class="btn-gradient-pill">Simpan Perubahan Profil</button>
                </div>
            </form>
        </section>
    </main>
</body>
</html>
