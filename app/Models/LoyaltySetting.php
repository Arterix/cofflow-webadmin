<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

class LoyaltySetting extends Model
{
    protected $fillable = [
        'is_enabled',
        'min_item_price',
        'no_tier_label',
        'yearly_reset_enabled',
        'last_reset_year',
    ];

    protected function casts(): array
    {
        return [
            'is_enabled' => 'boolean',
            'min_item_price' => 'integer',
            'yearly_reset_enabled' => 'boolean',
            'last_reset_year' => 'integer',
        ];
    }

    /** Cached in the container per request; Menu::points_per_item reads this for every menu in a listing. */
    public static function current(): self
    {
        if (! app()->bound(self::class)) {
            app()->instance(self::class, static::query()->first() ?? static::create([])->refresh());
        }

        return app(self::class);
    }

    protected static function booted(): void
    {
        static::saved(fn() => app()->forgetInstance(self::class));
    }

    /**
     * Semua tier buatan admin, urut dari minimal poin terkecil. Di-cache per request.
     *
     * @return Collection<int, MembershipTier>
     */
    public static function tiers(): Collection
    {
        if (! app()->bound('loyalty.tiers')) {
            app()->instance('loyalty.tiers', MembershipTier::orderBy('min_points')->get());
        }

        return app('loyalty.tiers');
    }

    /** Tier tertinggi yang minimal poinnya sudah tercapai, atau null (tanpa tier). */
    public function tierFor(int $points): ?MembershipTier
    {
        return static::tiers()->filter(fn(MembershipTier $t) => $points >= $t->min_points)->last();
    }

    /** Tier berikutnya di atas poin sekarang, atau null jika sudah tier tertinggi. */
    public function nextTierFor(int $points): ?MembershipTier
    {
        return static::tiers()->first(fn(MembershipTier $t) => $t->min_points > $points);
    }

    public function tierNameFor(int $points): string
    {
        return $this->tierFor($points)?->name ?? $this->noTierLabel();
    }

    public function discountFor(int $points): float
    {
        return (float) ($this->tierFor($points)?->discount_percent ?? 0);
    }

    public function noTierLabel(): string
    {
        return $this->no_tier_label ?: 'Tierless';
    }
}
