<?php

namespace App\Http\Controllers;

use App\Models\StationReview;
use App\Models\User;
use App\Models\UserFavorite;
use App\Services\UserVehicleService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class ProfileController extends Controller
{
    public function __construct(
        private readonly UserVehicleService $vehicleService,
    ) {}

    public function index(Request $request): View
    {
        /** @var User $user */
        $user = $request->user();
        $vehicles = $this->vehicleService->getMasterCatalog();
        $userVehicles = $this->vehicleService->getUserVehicles($user, $request);
        $ownedMasterIds = $userVehicles->pluck('vehicle_id')->map(fn ($id): string => (string) $id)->all();

        $favorites = collect();
        if (Schema::hasTable('user_favorites') && Schema::hasTable('stations')) {
            $favorites = UserFavorite::with([
                'station' => function ($query) {
                    $query->with('connectors');
                    if (Schema::hasTable('station_reviews')) {
                        $query->withCount('reviews')->withAvg('reviews', 'rating');
                    }
                },
            ])
                ->where('id_user', $user->id_user)
                ->latest('id_user_favorites')
                ->get()
                ->filter(fn (UserFavorite $fav): bool => $fav->station !== null)
                ->map(function (UserFavorite $fav): array {
                    $st = $fav->station;
                    $connectors = $st->connectors->pluck('connector_type')->filter()->unique()->implode(', ');
                    $statusLabel = match ($st->current_status) {
                        'busy' => 'Antrean Padat',
                        'technical_issue' => 'Kendala Teknis',
                        default => 'Tersedia',
                    };

                    return [
                        'id' => (string) $st->id_stations,
                        'name' => $st->name,
                        'address' => $st->address,
                        'operator_badge' => match ($st->operator_type) {
                            'government' => 'PLN',
                            'private' => 'SWASTA',
                            default => 'KOMERSIAL',
                        },
                        'current_status' => $st->current_status,
                        'status_label' => $statusLabel,
                        'connectors' => $connectors !== '' ? $connectors : 'CCS2',
                        'price_per_kwh' => (int) ($st->price_per_kwh ?? 0),
                        'rating_average' => $st->reviews_count > 0 ? round((float) $st->reviews_avg_rating, 1) : 0.0,
                        'reviews_count' => (int) ($st->reviews_count ?? 0),
                        'direct_nav_url' => $st->getDirectNavUrl(),
                        'detail_url' => route('stations.show', $st->id_stations),
                    ];
                })
                ->values();
        }

        $reviews = collect();
        if (Schema::hasTable('station_reviews') && Schema::hasTable('stations')) {
            $reviews = StationReview::with('station')
                ->where('id_user', $user->id_user)
                ->latest('id_station_review')
                ->get()
                ->map(fn (StationReview $rev): array => [
                    'id' => (int) $rev->id_station_review,
                    'station_id' => (string) $rev->id_stations,
                    'station_name' => $rev->station?->name ?? 'Stasiun SPKLU',
                    'rating' => (int) $rev->rating,
                    'comment' => $rev->comment ?: '',
                    'time' => $rev->created_at ? $rev->created_at->diffForHumans() : 'Baru saja',
                    'detail_url' => route('stations.show', $rev->id_stations).'#tab-ulasan',
                ])
                ->values();
        }

        return view('profile.index', [
            'user' => $user,
            'vehicles' => $vehicles,
            'userVehicles' => $userVehicles,
            'ownedMasterIds' => $ownedMasterIds,
            'favorites' => $favorites,
            'reviews' => $reviews,
        ]);
    }

    public function update(Request $request): JsonResponse|RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30', 'regex:/^[0-9+()\-\s]+$/'],
            'password' => ['nullable', 'string', 'min:8', 'confirmed'],
        ], [
            'name.required' => 'Nama lengkap wajib diisi.',
            'phone.regex' => 'Nomor HP hanya boleh berisi angka dan simbol telepon yang valid.',
            'password.min' => 'Kata sandi baru minimal 8 karakter.',
            'password.confirmed' => 'Konfirmasi kata sandi baru belum cocok.',
        ]);

        $updateData = [
            'nama' => $validated['name'],
            'phone' => $validated['phone'] ?? null,
        ];

        if (! empty($validated['password'])) {
            $updateData['password'] = $validated['password'];
        }

        $user->update($updateData);

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Profil akun berhasil diperbarui.',
                'data' => [
                    'user' => [
                        'id' => $user->id_user,
                        'name' => $user->name,
                        'email' => $user->email,
                        'phone' => $user->phone,
                    ],
                ],
            ]);
        }

        return redirect()
            ->route('profile.index')
            ->with('status', 'Profil akun Anda berhasil diperbarui.');
    }

    public function storeVehicles(Request $request): JsonResponse|RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $validated = $request->validate([
            'vehicle_ids' => ['nullable', 'array', 'min:1', 'required_without:vehicle_id'],
            'vehicle_ids.*' => ['string'],
            'vehicle_id' => ['nullable', 'string', 'required_without:vehicle_ids'],
            'activate_selected' => ['nullable', 'boolean'],
        ], [
            'vehicle_ids.required_without' => 'Pilih minimal satu kendaraan dari katalog.',
            'vehicle_ids.min' => 'Pilih minimal satu kendaraan dari katalog.',
        ]);

        $ids = ! empty($validated['vehicle_ids'])
            ? $validated['vehicle_ids']
            : [$validated['vehicle_id']];

        $result = $this->vehicleService->addVehicles(
            $user,
            $ids,
            $request,
            true,
            $request->boolean('activate_selected')
        );

        if ($result['added'] === 0 && $result['skipped'] === 0) {
            if ($request->expectsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Data kendaraan yang dipilih tidak valid.',
                ], 422);
            }

            return redirect()
                ->to(route('profile.index').'#kendaraan')
                ->with('status', 'Data kendaraan yang dipilih tidak ditemukan.');
        }

        $userVehicles = $this->vehicleService->getUserVehicles($user, $request);

        $message = match (true) {
            $result['added'] > 0 && $result['skipped'] > 0 => "{$result['added']} kendaraan ditambahkan ke profil Anda ({$result['skipped']} sudah terdaftar sebelumnya).",
            $result['added'] > 1 => "{$result['added']} kendaraan berhasil ditambahkan ke profil Anda.",
            $result['added'] === 1 => 'Kendaraan berhasil ditambahkan ke profil Anda.',
            default => 'Kendaraan yang dipilih sudah terdaftar di profil Anda.',
        };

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
            ->to(route('profile.index').'#kendaraan')
            ->with('status', $message);
    }

    public function syncActiveVehicles(Request $request): JsonResponse|RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $validated = $request->validate([
            'active_vehicle_ids' => ['nullable', 'array'],
            'active_vehicle_ids.*' => ['string'],
            'single_vehicle_id' => ['nullable', 'string'],
        ]);

        if (! empty($validated['single_vehicle_id'])) {
            $this->vehicleService->setSingleActiveVehicle($user, $validated['single_vehicle_id'], $request);
        } else {
            $this->vehicleService->syncActiveVehicles($user, $validated['active_vehicle_ids'] ?? [], $request);
        }

        $userVehicles = $this->vehicleService->getUserVehicles($user, $request);
        $activeCount = $userVehicles->where('is_active', true)->count();

        $message = $activeCount > 0
            ? "{$activeCount} kendaraan aktif berhasil diterapkan untuk penyaringan stasiun."
            : 'Filter kendaraan aktif dinonaktifkan (menampilkan semua konektor).';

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
            ->to(route('profile.index').'#kendaraan')
            ->with('status', $message);
    }

    public function destroyVehicle(Request $request, string $id): JsonResponse|RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $this->vehicleService->deleteVehicle($user, $id, $request);
        $userVehicles = $this->vehicleService->getUserVehicles($user, $request);

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Kendaraan berhasil dihapus dari profil Anda.',
                'data' => [
                    'user_vehicles' => $userVehicles->values()->all(),
                ],
            ]);
        }

        return redirect()
            ->to(route('profile.index').'#kendaraan')
            ->with('status', 'Kendaraan berhasil dihapus dari profil Anda.');
    }
}
