<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Venue extends Model
{
    use HasFactory, HasPublicId;

    public const DEFAULT_TIMEZONE = 'Asia/Kolkata';

    protected $fillable = ['name', 'city', 'address', 'open_time', 'close_time', 'timezone', 'is_active'];

    protected $attributes = [
        'timezone' => self::DEFAULT_TIMEZONE,
        'is_active' => true,
    ];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function courts(): HasMany
    {
        return $this->hasMany(Court::class);
    }
}
