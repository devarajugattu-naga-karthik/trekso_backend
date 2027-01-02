<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Booking extends Model
{
    protected $table = 'bookings';

    public const UPDATED_AT = null;

    public const STATUS_CONFIRMED = 'Confirmed';
    public const STATUS_CANCELLED = 'Cancelled';

    protected $fillable = [
        'employee_id',
        'trip_id',
        'pickup_stop_id',
        'drop_stop_id',
        'booking_date',
        'status',
    ];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function trip(): BelongsTo
    {
        return $this->belongsTo(Trip::class);
    }

    public function pickupStop(): BelongsTo
    {
        return $this->belongsTo(Stop::class, 'pickup_stop_id');
    }

    public function dropStop(): BelongsTo
    {
        return $this->belongsTo(Stop::class, 'drop_stop_id');
    }

    public function boardingRecord(): HasOne
    {
        return $this->hasOne(BoardingRecord::class);
    }

    public function scopeConfirmed(Builder $query): Builder
    {
        return $query->whereRaw('LOWER(status) = ?', ['confirmed']);
    }
}
