<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserVehicle extends Model
{
    use HasFactory;

    protected $table = 'user_vehicle';

    protected $primaryKey = 'id_user_vehicle';

    protected $fillable = [
        'id_user',
        'id_vehicle_masters',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'id_user', 'id_user');
    }

    public function vehicleMaster(): BelongsTo
    {
        return $this->belongsTo(VehicleMaster::class, 'id_vehicle_masters', 'id_vehicle_masters');
    }
}
