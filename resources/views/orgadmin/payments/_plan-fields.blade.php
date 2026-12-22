@php $id = $plan?->id ?? 'new'; $selected = $plan ? $plan->courses->pluck('id')->all() : []; @endphp
<div x-data="{ access: @js($plan->access ?? 'all') }" class="space-y-4">
    <div class="grid sm:grid-cols-[1fr_160px_200px] gap-4">
        <div>
            <label for="name_{{ $id }}" class="{{ $label }}">Name</label>
            <input id="name_{{ $id }}" name="name" type="text" required maxlength="100" value="{{ $plan?->name }}" placeholder="All Access" class="{{ $field }}">
        </div>
        <div>
            <label for="price_{{ $id }}" class="{{ $label }}">Price ({{ $currency }})</label>
            <input id="price_{{ $id }}" name="price" type="number" step="0.01" min="1" required value="{{ $plan?->price }}" class="{{ $field }}">
        </div>
        <div>
            <label for="interval_{{ $id }}" class="{{ $label }}">Billing period</label>
            <select id="interval_{{ $id }}" name="interval_months" class="{{ $field }}">
                @foreach(\App\Models\SubscriptionPlan::INTERVALS as $m => $text)<option value="{{ $m }}" @selected(($plan->interval_months ?? 1) === $m)>{{ $text }}</option>@endforeach
            </select>
        </div>
    </div>
    <div>
        <label for="desc_{{ $id }}" class="{{ $label }}">Description</label>
        <input id="desc_{{ $id }}" name="description" type="text" maxlength="2000" value="{{ $plan?->description }}" placeholder="Every course, every certificate." class="{{ $field }}">
    </div>
    <fieldset>
        <legend class="{{ $label }}">Courses included</legend>
        <div class="flex flex-wrap gap-4 text-sm text-gray-700">
            <label class="flex items-center gap-2"><input type="radio" name="access" value="all" x-model="access" class="border-gray-300 text-primary-600 focus:ring-primary-500"> All courses (including new ones)</label>
            <label class="flex items-center gap-2"><input type="radio" name="access" value="selected" x-model="access" class="border-gray-300 text-primary-600 focus:ring-primary-500"> Only the courses I pick</label>
        </div>
        <div x-show="access === 'selected'" x-cloak class="mt-3 max-h-56 overflow-y-auto grid sm:grid-cols-2 gap-x-6 gap-y-1.5 p-3 rounded-lg border border-gray-200">
            @foreach($courses as $c)
            <label class="flex items-center gap-2 text-sm text-gray-700">
                <input type="checkbox" name="course_ids[]" value="{{ $c->id }}" class="rounded border-gray-300 text-primary-600 focus:ring-primary-500" @checked(in_array($c->id, $selected, true))>
                <span class="truncate">{{ $c->title }}</span>
            </label>
            @endforeach
        </div>
    </fieldset>
    <label class="flex items-center gap-2 text-sm text-gray-700">
        <input type="hidden" name="is_active" value="0">
        <input type="checkbox" name="is_active" value="1" class="rounded border-gray-300 text-primary-600 focus:ring-primary-500" @checked($plan->is_active ?? true)>
        Students can buy this plan
    </label>
</div>
