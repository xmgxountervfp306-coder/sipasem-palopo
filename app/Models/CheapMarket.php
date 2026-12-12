<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CheapMarket extends Model
{
    protected $fillable = [
        'created_by', 'title', 'location_name', 'address',
        'latitude', 'longitude', 'event_date', 'operational_hours',
        'description', 'status'
    ];

    protected $casts = [
        'latitude' => 'float',
        'longitude' => 'float',
    ];

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}