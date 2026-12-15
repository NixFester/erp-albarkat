<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ProductTransferPayment extends Model
{
    use HasFactory;

    protected $fillable = [
        'product_transfer_id',
        'payment_method_id',
        'amount',
        'link',
        'notes',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
    ];

    public function productTransfer()
    {
        return $this->belongsTo(ProductTransfer::class);
    }

    public function paymentMethod()
    {
        return $this->belongsTo(PaymentMethod::class);
    }
}
