<?php

namespace Database\Seeders;

use App\Models\LoyaltySetting;
use App\Models\TierBenefit;
use Illuminate\Database\Seeder;

/**
 * Default loyalty settings + sample tier benefits. Only touches loyalty tables; safe to re-run.
 */
class LoyaltySeeder extends Seeder
{
    public function run(): void
    {
        $settings = LoyaltySetting::current();

        // Isi potongan default hanya jika admin belum pernah mengaturnya (semua masih 0),
        // supaya seeding ulang tidak menimpa pengaturan yang sudah diubah.
        if (
            (float) $settings->bronze_discount === 0.0
            && (float) $settings->silver_discount === 0.0
            && (float) $settings->gold_discount === 0.0
        ) {
            $settings->update(['bronze_discount' => 0, 'silver_discount' => 5, 'gold_discount' => 10]);
        }

        $benefits = [
            ['tier' => 'silver', 'title' => 'Prioritas antrean saat ramai', 'description' => null],
            ['tier' => 'gold', 'title' => 'Gratis kue saat ulang tahun', 'description' => 'Tunjukkan profil di aplikasi ke kasir pada hari ulang tahun'],
        ];

        foreach ($benefits as $b) {
            TierBenefit::firstOrCreate(['tier' => $b['tier'], 'title' => $b['title']], $b + ['is_active' => true]);
        }
    }
}
