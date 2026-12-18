{{-- Ubah status pesanan (khusus admin). Butuh $order, $nextStatuses, $statusLabels, $statusVariants dari controller. --}}
@php
$nextStatuses = $nextStatuses ?? [];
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

    @if (empty($nextStatuses))
    <p class="text-xs text-gray-500">
        Pesanan sudah berstatus <b>{{ $statusLabels[$order->status] ?? $order->status }}</b>, status tidak bisa diubah lagi.
    </p>
    @else
    <form method="POST" action="{{ route('admin.orders.status.update', $order) }}" class="space-y-3"
        onsubmit="if (this.status.value === 'cancelled') { return confirm('Batalkan pesanan ini? Stok bahan akan dikembalikan dan poin tidak diberikan.'); } return true;">
        @csrf @method('PATCH')

        <div>
            <label for="order-status" class="block text-xs font-medium text-gray-500 mb-1">Status baru</label>
            <select id="order-status" name="status" required
                class="w-full rounded-lg border border-primary-100 bg-white px-3 py-2 text-sm text-primary focus:outline-none focus:ring-2 focus:ring-primary/20">
                @foreach ($statusLabels as $value => $label)
                @php $allowed = in_array($value, $nextStatuses, true); @endphp
                <option value="{{ $value }}"
                    @disabled(! $allowed)
                    @selected($value===$nextStatuses[0])>
                    {{ $label }}{{ $value === $order->status ? ' (saat ini)' : '' }}
                </option>
                @endforeach
            </select>
        </div>

        <div>
            <label for="order-status-notes" class="block text-xs font-medium text-gray-500 mb-1">Catatan (opsional)</label>
            <input id="order-status-notes" name="notes" maxlength="255" placeholder="Misal: stok habis, pelanggan minta batal"
                class="w-full rounded-lg border border-primary-100 bg-white px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-primary/20" />
        </div>

        <button class="btn-action btn-edit btn-action-lg btn-action-block">Simpan Status</button>
    </form>

    <p class="text-[11px] text-gray-500 mt-3 leading-relaxed">
        Alur: Pending → Processing → Ready → Completed.<br>
        Cancelled hanya bisa dari Pending atau Processing. Status yang abu-abu belum bisa dipilih.
    </p>
    @endif
</div>