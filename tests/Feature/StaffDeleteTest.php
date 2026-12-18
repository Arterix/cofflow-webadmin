<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\OrderStatusLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StaffDeleteTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $kasir;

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
        $this->kasir = User::create([
            'name' => 'Budi Kasir',
            'email' => 'budi@test.com',
            'password' => 'password',
            'role' => 'kasir',
            'is_active' => true,
        ]);
    }

    public function test_admin_can_delete_staff_and_history_keeps_the_name(): void
    {
        $order = Order::factory()->create(['cashier_id' => $this->kasir->id]);
        OrderStatusLog::create(['order_id' => $order->id, 'status' => 'processing', 'changed_by' => $this->kasir->id]);
        $this->kasir->createToken('app');

        $this->actingAs($this->admin, 'web')
            ->delete(route('admin.staff.destroy', $this->kasir))
            ->assertRedirect()
            ->assertSessionHas('status');

        // Hilang dari daftar pegawai, token dicabut
        $this->assertSoftDeleted('users', ['id' => $this->kasir->id]);
        $this->assertSame(0, $this->kasir->tokens()->count());
        $this->actingAs($this->admin, 'web')
            ->get(route('admin.staff.index'))
            ->assertOk()
            ->assertDontSee('budi@test.com');

        // Riwayat tetap utuh dan tetap menampilkan nama kasir
        $order->refresh()->load('cashier', 'statusLogs.changedBy');
        $this->assertSame('Budi Kasir', $order->cashier?->name);
        $this->assertSame('Budi Kasir', $order->statusLogs->first()->changedBy?->name);
    }

    public function test_deleted_staff_cannot_login_and_email_can_be_reused(): void
    {
        $this->actingAs($this->admin, 'web')->delete(route('admin.staff.destroy', $this->kasir));

        $this->postJson('/api/auth/login', ['email' => 'budi@test.com', 'password' => 'password'])
            ->assertStatus(401);

        $this->actingAs($this->admin, 'web')
            ->post(route('admin.staff.store'), [
                'name' => 'Budi Baru',
                'email' => 'budi@test.com',
                'password' => 'password123',
                'role' => 'kasir',
            ])
            ->assertSessionHasNoErrors();
        $this->assertDatabaseHas('users', ['email' => 'budi@test.com', 'name' => 'Budi Baru', 'deleted_at' => null]);
    }

    public function test_admin_cannot_delete_own_account_but_can_delete_other_admin(): void
    {
        $this->actingAs($this->admin, 'web')
            ->delete(route('admin.staff.destroy', $this->admin))
            ->assertSessionHasErrors('name');
        $this->assertNotSoftDeleted('users', ['id' => $this->admin->id]);

        $other = User::create([
            'name' => 'Admin 2',
            'email' => 'admin2@test.com',
            'password' => 'password',
            'role' => 'admin',
            'is_active' => true,
        ]);
        $this->actingAs($this->admin, 'web')
            ->delete(route('admin.staff.destroy', $other))
            ->assertSessionHasNoErrors();
        $this->assertSoftDeleted('users', ['id' => $other->id]);
    }

    public function test_customer_cannot_be_deleted_from_staff_page_and_kasir_has_no_access(): void
    {
        $customer = User::create([
            'name' => 'Cust',
            'email' => 'cust@test.com',
            'password' => 'password',
            'role' => 'customer',
            'is_active' => true,
        ]);

        $this->actingAs($this->admin, 'web')
            ->delete(route('admin.staff.destroy', $customer))
            ->assertNotFound();
        $this->assertNotSoftDeleted('users', ['id' => $customer->id]);

        $other = User::create([
            'name' => 'Kasir 2',
            'email' => 'k2@test.com',
            'password' => 'password',
            'role' => 'kasir',
            'is_active' => true,
        ]);
        $this->actingAs($this->kasir, 'web')
            ->delete(route('admin.staff.destroy', $other))
            ->assertRedirect(route('admin.login'));
        $this->assertNotSoftDeleted('users', ['id' => $other->id]);
    }
}
