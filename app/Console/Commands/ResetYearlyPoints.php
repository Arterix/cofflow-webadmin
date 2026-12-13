<?php

namespace App\Console\Commands;

use App\Services\LoyaltyService;
use Illuminate\Console\Command;

/**
 * Reset poin semua member ke 0 sekali per tahun.
 *
 * Dijadwalkan harian (00:05) di bootstrap/app.php. Hanya benar-benar mereset
 * pada pemanggilan pertama di tahun baru (dicatat di loyalty_settings.last_reset_year),
 * jadi kalau server mati tepat 1 Januari, reset tetap jalan saat server hidup lagi.
 */
class ResetYearlyPoints extends Command
{
    protected $signature = 'loyalty:reset-yearly {--force : Reset sekarang walau sudah direset tahun ini atau fitur nonaktif}';

    protected $description = 'Reset poin member ke 0 di awal tahun (sekali per tahun).';

    public function handle(LoyaltyService $loyalty): int
    {
        $count = $loyalty->resetYearly(force: (bool) $this->option('force'));

        if ($count === null) {
            $this->info('Tidak ada reset: fitur nonaktif atau tahun ini sudah direset.');

            return self::SUCCESS;
        }

        $this->info("Poin {$count} member direset ke 0.");

        return self::SUCCESS;
    }
}
