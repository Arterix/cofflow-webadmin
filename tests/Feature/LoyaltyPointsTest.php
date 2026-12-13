<?php

namespace Tests\Feature;

use App\Models\LoyaltySetting;
use App\Models\MembershipTier;
use App\Models\Menu;
use App\Models\MenuCategory;
use App\Models\Order;
use App\Models\PointTransaction;
use App\Models\PromoCode;
use App\Models\TierBenefit;
use App\Models\User;
use App\Services\LoyaltyService;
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

    private function admin(): User
    {
        return User::create([
            'name' => 'Admin',
            'email' => 'admin@test.com',
            'password' => 'password',
            'role' => 'admin',
            'is_active' => true,
        ]);
    }

    private function tiers(): array
    {
        return [
            MembershipTier::create(['name' => 'Silver', 'min_points' => 200, 'discount_percent' => 5]),
            MembershipTier::create(['name' => 'Gold', 'min_points' => 400, 'discount_percent' => 10]),
        ];
    }

    public function test_new_customer_starts_with_zero_points_and_no_tier(): void
    {
        Sanctum::actingAs($this->customer);
        $this->getJson('/api/loyalty')
            ->assertOk()
            ->assertJsonPath('data.points', 0)
            ->assertJsonPath('data.tier', 'Tierless')
            ->assertJsonPath('data.has_tier', false)
            ->assertJsonPath('data.discount_percent', 0);
    }

    public function test_tier_follows_admin_defined_thresholds(): void
    {
        $this->tiers();
        $settings = LoyaltySetting::current();

        $this->assertNull($settings->tierFor(100));
        $this->assertSame('Tierless', $settings->tierNameFor(100));
        $this->assertSame('Silver', $settings->tierNameFor(200));
        $this->assertSame('Silver', $settings->tierNameFor(250));
        $this->assertSame('Gold', $settings->tierNameFor(428));

        $this->customer->forceFill(['lifetime_points' => 250])->save();
        Sanctum::actingAs($this->customer);
        $this->getJson('/api/loyalty')
            ->assertJsonPath('data.tier', 'Silver')
            ->assertJsonPath('data.next_tier', 'Gold')
            ->assertJsonPath('data.points_to_next_tier', 150)
            ->assertJsonCount(2, 'data.tiers');
    }

    public function test_no_tier_label_is_configurable(): void
    {
        LoyaltySetting::current()->update(['no_tier_label' => 'Member Baru']);
        Sanctum::actingAs($this->customer);
        $this->getJson('/api/loyalty')->assertJsonPath('data.tier', 'Member Baru');
    }

    public function test_points_awarded_only_on_completion_and_only_once(): void
    {
        $order = $this->placeOrder($this->customer);
        $this->assertSame(0, $this->customer->fresh()->lifetime_points);

        $order = $this->complete($order);
        $this->assertSame(2, $order->points_earned);
        $this->assertSame(2, $this->customer->fresh()->lifetime_points);

        $order->update(['notes' => 'x']);
        app(LoyaltyService::class)->awardForOrder($order);
        $this->assertSame(2, $this->customer->fresh()->lifetime_points);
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

        $this->assertSame(3, $order->points_earned);
    }

    public function test_menu_override_and_no_tier_multiplier(): void
    {
        $this->tiers();
        $this->latte->update(['points_override' => 3]);
        $this->customer->forceFill(['lifetime_points' => 500])->save(); // gold

        $order = $this->complete($this->placeOrder($this->customer));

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
        $this->tiers();
        $this->customer->forceFill(['lifetime_points' => 428])->save(); // gold 10%

        $order = $this->placeOrder($this->customer); // 27.000 + 15.000 = 42.000
        $this->assertSame('Gold', $order->member_tier);
        $this->assertEquals(4200, (float) $order->tier_discount);
        $this->assertEquals(37800, (float) $order->total);

        // Tierless: no discount
        $other = User::create(['name' => 'B', 'email' => 'b@test.com', 'password' => 'password', 'role' => 'customer', 'is_active' => true]);
        $order = $this->placeOrder($other);
        $this->assertNull($order->member_tier);
        $this->assertEquals(42000, (float) $order->total);

        // Discount does not change points
        $this->assertSame(2, $this->complete($this->placeOrder($this->customer))->points_earned);
    }

    public function test_tier_discount_not_applied_to_walkin_orders(): void
    {
        $this->tiers();
        $this->kasir->forceFill(['lifetime_points' => 999])->save();
        $order = $this->placeOrder($this->kasir, [], 'walkin');
        $this->assertEquals(0, (float) $order->tier_discount);
        $this->assertEquals(42000, (float) $order->total);
    }

    public function test_tier_discount_and_promo_code_use_the_larger_one(): void
    {
        $this->tiers();
        $this->customer->forceFill(['lifetime_points' => 250])->save(); // silver 5% = 2.100
        PromoCode::create([
            'code' => 'HEMAT',
            'type' => 'nominal',
            'value' => 5000,
            'max_usage' => 10,
            'used_count' => 0,
            'min_order' => 0,
            'start_date' => now()->subDay(),
            'end_date' => now()->addDay(),
            'is_active' => true,
        ]);
        PromoCode::create([
            'code' => 'KECIL',
            'type' => 'nominal',
            'value' => 1000,
            'max_usage' => 10,
            'used_count' => 0,
            'min_order' => 0,
            'start_date' => now()->subDay(),
            'end_date' => now()->addDay(),
            'is_active' => true,
        ]);

        $order = $this->placeOrder($this->customer, ['promo_code' => 'HEMAT']);
        $this->assertSame('HEMAT', $order->promo_code);
        $this->assertEquals(0, (float) $order->tier_discount);
        $this->assertEquals(37000, (float) $order->total);

        $order = $this->placeOrder($this->customer, ['promo_code' => 'KECIL']);
        $this->assertNull($order->promo_code);
        $this->assertEquals(2100, (float) $order->tier_discount);
        $this->assertSame(0, PromoCode::where('code', 'KECIL')->value('used_count'));
    }

    public function test_redeem_is_no_longer_available(): void
    {
        Sanctum::actingAs($this->customer);
        $this->postJson('/api/loyalty/rewards/1/redeem')->assertStatus(410);
        $this->getJson('/api/loyalty/rewards')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_disabled_program_awards_nothing(): void
    {
        LoyaltySetting::current()->update(['is_enabled' => false]);
        $order = $this->complete($this->placeOrder($this->customer));
        $this->assertSame(0, $this->customer->fresh()->lifetime_points);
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
        $admin = $this->admin();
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
        MembershipTier::create(['name' => 'Silver', 'min_points' => 2]);

        $this->complete($this->placeOrder($this->customer)); // +2 => Silver

        Sanctum::actingAs($this->customer->fresh());
        $this->getJson('/api/loyalty')->assertOk()->assertJsonPath('data.tier', 'Silver');
        $this->assertDatabaseHas('notifications', ['user_id' => $this->customer->id, 'type' => 'tier_up']);
    }

    public function test_admin_adjustment_moves_tier_both_ways(): void
    {
        $this->tiers();
        $admin = $this->admin();

        $this->actingAs($admin, 'web')
            ->post(route('admin.membership.adjust', $this->customer), ['points' => 210, 'reason' => 'bonus'])
            ->assertRedirect();
        $this->assertSame('Silver', $this->customer->fresh()->tier);
        $this->assertDatabaseHas('notifications', ['user_id' => $this->customer->id, 'type' => 'tier_up']);

        $this->actingAs($admin, 'web')
            ->post(route('admin.membership.adjust', $this->customer), ['points' => -500, 'reason' => 'koreksi']);
        $this->assertSame(0, $this->customer->fresh()->lifetime_points);
        $this->assertSame('Tierless', $this->customer->fresh()->tier);
    }

    public function test_admin_manages_tiers_with_valid_thresholds(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin, 'web');

        $this->post(route('admin.membership.tiers.store'), ['name' => 'Silver', 'min_points' => 200])->assertRedirect();
        $this->post(route('admin.membership.tiers.store'), ['name' => 'Gold', 'min_points' => 400])->assertRedirect();
        $this->assertSame(2, MembershipTier::count());

        // Negatif, bukan angka, desimal, dan threshold kembar ditolak
        $this->post(route('admin.membership.tiers.store'), ['name' => 'A', 'min_points' => -1])->assertSessionHasErrors('min_points');
        $this->post(route('admin.membership.tiers.store'), ['name' => 'B', 'min_points' => 'abc'])->assertSessionHasErrors('min_points');
        $this->post(route('admin.membership.tiers.store'), ['name' => 'C', 'min_points' => '10.5'])->assertSessionHasErrors('min_points');
        $this->post(route('admin.membership.tiers.store'), ['name' => 'D', 'min_points' => 400])->assertSessionHasErrors('min_points');
        $this->post(route('admin.membership.tiers.store'), ['name' => 'Gold', 'min_points' => 900])->assertSessionHasErrors('name');
        $this->assertSame(2, MembershipTier::count());

        $gold = MembershipTier::where('name', 'Gold')->first();
        $this->put(route('admin.membership.tiers.update', $gold), ['name' => 'Gold', 'min_points' => 450])->assertRedirect();
        $this->assertSame(450, $gold->fresh()->min_points);

        $this->put(route('admin.membership.tier-discounts.update'), ['discounts' => [$gold->id => 12.5]])->assertRedirect();
        $this->assertEquals(12.5, $gold->fresh()->discount_percent);

        $this->post(route('admin.membership.benefits.store'), [
            'membership_tier_id' => $gold->id,
            'title' => 'Gratis kue saat ulang tahun',
        ])->assertRedirect();
        $this->assertSame(1, TierBenefit::count());

        foreach (['tiers', 'reward', 'benefit', 'settings', 'members'] as $tab) {
            $this->get(route('admin.membership.index', ['tab' => $tab]))->assertOk();
        }

        // Hapus tier: benefitnya ikut terhapus
        $this->delete(route('admin.membership.tiers.destroy', $gold))->assertRedirect();
        $this->assertSame(0, TierBenefit::count());
    }

    public function test_benefits_are_exposed_per_tier_in_api(): void
    {
        [, $gold] = $this->tiers();
        TierBenefit::create(['membership_tier_id' => $gold->id, 'title' => 'Kue ultah', 'is_active' => true]);
        TierBenefit::create(['membership_tier_id' => $gold->id, 'title' => 'Nonaktif', 'is_active' => false]);

        Sanctum::actingAs($this->customer);
        $tiers = collect($this->getJson('/api/loyalty')->json('data.tiers'))->keyBy('name');
        $this->assertSame(['Kue ultah'], array_column($tiers['Gold']['benefits'], 'title'));
        $this->assertSame([], $tiers['Silver']['benefits']);
    }

    public function test_yearly_reset_sets_points_to_zero_once_per_year(): void
    {
        $this->tiers();
        $this->customer->forceFill(['lifetime_points' => 428, 'points_balance' => 428])->save();
        LoyaltySetting::current()->update(['last_reset_year' => 2026]);

        $this->travelTo(now()->setDate(2027, 1, 1)->setTime(0, 5));
        $this->artisan('loyalty:reset-yearly')->assertSuccessful();

        $fresh = $this->customer->fresh();
        $this->assertSame(0, $fresh->lifetime_points);
        $this->assertSame('Tierless', $fresh->tier);
        $this->assertDatabaseHas('point_transactions', ['user_id' => $this->customer->id, 'type' => 'reset', 'points' => -428]);
        $this->assertSame(2027, LoyaltySetting::current()->fresh()->last_reset_year);

        // Pemanggilan berikutnya di tahun yang sama tidak mereset lagi
        $this->customer->forceFill(['lifetime_points' => 10])->save();
        $this->artisan('loyalty:reset-yearly')->assertSuccessful();
        $this->assertSame(10, $this->customer->fresh()->lifetime_points);
    }

    public function test_yearly_reset_can_be_disabled(): void
    {
        $this->customer->forceFill(['lifetime_points' => 50])->save();
        LoyaltySetting::current()->update(['last_reset_year' => 2026, 'yearly_reset_enabled' => false]);

        $this->travelTo(now()->setDate(2027, 1, 2));
        $this->artisan('loyalty:reset-yearly')->assertSuccessful();
        $this->assertSame(50, $this->customer->fresh()->lifetime_points);
    }

    public function test_cancelled_order_drops_pending_points(): void
    {
        $admin = $this->admin();
        $order = $this->placeOrder($this->customer);
        $order->update(['status' => 'cancelled']);

        $this->actingAs($admin, 'web')
            ->get(route('admin.membership.index', ['tab' => 'history']))
            ->assertOk()
            ->assertSee('Tidak ada poin tertunda');
        $this->assertSame(0, $this->customer->fresh()->lifetime_points);
    }
}
