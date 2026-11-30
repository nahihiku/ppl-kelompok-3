<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserFavorite extends Model
{
    use HasFactory;

    protected $table = 'user_favorites';

    protected $primaryKey = 'id_user_favorites';

    protected $fillable = [
        'id_user',
        'id_stations',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'id_user', 'id_user');
    }

    public function station(): BelongsTo
    {
        return $this->belongsTo(Station::class, 'id_stations', 'id_stations');
    }
}
