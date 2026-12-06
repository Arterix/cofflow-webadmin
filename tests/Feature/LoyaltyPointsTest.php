<?php

namespace Tests\Feature;

use App\Models\LoyaltySetting;
use App\Models\Menu;
use App\Models\MenuCategory;
use App\Models\Order;
use App\Models\PointTransaction;
use App\Models\PromoCode;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class LoyaltyPointsTest extends TestCase
{
    use RefreshDatabase;

    private User $customer;
    private User $kasir;
    private Menu $latte;
    private Menu $croissant;

    protected function setUp(): void
    {
        parent::setUp();

        $this->customer = User::create([
            'name' => 'Cust',
            'email' => 'cust@test.com',
            'password' => 'password',
            'role' => 'customer',
            'is_active' => true,
        ]);
        $this->kasir = User::create([
            'name' => 'Kasir',
            'email' => 'kasir@test.com',
            'password' => 'password',
            'role' => 'kasir',
            'is_active' => true,
        ]);

        $cat = MenuCategory::create(['name' => 'Coffee', 'slug' => 'coffee']);
        $this->latte = Menu::create(['name' => 'Latte', 'menu_category_id' => $cat->id, 'price' => 27000, 'is_active' => true]);
        $this->croissant = Menu::create(['name' => 'Croissant', 'menu_category_id' => $cat->id, 'price' => 15000, 'is_active' => true]);
    }

    private function placeOrder(User $user, array $extra = [], string $type = 'preorder'): Order
    {
        Sanctum::actingAs($user);
        $res = $this->postJson('/api/orders', array_merge([
            'order_type' => $type,
            'payment_method' => 'cash',
            'items' => [
                ['menu_id' => $this->latte->id, 'quantity' => 1],
                ['menu_id' => $this->croissant->id, 'quantity' => 1],
            ],
        ], $extra));
        $res->assertCreated();

        return Order::findOrFail($res->json('data.id'));
    }

    private function complete(Order $order): Order
    {
        Sanctum::actingAs($this->kasir);
        foreach (['processing', 'ready', 'completed'] as $s) {
            $this->patchJson("/api/staff/orders/{$order->id}/status", ['status' => $s])->assertOk();
        }

        return $order->fresh();
    }

    public function test_new_customer_starts_with_zero_points(): void
    {
        Sanctum::actingAs($this->customer);
        $this->getJson('/api/loyalty')
            ->assertOk()
            ->assertJsonPath('data.points', 0)
            ->assertJsonPath('data.points_balance', 0)
            ->assertJsonPath('data.tier', 'bronze');
    }

    public function test_points_awarded_only_on_completion_and_only_once(): void
    {
        $order = $this->placeOrder($this->customer);
        $this->assertSame(0, $this->customer->fresh()->points_balance);

        $order = $this->complete($order);
        $this->assertSame(2, $order->points_earned);
        $this->assertSame(2, $this->customer->fresh()->points_balance);
        $this->assertSame(2, $this->customer->fresh()->lifetime_points);

        // Re-saving a completed order must not award again
        $order->update(['notes' => 'x']);
        app(\App\Services\LoyaltyService::class)->awardForOrder($order);
        $this->assertSame(2, $this->customer->fresh()->points_balance);
        $this->assertSame(1, PointTransaction::where('type', 'earn')->count());
    }

    public function test_one_point_per_unit_priced_at_least_minimum(): void
    {
        $cat = $this->latte->menu_category_id;
        $water = Menu::create(['name' => 'Air', 'menu_category_id' => $cat, 'price' => 5000, 'is_active' => true]);
        $exact = Menu::create(['name' => 'Teh', 'menu_category_id' => $cat, 'price' => 10000, 'is_active' => true]);

        $order = $this->complete($this->placeOrder($this->customer, ['items' => [
            ['menu_id' => $this->latte->id, 'quantity' => 2],
            ['menu_id' => $water->id, 'quantity' => 3],
            ['menu_id' => $exact->id, 'quantity' => 1],
        ]]));

        // 2 latte + 0 water + 1 teh (exactly 10k)
        $this->assertSame(3, $order->points_earned);
    }

    public function test_menu_override_and_no_tier_multiplier(): void
    {
        $this->latte->update(['points_override' => 3]);
        $this->customer->forceFill(['lifetime_points' => 200])->save(); // gold

        $order = $this->complete($this->placeOrder($this->customer));

        // 3 (override) + 1 croissant, tier doesn't multiply
        $this->assertSame(4, $order->points_earned);
    }

    public function test_walkin_orders_earn_no_points(): void
    {
        $order = $this->complete($this->placeOrder($this->kasir, [], 'walkin'));
        $this->assertSame(0, $order->points_earned);
        $this->assertSame(0, PointTransaction::count());
    }

    public function test_tier_discount_applies_to_app_orders_by_tier(): void
    {
        LoyaltySetting::current()->update(['silver_discount' => 5, 'gold_discount' => 10]);
        $this->customer->forceFill(['lifetime_points' => 200])->save(); // gold

        $items = [['menu_id' => $this->latte->id, 'quantity' => 1], ['menu_id' => $this->croissant->id, 'quantity' => 1]];

        Sanctum::actingAs($this->customer->fresh());
        $this->postJson('/api/orders/quote', ['items' => $items])
            ->assertOk()
            ->assertJsonPath('data.member_tier', 'gold')
            ->assertJsonPath('data.tier_discount', 4200)
            ->assertJsonPath('data.total', 37800);

        $order = $this->placeOrder($this->customer->fresh());
        $this->assertSame('gold', $order->member_tier);
        $this->assertEquals(4200, (float) $order->tier_discount);
        $this->assertEquals(37800, (float) $order->total);
        // Potongan tier tidak mengubah poin
        $this->assertSame(2, $this->complete($order)->points_earned);
    }

    public function test_tier_discount_not_applied_to_walkin_orders(): void
    {
        LoyaltySetting::current()->update(['bronze_discount' => 10]);

        $order = $this->placeOrder($this->kasir, [], 'walkin');

        $this->assertNull($order->member_tier);
        $this->assertEquals(0, (float) $order->tier_discount);
        $this->assertEquals(42000, (float) $order->total);
    }

    public function test_tier_discount_and_promo_code_use_the_larger_one(): void
    {
        LoyaltySetting::current()->update(['gold_discount' => 10]);
        $this->customer->forceFill(['lifetime_points' => 200])->save(); // gold

        PromoCode::create([
            'code' => 'KECIL5',
            'type' => 'percentage',
            'value' => 5,
            'max_usage' => 10,
            'min_order' => 0,
            'start_date' => now()->subDay()->toDateString(),
            'end_date' => now()->addDay()->toDateString(),
            'is_active' => true,
        ]);
        PromoCode::create([
            'code' => 'BESAR20',
            'type' => 'percentage',
            'value' => 20,
            'max_usage' => 10,
            'min_order' => 0,
            'start_date' => now()->subDay()->toDateString(),
            'end_date' => now()->addDay()->toDateString(),
            'is_active' => true,
        ]);

        // Promo 5% (2.100) kalah dari tier 10% (4.200): tier dipakai, promo tidak tercatat
        $order = $this->placeOrder($this->customer->fresh(), ['promo_code' => 'KECIL5']);
        $this->assertNull($order->promo_code);
        $this->assertEquals(4200, (float) $order->tier_discount);
        $this->assertEquals(0, (int) PromoCode::where('code', 'KECIL5')->value('used_count'));

        // Promo 20% (8.400) menang dari tier 10%: promo dipakai, tier 0
        $order = $this->placeOrder($this->customer->fresh(), ['promo_code' => 'BESAR20']);
        $this->assertSame('BESAR20', $order->promo_code);
        $this->assertEquals(0, (float) $order->tier_discount);
        $this->assertEquals(33600, (float) $order->total);
        $this->assertEquals(1, (int) PromoCode::where('code', 'BESAR20')->value('used_count'));
    }

    public function test_redeem_is_no_longer_available(): void
    {
        Sanctum::actingAs($this->customer);
        $this->postJson('/api/loyalty/rewards/1/redeem')->assertStatus(410);
        $this->getJson('/api/loyalty/rewards')->assertOk()->assertJsonPath('data', []);
        $this->getJson('/api/loyalty/vouchers')->assertOk()->assertJsonPath('data', []);
    }

    public function test_disabled_program_awards_nothing(): void
    {
        LoyaltySetting::current()->update(['is_enabled' => false]);
        $order = $this->complete($this->placeOrder($this->customer));
        $this->assertSame(0, $this->customer->fresh()->points_balance);
        $this->assertSame(0, $order->points_earned);
    }

    public function test_menu_api_exposes_points_per_item(): void
    {
        $this->latte->update(['points_override' => 3]);
        $menus = collect($this->getJson('/api/menus')->assertOk()->json('data'))->keyBy('name');

        $this->assertSame(3, $menus['Latte']['points_per_item']);
        $this->assertSame(1, $menus['Croissant']['points_per_item']);
    }

    public function test_admin_sees_pending_points_until_completed(): void
    {
        $admin = User::create([
            'name' => 'Admin',
            'email' => 'admin@test.com',
            'password' => 'password',
            'role' => 'admin',
            'is_active' => true,
        ]);
        $order = $this->placeOrder($this->customer);

        $this->actingAs($admin, 'web')
            ->get(route('admin.membership.index', ['tab' => 'history']))
            ->assertOk()
            ->assertSee('Menunggu selesai')
            ->assertSee('#' . $order->id);

        $this->complete($order);

        $this->actingAs($admin, 'web')
            ->get(route('admin.membership.index', ['tab' => 'history']))
            ->assertOk()
            ->assertSee('Tidak ada poin tertunda')
            ->assertSee("Pesanan #{$order->id} selesai");
    }

    public function test_tier_rises_automatically_when_threshold_reached(): void
    {
        LoyaltySetting::current()->update(['silver_threshold' => 2, 'gold_threshold' => 10]);

        $this->complete($this->placeOrder($this->customer)); // +2 => silver

        Sanctum::actingAs($this->customer->fresh());
        $this->getJson('/api/loyalty')
            ->assertOk()
            ->assertJsonPath('data.tier', 'silver')
            ->assertJsonPath('data.points', 2);
        $this->assertDatabaseHas('notifications', ['user_id' => $this->customer->id, 'type' => 'tier_up']);
    }

    public function test_admin_bonus_points_count_toward_tier(): void
    {
        $admin = User::create([
            'name' => 'Admin',
            'email' => 'admin@test.com',
            'password' => 'password',
            'role' => 'admin',
            'is_active' => true,
        ]);

        $this->actingAs($admin, 'web')
            ->post(route('admin.membership.adjust', $this->customer), ['points' => 60, 'reason' => 'bonus'])
            ->assertRedirect();

        $fresh = $this->customer->fresh();
        $this->assertSame(60, $fresh->lifetime_points);
        $this->assertSame('silver', $fresh->tier);
        $this->assertDatabaseHas('notifications', ['user_id' => $this->customer->id, 'type' => 'tier_up']);

        // Poin minus ikut mengurangi poin (dan bisa menurunkan tier)
        $this->actingAs($admin, 'web')
            ->post(route('admin.membership.adjust', $this->customer), ['points' => -20, 'reason' => 'koreksi']);
        $fresh = $this->customer->fresh();
        $this->assertSame(40, $fresh->lifetime_points);
        $this->assertSame(40, $fresh->points_balance);
        $this->assertSame('bronze', $fresh->tier);
    }

    public function test_admin_can_manage_tier_discounts_and_benefits(): void
    {
        $admin = User::create([
            'name' => 'Admin',
            'email' => 'admin@test.com',
            'password' => 'password',
            'role' => 'admin',
            'is_active' => true,
        ]);

        $this->actingAs($admin, 'web')
            ->put(route('admin.membership.tier-discounts.update'), [
                'bronze_discount' => 0,
                'silver_discount' => 5,
                'gold_discount' => 12.5,
            ])->assertRedirect();
        $this->assertSame(12.5, LoyaltySetting::current()->discountFor('gold'));

        $this->actingAs($admin, 'web')
            ->post(route('admin.membership.benefits.store'), ['tier' => 'gold', 'title' => 'Gratis kue ulang tahun'])
            ->assertRedirect();
        $this->assertDatabaseHas('tier_benefits', ['tier' => 'gold', 'title' => 'Gratis kue ulang tahun', 'is_active' => true]);

        Sanctum::actingAs($this->customer);
        $this->getJson('/api/loyalty')
            ->assertOk()
            ->assertJsonPath('data.tiers.2.tier', 'gold')
            ->assertJsonPath('data.tiers.2.benefits.0.title', 'Gratis kue ulang tahun');
    }

    public function test_cancelled_order_drops_pending_points(): void
    {
        $admin = User::create([
            'name' => 'Admin',
            'email' => 'admin@test.com',
            'password' => 'password',
            'role' => 'admin',
            'is_active' => true,
        ]);
        $order = $this->placeOrder($this->customer);
        $order->update(['status' => 'cancelled']);

        $this->actingAs($admin, 'web')
            ->get(route('admin.membership.index', ['tab' => 'history']))
            ->assertOk()
            ->assertSee('Tidak ada poin tertunda');
        $this->assertSame(0, $this->customer->fresh()->points_balance);
    }
}
