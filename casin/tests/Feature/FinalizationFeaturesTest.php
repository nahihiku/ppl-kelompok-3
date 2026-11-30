<?php

namespace Tests\Feature;

use App\Models\Station;
use App\Models\StationReview;
use App\Models\User;
use App\Models\UserFavorite;
use App\Models\UserVehicle;
use App\Models\VehicleMaster;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class FinalizationFeaturesTest extends TestCase
{
    use RefreshDatabase;

    private function createSampleStation(string $name = 'PLN SPKLU Uji Rating'): Station
    {
        $station = Station::create([
            'name' => $name,
            'operator_type' => 'government',
            'address' => 'Jl. Sudirman No. 10, Jakarta',
            'latitude' => -6.2088,
            'longitude' => 106.8456,
            'operating_hours' => '24 Jam',
            'price_per_kwh' => 2466,
            'require_app_name' => 'PLN Mobile',
            'current_status' => 'normal',
            'source' => 'manual',
        ]);

        $station->connectors()->create([
            'connector_type' => 'CCS2',
            'power_kw' => 50,
            'charging_speed_category' => 'ultra',
            'current_type' => 'DC',
            'available_connectors' => 2,
            'total_connectors' => 2,
        ]);

        return $station;
    }

    /**
     * @return array<int, VehicleMaster>
     */
    private function createMasterVehicles(): array
    {
        return [
            VehicleMaster::create([
                'category' => 'Mobil Listrik',
                'brand' => 'Hyundai',
                'model' => 'Ioniq 5',
                'default_connector_type' => 'CCS2',
                'battery_capacity_kwh' => 72.6,
            ]),
            VehicleMaster::create([
                'category' => 'Mobil Listrik',
                'brand' => 'Wuling',
                'model' => 'Air EV Long Range',
                'default_connector_type' => 'AC Type 2',
                'battery_capacity_kwh' => 26.7,
            ]),
            VehicleMaster::create([
                'category' => 'Mobil Listrik',
                'brand' => 'BYD',
                'model' => 'Atto 3',
                'default_connector_type' => 'CCS2',
                'battery_capacity_kwh' => 60.48,
            ]),
        ];
    }

    public function test_authenticated_user_can_create_update_and_delete_station_rating_and_review(): void
    {
        $this->withoutVite();

        $user = User::factory()->create(['nama' => 'Pengulas Pertama']);
        $otherUser = User::factory()->create(['nama' => 'Pengulas Kedua']);
        $station = $this->createSampleStation();

        // Guest cannot submit rating via web or API
        $this->post(route('stations.reviews.store', $station->id_stations), [
            'rating' => 5,
            'comment' => 'Tamu',
        ])->assertRedirect(route('login'));

        $this->postJson(route('api.stations.reviews.store', $station->id_stations), [
            'rating' => 5,
            'comment' => 'Tamu',
        ])->assertStatus(401);

        // Authenticated user submits 5-star review
        $storeResponse = $this->actingAs($user)->post(route('stations.reviews.store', $station->id_stations), [
            'rating' => 5,
            'comment' => 'Kanopi teduh, pengisian cepat dan bersih.',
        ]);

        $storeResponse->assertRedirect(route('stations.show', $station->id_stations).'#tab-ulasan');
        $this->assertDatabaseHas('station_reviews', [
            'id_stations' => $station->id_stations,
            'id_user' => $user->id_user,
            'rating' => 5,
            'comment' => 'Kanopi teduh, pengisian cepat dan bersih.',
        ]);

        // Second user submits 3-star review -> average becomes 4.0 (2 reviews)
        $this->actingAs($otherUser)->postJson(route('api.stations.reviews.store', $station->id_stations), [
            'rating' => 3,
            'comment' => 'Cukup ramai di sore hari.',
        ])->assertStatus(201)
            ->assertJsonPath('data.rating_average', 4)
            ->assertJsonPath('data.reviews_count', 2);

        $detailResponse = $this->actingAs($user)->get(route('stations.show', $station->id_stations));
        $detailResponse->assertOk()
            ->assertSee('4.0 (2)')
            ->assertSee('Kanopi teduh, pengisian cepat dan bersih.')
            ->assertSee('Ulasan Anda');

        // Other user cannot edit or delete user's review
        $firstReview = StationReview::where('id_user', $user->id_user)->firstOrFail();
        $this->actingAs($otherUser)
            ->putJson(route('stations.reviews.update', [$station->id_stations, $firstReview->id_station_review]), [
                'rating' => 1,
                'comment' => 'Hacked',
            ])
            ->assertStatus(403);

        // Owner updates review to 4 stars -> average becomes 3.5
        $this->actingAs($user)
            ->put(route('stations.reviews.update', [$station->id_stations, $firstReview->id_station_review]), [
                'rating' => 4,
                'comment' => 'Diperbarui: fasilitas sangat memadai.',
            ])
            ->assertRedirect(route('stations.show', $station->id_stations).'#tab-ulasan');

        $this->assertDatabaseHas('station_reviews', [
            'id_station_review' => $firstReview->id_station_review,
            'rating' => 4,
            'comment' => 'Diperbarui: fasilitas sangat memadai.',
        ]);

        // Owner deletes review
        $this->actingAs($user)
            ->delete(route('stations.reviews.destroy', [$station->id_stations, $firstReview->id_station_review]))
            ->assertRedirect(route('stations.show', $station->id_stations).'#tab-ulasan');

        $this->assertDatabaseMissing('station_reviews', [
            'id_station_review' => $firstReview->id_station_review,
        ]);
    }

    public function test_authenticated_user_can_toggle_favorites_and_see_them_in_profile(): void
    {
        $this->withoutVite();

        $user = User::factory()->create(['nama' => 'Penggemar SPKLU']);
        $station = $this->createSampleStation('PLN SPKLU Favorit Uji');

        // Guest gets 401 JSON when toggling favorite
        $this->postJson(route('stations.favorite', $station->id_stations))
            ->assertStatus(401);

        // Authenticated user adds favorite
        $addFav = $this->actingAs($user)->postJson(route('stations.favorite', $station->id_stations));
        $addFav->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.is_favorited', true);

        $this->assertDatabaseHas('user_favorites', [
            'id_user' => $user->id_user,
            'id_stations' => $station->id_stations,
        ]);

        // Profile page shows the favorited station
        $this->actingAs($user)
            ->get(route('profile.index'))
            ->assertOk()
            ->assertSee('PLN SPKLU Favorit Uji')
            ->assertSee('Stasiun Favorit Saya');

        // Detail page reflects favorited state
        $this->actingAs($user)
            ->get(route('stations.show', $station->id_stations))
            ->assertOk()
            ->assertSee('data-is-favorited="1"', false);

        // Toggling again removes favorite
        $removeFav = $this->actingAs($user)->postJson(route('stations.favorite', $station->id_stations));
        $removeFav->assertOk()
            ->assertJsonPath('data.is_favorited', false);

        $this->assertDatabaseMissing('user_favorites', [
            'id_user' => $user->id_user,
            'id_stations' => $station->id_stations,
        ]);
    }

    public function test_user_profile_requires_auth_and_allows_updating_account_and_selecting_multiple_vehicles(): void
    {
        $this->withoutVite();

        $this->get(route('profile.index'))->assertRedirect(route('login'));

        $vehicles = $this->createMasterVehicles();
        $userA = User::factory()->create([
            'nama' => 'User Pertama',
            'email' => 'user.a@casin.id',
        ]);
        $userB = User::factory()->create([
            'nama' => 'User Kedua',
            'email' => 'user.b@casin.id',
        ]);

        // User A visits profile and updates name, phone, and password
        $this->actingAs($userA)
            ->patch(route('profile.update'), [
                'name' => 'User Pertama Baru',
                'phone' => '+6281234567890',
                'password' => 'newsecret123',
                'password_confirmation' => 'newsecret123',
            ])
            ->assertRedirect(route('profile.index'));

        $userA->refresh();
        $this->assertSame('User Pertama Baru', $userA->nama);
        $this->assertSame('+6281234567890', $userA->phone);
        $this->assertTrue(Hash::check('newsecret123', $userA->password));

        // User A selects and adds 2 vehicles at once in Profile
        $this->actingAs($userA)
            ->post(route('profile.vehicles.store'), [
                'vehicle_ids' => [
                    (string) $vehicles[0]->id_vehicle_masters,
                    (string) $vehicles[1]->id_vehicle_masters,
                ],
                'activate_selected' => '1',
            ])
            ->assertRedirect(route('profile.index').'#kendaraan');

        $this->assertDatabaseCount('user_vehicle', 2);
        $this->assertSame(2, UserVehicle::where('id_user', $userA->id_user)->where('is_active', true)->count());

        // User A selects 3rd vehicle too and activates specific subset (1 or more)
        $this->actingAs($userA)
            ->post(route('profile.vehicles.store'), [
                'vehicle_ids' => [
                    (string) $vehicles[2]->id_vehicle_masters,
                ],
            ])
            ->assertRedirect(route('profile.index').'#kendaraan');

        $userAVehicles = UserVehicle::where('id_user', $userA->id_user)->orderBy('id_user_vehicle')->get();
        $this->assertCount(3, $userAVehicles);

        // User A selects 2 vehicles as active (Ioniq 5 + Air EV)
        $this->actingAs($userA)
            ->post(route('profile.vehicles.activate'), [
                'active_vehicle_ids' => [
                    (string) $userAVehicles[0]->id_user_vehicle,
                    (string) $userAVehicles[1]->id_user_vehicle,
                ],
            ])
            ->assertRedirect(route('profile.index').'#kendaraan');

        $this->assertTrue((bool) $userAVehicles[0]->fresh()->is_active);
        $this->assertTrue((bool) $userAVehicles[1]->fresh()->is_active);
        $this->assertFalse((bool) $userAVehicles[2]->fresh()->is_active);

        // Home page renders User A's 2 active vehicles from DB
        $this->actingAs($userA)
            ->get(route('home'))
            ->assertOk()
            ->assertSee('2 Kendaraan Aktif')
            ->assertSee('Konektor CCS2, AC Type 2');

        // User B has isolated empty garage (does NOT see User A's vehicles)
        $this->actingAs($userB)
            ->get(route('profile.index'))
            ->assertOk()
            ->assertSee('Belum ada kendaraan tersimpan di akun Anda.');

        $this->actingAs($userB)
            ->get(route('home'))
            ->assertOk()
            ->assertSee('Merek Kendaraan')
            ->assertDontSee('2 Kendaraan Aktif');

        // User A deletes one vehicle from profile
        $this->actingAs($userA)
            ->delete(route('profile.vehicles.destroy', (string) $userAVehicles[2]->id_user_vehicle))
            ->assertRedirect(route('profile.index').'#kendaraan');

        $this->assertDatabaseMissing('user_vehicle', [
            'id_user_vehicle' => $userAVehicles[2]->id_user_vehicle,
        ]);
    }

    public function test_user_can_select_multiple_vehicles_via_kendaraanku_and_sanctum_api(): void
    {
        $vehicles = $this->createMasterVehicles();
        $user = User::factory()->create();
        $token = $user->createToken('test_profile_api')->plainTextToken;

        $addResp = $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson(route('api.user.vehicles.store'), [
                'vehicle_ids' => [
                    (string) $vehicles[0]->id_vehicle_masters,
                    (string) $vehicles[1]->id_vehicle_masters,
                ],
            ]);

        $addResp->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.added', 2);

        $uvList = $addResp->json('data.user_vehicles');
        $this->assertCount(2, $uvList);

        $syncResp = $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson(route('api.user.vehicles.activate'), [
                'active_vehicle_ids' => [
                    $uvList[0]['user_vehicle_id'],
                    $uvList[1]['user_vehicle_id'],
                ],
            ]);

        $syncResp->assertOk()
            ->assertJsonPath('data.user_vehicles.0.is_active', true)
            ->assertJsonPath('data.user_vehicles.1.is_active', true);

        // Also works via web /kendaraanku/active-selection
        $this->actingAs($user)
            ->postJson(route('vehicles.sync-active'), [
                'active_vehicle_ids' => [$uvList[1]['user_vehicle_id']],
            ])
            ->assertOk()
            ->assertJsonPath('data.user_vehicles.0.is_active', false)
            ->assertJsonPath('data.user_vehicles.1.is_active', true);
    }

    public function test_forgot_and_reset_password_pages_and_flow_work(): void
    {
        $this->withoutVite();

        $user = User::factory()->create([
            'email' => 'reset.user@casin.id',
            'password' => 'oldpassword123',
        ]);

        $this->get(route('password.request'))
            ->assertOk()
            ->assertSee('Lupa Kata Sandi');

        $this->post(route('password.email'), [
            'email' => 'reset.user@casin.id',
        ])->assertSessionHas('status');

        $token = Password::createToken($user);

        $this->get(route('password.reset', ['token' => $token, 'email' => 'reset.user@casin.id']))
            ->assertOk()
            ->assertSee('Atur Ulang Kata Sandi');

        $this->post(route('password.update'), [
            'token' => $token,
            'email' => 'reset.user@casin.id',
            'password' => 'brandnewpass123',
            'password_confirmation' => 'brandnewpass123',
        ])->assertRedirect(route('login'));

        $this->assertTrue(Hash::check('brandnewpass123', $user->fresh()->password));
    }

    public function test_station_detail_displays_community_report_timestamps(): void
    {
        $this->withoutVite();
        $station = $this->createSampleStation('PLN SPKLU Timestamp Uji');

        $this->post(route('stations.report', $station->id_stations), [
            'status' => 'busy',
            'notes' => 'Antrean 3 kendaraan sedang menunggu',
        ])->assertRedirect(route('stations.show', $station->id_stations));

        $this->get(route('stations.show', $station->id_stations))
            ->assertOk()
            ->assertSee('Laporan Kondisi Terakhir')
            ->assertSee('Antrean 3 kendaraan sedang menunggu')
            ->assertSee('Riwayat Laporan Kondisi Komunitas');
    }
}
