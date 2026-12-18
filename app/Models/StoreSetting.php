<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Info toko (satu baris) yang tampil di halaman Bantuan aplikasi customer. */
class StoreSetting extends Model
{
    protected $fillable = [
        'store_name', 'address', 'opening_hours', 'whatsapp', 'phone', 'email', 'instagram',
    ];

    protected $attributes = ['store_name' => 'Konco Space'];

    /** Baris yang ada, atau objek baru yang belum disimpan. */
    public static function current(): self
    {
        return static::query()->first() ?? new static();
    }
}
