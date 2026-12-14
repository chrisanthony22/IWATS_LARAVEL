{{-- resources/views/layouts/topbar.blade.php — slim top bar: hamburger, terminal + load, theme toggle, user menu --}}
@php
    $data = app(\App\Services\DataService::class);

    $userTypeName = $data->getUserTypes()
        ->firstWhere('ID', (int) Auth::user()->usertype_id)?->UserType;

    // Terminal name + current load, only for Ticketing / OIC / OIC 2 users that have a terminal (null for everyone else)
    $terminalLoad = $data->getTerminalLoadFor(
        (int) Auth::user()->usertype_id,
        (int) (Auth::user()->agent_group_id ?? 0)
    );

    $chevron = 'M5.293 7.293a1 1 0 011.414 0L10 10.586l3.293-3.293a1 1 0 111.414 1.414l-4 4a1 1 0 01-1.414 0l-4-4a1 1 0 010-1.414z';

    // Switches between light and dark and remembers the choice
    $themeToggle = "var c=document.documentElement.getAttribute('data-theme'),t=(c==='dark')?'light':'dark';document.documentElement.setAttribute('data-theme',t);try{localStorage.setItem('theme',t)}catch(e){};window.dispatchEvent(new Event('themechange'))";
@endphp

<header class="t-nav sticky top-0 z-30">
    <div class="flex h-14 items-center justify-between gap-3 px-4 sm:px-6">

        {{-- Left: hamburger (mobile) / collapse toggle (desktop) + terminal and load --}}
        <div class="flex min-w-0 items-center gap-2">
            <button type="button" @click="mobile = true" aria-label="Open menu"
                    class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-lg transition hover:bg-white/10 lg:hidden">
                <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 12h16M4 18h16" />
                </svg>
            </button>
            <button type="button" @click="collapsed = ! collapsed" aria-label="Toggle sidebar"
                    class="hidden h-9 w-9 shrink-0 items-center justify-center rounded-lg transition hover:bg-white/10 lg:inline-flex">
                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 12h10M4 18h16" />
                </svg>
            </button>

            @if ($terminalLoad)
                @php $loadAmount = number_format($terminalLoad['load'], 2); @endphp
                {{-- one line on purpose: white-space:pre keeps the extra spaces between the words --}}
                <div class="ms-1 min-w-0 overflow-hidden text-sm font-semibold" style="white-space:pre;text-overflow:ellipsis"
                     title="{{ $terminalLoad['name'] }} -  [ LOAD :     {{ $loadAmount }} ]">{{ $terminalLoad['name'] }} -  [ LOAD :     <span class="tabular-nums {{ $terminalLoad['load'] < 0 ? 'text-red-300' : '' }}">{{ $loadAmount }}</span> ]</div>
            @endif
        </div>

        {{-- Right: theme + user --}}
        <div class="flex shrink-0 items-center gap-1">
            <button type="button" title="Switch theme (light / dark)" aria-label="Switch theme"
                    onclick="{{ $themeToggle }}"
                    class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-lg transition hover:bg-white/10">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <circle cx="12" cy="12" r="9"/><path d="M12 3a9 9 0 0 1 0 18z" fill="currentColor"/>
                </svg>
            </button>

            <x-dropdown align="right" width="48">
                <x-slot name="trigger">
                    <button class="inline-flex items-center rounded-lg px-3 py-1.5 text-sm transition hover:bg-white/10 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-200">
                        <div class="flex items-center gap-2">
                            <x-avatar :user="auth()->user()" :size="32" class="me-2" />
                            <span>{{ Auth::user()->name }}</span>
                            @if ($userTypeName)
                                <span class="hidden rounded-full border border-white/40 px-2 py-0.5 text-[11px] sm:inline">{{ $userTypeName }}</span>
                            @endif
                        </div>
                        <div class="ms-1">
                            <svg class="h-4 w-4 fill-current" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20">
                                <path fill-rule="evenodd" d="{{ $chevron }}" clip-rule="evenodd" />
                            </svg>
                        </div>
                    </button>
                </x-slot>

                <x-slot name="content">
                    <x-dropdown-link :href="route('profile.edit')">{{ __('Profile') }}</x-dropdown-link>

                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <x-dropdown-link :href="route('logout')"
                                onclick="event.preventDefault(); this.closest('form').submit();">
                            {{ __('Log Out') }}
                        </x-dropdown-link>
                    </form>
                </x-slot>
            </x-dropdown>
        </div>
    </div>
</header>