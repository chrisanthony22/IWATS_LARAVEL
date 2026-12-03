<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <link rel="icon" type="image/png" href="{{ asset('images/iwlogo3.png') }}">

    <title>{{ config('app.name', 'Island Water') }} – Log in</title>

    @include('layouts.theme-init')

    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=nunito:400,500,600,700,800" rel="stylesheet" />

    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="antialiased" style="font-family: 'Nunito', ui-sans-serif, system-ui, sans-serif;">

    <div class="theme-page relative min-h-screen overflow-hidden flex items-center justify-center p-6 sm:p-10">

        {{-- Theme toggle --}}
        <x-theme-toggle class="absolute right-4 top-4 z-20" />

        {{-- Angled-line background --}}
        <div class="bg-facets" aria-hidden="true"></div>

        <div class="relative z-10 w-full max-w-4xl grid md:grid-cols-2 items-center gap-10 lg:gap-16">

            {{-- LEFT: hero text --}}
            <div class="hidden md:block">
                <div class="flex items-center gap-4">
                    <img src="{{ asset('images/logo2.png') }}" alt="Island Water" class="logo-blue h-36 w-auto">
                    <img src="{{ asset('images/logo-blue.png') }}" alt="Island Water" class="logo-light h-36 w-auto">
                    <div>
                        <h1 class="text-4xl lg:text-5xl font-extrabold leading-tight tracking-tight">IWATS</h1>
                        <hr class="t-divider">
                        <p class="t-muted mt-2 mb-2 max-w-sm text-base leading-relaxed">
                            Log in to manage your bookings, transactions and accounts.
                        </p>
                        <hr class="t-divider">
                        <p class="mt-1 text-lg">By Shogun Ships</p>
                    </div>
                </div>
            </div>

            {{-- RIGHT: glass login card --}}
            <div class="glass w-full max-w-md justify-self-center md:justify-self-end rounded-2xl p-8 sm:p-10">

                {{-- Logo on mobile only --}}
                <img src="{{ asset('images/logo2.png') }}" alt="Island Water" class="logo-blue mb-6 h-16 w-auto md:hidden">
                <img src="{{ asset('images/logo-blue.png') }}" alt="Island Water" class="logo-light mb-6 h-16 w-auto md:hidden">

                <h2 class="text-2xl font-bold tracking-tight">Sign in</h2>
                <p class="t-muted mt-1.5 mb-8 text-sm">Use your account credentials to continue.</p>

                <x-auth-session-status class="mb-4 !text-[color:var(--accent)]" :status="session('status')" />

                <form id="loginForm" method="POST" action="{{ route('login') }}" class="space-y-5"
                      onsubmit="window.Loader && Loader.show('Signing in…')">
                    @csrf

                    <div>
                        <label for="email" class="t-muted block text-[13px] font-medium">Email address</label>
                        <input id="email" type="email" name="email" value="{{ old('email') }}"
                               required autofocus autocomplete="username" placeholder="name@company.com"
                               class="t-input mt-1.5 block h-11 w-full rounded-lg px-3.5 text-sm">
                        <x-input-error :messages="$errors->get('email')" class="mt-1.5 text-[13px] !text-red-500" />
                    </div>

                    <div>
                        <label for="password" class="t-muted block text-[13px] font-medium">Password</label>
                        <input id="password" type="password" name="password"
                               required autocomplete="current-password" placeholder="••••••••"
                               class="t-input mt-1.5 block h-11 w-full rounded-lg px-3.5 text-sm">
                        <x-input-error :messages="$errors->get('password')" class="mt-1.5 text-[13px] !text-red-500" />
                    </div>

                    <div class="flex items-center justify-between pt-1">
                        <label for="remember_me" class="inline-flex items-center gap-2">
                            <input id="remember_me" type="checkbox" name="remember"
                                   class="h-4 w-4 rounded border-[color:var(--input-border)] bg-[color:var(--input-bg)] text-blue-700 focus:ring-sky-300/40">
                            <span class="t-muted text-[13px]">Remember me</span>
                        </label>

                        @if (Route::has('password.request'))
                            <a href="{{ route('password.request') }}"
                               class="t-accent rounded text-[13px] font-medium underline-offset-4 transition hover:underline
                                      focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-300">
                                Forgot password?
                            </a>
                        @endif
                    </div>

                    <button type="submit" id="loginBtn"
                            class="t-btn h-11 w-full rounded-lg text-sm font-bold shadow-sm active:scale-[0.99]
                                   inline-flex items-center justify-center gap-2
                                   focus:outline-none focus-visible:ring-4 focus-visible:ring-sky-300/30
                                   disabled:cursor-not-allowed disabled:opacity-70">
                        <svg id="loginSpin" class="hidden h-4 w-4 animate-spin" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                            <circle cx="12" cy="12" r="9" stroke="currentColor" stroke-opacity=".3" stroke-width="3"/>
                            <path d="M21 12a9 9 0 0 0-9-9" stroke="currentColor" stroke-width="3" stroke-linecap="round"/>
                        </svg>
                        <span id="loginLabel">Log in</span>
                    </button>
                </form>
            </div>
        </div>
    </div>

    <x-page-loader />

    <script>
    (function () {
        const form  = document.getElementById('loginForm');
        const btn   = document.getElementById('loginBtn');
        const spin  = document.getElementById('loginSpin');
        const label = document.getElementById('loginLabel');

        form.addEventListener('submit', function () {
            // setTimeout lets the browser start the submit first; disabling the button synchronously can cancel it
            setTimeout(function () {
                btn.disabled = true;
                spin.classList.remove('hidden');
                label.textContent = 'Signing in…';
            }, 0);
        });

        // Back button / cached page: undo the loading state
        window.addEventListener('pageshow', function (e) {
            if (!e.persisted) return;
            btn.disabled = false;
            spin.classList.add('hidden');
            label.textContent = 'Log in';
            window.Loader && Loader.hide && Loader.hide();
        });
    })();
    </script>
</body>
</html>