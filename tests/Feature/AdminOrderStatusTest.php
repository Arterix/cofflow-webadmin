<?php

namespace Tests\Feature;

use App\Models\BomItem;
use App\Models\Ingredient;
use App\Models\Menu;
use App\Models\MenuCategory;
use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminOrderStatusTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $customer;
    private Menu $latte;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::create([
            'name' => 'Admin',
            'email' => 'admin@test.com',
            'password' => 'password',
            'role' => 'admin',
            'is_active' => true,
        ]);
        $this->customer = User::create([
            'name' => 'Cust',
            'email' => 'cust@test.com',
            'password' => 'password',
            'role' => 'customer',
            'is_active' => true,
        ]);

        $cat = MenuCategory::create(['name' => 'Coffee', 'slug' => 'coffee']);
        $this->latte = Menu::create(['name' => 'Latte', 'menu_category_id' => $cat->id, 'price' => 27000, 'is_active' => true]);
    }

    private function placeOrder(): Order
    {
        Sanctum::actingAs($this->customer);
        $res = $this->postJson('/api/orders', [
            'order_type' => 'preorder',
            'payment_method' => 'cash',
            'items' => [['menu_id' => $this->latte->id, 'quantity' => 2]],
        ])->assertCreated();

        return Order::findOrFail($res->json('data.id'));
    }

    private function changeStatus(Order $order, string $status, ?User $as = null)
    {
        return $this->actingAs($as ?? $this->admin, 'web')
            ->patch(route('admin.orders.status.update', $order), ['status' => $status]);
    }

    private function milk(float $stock = 1000): Ingredient
    {
        $milk = Ingredient::create(['name' => 'Susu', 'unit' => 'ml', 'current_stock' => $stock, 'minimum_stock' => 0]);
        BomItem::create(['menu_id' => $this->latte->id, 'ingredient_id' => $milk->id, 'quantity' => 150]);

        return $milk;
    }

    public function test_admin_sees_all_statuses_in_form(): void
    {
        $order = $this->placeOrder();

        $res = $this->actingAs($this->admin, 'web')
            ->get(route('admin.orders.show', $order))
            ->assertOk()
            ->assertSee('Ubah Status')
            ->assertSee('Pending (saat ini)');

        foreach (['Processing', 'Ready', 'Completed', 'Cancelled'] as $label) {
            $res->assertSee($label);
        }
        $res->assertDontSee('disabled');
    }

    public function test_admin_can_move_forward_and_backward_and_it_is_logged(): void
    {
        $order = $this->placeOrder();

        // Lompat langsung ke Ready, lalu mundur ke Processing (koreksi salah pencet)
        $this->changeStatus($order, 'ready')->assertRedirect(route('admin.orders.show', $order))->assertSessionHas('status');
        $this->assertSame('ready', $order->fresh()->status);

        $this->changeStatus($order, 'processing')->assertSessionHasNoErrors();
        $this->assertSame('processing', $order->fresh()->status);

        $this->assertDatabaseHas('order_status_logs', [
            'order_id' => $order->id,
            'status' => 'processing',
            'changed_by' => $this->admin->id,
        ]);

        // Status yang sama ditolak, status asing ditolak
        $this->changeStatus($order, 'processing')->assertSessionHasErrors('status');
        $this->changeStatus($order, 'unknown')->assertSessionHasErrors('status');
    }

    public function test_completed_awards_points_and_reverting_takes_them_back(): void
    {
        $order = $this->placeOrder();

        $this->changeStatus($order, 'completed');
        $this->assertSame(2, $this->customer->fresh()->lifetime_points);

        // Salah pencet Completed: kembalikan ke Ready, poin ditarik
        $this->changeStatus($order, 'ready')->assertSessionHasNoErrors();
        $this->assertSame(0, $this->customer->fresh()->lifetime_points);
        $this->assertNull($order->fresh()->points_awarded_at);
        $this->assertDatabaseHas('point_transactions', [
            'user_id' => $this->customer->id,
            'type' => 'adjust',
            'points' => -2,
            'order_id' => $order->id,
        ]);

        // Completed lagi: poin masuk lagi, tidak dobel
        $this->changeStatus($order, 'completed');
        $this->assertSame(2, $this->customer->fresh()->lifetime_points);
    }

    public function test_cancel_restores_stock_and_restoring_deducts_it_again(): void
    {
        $milk = $this->milk(1000);
        $order = $this->placeOrder(); // 2 latte => -300 ml
        $this->assertEquals(700, (float) $milk->fresh()->current_stock);

        $this->changeStatus($order, 'cancelled')->assertSessionHasNoErrors();
        $this->assertEquals(1000, (float) $milk->fresh()->current_stock);
        $this->assertNotNull($order->fresh()->stock_restored_at);

        // Salah pencet Cancelled: pulihkan ke Processing, stok dipotong lagi
        $this->changeStatus($order, 'processing')->assertSessionHasNoErrors();
        $this->assertSame('processing', $order->fresh()->status);
        $this->assertEquals(700, (float) $milk->fresh()->current_stock);
        $this->assertNull($order->fresh()->stock_restored_at);

        // Batal lagi: stok kembali lagi (tidak dobel)
        $this->changeStatus($order, 'cancelled');
        $this->assertEquals(1000, (float) $milk->fresh()->current_stock);
    }

    public function test_restoring_cancelled_order_is_rejected_when_stock_is_short(): void
    {
        $milk = $this->milk(300);
        $order = $this->placeOrder(); // pakai 300 ml => 0
        $this->changeStatus($order, 'cancelled'); // stok kembali 300

        $milk->update(['current_stock' => 100]); // terpakai pesanan lain

        $this->changeStatus($order, 'processing')->assertSessionHasErrors('status');
        $this->assertSame('cancelled', $order->fresh()->status);
        $this->assertEquals(100, (float) $milk->fresh()->current_stock);
    }

    public function test_completed_to_cancelled_takes_points_back_and_restores_stock(): void
    {
        $milk = $this->milk(1000);
        $order = $this->placeOrder();
        $this->changeStatus($order, 'completed');
        $this->assertSame(2, $this->customer->fresh()->lifetime_points);

        $this->changeStatus($order, 'cancelled')->assertSessionHasNoErrors();
        $this->assertSame(0, $this->customer->fresh()->lifetime_points);
        $this->assertEquals(1000, (float) $milk->fresh()->current_stock);
    }

    public function test_non_admin_cannot_change_status(): void
    {
        $kasir = User::create([
            'name' => 'Kasir',
            'email' => 'kasir@test.com',
            'password' => 'password',
            'role' => 'kasir',
            'is_active' => true,
        ]);
        $order = $this->placeOrder();

        $this->changeStatus($order, 'processing', $kasir)->assertRedirect(route('admin.login'));
        $this->assertSame('pending', $order->fresh()->status);

        // Guest
        Auth::logout();
        $this->patch(route('admin.orders.status.update', $order), ['status' => 'processing'])
            ->assertRedirect(route('admin.login'));
        $this->assertSame('pending', $order->fresh()->status);
    }
}
