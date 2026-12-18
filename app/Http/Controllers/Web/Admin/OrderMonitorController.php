<?php

namespace App\Http\Controllers\Web\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\OrderStatusLog;
use App\Services\FcmService;
use App\Services\LoyaltyService;
use App\Services\StockService;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Throwable;

class OrderMonitorController extends Controller
{
    /** Nama status sama dengan filter dan badge di Order Monitor. */
    public const STATUS_LABELS = [
        'pending' => 'Pending',
        'processing' => 'Processing',
        'ready' => 'Ready',
        'completed' => 'Completed',
        'cancelled' => 'Cancelled',
    ];

    /** Warna badge (.status-pill) per status. */
    public const STATUS_VARIANTS = [
        'pending' => 'is-warning',
        'processing' => 'is-info',
        'ready' => 'is-success',
        'completed' => 'is-strong',
        'cancelled' => 'is-danger',
    ];

    public function __construct(
        protected StockService $stock,
        protected LoyaltyService $loyalty,
        protected FcmService $fcm,
    ) {}

    public function index(Request $request): View
    {
        $orders = Order::with(['user', 'items.menu'])
            ->when($request->query('status'), fn($q, $s) => $q->where('status', $s))
            ->when($request->query('type'), fn($q, $t) => $q->where('order_type', $t))
            ->when($request->query('date'), fn($q, $d) => $q->whereDate('created_at', $d))
            ->orderByRaw('DATE(created_at) ASC, queue_number ASC')
            ->paginate(20)
            ->withQueryString();

        return view('admin.orders.index', compact('orders'));
    }

    public function show(Order $order): View
    {
        $order->load(['user', 'cashier', 'items.menu', 'items.condiments', 'statusLogs.changedBy']);

        $statusLabels = self::STATUS_LABELS;
        $statusVariants = self::STATUS_VARIANTS;

        return view('admin.orders.show', compact('order', 'statusLabels', 'statusVariants'));
    }

    /**
     * Ubah status pesanan dari web admin (khusus akun admin).
     *
     * Admin boleh memindah ke status mana pun, termasuk mundur, untuk mengoreksi
     * salah pencet kasir. Efek sampingnya disesuaikan:
     * - ke Cancelled            : stok dikembalikan (OrderObserver)
     * - dari Cancelled ke lain  : stok dipotong lagi; ditolak kalau stok tidak cukup
     * - ke Completed            : poin member diberikan (OrderObserver)
     * - dari Completed ke lain  : poin yang sudah masuk ditarik kembali
     */
    public function updateStatus(Request $request, Order $order): RedirectResponse
    {
        abort_unless($request->user()?->isAdmin(), 403);

        $data = $request->validate([
            'status' => ['required', 'in:' . implode(',', array_keys(self::STATUS_LABELS))],
            'notes' => ['nullable', 'string', 'max:255'],
        ], [
            'status.required' => 'Pilih status baru.',
            'status.in' => 'Status tidak dikenal.',
        ]);

        $new = $data['status'];
        $admin = $request->user();
        $criticals = [];

        try {
            DB::transaction(function () use ($order, $new, $data, $admin, &$criticals) {
                // Kunci baris supaya tidak bentrok dengan kasir yang mengubah status bersamaan.
                $locked = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
                $old = $locked->status;

                if ($old === $new) {
                    throw new DomainException('Status pesanan sudah ' . self::STATUS_LABELS[$new] . '.');
                }

                // Pulihkan pesanan yang dibatalkan: potong stok lagi kalau sebelumnya sudah dikembalikan.
                if ($old === 'cancelled' && $locked->stock_restored_at !== null) {
                    $criticals = $this->stock->validateAndDeductForOrder($locked->load('items.condiments'));
                    $locked->forceFill(['stock_restored_at' => null])->saveQuietly();
                }

                // Batal selesai: tarik kembali poin yang sudah masuk ke customer.
                if ($old === 'completed') {
                    $this->loyalty->revokeForOrder($locked, $admin);
                }

                $locked->update(['status' => $new]);

                OrderStatusLog::create([
                    'order_id' => $locked->id,
                    'status' => $new,
                    'changed_by' => $admin->id,
                    'notes' => $data['notes'] ?? 'Diubah dari web admin (' . self::STATUS_LABELS[$old] . ' → ' . self::STATUS_LABELS[$new] . ')',
                ]);
            });
        } catch (DomainException $e) {
            return back()->withErrors(['status' => $e->getMessage()]);
        } catch (ValidationException $e) {
            // Dari StockService: stok bahan tidak cukup untuk memulihkan pesanan.
            $reason = collect($e->errors())->flatten()->first() ?? 'Stok tidak mencukupi.';

            return back()->withErrors(['status' => 'Pesanan tidak bisa dipulihkan. ' . $reason]);
        }

        foreach ($criticals as $ingredient) {
            try {
                $this->fcm->sendStockCriticalAlert($ingredient);
            } catch (Throwable) {
                // notifikasi stok kritis bersifat tambahan, jangan gagalkan perubahan status
            }
        }

        return redirect()->route('admin.orders.show', $order)
            ->with('status', 'Status pesanan diubah menjadi ' . self::STATUS_LABELS[$new]);
    }
}
