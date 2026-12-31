{{--
    Top navigation links. Needs $links = [['route' => ..., 'match' => ..., 'label' => ..., 'badge' => ?int], ...]
    and $variant = 'desktop' | 'mobile'. Optional $wide = true: the menu has many links, so the mobile row stays until xl.
--}}
@if(($variant ?? 'desktop') === 'desktop')
    @foreach($links as $link)
    <a href="{{ route($link['route']) }}"
        class="inline-flex items-center px-1 pt-1 border-b-2 {{ request()->routeIs($link['match']) ? 'border-primary-600 text-gray-900' : 'border-transparent text-gray-500 hover:text-primary-600 hover:border-primary-300' }} text-sm font-medium transition duration-150 whitespace-nowrap">
        {{ __($link['label']) }}
        @if(! empty($link['badge']))
            <span class="ml-1.5 min-w-[1.25rem] px-1.5 py-0.5 rounded-full bg-primary-600 text-white text-[10px] font-bold leading-none text-center">{{ $link['badge'] > 99 ? '99+' : $link['badge'] }}</span>
        @endif
    </a>
    @endforeach
@else
    <div data-mobile-nav class="{{ ($wide ?? false) ? 'xl:hidden' : 'lg:hidden' }} border-t border-gray-100 overflow-x-auto">
        <div class="flex px-4 gap-5 text-sm font-medium whitespace-nowrap">
            @foreach($links as $link)
            <a href="{{ route($link['route']) }}"
                class="py-3 border-b-2 {{ request()->routeIs($link['match']) ? 'border-primary-600 text-gray-900' : 'border-transparent text-gray-500' }}">
                {{ __($link['label']) }}@if(! empty($link['badge'])) <span class="ml-1 px-1.5 py-0.5 rounded-full bg-primary-600 text-white text-[10px] font-bold">{{ $link['badge'] }}</span>@endif
            </a>
            @endforeach
        </div>
    </div>
@endif
