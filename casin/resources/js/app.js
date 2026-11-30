import './bootstrap';
import { createStationSearch } from './station-search';
import { DEFAULT_POSITION, initLocationWidget, readStoredPosition } from './geolocation';
import {
    calculateHaversineKm,
    initStationDetailMap,
    initStationsOverviewMap,
} from './map';

const ACTIVE_VEHICLE_KEY = 'casin.active_vehicle';
const MY_VEHICLES_KEY = 'casin.my_vehicles';
const FAVORITES_KEY = 'casin.favorite_stations';
const AUTH_SCOPE_KEY = 'casin.auth_user_id';
const STATION_PAGE_SIZE = 30;
let overviewMapInstance = null;
let stationSearch = null;
let currentSearchPosition = readStoredPosition() || DEFAULT_POSITION;
let searchTimer = null;

function getCurrentAuthUserId() {
    return document.querySelector('meta[name="casin-user-id"]')?.getAttribute('content')?.trim() || '';
}

function clearVehicleAndFavCache() {
    try {
        localStorage.removeItem(ACTIVE_VEHICLE_KEY);
        localStorage.removeItem(MY_VEHICLES_KEY);
        localStorage.removeItem(FAVORITES_KEY);
        localStorage.removeItem(AUTH_SCOPE_KEY);
    } catch {
        // Abaikan jika penyimpanan lokal tidak tersedia
    }
}

function enforceAuthStorageIsolation() {
    const authUserId = getCurrentAuthUserId();
    try {
        const storedUserId = localStorage.getItem(AUTH_SCOPE_KEY) || '';
        if (authUserId !== '' && storedUserId !== authUserId) {
            localStorage.removeItem(ACTIVE_VEHICLE_KEY);
            localStorage.removeItem(MY_VEHICLES_KEY);
            localStorage.removeItem(FAVORITES_KEY);
            localStorage.setItem(AUTH_SCOPE_KEY, authUserId);
        } else if (authUserId === '' && storedUserId !== '') {
            clearVehicleAndFavCache();
        }
    } catch {
        // Abaikan
    }
}

const catalogState = {
    initialized: false,
    all: [],
    filtered: [],
    visibleLimit: STATION_PAGE_SIZE,
    resetUrl: '/stasiun',
};

function escapeHtml(value) {
    return String(value ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');
}

function readActiveVehicle() {
    try {
        const parsed = JSON.parse(localStorage.getItem(ACTIVE_VEHICLE_KEY) || 'null');
        if (parsed && (parsed.brand || (Array.isArray(parsed.connectors) && parsed.connectors.length > 0))) {
            return parsed;
        }
    } catch {
        // Abaikan jika penyimpanan lokal tidak tersedia
    }
    return null;
}

function getActiveConnectorTokens() {
    const active = readActiveVehicle();
    if (!active) return [];
    if (Array.isArray(active.connectors) && active.connectors.length > 0) {
        return active.connectors
            .map((c) => String(c || '').trim().toLowerCase())
            .filter(Boolean);
    }
    const single = String(active.connector || '').trim().toLowerCase();
    return single ? [single] : [];
}

function initStationsCatalogState() {
    if (catalogState.initialized) {
        return catalogState.all.length > 0;
    }

    const searchForm = document.querySelector('[data-station-search-form]');
    if (searchForm?.getAttribute('action')) {
        catalogState.resetUrl = searchForm.getAttribute('action');
    }

    const catalogEl = document.getElementById('casin-stations-catalog');
    if (catalogEl) {
        try {
            const parsed = JSON.parse(catalogEl.textContent || '[]');
            if (Array.isArray(parsed) && parsed.length > 0) {
                catalogState.all = parsed;
                catalogState.filtered = [...parsed];
                catalogState.initialized = true;
                return true;
            }
        } catch {
            // Fallback ke pembacaan kartu DOM jika JSON katalog gagal diparsing
        }
    }

    const domCards = Array.from(document.querySelectorAll('[data-station-card]'));
    if (domCards.length > 0) {
        catalogState.all = domCards.map((card) => {
            const distText = card.querySelector('[data-station-distance]')?.textContent || '0';
            const powerText = card.dataset.power || '0 kW (-)';
            const powerMatch = powerText.match(/^([\d.]+)\s*kW\s*\(([^)]+)\)/i);
            const chargerText = card.dataset.chargers || '0/0 Konektor';
            const chargerMatch = chargerText.match(/(\d+)\s*\/\s*(\d+)/);
            const priceText = card.dataset.price || '';
            const priceMatch = priceText.match(/Rp\s*([\d.]+)/i);

            return {
                id: String(card.dataset.stationId || ''),
                n: card.dataset.title || '',
                op: card.dataset.operator || 'PLN',
                st: card.dataset.status || 'normal',
                stl: card.dataset.statusLabel || 'Tersedia',
                a: card.dataset.address || '',
                lat: Number(card.dataset.lat),
                lng: Number(card.dataset.lng),
                d: parseFloat(distText) || 0,
                c: card.dataset.connector || 'Belum diketahui',
                csum: card.dataset.connectorSummary || card.dataset.connector || 'Belum diketahui',
                cs: card.dataset.connectors || (card.dataset.connector || '').toLowerCase(),
                p: powerMatch ? Number(powerMatch[1]) : 0,
                cu: powerMatch ? powerMatch[2] : '-',
                pr: priceMatch ? Number(priceMatch[1].replace(/\./g, '')) : 0,
                av: chargerMatch ? Number(chargerMatch[1]) : 0,
                tot: chargerMatch ? Number(chargerMatch[2]) : 0,
                url: card.dataset.detailUrl || '#',
                nav: card.dataset.navUrl || '',
                vc: card.dataset.validCoords === '0' ? 0 : 1,
            };
        });
        catalogState.filtered = [...catalogState.all];
        catalogState.initialized = true;
        return true;
    }

    catalogState.initialized = true;
    return false;
}

function buildStationCardHtml(station) {
    const id = escapeHtml(station.id);
    const name = escapeHtml(station.n);
    const address = escapeHtml(station.a);
    const operator = escapeHtml(station.op);
    const status = escapeHtml(station.st);
    const statusLabel = escapeHtml(station.stl);
    const connector = escapeHtml(station.c);
    const connectorSummary = escapeHtml(station.csum || station.c);
    const connectorTokens = escapeHtml(station.cs || String(station.c || '').toLowerCase());
    const powerKw = Number(station.p ?? 0);
    const currentType = escapeHtml(station.cu || '-');
    const price = Number(station.pr ?? 0);
    const available = Number(station.av ?? 0);
    const total = Number(station.tot ?? 0);
    const detailUrl = escapeHtml(station.url || `/stasiun/${station.id}`);
    const navUrl = escapeHtml(station.nav || '');
    const validCoords = station.vc ? '1' : '0';
    const distanceText = station.vc && Number.isFinite(Number(station.d))
        ? `${Number(station.d).toFixed(1)} km` : 'Jarak belum diketahui';
    const searchName = escapeHtml(`${station.n || ''} ${station.a || ''} ${station.op || ''}`.toLowerCase());
    const priceAttr = price > 0 ? `Rp ${Math.round(price)}/kWh` : 'Tarif belum diketahui';

    const tariffHtml = price > 0
        ? `<strong>Rp ${Math.round(price)}</strong><span>/kWh</span>`
        : '<strong>Belum diketahui</strong>';
    const reviewsCount = Number(station.rc ?? 0);
    const ratingAverage = Number(station.r ?? 0);
    const ratingBadgeHtml = reviewsCount > 0
        ? `
            <span class="badge-rating" title="Rating pengguna ${ratingAverage.toFixed(1)} dari 5">
                <svg viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                    <path d="M9.049 2.927c.3-.921 1.603-.921 1.902 0l1.286 3.957a1 1 0 00.95.69h4.162c.969 0 1.371 1.24.588 1.81l-3.368 2.448a1 1 0 00-.364 1.118l1.287 3.957c.3.921-.755 1.688-1.54 1.118l-3.368-2.448a1 1 0 00-1.176 0l-3.368 2.448c-.784.57-1.838-.197-1.539-1.118l1.287-3.957a1 1 0 00-.364-1.118L2.067 9.384c-.783-.57-.38-1.81.588-1.81h4.162a1 1 0 00.95-.69l1.282-3.957z"/>
                </svg>
                <span>${ratingAverage.toFixed(1)} (${reviewsCount})</span>
            </span>
        `
        : '';

    return `
        <article
            class="station-card"
            data-station-card
            data-station-id="${id}"
            data-title="${name}"
            data-address="${address}"
            data-name="${searchName}"
            data-connector="${connector}"
            data-connector-summary="${connectorSummary}"
            data-connectors="${connectorTokens}"
            data-operator="${operator}"
            data-status="${status}"
            data-status-label="${statusLabel}"
            data-power="${powerKw} kW (${currentType})"
            data-price="${escapeHtml(priceAttr)}"
            data-chargers="${available}/${total} Konektor"
            data-detail-url="${detailUrl}"
            data-nav-url="${navUrl}"
            data-valid-coords="${validCoords}"
            data-lat="${escapeHtml(station.lat)}"
            data-lng="${escapeHtml(station.lng)}"
        >
            <div class="station-card-top">
                <div class="station-badges">
                    <span class="badge-operator">${operator}</span>
                    <span class="badge-status badge-status-${status}">
                        <span class="badge-status-dot" aria-hidden="true"></span>
                        ${statusLabel}
                    </span>
                    ${ratingBadgeHtml}
                </div>
                <div class="station-distance-box">
                    <strong data-station-distance>${distanceText}</strong>
                    <span>${currentSearchPosition.source === 'device' ? 'dari lokasimu' : 'dari pusat Jakarta'}</span>
                </div>
            </div>

            <h3 class="station-card-title">${name}</h3>

            <p class="station-card-address">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                    <path d="M12 21C16 16.8 19 13.4 19 9.5C19 5.63401 15.866 2.5 12 2.5C8.13401 2.5 5 5.63401 5 9.5C5 13.4 8 16.8 12 21Z"></path>
                    <circle cx="12" cy="9.5" r="2.5"></circle>
                </svg>
                <span>${address}</span>
            </p>

            <hr class="station-card-divider">

            <div class="station-specs-row">
                <div class="spec-col">
                    <span class="spec-label">Konektor</span>
                    <div class="spec-connector-val">
                        <span class="spec-connector-name">${connectorSummary}</span>
                        <span class="spec-connector-dot" aria-hidden="true"></span>
                        <span class="spec-connector-power">
                            ${powerKw} kW<br>${currentType}
                        </span>
                    </div>
                </div>
                <div class="spec-col spec-col-right">
                    <span class="spec-label">Tarif</span>
                    <div class="spec-tariff-val">${tariffHtml}</div>
                </div>
            </div>

            <div class="station-card-footer">
                <div class="charger-avail-info">
                    <span class="charger-avail-label">Charger Tersedia</span>
                    <span class="charger-avail-count">${available} dari ${total}</span>
                </div>
                <div class="station-card-cta-group">
                    <button type="button" class="btn-outline-pill" data-focus-station-map="${id}">
                        Lihat di Peta
                    </button>
                    <a href="${detailUrl}" class="btn-gradient-pill">Lihat Detail</a>
                </div>
            </div>
        </article>
    `;
}

function renderFilteredStationCards() {
    const listEl = document.querySelector('[data-station-list]');
    const countBadge = document.querySelector('[data-stations-count]');
    const loadMoreWrap = document.querySelector('[data-load-more-wrap]');
    if (!listEl) {
        return;
    }

    const totalMatches = catalogState.filtered.length;
    if (countBadge) {
        countBadge.textContent = `${totalMatches} Ditemukan`;
    }

    if (totalMatches === 0) {
        listEl.innerHTML = `
            <div class="empty-station-state">
                <p>Tidak ada stasiun pengisian daya yang sesuai dengan kriteria pencarian Anda.</p>
                <a href="${escapeHtml(catalogState.resetUrl)}" class="btn-gradient-pill" data-station-reset>Tampilkan Semua Stasiun</a>
            </div>
        `;
        if (loadMoreWrap) {
            loadMoreWrap.hidden = true;
        }
        return;
    }

    const visibleSlice = catalogState.filtered.slice(0, catalogState.visibleLimit);
    listEl.innerHTML = visibleSlice.map(buildStationCardHtml).join('');

    if (loadMoreWrap) {
        loadMoreWrap.hidden = totalMatches <= catalogState.visibleLimit;
    }
}

function syncStationMap(shouldFitMap = false) {
    if (!overviewMapInstance?.normalizeCatalogItem) return;
    const stations = catalogState.filtered
        .map(overviewMapInstance.normalizeCatalogItem)
        .filter((station) => station.id && station.validCoords);
    overviewMapInstance.setStations(stations, shouldFitMap);
}

function updateActiveVehicleFilterBanner(vehicleState = readActiveVehicle()) {
    const filterBanner = document.querySelector('[data-active-filter-banner]');
    const filterBannerText = document.querySelector('[data-active-filter-text]');
    if (!filterBanner || !filterBannerText) return;

    const connectors = vehicleState && Array.isArray(vehicleState.connectors) && vehicleState.connectors.length > 0
        ? vehicleState.connectors
        : (vehicleState?.connector ? [vehicleState.connector] : []);

    if (connectors.length > 0 && vehicleState) {
        filterBannerText.textContent = vehicleState.count > 1
            ? `Difilter untuk ${vehicleState.brand}: ${connectors.join(', ')}`
            : `Difilter untuk kendaraan aktif: ${vehicleState.brand} (${connectors[0]})`;
        filterBanner.removeAttribute('hidden');
    } else {
        filterBanner.setAttribute('hidden', '');
    }
}

function requestStationSearch(shouldFitMap = false, resetPagination = true) {
    // Filtering belongs to the API; never filter an already narrowed result locally.
    if (!stationSearch) return;
    window.clearTimeout(searchTimer);
    if (resetPagination) catalogState.visibleLimit = STATION_PAGE_SIZE;
    const form = document.querySelector('[data-station-search-form]');
    const params = form ? Object.fromEntries(new FormData(form)) : {};
    params.vehicle_connector = readActiveVehicle()?.connector || '';
    params.lat = currentSearchPosition.latitude;
    params.lng = currentSearchPosition.longitude;
    catalogState.fitMap = shouldFitMap;
    stationSearch.search(params);
}

function initStationSearch() {
    const root = document.querySelector('[data-station-catalog]');
    if (!root) return;
    const list = root.querySelector('[data-station-list]');
    const feedback = root.querySelector('[data-station-feedback]');
    const message = root.querySelector('[data-station-message]');
    const retry = root.querySelector('[data-station-retry]');
    const loadMore = root.querySelector('[data-load-more-stations]');
    const setBusy = (busy) => {
        list?.setAttribute('aria-busy', String(busy));
        if (loadMore) loadMore.disabled = busy;
    };

    stationSearch = createStationSearch({
        endpoint: root.dataset.apiUrl,
        onLoading: () => {
            setBusy(true);
            if (feedback) feedback.hidden = false;
            if (retry) retry.hidden = true;
            if (message) message.textContent = 'Mencari stasiun terdekat…';
        },
        onSuccess: (stations) => {
            catalogState.all = stations;
            catalogState.filtered = stations;
            renderFilteredStationCards();
            syncStationMap(catalogState.fitMap);
            setBusy(false);
            if (feedback) feedback.hidden = false;
            if (retry) retry.hidden = true;
            if (message) message.textContent = `${stations.length} stasiun ditemukan.`;
            const nearestSub = root.querySelector('.nearest-subtitle');
            if (nearestSub) {
                nearestSub.textContent = currentSearchPosition.source === 'device'
                    ? 'Diurutkan berdasarkan jarak dari lokasi Anda'
                    : 'Diurutkan berdasarkan jarak dari pusat Jakarta. Aktifkan lokasi untuk mencari di sekitar Anda.';
            }
        },
        onError: () => {
            setBusy(false);
            if (feedback) feedback.hidden = false;
            if (retry) retry.hidden = false;
            if (message) message.textContent = 'Pencarian gagal. Daftar sebelumnya tetap ditampilkan. Periksa koneksi lalu coba lagi.';
        },
    });
    retry?.addEventListener('click', () => requestStationSearch());
    requestStationSearch();
}

function updateStationDistances(position) {
    if (!position || !Number.isFinite(position.latitude) || !Number.isFinite(position.longitude)) {
        return;
    }

    currentSearchPosition = position;
    requestStationSearch(false, true);

    const detailDist = document.querySelector('[data-detail-distance]');
    if (detailDist) {
        const lat = Number(detailDist.dataset.lat);
        const lng = Number(detailDist.dataset.lng);
        if (Number.isFinite(lat) && Number.isFinite(lng)) {
            const km = calculateHaversineKm(position.latitude, position.longitude, lat, lng);
            detailDist.textContent = `${km.toFixed(1)} km`;
        }
    }
}

function initPasswordToggles() {
    document.querySelectorAll('[data-password-toggle]').forEach((btn) => {
        btn.addEventListener('click', () => {
            const wrapper = btn.closest('.input-with-icon');
            const input = wrapper?.querySelector('[data-password-input]');
            if (!input) {
                return;
            }
            input.type = input.type === 'password' ? 'text' : 'password';
        });
    });
}

const AUTH_TOKEN_KEY = 'casin.auth_token';
const AUTH_USER_KEY = 'casin.auth_user';

function showAuthErrors(form, errors, fallbackMessage = 'Periksa kembali data yang kamu masukkan.') {
    form.querySelectorAll('[data-client-error]').forEach((element) => element.remove());
    const messages = errors && typeof errors === 'object' ? errors : {};
    const fieldGroups = form.querySelectorAll('.field-group');

    Object.entries(messages).forEach(([field, fieldMessages]) => {
        const input = form.querySelector(`[name="${field}"]`);
        const group = input?.closest('.field-group');
        if (!group) return;
        const message = Array.isArray(fieldMessages) ? fieldMessages[0] : fieldMessages;
        const error = document.createElement('p');
        error.className = 'field-error';
        error.dataset.clientError = 'true';
        error.textContent = message;
        group.appendChild(error);
        input.setAttribute('aria-invalid', 'true');
    });

    const general = form.closest('.auth-card')?.querySelector('[data-auth-api-error]');
    if (general) {
        const firstFieldMessage = Object.values(messages).flat()[0];
        general.textContent = firstFieldMessage || fallbackMessage;
        general.hidden = false;
    }
}

function clearAuthErrors(form) {
    form.querySelectorAll('[data-client-error]').forEach((element) => element.remove());
    form.querySelectorAll('[aria-invalid="true"]').forEach((input) => input.removeAttribute('aria-invalid'));
    const general = form.closest('.auth-card')?.querySelector('[data-auth-api-error]');
    if (general) general.hidden = true;
}

function applyFreshCsrfToken(csrfToken) {
    if (!csrfToken) return;
    const meta = document.querySelector('meta[name="csrf-token"]');
    if (meta) {
        meta.setAttribute('content', csrfToken);
    }
    document.querySelectorAll('input[name="_token"]').forEach((input) => {
        input.value = csrfToken;
    });
}

async function syncWebSession(token) {
    if (!token) return null;
    try {
        const response = await fetch('/auth/session-sync', {
            method: 'POST',
            headers: {
                'Accept': 'application/json',
                'Content-Type': 'application/json',
                'Authorization': `Bearer ${token}`,
            },
            body: JSON.stringify({ token }),
            credentials: 'same-origin',
        });
        if (response.ok) {
            const result = await response.json();
            if (result?.data?.csrf_token) {
                applyFreshCsrfToken(result.data.csrf_token);
            }
            if (result?.data?.user) {
                localStorage.setItem(AUTH_USER_KEY, JSON.stringify(result.data.user));
                return result.data.user;
            }
        }
    } catch {
        // Abaikan kesalahan jaringan sementara
    }
    return null;
}

async function postAuthForm(form) {
    clearAuthErrors(form);
    const button = form.querySelector('button[type="submit"]');
    const originalLabel = button?.textContent;
    if (button) {
        button.disabled = true;
        button.textContent = 'Memproses…';
    }

    try {
        const payload = Object.fromEntries(new FormData(form).entries());
        payload.device_name = 'casin_web';
        const response = await fetch(form.dataset.apiEndpoint, {
            method: 'POST',
            headers: { 'Accept': 'application/json', 'Content-Type': 'application/json' },
            body: JSON.stringify(payload),
        });
        const result = await response.json();
        if (!response.ok) {
            showAuthErrors(form, result.errors, result.message);
            return;
        }

        localStorage.setItem(AUTH_TOKEN_KEY, result.data.token);
        localStorage.setItem(AUTH_USER_KEY, JSON.stringify(result.data.user));
        await syncWebSession(result.data.token);
        window.location.assign(form.dataset.authForm === 'register' ? '/' : '/');
    } catch {
        showAuthErrors(form, null, 'Koneksi gagal. Periksa internetmu lalu coba lagi.');
    } finally {
        if (button) {
            button.disabled = false;
            button.textContent = originalLabel;
        }
    }
}

function initApiAuthForms() {
    document.querySelectorAll('[data-auth-form]').forEach((form) => {
        form.addEventListener('submit', (event) => {
            event.preventDefault();
            postAuthForm(form);
        });
    });
}

function initGoogleAuth() {
    document.querySelectorAll('[data-google-auth]').forEach((button) => {
        button.addEventListener('click', (event) => {
            const clientId = button.dataset.googleClientId;
            const authCard = button.closest('.auth-card');
            const showError = (message) => {
                const error = authCard?.querySelector('[data-auth-api-error]');
                if (error) { error.textContent = message; error.hidden = false; }
            };

            if (!clientId) {
                return;
            }

            if (!window.google?.accounts?.oauth2) {
                return;
            }

            event.preventDefault();

            const start = () => {
                if (!window.google?.accounts?.oauth2) {
                    window.location.assign('/auth/google/redirect');
                    return;
                }

                button.disabled = true;
                const tokenClient = window.google.accounts.oauth2.initTokenClient({
                    client_id: clientId,
                    scope: 'openid email profile',
                    callback: async (tokenResponse) => {
                        try {
                            if (!tokenResponse.access_token) throw new Error('Token Google tidak diterima.');
                            const response = await fetch(button.dataset.apiEndpoint, {
                                method: 'POST',
                                headers: { 'Accept': 'application/json', 'Content-Type': 'application/json' },
                                body: JSON.stringify({ access_token: tokenResponse.access_token, device_name: 'casin_web_google' }),
                            });
                            const result = await response.json();
                            if (!response.ok) throw new Error(result.message || 'Autentikasi Google gagal.');
                            localStorage.setItem(AUTH_TOKEN_KEY, result.data.token);
                            localStorage.setItem(AUTH_USER_KEY, JSON.stringify(result.data.user));
                            await syncWebSession(result.data.token);
                            window.location.assign('/');
                        } catch (error) {
                            showError(error.message);
                        } finally {
                            button.disabled = false;
                        }
                    },
                    error_callback: () => {
                        button.disabled = false;
                        showError('Login Google dibatalkan atau tidak berhasil.');
                    },
                });
                tokenClient.requestAccessToken({ prompt: 'select_account' });
            };

            if (window.google?.accounts?.oauth2) {
                start();
                return;
            }

            window.setTimeout(start, 500);
        });
    });
}

function updateHeaderAuth(user, token) {
    const actions = document.querySelector('.site-header .nav-actions');
    if (!actions) return;

    const isAdmin = Boolean(user.is_admin || user.role === 'admin');
    const adminButtonHtml = isAdmin
        ? '<a class="nav-admin-btn" href="/admin" data-admin-dashboard-btn>Dashboard Admin</a>'
        : '';

    const existingWelcome = actions.querySelector('.welcome-user');
    if (existingWelcome && !actions.querySelector('.nav-join')) {
        if (isAdmin && !actions.querySelector('[data-admin-dashboard-btn]')) {
            existingWelcome.insertAdjacentHTML('afterend', adminButtonHtml);
        }
        return;
    }

    actions.innerHTML = `
        <a href="/profil" class="welcome-user welcome-user-link" title="Buka Profil Saya">Hai, ${escapeHtml(user.name || user.email)}</a>
        ${adminButtonHtml}
        <button class="nav-login-pill" type="button" data-client-logout>Keluar</button>
    `;

    actions.querySelector('[data-client-logout]')?.addEventListener('click', async () => {
        try {
            await fetch('/api/logout', {
                method: 'POST',
                headers: { Accept: 'application/json', Authorization: `Bearer ${token}` },
            });
            await fetch('/logout', {
                method: 'POST',
                headers: {
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
                },
                credentials: 'same-origin',
            });
        } finally {
            localStorage.removeItem(AUTH_TOKEN_KEY);
            localStorage.removeItem(AUTH_USER_KEY);
            clearVehicleAndFavCache();
            window.location.assign('/login');
        }
    });
}

function initClientAuthState() {
    window.addEventListener('pageshow', (event) => {
        if (event.persisted) {
            window.location.reload();
        }
    });

    document.querySelectorAll('form[action$="/logout"], .inline-logout-form, .mobile-drawer form').forEach((logoutForm) => {
        logoutForm.addEventListener('submit', () => {
            localStorage.removeItem(AUTH_TOKEN_KEY);
            localStorage.removeItem(AUTH_USER_KEY);
            clearVehicleAndFavCache();
        });
    });

    const token = localStorage.getItem(AUTH_TOKEN_KEY);
    let user = null;
    try {
        user = JSON.parse(localStorage.getItem(AUTH_USER_KEY) || 'null');
    } catch {
        localStorage.removeItem(AUTH_USER_KEY);
    }

    const actions = document.querySelector('.site-header .nav-actions');
    const isServerGuest = Boolean(actions?.querySelector('.nav-join'));

    if (token && isServerGuest) {
        syncWebSession(token).then((freshUser) => {
            if (freshUser) {
                user = freshUser;
                updateHeaderAuth(user, token);
            }
        });
    }

    if (!token || !user || !actions || !isServerGuest) return;

    updateHeaderAuth(user, token);
}

function initAdminNavigation() {
    document.addEventListener('click', async (event) => {
        const adminBtn = event.target.closest('[data-admin-dashboard-btn], .nav-admin-btn, .drawer-admin-link');
        if (!adminBtn) return;

        const token = localStorage.getItem(AUTH_TOKEN_KEY);
        if (!token) return;

        event.preventDefault();
        const targetUrl = adminBtn.getAttribute('href') || '/admin';

        await syncWebSession(token);
        window.location.assign(targetUrl);
    });
}

function checkLoginAutoRedirect() {
    const loginCard = document.querySelector('[data-auth-form="login"]');
    if (!loginCard) return;

    const token = localStorage.getItem(AUTH_TOKEN_KEY);
    if (!token) return;

    let user = null;
    try {
        user = JSON.parse(localStorage.getItem(AUTH_USER_KEY) || 'null');
    } catch {
        return;
    }

    if (user && (user.is_admin || user.role === 'admin')) {
        syncWebSession(token).then(() => {
            window.location.assign('/admin');
        });
    }
}

function initFilterAndSearch() {
    const toggleBtn = document.querySelector('[data-filter-toggle]');
    const panel = document.querySelector('[data-filter-panel]');

    if (toggleBtn && panel) {
        toggleBtn.addEventListener('click', () => {
            const isHidden = panel.hasAttribute('hidden');
            if (isHidden) {
                panel.removeAttribute('hidden');
                toggleBtn.setAttribute('aria-expanded', 'true');
            } else {
                panel.setAttribute('hidden', '');
                toggleBtn.setAttribute('aria-expanded', 'false');
            }
        });
    }

    initStationsCatalogState();

    const searchInput = document.querySelector('[data-station-search-input]');
    const connectorSelect = document.querySelector('[data-filter-connector]');
    const operatorSelect = document.querySelector('[data-filter-operator]');
    const statusSelect = document.querySelector('[data-filter-status]');
    const loadMoreBtn = document.querySelector('[data-load-more-stations]');

    if (searchInput) {
        searchInput.addEventListener('input', () => {
            window.clearTimeout(searchTimer);
            stationSearch?.cancel();
            searchTimer = window.setTimeout(() => {
                requestStationSearch(true, true);
            }, 300);
        });
    }

    [connectorSelect, operatorSelect, statusSelect].forEach((selectEl) => {
        selectEl?.addEventListener('change', () => {
            requestStationSearch(true, true);
        });
    });

    const form = document.querySelector('[data-station-search-form]');
    form?.addEventListener('submit', (event) => {
        event.preventDefault();
        requestStationSearch(true, true);
    });
    document.querySelector('[data-station-catalog]')?.addEventListener('click', (event) => {
        if (!event.target.closest('[data-station-reset]')) return;
        event.preventDefault();
        form?.querySelectorAll('input[name], select[name]').forEach((input) => { input.value = ''; });
        requestStationSearch(true, true);
    });

    loadMoreBtn?.addEventListener('click', () => {
        catalogState.visibleLimit += STATION_PAGE_SIZE;
        renderFilteredStationCards();
    });
}

function formatBatteryKwh(value) {
    const num = Number(value ?? 0);
    if (!Number.isFinite(num)) {
        return '0,0';
    }
    return num.toFixed(1).replace('.', ',');
}

function readMasterVehiclesCatalog() {
    const el = document.getElementById('casin-master-vehicles');
    if (!el) return [];
    try {
        const parsed = JSON.parse(el.textContent || '[]');
        return Array.isArray(parsed) ? parsed : [];
    } catch {
        return [];
    }
}

function readServerUserVehicles() {
    const el = document.getElementById('casin-user-vehicles');
    if (!el) return [];
    try {
        const parsed = JSON.parse(el.textContent || '[]');
        return Array.isArray(parsed) ? parsed : [];
    } catch {
        return [];
    }
}

function readMyVehicles() {
    enforceAuthStorageIsolation();
    const isAuthenticated = getCurrentAuthUserId() !== '';
    const hasServerNode = Boolean(document.getElementById('casin-user-vehicles'));
    const serverList = readServerUserVehicles();

    if (isAuthenticated || (hasServerNode && serverList.length > 0)) {
        try {
            localStorage.setItem(MY_VEHICLES_KEY, JSON.stringify(serverList));
        } catch {
            // Abaikan
        }
        return serverList;
    }

    try {
        const parsed = JSON.parse(localStorage.getItem(MY_VEHICLES_KEY) || '[]');
        if (Array.isArray(parsed)) {
            return parsed;
        }
    } catch {
        // Abaikan
    }
    return [];
}

function saveMyVehicles(list) {
    const normalized = Array.isArray(list) ? list : [];
    const scriptEl = document.getElementById('casin-user-vehicles');
    if (scriptEl) {
        scriptEl.textContent = JSON.stringify(normalized);
    }
    try {
        localStorage.setItem(MY_VEHICLES_KEY, JSON.stringify(normalized));
    } catch {
        // Abaikan
    }
}

function toActiveVehicleState(activeItems) {
    const items = Array.isArray(activeItems) ? activeItems.filter(Boolean) : [];
    if (items.length === 0) {
        return null;
    }

    const connectors = Array.from(
        new Set(items.map((uv) => String(uv.default_connector_type || '').trim()).filter(Boolean))
    );

    if (items.length === 1) {
        const uv = items[0];
        return {
            count: 1,
            user_vehicle_ids: [String(uv.user_vehicle_id || '')],
            user_vehicle_id: String(uv.user_vehicle_id || ''),
            vehicle_id: String(uv.vehicle_id || ''),
            brand: `${uv.brand || ''} ${uv.model || ''}`.trim(),
            brand_only: String(uv.brand || ''),
            model_only: String(uv.model || ''),
            connector: connectors[0] || '',
            connectors,
            category: String(uv.category || ''),
            battery_capacity_kwh: Number(uv.battery_capacity_kwh ?? 0),
        };
    }

    const names = items.map((uv) => `${uv.brand || ''} ${uv.model || ''}`.trim()).filter(Boolean);
    return {
        count: items.length,
        user_vehicle_ids: items.map((uv) => String(uv.user_vehicle_id || '')),
        user_vehicle_id: String(items[0].user_vehicle_id || ''),
        brand: `${items.length} Kendaraan Aktif`,
        brand_only: `${items.length} Kendaraan Aktif`,
        model_only: names.join(', '),
        connector: connectors.join(', '),
        connectors,
    };
}

function saveActiveVehicle(vehicleObj) {
    try {
        if (vehicleObj) {
            localStorage.setItem(ACTIVE_VEHICLE_KEY, JSON.stringify(vehicleObj));
        } else {
            localStorage.removeItem(ACTIVE_VEHICLE_KEY);
        }
    } catch {
        // Abaikan
    }
}

async function sendVehicleRequest(url, method = 'POST', payload = null) {
    const headers = {
        'Accept': 'application/json',
        'Content-Type': 'application/json',
        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
    };
    const token = localStorage.getItem(AUTH_TOKEN_KEY);
    if (token) {
        headers['Authorization'] = `Bearer ${token}`;
    }

    try {
        const response = await fetch(url, {
            method,
            headers,
            body: payload ? JSON.stringify(payload) : undefined,
            credentials: 'same-origin',
        });
        if (response.ok) {
            return await response.json();
        }
    } catch {
        // Fallback ke penyimpanan lokal jika jaringan mengalami gangguan
    }
    return null;
}

function initVehicleSelector() {
    const modal = document.querySelector('[data-vehicle-modal]');
    const openBtns = document.querySelectorAll('[data-vehicle-modal-open]');
    const closeBtn = document.querySelector('[data-vehicle-modal-close]');
    const resetBtns = document.querySelectorAll('[data-vehicle-reset]');
    const applyModalBtn = document.querySelector('[data-vehicle-apply]');
    const optionsContainer = document.querySelector('[data-user-vehicle-options]');
    const brandEls = document.querySelectorAll('[data-active-vehicle-brand]');
    const connectorEls = document.querySelectorAll('[data-active-vehicle-connector]');
    const isKendaraankuPage = document.body.hasAttribute('data-kendaraanku-page');

    const addModal = document.querySelector('[data-add-vehicle-modal]');
    const addOpenBtns = document.querySelectorAll('[data-add-vehicle-open]');
    const addCloseBtn = document.querySelector('[data-add-vehicle-close]');
    const addForm = document.querySelector('[data-add-vehicle-form]');
    const addModalTitle = document.querySelector('[data-add-vehicle-modal-title]');
    const addSubmitBtn = document.querySelector('[data-add-vehicle-submit]');
    const editIdInput = document.querySelector('[data-edit-user-vehicle-id]');
    const singleWrap = document.querySelector('[data-add-vehicle-single-wrap]');
    const multiWrap = document.querySelector('[data-add-vehicle-multi-wrap]');
    const masterSelect = document.querySelector('[data-master-vehicle-select]');
    const multiSearchInput = document.querySelector('[data-add-multi-search]');
    const multiCountEl = document.querySelector('[data-add-multi-count]');
    const addErrorEl = document.querySelector('[data-add-vehicle-error]');

    const detailModal = document.querySelector('[data-detail-vehicle-modal]');
    const detailCloseBtn = document.querySelector('[data-detail-vehicle-close]');
    const detailSetActiveBtn = document.querySelector('[data-detail-set-active]');

    const masterVehicles = readMasterVehiclesCatalog();
    const isAuthenticated = getCurrentAuthUserId() !== '';
    let myVehicles = readMyVehicles();

    const syncActiveFromMyVehicles = () => {
        if (myVehicles.length === 0) {
            saveActiveVehicle(null);
            return null;
        }
        const activeRows = myVehicles.filter((item) => Boolean(item.is_active));
        if (activeRows.length > 0) {
            const activeObj = toActiveVehicleState(activeRows);
            saveActiveVehicle(activeObj);
            return activeObj;
        }
        if (!isAuthenticated) {
            const saved = readActiveVehicle();
            if (saved) {
                const matched = myVehicles.find(
                    (item) =>
                        String(item.user_vehicle_id) === String(saved.user_vehicle_id || '')
                        || `${item.brand} ${item.model}`.trim() === saved.brand
                );
                if (matched) {
                    matched.is_active = true;
                    saveMyVehicles(myVehicles);
                    const activeObj = toActiveVehicleState([matched]);
                    saveActiveVehicle(activeObj);
                    return activeObj;
                }
            }
        }
        saveActiveVehicle(null);
        return null;
    };

    const applyVehicle = (vehicleState, shouldFitMap = false) => {
        brandEls.forEach((el) => {
            if (el.hasAttribute('data-active-vehicle-brand-only')) {
                el.textContent = vehicleState
                    ? (vehicleState.brand_only || vehicleState.brand)
                    : 'Belum dipilih';
            } else {
                el.textContent = vehicleState ? vehicleState.brand : 'Merek Kendaraan';
            }
        });

        connectorEls.forEach((el) => {
            if (el.hasAttribute('data-active-vehicle-model-only')) {
                el.textContent = vehicleState
                    ? (vehicleState.model_only || vehicleState.brand)
                    : 'Tambahkan atau pilih kendaraan';
            } else {
                el.textContent = vehicleState && vehicleState.connector
                    ? `Konektor ${vehicleState.connector}`
                    : 'Jenis Konektor';
            }
        });

        const selectedIds = new Set(vehicleState?.user_vehicle_ids || []);
        document.querySelectorAll('[data-vehicle-option]').forEach((opt) => {
            const uvId = String(opt.dataset.userVehicleId || '');
            const isMatch = selectedIds.has(uvId);
            opt.classList.toggle('is-selected', isMatch);
            const checkbox = opt.querySelector('[data-vehicle-checkbox]');
            if (checkbox) {
                checkbox.checked = isMatch;
            }
        });

        updateActiveVehicleFilterBanner(vehicleState);
        requestStationSearch(shouldFitMap);
    };

    const updateMultiAddCount = () => {
        if (!multiCountEl || !addForm) return;
        const count = addForm.querySelectorAll('[data-add-vehicle-checkbox]:checked').length;
        multiCountEl.textContent = `${count} dipilih`;
    };

    const openAddVehicleModal = (editItem = null) => {
        if (!addModal) {
            window.location.assign(isAuthenticated ? '/profil#kendaraan' : '/kendaraanku');
            return;
        }
        if (modal) {
            modal.setAttribute('hidden', '');
        }
        if (addErrorEl) {
            addErrorEl.textContent = '';
            addErrorEl.setAttribute('hidden', '');
        }

        if (editItem) {
            if (editIdInput) editIdInput.value = String(editItem.user_vehicle_id || '');
            if (addModalTitle) addModalTitle.textContent = 'Ubah Kendaraanku';
            if (addSubmitBtn) addSubmitBtn.textContent = 'Simpan';
            if (singleWrap) singleWrap.removeAttribute('hidden');
            if (multiWrap) multiWrap.setAttribute('hidden', '');
            if (masterSelect) {
                masterSelect.required = true;
                masterSelect.value = String(editItem.vehicle_id || '');
            }
        } else {
            if (editIdInput) editIdInput.value = '';
            if (addModalTitle) addModalTitle.textContent = 'Tambah Kendaraanku';
            if (addSubmitBtn) addSubmitBtn.textContent = 'Tambah';
            if (singleWrap) singleWrap.setAttribute('hidden', '');
            if (multiWrap) multiWrap.removeAttribute('hidden');
            if (masterSelect) {
                masterSelect.required = false;
                masterSelect.value = '';
            }
            addForm?.querySelectorAll('[data-add-vehicle-checkbox]').forEach((cb) => {
                cb.checked = false;
            });
            if (multiSearchInput) {
                multiSearchInput.value = '';
                addForm?.querySelectorAll('[data-add-multi-item]').forEach((item) => {
                    item.removeAttribute('hidden');
                });
            }
            updateMultiAddCount();
        }
        addModal.removeAttribute('hidden');
    };

    const openDetailVehicleModal = (item) => {
        if (!detailModal || !item) return;
        const brandEl = detailModal.querySelector('[data-detail-brand]');
        const modelEl = detailModal.querySelector('[data-detail-model]');
        const catEl = detailModal.querySelector('[data-detail-category]');
        const batEl = detailModal.querySelector('[data-detail-battery]');
        const connEl = detailModal.querySelector('[data-detail-connector]');

        if (brandEl) brandEl.textContent = item.brand || '-';
        if (modelEl) modelEl.textContent = item.model || '-';
        if (catEl) catEl.textContent = item.category || '-';
        if (batEl) batEl.textContent = `${formatBatteryKwh(item.battery_capacity_kwh)} kWh`;
        if (connEl) connEl.textContent = item.default_connector_type || '-';
        if (detailSetActiveBtn) {
            detailSetActiveBtn.dataset.targetUserVehicleId = String(item.user_vehicle_id || '');
        }

        detailModal.removeAttribute('hidden');
    };

    const renderModalVehicleOptions = () => {
        if (!optionsContainer) return;

        if (myVehicles.length === 0) {
            if (applyModalBtn) applyModalBtn.setAttribute('hidden', '');
            optionsContainer.innerHTML = isAuthenticated
                ? `
                    <div class="empty-user-vehicles-box" data-user-vehicle-empty>
                        <p>Anda belum menambahkan kendaraan ke akun Profil Anda. Pilih 1 atau lebih kendaraan sekarang untuk menyaring stasiun otomatis.</p>
                        <div class="empty-vehicle-cta-group">
                            <a href="/profil#kendaraan" class="btn-gradient-pill">Pilih Mobil di Profil</a>
                            <button type="button" class="btn-outline-pill" data-open-add-from-active-modal>
                                Tambah Cepat
                            </button>
                        </div>
                    </div>
                `
                : `
                    <div class="empty-user-vehicles-box" data-user-vehicle-empty>
                        <p>Masuk ke akun Anda untuk memilih dan menyimpan kendaraan di Profil, atau tambahkan kendaraan sementara pada sesi ini.</p>
                        <div class="empty-vehicle-cta-group">
                            <a href="/login" class="btn-gradient-pill">Masuk Akun</a>
                            <button type="button" class="btn-outline-pill" data-open-add-from-active-modal>
                                Tambah Kendaraanku
                            </button>
                        </div>
                    </div>
                `;
            optionsContainer.querySelector('[data-open-add-from-active-modal]')?.addEventListener('click', () => {
                openAddVehicleModal(null);
            });
            return;
        }

        if (applyModalBtn) applyModalBtn.removeAttribute('hidden');

        optionsContainer.innerHTML = myVehicles.map((uv) => {
            const fullBrand = `${uv.brand || ''} ${uv.model || ''}`.trim();
            const isSelected = Boolean(uv.is_active);
            return `
                <label
                    class="vehicle-option-item ${isSelected ? 'is-selected' : ''}"
                    data-vehicle-option
                    data-user-vehicle-id="${escapeHtml(uv.user_vehicle_id)}"
                    data-vehicle-id="${escapeHtml(uv.vehicle_id)}"
                    data-vehicle-brand="${escapeHtml(fullBrand)}"
                    data-vehicle-brand-only="${escapeHtml(uv.brand)}"
                    data-vehicle-model-only="${escapeHtml(uv.model)}"
                    data-vehicle-connector="${escapeHtml(uv.default_connector_type)}"
                    data-vehicle-category="${escapeHtml(uv.category)}"
                    data-vehicle-battery="${escapeHtml(uv.battery_capacity_kwh)}"
                >
                    <input
                        type="checkbox"
                        class="vehicle-option-checkbox"
                        value="${escapeHtml(uv.user_vehicle_id)}"
                        data-vehicle-checkbox
                        ${isSelected ? 'checked' : ''}
                    >
                    <span class="vehicle-option-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                            <path d="M5 11L6.5 6.5C6.8 5.6 7.6 5 8.6 5H15.4C16.4 5 17.2 5.6 17.5 6.5L19 11M3 16V12.5C3 11.7 3.7 11 4.5 11H19.5C20.3 11 21 11.7 21 12.5V16C21 16.6 20.6 17 20 17H19V18.5C19 19.1 18.6 19.5 18 19.5H17C16.4 19.5 16 19.1 16 18.5V17H8V18.5C8 19.1 7.6 19.5 7 19.5H6C5.4 19.5 5 19.1 5 18.5V17H4C3.4 17 3 16.6 3 16Z" stroke-linecap="round" stroke-linejoin="round"/>
                            <circle cx="7" cy="14" r="1" fill="currentColor"/>
                            <circle cx="17" cy="14" r="1" fill="currentColor"/>
                        </svg>
                    </span>
                    <span class="vehicle-option-body">
                        <strong>${escapeHtml(fullBrand)}</strong>
                        <span>${escapeHtml(uv.category)} &middot; Konektor ${escapeHtml(uv.default_connector_type)} &middot; ${escapeHtml(formatBatteryKwh(uv.battery_capacity_kwh))} kWh</span>
                    </span>
                    <span class="vehicle-option-badge">${escapeHtml(uv.default_connector_type)}</span>
                </label>
            `;
        }).join('');

        optionsContainer.querySelectorAll('[data-vehicle-checkbox]').forEach((cb) => {
            cb.addEventListener('change', () => {
                cb.closest('[data-vehicle-option]')?.classList.toggle('is-selected', cb.checked);
            });
        });
    };

    const renderMyVehiclesTable = () => {
        const tbody = document.querySelector('[data-my-vehicles-tbody]');
        if (!tbody) return;

        if (myVehicles.length === 0) {
            tbody.innerHTML = `
                <tr data-my-vehicles-empty-row>
                    <td colspan="7" class="kendaraanku-empty-cell">
                        Belum ada kendaraan di daftar Kendaraanku. Klik tombol tambah (+) di kanan bawah untuk menambahkan kendaraan.
                    </td>
                </tr>
            `;
            return;
        }

        tbody.innerHTML = myVehicles.map((uv, idx) => {
            const isMotor = String(uv.category || '').toLowerCase().includes('motor');
            const activeBadge = uv.is_active ? '<span class="vehicle-active-tag">Aktif</span>' : '';
            return `
                <tr
                    data-my-vehicle-row
                    data-user-vehicle-id="${escapeHtml(uv.user_vehicle_id)}"
                    data-vehicle-id="${escapeHtml(uv.vehicle_id)}"
                    data-brand="${escapeHtml(uv.brand)}"
                    data-model="${escapeHtml(uv.model)}"
                    data-category="${escapeHtml(uv.category)}"
                    data-battery="${escapeHtml(uv.battery_capacity_kwh)}"
                    data-connector="${escapeHtml(uv.default_connector_type)}"
                    data-is-active="${uv.is_active ? '1' : '0'}"
                >
                    <td class="col-no">${idx + 1}</td>
                    <td>${escapeHtml(uv.brand)} ${activeBadge}</td>
                    <td>${escapeHtml(uv.model)}</td>
                    <td>
                        <span class="vehicle-type-badge ${isMotor ? 'is-motor' : 'is-mobil'}">
                            <span class="vehicle-type-dot" aria-hidden="true"></span>
                            <span>${escapeHtml(uv.category)}</span>
                        </span>
                    </td>
                    <td>${escapeHtml(formatBatteryKwh(uv.battery_capacity_kwh))} kWh</td>
                    <td>${escapeHtml(uv.default_connector_type)}</td>
                    <td>
                        <div class="vehicle-table-actions">
                            <button
                                type="button"
                                class="vehicle-action-btn is-view"
                                title="Lihat Detail / Jadikan Aktif"
                                aria-label="Lihat detail ${escapeHtml(uv.brand)} ${escapeHtml(uv.model)}"
                                data-vehicle-view="${escapeHtml(uv.user_vehicle_id)}"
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
                                aria-label="Ubah ${escapeHtml(uv.brand)} ${escapeHtml(uv.model)}"
                                data-vehicle-edit="${escapeHtml(uv.user_vehicle_id)}"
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
                                aria-label="Hapus ${escapeHtml(uv.brand)} ${escapeHtml(uv.model)}"
                                data-vehicle-delete="${escapeHtml(uv.user_vehicle_id)}"
                            >
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                    <polyline points="3 6 5 6 21 6" stroke-linecap="round" stroke-linejoin="round"/>
                                    <path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2" stroke-linecap="round" stroke-linejoin="round"/>
                                </svg>
                            </button>
                        </div>
                    </td>
                </tr>
            `;
        }).join('');

        tbody.querySelectorAll('[data-vehicle-view]').forEach((btn) => {
            btn.addEventListener('click', () => {
                const id = btn.dataset.vehicleView;
                const item = myVehicles.find((v) => String(v.user_vehicle_id) === String(id));
                if (item) openDetailVehicleModal(item);
            });
        });

        tbody.querySelectorAll('[data-vehicle-edit]').forEach((btn) => {
            btn.addEventListener('click', () => {
                const id = btn.dataset.vehicleEdit;
                const item = myVehicles.find((v) => String(v.user_vehicle_id) === String(id));
                if (item) openAddVehicleModal(item);
            });
        });

        tbody.querySelectorAll('[data-vehicle-delete]').forEach((btn) => {
            btn.addEventListener('click', async () => {
                const id = btn.dataset.vehicleDelete;
                const removed = myVehicles.find((v) => String(v.user_vehicle_id) === String(id));
                myVehicles = myVehicles.filter((v) => String(v.user_vehicle_id) !== String(id));

                const stillActive = myVehicles.some((v) => Boolean(v.is_active));
                if (removed?.is_active && !stillActive && myVehicles.length > 0) {
                    myVehicles[0].is_active = true;
                }

                const result = await sendVehicleRequest(`/kendaraanku/${encodeURIComponent(id)}`, 'DELETE');
                if (result?.data?.user_vehicles) {
                    myVehicles = result.data.user_vehicles;
                }

                saveMyVehicles(myVehicles);
                const nextActive = syncActiveFromMyVehicles();
                applyVehicle(nextActive, false);
                renderMyVehiclesTable();
                renderModalVehicleOptions();
            });
        });
    };

    const initialActive = syncActiveFromMyVehicles();
    applyVehicle(initialActive, false);
    renderMyVehiclesTable();
    renderModalVehicleOptions();

    openBtns.forEach((btn) => {
        btn.addEventListener('click', () => {
            renderModalVehicleOptions();
            modal?.removeAttribute('hidden');
        });
    });

    closeBtn?.addEventListener('click', () => {
        modal?.setAttribute('hidden', '');
    });

    modal?.addEventListener('click', (event) => {
        if (event.target === modal) {
            modal.setAttribute('hidden', '');
        }
    });

    applyModalBtn?.addEventListener('click', async () => {
        const checkedIds = Array.from(
            optionsContainer?.querySelectorAll('[data-vehicle-checkbox]:checked') || []
        ).map((cb) => String(cb.value));

        myVehicles = myVehicles.map((item) => ({
            ...item,
            is_active: checkedIds.includes(String(item.user_vehicle_id)),
        }));
        saveMyVehicles(myVehicles);

        const activeObj = syncActiveFromMyVehicles();
        applyVehicle(activeObj, true);
        renderMyVehiclesTable();
        modal?.setAttribute('hidden', '');

        await sendVehicleRequest('/kendaraanku/active-selection', 'POST', {
            active_vehicle_ids: checkedIds,
        });
    });

    resetBtns.forEach((btn) => {
        btn.addEventListener('click', async () => {
            myVehicles = myVehicles.map((item) => ({ ...item, is_active: false }));
            saveMyVehicles(myVehicles);
            saveActiveVehicle(null);
            applyVehicle(null, true);
            renderModalVehicleOptions();
            renderMyVehiclesTable();
            modal?.setAttribute('hidden', '');
            await sendVehicleRequest('/kendaraanku/reset/active', 'POST');
        });
    });

    addOpenBtns.forEach((btn) => {
        btn.addEventListener('click', () => {
            openAddVehicleModal(null);
        });
    });

    addCloseBtn?.addEventListener('click', () => {
        addModal?.setAttribute('hidden', '');
    });

    addModal?.addEventListener('click', (event) => {
        if (event.target === addModal) {
            addModal.setAttribute('hidden', '');
        }
    });

    multiSearchInput?.addEventListener('input', () => {
        const q = multiSearchInput.value.trim().toLowerCase();
        addForm?.querySelectorAll('[data-add-multi-item]').forEach((item) => {
            const haystack = item.dataset.search || '';
            if (q === '' || haystack.includes(q)) {
                item.removeAttribute('hidden');
            } else {
                item.setAttribute('hidden', '');
            }
        });
    });

    addForm?.querySelectorAll('[data-add-vehicle-checkbox]').forEach((cb) => {
        cb.addEventListener('change', updateMultiAddCount);
    });

    detailCloseBtn?.addEventListener('click', () => {
        detailModal?.setAttribute('hidden', '');
    });

    detailModal?.addEventListener('click', (event) => {
        if (event.target === detailModal) {
            detailModal.setAttribute('hidden', '');
        }
    });

    detailSetActiveBtn?.addEventListener('click', async () => {
        const targetId = detailSetActiveBtn.dataset.targetUserVehicleId;
        if (!targetId) return;
        myVehicles = myVehicles.map((item) => ({
            ...item,
            is_active: String(item.user_vehicle_id) === String(targetId),
        }));
        saveMyVehicles(myVehicles);
        const activeObj = syncActiveFromMyVehicles();
        applyVehicle(activeObj, true);
        renderMyVehiclesTable();
        renderModalVehicleOptions();
        detailModal?.setAttribute('hidden', '');
        await sendVehicleRequest(`/kendaraanku/${encodeURIComponent(targetId)}/active`, 'POST');
    });

    addForm?.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (addErrorEl) {
            addErrorEl.textContent = '';
            addErrorEl.setAttribute('hidden', '');
        }

        const editId = editIdInput?.value || '';

        if (editId) {
            const selectedId = masterSelect?.value || '';
            if (!selectedId) return;

            const selectedOption = masterSelect?.selectedOptions?.[0];
            const masterItem = masterVehicles.find((m) => String(m.id) === String(selectedId)) || {
                id: selectedId,
                brand: selectedOption?.dataset.brand || '',
                model: selectedOption?.dataset.model || '',
                category: selectedOption?.dataset.category || 'Mobil Listrik',
                default_connector_type: selectedOption?.dataset.connector || 'CCS2',
                battery_capacity_kwh: Number(selectedOption?.dataset.battery || 0),
            };

            if (addSubmitBtn) addSubmitBtn.disabled = true;
            try {
                const res = await sendVehicleRequest(`/kendaraanku/${encodeURIComponent(editId)}`, 'PUT', {
                    vehicle_id: selectedId,
                });
                if (res?.data?.user_vehicles && res.data.user_vehicles.length > 0) {
                    myVehicles = res.data.user_vehicles;
                } else {
                    myVehicles = myVehicles.map((item) => {
                        if (String(item.user_vehicle_id) === String(editId)) {
                            return {
                                ...item,
                                vehicle_id: String(masterItem.id),
                                brand: masterItem.brand,
                                model: masterItem.model,
                                category: masterItem.category,
                                default_connector_type: masterItem.default_connector_type,
                                battery_capacity_kwh: Number(masterItem.battery_capacity_kwh),
                            };
                        }
                        return item;
                    });
                }
            } finally {
                if (addSubmitBtn) addSubmitBtn.disabled = false;
            }
        } else {
            const checkedBoxes = Array.from(addForm.querySelectorAll('[data-add-vehicle-checkbox]:checked'));
            const selectedIds = checkedBoxes.map((cb) => String(cb.value)).filter(Boolean);

            if (selectedIds.length === 0) {
                if (addErrorEl) {
                    addErrorEl.textContent = 'Pilih minimal 1 kendaraan dari daftar.';
                    addErrorEl.removeAttribute('hidden');
                }
                return;
            }

            if (addSubmitBtn) addSubmitBtn.disabled = true;
            try {
                const res = await sendVehicleRequest('/kendaraanku', 'POST', {
                    vehicle_ids: selectedIds,
                });
                if (res?.data?.user_vehicles && res.data.user_vehicles.length > 0) {
                    myVehicles = res.data.user_vehicles;
                } else {
                    let hasActive = myVehicles.some((v) => Boolean(v.is_active));
                    checkedBoxes.forEach((cb, index) => {
                        const id = String(cb.value);
                        if (myVehicles.some((v) => String(v.vehicle_id) === id)) {
                            return;
                        }
                        myVehicles.push({
                            user_vehicle_id: `local-${Date.now()}-${myVehicles.length + 1}-${index}`,
                            vehicle_id: id,
                            brand: cb.dataset.brand || '',
                            model: cb.dataset.model || '',
                            category: cb.dataset.category || 'Mobil Listrik',
                            default_connector_type: cb.dataset.connector || 'CCS2',
                            battery_capacity_kwh: Number(cb.dataset.battery || 0),
                            is_active: !hasActive,
                        });
                        hasActive = true;
                    });
                }
            } finally {
                if (addSubmitBtn) addSubmitBtn.disabled = false;
            }
        }

        saveMyVehicles(myVehicles);
        const nextActive = syncActiveFromMyVehicles();
        applyVehicle(nextActive, !isKendaraankuPage);
        renderMyVehiclesTable();
        renderModalVehicleOptions();
        addModal?.setAttribute('hidden', '');
    });
}

function initMobileMenu() {
    const toggle = document.querySelector('[data-menu-toggle]');
    const drawer = document.querySelector('[data-mobile-drawer]');
    if (!toggle || !drawer) {
        return;
    }

    toggle.addEventListener('click', () => {
        const isHidden = drawer.hasAttribute('hidden');
        if (isHidden) {
            drawer.removeAttribute('hidden');
            toggle.setAttribute('aria-expanded', 'true');
        } else {
            drawer.setAttribute('hidden', '');
            toggle.setAttribute('aria-expanded', 'false');
        }
    });
}

function initDetailInteractions() {
    const tabs = document.querySelectorAll('[data-tab-target]');
    const panels = document.querySelectorAll('[data-tab-panel]');

    const activateTab = (targetId) => {
        if (!targetId) return;
        tabs.forEach((t) => {
            const active = t.dataset.tabTarget === targetId;
            t.classList.toggle('is-active', active);
            t.setAttribute('aria-selected', active ? 'true' : 'false');
        });
        panels.forEach((panel) => {
            if (panel.id === targetId) {
                panel.removeAttribute('hidden');
            } else {
                panel.setAttribute('hidden', '');
            }
        });
    };

    tabs.forEach((tab) => {
        tab.addEventListener('click', () => {
            activateTab(tab.dataset.tabTarget);
        });
    });

    if (window.location.hash === '#tab-ulasan' || window.location.hash === '#tab-fasilitas' || window.location.hash === '#tab-kotak') {
        activateTab(window.location.hash.slice(1));
    }

    document.querySelector('[data-open-review-tab]')?.addEventListener('click', () => {
        activateTab('tab-ulasan');
        document.getElementById('tab-ulasan')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
    });

    const starPicker = document.querySelector('[data-star-picker]');
    if (starPicker) {
        const items = Array.from(starPicker.querySelectorAll('[data-star-value]'));
        const labelEl = starPicker.querySelector('[data-star-picker-label]');

        const syncStars = (value) => {
            items.forEach((item) => {
                const starVal = Number(item.dataset.starValue || 0);
                item.classList.toggle('is-lit', starVal <= value);
            });
            if (labelEl) {
                labelEl.textContent = `${value} / 5 Bintang`;
            }
        };

        const checkedRadio = starPicker.querySelector('input[type="radio"]:checked');
        syncStars(Number(checkedRadio?.value || 5));

        items.forEach((item) => {
            const radio = item.querySelector('input[type="radio"]');
            const starVal = Number(item.dataset.starValue || 0);
            radio?.addEventListener('change', () => syncStars(starVal));
            item.addEventListener('mouseenter', () => syncStars(starVal));
        });

        starPicker.addEventListener('mouseleave', () => {
            const current = starPicker.querySelector('input[type="radio"]:checked');
            syncStars(Number(current?.value || 5));
        });
    }

    document.querySelectorAll('[data-toggle-review-edit]').forEach((btn) => {
        btn.addEventListener('click', () => {
            const id = btn.dataset.toggleReviewEdit;
            const form = document.querySelector(`[data-review-edit-form="${id}"]`);
            if (form) {
                form.toggleAttribute('hidden');
            }
        });
    });

    document.querySelectorAll('[data-cancel-review-edit]').forEach((btn) => {
        btn.addEventListener('click', () => {
            const id = btn.dataset.cancelReviewEdit;
            const form = document.querySelector(`[data-review-edit-form="${id}"]`);
            if (form) {
                form.setAttribute('hidden', '');
            }
        });
    });

    const shareFeedback = document.querySelector('[data-share-feedback]');
    const favBtn = document.querySelector('[data-favorite-toggle]');
    if (favBtn) {
        const favoriteUrl = favBtn.dataset.favoriteUrl || '';
        const isAuthenticated = favBtn.dataset.isAuthenticated === '1';
        const renderFav = (isFav) => {
            favBtn.classList.toggle('is-favorited', isFav);
            favBtn.setAttribute('aria-pressed', isFav ? 'true' : 'false');
        };

        renderFav(favBtn.dataset.isFavorited === '1');

        favBtn.addEventListener('click', async () => {
            if (!isAuthenticated || !favoriteUrl) {
                if (shareFeedback) {
                    shareFeedback.innerHTML = 'Silakan <a href="/login">Sign In</a> untuk menyimpan stasiun favorit ke Profil Anda.';
                    shareFeedback.removeAttribute('hidden');
                }
                return;
            }

            favBtn.disabled = true;
            try {
                const headers = {
                    'Accept': 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
                };
                const token = localStorage.getItem(AUTH_TOKEN_KEY);
                if (token) {
                    headers['Authorization'] = `Bearer ${token}`;
                }

                const response = await fetch(favoriteUrl, {
                    method: 'POST',
                    headers,
                    credentials: 'same-origin',
                });
                const result = await response.json();
                if (response.ok && result?.success) {
                    const nextState = Boolean(result?.data?.is_favorited);
                    favBtn.dataset.isFavorited = nextState ? '1' : '0';
                    renderFav(nextState);
                    if (shareFeedback && result.message) {
                        shareFeedback.textContent = result.message;
                        shareFeedback.removeAttribute('hidden');
                    }
                } else if (response.status === 401 && shareFeedback) {
                    shareFeedback.innerHTML = 'Silakan <a href="/login">Sign In</a> untuk menyimpan stasiun favorit.';
                    shareFeedback.removeAttribute('hidden');
                }
            } catch {
                // Abaikan kesalahan jaringan
            } finally {
                favBtn.disabled = false;
            }
        });
    }

    const shareBtn = document.querySelector('[data-share-station]');
    if (shareBtn) {
        shareBtn.addEventListener('click', async () => {
            const shareUrl = window.location.href;
            const stationName = shareBtn.dataset.shareStation || 'Stasiun CasIn.id';
            if (navigator.share) {
                try {
                    await navigator.share({ title: stationName, url: shareUrl });
                    return;
                } catch {
                    // Lanjut ke salin tautan
                }
            }
            try {
                await navigator.clipboard.writeText(shareUrl);
                if (shareFeedback) {
                    shareFeedback.textContent = 'Tautan lokasi stasiun berhasil disalin.';
                    shareFeedback.removeAttribute('hidden');
                }
            } catch {
                // Abaikan
            }
        });
    }

    const reportModal = document.querySelector('[data-report-modal]');
    const reportOpen = document.querySelector('[data-report-modal-open]');
    const reportClose = document.querySelector('[data-report-modal-close]');

    if (reportModal && reportOpen) {
        reportOpen.addEventListener('click', () => reportModal.removeAttribute('hidden'));
        reportClose?.addEventListener('click', () => reportModal.setAttribute('hidden', ''));
        reportModal.addEventListener('click', (event) => {
            if (event.target === reportModal) {
                reportModal.setAttribute('hidden', '');
            }
        });
    }

    initStationDetailMap();
}

function initProfilePage() {
    if (!document.body.hasAttribute('data-profile-page')) {
        return;
    }

    const searchInput = document.querySelector('[data-profile-vehicle-search]');
    const catBtns = document.querySelectorAll('[data-profile-cat-filter]');
    const items = Array.from(document.querySelectorAll('[data-profile-catalog-item]'));
    const countBadge = document.querySelector('[data-profile-selected-count]');
    const addForm = document.querySelector('[data-profile-add-form]');
    let activeCategory = '';

    const applyCatalogFilters = () => {
        const query = (searchInput?.value || '').trim().toLowerCase();
        items.forEach((item) => {
            const haystack = item.dataset.search || '';
            const category = item.dataset.category || '';
            const matchesQuery = query === '' || haystack.includes(query);
            const matchesCat = activeCategory === '' || category === activeCategory;
            if (matchesQuery && matchesCat) {
                item.removeAttribute('hidden');
            } else {
                item.setAttribute('hidden', '');
            }
        });
    };

    const syncSelectedCount = () => {
        const checked = items.filter((item) => item.querySelector('[data-profile-vehicle-checkbox]')?.checked);
        items.forEach((item) => {
            const isChecked = Boolean(item.querySelector('[data-profile-vehicle-checkbox]')?.checked);
            item.classList.toggle('is-checked', isChecked);
        });
        if (countBadge) {
            countBadge.textContent = `${checked.length} dipilih`;
        }
    };

    searchInput?.addEventListener('input', applyCatalogFilters);

    catBtns.forEach((btn) => {
        btn.addEventListener('click', () => {
            activeCategory = btn.dataset.profileCatFilter || '';
            catBtns.forEach((b) => b.classList.toggle('is-active', b === btn));
            applyCatalogFilters();
        });
    });

    items.forEach((item) => {
        item.querySelector('[data-profile-vehicle-checkbox]')?.addEventListener('change', syncSelectedCount);
    });

    document.querySelectorAll('[data-profile-owned-item]').forEach((card) => {
        const cb = card.querySelector('input[type="checkbox"]');
        cb?.addEventListener('change', () => {
            card.classList.toggle('is-active', cb.checked);
        });
    });

    addForm?.addEventListener('submit', (event) => {
        const checkedCount = addForm.querySelectorAll('[data-profile-vehicle-checkbox]:checked').length;
        if (checkedCount === 0) {
            event.preventDefault();
            if (countBadge) {
                countBadge.textContent = 'Pilih minimal 1 kendaraan';
            }
        }
    });

    syncSelectedCount();
}

initStationsCatalogState();
initLocationWidget();
initPasswordToggles();
initApiAuthForms();
initGoogleAuth();
initClientAuthState();
initAdminNavigation();
checkLoginAutoRedirect();
overviewMapInstance = initStationsOverviewMap();
const storedPos = readStoredPosition();
if (storedPos) {
    updateStationDistances(storedPos);
}
initFilterAndSearch();
initVehicleSelector();
initMobileMenu();
initDetailInteractions();
initProfilePage();
initStationSearch();

window.addEventListener('casin:position-updated', (event) => {
    overviewMapInstance?.showWarning('');
    overviewMapInstance?.renderUserMarker(event.detail);
    updateStationDistances(event.detail);
});

if (typeof window !== 'undefined') {
    window.CasIn = {
        ...(window.CasIn ?? {}),
        map: {
            calculateHaversineKm,
            initStationsOverviewMap,
            initStationDetailMap,
        },
    };
}
