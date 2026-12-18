<?php

namespace Tests\Feature;

use App\Models\BomItem;
use App\Models\Ingredient;
use App\Models\Menu;
use App\Models\MenuCategory;
use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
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

    public function test_admin_sees_status_form_on_order_detail(): void
    {
        $order = $this->placeOrder();

        $this->actingAs($this->admin, 'web')
            ->get(route('admin.orders.show', $order))
            ->assertOk()
            ->assertSee('Ubah Status')
            ->assertSee('Processing')
            ->assertSee('Cancelled');
    }

    public function test_admin_can_move_order_through_the_flow_and_it_is_logged(): void
    {
        $order = $this->placeOrder();

        foreach (['processing', 'ready', 'completed'] as $status) {
            $this->changeStatus($order, $status)
                ->assertRedirect(route('admin.orders.show', $order))
                ->assertSessionHas('status');
            $this->assertSame($status, $order->fresh()->status);
        }

        $this->assertDatabaseHas('order_status_logs', [
            'order_id' => $order->id,
            'status' => 'completed',
            'changed_by' => $this->admin->id,
        ]);

        // Completed via web admin still awards loyalty points (2 lattes = 2 points)
        $this->assertSame(2, $this->customer->fresh()->lifetime_points);

        // Final status: form says it can no longer be changed
        $this->actingAs($this->admin, 'web')
            ->get(route('admin.orders.show', $order))
            ->assertSee('status tidak bisa diubah lagi');
    }

    public function test_invalid_transition_is_rejected(): void
    {
        $order = $this->placeOrder();

        $this->changeStatus($order, 'completed')->assertSessionHasErrors('status');
        $this->assertSame('pending', $order->fresh()->status);

        $order->update(['status' => 'completed']);
        $this->changeStatus($order, 'pending')->assertSessionHasErrors('status');
        $this->assertSame('completed', $order->fresh()->status);

        $this->changeStatus($order, 'unknown')->assertSessionHasErrors('status');
    }

    public function test_admin_cancel_restores_stock_once(): void
    {
        $milk = Ingredient::create(['name' => 'Susu', 'unit' => 'ml', 'current_stock' => 1000, 'minimum_stock' => 100]);
        BomItem::create(['menu_id' => $this->latte->id, 'ingredient_id' => $milk->id, 'quantity' => 150]);

        $order = $this->placeOrder(); // 2 latte => -300 ml
        $this->assertEquals(700, (float) $milk->fresh()->current_stock);

        $this->changeStatus($order, 'cancelled')->assertRedirect();

        $order->refresh();
        $this->assertSame('cancelled', $order->status);
        $this->assertNotNull($order->stock_restored_at);
        $this->assertEquals(1000, (float) $milk->fresh()->current_stock);
        $this->assertSame(0, $this->customer->fresh()->lifetime_points);

        // Cancelled is final: cannot be changed again, stock not restored twice
        $this->changeStatus($order, 'processing')->assertSessionHasErrors('status');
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
        auth()->logout();
        $this->patch(route('admin.orders.status.update', $order), ['status' => 'processing'])
            ->assertRedirect(route('admin.login'));
        $this->assertSame('pending', $order->fresh()->status);
    }
}
