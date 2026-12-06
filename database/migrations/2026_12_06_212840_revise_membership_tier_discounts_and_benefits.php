<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('loyalty_settings', function (Blueprint $table) {
            $table->decimal('bronze_discount', 5, 2)->default(0);
            $table->decimal('silver_discount', 5, 2)->default(0);
            $table->decimal('gold_discount', 5, 2)->default(0);
        });

        Schema::create('tier_benefits', function (Blueprint $table) {
            $table->id();
            $table->string('tier', 10)->index(); // bronze | silver | gold
            $table->string('title', 150);
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->string('member_tier', 10)->nullable();
            $table->decimal('tier_discount', 10, 2)->default(0);
        });

        // Poin sekarang hanya satu angka: samakan saldo dengan total poin.
        DB::table('users')->update(['points_balance' => DB::raw('lifetime_points')]);
    }

    public function down(): void
    {
        Schema::table('orders', fn(Blueprint $table) => $table->dropColumn(['member_tier', 'tier_discount']));
        Schema::dropIfExists('tier_benefits');
        Schema::table('loyalty_settings', fn(Blueprint $table) => $table->dropColumn(['bronze_discount', 'silver_discount', 'gold_discount']));
    }
};
