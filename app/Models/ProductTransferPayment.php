<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ProductTransferPayment extends Model
{
    use HasFactory;

    protected $fillable = [
        'product_transfer_id',
        'link',
    ];

    public function productTransfer()
    {
        return $this->belongsTo(ProductTransfer::class);
    }
}
