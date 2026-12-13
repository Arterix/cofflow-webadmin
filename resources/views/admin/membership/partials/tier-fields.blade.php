@php $field = 'w-full rounded-md border border-primary-100 px-2 py-1.5 text-sm'; @endphp
<div>
    <label class="block text-xs text-gray-500 mb-1">Nama tier</label>
    <input name="name" required maxlength="50" value="{{ $tier->name ?? '' }}" placeholder="Contoh: Silver" class="{{ $field }}" />
</div>
<div>
    <label class="block text-xs text-gray-500 mb-1">Minimal poin</label>
    <input name="min_points" type="number" required min="0" step="1" inputmode="numeric"
        value="{{ $tier->min_points ?? '' }}" placeholder="Contoh: 200" class="{{ $field }}"
        onkeydown="if(['e','E','+','-','.',','].includes(event.key))event.preventDefault()" />
</div>