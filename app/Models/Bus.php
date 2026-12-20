<?php

namespace App\Models;
use Illuminate\Database\Eloquent\Factories\HasFactory;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Bus extends Model
{
    use HasFactory;
    protected $table = 'buses';

    public const UPDATED_AT = null;

    protected $fillable = [
        'bus_number',
        'bus_name',
        'capacity',
        'bus_type',
        'status',
    ];

    public function trips(): HasMany
    {
        return $this->hasMany(Trip::class);
    }
}
