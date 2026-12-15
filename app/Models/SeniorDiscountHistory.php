<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SeniorDiscountHistory extends Model
{
    protected $fillable = [
        'account_no',
        'id_no',
        'action',
        'effective_date',
        'expired_date',
        'recorded_at',
    ];

    protected $casts = [
        'recorded_at' => 'datetime',
    ];
}
