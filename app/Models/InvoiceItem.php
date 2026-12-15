<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class InvoiceItem extends Model
{
    use HasFactory;

    protected $fillable = [
        'invoice_id',
        'product_id',
        'product_variant_id',
        'product_variant_size_id',
        'qty',
        'unit',
        'price',
        'catalog_price',
        'cost_price',
        'subtotal',
        'notes',
        'product_transfer_item_id',
    ];

    protected $casts = [
        'price' => 'decimal:2',
        'catalog_price' => 'decimal:2',
        'cost_price' => 'decimal:2',
        'subtotal' => 'decimal:2',
    ];

    // Relationships
    public function invoice()
    {
        return $this->belongsTo(Invoice::class);
    }

    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    public function productVariant()
    {
        return $this->belongsTo(ProductVariant::class);
    }

    public function productVariantSize()
    {
        return $this->belongsTo(ProductVariantSize::class);
    }

    public function productTransferItem()
    {
        return $this->belongsTo(ProductTransferItem::class);
    }
}
