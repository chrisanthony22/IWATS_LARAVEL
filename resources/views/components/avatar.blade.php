@props(['user', 'size' => 32])

@php
    $initials = collect(preg_split('/\s+/', trim($user->name ?? '')))->filter()->take(2)
        ->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))->implode('') ?: '?';
    $url = $user->avatar_path
        ? route('avatar.show', ['user' => $user->id, 'v' => strtotime((string) $user->avatar_updated_at)], false)
        : null;
@endphp

<span {{ $attributes->merge(['class' => 'inline-flex shrink-0 items-center justify-center overflow-hidden rounded-full']) }}
      style="width:{{ $size }}px;height:{{ $size }}px;background:var(--side-active-bg);color:#fff;font-size:{{ round($size * .4) }}px;font-weight:700">
    @if ($url)
        <img src="{{ $url }}" alt="{{ $user->name }}" width="{{ $size }}" height="{{ $size }}"
             class="h-full w-full object-cover" loading="lazy">
    @else
        {{ $initials }}
    @endif
</span>