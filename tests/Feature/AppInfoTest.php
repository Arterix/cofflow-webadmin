<?php

namespace Tests\Feature;

use App\Models\Faq;
use App\Models\StoreSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AppInfoTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role): User
    {
        return User::create([
            'name' => $role, 'email' => "{$role}@test.com", 'password' => 'password',
            'role' => $role, 'is_active' => true,
        ]);
    }

    public function test_app_info_works_without_login_before_admin_fills_it(): void
    {
        $this->getJson('/api/app-info?audience=customer')
            ->assertOk()
            ->assertJsonPath('data.store.store_name', 'Konco Space')
            ->assertJsonPath('data.store.whatsapp', null)
            ->assertJsonCount(16, 'data.faqs');

        $this->assertSame(0, StoreSetting::count());
    }

    public function test_admin_store_info_reaches_the_app_normalized(): void
    {
        $admin = $this->user('admin');
        $payload = ['store_name' => 'Konco Space', 'opening_hours' => '08.00-22.00',
            'whatsapp' => '0812-3456-7890', 'instagram' => '@contoh.toko'];

        $this->actingAs($admin)->put('/admin/help/store', $payload)->assertSessionHasNoErrors();
        $this->actingAs($admin)->put('/admin/help/store', ['whatsapp' => '+62 812 3456 7890'] + $payload)->assertSessionHasNoErrors();

        $this->assertSame(1, StoreSetting::count());
        $this->getJson('/api/app-info')
            ->assertJsonPath('data.store.whatsapp', '6281234567890')
            ->assertJsonPath('data.store.instagram', 'contoh.toko')
            ->assertJsonPath('data.store.opening_hours', '08.00-22.00');
    }

    public function test_invalid_contact_is_rejected(): void
    {
        $this->actingAs($this->user('admin'))
            ->put('/admin/help/store', ['store_name' => '', 'whatsapp' => 'abc', 'email' => 'x', 'instagram' => 'https://instagram.com/a'])
            ->assertSessionHasErrors(['store_name', 'whatsapp', 'email', 'instagram']);
    }

    public function test_admin_manages_faqs_and_hidden_ones_stay_out_of_the_app(): void
    {
        $admin = $this->user('admin');
        Faq::query()->delete();

        $this->actingAs($admin)->post('/admin/help/faqs', ['question' => 'A?', 'answer' => 'a'])->assertSessionHasNoErrors();
        $this->actingAs($admin)->post('/admin/help/faqs', ['question' => 'B?', 'answer' => 'b'])->assertSessionHasNoErrors();
        [$a, $b] = Faq::ordered()->get()->all();

        $this->actingAs($admin)->put("/admin/help/faqs/{$b->id}", ['question' => 'B2?', 'answer' => 'b', 'sort_order' => 0])->assertSessionHasNoErrors();
        $this->getJson('/api/app-info')->assertJsonPath('data.faqs.0.question', 'B2?')->assertJsonCount(2, 'data.faqs');

        $this->actingAs($admin)->patch("/admin/help/faqs/{$a->id}/toggle");
        $this->getJson('/api/app-info')->assertJsonCount(1, 'data.faqs');
        $this->actingAs($admin)->get('/admin/help')->assertOk()->assertSee('A?')->assertSee('Disembunyikan');

        $this->actingAs($admin)->delete("/admin/help/faqs/{$a->id}");
        $this->assertModelMissing($a);
    }

    public function test_only_admin_can_open_the_help_page(): void
    {
        $this->get('/admin/help')->assertRedirect();
        $this->assertNotSame(200, $this->actingAs($this->user('customer'))->get('/admin/help')->getStatusCode());
    }
}
