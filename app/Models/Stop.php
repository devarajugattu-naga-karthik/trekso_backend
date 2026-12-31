<?php

namespace App\Models;
use Illuminate\Database\Eloquent\Factories\HasFactory;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Stop extends Model
{
    use HasFactory;
    protected $table = 'stops';

    public $timestamps = false;

    protected $fillable = [
        'stop_name',
        'address',
        'latitude',
        'longitude',
        'status',
    ];

    public function routeStops(): HasMany
    {
        return $this->hasMany(RouteStop::class);
    }

    public function pickupBookings(): HasMany
    {
        return $this->hasMany(Booking::class, 'pickup_stop_id');
    }

    public function dropBookings(): HasMany
    {
        return $this->hasMany(Booking::class, 'drop_stop_id');
    }

    public function boardingRecords(): HasMany
    {
        return $this->hasMany(BoardingRecord::class, 'boarding_stop_id');
    }

    public function dropBoardingRecords(): HasMany
    {
        return $this->hasMany(BoardingRecord::class, 'drop_stop_id');
    }

    public function routes(): BelongsToMany
    {
        return $this->belongsToMany(Route::class, 'route_stops')
            ->withPivot(['stop_order', 'pickup_available', 'drop_available', 'arrival_time']);
    }
}