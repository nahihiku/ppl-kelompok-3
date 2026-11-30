<?php

namespace App\Http\Controllers;

use App\Models\Station;
use App\Models\StationReport;
use App\Models\StationReview;
use App\Models\User;
use App\Models\UserFavorite;
use App\Services\UserVehicleService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;
use Laravel\Sanctum\PersonalAccessToken;

class StationController extends Controller
{
    public const DEFAULT_LATITUDE = -6.2088;

    public const DEFAULT_LONGITUDE = 106.8456;

    private readonly UserVehicleService $vehicleService;

    public function __construct(?UserVehicleService $vehicleService = null)
    {
        $this->vehicleService = $vehicleService ?? new UserVehicleService();
    }

    public function home(Request $request): View
    {
        $stations = $this->filterStations($this->getStationsCatalog(), $request);
        $vehicles = $this->getVehiclesCatalog();
        $userVehicles = $this->getUserVehicles($request);

        return view('welcome', [
            'stations' => $stations,
            'vehicles' => $vehicles,
            'userVehicles' => $userVehicles,
        ]);
    }

    public function index(Request $request): View
    {
        $stations = $this->filterStations($this->getStationsCatalog(), $request);
        $vehicles = $this->getVehiclesCatalog();
        $userVehicles = $this->getUserVehicles($request);

        return view('stations.index', [
            'stations' => $stations,
            'vehicles' => $vehicles,
            'userVehicles' => $userVehicles,
        ]);
    }

    public function vehicles(Request $request): View|JsonResponse
    {
        $vehicles = $this->getVehiclesCatalog();
        $userVehicles = $this->getUserVehicles($request);

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'data' => [
                    'vehicles' => $vehicles->values()->all(),
                    'user_vehicles' => $userVehicles->values()->all(),
                ],
            ]);
        }

        return view('vehicles.index', [
            'vehicles' => $vehicles,
            'userVehicles' => $userVehicles,
        ]);
    }

    public function storeUserVehicle(Request $request): JsonResponse|RedirectResponse
    {
        $validated = $request->validate([
            'vehicle_id' => ['nullable', 'string', 'required_without:vehicle_ids'],
            'vehicle_ids' => ['nullable', 'array', 'min:1', 'required_without:vehicle_id'],
            'vehicle_ids.*' => ['string'],
        ]);

        $ids = ! empty($validated['vehicle_ids'])
            ? $validated['vehicle_ids']
            : [$validated['vehicle_id']];

        $user = $this->resolveCurrentUser($request);
        $result = $this->vehicleService->addVehicles($user, $ids, $request, true, false);

        if ($result['added'] === 0 && $result['skipped'] === 0) {
            if ($request->expectsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Data kendaraan tidak ditemukan.',
                ], 422);
            }

            return redirect()->route('vehicles.index')->with('status', 'Data kendaraan tidak ditemukan.');
        }

        $userVehicles = $this->getUserVehicles($request);
        $message = $result['added'] > 1
            ? "{$result['added']} kendaraan berhasil ditambahkan ke daftar Kendaraanku."
            : ($result['added'] === 1
                ? 'Kendaraan berhasil ditambahkan ke daftar Kendaraanku.'
                : 'Kendaraan yang dipilih sudah terdaftar di daftar Kendaraanku.');

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => $message,
                'data' => [
                    'added' => $result['added'],
                    'skipped' => $result['skipped'],
                    'user_vehicles' => $userVehicles->values()->all(),
                ],
            ], 201);
        }

        return redirect()
            ->route('vehicles.index')
            ->with('status', $message);
    }

    public function updateUserVehicle(Request $request, string $id): JsonResponse|RedirectResponse
    {
        $validated = $request->validate([
            'vehicle_id' => ['required', 'string'],
        ]);

        $user = $this->resolveCurrentUser($request);
        $updated = $this->vehicleService->updateVehicle($user, $id, $validated['vehicle_id'], $request);

        if (! $updated) {
            if ($request->expectsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Data kendaraan tidak ditemukan.',
                ], 422);
            }

            return redirect()->route('vehicles.index')->with('status', 'Data kendaraan tidak ditemukan.');
        }

        $userVehicles = $this->getUserVehicles($request);

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Data kendaraan pada daftar Kendaraanku berhasil diperbarui.',
                'data' => [
                    'user_vehicles' => $userVehicles->values()->all(),
                ],
            ]);
        }

        return redirect()
            ->route('vehicles.index')
            ->with('status', 'Data kendaraan pada daftar Kendaraanku berhasil diperbarui.');
    }

    public function destroyUserVehicle(Request $request, string $id): JsonResponse|RedirectResponse
    {
        $user = $this->resolveCurrentUser($request);
        $this->vehicleService->deleteVehicle($user, $id, $request);

        $userVehicles = $this->getUserVehicles($request);

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Kendaraan berhasil dihapus dari daftar Kendaraanku.',
                'data' => [
                    'user_vehicles' => $userVehicles->values()->all(),
                ],
            ]);
        }

        return redirect()
            ->route('vehicles.index')
            ->with('status', 'Kendaraan berhasil dihapus dari daftar Kendaraanku.');
    }

    public function activateUserVehicle(Request $request, string $id): JsonResponse|RedirectResponse
    {
        $user = $this->resolveCurrentUser($request);
        $this->vehicleService->setSingleActiveVehicle($user, $id, $request);

        $userVehicles = $this->getUserVehicles($request);

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => $id === 'reset'
                    ? 'Filter kendaraan aktif direset.'
                    : 'Kendaraan aktif berhasil diperbarui.',
                'data' => [
                    'user_vehicles' => $userVehicles->values()->all(),
                ],
            ]);
        }

        return redirect()
            ->back()
            ->with('status', 'Kendaraan aktif berhasil diperbarui.');
    }

    public function syncActiveUserVehicles(Request $request): JsonResponse|RedirectResponse
    {
        $validated = $request->validate([
            'active_vehicle_ids' => ['nullable', 'array'],
            'active_vehicle_ids.*' => ['string'],
        ]);

        $user = $this->resolveCurrentUser($request);
        $this->vehicleService->syncActiveVehicles($user, $validated['active_vehicle_ids'] ?? [], $request);

        $userVehicles = $this->getUserVehicles($request);
        $activeCount = $userVehicles->where('is_active', true)->count();

        $message = $activeCount > 0
            ? "{$activeCount} kendaraan aktif berhasil diterapkan."
            : 'Filter kendaraan aktif direset.';

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => $message,
                'data' => [
                    'user_vehicles' => $userVehicles->values()->all(),
                ],
            ]);
        }

        return redirect()
            ->back()
            ->with('status', $message);
    }

    public function apiIndex(Request $request): JsonResponse
    {
        $lat = $request->query('lat');
        $lng = $request->query('lng');
        $hasValidUserCoords = Station::isValidCoordinatePair($lat, $lng);

        $centerLat = $hasValidUserCoords ? (float) $lat : self::DEFAULT_LATITUDE;
        $centerLng = $hasValidUserCoords ? (float) $lng : self::DEFAULT_LONGITUDE;

        $stations = $this->filterStations($this->getStationsCatalog(), $request)
            ->map(function (array $station) use ($centerLat, $centerLng): array {
                $station['distance_km'] = ($station['is_valid_coordinate'] ?? false)
                    ? Station::haversineDistanceKm($centerLat, $centerLng, (float) $station['latitude'], (float) $station['longitude'])
                    : null;

                return $station;
            })
            ->sortBy(fn (array $station) => $station['distance_km'] ?? PHP_FLOAT_MAX)
            ->values();

        return response()->json([
            'success' => true,
            'message' => 'Data sebaran stasiun pengisian daya berhasil dimuat.',
            'data' => [
                'center' => [
                    'latitude' => $centerLat,
                    'longitude' => $centerLng,
                    'source' => $hasValidUserCoords ? 'device' : 'default',
                ],
                'count' => $stations->count(),
                'stations' => $stations->values()->all(),
            ],
        ]);
    }

    public function show(Request $request, string $id): View
    {
        $user = $this->resolveCurrentUser($request);

        try {
            if (Schema::hasTable('stations') && Station::query()->exists()) {
                $relations = ['connectors'];
                if (Schema::hasTable('station_reviews')) {
                    $relations[] = 'reviews.user';
                }
                if (Schema::hasTable('station_reports')) {
                    $relations[] = 'reports';
                }

                $targetModel = Station::with($relations)->find($id)
                    ?? Station::with($relations)->orderBy('id_stations')->first();

                if ($targetModel) {
                    $station = $this->formatStationDetail($targetModel, $user);
                    $isFavorited = $user && Schema::hasTable('user_favorites')
                        ? UserFavorite::where('id_user', $user->id_user)
                            ->where('id_stations', $targetModel->id_stations)
                            ->exists()
                        : false;
                    $targetLat = (float) $station['latitude'];
                    $targetLng = (float) $station['longitude'];

                    // Kirim hanya stasiun terdekat dalam format ringkas agar halaman detail tetap ringan dan cepat.
                    $nearbyStations = Station::query()
                        ->get(['id_stations', 'name', 'address', 'latitude', 'longitude', 'current_status'])
                        ->map(function (Station $s) use ($targetLat, $targetLng): array {
                            $lat = (float) $s->latitude;
                            $lng = (float) $s->longitude;
                            $dist = Station::isValidCoordinatePair($targetLat, $targetLng) && $s->hasValidCoordinates()
                                ? Station::haversineDistanceKm($targetLat, $targetLng, $lat, $lng)
                                : 99999.0;

                            return [
                                'id' => (string) $s->id_stations,
                                'name' => $s->name,
                                'address' => $s->address,
                                'latitude' => $lat,
                                'longitude' => $lng,
                                'current_status' => $s->current_status,
                                '_dist' => $dist,
                            ];
                        })
                        ->sortBy('_dist')
                        ->take(30)
                        ->map(function (array $item): array {
                            unset($item['_dist']);

                            return $item;
                        })
                        ->values();

                    return view('stations.show', [
                        'station' => $station,
                        'allStations' => $nearbyStations,
                        'isFavorited' => $isFavorited,
                    ]);
                }
            }
        } catch (\Throwable) {
            // Fallback ke data pratinjau bawaan jika basis data belum dimigrasi
        }

        $defaults = $this->getDefaultStationsCatalog();
        $station = $defaults->firstWhere('id', (string) $id) ?? $defaults->first();

        return view('stations.show', [
            'station' => $station,
            'allStations' => $defaults,
            'isFavorited' => false,
        ]);
    }

    public function storeReview(Request $request, string $id): JsonResponse|RedirectResponse
    {
        $user = $this->resolveCurrentUser($request);
        if (! $user) {
            if ($request->expectsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Silakan masuk terlebih dahulu untuk memberikan rating dan ulasan.',
                    'redirect' => route('login'),
                ], 401);
            }

            return redirect()->route('login')->with('status', 'Silakan masuk terlebih dahulu untuk memberikan rating dan ulasan.');
        }

        $validated = $request->validate([
            'rating' => ['required', 'integer', 'min:1', 'max:5'],
            'comment' => ['nullable', 'string', 'max:1000'],
        ], [
            'rating.required' => 'Pilih jumlah bintang rating terlebih dahulu (1 sampai 5).',
            'rating.integer' => 'Nilai rating harus berupa angka bulat 1 sampai 5.',
            'rating.min' => 'Rating minimal 1 bintang.',
            'rating.max' => 'Rating maksimal 5 bintang.',
            'comment.max' => 'Ulasan maksimal 1000 karakter.',
        ]);

        if (! Schema::hasTable('stations') || ! Schema::hasTable('station_reviews')) {
            if ($request->expectsJson()) {
                return response()->json(['success' => false, 'message' => 'Layanan ulasan belum siap.'], 503);
            }

            return redirect()->route('stations.show', $id)->with('status', 'Layanan ulasan belum siap.');
        }

        $station = Station::find($id);
        if (! $station) {
            if ($request->expectsJson()) {
                return response()->json(['success' => false, 'message' => 'Stasiun tidak ditemukan.'], 404);
            }

            return redirect()->route('stations.index')->with('status', 'Stasiun tidak ditemukan.');
        }

        $review = StationReview::create([
            'id_stations' => $station->id_stations,
            'id_user' => $user->id_user,
            'rating' => (int) $validated['rating'],
            'comment' => trim((string) ($validated['comment'] ?? '')),
        ]);

        $station->load('reviews.user');
        $detail = $this->formatStationDetail($station, $user);

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Rating dan ulasan Anda berhasil disimpan.',
                'data' => [
                    'review' => [
                        'id' => $review->id_station_review,
                        'user' => $user->name,
                        'rating' => (int) $review->rating,
                        'comment' => $review->comment,
                        'time' => $review->created_at?->diffForHumans() ?? 'Baru saja',
                        'is_owner' => true,
                    ],
                    'rating' => $detail['rating'],
                    'rating_average' => $detail['rating_average'],
                    'reviews_count' => $detail['reviews_count'],
                    'reviews' => $detail['reviews'],
                ],
            ], 201);
        }

        return redirect()
            ->to(route('stations.show', $station->id_stations).'#tab-ulasan')
            ->with('active_tab', 'tab-ulasan')
            ->with('status', 'Terima kasih! Rating dan ulasan Anda berhasil ditambahkan.');
    }

    public function updateReview(Request $request, string $id, int $reviewId): JsonResponse|RedirectResponse
    {
        $user = $this->resolveCurrentUser($request);
        if (! $user) {
            if ($request->expectsJson()) {
                return response()->json(['success' => false, 'message' => 'Silakan masuk terlebih dahulu.'], 401);
            }

            return redirect()->route('login');
        }

        $validated = $request->validate([
            'rating' => ['required', 'integer', 'min:1', 'max:5'],
            'comment' => ['nullable', 'string', 'max:1000'],
        ]);

        $review = StationReview::where('id_station_review', $reviewId)
            ->where('id_stations', $id)
            ->first();

        if (! $review) {
            if ($request->expectsJson()) {
                return response()->json(['success' => false, 'message' => 'Ulasan tidak ditemukan.'], 404);
            }

            return redirect()->to(route('stations.show', $id).'#tab-ulasan')->with('active_tab', 'tab-ulasan');
        }

        if ((int) $review->id_user !== (int) $user->id_user && ! $user->isAdmin()) {
            if ($request->expectsJson()) {
                return response()->json(['success' => false, 'message' => 'Anda tidak memiliki izin mengubah ulasan ini.'], 403);
            }

            abort(403);
        }

        $review->update([
            'rating' => (int) $validated['rating'],
            'comment' => trim((string) ($validated['comment'] ?? '')),
        ]);

        if ($request->expectsJson()) {
            $station = Station::with('reviews.user')->find($id);
            $detail = $station ? $this->formatStationDetail($station, $user) : null;

            return response()->json([
                'success' => true,
                'message' => 'Ulasan berhasil diperbarui.',
                'data' => [
                    'rating' => $detail['rating'] ?? (int) $review->rating,
                    'rating_average' => $detail['rating_average'] ?? (float) $review->rating,
                    'reviews_count' => $detail['reviews_count'] ?? 1,
                    'reviews' => $detail['reviews'] ?? [],
                ],
            ]);
        }

        return redirect()
            ->to(route('stations.show', $id).'#tab-ulasan')
            ->with('active_tab', 'tab-ulasan')
            ->with('status', 'Rating dan ulasan Anda berhasil diperbarui.');
    }

    public function destroyReview(Request $request, string $id, int $reviewId): JsonResponse|RedirectResponse
    {
        $user = $this->resolveCurrentUser($request);
        if (! $user) {
            if ($request->expectsJson()) {
                return response()->json(['success' => false, 'message' => 'Silakan masuk terlebih dahulu.'], 401);
            }

            return redirect()->route('login');
        }

        $review = StationReview::where('id_station_review', $reviewId)
            ->where('id_stations', $id)
            ->first();

        if (! $review) {
            if ($request->expectsJson()) {
                return response()->json(['success' => false, 'message' => 'Ulasan tidak ditemukan.'], 404);
            }

            return redirect()->back();
        }

        if ((int) $review->id_user !== (int) $user->id_user && ! $user->isAdmin()) {
            if ($request->expectsJson()) {
                return response()->json(['success' => false, 'message' => 'Anda tidak memiliki izin menghapus ulasan ini.'], 403);
            }

            abort(403);
        }

        $review->delete();

        if ($request->expectsJson()) {
            $station = Station::with('reviews.user')->find($id);
            $detail = $station ? $this->formatStationDetail($station, $user) : null;

            return response()->json([
                'success' => true,
                'message' => 'Ulasan berhasil dihapus.',
                'data' => [
                    'rating' => $detail['rating'] ?? 0,
                    'rating_average' => $detail['rating_average'] ?? 0.0,
                    'reviews_count' => $detail['reviews_count'] ?? 0,
                    'reviews' => $detail['reviews'] ?? [],
                ],
            ]);
        }

        if (str_contains((string) url()->previous(), '/profil')) {
            return redirect()
                ->to(route('profile.index').'#ulasan')
                ->with('status', 'Ulasan berhasil dihapus.');
        }

        return redirect()
            ->to(route('stations.show', $id).'#tab-ulasan')
            ->with('active_tab', 'tab-ulasan')
            ->with('status', 'Ulasan berhasil dihapus.');
    }

    public function toggleFavorite(Request $request, string $id): JsonResponse|RedirectResponse
    {
        $user = $this->resolveCurrentUser($request);
        if (! $user) {
            if ($request->expectsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Silakan masuk ke akun Anda untuk menyimpan stasiun favorit.',
                    'redirect' => route('login'),
                ], 401);
            }

            return redirect()->route('login')->with('status', 'Silakan masuk ke akun Anda untuk menyimpan stasiun favorit.');
        }

        if (! Schema::hasTable('stations') || ! Schema::hasTable('user_favorites')) {
            if ($request->expectsJson()) {
                return response()->json(['success' => false, 'message' => 'Fitur favorit belum tersedia.'], 503);
            }

            return redirect()->back();
        }

        $station = Station::find($id);
        if (! $station) {
            if ($request->expectsJson()) {
                return response()->json(['success' => false, 'message' => 'Stasiun tidak ditemukan.'], 404);
            }

            return redirect()->route('stations.index');
        }

        $existing = UserFavorite::where('id_user', $user->id_user)
            ->where('id_stations', $station->id_stations)
            ->first();

        if ($existing) {
            $existing->delete();
            $isFavorited = false;
            $message = 'Stasiun dihapus dari daftar favorit Anda.';
        } else {
            UserFavorite::create([
                'id_user' => $user->id_user,
                'id_stations' => $station->id_stations,
            ]);
            $isFavorited = true;
            $message = 'Stasiun berhasil disimpan ke daftar favorit di Profil Anda.';
        }

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => $message,
                'data' => [
                    'station_id' => (string) $station->id_stations,
                    'is_favorited' => $isFavorited,
                ],
            ]);
        }

        return redirect()->back()->with('status', $message);
    }

    public function apiShow(Request $request, string $id): JsonResponse
    {
        $user = $this->resolveCurrentUser($request);
        if (! Schema::hasTable('stations') || ! Station::query()->exists()) {
            return response()->json(['success' => false, 'message' => 'Stasiun tidak ditemukan.'], 404);
        }

        $relations = ['connectors'];
        if (Schema::hasTable('station_reviews')) {
            $relations[] = 'reviews.user';
        }
        if (Schema::hasTable('station_reports')) {
            $relations[] = 'reports';
        }

        $station = Station::with($relations)->find($id);
        if (! $station) {
            return response()->json(['success' => false, 'message' => 'Stasiun tidak ditemukan.'], 404);
        }

        $detail = $this->formatStationDetail($station, $user);
        $detail['is_favorited'] = $user && Schema::hasTable('user_favorites')
            ? UserFavorite::where('id_user', $user->id_user)
                ->where('id_stations', $station->id_stations)
                ->exists()
            : false;

        return response()->json([
            'success' => true,
            'data' => $detail,
        ]);
    }

    public function apiReviews(Request $request, string $id): JsonResponse
    {
        $user = $this->resolveCurrentUser($request);
        if (! Schema::hasTable('stations') || ! Schema::hasTable('station_reviews')) {
            return response()->json(['success' => true, 'data' => ['rating_average' => 0.0, 'reviews_count' => 0, 'reviews' => []]]);
        }

        $station = Station::with('reviews.user')->find($id);
        if (! $station) {
            return response()->json(['success' => false, 'message' => 'Stasiun tidak ditemukan.'], 404);
        }

        $detail = $this->formatStationDetail($station, $user);

        return response()->json([
            'success' => true,
            'data' => [
                'rating' => $detail['rating'],
                'rating_average' => $detail['rating_average'],
                'reviews_count' => $detail['reviews_count'],
                'reviews' => $detail['reviews'],
            ],
        ]);
    }

    public function apiUserFavorites(Request $request): JsonResponse
    {
        $user = $this->resolveCurrentUser($request);
        if (! $user) {
            return response()->json(['success' => false, 'message' => 'Tidak terautentikasi.'], 401);
        }

        $favorites = UserFavorite::with(['station.connectors'])
            ->where('id_user', $user->id_user)
            ->latest('id_user_favorites')
            ->get()
            ->filter(fn (UserFavorite $fav): bool => $fav->station !== null)
            ->map(fn (UserFavorite $fav, int $idx): array => $this->formatStationListItem($fav->station, $idx))
            ->values()
            ->all();

        return response()->json([
            'success' => true,
            'data' => [
                'favorites' => $favorites,
            ],
        ]);
    }

    public function report(Request $request, string $id): RedirectResponse
    {
        $validated = $request->validate([
            'status' => ['required', 'in:normal,technical_issue,busy'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        if (Schema::hasTable('stations')) {
            $station = Station::with('connectors')->find($id);
            if ($station) {
                $station->update([
                    'current_status' => $validated['status'],
                ]);

                if (Schema::hasTable('station_reports')) {
                    $primaryConnector = $station->connectors->first();
                    $reportStatus = match ($validated['status']) {
                        'technical_issue' => 'rusak',
                        'busy' => 'antre',
                        default => 'normal',
                    };

                    StationReport::create([
                        'id_stations' => $station->id_stations,
                        'connector_type' => $primaryConnector?->connector_type ?? 'CCS2',
                        'power_kw' => (float) ($primaryConnector?->power_kw ?? 50),
                        'charging_speed_category' => $primaryConnector?->charging_speed_category ?? 'ultra',
                        'status' => $reportStatus,
                        'notes' => $validated['notes'] ?? null,
                        'reported_at' => now(),
                    ]);
                }
            }
        }

        $statusLabel = match ($validated['status']) {
            'normal' => 'Tersedia (Normal)',
            'busy' => 'Antrean Padat',
            'technical_issue' => 'Kendala Teknis',
            default => 'Diperbarui',
        };

        return redirect()
            ->route('stations.show', $id)
            ->with('status', "Laporan kondisi stasiun ({$statusLabel}) berhasil dikirim. Terima kasih atas kontribusi Anda.");
    }

    private function filterStations(Collection $stations, Request $request): Collection
    {
        $search = trim((string) $request->query('q', ''));
        $connector = trim((string) $request->query('connector', ''));
        $vehicleConnector = strtolower(trim((string) $request->query('vehicle_connector', '')));
        $operator = trim((string) $request->query('operator', ''));
        $status = trim((string) $request->query('status', ''));
        $lat = $request->query('lat');
        $lng = $request->query('lng');

        $searchLower = strtolower($search);
        $connectorLower = strtolower($connector);

        $filtered = $stations->filter(function (array $station) use ($searchLower, $connectorLower, $vehicleConnector, $operator, $status) {
            if ($searchLower !== '') {
                $haystack = strtolower($station['name'].' '.$station['address'].' '.$station['operator_badge']);
                if (! str_contains($haystack, $searchLower)) {
                    return false;
                }
            }

            if ($connectorLower !== '' && ! $this->matchesConnectorFilter($station, $connectorLower)) {
                return false;
            }

            if ($vehicleConnector !== '') {
                $vehicleTokens = array_filter(array_map('trim', explode(',', $vehicleConnector)));
                $matchesVehicle = collect($vehicleTokens)->contains(
                    fn (string $token): bool => $this->matchesConnectorFilter($station, $token)
                );

                if (! $matchesVehicle) {
                    return false;
                }
            }

            if ($operator !== '' && strcasecmp($station['operator_badge'], $operator) !== 0) {
                return false;
            }

            if ($status !== '' && strcasecmp($station['current_status'], $status) !== 0) {
                return false;
            }

            return true;
        })->values();

        if (Station::isValidCoordinatePair($lat, $lng)) {
            $userLat = (float) $lat;
            $userLng = (float) $lng;

            $filtered = $filtered->map(function (array $station) use ($userLat, $userLng): array {
                if (Station::isValidCoordinatePair($station['latitude'] ?? null, $station['longitude'] ?? null)) {
                    $station['distance_km'] = Station::haversineDistanceKm(
                        $userLat,
                        $userLng,
                        (float) $station['latitude'],
                        (float) $station['longitude']
                    );
                }

                return $station;
            })->sortBy('distance_km')->values();
        } elseif (! empty($filtered->first()['_from_db'])) {
            $filtered = $filtered->sortBy('distance_km')->values();
        }

        return $filtered->map(function (array $station): array {
            unset($station['_from_db']);

            return $station;
        });
    }

    /**
     * @param  array<string, mixed>  $station
     */
    private function matchesConnectorFilter(array $station, string $connectorLower): bool
    {
        if (strtolower((string) ($station['connector_type'] ?? '')) === $connectorLower) {
            return true;
        }

        $searchTokens = strtolower((string) ($station['connector_search'] ?? ''));
        if ($searchTokens !== '' && str_contains($searchTokens, $connectorLower)) {
            return true;
        }

        return collect($station['charging_boxes'] ?? [])->contains(function (array $box) use ($connectorLower) {
            return str_contains(strtolower($box['connector_spec'] ?? ''), $connectorLower);
        });
    }

    private function resolveCurrentUser(Request $request): ?User
    {
        $user = Auth::user();
        if ($user instanceof User) {
            return $user;
        }

        $bearer = $request->bearerToken();
        if ($bearer && Schema::hasTable('personal_access_tokens')) {
            try {
                $accessToken = PersonalAccessToken::findToken($bearer);
                if ($accessToken?->tokenable instanceof User) {
                    return $accessToken->tokenable;
                }
            } catch (\Throwable) {
                // Abaikan jika token tidak valid
            }
        }

        return null;
    }

    private function getUserVehicles(Request $request): Collection
    {
        return $this->vehicleService->getUserVehicles($this->resolveCurrentUser($request), $request);
    }

    private function getVehiclesCatalog(): Collection
    {
        return $this->vehicleService->getMasterCatalog();
    }

    private function getStationsCatalog(): Collection
    {
        try {
            if (Schema::hasTable('stations') && Station::query()->exists()) {
                $query = Station::with('connectors');
                if (Schema::hasTable('station_reviews')) {
                    $query->withCount('reviews')->withAvg('reviews', 'rating');
                }

                return $query
                    ->get()
                    ->map(fn (Station $station, int $idx): array => $this->formatStationListItem($station, $idx));
            }
        } catch (\Throwable) {
            // Gunakan data pratinjau bawaan jika koneksi/tabel belum dimigrasi
        }

        return $this->getDefaultStationsCatalog();
    }

    /**
     * Format ringkas stasiun untuk katalog, pencarian, peta, dan endpoint JSON publik.
     *
     * @return array<string, mixed>
     */
    private function formatStationListItem(Station $station, int $idx = 0): array
    {
        $statusLabel = match ($station->current_status) {
            'normal' => 'Tersedia',
            'busy' => 'Antrean Padat',
            'technical_issue' => 'Kendala Teknis',
            default => 'Tersedia',
        };

        $isImported = ($station->source ?? 'manual') !== 'manual';
        $price = $isImported
            ? (int) ($station->price_per_kwh ?? 0)
            : (int) ($station->price_per_kwh ?: 2000);

        $connectors = $station->connectors;
        // Prioritaskan konektor berdaya tertinggi sambil merangkum seluruh tipe soket unik di lokasi.
        $sortedConnectors = $connectors->sortByDesc(fn ($c) => (float) $c->power_kw)->values();
        $primaryConnector = $sortedConnectors->first();
        $connectorType = $primaryConnector?->connector_type ?? ($isImported ? 'Belum diketahui' : 'CCS2');
        $distinctConnectorTypes = $sortedConnectors
            ->pluck('connector_type')
            ->filter(fn ($type) => is_string($type) && trim($type) !== '')
            ->unique()
            ->values()
            ->all();
        $connectorSummary = $distinctConnectorTypes !== []
            ? implode(', ', $distinctConnectorTypes)
            : $connectorType;
        $power = (float) ($primaryConnector?->power_kw ?? ($isImported ? 0 : 50));
        $currentType = $primaryConnector?->current_type ?? ($isImported ? '-' : 'DC');
        $available = $connectors->isNotEmpty() ? (int) $connectors->sum('available_connectors') : 0;
        $total = $connectors->isNotEmpty() ? (int) $connectors->sum('total_connectors') : 0;

        $lat = (float) $station->latitude;
        $lng = (float) $station->longitude;
        $isValidCoords = Station::isValidCoordinatePair($lat, $lng);

        $distanceKm = $isValidCoords
            ? Station::haversineDistanceKm(self::DEFAULT_LATITUDE, self::DEFAULT_LONGITUDE, $lat, $lng)
            : round(1.2 + ($idx * 0.8), 1);

        $reviewsCount = (int) ($station->reviews_count ?? ($station->relationLoaded('reviews') ? $station->reviews->count() : 0));
        $avgRatingFloat = $reviewsCount > 0
            ? round((float) ($station->reviews_avg_rating ?? ($station->relationLoaded('reviews') ? $station->reviews->avg('rating') : 0)), 1)
            : 0.0;

        $id = (string) $station->id_stations;

        return [
            'id' => $id,
            'name' => $station->name,
            'operator_badge' => match ($station->operator_type) {
                'government' => 'PLN',
                'private' => 'SWASTA',
                default => 'KOMERSIAL',
            },
            'operator_type' => $station->operator_type,
            'source' => (string) ($station->source ?? 'manual'),
            'address' => $station->address,
            'latitude' => $lat,
            'longitude' => $lng,
            'distance_km' => $distanceKm,
            'operating_hours' => $station->operating_hours,
            'price_per_kwh' => $price,
            'require_app_name' => $station->require_app_name ?? ($isImported ? 'Belum diketahui' : 'PLN Mobile'),
            'current_status' => $station->current_status,
            'status_label' => $statusLabel,
            'connector_type' => $connectorType,
            'connector_types' => $distinctConnectorTypes,
            'connector_summary' => $connectorSummary,
            'connector_search' => $this->buildConnectorSearchTokens($connectors, $connectorType),
            'power_kw' => $power,
            'current_type' => $currentType,
            'available_chargers' => $available,
            'total_chargers' => $total,
            'rating' => (int) round($avgRatingFloat),
            'rating_average' => $avgRatingFloat,
            'reviews_count' => $reviewsCount,
            'is_valid_coordinate' => $isValidCoords,
            'direct_nav_url' => $isValidCoords
                ? sprintf('https://www.google.com/maps/dir/?api=1&destination=%s,%s', $lat, $lng)
                : null,
            'detail_url' => url("/stasiun/{$id}"),
            '_from_db' => true,
        ];
    }

    /**
     * Format lengkap stasiun beserta kotak pengisian, ulasan, dan fasilitas untuk halaman detail.
     *
     * @return array<string, mixed>
     */
    private function formatStationDetail(Station $station, ?User $currentUser = null): array
    {
        $base = $this->formatStationListItem($station);
        unset($base['_from_db']);

        $isImported = ($station->source ?? 'manual') !== 'manual';
        $price = (int) $base['price_per_kwh'];
        $priceLabel = $price > 0 ? "Rp {$price}/kWh" : 'Tarif belum diketahui';
        $connectors = $station->connectors;

        $facilities = match (true) {
            $isImported => [
                ['name' => 'Fasilitas belum terverifikasi', 'detail' => 'Data stasiun ini berasal dari sumber '.strtoupper((string) $station->source).'. Bantu lengkapi melalui fitur laporan.'],
            ],
            str_contains($station->name, 'Rest Area') => [
                ['name' => 'Fasilitas Rest Area 24 Jam', 'detail' => 'SPBU, minimarket, dan pujasera siap melayani sepanjang hari'],
                ['name' => 'Masjid & Toilet Bersih', 'detail' => 'Kapasitas luas dan terawat di area utama rest area'],
                ['name' => 'Petugas Keamanan & CCTV', 'detail' => 'Pengawasan keamanan 24 jam di sekitar titik dispenser'],
                ['name' => 'Bengkel & Layanan Darurat', 'detail' => 'Bantuan teknis dan derek jalan tol terdekat'],
            ],
            str_contains($station->name, 'Mall') || str_contains($station->name, 'Plaza') || $station->operator_type === 'commercial' => [
                ['name' => 'Akses Lobi Mal & Parkir Khusus EV', 'detail' => 'Slot parkir prioritas dekat lift dan eskalator utama'],
                ['name' => 'Kafe, Restoran & Food Court', 'detail' => 'Pilihan kuliner lengkap saat menunggu kendaraan terisi'],
                ['name' => 'Toilet Bersih & Ruang Nursery', 'detail' => 'Fasilitas keluarga terawat di setiap lantai mal'],
                ['name' => 'Keamanan & Petugas Parkir', 'detail' => 'Area parkir diawasi petugas dan kamera CCTV'],
            ],
            $station->operator_type === 'private' => [
                ['name' => 'EV Lounge & Wi-Fi Cepat Gratis', 'detail' => 'Ruang santai nyaman ber-AC untuk pengendara'],
                ['name' => 'Minimarket & Kafe Buka 24 Jam', 'detail' => 'Tersedia minuman kopi dan makanan ringan'],
                ['name' => 'Pembayaran Mandiri Digital', 'detail' => 'Dukungan penuh transaksi aplikasi, QRIS, dan kartu bank'],
                ['name' => 'Penerangan & CCTV 24 Jam', 'detail' => 'Pencahayaan terang dan aman di malam hari'],
            ],
            default => [
                ['name' => 'Kanopi Peneduh Khusus EV', 'detail' => 'Melindungi kendaraan dan pengendara dari panas maupun hujan'],
                ['name' => 'Ruang Tunggu Ber-AC', 'detail' => 'Tempat istirahat nyaman tepat di samping unit pengisian daya'],
                ['name' => 'Toilet & Mushola', 'detail' => 'Fasilitas bersih dan buka 24 jam di area gedung'],
                ['name' => 'Petugas Siaga 24 Jam', 'detail' => 'Petugas operasional siap membantu kendala teknis di lokasi'],
            ],
        };

        $dbReviews = $station->relationLoaded('reviews') ? $station->reviews : collect();
        $reviews = $dbReviews
            ->sortByDesc('id_station_review')
            ->map(fn (StationReview $rev): array => [
                'id' => (int) $rev->id_station_review,
                'user' => $rev->user?->name ?? 'Pengendara EV',
                'rating' => (int) $rev->rating,
                'time' => $rev->created_at ? $rev->created_at->diffForHumans() : 'Baru saja',
                'comment' => $rev->comment ?? '',
                'is_owner' => $currentUser !== null && (int) $rev->id_user === (int) $currentUser->id_user,
            ])
            ->values()
            ->all();

        $reviewsCount = count($reviews);
        $avgRatingFloat = $reviewsCount > 0 ? round((float) $dbReviews->avg('rating'), 1) : 0.0;
        $avgRating = $reviewsCount > 0 ? (int) round($avgRatingFloat) : 0;

        $dbReports = $station->relationLoaded('reports') ? $station->reports : collect();
        $recentReports = $dbReports
            ->sortByDesc('id_station_report')
            ->take(5)
            ->map(function (StationReport $rep): array {
                $statusLabel = match ($rep->status) {
                    'rusak' => 'Kendala Teknis',
                    'antre' => 'Antrean Padat',
                    default => 'Tersedia (Normal)',
                };
                $statusTone = match ($rep->status) {
                    'rusak' => 'technical_issue',
                    'antre' => 'busy',
                    default => 'normal',
                };
                $timeObj = $rep->reported_at ?? $rep->created_at;

                return [
                    'id' => (int) $rep->id_station_report,
                    'status_label' => $statusLabel,
                    'status_tone' => $statusTone,
                    'connector_type' => $rep->connector_type,
                    'power_kw' => (float) $rep->power_kw,
                    'notes' => $rep->notes ?: 'Laporan status kondisi unit pengisian daya.',
                    'reported_time' => $timeObj ? $timeObj->diffForHumans() : 'Baru saja',
                    'reported_at_formatted' => $timeObj ? $timeObj->format('d M Y, H:i') : '-',
                ];
            })
            ->values()
            ->all();

        $chargingBoxes = $connectors->isNotEmpty()
            ? $connectors->map(fn ($item) => [
                'name' => in_array($item->connector_type, ['DC Connector', 'AC Connector'], true)
                    ? 'Dispenser '.$item->current_type.' '.rtrim(rtrim(number_format((float) $item->power_kw, 1, '.', ''), '0'), '.').' kW'
                    : $item->connector_type.' Charger',
                'connector_count' => $item->available_connectors.'/'.$item->total_connectors.' Konektor',
                'status_badge' => $item->available_connectors > 0 ? 'Tersedia' : 'Penuh',
                'status_tone' => $item->available_connectors > 0 ? 'available' : 'used',
                'connector_spec' => strtoupper($item->connector_type).' - '.$item->power_kw.'kW '.$item->current_type,
                'price_label' => $priceLabel,
                'estimation_label' => $item->charging_speed_category === 'ultra' ? 'Est. 45 Menit' : 'Est. 02 Jam 21 Menit',
            ])->values()->all()
            : ($isImported ? [
                [
                    'name' => 'Detail konektor belum tercatat',
                    'connector_count' => '- Konektor',
                    'status_badge' => 'Belum terverifikasi',
                    'status_tone' => 'used',
                    'connector_spec' => 'Jenis dan daya konektor belum diketahui',
                    'price_label' => $priceLabel,
                    'estimation_label' => '-',
                ],
            ] : [
                [
                    'name' => 'Mobi AC Stand',
                    'connector_count' => '1 Konektor',
                    'status_badge' => '1 Sedang digunakan',
                    'status_tone' => 'used',
                    'connector_spec' => 'AC TYPE 2 - 22kW',
                    'price_label' => "Rp {$price}/kWh",
                    'estimation_label' => 'Est. 02 Jam 21 Menit',
                ],
            ]);

        return array_merge($base, [
            'rating' => $avgRating,
            'rating_average' => $avgRatingFloat,
            'reviews_count' => $reviewsCount,
            'charging_boxes' => $chargingBoxes,
            'reviews' => $reviews,
            'recent_reports' => $recentReports,
            'facilities' => $facilities,
        ]);
    }

    private function buildConnectorSearchTokens(Collection $connectors, string $fallbackType): string
    {
        if ($connectors->isEmpty()) {
            return strtolower($fallbackType);
        }

        $tokens = [];
        foreach ($connectors as $c) {
            $type = strtolower((string) $c->connector_type);
            $tokens[] = $type;
            $tokens[] = $type.' '.$c->power_kw.'kw '.strtolower((string) $c->current_type);
            // Kompatibilitas umum SPKLU publik Indonesia agar filter kendaraan (CCS2 / AC Type 2) tetap menemukan titik PLN/CPO yang hanya mencatat arus AC/DC.
            if ($type === 'dc connector') {
                $tokens[] = 'ccs2';
            } elseif ($type === 'ac connector') {
                $tokens[] = 'ac type 2';
            }
        }

        return implode(' | ', array_unique($tokens));
    }

    private function getDefaultStationsCatalog(): Collection
    {
        return collect([
            [
                'id' => '1',
                'name' => 'PLN SPKLU Substation Central',
                'operator_badge' => 'PLN',
                'operator_type' => 'government',
                'source' => 'manual',
                'address' => 'Jl. Letjen S. Parman No. 28, Jakarta Barat',
                'latitude' => -6.175392,
                'longitude' => 106.790512,
                'distance_km' => 1.2,
                'operating_hours' => '24 Jam',
                'price_per_kwh' => 2000,
                'require_app_name' => 'PLN Mobile',
                'current_status' => 'normal',
                'status_label' => 'Tersedia',
                'connector_type' => 'CCS2',
                'connector_search' => 'ccs2 | ac type 2',
                'power_kw' => 50,
                'current_type' => 'DC',
                'available_chargers' => 3,
                'total_chargers' => 4,
                'rating' => 4,
                'charging_boxes' => [
                    [
                        'name' => 'Mobi AC Stand',
                        'connector_count' => '1 Konektor',
                        'status_badge' => '1 Sedang digunakan',
                        'status_tone' => 'used',
                        'connector_spec' => 'AC TYPE 2 - 22kW',
                        'price_label' => 'Rp 2000/kWh',
                        'estimation_label' => 'Est. 02 Jam 21 Menit',
                    ],
                    [
                        'name' => 'Delta DC Ultra Fast',
                        'connector_count' => '2 Konektor',
                        'status_badge' => 'Tersedia',
                        'status_tone' => 'available',
                        'connector_spec' => 'CCS2 - 50kW DC',
                        'price_label' => 'Rp 2000/kWh',
                        'estimation_label' => 'Est. 45 Menit',
                    ],
                    [
                        'name' => 'ABB Terra DC Stand',
                        'connector_count' => '1 Konektor',
                        'status_badge' => 'Tersedia',
                        'status_tone' => 'available',
                        'connector_spec' => 'CCS2 - 50kW DC',
                        'price_label' => 'Rp 2000/kWh',
                        'estimation_label' => 'Est. 45 Menit',
                    ],
                ],
                'reviews' => [
                    [
                        'user' => 'Rizky Pratama',
                        'rating' => 5,
                        'time' => '2 jam yang lalu',
                        'comment' => 'Area parkir luas, atap peneduh aman saat hujan, dan konektor CCS2 langsung berfungsi lancar lewat aplikasi PLN Mobile.',
                    ],
                    [
                        'user' => 'nadia S.',
                        'rating' => 4,
                        'time' => 'Kemarin',
                        'comment' => 'Lokasi strategis dekat pusat perbelanjaan, penerangan malam sangat terang dan ada petugas keamanan 24 jam.',
                    ],
                ],
                'facilities' => [
                    ['name' => 'Atap Peneduh Kanopi', 'detail' => 'Melindungi kendaraan saat pengisian daya'],
                    ['name' => 'Kafe & Minimarket', 'detail' => 'Tersedia ruang tunggu ber-AC 50 meter dari titik SPKLU'],
                    ['name' => 'Toilet & Mushola', 'detail' => 'Bersih dan buka 24 jam di area gedung utama'],
                    ['name' => 'Keamanan & CCTV 24 Jam', 'detail' => 'Area dipantau petugas keamanan dan kamera pengawas'],
                ],
            ],
            [
                'id' => '2',
                'name' => 'PLN SPKLU Gambir Utama',
                'operator_badge' => 'PLN',
                'operator_type' => 'government',
                'source' => 'manual',
                'address' => 'Jl. Medan Merdeka Timur No. 1, Jakarta Pusat',
                'latitude' => -6.176655,
                'longitude' => 106.830589,
                'distance_km' => 2.4,
                'operating_hours' => '24 Jam',
                'price_per_kwh' => 2466,
                'require_app_name' => 'PLN Mobile',
                'current_status' => 'normal',
                'status_label' => 'Tersedia',
                'connector_type' => 'CCS2',
                'connector_search' => 'ccs2 | ac type 2',
                'power_kw' => 50,
                'current_type' => 'DC',
                'available_chargers' => 3,
                'total_chargers' => 4,
                'rating' => 5,
                'charging_boxes' => [
                    [
                        'name' => 'Starvo Fast Dispenser A',
                        'connector_count' => '2 Konektor',
                        'status_badge' => 'Tersedia',
                        'status_tone' => 'available',
                        'connector_spec' => 'CCS2 - 50kW DC',
                        'price_label' => 'Rp 2466/kWh',
                        'estimation_label' => 'Est. 40 Menit',
                    ],
                    [
                        'name' => 'Mobi AC Stand B',
                        'connector_count' => '2 Konektor',
                        'status_badge' => '1 Sedang digunakan',
                        'status_tone' => 'used',
                        'connector_spec' => 'AC TYPE 2 - 22kW',
                        'price_label' => 'Rp 2466/kWh',
                        'estimation_label' => 'Est. 02 Jam 10 Menit',
                    ],
                ],
                'reviews' => [
                    [
                        'user' => 'Dimas Wahyu',
                        'rating' => 5,
                        'time' => '3 jam yang lalu',
                        'comment' => 'Mesin sangat terawat, pengisian dari 20% ke 80% hanya butuh sekitar 35 menit.',
                    ],
                ],
                'facilities' => [
                    ['name' => 'Area Tunggu Pengendara', 'detail' => 'Kursi tunggu teduh tepat di samping dispenser'],
                    ['name' => 'Minimarket & ATM', 'detail' => 'Tersedia di area lobi stasiun'],
                    ['name' => 'Toilet Umum', 'detail' => 'Tersedia dan bersih'],
                ],
            ],
            [
                'id' => '3',
                'name' => 'CasIn Hub Sudirman',
                'operator_badge' => 'SWASTA',
                'operator_type' => 'private',
                'source' => 'manual',
                'address' => 'Jl. Jend. Sudirman No. 52, Jakarta Pusat',
                'latitude' => -6.224510,
                'longitude' => 106.809640,
                'distance_km' => 3.1,
                'operating_hours' => '24 Jam',
                'price_per_kwh' => 2466,
                'require_app_name' => 'CasIn Partner App',
                'current_status' => 'normal',
                'status_label' => 'Tersedia',
                'connector_type' => 'CCS2',
                'connector_search' => 'ccs2 | ac type 2',
                'power_kw' => 100,
                'current_type' => 'DC',
                'available_chargers' => 4,
                'total_chargers' => 4,
                'rating' => 5,
                'charging_boxes' => [
                    [
                        'name' => 'HyperDC Sudirman A',
                        'connector_count' => '2 Konektor',
                        'status_badge' => 'Tersedia',
                        'status_tone' => 'available',
                        'connector_spec' => 'CCS2 - 100kW DC',
                        'price_label' => 'Rp 2466/kWh',
                        'estimation_label' => 'Est. 25 Menit',
                    ],
                    [
                        'name' => 'AC Type 2 Stand B',
                        'connector_count' => '2 Konektor',
                        'status_badge' => 'Tersedia',
                        'status_tone' => 'available',
                        'connector_spec' => 'AC TYPE 2 - 22kW',
                        'price_label' => 'Rp 2466/kWh',
                        'estimation_label' => 'Est. 02 Jam 00 Menit',
                    ],
                ],
                'reviews' => [
                    [
                        'user' => 'Nadia Putri',
                        'rating' => 5,
                        'time' => '1 hari yang lalu',
                        'comment' => 'Pengisian DC 100kW sangat cepat, lounge ruang tunggu nyaman.',
                    ],
                ],
                'facilities' => [
                    ['name' => 'Coffee Lounge & Wi-Fi', 'detail' => 'Tersedia di lobi utama gedung'],
                    ['name' => 'Atap Peneduh Kanopi', 'detail' => 'Area parkir basement terlindung penuh'],
                ],
            ],
            [
                'id' => '4',
                'name' => 'PLN SPKLU Thamrin',
                'operator_badge' => 'PLN',
                'operator_type' => 'government',
                'source' => 'manual',
                'address' => 'Jl. M.H. Thamrin No. 9, Jakarta Pusat',
                'latitude' => -6.189120,
                'longitude' => 106.823110,
                'distance_km' => 1.8,
                'operating_hours' => '24 Jam',
                'price_per_kwh' => 2466,
                'require_app_name' => 'PLN Mobile',
                'current_status' => 'busy',
                'status_label' => 'Antrean Padat',
                'connector_type' => 'CCS2',
                'connector_search' => 'ccs2 | ac type 2',
                'power_kw' => 50,
                'current_type' => 'DC',
                'available_chargers' => 1,
                'total_chargers' => 3,
                'rating' => 4,
                'charging_boxes' => [
                    [
                        'name' => 'PLN Fast Charger 1',
                        'connector_count' => '2 Konektor',
                        'status_badge' => '2 Sedang digunakan',
                        'status_tone' => 'used',
                        'connector_spec' => 'CCS2 - 50kW DC',
                        'price_label' => 'Rp 2466/kWh',
                        'estimation_label' => 'Est. 45 Menit',
                    ],
                    [
                        'name' => 'PLN AC Type 2',
                        'connector_count' => '1 Konektor',
                        'status_badge' => 'Tersedia',
                        'status_tone' => 'available',
                        'connector_spec' => 'AC TYPE 2 - 22kW',
                        'price_label' => 'Rp 2466/kWh',
                        'estimation_label' => 'Est. 02 Jam 15 Menit',
                    ],
                ],
                'reviews' => [
                    [
                        'user' => 'Arif Ramadhan',
                        'rating' => 4,
                        'time' => 'Kemarin',
                        'comment' => 'Lokasi di pusat kota, jam pulang kantor cukup ramai.',
                    ],
                ],
                'facilities' => [
                    ['name' => 'Pos Keamanan 24 Jam', 'detail' => 'Area diawasi petugas keamanan'],
                    ['name' => 'Minimarket', 'detail' => 'Berjarak 30 meter dari titik pengisian'],
                ],
            ],
            [
                'id' => '5',
                'name' => 'Charge+ Grand Indonesia',
                'operator_badge' => 'SWASTA',
                'operator_type' => 'private',
                'source' => 'manual',
                'address' => 'Jl. M.H. Thamrin No. 1, Jakarta Pusat',
                'latitude' => -6.195180,
                'longitude' => 106.820920,
                'distance_km' => 2.1,
                'operating_hours' => '10.00 - 22.00 WIB',
                'price_per_kwh' => 2500,
                'require_app_name' => 'Charge+ App',
                'current_status' => 'normal',
                'status_label' => 'Tersedia',
                'connector_type' => 'AC Type 2',
                'connector_search' => 'ac type 2',
                'power_kw' => 22,
                'current_type' => 'AC',
                'available_chargers' => 3,
                'total_chargers' => 4,
                'rating' => 5,
                'charging_boxes' => [
                    [
                        'name' => 'Charge+ AC Wallbox',
                        'connector_count' => '4 Konektor',
                        'status_badge' => 'Tersedia',
                        'status_tone' => 'available',
                        'connector_spec' => 'AC TYPE 2 - 22kW',
                        'price_label' => 'Rp 2500/kWh',
                        'estimation_label' => 'Est. 02 Jam 00 Menit',
                    ],
                ],
                'reviews' => [
                    [
                        'user' => 'Salsa Maharani',
                        'rating' => 5,
                        'time' => '2 hari yang lalu',
                        'comment' => 'Cocok sambil belanja di mal, parkir khusus EV terjaga rapi.',
                    ],
                ],
                'facilities' => [
                    ['name' => 'Pusat Perbelanjaan & Restoran', 'detail' => 'Akses langsung ke lobi mal'],
                    ['name' => 'Toilet & Mushola', 'detail' => 'Tersedia di setiap lantai parkir'],
                ],
            ],
            [
                'id' => '6',
                'name' => 'Shell Recharge Kemang',
                'operator_badge' => 'SWASTA',
                'operator_type' => 'private',
                'source' => 'manual',
                'address' => 'Jl. Kemang Raya No. 42, Jakarta Selatan',
                'latitude' => -6.260710,
                'longitude' => 106.813420,
                'distance_km' => 4.8,
                'operating_hours' => '24 Jam',
                'price_per_kwh' => 2466,
                'require_app_name' => 'Shell Asia App',
                'current_status' => 'technical_issue',
                'status_label' => 'Kendala Teknis',
                'connector_type' => 'CCS2',
                'connector_search' => 'ccs2',
                'power_kw' => 60,
                'current_type' => 'DC',
                'available_chargers' => 0,
                'total_chargers' => 2,
                'rating' => 3,
                'charging_boxes' => [
                    [
                        'name' => 'Shell DC Fast Kemang',
                        'connector_count' => '2 Konektor',
                        'status_badge' => 'Perawatan Teknis',
                        'status_tone' => 'used',
                        'connector_spec' => 'CCS2 - 60kW DC',
                        'price_label' => 'Rp 2466/kWh',
                        'estimation_label' => 'Est. 40 Menit',
                    ],
                ],
                'reviews' => [
                    [
                        'user' => 'Dimas Prakoso',
                        'rating' => 3,
                        'time' => '1 hari yang lalu',
                        'comment' => 'Sedang dalam pemeliharaan teknisi sore ini.',
                    ],
                ],
                'facilities' => [
                    ['name' => 'Shell Select Minimarket & Cafe', 'detail' => 'Buka 24 jam'],
                    ['name' => 'Toilet Bersih', 'detail' => 'Tersedia di area SPBU'],
                ],
            ],
        ])->map(fn (array $item): array => $this->enrichStationNavigation($item));
    }

    /**
     * @param  array<string, mixed>  $station
     * @return array<string, mixed>
     */
    private function enrichStationNavigation(array $station): array
    {
        $isValid = Station::isValidCoordinatePair($station['latitude'] ?? null, $station['longitude'] ?? null);

        $station['is_valid_coordinate'] = $isValid;
        $station['direct_nav_url'] = $isValid
            ? sprintf('https://www.google.com/maps/dir/?api=1&destination=%s,%s', $station['latitude'], $station['longitude'])
            : null;
        $station['detail_url'] = route('stations.show', $station['id']);
        $station['reviews_count'] = count($station['reviews'] ?? []);
        $station['rating_average'] = $station['reviews_count'] > 0
            ? round((float) collect($station['reviews'])->avg('rating'), 1)
            : (float) ($station['rating'] ?? 0);
        $station['recent_reports'] = $station['recent_reports'] ?? [];

        return $station;
    }
}
