<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OwnerPortalTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = User::create([
            'name' => 'Owner',
            'email' => 'owner@test.com',
            'password' => 'password',
            'role' => 'owner',
            'is_active' => true,
        ]);
    }

    public function test_owner_dashboard_uses_admin_layout_with_owner_menu_only(): void
    {
        $this->actingAs($this->owner, 'web')
            ->get(route('owner.dashboard'))
            ->assertOk()
            ->assertSee('Total Order Hari Ini')            // isi dashboard admin
            ->assertSee(route('owner.report'), false)      // menu Laporan owner
            ->assertDontSee(route('admin.menus.index'), false)
            ->assertDontSee(route('admin.staff.index'), false)
            ->assertDontSee(route('admin.dashboard'), false); // semua link tetap di portal owner
    }

    public function test_owner_report_uses_admin_report_view(): void
    {
        $this->actingAs($this->owner, 'web')
            ->get(route('owner.report', ['from' => now()->subDays(7)->toDateString(), 'to' => now()->toDateString()]))
            ->assertOk()
            ->assertSee('Laporan Penjualan')
            ->assertDontSee(route('admin.orders.index'), false);
    }

    public function test_admin_still_sees_full_menu(): void
    {
        $admin = User::create([
            'name' => 'Admin',
            'email' => 'admin@test.com',
            'password' => 'password',
            'role' => 'admin',
            'is_active' => true,
        ]);

        $this->actingAs($admin, 'web')
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee(route('admin.menus.index'), false)
            ->assertSee(route('admin.staff.index'), false);
    }

    public function test_owner_cannot_open_admin_pages(): void
    {
        $this->actingAs($this->owner, 'web')
            ->get(route('admin.menus.index'))
            ->assertRedirect(route('admin.login'));
    }
}
