<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class InvoicePayment extends Model
{
    use HasFactory;

    protected $fillable = [
        'invoice_id',
        'payment_method_id',
        'amount',
        'reference_number',
        'notes',
        'user_id',
        'is_stored',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'is_stored' => 'boolean',
    ];

    protected static function booted()
    {
        static::saving(function ($payment) {
            $methodId = $payment->payment_method_id;
            if ($methodId) {
                $paymentMethod = \App\Models\PaymentMethod::find($methodId);
                if ($paymentMethod) {
                    $methodName = strtolower($paymentMethod->name);
                    if ($methodName !== 'cash' && !str_contains($methodName, 'tunai')) {
                        $payment->is_stored = true;
                    }
                }
            }
        });
    }

    // Relationships
    public function invoice()
    {
        return $this->belongsTo(Invoice::class);
    }

    public function paymentMethod()
    {
        return $this->belongsTo(PaymentMethod::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
