<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MembershipTier extends Model
{
    protected $fillable = ['name', 'min_points', 'discount_percent'];

    protected function casts(): array
    {
        return [
            'min_points' => 'integer',
            'discount_percent' => 'float',
        ];
    }

    protected static function booted(): void
    {
        // Daftar tier di-cache per request oleh LoyaltySetting::tiers().
        $forget = fn() => app()->forgetInstance('loyalty.tiers');
        static::saved($forget);
        static::deleted($forget);
    }

    public function benefits(): HasMany
    {
        return $this->hasMany(TierBenefit::class);
    }
}
