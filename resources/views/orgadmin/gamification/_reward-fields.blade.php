@php $id = $reward?->id ?? 'new'; @endphp
<div class="grid sm:grid-cols-[1fr_140px_140px] gap-3">
    <div>
        <label for="title_{{ $id }}" class="block text-sm font-medium text-gray-700 mb-1">Title</label>
        <input id="title_{{ $id }}" name="title" type="text" required maxlength="120" value="{{ $reward?->title }}" placeholder="One-day deadline extension" class="{{ $field }}">
    </div>
    <div>
        <label for="cost_{{ $id }}" class="block text-sm font-medium text-gray-700 mb-1">Cost (points)</label>
        <input id="cost_{{ $id }}" name="cost" type="number" required min="1" value="{{ $reward?->cost }}" class="{{ $field }}">
    </div>
    <div>
        <label for="stock_{{ $id }}" class="block text-sm font-medium text-gray-700 mb-1">Stock</label>
        <input id="stock_{{ $id }}" name="stock" type="number" min="0" value="{{ $reward?->stock }}" placeholder="Unlimited" class="{{ $field }}">
    </div>
</div>
<div>
    <label for="desc_{{ $id }}" class="block text-sm font-medium text-gray-700 mb-1">Description</label>
    <input id="desc_{{ $id }}" name="description" type="text" maxlength="1000" value="{{ $reward?->description }}" placeholder="What the student gets and how" class="{{ $field }}">
</div>
<div class="flex flex-wrap items-center gap-4">
    <fieldset class="flex flex-wrap gap-1.5">
        <legend class="sr-only">Icon</legend>
        @foreach($icons as $icon)
        <label class="cursor-pointer">
            <input type="radio" name="icon" value="{{ $icon }}" class="sr-only peer" @checked(($reward?->icon ?? '🎁') === $icon)>
            <span class="w-9 h-9 inline-flex items-center justify-center text-lg rounded-lg border border-gray-200 peer-checked:ring-2 peer-checked:ring-primary-500 peer-focus-visible:ring-2 hover:bg-gray-50">{{ $icon }}</span>
        </label>
        @endforeach
    </fieldset>
    <label class="flex items-center gap-2 text-sm text-gray-700">
        <input type="hidden" name="is_active" value="0">
        <input type="checkbox" name="is_active" value="1" class="rounded border-gray-300 text-primary-600 focus:ring-primary-500" @checked($reward?->is_active ?? true)>
        Students can redeem it
    </label>
</div>
