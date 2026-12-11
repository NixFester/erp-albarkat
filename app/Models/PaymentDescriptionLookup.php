<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PaymentDescriptionLookup extends Model
{
    use HasFactory;

    protected $table = 'payment_description_lookups';

    protected $fillable = [
        'name',
        'is_active',
        'sort_order',
    ];
}
