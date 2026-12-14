<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Spatie\Activitylog\Models\Concerns\HasActivity;
use Spatie\Activitylog\Support\LogOptions;

class Invoice extends Model
{
    use HasActivity;
    use HasFactory;

    protected $fillable = [
        'invoice_number',
        'user_id',
        'product_transfer_id',
        'from_store_id',
        'customer_name',
        'customer_phone',
        'customer_address',
        'total_amount',
        'paid_amount',
        'payment_status',
        'notes',
        'transaction_date',
        'is_cancelled',
        'cancelled_at',
        'cancelled_by',
    ];

    protected $casts = [
        'total_amount' => 'decimal:2',
        'paid_amount' => 'decimal:2',
        'is_cancelled' => 'boolean',
        'transaction_date' => 'date',
    ];

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logFillable()
            ->logOnlyDirty()
            ->dontLogEmptyChanges();
    }

    protected $with = ['fromStore'];

    protected $appends = ['store_phone_number', 'store_address', 'store_email', 'store_fax', 'store_website'];

    // Relationships
    public function items()
    {
        return $this->hasMany(InvoiceItem::class);
    }

    public function payments()
    {
        return $this->hasMany(InvoicePayment::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function productTransfer()
    {
        return $this->belongsTo(ProductTransfer::class);
    }

    public function fromStore()
    {
        return $this->belongsTo(Store::class, 'from_store_id');
    }

    public function cancelledByUser()
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    // Calculate balance due
    public function getBalanceDueAttribute()
    {
        return $this->total_amount - $this->paid_amount;
    }

    // Update payment status
    public function updatePaymentStatus()
    {
        if ($this->paid_amount >= $this->total_amount) {
            $this->payment_status = 'paid';
        } elseif ($this->paid_amount > 0) {
            $this->payment_status = 'partial';
        } else {
            $this->payment_status = 'unpaid';
        }
        $this->save();
    }

    public function getStorePhoneNumberAttribute()
    {
        return $this->fromStore->phone_number ?? '0813-8999-6500';
    }

    public function getStoreAddressAttribute()
    {
        return $this->fromStore->address ?? 'ISTANA ALBARKAT, Jl. RS. Fatmawati Raya No.28 AA 1, Cipete Sel. Kec. Cilandak, Kota Jakarta Selatan, Daerah Khusus Ibukota Jakarta 12420';
    }

    public function getStoreEmailAttribute()
    {
        return $this->fromStore->email ?? 'al_barkat0007@yahoo.com';
    }

    public function getStoreFaxAttribute()
    {
        return $this->fromStore->fax ?? '(021) 7666 270';
    }

    public function getStoreWebsiteAttribute()
    {
        return $this->fromStore->website ?? 'www.albarkat-carpets.com';
    }
}
