<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ProductVariantSize extends Model
{
    use HasFactory;

    protected $fillable = [
        'product_variant_id',
        'size',
        'price',
    ];

    public function variant()
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id');
    }

    public function inventory()
    {
        return $this->hasMany(Inventory::class);
    }
}
