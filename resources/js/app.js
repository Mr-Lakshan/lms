import './bootstrap';

import Alpine from 'alpinejs';

// Livewire ships with its own copy of Alpine and starts it on every page that
// contains a Livewire component. Starting a second copy breaks wire:model
// ("Detected multiple instances of Alpine running"), so only start ours on
// plain pages without Livewire.
//
// This module runs after the page has been parsed, so Livewire's script (if the
// page has one) has already defined window.Livewire by now.
if (!window.Livewire) {
    window.Alpine = Alpine;
    Alpine.start();
}
