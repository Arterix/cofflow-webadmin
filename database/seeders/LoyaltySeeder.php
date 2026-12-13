<?php

namespace Database\Seeders;

use App\Models\LoyaltySetting;
use App\Models\MembershipTier;
use App\Models\TierBenefit;
use Illuminate\Database\Seeder;

/**
 * Pengaturan poin default + contoh tier dan benefit. Hanya menyentuh tabel loyalty; aman dijalankan ulang.
 */
class LoyaltySeeder extends Seeder
{
    public function run(): void
    {
        LoyaltySetting::current();

        // Contoh tier hanya dibuat kalau admin belum membuat tier sama sekali.
        if (MembershipTier::count() === 0) {
            MembershipTier::create(['name' => 'Silver', 'min_points' => 50, 'discount_percent' => 5]);
            MembershipTier::create(['name' => 'Gold', 'min_points' => 150, 'discount_percent' => 10]);
        }

        $benefits = [
            'Silver' => ['Prioritas antrean saat ramai', 'Pesanan didahulukan saat antrean panjang'],
            'Gold' => ['Gratis kue saat ulang tahun', 'Tunjukkan aplikasi ke kasir di hari ulang tahun'],
        ];

        foreach ($benefits as $tierName => [$title, $description]) {
            $tier = MembershipTier::where('name', $tierName)->first();
            if ($tier) {
                TierBenefit::firstOrCreate(
                    ['membership_tier_id' => $tier->id, 'title' => $title],
                    ['description' => $description, 'is_active' => true]
                );
            }
        }
    }
}
