<?php

namespace App\Models\Concerns;

use App\Support\PublicId;
use Illuminate\Database\Eloquent\Casts\Attribute;

/** Exposes `public_id`: the encrypted id used everywhere outside the application. */
trait HasPublicId
{
    protected function publicId(): Attribute
    {
        return Attribute::get(fn () => PublicId::encode(static::class, $this->getKey()));
    }
}
