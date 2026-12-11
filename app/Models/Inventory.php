<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Inventory extends Model
{
    use HasFactory;

    protected $fillable = ['store_id', 'product_variant_size_id', 'qty'];

    public function store()
    {
        return $this->belongsTo(Store::class);
    }

    public function productVariantSize()
    {
        return $this->belongsTo(ProductVariantSize::class);
    }
}
