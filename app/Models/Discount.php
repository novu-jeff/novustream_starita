<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;

class Discount extends Model
{
    protected $table = 'discount';

    protected $fillable = [
        'account_no',
        'id_no',
        'discount_type_id',
        'effective_date',
        'expired_date',
    ];

    public function paymentDiscount()
    {
        return $this->belongsTo(PaymentDiscount::class, 'discount_type_id');
    }
    public function type()
    {
        return $this->belongsTo(DiscountType::class, 'discount_type_id');
    }

    public static function isActiveOn(mixed $effectiveDate, mixed $expiredDate, mixed $readingDate): bool
    {
        $readingDate = Carbon::parse($readingDate)->startOfDay();

        return (!$effectiveDate || $readingDate->gte(Carbon::parse($effectiveDate)->startOfDay()))
            && (!$expiredDate || $readingDate->lte(Carbon::parse($expiredDate)->startOfDay()));
    }

}

