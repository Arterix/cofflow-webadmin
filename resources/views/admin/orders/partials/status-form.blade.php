{{-- Ubah status pesanan (khusus admin). Butuh $order, $statusLabels, $statusVariants dari controller. --}}
@php
$statusLabels = $statusLabels ?? [];
$statusVariants = $statusVariants ?? [];
@endphp
<div class="bg-white rounded-2xl border border-primary-100 p-5 shadow-sm text-sm">
    <div class="flex items-center justify-between gap-2 mb-3">
        <h2 class="font-display font-semibold text-primary">Ubah Status</h2>
        <span class="status-pill {{ $statusVariants[$order->status] ?? 'is-muted' }}">{{ $statusLabels[$order->status] ?? $order->status }}</span>
    </div>

    @error('status')
    <div class="mb-3 rounded-lg border border-alert bg-alert-50 px-3 py-2 text-xs text-alert">{{ $message }}</div>
    @enderror

    <form method="POST" action="{{ route('admin.orders.status.update', $order) }}" class="space-y-3"
        data-current="{{ $order->status }}"
        onsubmit="return window.confirmOrderStatus(this);">
        @csrf @method('PATCH')

        <div>
            <label for="order-status" class="block text-xs font-medium text-gray-500 mb-1">Status baru</label>
            <select id="order-status" name="status" required
                class="w-full rounded-lg border border-primary-100 bg-white px-3 py-2 text-sm text-primary focus:outline-none focus:ring-2 focus:ring-primary/20">
                @foreach ($statusLabels as $value => $label)
                <option value="{{ $value }}" @selected($value===$order->status)>
                    {{ $label }}{{ $value === $order->status ? ' (saat ini)' : '' }}
                </option>
                @endforeach
            </select>
        </div>

        <div>
            <label for="order-status-notes" class="block text-xs font-medium text-gray-500 mb-1">Catatan (opsional)</label>
            <input id="order-status-notes" name="notes" maxlength="255" placeholder="Misal: kasir salah pencet, pelanggan minta batal"
                class="w-full rounded-lg border border-primary-100 bg-white px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-primary/20" />
        </div>

        <button class="btn-action btn-edit btn-action-lg btn-action-block">Simpan Status</button>
    </form>

    <ul class="text-[11px] text-gray-500 mt-3 leading-relaxed list-disc pl-4 space-y-0.5">
        <li>Ke <b>Cancelled</b>: stok bahan dikembalikan.</li>
        <li>Dari <b>Cancelled</b> ke status lain: stok dipotong lagi (ditolak kalau stok kurang).</li>
        <li>Ke <b>Completed</b>: poin member masuk.</li>
        <li>Dari <b>Completed</b> ke status lain: poin yang sudah masuk ditarik kembali.</li>
    </ul>
</div>

<script>
    window.confirmOrderStatus = function(form) {
        var current = form.dataset.current;
        var next = form.status.value;
        if (next === current) {
            return true; // server akan menolak dengan pesan "status sudah ..."
        }
        var notes = [];
        if (next === 'cancelled') notes.push('Pesanan dibatalkan dan stok bahan dikembalikan.');
        if (current === 'cancelled') notes.push('Pesanan dipulihkan dan stok bahan dipotong lagi.');
        if (current === 'completed') notes.push('Poin yang sudah masuk ke customer akan ditarik kembali.');
        if (notes.length === 0) return true;
        return confirm(notes.join('\n') + '\n\nLanjutkan?');
    };
</script>