<?php

namespace App\Services;

use App\Models\LoyaltySetting;
use App\Models\MembershipTier;
use App\Models\Order;
use App\Models\PointTransaction;
use App\Models\TierBenefit;
use App\Models\User;
use App\Models\UserVoucher;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Throwable;

class LoyaltyService
{
    public function __construct(protected FcmService $fcm) {}

    public function settings(): LoyaltySetting
    {
        return LoyaltySetting::current();
    }

    /**
     * Points for a priced order: each unit earns its menu's points_per_item
     * (admin override, else 1 when the normal price >= min_item_price).
     * Discounts, promo codes and tier discounts don't reduce points.
     *
     * @param  array<int, array{menu:\App\Models\Menu, quantity:int}>  $breakdown
     */
    public function pointsFor(array $breakdown): int
    {
        if (! $this->settings()->is_enabled) {
            return 0;
        }

        $points = 0;
        foreach ($breakdown as $line) {
            $points += $line['menu']->points_per_item * $line['quantity'];
        }

        return $points;
    }

    public function isEligibleOrder(Order $order, ?User $user = null): bool
    {
        $user ??= $order->user;

        return $order->order_type === 'preorder' && $user !== null && $user->isCustomer();
    }

    /**
     * Tier yang berlaku untuk potongan pesanan: hanya customer, pesanan aplikasi, program aktif.
     */
    public function tierForOrder(User $user, string $orderType): ?MembershipTier
    {
        if ($orderType !== 'preorder' || ! $user->isCustomer() || ! $this->settings()->is_enabled) {
            return null;
        }

        return $this->settings()->tierFor((int) $user->lifetime_points);
    }

    public function summary(User $user): array
    {
        $settings = $this->settings();
        $points = (int) $user->lifetime_points;
        $tier = $settings->tierFor($points);
        $next = $settings->nextTierFor($points);

        $benefits = TierBenefit::where('is_active', true)->orderBy('id')->get()->groupBy('membership_tier_id');

        return [
            'enabled' => $settings->is_enabled,
            'points' => $points,
            'tier' => $tier?->name ?? $settings->noTierLabel(),
            'has_tier' => $tier !== null,
            'discount_percent' => (float) ($tier?->discount_percent ?? 0),
            'next_tier' => $next?->name,
            'next_tier_at' => $next?->min_points,
            'points_to_next_tier' => $next ? max(0, $next->min_points - $points) : 0,
            'min_item_price' => $settings->min_item_price,
            'yearly_reset' => $settings->yearly_reset_enabled,
            'points_reset_at' => $settings->yearly_reset_enabled
                ? now()->addYear()->startOfYear()->toDateString()
                : null,
            'tiers' => $settings::tiers()->map(fn(MembershipTier $t) => [
                'id' => $t->id,
                'name' => $t->name,
                'threshold' => $t->min_points,
                'discount_percent' => (float) $t->discount_percent,
                'benefits' => $benefits->get($t->id, collect())
                    ->map(fn(TierBenefit $b) => $b->only(['id', 'title', 'description']))
                    ->values()
                    ->all(),
            ])->values()->all(),
        ];
    }

    /**
     * Award points when an order is completed. Idempotent via points_awarded_at.
     */
    public function awardForOrder(Order $order): void
    {
        if (! $this->settings()->is_enabled) {
            return;
        }

        $result = DB::transaction(function () use ($order) {
            $locked = Order::whereKey($order->id)->lockForUpdate()->first();
            if (! $locked || $locked->points_awarded_at !== null || $locked->status !== 'completed') {
                return null;
            }

            $user = User::whereKey($locked->user_id)->lockForUpdate()->first();
            $points = (int) $locked->points_base;
            if (! $this->isEligibleOrder($locked, $user) || $points <= 0) {
                $locked->forceFill(['points_awarded_at' => now()])->saveQuietly();

                return null;
            }

            $oldTier = $this->settings()->tierFor((int) $user->lifetime_points);

            $locked->forceFill(['points_earned' => $points, 'points_awarded_at' => now()])->saveQuietly();

            $user->lifetime_points += $points;
            $user->points_balance = $user->lifetime_points;
            $user->save();

            PointTransaction::create([
                'user_id' => $user->id,
                'type' => 'earn',
                'points' => $points,
                'balance_after' => $user->lifetime_points,
                'description' => "Pesanan #{$locked->id} selesai",
                'order_id' => $locked->id,
            ]);

            return [$user, $points, $oldTier];
        });

        if (! $result) {
            return;
        }

        [$user, $points, $oldTier] = $result;
        $order->points_earned = $points;

        try {
            $this->fcm->sendToUser(
                $user->id,
                'Poin Bertambah',
                "Kamu mendapat +{$points} poin dari pesanan #{$order->id}. Total: {$user->lifetime_points} poin",
                ['type' => 'points_earned', 'order_id' => (string) $order->id, 'points' => (string) $points],
                'points_earned'
            );
        } catch (Throwable $e) {
            Log::warning('Loyalty notification failed', ['error' => $e->getMessage()]);
        }

        $this->notifyTierUp($user, $oldTier);
    }

    /**
     * Tier mengikuti poin, jadi naik sendiri begitu threshold tercapai; ini hanya memberi tahu customer.
     */
    private function notifyTierUp(User $user, ?MembershipTier $oldTier): void
    {
        $newTier = $this->settings()->tierFor((int) $user->lifetime_points);
        if (! $newTier || ($oldTier && $newTier->min_points <= $oldTier->min_points)) {
            return;
        }

        try {
            $this->fcm->sendToUser(
                $user->id,
                'Naik Level Membership',
                'Selamat! Kamu sekarang member ' . $newTier->name,
                ['type' => 'tier_up', 'tier' => $newTier->name],
                'tier_up'
            );
        } catch (Throwable $e) {
            Log::warning('Loyalty notification failed', ['error' => $e->getMessage()]);
        }
    }

    /**
     * Penyesuaian manual admin. Plus menambah poin, minus mengurangi (tidak di bawah 0); tier ikut poin.
     */
    public function adjust(User $user, int $points, string $reason, ?User $admin = null): PointTransaction
    {
        [$fresh, $transaction, $oldTier] = DB::transaction(function () use ($user, $points, $reason, $admin) {
            $user = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            if ($points === 0) {
                $this->fail('Jumlah poin tidak boleh 0', 'points');
            }

            $oldTier = $this->settings()->tierFor((int) $user->lifetime_points);
            $applied = max($points, -(int) $user->lifetime_points);

            $user->lifetime_points += $applied;
            $user->points_balance = $user->lifetime_points;
            $user->save();

            return [$user, PointTransaction::create([
                'user_id' => $user->id,
                'type' => 'adjust',
                'points' => $applied,
                'balance_after' => $user->lifetime_points,
                'description' => $reason,
                'created_by' => $admin?->id,
            ]), $oldTier];
        });

        $this->notifyTierUp($fresh, $oldTier);

        return $transaction;
    }

    /**
     * Tarik kembali poin pesanan yang sudah diberikan, dipakai saat admin mengubah
     * pesanan Completed ke status lain. Pesanan bisa mendapat poin lagi kalau
     * nanti di-Completed-kan ulang. Poin customer tidak turun di bawah 0.
     */
    public function revokeForOrder(Order $order, ?User $admin = null): void
    {
        DB::transaction(function () use ($order, $admin) {
            $locked = Order::whereKey($order->id)->lockForUpdate()->first();
            if (! $locked || $locked->points_awarded_at === null) {
                return;
            }

            $points = (int) $locked->points_earned;
            $user = $locked->user_id ? User::whereKey($locked->user_id)->lockForUpdate()->first() : null;

            if ($points > 0 && $user) {
                $applied = min($points, (int) $user->lifetime_points);
                $user->lifetime_points -= $applied;
                $user->points_balance = $user->lifetime_points;
                $user->save();

                PointTransaction::create([
                    'user_id' => $user->id,
                    'type' => 'adjust',
                    'points' => -$applied,
                    'balance_after' => $user->lifetime_points,
                    'description' => "Koreksi: pesanan #{$locked->id} tidak jadi selesai",
                    'order_id' => $locked->id,
                    'created_by' => $admin?->id,
                ]);
            }

            $locked->forceFill(['points_earned' => 0, 'points_awarded_at' => null])->saveQuietly();
            $order->forceFill(['points_earned' => 0, 'points_awarded_at' => null]);
        });
    }

    /**
     * Reset poin semua customer ke 0 sekali per tahun (dipanggil scheduler tiap hari, jalan sekali per tahun).
     * Mengembalikan jumlah member yang direset, atau null jika tidak dijalankan.
     */
    public function resetYearly(?int $year = null, bool $force = false): ?int
    {
        $year ??= (int) now()->year;
        $settings = $this->settings();

        if (! $force && (! $settings->yearly_reset_enabled || (int) $settings->last_reset_year >= $year)) {
            return null;
        }

        return DB::transaction(function () use ($year) {
            $setting = LoyaltySetting::query()->lockForUpdate()->first();
            $count = 0;

            User::where('role', 'customer')
                ->where('lifetime_points', '>', 0)
                ->lockForUpdate()
                ->orderBy('id')
                ->each(function (User $user) use ($year, &$count) {
                    $before = (int) $user->lifetime_points;
                    $user->forceFill(['lifetime_points' => 0, 'points_balance' => 0])->save();

                    PointTransaction::create([
                        'user_id' => $user->id,
                        'type' => 'reset',
                        'points' => -$before,
                        'balance_after' => 0,
                        'description' => "Reset poin tahunan {$year}",
                    ]);
                    $count++;
                });

            $setting?->update(['last_reset_year' => $year]);

            return $count;
        });
    }

    /**
     * Pesanan lama (sebelum fitur voucher dihapus) masih bisa membawa voucher:
     * kembalikan saat pesanan dibatalkan. No-op untuk pesanan baru.
     */
    public function releaseVoucherForOrder(Order $order): void
    {
        if (! $order->user_voucher_id) {
            return;
        }

        UserVoucher::whereKey($order->user_voucher_id)
            ->where('status', 'used')
            ->where('order_id', $order->id)
            ->update([
                'status' => 'available',
                'used_at' => null,
                'order_id' => null,
            ]);
    }

    private function fail(string $message, string $field = 'points'): never
    {
        throw ValidationException::withMessages([$field => [$message]]);
    }
}
