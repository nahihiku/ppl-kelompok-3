<?php

namespace App\Services;

use App\Models\User;
use App\Models\UserVehicle;
use App\Models\VehicleMaster;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

class UserVehicleService
{
    /**
     * Fallback vehicle catalog used when vehicle_masters table is unavailable or empty.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function getDefaultCatalog(): Collection
    {
        return collect([
            [
                'id' => 'ioniq-5',
                'category' => 'Mobil Listrik',
                'brand' => 'Hyundai',
                'model' => 'Ioniq 5',
                'default_connector_type' => 'CCS2',
                'battery_capacity_kwh' => 72.6,
            ],
            [
                'id' => 'air-ev',
                'category' => 'Mobil Listrik',
                'brand' => 'Wuling',
                'model' => 'Air EV Long Range',
                'default_connector_type' => 'AC Type 2',
                'battery_capacity_kwh' => 26.7,
            ],
            [
                'id' => 'byd-atto-3',
                'category' => 'Mobil Listrik',
                'brand' => 'BYD',
                'model' => 'Atto 3',
                'default_connector_type' => 'CCS2',
                'battery_capacity_kwh' => 60.48,
            ],
            [
                'id' => 'byd-seal',
                'category' => 'Mobil Listrik',
                'brand' => 'BYD',
                'model' => 'Seal Performance',
                'default_connector_type' => 'CCS2',
                'battery_capacity_kwh' => 82.5,
            ],
            [
                'id' => 'kona-ev',
                'category' => 'Mobil Listrik',
                'brand' => 'Hyundai',
                'model' => 'Kona Electric',
                'default_connector_type' => 'CCS2',
                'battery_capacity_kwh' => 66.0,
            ],
            [
                'id' => 'chery-omoda-e5',
                'category' => 'Mobil Listrik',
                'brand' => 'Chery',
                'model' => 'Omoda E5',
                'default_connector_type' => 'CCS2',
                'battery_capacity_kwh' => 61.0,
            ],
            [
                'id' => 'gesits-g1',
                'category' => 'Motor Listrik',
                'brand' => 'Gesits',
                'model' => 'Gesits G1',
                'default_connector_type' => 'AC Type 2',
                'battery_capacity_kwh' => 1.44,
            ],
            [
                'id' => 'alva-one',
                'category' => 'Motor Listrik',
                'brand' => 'Alva',
                'model' => 'Alva One',
                'default_connector_type' => 'AC Type 2',
                'battery_capacity_kwh' => 2.7,
            ],
        ]);
    }

    /**
     * Get the master EV catalog from database (or fallback catalog).
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function getMasterCatalog(): Collection
    {
        try {
            if (Schema::hasTable('vehicle_masters') && VehicleMaster::query()->exists()) {
                return VehicleMaster::query()
                    ->orderBy('category')
                    ->orderBy('brand')
                    ->orderBy('model')
                    ->get()
                    ->map(fn (VehicleMaster $v): array => [
                        'id' => (string) $v->id_vehicle_masters,
                        'category' => $v->category,
                        'brand' => $v->brand,
                        'model' => $v->model,
                        'default_connector_type' => $v->default_connector_type,
                        'battery_capacity_kwh' => (float) $v->battery_capacity_kwh,
                    ])
                    ->values();
            }
        } catch (\Throwable) {
            // Fallback to default catalog if DB table is not migrated yet
        }

        return $this->getDefaultCatalog();
    }

    /**
     * Resolve a vehicle master entry by database ID or fallback slug ID.
     *
     * @return array<string, mixed>|null
     */
    public function resolveMasterVehicle(string $vehicleId): ?array
    {
        $defaultMatch = $this->getDefaultCatalog()->first(fn (array $v): bool => (string) $v['id'] === $vehicleId);

        try {
            if (Schema::hasTable('vehicle_masters')) {
                if (is_numeric($vehicleId)) {
                    $dbModel = VehicleMaster::find((int) $vehicleId);
                    if ($dbModel) {
                        return $this->formatMasterVehicle($dbModel);
                    }
                }

                if ($defaultMatch) {
                    $dbModel = VehicleMaster::firstOrCreate(
                        [
                            'brand' => $defaultMatch['brand'],
                            'model' => $defaultMatch['model'],
                        ],
                        [
                            'category' => $defaultMatch['category'],
                            'default_connector_type' => $defaultMatch['default_connector_type'],
                            'battery_capacity_kwh' => $defaultMatch['battery_capacity_kwh'],
                        ]
                    );

                    return $this->formatMasterVehicle($dbModel);
                }
            }
        } catch (\Throwable) {
            // Fallback to in-memory catalog
        }

        return $defaultMatch;
    }

    /**
     * Retrieve vehicles owned by the authenticated user (or session fallback for guests).
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function getUserVehicles(?User $user, ?Request $request = null): Collection
    {
        try {
            if ($user && Schema::hasTable('user_vehicle') && Schema::hasTable('vehicle_masters')) {
                return UserVehicle::with('vehicleMaster')
                    ->where('id_user', $user->id_user)
                    ->orderBy('id_user_vehicle')
                    ->get()
                    ->filter(fn (UserVehicle $uv): bool => $uv->vehicleMaster !== null)
                    ->map(fn (UserVehicle $uv): array => [
                        'user_vehicle_id' => (string) $uv->id_user_vehicle,
                        'vehicle_id' => (string) $uv->id_vehicle_masters,
                        'category' => $uv->vehicleMaster->category,
                        'brand' => $uv->vehicleMaster->brand,
                        'model' => $uv->vehicleMaster->model,
                        'default_connector_type' => $uv->vehicleMaster->default_connector_type,
                        'battery_capacity_kwh' => (float) $uv->vehicleMaster->battery_capacity_kwh,
                        'is_active' => (bool) $uv->is_active,
                    ])
                    ->values();
            }
        } catch (\Throwable) {
            // Fallback only if DB schema is missing during unmigrated preview
        }

        if ($user) {
            return collect();
        }

        if ($request) {
            return collect($request->session()->get('casin_user_vehicles', []))->values();
        }

        return collect();
    }

    /**
     * Add one or more master vehicles to the user's garage (database for logged-in users, session for guests).
     *
     * @param  array<int, string>  $vehicleIds
     * @return array{added: int, skipped: int, invalid: int}
     */
    public function addVehicles(
        ?User $user,
        array $vehicleIds,
        ?Request $request = null,
        bool $activateFirstIfNone = true,
        bool $activateAdded = false
    ): array {
        $resolvedList = collect($vehicleIds)
            ->map(fn (string $id): string => trim($id))
            ->filter(fn (string $id): bool => $id !== '')
            ->unique()
            ->map(fn (string $id): ?array => $this->resolveMasterVehicle($id))
            ->values();

        $invalid = $resolvedList->filter(fn (?array $v): bool => $v === null)->count();
        $validMasters = $resolvedList->filter(fn (?array $v): bool => $v !== null)->values();

        if ($validMasters->isEmpty()) {
            return ['added' => 0, 'skipped' => 0, 'invalid' => $invalid];
        }

        $added = 0;
        $skipped = 0;

        if ($user && Schema::hasTable('user_vehicle')) {
            $existingMasterIds = UserVehicle::where('id_user', $user->id_user)
                ->pluck('id_vehicle_masters')
                ->map(fn ($id): int => (int) $id)
                ->all();

            $hasActive = UserVehicle::where('id_user', $user->id_user)
                ->where('is_active', true)
                ->exists();

            foreach ($validMasters as $master) {
                if (empty($master['db_id'])) {
                    $invalid++;

                    continue;
                }

                $dbMasterId = (int) $master['db_id'];
                if (in_array($dbMasterId, $existingMasterIds, true)) {
                    $skipped++;
                    if ($activateAdded) {
                        UserVehicle::where('id_user', $user->id_user)
                            ->where('id_vehicle_masters', $dbMasterId)
                            ->update(['is_active' => true]);
                        $hasActive = true;
                    }

                    continue;
                }

                $shouldActivate = $activateAdded || ($activateFirstIfNone && ! $hasActive);
                UserVehicle::create([
                    'id_user' => $user->id_user,
                    'id_vehicle_masters' => $dbMasterId,
                    'is_active' => $shouldActivate,
                ]);
                $existingMasterIds[] = $dbMasterId;
                if ($shouldActivate) {
                    $hasActive = true;
                }
                $added++;
            }

            return ['added' => $added, 'skipped' => $skipped, 'invalid' => $invalid];
        }

        if ($request) {
            $sessionVehicles = collect($request->session()->get('casin_user_vehicles', []));
            $hasActive = $sessionVehicles->contains(fn (array $item): bool => ! empty($item['is_active']));
            $existingSessionVehicleIds = $sessionVehicles
                ->map(fn (array $item): string => (string) ($item['vehicle_id'] ?? ''))
                ->all();

            foreach ($validMasters as $master) {
                $masterIdStr = (string) $master['id'];
                if (in_array($masterIdStr, $existingSessionVehicleIds, true)) {
                    $skipped++;

                    continue;
                }

                $shouldActivate = $activateAdded || ($activateFirstIfNone && ! $hasActive);
                $nextId = 'uv-'.now()->timestamp.'-'.($sessionVehicles->count() + 1).'-'.($added + 1);

                $sessionVehicles->push([
                    'user_vehicle_id' => $nextId,
                    'vehicle_id' => $masterIdStr,
                    'category' => $master['category'],
                    'brand' => $master['brand'],
                    'model' => $master['model'],
                    'default_connector_type' => $master['default_connector_type'],
                    'battery_capacity_kwh' => (float) $master['battery_capacity_kwh'],
                    'is_active' => $shouldActivate,
                ]);
                $existingSessionVehicleIds[] = $masterIdStr;
                if ($shouldActivate) {
                    $hasActive = true;
                }
                $added++;
            }

            $request->session()->put('casin_user_vehicles', $sessionVehicles->values()->all());
        }

        return ['added' => $added, 'skipped' => $skipped, 'invalid' => $invalid];
    }

    /**
     * Replace a specific owned vehicle entry with another master vehicle.
     */
    public function updateVehicle(?User $user, string $id, string $masterVehicleId, ?Request $request = null): bool
    {
        $masterVehicle = $this->resolveMasterVehicle($masterVehicleId);
        if (! $masterVehicle) {
            return false;
        }

        if ($user && Schema::hasTable('user_vehicle') && ! empty($masterVehicle['db_id'])) {
            $record = UserVehicle::where('id_user', $user->id_user)
                ->where('id_user_vehicle', $id)
                ->first();

            if ($record) {
                $record->update([
                    'id_vehicle_masters' => (int) $masterVehicle['db_id'],
                ]);
            }

            return true;
        }

        if ($request) {
            $sessionVehicles = collect($request->session()->get('casin_user_vehicles', []))
                ->map(function (array $item) use ($id, $masterVehicle): array {
                    if ((string) ($item['user_vehicle_id'] ?? '') === (string) $id) {
                        $item['vehicle_id'] = (string) $masterVehicle['id'];
                        $item['category'] = $masterVehicle['category'];
                        $item['brand'] = $masterVehicle['brand'];
                        $item['model'] = $masterVehicle['model'];
                        $item['default_connector_type'] = $masterVehicle['default_connector_type'];
                        $item['battery_capacity_kwh'] = (float) $masterVehicle['battery_capacity_kwh'];
                    }

                    return $item;
                });

            $request->session()->put('casin_user_vehicles', $sessionVehicles->values()->all());
        }

        return true;
    }

    /**
     * Delete a user vehicle entry and promote the next vehicle if the deleted one was active.
     */
    public function deleteVehicle(?User $user, string $id, ?Request $request = null): void
    {
        if ($user && Schema::hasTable('user_vehicle')) {
            $record = UserVehicle::where('id_user', $user->id_user)
                ->where('id_user_vehicle', $id)
                ->first();

            if ($record) {
                $wasActive = (bool) $record->is_active;
                $record->delete();

                $stillHasActive = UserVehicle::where('id_user', $user->id_user)
                    ->where('is_active', true)
                    ->exists();

                if ($wasActive && ! $stillHasActive) {
                    $next = UserVehicle::where('id_user', $user->id_user)
                        ->orderBy('id_user_vehicle')
                        ->first();
                    if ($next) {
                        $next->update(['is_active' => true]);
                    }
                }
            }

            return;
        }

        if ($request) {
            $sessionVehicles = collect($request->session()->get('casin_user_vehicles', []));
            $removed = $sessionVehicles->first(fn (array $item): bool => (string) ($item['user_vehicle_id'] ?? '') === (string) $id);
            $remaining = $sessionVehicles
                ->reject(fn (array $item): bool => (string) ($item['user_vehicle_id'] ?? '') === (string) $id)
                ->values();

            $stillHasActive = $remaining->contains(fn (array $item): bool => ! empty($item['is_active']));
            if (! empty($removed['is_active']) && ! $stillHasActive && $remaining->isNotEmpty()) {
                $first = $remaining->first();
                $first['is_active'] = true;
                $remaining->put(0, $first);
            }

            $request->session()->put('casin_user_vehicles', $remaining->all());
        }
    }

    /**
     * Activate a single owned vehicle (or reset all with 'reset').
     */
    public function setSingleActiveVehicle(?User $user, string $id, ?Request $request = null): void
    {
        if ($user && Schema::hasTable('user_vehicle')) {
            UserVehicle::where('id_user', $user->id_user)->update(['is_active' => false]);

            if ($id !== 'reset') {
                $target = UserVehicle::where('id_user', $user->id_user)
                    ->where(function ($q) use ($id) {
                        $q->where('id_user_vehicle', $id)
                            ->orWhere('id_vehicle_masters', $id);
                    })
                    ->first();

                if ($target) {
                    $target->update(['is_active' => true]);
                }
            }

            return;
        }

        if ($request) {
            $sessionVehicles = collect($request->session()->get('casin_user_vehicles', []))
                ->map(function (array $item) use ($id): array {
                    $matches = $id !== 'reset' && (
                        (string) ($item['user_vehicle_id'] ?? '') === (string) $id
                        || (string) ($item['vehicle_id'] ?? '') === (string) $id
                    );
                    $item['is_active'] = $matches;

                    return $item;
                });

            $request->session()->put('casin_user_vehicles', $sessionVehicles->values()->all());
        }
    }

    /**
     * Synchronize active status across 0, 1, or multiple owned vehicles.
     *
     * @param  array<int, string>  $activeUserVehicleIds
     */
    public function syncActiveVehicles(?User $user, array $activeUserVehicleIds, ?Request $request = null): void
    {
        $normalizedIds = collect($activeUserVehicleIds)
            ->map(fn ($id): string => trim((string) $id))
            ->filter(fn (string $id): bool => $id !== '')
            ->unique()
            ->values()
            ->all();

        if ($user && Schema::hasTable('user_vehicle')) {
            UserVehicle::where('id_user', $user->id_user)->update(['is_active' => false]);

            if ($normalizedIds !== []) {
                UserVehicle::where('id_user', $user->id_user)
                    ->whereIn('id_user_vehicle', $normalizedIds)
                    ->update(['is_active' => true]);
            }

            return;
        }

        if ($request) {
            $sessionVehicles = collect($request->session()->get('casin_user_vehicles', []))
                ->map(function (array $item) use ($normalizedIds): array {
                    $item['is_active'] = in_array((string) ($item['user_vehicle_id'] ?? ''), $normalizedIds, true);

                    return $item;
                });

            $request->session()->put('casin_user_vehicles', $sessionVehicles->values()->all());
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function formatMasterVehicle(VehicleMaster $dbModel): array
    {
        return [
            'id' => (string) $dbModel->id_vehicle_masters,
            'db_id' => (int) $dbModel->id_vehicle_masters,
            'category' => $dbModel->category,
            'brand' => $dbModel->brand,
            'model' => $dbModel->model,
            'default_connector_type' => $dbModel->default_connector_type,
            'battery_capacity_kwh' => (float) $dbModel->battery_capacity_kwh,
        ];
    }
}
