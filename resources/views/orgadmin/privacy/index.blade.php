@extends('layouts.orgadmin')

@section('title', 'Account deletion requests')

@section('content')
<div class="max-w-5xl mx-auto space-y-6">
    <div>
        <a href="{{ route('admin.users.index') }}" class="text-sm text-gray-500 hover:text-gray-700">&larr; Users</a>
        <h2 class="mt-2 text-3xl font-bold text-gray-900">Account deletion requests</h2>
        <p class="mt-2 text-sm text-gray-600">When you approve, the person's name, email, phone, photo, messages, chats and submitted files are removed and they can't sign in. Grades, attendance, certificates (revoked) and payments are kept as "Deleted user". This can't be undone.</p>
    </div>

    <div class="bg-white rounded-lg shadow-sm border border-gray-200 divide-y divide-gray-100">
        <h3 class="px-5 py-3 text-sm font-semibold text-gray-700">Waiting for you ({{ $pending->count() }})</h3>
        @forelse($pending as $req)
        <div class="p-5 grid gap-4 md:grid-cols-[1fr_20rem]" x-data="{ reject: false }">
            <div>
                <p class="font-medium text-gray-900">{{ $req->user?->name }} <span class="text-sm font-normal text-gray-500">{{ $req->user?->email }} · {{ ucfirst($req->user?->role) }}</span></p>
                <p class="text-sm text-gray-500">Asked @date($req->created_at)</p>
                @if($req->reason)<p class="mt-2 text-sm text-gray-700">"{{ $req->reason }}"</p>@endif
                <a href="{{ route('admin.users.personal-data', $req->user_id) }}" class="mt-2 inline-block text-sm text-primary-700 hover:underline">Download their data first</a>
            </div>
            <div class="space-y-2">
                <form method="POST" action="{{ route('admin.privacy.approve', $req) }}" onsubmit="return confirm('Delete the personal data of {{ addslashes($req->user?->name) }}? This can\'t be undone.')">
                    @csrf
                    <button class="w-full px-4 py-2 bg-red-600 text-white rounded-lg text-sm font-semibold hover:bg-red-700">Approve and delete</button>
                </form>
                <button type="button" @click="reject = !reject" class="w-full px-4 py-2 border border-gray-300 rounded-lg text-sm text-gray-700 hover:bg-gray-50">Decline…</button>
                <form x-show="reject" x-cloak method="POST" action="{{ route('admin.privacy.reject', $req) }}" class="space-y-2">
                    @csrf
                    <textarea name="note" rows="2" required maxlength="1000" placeholder="Tell them why (they'll see this)" class="block w-full px-3 py-2 border border-gray-300 rounded-lg text-sm"></textarea>
                    <button class="w-full px-4 py-2 bg-gray-800 text-white rounded-lg text-sm font-semibold hover:bg-gray-900">Decline request</button>
                </form>
            </div>
        </div>
        @empty
        <p class="p-5 text-sm text-gray-500">No requests waiting.</p>
        @endforelse
    </div>

    @if($history->isNotEmpty())
    <div class="bg-white rounded-lg shadow-sm border border-gray-200">
        <h3 class="px-5 py-3 text-sm font-semibold text-gray-700 border-b border-gray-100">Earlier requests</h3>
        <table class="min-w-full text-sm">
            <tbody class="divide-y divide-gray-100">
                @foreach($history as $req)
                <tr>
                    <td class="px-5 py-2 text-gray-900">{{ $req->user?->name }}</td>
                    <td class="px-5 py-2 text-gray-500">@date($req->created_at)</td>
                    <td class="px-5 py-2"><span class="px-2 py-0.5 rounded-full text-xs font-medium {{ ['approved' => 'bg-red-100 text-red-800', 'rejected' => 'bg-gray-100 text-gray-700', 'cancelled' => 'bg-gray-100 text-gray-500'][$req->status] ?? '' }}">{{ ucfirst($req->status) }}</span></td>
                    <td class="px-5 py-2 text-gray-500">{{ $req->decider?->name }}{{ $req->note ? ' — ' . $req->note : '' }}</td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    @endif
</div>
@endsection
