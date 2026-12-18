<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Faq;
use App\Models\StoreSetting;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;

/** Info toko dan FAQ aktif untuk halaman Bantuan. Publik: tidak berisi data pribadi. */
class AppInfoController extends Controller
{
    use ApiResponse;

    public function show(): JsonResponse
    {
        $store = StoreSetting::current();

        return $this->success([
            'store' => [
                'store_name' => $store->store_name,
                'address' => $store->address,
                'opening_hours' => $store->opening_hours,
                'whatsapp' => $store->whatsapp,
                'phone' => $store->phone,
                'email' => $store->email,
                'instagram' => $store->instagram,
            ],
            'faqs' => Faq::where('is_active', true)->ordered()->get(['id', 'question', 'answer']),
        ]);
    }
}
