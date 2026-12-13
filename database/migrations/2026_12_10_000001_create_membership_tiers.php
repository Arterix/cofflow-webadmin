<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tier dinamis buatan admin + reset poin tahunan.
 * - Tabel membership_tiers (nama, minimal poin, potongan %).
 * - Silver/Gold lama dipindah jadi tier awal; Bronze menjadi "tanpa tier".
 * - tier_benefits memakai membership_tier_id.
 * - loyalty_settings: label tanpa tier + pengaturan reset tahunan.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('membership_tiers', function (Blueprint $table) {
            $table->id();
            $table->string('name', 50)->unique();
            $table->unsignedInteger('min_points')->unique();
            $table->decimal('discount_percent', 5, 2)->default(0);
            $table->timestamps();
        });

        // Pindahkan Silver/Gold lama menjadi tier awal.
        $old = DB::table('loyalty_settings')->first();
        $tierIds = [];
        if ($old && Schema::hasColumn('loyalty_settings', 'silver_threshold')) {
            $legacy = [
                'silver' => ['Silver', (int) $old->silver_threshold, (float) ($old->silver_discount ?? 0)],
                'gold' => ['Gold', (int) $old->gold_threshold, (float) ($old->gold_discount ?? 0)],
            ];
            foreach ($legacy as $key => [$name, $min, $discount]) {
                if (DB::table('membership_tiers')->where('min_points', $min)->exists()) {
                    continue;
                }
                $tierIds[$key] = DB::table('membership_tiers')->insertGetId([
                    'name' => $name,
                    'min_points' => $min,
                    'discount_percent' => $discount,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }

        if (Schema::hasTable('tier_benefits')) {
            Schema::table('tier_benefits', function (Blueprint $table) {
                $table->foreignId('membership_tier_id')->nullable()->after('id')
                    ->constrained('membership_tiers')->cascadeOnDelete();
            });

            if (Schema::hasColumn('tier_benefits', 'tier')) {
                foreach ($tierIds as $key => $id) {
                    DB::table('tier_benefits')->where('tier', $key)->update(['membership_tier_id' => $id]);
                }
                // Bronze tidak lagi menjadi tier, benefitnya tidak punya tujuan.
                DB::table('tier_benefits')->whereNull('membership_tier_id')->delete();

                // Index pada kolom tier harus dihapus dulu, SQLite menolak drop kolom yang masih ber-index.
                foreach (Schema::getIndexes('tier_benefits') as $index) {
                    if (! $index['primary'] && in_array('tier', $index['columns'], true)) {
                        Schema::table('tier_benefits', fn(Blueprint $table) => $table->dropIndex($index['name']));
                    }
                }

                Schema::table('tier_benefits', fn(Blueprint $table) => $table->dropColumn('tier'));
            }
        } else {
            Schema::create('tier_benefits', function (Blueprint $table) {
                $table->id();
                $table->foreignId('membership_tier_id')->nullable()->constrained('membership_tiers')->cascadeOnDelete();
                $table->string('title', 150);
                $table->text('description')->nullable();
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }

        Schema::table('loyalty_settings', function (Blueprint $table) {
            $table->string('no_tier_label', 50)->default('Tierless');
            $table->boolean('yearly_reset_enabled')->default(true);
            $table->unsignedSmallInteger('last_reset_year')->nullable();
        });

        // Tahun berjalan dianggap sudah "start", reset pertama terjadi 1 Januari berikutnya.
        DB::table('loyalty_settings')->update(['last_reset_year' => (int) now()->year]);

        $drop = array_values(array_filter(
            ['silver_threshold', 'gold_threshold', 'bronze_discount', 'silver_discount', 'gold_discount', 'voucher_valid_days'],
            fn($c) => Schema::hasColumn('loyalty_settings', $c)
        ));
        if ($drop) {
            Schema::table('loyalty_settings', fn(Blueprint $table) => $table->dropColumn($drop));
        }

        if (Schema::hasColumn('orders', 'member_tier')) {
            Schema::table('orders', fn(Blueprint $table) => $table->string('member_tier', 50)->nullable()->change());
        } else {
            Schema::table('orders', function (Blueprint $table) {
                $table->string('member_tier', 50)->nullable();
                $table->decimal('tier_discount', 10, 2)->default(0);
            });
        }
    }

    public function down(): void
    {
        Schema::table('loyalty_settings', function (Blueprint $table) {
            $table->unsignedInteger('silver_threshold')->default(50);
            $table->unsignedInteger('gold_threshold')->default(150);
            $table->decimal('bronze_discount', 5, 2)->default(0);
            $table->decimal('silver_discount', 5, 2)->default(0);
            $table->decimal('gold_discount', 5, 2)->default(0);
        });
        Schema::table('loyalty_settings', fn(Blueprint $table) => $table->dropColumn(['no_tier_label', 'yearly_reset_enabled', 'last_reset_year']));

        Schema::table('tier_benefits', function (Blueprint $table) {
            $table->string('tier', 10)->default('gold');
        });
        Schema::table('tier_benefits', function (Blueprint $table) {
            $table->dropConstrainedForeignId('membership_tier_id');
        });

        Schema::dropIfExists('membership_tiers');
    }
};
