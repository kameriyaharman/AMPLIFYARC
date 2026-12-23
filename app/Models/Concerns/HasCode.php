<?php

namespace App\Models\Concerns;

/** Gives each record a readable unique ID such as AAT-P-1001, derived from its database id. */
trait HasCode
{
    protected static function bootHasCode(): void
    {
        static::created(function ($model) {
            $model->forceFill(['code' => static::CODE_PREFIX.'-'.(1000 + $model->id)])->saveQuietly();
        });
    }
}
