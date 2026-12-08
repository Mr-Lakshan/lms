{{-- Flash messages for Livewire component updates. On a full page load the layout already shows them. --}}
@if(\Livewire\Livewire::isLivewireRequest())
@if (session()->has('success'))
<div class="mb-4 bg-green-50 border border-green-300 text-green-800 px-4 py-3 rounded-lg flex items-start" wire:key="flash-success-{{ md5(session('success')) }}">
    <svg class="w-5 h-5 mr-2 flex-shrink-0 mt-0.5" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"/></svg>
    <span>{{ session('success') }}</span>
</div>
@endif
@if (session()->has('error'))
<div class="mb-4 bg-red-50 border border-red-300 text-red-800 px-4 py-3 rounded-lg flex items-start" wire:key="flash-error-{{ md5(session('error')) }}">
    <svg class="w-5 h-5 mr-2 flex-shrink-0 mt-0.5" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zM8.707 7.293a1 1 0 00-1.414 1.414L8.586 10l-1.293 1.293a1 1 0 101.414 1.414L10 11.414l1.293 1.293a1 1 0 001.414-1.414L11.414 10l1.293-1.293a1 1 0 00-1.414-1.414L10 8.586 8.707 7.293z" clip-rule="evenodd"/></svg>
    <span>{{ session('error') }}</span>
</div>
@endif
@endif
