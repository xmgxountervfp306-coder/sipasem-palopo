<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PriceReport extends Model
{
    protected $fillable = [
        'user_id', 'store_stock_id', 'reported_price', 'is_stock_available', 'notes', 'status'
    ];

    protected $casts = [
        'is_stock_available' => 'boolean',
    ];

    public function reporter()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function storeStock()
    {
        return $this->belongsTo(StoreStock::class);
    }
}