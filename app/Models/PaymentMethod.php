<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PaymentMethod extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'description',
        'is_active',
    ];

    // Relationships
    public function payments()
    {
        return $this->hasMany(InvoicePayment::class);
    }

    /**
     * Determine whether a payment method name represents a cash payment.
     */
    public static function isCashName(?string $name): bool
    {
        $normalized = strtolower(trim((string) $name));
        if ($normalized === '') {
            return false;
        }

        return $normalized === 'cash'
            || str_contains($normalized, 'tunai')
            || str_contains($normalized, 'cash');
    }

    /**
     * Determine whether this payment method is cash.
     */
    public function isCash(): bool
    {
        return static::isCashName($this->name);
    }

    /**
     * Determine whether the given payment method ID refers to an existing non-cash method.
     */
    public static function isNonCashId(mixed $paymentMethodId): bool
    {
        if (blank($paymentMethodId)) {
            return false;
        }

        $method = static::find((int) $paymentMethodId);
        if (! $method) {
            return false;
        }

        return ! $method->isCash();
    }
}
