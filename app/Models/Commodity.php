<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Commodity extends Model
{
    protected $fillable = ['category_id', 'name', 'unit', 'het_price'];

    public function category()
    {
        return $this->belongsTo(Category::class);
    }

    public function storeStocks()
    {
        return $this->hasMany(StoreStock::class);
    }
}