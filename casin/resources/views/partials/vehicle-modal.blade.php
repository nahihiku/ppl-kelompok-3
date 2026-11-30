@php
    $myVehiclesList = isset($userVehicles) ? collect($userVehicles) : collect();
    $masterVehiclesList = isset($vehicles) ? collect($vehicles) : collect();
@endphp

<script id="casin-master-vehicles" type="application/json">@json($masterVehiclesList->values())</script>
<script id="casin-user-vehicles" type="application/json">@json($myVehiclesList->values())</script>

<div class="modal-backdrop" id="vehicle-modal" hidden data-vehicle-modal role="dialog" aria-modal="true" aria-labelledby="vehicle-modal-title">
    <div class="modal-card">
        <div class="modal-header">
            <div>
                <h2 id="vehicle-modal-title" class="modal-title">Pilih Kendaraan Aktif</h2>
                <p class="modal-subtitle">Pilih 1 atau lebih kendaraan dari daftar Anda. Stasiun pengisian akan disesuaikan dengan konektor kendaraan yang dipilih.</p>
            </div>
            <button type="button" class="modal-close-btn" aria-label="Tutup dialog" data-vehicle-modal-close>
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                    <path d="M18 6L6 18M6 6L18 18" stroke-linecap="round"/>
                </svg>
            </button>
        </div>

        <div class="vehicle-options-list" data-user-vehicle-options>
            @forelse ($myVehiclesList as $uv)
                <label
                    class="vehicle-option-item {{ !empty($uv['is_active']) ? 'is-selected' : '' }}"
                    data-vehicle-option
                    data-user-vehicle-id="{{ $uv['user_vehicle_id'] }}"
                    data-vehicle-id="{{ $uv['vehicle_id'] }}"
                    data-vehicle-brand="{{ $uv['brand'] }} {{ $uv['model'] }}"
                    data-vehicle-brand-only="{{ $uv['brand'] }}"
                    data-vehicle-model-only="{{ $uv['model'] }}"
                    data-vehicle-connector="{{ $uv['default_connector_type'] }}"
                    data-vehicle-category="{{ $uv['category'] }}"
                    data-vehicle-battery="{{ $uv['battery_capacity_kwh'] }}"
                >
                    <input
                        type="checkbox"
                        class="vehicle-option-checkbox"
                        value="{{ $uv['user_vehicle_id'] }}"
                        data-vehicle-checkbox
                        @checked(!empty($uv['is_active']))
                    >
                    <span class="vehicle-option-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                            <path d="M5 11L6.5 6.5C6.8 5.6 7.6 5 8.6 5H15.4C16.4 5 17.2 5.6 17.5 6.5L19 11M3 16V12.5C3 11.7 3.7 11 4.5 11H19.5C20.3 11 21 11.7 21 12.5V16C21 16.6 20.6 17 20 17H19V18.5C19 19.1 18.6 19.5 18 19.5H17C16.4 19.5 16 19.1 16 18.5V17H8V18.5C8 19.1 7.6 19.5 7 19.5H6C5.4 19.5 5 19.1 5 18.5V17H4C3.4 17 3 16.6 3 16Z" stroke-linecap="round" stroke-linejoin="round"/>
                            <circle cx="7" cy="14" r="1" fill="currentColor"/>
                            <circle cx="17" cy="14" r="1" fill="currentColor"/>
                        </svg>
                    </span>
                    <span class="vehicle-option-body">
                        <strong>{{ $uv['brand'] }} {{ $uv['model'] }}</strong>
                        <span>{{ $uv['category'] }} &middot; Konektor {{ $uv['default_connector_type'] }} &middot; {{ number_format((float) $uv['battery_capacity_kwh'], 1, ',', '.') }} kWh</span>
                    </span>
                    <span class="vehicle-option-badge">{{ $uv['default_connector_type'] }}</span>
                </label>
            @empty
                <div class="empty-user-vehicles-box" data-user-vehicle-empty>
                    @auth
                        <p>Anda belum menambahkan kendaraan ke akun Profil Anda. Pilih 1 atau lebih kendaraan sekarang untuk menyaring stasiun otomatis.</p>
                        <div class="empty-vehicle-cta-group">
                            <a href="{{ route('profile.index') }}#kendaraan" class="btn-gradient-pill">Pilih Mobil di Profil</a>
                            <button type="button" class="btn-outline-pill" data-open-add-from-active-modal>
                                Tambah Cepat
                            </button>
                        </div>
                    @else
                        <p>Masuk ke akun Anda untuk memilih dan menyimpan kendaraan di Profil, atau tambahkan kendaraan sementara pada sesi ini.</p>
                        <div class="empty-vehicle-cta-group">
                            <a href="{{ route('login') }}" class="btn-gradient-pill">Masuk Akun</a>
                            <button type="button" class="btn-outline-pill" data-open-add-from-active-modal>
                                Tambah Kendaraanku
                            </button>
                        </div>
                    @endauth
                </div>
            @endforelse
        </div>

        <div class="modal-footer modal-footer-stack">
            <button type="button" class="btn-kendaraanku-submit" data-vehicle-apply @if($myVehiclesList->isEmpty()) hidden @endif>
                Terapkan Pilihan Kendaraan
            </button>
            @auth
                <a href="{{ route('profile.index') }}#kendaraan" class="vehicle-manage-link">Pilih &amp; Tambah Mobil di Profil</a>
            @endauth
            <a href="{{ route('vehicles.index') }}" class="vehicle-manage-link">Kelola Daftar Kendaraanku</a>
            <button type="button" class="vehicle-reset-btn" data-vehicle-reset>Tampilkan Semua Konektor</button>
        </div>
    </div>
</div>

<div class="modal-backdrop" id="add-vehicle-modal" hidden data-add-vehicle-modal role="dialog" aria-modal="true" aria-labelledby="add-vehicle-modal-title">
    <div class="modal-card modal-card-kendaraanku">
        <div class="modal-header modal-header-kendaraanku">
            <h2 id="add-vehicle-modal-title" class="modal-title-kendaraanku" data-add-vehicle-modal-title>Tambah Kendaraanku</h2>
            <button type="button" class="modal-close-plain" aria-label="Tutup dialog" data-add-vehicle-close>
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                    <path d="M18 6L6 18M6 6L18 18" stroke-linecap="round"/>
                </svg>
            </button>
        </div>

        <form method="POST" action="{{ route('vehicles.store') }}" class="kendaraanku-modal-form" data-add-vehicle-form>
            @csrf
            <input type="hidden" name="edit_user_vehicle_id" value="" data-edit-user-vehicle-id>

            <div class="kendaraanku-field-group" data-add-vehicle-single-wrap hidden>
                <label for="select-master-vehicle" class="kendaraanku-field-label">Pilih Kendaraan</label>
                <div class="kendaraanku-select-wrapper">
                    <select id="select-master-vehicle" name="vehicle_id" class="kendaraanku-select-input" data-master-vehicle-select>
                        <option value="">-- Pilih Kendaraan --</option>
                        @foreach ($masterVehiclesList as $vehicle)
                            <option
                                value="{{ $vehicle['id'] }}"
                                data-brand="{{ $vehicle['brand'] }}"
                                data-model="{{ $vehicle['model'] }}"
                                data-category="{{ $vehicle['category'] }}"
                                data-connector="{{ $vehicle['default_connector_type'] }}"
                                data-battery="{{ $vehicle['battery_capacity_kwh'] }}"
                            >
                                {{ $vehicle['brand'] }} - {{ $vehicle['model'] }} ({{ $vehicle['category'] }} &middot; {{ number_format((float) $vehicle['battery_capacity_kwh'], 1, ',', '.') }} kWh &middot; {{ $vehicle['default_connector_type'] }})
                            </option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div class="kendaraanku-field-group" data-add-vehicle-multi-wrap>
                <div class="multi-vehicle-head">
                    <label for="modal-vehicle-search" class="kendaraanku-field-label">Pilih 1 atau Lebih Kendaraan</label>
                    <span class="multi-vehicle-counter" data-add-multi-count>0 dipilih</span>
                </div>
                <input
                    id="modal-vehicle-search"
                    type="search"
                    class="multi-vehicle-search-input"
                    placeholder="Cari merek, model, atau konektor..."
                    data-add-multi-search
                >
                <div class="multi-vehicle-checklist" data-add-vehicle-multi-list>
                    @foreach ($masterVehiclesList as $vehicle)
                        <label
                            class="multi-vehicle-check-item"
                            data-add-multi-item
                            data-search="{{ strtolower($vehicle['brand'].' '.$vehicle['model'].' '.$vehicle['category'].' '.$vehicle['default_connector_type']) }}"
                        >
                            <input
                                type="checkbox"
                                name="vehicle_ids[]"
                                value="{{ $vehicle['id'] }}"
                                data-add-vehicle-checkbox
                                data-brand="{{ $vehicle['brand'] }}"
                                data-model="{{ $vehicle['model'] }}"
                                data-category="{{ $vehicle['category'] }}"
                                data-connector="{{ $vehicle['default_connector_type'] }}"
                                data-battery="{{ $vehicle['battery_capacity_kwh'] }}"
                            >
                            <span class="multi-vehicle-check-info">
                                <strong>{{ $vehicle['brand'] }} {{ $vehicle['model'] }}</strong>
                                <small>{{ $vehicle['category'] }} &middot; {{ number_format((float) $vehicle['battery_capacity_kwh'], 1, ',', '.') }} kWh &middot; {{ $vehicle['default_connector_type'] }}</small>
                            </span>
                        </label>
                    @endforeach
                </div>
            </div>

            <p class="field-error" hidden data-add-vehicle-error></p>

            <button type="submit" class="btn-kendaraanku-submit" data-add-vehicle-submit>
                Tambah
            </button>
        </form>
    </div>
</div>

<div class="modal-backdrop" id="detail-vehicle-modal" hidden data-detail-vehicle-modal role="dialog" aria-modal="true" aria-labelledby="detail-vehicle-modal-title">
    <div class="modal-card">
        <div class="modal-header">
            <div>
                <h2 id="detail-vehicle-modal-title" class="modal-title">Detail Kendaraanku</h2>
                <p class="modal-subtitle">Informasi spesifikasi kendaraan listrik yang terdaftar.</p>
            </div>
            <button type="button" class="modal-close-btn" aria-label="Tutup dialog" data-detail-vehicle-close>
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                    <path d="M18 6L6 18M6 6L18 18" stroke-linecap="round"/>
                </svg>
            </button>
        </div>

        <div class="vehicle-detail-grid">
            <div class="vehicle-detail-row">
                <span>Merek Kendaraan</span>
                <strong data-detail-brand>-</strong>
            </div>
            <div class="vehicle-detail-row">
                <span>Model Kendaraan</span>
                <strong data-detail-model>-</strong>
            </div>
            <div class="vehicle-detail-row">
                <span>Jenis Kendaraan</span>
                <strong data-detail-category>-</strong>
            </div>
            <div class="vehicle-detail-row">
                <span>Kapasitas Baterai</span>
                <strong data-detail-battery>-</strong>
            </div>
            <div class="vehicle-detail-row">
                <span>Tipe Konektor</span>
                <strong data-detail-connector>-</strong>
            </div>
        </div>

        <div class="modal-footer modal-footer-stack">
            <button type="button" class="btn-kendaraanku-submit" data-detail-set-active>
                Jadikan Kendaraan Aktif
            </button>
        </div>
    </div>
</div>
