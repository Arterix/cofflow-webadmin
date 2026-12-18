@extends('admin.layouts.app')

@section('title', 'Info Toko & FAQ · Konco Space Admin')
@section('page_title', 'Info Toko & FAQ')
@section('page_sub', 'Isi halaman Bantuan di aplikasi customer')

@php $input = 'w-full rounded-lg border border-primary-100 px-3 py-2 text-sm'; @endphp

@section('content')
<div class="grid grid-cols-1 lg:grid-cols-3 gap-5">
    <div class="lg:col-span-2 space-y-5">
        <div class="bg-white rounded-2xl border border-primary-100 shadow-sm overflow-hidden">
            <div class="px-4 py-3 border-b border-primary-100">
                <h2 class="font-display font-semibold text-primary">Pertanyaan Umum</h2>
                <p class="text-xs text-gray-500">Angka urutan kecil tampil lebih dulu. FAQ yang disembunyikan tidak terlihat oleh customer.</p>
            </div>
            <ul class="divide-y divide-primary-100">
                @forelse ($faqs as $faq)
                    <li class="p-4 {{ $faq->is_active ? '' : 'bg-primary-50' }}">
                        <form id="faq-{{ $faq->id }}" method="POST" action="{{ route('admin.help.faqs.update', $faq) }}" class="space-y-3">
                            @csrf @method('PUT')
                            <div class="flex gap-3">
                                <input type="number" name="sort_order" min="0" max="9999" required value="{{ $faq->sort_order }}"
                                       aria-label="Urutan" class="w-20 rounded-lg border border-primary-100 px-3 py-2 text-sm" />
                                <input name="question" required maxlength="200" value="{{ $faq->question }}" aria-label="Pertanyaan" class="{{ $input }}" />
                            </div>
                            <textarea name="answer" rows="2" required maxlength="2000" aria-label="Jawaban" class="{{ $input }}">{{ $faq->answer }}</textarea>
                        </form>
                        <div class="table-actions mt-3">
                            @unless ($faq->is_active)
                                <span class="text-xs text-gray-500">Disembunyikan</span>
                            @endunless
                            <button form="faq-{{ $faq->id }}" class="btn-action btn-edit">Simpan</button>
                            <form method="POST" action="{{ route('admin.help.faqs.toggle', $faq) }}" class="inline">
                                @csrf @method('PATCH')
                                <button class="btn-action btn-edit">{{ $faq->is_active ? 'Sembunyikan' : 'Tampilkan' }}</button>
                            </form>
                            <form method="POST" action="{{ route('admin.help.faqs.destroy', $faq) }}" class="inline" onsubmit="return confirm('Hapus FAQ ini?')">
                                @csrf @method('DELETE')
                                <button class="btn-action btn-delete">Hapus</button>
                            </form>
                        </div>
                    </li>
                @empty
                    <li class="px-4 py-10 text-center text-sm text-gray-500">Belum ada FAQ</li>
                @endforelse
            </ul>
        </div>

        <div class="bg-white rounded-2xl border border-primary-100 shadow-sm p-5">
            <h2 class="font-display font-semibold text-primary mb-3">Tambah FAQ</h2>
            <form method="POST" action="{{ route('admin.help.faqs.store') }}" class="space-y-3">
                @csrf
                <input name="question" placeholder="Pertanyaan" aria-label="Pertanyaan baru" required maxlength="200" value="{{ old('question') }}" class="{{ $input }}" />
                <textarea name="answer" rows="3" placeholder="Jawaban" aria-label="Jawaban baru" required maxlength="2000" class="{{ $input }}">{{ old('answer') }}</textarea>
                <button class="btn-action btn-add btn-action-lg">Tambah</button>
            </form>
        </div>
    </div>

    <div class="bg-white rounded-2xl border border-primary-100 shadow-sm p-5 self-start">
        <h2 class="font-display font-semibold text-primary">Info Toko</h2>
        <p class="text-xs text-gray-500 mb-3">Kontak yang dikosongkan tidak ditampilkan di aplikasi.</p>
        <form method="POST" action="{{ route('admin.help.store.update') }}" class="space-y-3">
            @csrf @method('PUT')
            @foreach ([
                'store_name' => ['Nama toko', 'text', 100, ''],
                'opening_hours' => ['Jam buka', 'text', 200, 'Contoh: Setiap hari, 08.00-22.00'],
                'address' => ['Alamat', 'text', 300, ''],
                'whatsapp' => ['WhatsApp', 'tel', 25, 'Contoh: 081234567890'],
                'phone' => ['Telepon', 'tel', 20, ''],
                'email' => ['Email', 'email', 150, ''],
                'instagram' => ['Instagram', 'text', 50, 'Username tanpa @'],
            ] as $name => [$label, $type, $max, $hint])
                <label class="block text-sm">
                    <span class="block text-xs text-gray-500 mb-1">{{ $label }}</span>
                    <input type="{{ $type }}" name="{{ $name }}" maxlength="{{ $max }}" placeholder="{{ $hint }}"
                           value="{{ old($name, $store->$name) }}" @required($name === 'store_name') class="{{ $input }}" />
                </label>
            @endforeach
            <button class="btn-action btn-add btn-action-lg btn-action-block">Simpan</button>
        </form>
    </div>
</div>
@endsection
