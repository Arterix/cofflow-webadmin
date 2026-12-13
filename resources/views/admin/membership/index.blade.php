@extends('admin.layouts.app')

@section('title', 'Membership · Konco Space Admin')
@section('page_title', 'Membership & Poin')
@section('page_sub', 'Poin member, tier, potongan, dan benefit')

@php
$input = 'w-full rounded-lg border border-primary-100 px-3 py-2 text-sm';
$noTier = $settings->noTierLabel();
$cards = [
['label' => 'Total Member', 'value' => number_format($stats['members'], 0, ',', '.'), 'icon' => 'groups'],
['label' => 'Poin Tertunda', 'value' => number_format($stats['pending'], 0, ',', '.'), 'icon' => 'schedule'],
['label' => 'Poin Diberikan', 'value' => number_format($stats['earned'], 0, ',', '.'), 'icon' => 'flash_on'],
];
$typeLabel = [
'earn' => ['Dapat', 'is-success'],
'redeem' => ['Tukar (lama)', 'is-warning'],
'adjust' => ['Penyesuaian', 'is-muted'],
'reset' => ['Reset tahunan', 'is-info'],
];
@endphp

@section('content')
<div class="space-y-5">
    @unless ($settings->is_enabled)
    <div class="rounded-xl border border-alert bg-alert-50 px-4 py-3 text-sm text-alert">
        Program poin sedang <b>nonaktif</b>. Customer tidak mendapat poin dan potongan tier.
    </div>
    @endunless

    @if ($errors->any())
    <div class="rounded-xl border border-alert bg-alert-50 px-4 py-3 text-sm text-alert">
        {{ $errors->first() }}
    </div>
    @endif

    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
        @foreach ($cards as $c)
        <div class="rounded-2xl border-l-4 bg-white border-primary-100 p-5 shadow-sm">
            <div class="flex items-start justify-between">
                <div>
                    <p class="text-xs uppercase tracking-wide text-gray-500 font-medium">{{ $c['label'] }}</p>
                    <p class="mt-1 font-display text-2xl font-semibold text-primary">{{ $c['value'] }}</p>
                </div>
                <span class="inline-flex h-10 w-10 items-center justify-center rounded-xl bg-primary text-white">
                    <x-icon :name="$c['icon']" class="h-5 w-5" />
                </span>
            </div>
        </div>
        @endforeach
    </div>

    {{-- ============ MEMBERS ============ --}}
    @if ($tab === 'members')
    <form method="GET" class="flex gap-2 max-w-md">
        <input type="hidden" name="tab" value="members" />
        <input name="q" value="{{ request('q') }}" placeholder="Cari nama / email" class="{{ $input }}" />
        <button class="btn-action btn-info btn-action-lg">Cari</button>
    </form>

    <div class="bg-white rounded-2xl border border-primary-100 shadow-sm overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-sm min-w-[760px]">
                <thead class="bg-primary-50 text-xs uppercase text-primary">
                    <tr>
                        <th class="text-left px-4 py-3">Member</th>
                        <th class="text-center px-4 py-3">Tier</th>
                        <th class="text-right px-4 py-3">Poin</th>
                        <th class="text-right px-4 py-3">Poin Tertunda</th>
                        <th class="text-left px-4 py-3">Bergabung</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-primary-100">
                    @forelse ($members as $m)
                    @php $mTier = $settings->tierFor((int) $m->lifetime_points); @endphp
                    <tr>
                        <td class="px-4 py-3">
                            <div class="font-medium text-primary">{{ $m->name }}</div>
                            <div class="text-xs text-gray-500">{{ $m->email }}</div>
                        </td>
                        <td class="px-4 py-3 text-center"><span class="status-pill {{ $mTier ? 'is-strong' : 'is-muted' }}">{{ $mTier?->name ?? $noTier }}</span></td>
                        <td class="px-4 py-3 text-right font-semibold">{{ number_format($m->lifetime_points, 0, ',', '.') }}</td>
                        <td class="px-4 py-3 text-right text-gray-500">{{ (int) $m->pending_points > 0 ? '+'.number_format((int) $m->pending_points, 0, ',', '.') : '-' }}</td>
                        <td class="px-4 py-3 text-xs text-gray-500">{{ $m->created_at?->format('d/m/Y') }}</td>
                        <td class="px-4 py-3 text-right">
                            <details class="js-popover relative">
                                <summary class="btn-action btn-edit cursor-pointer list-none">Sesuaikan Poin</summary>
                                <form method="POST" action="{{ route('admin.membership.adjust', $m) }}" class="absolute left-1/2 -translate-x-1/2 mt-1 z-10 bg-white border border-primary-100 rounded-lg p-3 w-64 space-y-2 shadow-lg">
                                    @csrf
                                    <input name="points" type="number" step="1" required placeholder="+50 atau -20" class="w-full rounded-md border border-primary-100 px-2 py-1 text-sm" />
                                    <input name="reason" required maxlength="200" placeholder="Alasan (wajib)" class="w-full rounded-md border border-primary-100 px-2 py-1 text-sm" />
                                    <p class="text-[11px] text-gray-500">Poin minus mengurangi poin dan bisa menurunkan tier.</p>
                                    <button class="btn-action btn-edit btn-action-block">Simpan</button>
                                </form>
                            </details>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="6" class="px-4 py-10 text-center text-sm text-gray-500">Belum ada member</td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{-- ============ HISTORY ============ --}}
    @elseif ($tab === 'history')
    <div class="bg-white rounded-2xl border border-primary-100 shadow-sm overflow-hidden">
        <div class="px-4 py-3 border-b border-primary-100">
            <h3 class="font-display font-semibold text-primary">Poin Tertunda</h3>
            <p class="text-xs text-gray-500">Pesanan dari aplikasi yang belum selesai. Poin masuk saat status <b>selesai</b>, batal otomatis jika pesanan dibatalkan.</p>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm min-w-[640px]">
                <thead class="bg-primary-50 text-xs uppercase text-primary">
                    <tr>
                        <th class="text-left px-4 py-3">Waktu Pesan</th>
                        <th class="text-left px-4 py-3">Member</th>
                        <th class="text-left px-4 py-3">Pesanan</th>
                        <th class="text-center px-4 py-3">Status</th>
                        <th class="text-right px-4 py-3">Poin</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-primary-100">
                    @forelse ($pendingOrders as $o)
                    <tr>
                        <td class="px-4 py-3 text-xs text-gray-500 whitespace-nowrap">{{ $o->created_at->format('d/m/Y H:i') }}</td>
                        <td class="px-4 py-3 font-medium text-primary">{{ $o->user?->name ?? '-' }}</td>
                        <td class="px-4 py-3"><a href="{{ route('admin.orders.show', $o->id) }}" class="text-primary underline">#{{ $o->id }}</a></td>
                        <td class="px-4 py-3 text-center"><span class="status-pill is-muted">Menunggu selesai</span></td>
                        <td class="px-4 py-3 text-right font-semibold text-gray-500">+{{ number_format((int) $o->points_base, 0, ',', '.') }}</td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="5" class="px-4 py-6 text-center text-sm text-gray-500">Tidak ada poin tertunda</td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="bg-white rounded-2xl border border-primary-100 shadow-sm overflow-hidden">
        <div class="px-4 py-3 border-b border-primary-100">
            <h3 class="font-display font-semibold text-primary">Riwayat Transaksi Poin</h3>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm min-w-[760px]">
                <thead class="bg-primary-50 text-xs uppercase text-primary">
                    <tr>
                        <th class="text-left px-4 py-3">Waktu</th>
                        <th class="text-left px-4 py-3">Member</th>
                        <th class="text-center px-4 py-3">Jenis</th>
                        <th class="text-left px-4 py-3">Keterangan</th>
                        <th class="text-right px-4 py-3">Poin</th>
                        <th class="text-right px-4 py-3">Total Poin</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-primary-100">
                    @forelse ($transactions as $t)
                    @php [$tl, $tc] = $typeLabel[$t->type] ?? [$t->type, '']; @endphp
                    <tr>
                        <td class="px-4 py-3 text-xs text-gray-500 whitespace-nowrap">{{ $t->created_at->format('d/m/Y H:i') }}</td>
                        <td class="px-4 py-3 font-medium text-primary">{{ $t->user?->name ?? '-' }}</td>
                        <td class="px-4 py-3 text-center"><span class="status-pill {{ $tc }}">{{ $tl }}</span></td>
                        <td class="px-4 py-3 text-gray-600">
                            {{ $t->description }}
                            @if ($t->order_id)
                            · <a href="{{ route('admin.orders.show', $t->order_id) }}" class="text-primary underline">lihat order</a>
                            @endif
                            @if ($t->creator)<span class="text-xs text-gray-400">(oleh {{ $t->creator->name }})</span>@endif
                        </td>
                        <td class="px-4 py-3 text-right font-semibold {{ $t->points >= 0 ? 'text-green-700' : 'text-alert' }}">{{ $t->points > 0 ? '+' : '' }}{{ number_format($t->points, 0, ',', '.') }}</td>
                        <td class="px-4 py-3 text-right">{{ number_format($t->balance_after, 0, ',', '.') }}</td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="6" class="px-4 py-10 text-center text-sm text-gray-500">Belum ada transaksi poin</td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{-- ============ TIER ============ --}}
    @elseif ($tab === 'tiers')
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-5">
        <div class="lg:col-span-2 bg-white rounded-2xl border border-primary-100 shadow-sm overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-sm min-w-[560px]">
                    <thead class="bg-primary-50 text-xs uppercase text-primary">
                        <tr>
                            <th class="text-left px-4 py-3">Tier</th>
                            <th class="text-right px-4 py-3">Minimal Poin</th>
                            <th class="text-right px-4 py-3">Member</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-primary-100">
                        <tr class="bg-secondary-light">
                            <td class="px-4 py-3"><span class="status-pill is-muted">{{ $noTier }}</span></td>
                            <td class="px-4 py-3 text-right text-gray-500">
                                {{ $tiers->isEmpty() ? 'Semua member' : '< '.number_format($tiers->first()->min_points, 0, ',', '.') }}
                            </td>
                            <td class="px-4 py-3 text-right">{{ $tierCounts->get(0, 0) }}</td>
                            <td class="px-4 py-3 text-right text-xs text-gray-400">Otomatis</td>
                        </tr>
                        @foreach ($tiers as $t)
                        <tr>
                            <td class="px-4 py-3"><span class="status-pill is-strong">{{ $t->name }}</span></td>
                            <td class="px-4 py-3 text-right font-semibold">≥ {{ number_format($t->min_points, 0, ',', '.') }}</td>
                            <td class="px-4 py-3 text-right">{{ $tierCounts->get($t->id, 0) }}</td>
                            <td class="px-4 py-3 text-right">
                                <div class="table-actions">
                                    <details class="js-popover relative">
                                        <summary class="btn-action btn-edit cursor-pointer list-none">Edit</summary>
                                        <form method="POST" action="{{ route('admin.membership.tiers.update', $t) }}" class="absolute right-0 mt-1 z-10 bg-white border border-primary-100 rounded-lg p-3 w-64 space-y-2 shadow-lg text-left">
                                            @csrf @method('PUT')
                                            @include('admin.membership.partials.tier-fields', ['tier' => $t])
                                            <button class="btn-action btn-edit btn-action-block">Simpan</button>
                                        </form>
                                    </details>
                                    <form method="POST" action="{{ route('admin.membership.tiers.destroy', $t) }}" onsubmit="return confirm('Hapus tier {{ $t->name }}? Benefit tier ini ikut terhapus.')">
                                        @csrf @method('DELETE')
                                        <button class="btn-action btn-delete">Hapus</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if ($tiers->isEmpty())
            <p class="px-4 py-4 text-sm text-gray-500 border-t border-primary-100">Belum ada tier. Semua member berstatus {{ $noTier }}.</p>
            @endif
        </div>

        <div class="space-y-5">
            <div class="bg-white rounded-2xl border border-primary-100 p-5 shadow-sm">
                <h3 class="font-display font-semibold text-primary mb-3">Tambah Tier</h3>
                <form method="POST" action="{{ route('admin.membership.tiers.store') }}" class="space-y-3">
                    @csrf
                    @include('admin.membership.partials.tier-fields', ['tier' => null])
                    <button class="btn-action btn-add btn-action-lg btn-action-block">Simpan</button>
                </form>
            </div>

            <div class="bg-primary-50 rounded-2xl border border-primary-100 p-5 text-sm text-gray-700 space-y-2">
                <h3 class="font-display font-semibold text-primary">Cara tier ditentukan</h3>
                <ol class="list-decimal pl-4 space-y-1.5">
                    <li>Member masuk tier dengan minimal poin <b>tertinggi</b> yang sudah dicapai.</li>
                    <li>Poin di bawah tier terendah = <b>{{ $noTier }}</b> (label bisa diubah di Pengaturan Poin).</li>
                    <li>Minimal poin berupa angka bulat ≥ 0 dan tidak boleh sama antar tier.</li>
                    <li>Potongan harga tiap tier diatur di <b>Reward Poin</b>, benefit di <b>Benefit</b>.</li>
                </ol>
            </div>
        </div>
    </div>

    {{-- ============ SETTINGS ============ --}}
    @elseif ($tab === 'settings')
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-5">
        <form method="POST" action="{{ route('admin.membership.settings.update') }}" class="lg:col-span-2 bg-white rounded-2xl border border-primary-100 p-6 shadow-sm space-y-5">
            @csrf @method('PUT')

            <label class="flex items-center gap-2 text-sm font-medium text-primary">
                <input type="checkbox" name="is_enabled" value="1" @checked($settings->is_enabled) />
                Program poin aktif
            </label>

            <div>
                <h3 class="font-display font-semibold text-primary mb-2">Perolehan Poin</h3>
                <label class="block text-sm text-gray-600 mb-1">Harga minimal produk agar dapat 1 poin (Rp)</label>
                <input name="min_item_price" type="number" min="0" step="500" value="{{ old('min_item_price', $settings->min_item_price) }}" required class="{{ $input }} max-w-xs" />
                <p class="text-xs text-gray-500 mt-1">Setiap 1 produk dengan harga menu ≥ nilai ini mendapat 1 poin. Menu yang punya "poin per item" sendiri (atur di form menu) memakai nilai tersebut.</p>
            </div>

            <div>
                <h3 class="font-display font-semibold text-primary mb-2">Member Tanpa Tier</h3>
                <label class="block text-sm text-gray-600 mb-1">Label untuk member yang belum mencapai tier mana pun</label>
                <input name="no_tier_label" maxlength="50" value="{{ old('no_tier_label', $settings->noTierLabel()) }}" required class="{{ $input }} max-w-xs" />
            </div>

            <div>
                <h3 class="font-display font-semibold text-primary mb-2">Reset Poin Tahunan</h3>
                <label class="flex items-center gap-2 text-sm text-gray-700">
                    <input type="checkbox" name="yearly_reset_enabled" value="1" @checked($settings->yearly_reset_enabled) />
                    Reset poin semua member ke 0 setiap 1 Januari
                </label>
                <p class="text-xs text-gray-500 mt-1">
                    Karena tier mengikuti poin, member kembali ke {{ $noTier }} setelah reset.
                    @if ($settings->last_reset_year) Reset terakhir dicatat untuk tahun {{ $settings->last_reset_year }}. @endif
                </p>
            </div>

            <div class="flex justify-end">
                <button class="btn-action btn-edit btn-action-lg">Simpan Pengaturan</button>
            </div>
        </form>

        <div class="bg-primary-50 rounded-2xl border border-primary-100 p-5 text-sm text-gray-700 space-y-3 h-fit">
            <h3 class="font-display font-semibold text-primary">Cara poin dihitung</h3>
            <ol class="list-decimal pl-4 space-y-1.5">
                <li>Hanya pesanan dari <b>aplikasi customer</b> yang mendapat poin. Walk-in di kasir tidak.</li>
                <li>Setiap 1 produk dengan harga menu ≥ Rp {{ number_format($settings->min_item_price, 0, ',', '.') }} = <b>1 poin</b>. Di bawah itu tidak dapat poin.</li>
                <li>Jika menu punya <b>poin per item</b> sendiri, nilai itu yang dipakai.</li>
                <li>Diskon produk/event, kode promo, dan potongan tier tidak mengubah jumlah poin.</li>
                <li>Poin masuk saat pesanan berstatus <b>selesai</b> (completed).</li>
            </ol>
            <p class="text-xs text-gray-500">Contoh: 2 Latte Rp 27.000 + 1 Croissant Rp 15.000 + 1 Air Mineral Rp 5.000 → 2 + 1 + 0 = 3 poin.</p>
        </div>
    </div>

    {{-- ============ REWARD POIN (potongan per tier) ============ --}}
    @elseif ($tab === 'reward')
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-5">
        <form method="POST" action="{{ route('admin.membership.tier-discounts.update') }}" class="lg:col-span-2 bg-white rounded-2xl border border-primary-100 p-6 shadow-sm space-y-4">
            @csrf @method('PUT')
            <h3 class="font-display font-semibold text-primary">Potongan Harga per Tier</h3>
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="text-xs uppercase text-gray-500">
                        <tr>
                            <th class="text-left py-2">Tier</th>
                            <th class="text-left py-2">Minimal poin</th>
                            <th class="text-left py-2">Potongan per transaksi (%)</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-primary-100">
                        <tr>
                            <td class="py-2"><span class="status-pill is-muted">{{ $noTier }}</span></td>
                            <td class="py-2 text-gray-500">-</td>
                            <td class="py-2 text-gray-500">0 (tanpa potongan)</td>
                        </tr>
                        @foreach ($tiers as $t)
                        <tr>
                            <td class="py-2"><span class="status-pill is-strong">{{ $t->name }}</span></td>
                            <td class="py-2 text-gray-500">{{ number_format($t->min_points, 0, ',', '.') }}</td>
                            <td class="py-2"><input name="discounts[{{ $t->id }}]" type="number" min="0" max="100" step="0.5" value="{{ old('discounts.'.$t->id, $t->discount_percent + 0) }}" required class="{{ $input }} max-w-[140px]" /></td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if ($tiers->isEmpty())
            <p class="text-sm text-gray-500">Belum ada tier. Tambahkan dulu di submenu <a href="{{ route('admin.membership.index', ['tab' => 'tiers']) }}" class="text-primary underline">Tier</a>.</p>
            @else
            <div class="flex justify-end">
                <button class="btn-action btn-edit btn-action-lg">Simpan Potongan</button>
            </div>
            @endif
        </form>

        <div class="bg-primary-50 rounded-2xl border border-primary-100 p-5 text-sm text-gray-700 space-y-2 h-fit">
            <h3 class="font-display font-semibold text-primary">Cara potongan dihitung</h3>
            <ol class="list-decimal pl-4 space-y-1.5">
                <li>Hanya untuk pesanan dari <b>aplikasi customer</b>.</li>
                <li>Dihitung dari subtotal setelah diskon produk/event.</li>
                <li>Tidak digabung dengan kode promo: sistem memakai potongan yang <b>lebih besar</b>.</li>
                <li>Isi 0 jika tier tidak mendapat potongan.</li>
            </ol>
        </div>
    </div>

    {{-- ============ BENEFIT ============ --}}
    @elseif ($tab === 'benefit')
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-5">
        <div class="lg:col-span-2 space-y-4">
            @forelse ($tiers as $t)
            <div class="bg-white rounded-2xl border border-primary-100 shadow-sm">
                <div class="px-4 py-3 border-b border-primary-100 flex items-center gap-2">
                    <span class="status-pill is-strong">{{ $t->name }}</span>
                    <span class="text-xs text-gray-500">Potongan {{ $t->discount_percent + 0 }}% per transaksi</span>
                </div>
                <ul class="divide-y divide-primary-100">
                    @forelse ($benefits->where('membership_tier_id', $t->id) as $b)
                    <li class="px-4 py-3 flex items-start justify-between gap-3">
                        <div>
                            <div class="font-medium text-primary">
                                {{ $b->title }}
                                @unless ($b->is_active)<span class="status-pill is-muted">Nonaktif</span>@endunless
                            </div>
                            @if ($b->description)<div class="text-xs text-gray-500">{{ $b->description }}</div>@endif
                        </div>
                        <div class="table-actions">
                            <details class="js-popover relative">
                                <summary class="btn-action btn-edit cursor-pointer list-none">Edit</summary>
                                <form method="POST" action="{{ route('admin.membership.benefits.update', $b) }}" class="absolute right-0 mt-1 z-10 bg-white border border-primary-100 rounded-lg p-3 w-72 space-y-2 shadow-lg">
                                    @csrf @method('PUT')
                                    @include('admin.membership.partials.benefit-fields', ['benefit' => $b])
                                    <button class="btn-action btn-edit btn-action-block">Simpan</button>
                                </form>
                            </details>
                            <form method="POST" action="{{ route('admin.membership.benefits.toggle', $b) }}" class="inline">
                                @csrf @method('PATCH')
                                <button class="btn-action {{ $b->is_active ? 'btn-info' : 'btn-add' }}">{{ $b->is_active ? 'Nonaktifkan' : 'Aktifkan' }}</button>
                            </form>
                            <form method="POST" action="{{ route('admin.membership.benefits.destroy', $b) }}" class="inline" onsubmit="return confirm('Hapus benefit ini?')">
                                @csrf @method('DELETE')
                                <button class="btn-action btn-delete">Hapus</button>
                            </form>
                        </div>
                    </li>
                    @empty
                    <li class="px-4 py-4 text-sm text-gray-500">Belum ada benefit</li>
                    @endforelse
                </ul>
            </div>
            @empty
            <div class="bg-white rounded-2xl border border-primary-100 p-5 shadow-sm text-sm text-gray-500">
                Belum ada tier. Tambahkan dulu di submenu <a href="{{ route('admin.membership.index', ['tab' => 'tiers']) }}" class="text-primary underline">Tier</a>.
            </div>
            @endforelse
        </div>

        @if ($tiers->isNotEmpty())
        <div class="bg-white rounded-2xl border border-primary-100 p-5 shadow-sm h-fit">
            <h3 class="font-display font-semibold text-primary mb-3">Tambah Benefit</h3>
            <form method="POST" action="{{ route('admin.membership.benefits.store') }}" class="space-y-3">
                @csrf
                @include('admin.membership.partials.benefit-fields', ['benefit' => null])
                <button class="btn-action btn-add btn-action-lg btn-action-block">Simpan</button>
            </form>
            <p class="text-xs text-gray-500 mt-3">Benefit tampil di aplikasi customer. Pemberiannya dilakukan manual oleh staf.</p>
        </div>
        @endif
    </div>
    @endif
</div>
@endsection