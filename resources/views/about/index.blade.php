<x-app-layout>
    <style>
        /* Scoped to this page. Uses your theme variables, so light and dark both work. */
        .ab-wrap   { max-width: 56rem; margin: 0 auto; padding: 1.25rem 1rem 2rem; display: grid; gap: 1.1rem; }
        .ab-card   { background: var(--card); color: var(--text); border: 1px solid var(--card-border);
                     border-radius: 6px; box-shadow: var(--shadow); overflow: hidden;
                     -webkit-backdrop-filter: blur(10px); backdrop-filter: blur(10px); }
        .ab-head   { background: var(--card-head); border-bottom: 1px solid var(--card-border);
                     padding: .6rem 1.1rem; font-weight: 700; font-size: .92rem; color: var(--title); }
        .ab-body   { padding: 1.1rem 1.25rem; }

        /* Hero */
        .ab-hero   { display: flex; align-items: center; gap: 1.1rem; flex-wrap: wrap; }
        .ab-logo   { width: 72px; height: 72px; border-radius: 16px; flex: none;
                     box-shadow: 0 4px 14px rgba(0,0,0,.25); }
        .ab-name   { font-size: 1.6rem; font-weight: 800; letter-spacing: .02em; color: var(--text); line-height: 1.1; }
        .ab-ver    { font-size: .85rem; color: var(--muted); margin-top: .2rem; }
        .ab-pill   { margin-left: auto; display: inline-flex; align-items: center; gap: .4rem;
                     padding: .3rem .8rem; border-radius: 999px; font-size: .78rem; font-weight: 700;
                     border: 1px solid var(--card-border); background: var(--hover); color: var(--muted); }
        .ab-pill i { width: .5rem; height: .5rem; border-radius: 50%; background: currentColor; display: inline-block; }
        .ab-pill.ok { color: #16a34a; border-color: rgba(34,197,94,.45); background: rgba(34,197,94,.12); }
        .ab-pill.go { color: var(--accent); border-color: var(--accent); background: var(--hover); }

        /* Install */
        .ab-lead   { font-size: .92rem; color: var(--muted); max-width: 40rem; line-height: 1.55; }
        .ab-cta    { margin-top: 1rem; display: flex; align-items: center; gap: .9rem; flex-wrap: wrap; }
        .ab-btn    { background: var(--pri-bg); color: var(--pri-text); border: 1px solid var(--pri-border);
                     border-radius: 4px; font-weight: 700; font-size: .95rem; padding: .6rem 1.5rem;
                     cursor: pointer; display: inline-flex; align-items: center; gap: .55rem; transition: all .15s; }
        .ab-btn:hover { background: var(--pri-hover); }
        .ab-note   { font-size: .8rem; color: var(--muted); }

        .ab-perks  { display: grid; grid-template-columns: repeat(auto-fit, minmax(13rem, 1fr)); gap: .8rem; margin-top: 1.2rem; }
        .ab-perk   { border: 1px solid var(--card-border); border-radius: 6px; padding: .8rem .9rem;
                     background: var(--hover); display: flex; gap: .7rem; align-items: flex-start; }
        .ab-perk svg { width: 1.35rem; height: 1.35rem; flex: none; color: var(--accent); margin-top: .1rem; }
        .ab-perk b { display: block; font-size: .86rem; color: var(--text); }
        .ab-perk span { display: block; font-size: .78rem; color: var(--muted); margin-top: .1rem; line-height: 1.4; }

        /* Installed message */
        .ab-done   { display: flex; align-items: center; gap: .7rem; padding: .8rem 1rem; border-radius: 6px;
                     border: 1px solid rgba(34,197,94,.45); background: rgba(34,197,94,.12);
                     color: var(--text); font-size: .9rem; font-weight: 600; }
        .ab-done svg { width: 1.4rem; height: 1.4rem; color: #16a34a; flex: none; }

        /* Steps */
        .ab-steps  { list-style: none; margin: .8rem 0 0; padding: 0; display: grid; gap: .6rem; }
        .ab-steps li { display: flex; gap: .75rem; align-items: center; font-size: .9rem; color: var(--text); }
        .ab-num    { width: 1.7rem; height: 1.7rem; border-radius: 50%; flex: none; display: grid; place-items: center;
                     background: var(--side-active-bg); color: #fff; font-size: .8rem; font-weight: 700; }

        /* Manual help cards */
        .ab-help   { display: grid; grid-template-columns: repeat(auto-fit, minmax(14rem, 1fr)); gap: .8rem; margin-top: .9rem; }
        .ab-helpc  { border: 1px solid var(--card-border); border-radius: 6px; padding: .8rem .95rem; background: var(--hover); }
        .ab-helpc h4 { margin: 0 0 .3rem; font-size: .86rem; font-weight: 700; color: var(--title); }
        .ab-helpc p  { margin: 0; font-size: .82rem; color: var(--muted); line-height: 1.5; }
        .ab-sub    { font-size: .9rem; font-weight: 700; color: var(--text); }

        @media (max-width: 520px) { .ab-pill { margin-left: 0; } }
    </style>

    <div class="ab-wrap">

        {{-- App info --}}
        <div class="ab-card" x-data="{ s: 'manual' }"
             x-init="
                const standalone = window.matchMedia('(display-mode: standalone)').matches
                    || window.matchMedia('(display-mode: window-controls-overlay)').matches
                    || window.navigator.standalone === true;
                if (standalone) s = 'installed'; else if (window.__pwaPrompt) s = 'ready';
                window.addEventListener('pwa-ready', () => { if (s !== 'installed') s = 'ready' });
                window.addEventListener('pwa-installed', () => { s = 'installed' });
             ">
            <div class="ab-body">
                <div class="ab-hero">
                    <img class="ab-logo" src="{{ asset('images/icons/icon-192x192.png') }}" alt="">
                    <div>
                        <div class="ab-name">{{ $appName }}</div>
                        <div class="ab-ver">Version {{ $version }}</div>
                    </div>

                    <span class="ab-pill ok" x-show="s === 'installed'" x-cloak><i></i> Installed</span>
                    <span class="ab-pill go" x-show="s === 'ready'" x-cloak><i></i> Ready to install</span>
                    <span class="ab-pill" x-show="s === 'manual'" x-cloak><i></i> Running in browser</span>
                </div>
            </div>
        </div>

        {{-- Install --}}
        <div class="ab-card" x-data="pwaInstall()" x-init="init()">
            <div class="ab-head">Install the app</div>
            <div class="ab-body">

                <p class="ab-lead">
                    Install {{ $appName }} on this device to open it like any other app, in its own window,
                    without opening the browser first.
                </p>

                {{-- Already running as the installed app --}}
                <div x-show="state === 'installed'" x-cloak class="ab-done" style="margin-top:1rem">
                    <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                    </svg>
                    You are using the installed app.
                </div>

                {{-- Ready to install --}}
                <div x-show="state === 'ready'" x-cloak class="ab-cta">
                    <button type="button" class="ab-btn" @click="install()">
                        <svg width="18" height="18" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75V16.5M16.5 12L12 16.5m0 0L7.5 12m4.5 4.5V3"/>
                        </svg>
                        Install {{ $appName }}
                    </button>
                    <span class="ab-note">Free, takes a few seconds. You can uninstall anytime.</span>
                </div>

                {{-- iPhone / iPad Safari --}}
                <div x-show="state === 'ios'" x-cloak style="margin-top:1rem">
                    <div class="ab-sub">To install on iPhone or iPad:</div>
                    <ol class="ab-steps">
                        <li><span class="ab-num">1</span><span>Tap the <b>Share</b> button in Safari.</span></li>
                        <li><span class="ab-num">2</span><span>Choose <b>Add to Home Screen</b>.</span></li>
                        <li><span class="ab-num">3</span><span>Tap <b>Add</b>.</span></li>
                    </ol>
                </div>

                {{-- Everything else --}}
                <div x-show="state === 'manual'" x-cloak style="margin-top:1rem">
                    <div class="ab-sub">The install button isn't available right now.</div>
                    <div class="ab-help">
                        <div class="ab-helpc">
                            <h4>Already installed?</h4>
                            <p>Open {{ $appName }} from your desktop, Start menu or home screen.</p>
                        </div>
                        <div class="ab-helpc">
                            <h4>Chrome / Edge (computer)</h4>
                            <p>Click the install icon at the right end of the address bar, or open the browser menu and choose <b>Install {{ $appName }}</b>.</p>
                        </div>
                        <div class="ab-helpc">
                            <h4>Android Chrome</h4>
                            <p>Open the menu (⋮) and tap <b>Install app</b>.</p>
                        </div>
                        <div class="ab-helpc">
                            <h4>Firefox</h4>
                            <p>Firefox doesn't support installing on desktop. Use Chrome or Edge.</p>
                        </div>
                    </div>
                </div>

                {{-- Benefits --}}
                <div class="ab-perks">
                    <div class="ab-perk">
                        <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.7">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 13.5l10.5-11.25L12 10.5h8.25L9.75 21.75 12 13.5H3.75z"/>
                        </svg>
                        <div><b>Faster access</b><span>Launch from your desktop, taskbar or home screen.</span></div>
                    </div>
                    <div class="ab-perk">
                        <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.7">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 3.75v4.5m0-4.5h4.5m-4.5 0L9 9M3.75 20.25v-4.5m0 4.5h4.5m-4.5 0L9 15M20.25 3.75h-4.5m4.5 0v4.5m0-4.5L15 9m5.25 11.25h-4.5m4.5 0v-4.5m0 4.5L15 15"/>
                        </svg>
                        <div><b>Full-screen view</b><span>Opens in its own window, with no browser tabs or address bar.</span></div>
                    </div>
                    <div class="ab-perk">
                        <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.7">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M10.5 1.5H8.25A2.25 2.25 0 006 3.75v16.5a2.25 2.25 0 002.25 2.25h7.5A2.25 2.25 0 0018 20.25V3.75a2.25 2.25 0 00-2.25-2.25H13.5m-3 0V3h3V1.5m-3 0h3m-3 18.75h3"/>
                        </svg>
                        <div><b>Works on any device</b><span>Computers, Android phones and tablets, and iPhone or iPad.</span></div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script>
    function pwaInstall() {
        return {
            state: 'manual',

            init() {
                const standalone =
                    window.matchMedia('(display-mode: standalone)').matches ||
                    window.matchMedia('(display-mode: window-controls-overlay)').matches ||
                    window.navigator.standalone === true;

                if (standalone) { this.state = 'installed'; return; }

                const ios = /iphone|ipad|ipod/i.test(navigator.userAgent) && !window.MSStream;
                const safari = /safari/i.test(navigator.userAgent) && !/crios|fxios|edgios/i.test(navigator.userAgent);
                if (ios && safari) { this.state = 'ios'; return; }

                if (window.__pwaPrompt) this.state = 'ready';

                window.addEventListener('pwa-ready', () => { this.state = 'ready'; });
                window.addEventListener('pwa-installed', () => { this.state = 'installed'; });
            },

            async install() {
                const p = window.__pwaPrompt;
                if (!p) { this.state = 'manual'; return; }
                p.prompt();
                const choice = await p.userChoice;
                window.__pwaPrompt = null;
                this.state = choice.outcome === 'accepted' ? 'installed' : 'manual';
            },
        };
    }
    </script>
</x-app-layout>