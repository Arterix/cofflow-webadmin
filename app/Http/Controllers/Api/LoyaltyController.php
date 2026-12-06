<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\LoyaltyService;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LoyaltyController extends Controller
{
    use ApiResponse;

    public function __construct(protected LoyaltyService $loyalty) {}

    public function summary(Request $request): JsonResponse
    {
        return $this->success($this->loyalty->summary($request->user()));
    }

    public function history(Request $request): JsonResponse
    {
        $items = $request->user()->pointTransactions()
            ->orderByDesc('id')
            ->limit(100)
            ->get(['id', 'type', 'points', 'balance_after', 'description', 'order_id', 'created_at']);

        return $this->success($items);
    }

    public function rewards(Request $request): JsonResponse
    {
        return $this->success([]);
    }

    public function redeem(Request $request, int $id): JsonResponse
    {
        return $this->error('Penukaran poin sudah tidak tersedia. Poin kini dipakai untuk naik tier.', 410);
    }

    public function vouchers(Request $request): JsonResponse
    {
        return $this->success([]);
    }
}
