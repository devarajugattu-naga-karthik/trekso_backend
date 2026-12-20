<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BoardingRecord extends Model
{
    protected $table = 'boarding_records';

    public const UPDATED_AT = null;

    protected $fillable = [
        'booking_id',
        'boarded_at',
        'dropped_at',
        'boarding_stop_id',
        'drop_stop_id',
        'recorded_by',
        'status',
    ];

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    public function boardingStop(): BelongsTo
    {
        return $this->belongsTo(Stop::class, 'boarding_stop_id');
    }

    public function dropStop(): BelongsTo
    {
        return $this->belongsTo(Stop::class, 'drop_stop_id');
    }

    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
