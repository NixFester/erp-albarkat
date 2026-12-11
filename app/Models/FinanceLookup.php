<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class FinanceLookup extends Model
{
    use HasFactory;

    protected $fillable = [
        'type', // expense | utang | piutang
        'name',
    ];
}
