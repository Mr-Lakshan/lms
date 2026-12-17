@extends($panelLayout ?? 'layouts.student')

@section('title', 'Notification settings')

@section('content')
<div class="max-w-3xl mx-auto space-y-6">
    <div>
        <h2 class="text-3xl font-bold text-gray-900">Notification settings</h2>
        <p class="mt-2 text-sm text-gray-600">Choose what you hear about, in the app (the bell) and by email to {{ auth()->user()->email }}.</p>
    </div>

    <form method="POST" action="{{ route('notifications.preferences.update') }}" class="bg-white rounded-lg shadow-sm overflow-hidden">
        @csrf
        @method('PUT')
        <table class="min-w-full text-sm">
            <thead class="bg-gray-50">
                <tr class="text-xs font-medium text-gray-500 uppercase">
                    <th class="px-6 py-3 text-left">Notify me when…</th>
                    <th class="px-4 py-3 text-center w-24">In app</th>
                    <th class="px-4 py-3 text-center w-24">Email</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @foreach($types as $key => [$label, $description])
                <tr>
                    <td class="px-6 py-4">
                        <p class="font-medium text-gray-900">{{ $label }}</p>
                        <p class="text-xs text-gray-500">{{ $description }}</p>
                    </td>
                    <td class="px-4 py-4 text-center">
                        <input type="checkbox" name="prefs[{{ $key }}][database]" value="1" @checked($current[$key]['database'])
                            class="w-5 h-5 rounded border-gray-300 text-primary-600 focus:ring-primary-500" aria-label="{{ $label }} in app">
                    </td>
                    <td class="px-4 py-4 text-center">
                        <input type="checkbox" name="prefs[{{ $key }}][mail]" value="1" @checked($current[$key]['mail'])
                            class="w-5 h-5 rounded border-gray-300 text-primary-600 focus:ring-primary-500" aria-label="{{ $label }} by email">
                    </td>
                </tr>
                @endforeach
            </tbody>
        </table>
        <div class="px-6 py-4 bg-gray-50 border-t border-gray-100 flex items-center justify-between gap-4">
            <p class="text-xs text-gray-500">Important account emails (like password resets) are always sent.</p>
            <button type="submit" class="px-6 py-2.5 bg-primary-600 text-white rounded-lg font-semibold hover:bg-primary-700">Save settings</button>
        </div>
    </form>
</div>
@endsection
