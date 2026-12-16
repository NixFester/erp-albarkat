<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ProductTransferItem extends Model
{
    use HasFactory;
    protected $fillable = [
        'product_transfer_id',
        'product_id',
        'product_variant_id',
        'product_variant_size_id',
        'qty',
        'unit',
        'unit_price',
        'returned_qty',
    ];


    public function product()
    {
        return $this->belongsTo(Product::class);
    }
    public function productVariant()
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id');
    }
    public function productVariantSize()
    {
        return $this->belongsTo(ProductVariantSize::class, 'product_variant_size_id');
    }
    public function productTransfer()
    {
        return $this->belongsTo(ProductTransfer::class, 'product_transfer_id');
    }
}
