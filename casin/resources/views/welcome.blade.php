<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#eefbfc">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="casin-user-id" content="{{ Auth::id() ?? '' }}">
    <title>CasIn.id - Temukan Stasiun Pengisian Daya Terdekat</title>
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" crossorigin="">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="landing-page">
    @include('partials.site-header', ['activeNav' => 'home'])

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
            $heroBrandLabel = trim(($firstActive['brand'] ?? '').' '.($firstActive['model'] ?? '')) ?: 'Merek Kendaraan';
            $heroConnectorLabel = 'Konektor '.($firstActive['default_connector_type'] ?? '-');
        } elseif ($activeVehicles->count() > 1) {
            $heroBrandLabel = $activeVehicles->count().' Kendaraan Aktif';
            $heroConnectorLabel = 'Konektor '.$activeVehicles->pluck('default_connector_type')->filter()->unique()->implode(', ');
        } else {
            $heroBrandLabel = 'Merek Kendaraan';
            $heroConnectorLabel = 'Jenis Konektor';
        }
    @endphp

    <main class="landing-main">
        <section class="figma-hero-section">
            <div class="figma-hero-inner">
                <div class="figma-hero-grid">
                    <div class="figma-hero-content">
                        <div class="verified-pill">
                            <span class="verified-dot" aria-hidden="true"></span>
                            <span>1.000+ Stasiun Pengisian Daya Terverifikasi</span>
                        </div>

                        <h1 class="figma-hero-title">
                            Temukan Stasiun Pengisian Daya Terdekat &amp; Sesuai Kendaraanmu
                        </h1>

                        <p class="figma-hero-copy hero-copy">
                            Informasi stasiun pengisian daya kendaraan listrik yang akurat, real-time, dan kompatibel dengan mobilmu.
                        </p>

                        <div class="figma-hero-actions">
                            <a class="btn-gradient-cta hero-cta" href="#cari-stasiun">
                                <span>Cari Stasiun Sekarang</span>
                                <svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true">
                                    <path d="M7.5 4.5L13 10L7.5 15.5" stroke-linecap="round" stroke-linejoin="round"/>
                                </svg>
                            </a>
                        </div>
                    </div>

                    <div class="figma-hero-visual" aria-hidden="true">
                        <div class="hero-image-container">
                            <img
                                src="{{ asset('images/hero-ev-car.jpg') }}"
                                alt="Mobil Listrik CasIn.id"
                                class="hero-ev-image"
                                loading="eager"
                            >
                        </div>
                    </div>
                </div>

                <div class="figma-hero-bottom">
                    <div class="active-vehicle-card" id="active-vehicle-widget">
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
                                <p class="active-vehicle-meta" data-active-vehicle-brand>{{ $heroBrandLabel }}</p>
                                <p class="active-vehicle-meta" data-active-vehicle-connector>{{ $heroConnectorLabel }}</p>
                            </div>
                        </div>
                        <button type="button" class="btn-choose-vehicle" data-vehicle-modal-open>
                            Pilih Kendaraan
                        </button>
                    </div>

                    <div class="location-widget" id="location-widget" aria-live="polite">
                        <span class="location-dot" aria-hidden="true"></span>
                        <div class="location-copy">
                            <p class="location-title">Lokasi perangkatmu</p>
                            <p class="location-status" data-location-status>Belum aktif - aktifkan akses lokasi untuk mengurutkan stasiun terdekat secara real-time.</p>
                        </div>
                        <button class="location-button" type="button" data-location-button>Aktifkan lokasi</button>
                    </div>
                </div>
            </div>
        </section>

        <section class="figma-catalog-section">
            @include('partials.station-catalog', [
                'showIntro' => true,
                'formAction' => route('home'),
            ])
        </section>
    </main>

    @include('partials.vehicle-modal')
    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" crossorigin="" defer></script>
</body>
</html>
