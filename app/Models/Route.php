<?php

namespace App\Models;
use Illuminate\Database\Eloquent\Factories\HasFactory;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Route extends Model
{
    use HasFactory;
    protected $table = 'routes';

    public $timestamps = false;

    protected $fillable = [
        'route_name',
        'route_code',
        'start_location',
        'end_location',
        'description',
        'estimated_duration',
        'status',
    ];

    public function routeStops(): HasMany
    {
        return $this->hasMany(RouteStop::class);
    }

    public function trips(): HasMany
    {
        return $this->hasMany(Trip::class);
    }
    public function stops()
{
    return $this->belongsToMany(
        Stop::class,
        'route_stops'
    )->withPivot([
        'stop_order',
        'pickup_available',
        'drop_available',
        'arrival_time'
    ]);
}

}
