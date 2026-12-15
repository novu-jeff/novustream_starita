<?php

namespace App\Models\Concerns;

use App\Services\DecimalColumnSync;

trait SyncsDecimalColumns
{
    public static function bootSyncsDecimalColumns(): void
    {
        static::saving(function ($model) {
            DecimalColumnSync::apply($model);
        });
    }

    /**
     * @return array<string, string> source string column => shadow decimal column
     */
    abstract public function decimalColumnMap(): array;
}
