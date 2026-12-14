<section>
    <header>
        <h2 class="text-lg font-bold tracking-tight t-text">
            {{ __('Profile Photo') }}
        </h2>

        <p class="mt-1 text-sm t-muted">
            {{ __('Your photo is shown in the top bar beside your name.') }}
        </p>
    </header>

    <div class="mt-5 flex flex-wrap items-center gap-5">
        <x-avatar id="avatarPreview" :user="$user" :size="88" />

        <div class="space-y-2">
            <form method="post" action="{{ route('avatar.store') }}" enctype="multipart/form-data"
                  class="flex flex-wrap items-center gap-2"
                  onsubmit="window.Loader && Loader.show('Uploading…')">
                @csrf
                <input type="file" name="avatar" id="avatarInput" accept=".jpg,.jpeg,.png,.webp" required
                       class="t-muted text-sm">
                <button type="submit"
                        class="t-btn h-9 rounded-lg px-5 text-sm font-bold shadow-sm active:scale-[0.99] focus:outline-none focus-visible:ring-4 focus-visible:ring-sky-300/30">
                    {{ __('Upload') }}
                </button>
            </form>

            @if ($user->avatar_path)
                <form method="post" action="{{ route('avatar.destroy') }}" onsubmit="return confirm('Remove your photo?')">
                    @csrf
                    @method('delete')
                    <button type="submit" class="text-[13px] font-semibold text-red-500 hover:underline">
                        {{ __('Remove photo') }}
                    </button>
                </form>
            @endif

            <p class="text-xs t-muted">{{ __('JPG, PNG or WEBP, up to 2 MB. It is cropped to a square.') }}</p>

            <x-input-error class="text-[13px] !text-red-500" :messages="$errors->get('avatar')" />

            @if (session('status') === 'avatar-updated')
                <p x-data="{ show: true }" x-show="show" x-transition x-init="setTimeout(() => show = false, 2500)"
                   class="text-sm font-medium text-emerald-500">{{ __('Photo updated.') }}</p>
            @endif
            @if (session('status') === 'avatar-removed')
                <p x-data="{ show: true }" x-show="show" x-transition x-init="setTimeout(() => show = false, 2500)"
                   class="text-sm font-medium text-emerald-500">{{ __('Photo removed.') }}</p>
            @endif
        </div>
    </div>
</section>

<script>
    // instant preview before uploading
    document.getElementById('avatarInput')?.addEventListener('change', e => {
        const f = e.target.files[0];
        const box = document.getElementById('avatarPreview');
        if (!f || !box) return;
        const img = document.createElement('img');
        img.className = 'h-full w-full object-cover';
        img.alt = '';
        img.src = URL.createObjectURL(f);
        box.replaceChildren(img);
    });
</script>