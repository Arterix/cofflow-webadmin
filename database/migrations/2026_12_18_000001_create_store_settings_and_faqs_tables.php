<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Info toko dan FAQ untuk halaman Bantuan di aplikasi customer (GET /api/app-info).
 * Kontak sengaja dikosongkan: diisi admin lewat menu "Info Toko & FAQ".
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('store_settings', function (Blueprint $table) {
            $table->id();
            $table->string('store_name', 100)->default('Konco Space');
            $table->string('address', 300)->nullable();
            $table->string('opening_hours', 200)->nullable();
            $table->string('whatsapp', 20)->nullable();
            $table->string('phone', 20)->nullable();
            $table->string('email', 150)->nullable();
            $table->string('instagram', 50)->nullable();
            $table->timestamps();
        });

        Schema::create('faqs', function (Blueprint $table) {
            $table->id();
            $table->string('question', 200);
            $table->text('answer');
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        $faqs = [
            ['Bagaimana cara memesan?', 'Pilih menu, atur pilihan tambahan bila ada, masukkan ke keranjang, lalu pilih metode pembayaran dan ketuk Pesan Sekarang.'],
            ['Apakah bisa menambah catatan atau mengatur pilihan minuman?', 'Bisa. Buka menu yang kamu mau, lalu pilih opsi yang tersedia dan isi Catatan Pesanan sebelum memasukkannya ke keranjang.'],
            ['Bisakah memesan beberapa menu sekaligus?', 'Bisa. Masukkan semua menu ke keranjang, atur jumlahnya, lalu bayar dalam satu pesanan.'],
            ['Metode pembayaran apa saja yang tersedia?', 'Tunai di kasir, QRIS, dan Virtual Account BCA, BNI, BRI, atau Mandiri.'],
            ['Berapa lama batas waktu pembayaran?', 'QRIS berlaku 15 menit dan Virtual Account berlaku 24 jam. Kalau lewat batas waktu, pesanan dibatalkan otomatis dan kamu bisa memesan ulang.'],
            ['Saya sudah membayar, tapi statusnya belum berubah. Apa yang harus dilakukan?', 'Tunggu sebentar karena status diperbarui otomatis. Kalau belum berubah juga, kirim nomor pesanan dan bukti pembayaran lewat Chat dengan CS.'],
            ['Bagaimana cara melihat status pesanan?', 'Buka tab Pesanan. Statusnya berubah dari diterima, sedang dibuat, siap diambil, sampai selesai.'],
            ['Bagaimana cara mengambil pesanan?', 'Datang ke kasir saat status pesanan sudah siap diambil, lalu sebutkan nomor antreanmu.'],
            ['Di mana saya bisa melihat pesanan sebelumnya?', 'Buka tab Profil. Semua pesananmu ada di bagian Riwayat Pesanan.'],
            ['Bagaimana kalau pesanan saya salah atau ingin dibatalkan?', 'Hubungi kami lewat Chat dengan CS di halaman Bantuan dan sebutkan nomor pesananmu.'],
            ['Kapan poin saya masuk?', 'Poin masuk otomatis setelah pesanan dari aplikasi berstatus selesai. Poin tidak perlu diklaim.'],
            ['Kenapa saya tidak mendapat poin?', 'Poin hanya diberikan untuk pesanan lewat aplikasi yang sudah selesai. Beberapa menu mungkin tidak memberi poin. Cek label poin di menu sebelum memesan.'],
            ['Apa manfaat level member?', 'Poin menentukan level member. Potongan sesuai level langsung terpasang di keranjang.'],
            ['Apakah poin berkurang kalau dipakai belanja?', 'Tidak. Poin tidak ditukar atau dipotong saat belanja, tetapi dipakai untuk menentukan level membermu.'],
            ['Bagaimana cara mengganti password?', 'Buka tab Profil, pilih Pengaturan, lalu ganti password. Password baru minimal 8 karakter.'],
            ['Bagaimana cara menghubungi kami?', 'Ketuk Chat dengan CS di halaman Bantuan. Balasan dari tim kami akan muncul di chat yang sama.'],
        ];
        foreach ($faqs as $i => [$question, $answer]) {
            DB::table('faqs')->insert([
                'question' => $question,
                'answer' => $answer,
                'sort_order' => $i + 1,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('faqs');
        Schema::dropIfExists('store_settings');
    }
};
