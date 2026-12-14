<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        {{-- Browser Tab Favicon --}}
        <link rel="icon" type="image/png" sizes="192x192" href="{{ asset('images/icons/icon-192x192.png') }}">
        <link rel="shortcut icon" type="image/png" href="{{ asset('images/icons/icon-192x192.png') }}">

        {{-- Standalone PWA & iOS Home Screen Setup --}}
        <link rel="apple-touch-icon" href="{{ asset('images/icons/icon-192x192.png') }}">
        <link rel="manifest" href="{{ asset('manifest.json') }}">
        <meta name="theme-color" content="#0091d5">
        <meta name="mobile-web-app-capable" content="yes">
        <meta name="apple-mobile-web-app-capable" content="yes">
        <meta name="apple-mobile-web-app-title" content="IWATS">

        <title>{{ config('app.name', 'Island Water') }}</title>

        @include('layouts.theme-init')

        {{-- Apply saved sidebar state before first paint (prevents the open/close flash) --}}
        <script>
            (function () {
                var d = document.documentElement;
                d.classList.add('no-transition');
                try { if (localStorage.getItem('sidebar') === '1') d.classList.add('sb-mini'); } catch (e) {}
            })();
        </script>
        <style>
            [x-cloak] { display: none !important; }
            .no-transition *, .no-transition *::before, .no-transition *::after { transition: none !important; }
            @media (min-width: 1024px) {
                html.sb-mini .content-col { padding-left: 4rem; }
                html:not(.sb-mini) .content-col { padding-left: 16rem; }

                html.sb-mini aside.sb-aside { width: 4rem; }
                html:not(.sb-mini) aside.sb-aside { width: 16rem; }

                html.sb-mini aside.sb-aside .sb-label,
                html.sb-mini aside.sb-aside .sb-sub { display: none !important; }
                html.sb-mini aside.sb-aside .t-side-link { justify-content: center; padding-left: 0; padding-right: 0; }
                html.sb-mini aside.sb-aside .sb-flip { transform: rotate(180deg); }
            }

            /* Installed app on desktop (Chrome / Edge): the top bar runs up into the title bar.
               Empty parts of the bar drag the window; the window buttons keep their own space. */
            @media (display-mode: window-controls-overlay) {
                header.t-nav {
                    -webkit-app-region: drag;
                    app-region: drag;
                    padding-right: calc(100vw - env(titlebar-area-x, 0px) - env(titlebar-area-width, 100vw));
                }
                header.t-nav button,
                header.t-nav a,
                header.t-nav input,
                header.t-nav select,
                header.t-nav [x-show] {
                    -webkit-app-region: no-drag;
                    app-region: no-drag;
                }
            }
        </style>

        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=nunito:400,500,600,700,800" rel="stylesheet" />

        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="font-sans antialiased" style="font-family: 'Nunito', ui-sans-serif, system-ui, sans-serif;">

        {{-- NOTE: no overflow-hidden here. It would stop the sticky bar from working. --}}
        <div class="theme-page relative min-h-screen">

            {{-- Decorative angled-line background (fixed, clipped by its own container) --}}
            <div class="bg-facets" aria-hidden="true"></div>

            <div class="relative z-10"
                 x-data="{
                    collapsed: (() => { try { return localStorage.getItem('sidebar') === '1' } catch (e) { return false } })(),
                    mobile: false,
                    isMini() { return this.collapsed && window.innerWidth >= 1024 }
                 }"
                 x-init="
                    $watch('collapsed', v => {
                        try { localStorage.setItem('sidebar', v ? '1' : '0') } catch (e) {}
                        document.documentElement.classList.toggle('sb-mini', v);
                    });
                    $nextTick(() => requestAnimationFrame(() => document.documentElement.classList.remove('no-transition')));
                 "
                 @keydown.escape.window="mobile = false">

                {{-- SIDEBAR (fixed, left) --}}
                @include('layouts.navigation')

                {{-- CONTENT COLUMN: left padding follows the sidebar width --}}
                <div class="content-col min-h-screen transition-[padding] duration-200"
                     :class="collapsed ? 'lg:pl-16' : 'lg:pl-64'">

                    {{-- Sticky top bar + page title stay visible while scrolling --}}
                    <div class="sticky top-0 z-30">
                        @include('layouts.topbar')

                        @isset($header)
                            <header class="glass rounded-none border-x-0 border-t-0 shadow-none">
                                <div class="max-w-7xl mx-auto py-3 px-4 sm:px-6 lg:px-8">
                                    {{ $header }}
                                </div>
                            </header>
                        @endisset
                    </div>

                    <main>
                        {{ $slot }}
                    </main>
                </div>
            </div>
        </div>
        <x-page-loader />

        {{-- PWA: registers /sw.js and keeps the install event for the About page --}}
        @include('partials.pwa-register')
    </body>
</html>