@php $field = 'w-full rounded-md border border-primary-100 px-2 py-1.5 text-sm'; @endphp
<select name="membership_tier_id" required class="{{ $field }}">
    @foreach (\App\Models\LoyaltySetting::tiers() as $t)
    <option value="{{ $t->id }}" @selected(($benefit->membership_tier_id ?? null) === $t->id)>{{ $t->name }}</option>
    @endforeach
</select>
<input name="title" required maxlength="150" value="{{ $benefit->title ?? '' }}" placeholder="Contoh: Gratis kue saat ulang tahun" class="{{ $field }}" />
<textarea name="description" rows="2" maxlength="500" placeholder="Keterangan (opsional)" class="{{ $field }}">{{ $benefit->description ?? '' }}</textarea>