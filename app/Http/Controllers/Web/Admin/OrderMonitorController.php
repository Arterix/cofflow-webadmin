<?php

namespace App\Http\Controllers\Web\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\OrderStatusLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class OrderMonitorController extends Controller
{
    /**
     * Alur status yang boleh (sama dengan aplikasi kasir).
     * completed dan cancelled adalah status akhir, tidak bisa diubah lagi.
     */
    public const TRANSITIONS = [
        'pending' => ['processing', 'cancelled'],
        'processing' => ['ready', 'cancelled'],
        'ready' => ['completed'],
    ];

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

        $nextStatuses = self::TRANSITIONS[$order->status] ?? [];
        $statusLabels = self::STATUS_LABELS;
        $statusVariants = self::STATUS_VARIANTS;

        return view('admin.orders.show', compact('order', 'nextStatuses', 'statusLabels', 'statusVariants'));
    }

    /**
     * Ubah status pesanan dari web admin (khusus akun admin).
     * Efek samping (kembalikan stok saat dibatalkan, poin saat selesai, notifikasi)
     * dijalankan otomatis oleh OrderObserver.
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

        $error = DB::transaction(function () use ($order, $data, $request) {
            // Kunci baris supaya tidak bentrok dengan kasir yang mengubah status bersamaan.
            $locked = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
            $allowed = self::TRANSITIONS[$locked->status] ?? [];

            if (! in_array($data['status'], $allowed, true)) {
                $from = self::STATUS_LABELS[$locked->status] ?? $locked->status;
                $to = self::STATUS_LABELS[$data['status']] ?? $data['status'];

                return "Status tidak bisa diubah dari {$from} ke {$to}.";
            }

            $locked->update(['status' => $data['status']]);

            OrderStatusLog::create([
                'order_id' => $locked->id,
                'status' => $data['status'],
                'changed_by' => $request->user()->id,
                'notes' => $data['notes'] ?? 'Diubah dari web admin',
            ]);

            return null;
        });

        if ($error) {
            return back()->withErrors(['status' => $error]);
        }

        return redirect()->route('admin.orders.show', $order)
            ->with('status', 'Status pesanan diubah menjadi ' . self::STATUS_LABELS[$data['status']]);
    }
}
