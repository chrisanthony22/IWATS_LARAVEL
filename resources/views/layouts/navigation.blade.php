{{-- resources/views/layouts/navigation.blade.php  — SIDEBAR (replaces the old top nav) --}}
@php
    /*
     | MENU DEFINITION  (same as before, plus an 'icon' per group)
     | 'module' = ModuleKey from IWMS_Modules (Access::can) · null = always visible
     | 'route'  = route name, or null for a "#" placeholder
     | 'active' = route patterns that highlight the item
     */
    $menu = [
        [
            'label'  => 'Dashboard', 'icon' => 'dashboard',
            'active' => ['dashboard', 'dashboard.*', 'agent-sales.dashboard'],
            'items'  => [
                ['label' => 'Dashboard (Main Overview)', 'route' => 'dashboard',             'module' => 'dashboard',   'active' => ['dashboard']],
                ['label' => 'Agent Sales Dashboard',     'route' => 'agent-sales.dashboard', 'module' => 'agent-sales', 'active' => ['agent-sales.dashboard']],
            ],
        ],
        [
            'label'  => 'Sales & Operations', 'icon' => 'sales',
            'active' => ['sales.*', 'sales-monitoring.*', 'sales-transmittal.*', 'sales-summary.*', 'weekly-deposit.*'],
            'items'  => [
                ['label' => 'Sales Monitoring',        'route' => 'sales-monitoring.index', 'module' => 'sales-monitoring', 'active' => ['sales-monitoring.*']],
                ['label' => 'Sales Transmittal',       'route' => 'sales-transmittal.index', 'module' => 'sales-transmittal', 'active' => ['sales-transmittal.*']],
                ['label' => 'Sales Summary',           'route' => null, 'module' => 'sales-summary', 'active' => []],
                ['label' => 'Week Deposit Monitoring', 'route' => 'weekly-deposit.index', 'module' => 'week-deposit', 'active' => ['weekly-deposit.*']],
            ],
        ],
        [
            'label'  => 'Agents Management', 'icon' => 'agents',
            'active' => ['agents.*'],
            'items'  => [
                ['label' => 'Agents List / Agent Status', 'route' => null, 'module' => 'agents-list', 'active' => []],
                ['label' => 'Agents With OIC',            'route' => null, 'module' => 'agents-oic',  'active' => []],
            ],
        ],
        [
            'label'  => 'User Management', 'icon' => 'users',
            'active' => ['users.*', 'roles.*', 'module-access.*'],
            'items'  => [
                ['label' => 'User Accounts', 'route' => 'users.index',         'module' => 'users',         'active' => ['users.*']],
                ['label' => 'User Types',    'route' => null,                  'module' => 'user-types',    'active' => []],
                ['label' => 'Module Access', 'route' => 'module-access.index', 'module' => 'module-access', 'active' => ['module-access.*']],
            ],
        ],
        [
            'label'  => 'System & Logs', 'icon' => 'logs',
            'active' => ['logs.*'],
            'items'  => [
                ['label' => 'Audit Trail Logs', 'route' => 'logs.audit', 'module' => 'audit-logs', 'active' => ['logs.*']],
            ],
        ],
        [
            'label'  => 'Booking', 'icon' => 'booking',
            'active' => ['booking.*', 'booking-upgrade.*'],
            'items'  => [
                ['label' => 'New Booking',       'route' => 'booking.index',               'module' => 'booking',       'active' => ['booking.*']],
                ['label' => 'Upgrade via Trip',  'route' => 'booking-upgrade.trip.index',  'module' => 'upgrade-trip',  'active' => ['booking-upgrade.trip*']],
                ['label' => 'Upgrade via QRNo',  'route' => 'booking-upgrade.qrno.index',  'module' => 'upgrade-qrno',  'active' => ['booking-upgrade.qrno*']],
            ],
        ],
        [
            'label'  => 'About', 'icon' => 'about',
            'active' => ['about'],
            'items'  => [
                ['label' => 'About IWATS', 'route' => 'about', 'module' => null, 'active' => ['about']],
            ],
        ],
        [
            'label'      => "Developer's Maintenance", 'icon' => 'dev',
            'only_types' => (array) config('iwats.developer_type_ids', [1]),   // user types allowed to see this group
            'active'     => ['developer.*'],
            'items'      => [
                ['label' => 'Import Trip Sales', 'route' => 'developer.trip-sales.index', 'module' => null, 'active' => ['developer.trip-sales.*']],
                ['label' => 'Import Trip Sales Files', 'route' => 'developer.trip-files.index', 'module' => null, 'active' => ['developer.trip-files.*']],
            ],
        ],
    ];

    // Heroicons (outline, 24x24) path data
    $icons = [
        'dashboard' => 'M3.75 6A2.25 2.25 0 016 3.75h2.25A2.25 2.25 0 0110.5 6v2.25a2.25 2.25 0 01-2.25 2.25H6a2.25 2.25 0 01-2.25-2.25V6zM3.75 15.75A2.25 2.25 0 016 13.5h2.25a2.25 2.25 0 012.25 2.25V18a2.25 2.25 0 01-2.25 2.25H6A2.25 2.25 0 013.75 18v-2.25zM13.5 6a2.25 2.25 0 012.25-2.25H18A2.25 2.25 0 0120.25 6v2.25A2.25 2.25 0 0118 10.5h-2.25a2.25 2.25 0 01-2.25-2.25V6zM13.5 15.75a2.25 2.25 0 012.25-2.25H18a2.25 2.25 0 012.25 2.25V18A2.25 2.25 0 0118 20.25h-2.25A2.25 2.25 0 0113.5 18v-2.25z',
        'sales'     => 'M3 13.125C3 12.504 3.504 12 4.125 12h2.25c.621 0 1.125.504 1.125 1.125v6.75C7.5 20.496 6.996 21 6.375 21h-2.25A1.125 1.125 0 013 19.875v-6.75zM9.75 8.625c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125v11.25c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 01-1.125-1.125V8.625zM16.5 4.125c0-.621.504-1.125 1.125-1.125h2.25C20.496 3 21 3.504 21 4.125v15.75c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 01-1.125-1.125V4.125z',
        'agents'    => 'M18 18.72a9.094 9.094 0 003.741-.479 3 3 0 00-4.682-2.72m.94 3.198l.001.031c0 .225-.012.447-.037.666A11.944 11.944 0 0112 21c-2.17 0-4.207-.576-5.963-1.584A6.062 6.062 0 016 18.719m12 0a5.971 5.971 0 00-.941-3.197m0 0A5.995 5.995 0 0012 12.75a5.995 5.995 0 00-5.058 2.772m0 0a3 3 0 00-4.681 2.72 8.986 8.986 0 003.74.477m.94-3.197a5.971 5.971 0 00-.94 3.197M15 6.75a3 3 0 11-6 0 3 3 0 016 0zm6 3a2.25 2.25 0 11-4.5 0 2.25 2.25 0 014.5 0zm-13.5 0a2.25 2.25 0 11-4.5 0 2.25 2.25 0 014.5 0z',
        'users'     => 'M15.75 5.25a3 3 0 013 3m3 0a6 6 0 01-7.029 5.912c-.563-.097-1.159.026-1.563.43L10.5 17.25H8.25v2.25H6v2.25H2.25v-2.818c0-.597.237-1.17.659-1.591l6.499-6.499c.404-.404.527-1 .43-1.563A6 6 0 1121.75 8.25z',
        'logs'      => 'M9 12h3.75M9 15h3.75M9 18h3.75m3 .75H18a2.25 2.25 0 002.25-2.25V6.108c0-1.135-.845-2.098-1.976-2.192a48.424 48.424 0 00-1.123-.08m-5.801 0c-.065.21-.1.433-.1.664 0 .414.336.75.75.75h4.5a.75.75 0 00.75-.75 2.25 2.25 0 00-.1-.664m-5.8 0A2.251 2.251 0 0113.5 2.25H15c1.012 0 1.867.668 2.15 1.586m-5.8 0c-.376.023-.75.05-1.124.08C9.095 4.01 8.25 4.973 8.25 6.108V8.25m0 0H4.875c-.621 0-1.125.504-1.125 1.125v11.25c0 .621.504 1.125 1.125 1.125h9.75c.621 0 1.125-.504 1.125-1.125V9.375c0-.621-.504-1.125-1.125-1.125H8.25zM6.75 12h.008v.008H6.75V12zm0 3h.008v.008H6.75V15zm0 3h.008v.008H6.75V18z',
        'booking'   => 'M16.5 6v.75m0 3v.75m0 3v.75m0 3V18m-9-5.25h5.25M7.5 15h3M3.375 5.25c-.621 0-1.125.504-1.125 1.125v3.026a2.999 2.999 0 010 5.198v3.026c0 .621.504 1.125 1.125 1.125h17.25c.621 0 1.125-.504 1.125-1.125v-3.026a2.999 2.999 0 010-5.198V6.375c0-.621-.504-1.125-1.125-1.125H3.375z',
        'dev'       => 'M17.25 6.75L22.5 12l-5.25 5.25m-10.5 0L1.5 12l5.25-5.25m7.5-3l-4.5 16.5',
        'about'     => 'M11.25 11.25l.041-.02a.75.75 0 011.063.852l-.708 2.836a.75.75 0 001.063.853l.041-.021M21 12a9 9 0 11-18 0 9 9 0 0118 0zm-9-3.75h.008v.008H12V8.25z',
    ];

    // Keep only the items the user may VIEW; drop groups left empty.
    $authUser = auth()->user();
    $groups = collect($menu)
        ->map(function ($g) use ($authUser) {
            $g['items'] = collect($g['items'])
                ->filter(fn ($i) => $i['module'] === null
                    || \App\Services\Access::can($authUser, $i['module'], 'view'))
                ->values();
            return $g;
        })
        ->filter(fn ($g) => empty($g['only_types'])
            || in_array((int) ($authUser->usertype_id ?? 0), $g['only_types'], true))
        ->filter(fn ($g) => $g['items']->isNotEmpty())
        ->values();

    $chevron = 'M5.293 7.293a1 1 0 011.414 0L10 10.586l3.293-3.293a1 1 0 111.414 1.414l-4 4a1 1 0 01-1.414 0l-4-4a1 1 0 010-1.414z';
@endphp

{{-- Mobile backdrop --}}
<div x-show="mobile" x-cloak x-transition.opacity @click="mobile = false"
     class="fixed inset-0 z-40 bg-black/50 lg:hidden"></div>

<aside class="sb-aside t-side fixed inset-y-0 left-0 z-50 flex w-64 flex-col transition-all duration-200
              -translate-x-full lg:translate-x-0"
       :class="{
           'translate-x-0': mobile,
           'lg:w-16': collapsed,
           'lg:w-64': !collapsed
       }">

    {{-- Logo --}}
    {{-- Left-anchored: 15px gap + 34px logo = centred in the 64px collapsed bar, and it never moves while the sidebar animates --}}
    <div class="flex h-14 shrink-0 items-center overflow-hidden border-b border-white/10" style="padding-left:15px">

        <a href="{{ route('dashboard') }}" class="flex items-center">
            {{-- Fixed size in both states (no animation), so the logo never jumps --}}
            <img src="{{ asset('images/icons/icon-192x192.png') }}" alt="{{ config('app.name') }}"
                 style="width:34px;height:34px;max-width:none"
                 class="block shrink-0 object-contain">

            {{-- App name: hidden when the sidebar is collapsed. --}}
            <span class="sb-label whitespace-nowrap"
                  style="margin-left:14px;font-size:18px;font-weight:400;letter-spacing:.03em"
                  :class="collapsed ? 'lg:hidden' : ''">IWATS</span>
        </a>
    </div>

    {{-- Menu --}}
    <nav class="flex-1 space-y-1 overflow-y-auto overflow-x-hidden px-2 py-3">
        @foreach ($groups as $g)
            @php $groupActive = request()->routeIs(...$g['active']); @endphp
            <div x-data="{ sub: {{ $groupActive ? 'true' : 'false' }}, fly: false, top: 0 }"
                 @click.outside="fly = false" @keydown.escape.window="fly = false">

                <button type="button"
                        @click="if (isMini()) { top = $el.getBoundingClientRect().top; fly = ! fly } else { sub = ! sub }"
                        :title="isMini() ? '{{ addslashes(__($g['label'])) }}' : ''"
                        class="t-side-link w-full {{ $groupActive ? 'active' : '' }}"
                        :class="collapsed ? 'lg:justify-center lg:px-0' : ''">
                    <svg class="h-5 w-5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.6">
                        <path stroke-linecap="round" stroke-linejoin="round" d="{{ $icons[$g['icon']] }}" />
                    </svg>
                    <span class="sb-label flex-1 truncate text-left" :class="collapsed ? 'lg:hidden' : ''">{{ __($g['label']) }}</span>
                    <svg class="sb-label h-4 w-4 fill-current transition-transform duration-200"
                         :class="[ sub ? 'rotate-180' : '', collapsed ? 'lg:hidden' : '' ]" viewBox="0 0 20 20">
                        <path fill-rule="evenodd" d="{{ $chevron }}" clip-rule="evenodd" />
                    </svg>
                </button>

                {{-- Expanded: accordion submenu.
                     The active group is server-rendered open (no x-cloak) so it doesn't pop in after Alpine starts. --}}
                <div x-show="sub && ! isMini()" @if (! $groupActive) x-cloak @endif x-collapse
                     class="sb-sub mt-1 space-y-0.5 ps-9">
                    @foreach ($g['items'] as $i)
                        @php $isActive = $i['active'] && request()->routeIs(...$i['active']); @endphp
                        <a href="{{ $i['route'] && Route::has($i['route']) ? route($i['route']) : '#' }}"
                           class="t-side-sub {{ $isActive ? 'active' : '' }}">
                            {{ __($i['label']) }}
                        </a>
                    @endforeach
                </div>

                {{-- Collapsed (icons only): flyout to the right of the icon --}}
                <div x-show="fly && isMini()" x-cloak x-transition.opacity
                     :style="`top:${top}px`"
                     class="t-dropdown fixed left-16 z-[60] w-60 rounded-r-lg py-1 shadow-lg">
                    <div class="px-4 py-2 text-xs font-bold uppercase tracking-wide t-muted">{{ __($g['label']) }}</div>
                    @foreach ($g['items'] as $i)
                        @php $isActive = $i['active'] && request()->routeIs(...$i['active']); @endphp
                        <a href="{{ $i['route'] && Route::has($i['route']) ? route($i['route']) : '#' }}"
                           class="block px-4 py-2 text-sm font-semibold transition hover:bg-[color:var(--hover)]
                                  {{ $isActive ? 't-text' : 't-muted' }}">
                            {{ __($i['label']) }}
                        </a>
                    @endforeach
                </div>
            </div>
        @endforeach
    </nav>

    {{-- Collapse / expand button (desktop only) --}}
    <div class="hidden shrink-0 border-t border-white/10 p-2 lg:block">
        <button type="button" @click="collapsed = ! collapsed"
                class="t-side-link w-full" :class="collapsed ? 'justify-center px-0' : ''"
                :title="collapsed ? 'Expand menu' : 'Collapse menu'">
            <svg class="sb-flip h-5 w-5 shrink-0 transition-transform duration-200" :class="collapsed ? 'rotate-180' : ''"
                 fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 19.5L8.25 12l7.5-7.5" />
            </svg>
            <span class="sb-label" :class="collapsed ? 'hidden' : ''">Collapse menu</span>
        </button>
    </div>
</aside>