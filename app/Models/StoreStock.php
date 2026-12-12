<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StoreStock extends Model
{
    protected $fillable = [
        'store_id', 'commodity_id', 'price', 'stock_qty',
        'validation_status', 'validated_by', 'validated_at'
    ];

    protected $casts = [
        'validated_at' => 'datetime',
    ];

    public function store()
    {
        return $this->belongsTo(Store::class);
    }

    public function commodity()
    {
        return $this->belongsTo(Commodity::class);
    }

    public function validator()
    {
        return $this->belongsTo(User::class, 'validated_by');
    }

    public function reports()
    {
        return $this->hasMany(PriceReport::class);
    }
}