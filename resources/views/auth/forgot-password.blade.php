<x-guest-layout>
    <style>
        /* Keep the email text dark and readable, including Chrome autofill */
        form input#email,
        form input#email:-webkit-autofill,
        form input#email:-webkit-autofill:hover,
        form input#email:-webkit-autofill:focus,
        form input#email:-webkit-autofill:active,
        form input#email:autofill {
            color: #111827 !important;
            -webkit-text-fill-color: #111827 !important;
            caret-color: #111827 !important;
            background-color: #ffffff !important;
            -webkit-box-shadow: 0 0 0 1000px #ffffff inset !important;
            box-shadow: 0 0 0 1000px #ffffff inset !important;
            transition: background-color 9999s ease-in-out 0s !important;
        }
    </style>

    <div class="mb-4 text-sm text-gray-600">
        {{ __('Forgot your password? Enter your email, choose the account type, and we will email you a reset link.') }}
    </div>

    <x-auth-session-status class="mb-4" :status="session('status')" />

    <form method="POST" action="{{ route('password.email') }}">
        @csrf

        <!-- Email Address -->
        <div>
            <x-input-label for="email" :value="__('Email')" />
            <x-text-input id="email"
                          class="block mt-1 w-full"
                          type="email" name="email" :value="old('email')" required autofocus />
            <x-input-error :messages="$errors->get('email')" class="mt-2" />
        </div>

        <!-- User Type (filled from the email) -->
        <div class="mt-4">
            <x-input-label for="usertype_select" :value="__('User Type')" />
            {{-- The select is only for display. The hidden input is what gets submitted,
                 because a disabled select is never sent with the form. --}}
            <input type="hidden" name="usertype_id" id="usertype_id" value="{{ old('usertype_id') }}">
            <select id="usertype_select" disabled
                    class="block mt-1 w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 disabled:bg-gray-100 disabled:text-gray-600">
                <option value="">{{ __('Enter your email first') }}</option>
            </select>
            <p id="usertype_hint" class="mt-1 text-xs text-gray-500"></p>
            <x-input-error :messages="$errors->get('usertype_id')" class="mt-2" />
        </div>

        <div class="flex items-center justify-end mt-4">
            <x-primary-button id="submit_btn">
                {{ __('Email Password Reset Link') }}
            </x-primary-button>
        </div>
    </form>

    <script>
    (function () {
        const email  = document.getElementById('email');
        const select = document.getElementById('usertype_select');
        const hidden = document.getElementById('usertype_id');
        const hint   = document.getElementById('usertype_hint');
        const url    = @json(route('password.user-types'));
        const preset = @json((string) old('usertype_id'));
        let lastEmail = null;

        function reset(message) {
            select.innerHTML = '';
            select.add(new Option(message, ''));
            select.disabled = true;
            hidden.value = '';
            hint.textContent = '';
        }

        async function load() {
            const value = email.value.trim();
            if (value === lastEmail) return;
            lastEmail = value;

            if (!value || !email.checkValidity()) {
                reset('{{ __('Enter your email first') }}');
                return;
            }

            reset('{{ __('Loading…') }}');

            try {
                const res = await fetch(url + '?email=' + encodeURIComponent(value), {
                    headers: { 'Accept': 'application/json' }
                });
                if (!res.ok) throw new Error('lookup failed');
                const { types } = await res.json();

                if (types.length === 0) {
                    reset('{{ __('No account found for this email') }}');
                    return;
                }

                select.innerHTML = '';

                if (types.length === 1) {
                    // Only one account: pre-select it and lock the field.
                    select.add(new Option(types[0].name, types[0].id, true, true));
                    select.disabled = true;
                    hidden.value = types[0].id;
                    hint.textContent = '{{ __('This email has one account.') }}';
                    return;
                }

                // Several accounts: let the user choose.
                select.add(new Option('{{ __('Select a user type') }}', ''));
                types.forEach(t => select.add(new Option(t.name, t.id)));
                select.disabled = false;

                if (preset && types.some(t => String(t.id) === preset)) {
                    select.value = preset;
                    hidden.value = preset;
                } else {
                    hidden.value = '';
                }
                hint.textContent = '{{ __('This email has several accounts. Choose the one to reset.') }}';
            } catch (e) {
                reset('{{ __('Could not load user types. Try again.') }}');
                lastEmail = null;
            }
        }

        select.addEventListener('change', () => { hidden.value = select.value; });
        email.addEventListener('change', load);
        email.addEventListener('blur', load);

        // Reopen with the previous email after a validation error
        if (email.value) load();
    })();
    </script>
</x-guest-layout>