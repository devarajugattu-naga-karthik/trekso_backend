<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RouteStop extends Model
{
    protected $table = 'route_stops';

    public $timestamps = false;

    protected $fillable = [
        'route_id',
        'stop_id',
        'stop_order',
        'pickup_available',
        'drop_available',
        'arrival_time',
    ];

    protected function casts(): array
    {
        return [
            'pickup_available' => 'boolean',
            'drop_available' => 'boolean',
        ];
    }

    public function route(): BelongsTo
    {
        return $this->belongsTo(Route::class);
    }

    public function stop(): BelongsTo
    {
        return $this->belongsTo(Stop::class);
    }
}
