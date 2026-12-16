<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\Models\Concerns\HasActivity;
use Spatie\Activitylog\Support\LogOptions;

class ProductTransfer extends Model
{
    use HasActivity;
    use HasFactory;
    use SoftDeletes;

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
        'payment_status',
        'transaction_date',
        'status',
        'confirmed_by',
        'confirmed_at',
        'cancelled_by',
        'cancelled_at',
        'deleted_by',
    ];

    protected $casts = [
        'transaction_date' => 'date',
        'confirmed_at' => 'datetime',
        'cancelled_at' => 'datetime',
    ];

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logFillable()
            ->logOnlyDirty()
            ->dontLogEmptyChanges();
    }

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

    public function pendingPayment()
    {
        return $this->hasOne(PendingPayment::class, 'product_transfer_id');
    }

    public function expenses()
    {
        return $this->hasMany(Expense::class, 'product_transfer_id');
    }

    public function confirmedBy()
    {
        return $this->belongsTo(User::class, 'confirmed_by');
    }

    public function cancelledBy()
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    public function deletedBy()
    {
        return $this->belongsTo(User::class, 'deleted_by');
    }
}
