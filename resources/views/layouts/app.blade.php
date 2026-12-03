<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        <link rel="icon" type="image/png" href="{{ asset('images/iwlogo3.png') }}">

        <title>{{ config('app.name', 'Island Water') }}</title>

        @include('layouts.theme-init')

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
                 x-init="$watch('collapsed', v => { try { localStorage.setItem('sidebar', v ? '1' : '0') } catch (e) {} })"
                 @keydown.escape.window="mobile = false">

                {{-- SIDEBAR (fixed, left) --}}
                @include('layouts.navigation')

                {{-- CONTENT COLUMN: left padding follows the sidebar width --}}
                <div class="min-h-screen transition-[padding] duration-200"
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
    </body>
</html>