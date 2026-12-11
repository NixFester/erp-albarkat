<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ProductTransfer extends Model
{
    use HasFactory;
    protected $fillable = [
        'type',
        'transnumber',
        'destination_type',
        'from_store_id',
        'to_store_id',
        'user_id',
        'customer_name',
        'customer_phone',
        'customer_address',
        'supplier_name',
    ];

    public function items()
    {
        return $this->hasMany(ProductTransferItem::class);
    }

    public function payments()
    {
        return $this->hasMany(ProductTransferPayment::class);
    }
    public function fromStore()
    {
        return $this->belongsTo(Store::class, 'from_store_id');
    }
    public function toStore()
    {
        return $this->belongsTo(Store::class, 'to_store_id');
    }
    public function user()
    {
        return $this->belongsTo(User::class);
    }
    
    public function invoice()
    {
        return $this->hasOne(Invoice::class);
    }
}
