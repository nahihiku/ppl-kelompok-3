<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#ffffff">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="casin-user-id" content="{{ Auth::id() ?? '' }}">
    <title>Kendaraanku - CasIn.id</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="kendaraanku-page" data-kendaraanku-page>
    @include('partials.site-header', ['activeNav' => 'vehicles'])

    @if (session('status'))
        <div class="site-status-banner" role="status">
            <span>{{ session('status') }}</span>
        </div>
    @endif

    @php
        $myVehicles = isset($userVehicles) ? collect($userVehicles) : collect();
        $activeVehicles = $myVehicles->filter(fn (array $v): bool => ! empty($v['is_active']))->values();
        if ($activeVehicles->count() === 1) {
            $firstActive = $activeVehicles->first();
            $bannerBrand = $firstActive['brand'] ?? 'Belum dipilih';
            $bannerModel = $firstActive['model'] ?? 'Tambahkan atau pilih kendaraan';
        } elseif ($activeVehicles->count() > 1) {
            $bannerBrand = $activeVehicles->count().' Kendaraan Aktif';
            $bannerModel = $activeVehicles->map(fn (array $v): string => trim(($v['brand'] ?? '').' '.($v['model'] ?? '')))->implode(', ');
        } else {
            $bannerBrand = 'Belum dipilih';
            $bannerModel = 'Tambahkan atau pilih kendaraan';
        }
    @endphp

    <main class="kendaraanku-main">
        @auth
            <div class="profile-sync-hint">
                <span>Kendaraan di bawah ini tersimpan langsung pada data akun Anda ({{ Auth::user()->name }}). Anda juga dapat memilih dan menambah 1 atau lebih kendaraan di halaman Profil.</span>
                <a href="{{ route('profile.index') }}#kendaraan" class="profile-sync-hint-link">Kelola di Profil</a>
            </div>
        @else
            <div class="profile-sync-hint is-guest">
                <span>Masuk ke akun CasIn.id untuk menyimpan dan memilih kendaraan Anda secara permanen di Profil.</span>
                <a href="{{ route('login') }}" class="profile-sync-hint-link">Masuk Sekarang</a>
            </div>
        @endauth

        <div class="active-vehicle-card kendaraanku-banner-card" id="active-vehicle-widget">
            <div class="active-vehicle-left">
                <div class="active-vehicle-icon" aria-hidden="true">
                    <svg viewBox="0 0 32 32" fill="none" xmlns="http://www.w3.org/2000/svg">
                        <path d="M7 15L9 9.2C9.4 8 10.5 7.2 11.8 7.2H20.2C21.5 7.2 22.6 8 23 9.2L25 15" stroke="#FFFFFF" stroke-width="2" stroke-linecap="round"/>
                        <rect x="5" y="15" width="22" height="8" rx="2.5" stroke="#FFFFFF" stroke-width="2"/>
                        <path d="M7 23V25.5M25 23V25.5" stroke="#FFFFFF" stroke-width="2.2" stroke-linecap="round"/>
                        <circle cx="9.5" cy="19" r="1.3" fill="#FFFFFF"/>
                        <circle cx="22.5" cy="19" r="1.3" fill="#FFFFFF"/>
                        <path d="M16.6 10.5L14.2 14H16.2L15.4 17.5L17.8 14H15.8L16.6 10.5Z" fill="#00D2E8"/>
                    </svg>
                </div>
                <div class="active-vehicle-info">
                    <p class="active-vehicle-heading">Kendaraan Aktif</p>
                    <p class="active-vehicle-meta" data-active-vehicle-brand data-active-vehicle-brand-only>{{ $bannerBrand }}</p>
                    <p class="active-vehicle-meta" data-active-vehicle-connector data-active-vehicle-model-only>{{ $bannerModel }}</p>
                </div>
            </div>
            <button type="button" class="btn-choose-vehicle" data-vehicle-modal-open>
                Pilih Kendaraan
            </button>
        </div>

        <section class="kendaraanku-list-section" aria-labelledby="daftar-kendaraanku-heading">
            <h1 id="daftar-kendaraanku-heading" class="kendaraanku-section-title">DAFTAR KENDARAANKU</h1>

            <div class="kendaraanku-table-card">
                <div class="kendaraanku-table-scroll">
                    <table class="kendaraanku-table">
                        <thead>
                            <tr>
                                <th>NO.</th>
                                <th>MEREK KENDARAAN</th>
                                <th>MODEL KENDARAAN</th>
                                <th>JENIS KENDARAAN</th>
                                <th>KAPASITAS BATERAI</th>
                                <th>TIPE KONEKTOR</th>
                                <th>AKSI</th>
                            </tr>
                        </thead>
                        <tbody data-my-vehicles-tbody>
                            @forelse ($myVehicles as $index => $uv)
                                @php
                                    $isMotor = str_contains(strtolower((string) $uv['category']), 'motor');
                                @endphp
                                <tr
                                    data-my-vehicle-row
                                    data-user-vehicle-id="{{ $uv['user_vehicle_id'] }}"
                                    data-vehicle-id="{{ $uv['vehicle_id'] }}"
                                    data-brand="{{ $uv['brand'] }}"
                                    data-model="{{ $uv['model'] }}"
                                    data-category="{{ $uv['category'] }}"
                                    data-battery="{{ $uv['battery_capacity_kwh'] }}"
                                    data-connector="{{ $uv['default_connector_type'] }}"
                                    data-is-active="{{ !empty($uv['is_active']) ? '1' : '0' }}"
                                >
                                    <td class="col-no">{{ $index + 1 }}</td>
                                    <td>
                                        {{ $uv['brand'] }}
                                        @if (!empty($uv['is_active']))
                                            <span class="vehicle-active-tag">Aktif</span>
                                        @endif
                                    </td>
                                    <td>{{ $uv['model'] }}</td>
                                    <td>
                                        <span class="vehicle-type-badge {{ $isMotor ? 'is-motor' : 'is-mobil' }}">
                                            <span class="vehicle-type-dot" aria-hidden="true"></span>
                                            <span>{{ $uv['category'] }}</span>
                                        </span>
                                    </td>
                                    <td>{{ number_format((float) $uv['battery_capacity_kwh'], 1, ',', '.') }} kWh</td>
                                    <td>{{ $uv['default_connector_type'] }}</td>
                                    <td>
                                        <div class="vehicle-table-actions">
                                            <button
                                                type="button"
                                                class="vehicle-action-btn is-view"
                                                title="Lihat Detail / Jadikan Aktif"
                                                aria-label="Lihat detail {{ $uv['brand'] }} {{ $uv['model'] }}"
                                                data-vehicle-view="{{ $uv['user_vehicle_id'] }}"
                                            >
                                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                                    <path d="M1.5 12S5.5 5 12 5s10.5 7 10.5 7-4 7-10.5 7S1.5 12 1.5 12Z" stroke-linecap="round" stroke-linejoin="round"/>
                                                    <circle cx="12" cy="12" r="3"/>
                                                </svg>
                                            </button>
                                            <button
                                                type="button"
                                                class="vehicle-action-btn is-edit"
                                                title="Ubah Kendaraan"
                                                aria-label="Ubah {{ $uv['brand'] }} {{ $uv['model'] }}"
                                                data-vehicle-edit="{{ $uv['user_vehicle_id'] }}"
                                            >
                                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                                    <path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7" stroke-linecap="round" stroke-linejoin="round"/>
                                                    <path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5Z" stroke-linecap="round" stroke-linejoin="round"/>
                                                </svg>
                                            </button>
                                            <button
                                                type="button"
                                                class="vehicle-action-btn is-delete"
                                                title="Hapus Kendaraan"
                                                aria-label="Hapus {{ $uv['brand'] }} {{ $uv['model'] }}"
                                                data-vehicle-delete="{{ $uv['user_vehicle_id'] }}"
                                            >
                                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                                    <polyline points="3 6 5 6 21 6" stroke-linecap="round" stroke-linejoin="round"/>
                                                    <path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2" stroke-linecap="round" stroke-linejoin="round"/>
                                                </svg>
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr data-my-vehicles-empty-row>
                                    <td colspan="7" class="kendaraanku-empty-cell">
                                        Belum ada kendaraan di daftar Kendaraanku. Klik tombol tambah (+) di kanan bawah untuk menambahkan kendaraan.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                <div class="kendaraanku-table-footer-space" aria-hidden="true"></div>
            </div>

            <div class="kendaraanku-fab-wrap">
                <button
                    type="button"
                    class="kendaraanku-fab-btn"
                    aria-label="Tambah Kendaraanku"
                    title="Tambah Kendaraanku"
                    data-add-vehicle-open
                >
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true">
                        <line x1="12" y1="5" x2="12" y2="19"></line>
                        <line x1="5" y1="12" x2="19" y2="12"></line>
                    </svg>
                </button>
            </div>
        </section>
    </main>

    @include('partials.vehicle-modal')
</body>
</html>
