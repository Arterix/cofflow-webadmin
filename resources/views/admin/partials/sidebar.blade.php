@php
$navItems = [
['section' => 'Utama', 'route' => 'admin.dashboard', 'match' => 'admin.dashboard', 'label' => 'Dashboard', 'icon' => 'dashboard'],
['section' => 'Katalog & Stok', 'route' => 'admin.menus.index', 'match' => 'admin.menus.*', 'label' => 'Menu', 'icon' => 'restaurant_menu'],
['section' => 'Katalog & Stok', 'route' => 'admin.categories.index', 'match' => 'admin.categories.*', 'label' => 'Kategori', 'icon' => 'category'],
['section' => 'Katalog & Stok', 'route' => 'admin.condiments.index', 'match' => 'admin.condiments.*', 'label' => 'Opsi Tambahan', 'icon' => 'tune'],
['section' => 'Katalog & Stok', 'route' => 'admin.ingredients.index', 'match' => 'admin.ingredients.*','label' => 'Stok', 'icon' => 'inventory_2'],
['section' => 'Katalog & Stok', 'route' => 'admin.opnames.index', 'match' => 'admin.opnames.*', 'label' => 'Opname Stok', 'icon' => 'fact_check'],
['section' => 'Pelanggan & Penjualan', 'route' => 'admin.discounts.index', 'match' => 'admin.discounts.*', 'label' => 'Diskon', 'icon' => 'local_offer',
'default_tab' => 'product',
'children' => [
'product' => 'Diskon Produk',
'promo' => 'Kode Promo',
'event' => 'Event Diskon',
]],
['section' => 'Pelanggan & Penjualan', 'route' => 'admin.membership.index', 'match' => 'admin.membership.*', 'label' => 'Membership', 'icon' => 'loyalty',
'default_tab' => 'members',
'children' => [
'members' => 'Member',
'history' => 'Riwayat Poin',
'tiers' => 'Tier',
'settings' => 'Pengaturan Poin',
'reward' => 'Reward Poin',
'benefit' => 'Benefit',
]],
['section' => 'Pelanggan & Penjualan', 'route' => 'admin.orders.index', 'match' => 'admin.orders.*', 'label' => 'Order Monitor', 'icon' => 'receipt_long'],
['section' => 'Sistem', 'route' => 'admin.staff.index', 'match' => 'admin.staff.*', 'label' => 'Pegawai', 'icon' => 'groups'],
['section' => 'Sistem', 'route' => 'admin.report.index', 'match' => 'admin.report.*', 'label' => 'Laporan', 'icon' => 'assessment'],
['section' => 'Sistem', 'route' => 'admin.support.index', 'match' => 'admin.support.*', 'label' => 'Chat CS', 'icon' => 'support_agent'],
['section' => 'Sistem', 'route' => 'admin.help.index', 'match' => 'admin.help.*', 'label' => 'Info Toko & FAQ', 'icon' => 'help'],
];

// Owner memakai tampilan yang sama, tapi hanya boleh melihat Dashboard dan Laporan.
$isOwner = auth()->user()?->isOwner() ?? false;
if ($isOwner) {
$navItems = [
['section' => 'Utama', 'route' => 'owner.dashboard', 'match' => 'owner.dashboard', 'label' => 'Dashboard', 'icon' => 'dashboard'],
['section' => 'Utama', 'route' => 'owner.report', 'match' => 'owner.report', 'label' => 'Laporan', 'icon' => 'assessment'],
];
}
$homeRoute = $isOwner ? 'owner.dashboard' : 'admin.dashboard';

$closeOnMobile = "if(window.innerWidth<768)window.closeSidebar&&window.closeSidebar()";
    @endphp

    <aside id="sidebar"
    class="fixed md:static inset-y-0 left-0 z-40 w-64 bg-primary text-white shadow-xl
              flex flex-col -translate-x-full md:translate-x-0 transition-transform duration-200 ease-out">
    <div class="px-6 py-5 border-b border-white/10 flex items-center justify-between">
        <a href="{{ route($homeRoute) }}" class="flex items-center gap-2.5">
            <img src="{{ asset('images/logo-konco-space-white.webp') }}"
                alt="Konco Space"
                class="h-8 max-w-[170px] object-contain"
                onerror="this.style.display='none'; this.nextElementSibling.classList.remove('hidden'); this.nextElementSibling.classList.add('flex');" />
            <div class="hidden items-center gap-2">
                <span class="inline-flex h-8 w-8 items-center justify-center rounded-lg bg-accent text-primary font-display font-bold">K</span>
                <div>
                    <div class="font-display font-semibold text-base tracking-wide leading-none">Konco Space</div>
                    <p class="text-[10px] opacity-70 mt-1">{{ $isOwner ? 'Owner Dashboard' : 'Admin Dashboard' }}</p>
                </div>
            </div>
        </a>
        <button type="button" onclick="window.closeSidebar()" class="md:hidden p-1 -mr-1 text-white/80 hover:text-white" aria-label="Tutup menu">
            <x-icon name="close" class="h-6 w-6" />
        </button>
    </div>

    <nav class="flex-1 px-3 py-4 space-y-2 overflow-y-auto">
        @foreach (collect($navItems)->groupBy('section') as $section => $items)
        @php $sectionActive = $items->contains(fn ($i) => request()->routeIs($i['match'])); @endphp
        <details class="nav-section" @if ($sectionActive) open @endif>
            <summary class="flex items-center justify-between gap-3 px-4 py-2.5 rounded-lg text-sm font-semibold text-white/70 hover:text-white hover:bg-white/5 cursor-pointer list-none select-none transition">
                <span>{{ $section }}</span>
                <svg class="nav-chevron h-4 w-4 shrink-0 transition-transform" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                    <path d="M16.59 8.59 12 13.17 7.41 8.59 6 10l6 6 6-6z" />
                </svg>
            </summary>
            <div class="mt-1 space-y-1">
                @foreach ($items as $item)
                @php $isActive = request()->routeIs($item['match']); @endphp

                @if (! empty($item['children']))
                {{-- Menu dengan dropdown --}}
                @php $activeTab = request()->query('tab', $item['default_tab']); @endphp
                <details class="nav-group" @if ($isActive) open @endif>
                    <summary class="nav-link {{ $isActive ? 'active' : '' }} text-white/90 cursor-pointer list-none select-none">
                        <x-icon :name="$item['icon']" class="h-5 w-5 shrink-0" />
                        <span class="flex-1">{{ $item['label'] }}</span>
                        <svg class="nav-chevron h-4 w-4 shrink-0 transition-transform" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                            <path d="M16.59 8.59 12 13.17 7.41 8.59 6 10l6 6 6-6z" />
                        </svg>
                    </summary>
                    <div class="mt-1 ml-6 pl-3 border-l border-white/15 space-y-0.5">
                        @foreach ($item['children'] as $tabKey => $childLabel)
                        @php $childActive = $isActive && $activeTab === $tabKey; @endphp
                        <a href="{{ route($item['route'], ['tab' => $tabKey]) }}"
                            @if ($childActive) aria-current="page" @endif
                            onclick="{{ $closeOnMobile }}"
                            class="block px-3 py-2 rounded-lg text-sm transition {{ $childActive ? 'bg-white/15 font-semibold text-white' : 'text-white/75 hover:bg-white/10 hover:text-white' }}">
                            {{ $childLabel }}
                        </a>
                        @endforeach
                    </div>
                </details>
                @else
                <a href="{{ route($item['route']) }}"
                    @if ($isActive) aria-current="page" @endif
                    onclick="{{ $closeOnMobile }}"
                    class="nav-link {{ $isActive ? 'active' : '' }} text-white/90">
                    <x-icon :name="$item['icon']" class="h-5 w-5 shrink-0" />
                    <span>{{ $item['label'] }}</span>
                </a>
                @endif
                @endforeach
            </div>
        </details>
        @endforeach
    </nav>

    <form method="POST" action="{{ route('admin.logout') }}" class="px-3 pb-4">
        @csrf
        <button type="submit" class="w-full nav-link text-white/80 hover:text-white">
            <x-icon name="logout" class="h-5 w-5" />
            Keluar
        </button>
    </form>
    </aside>