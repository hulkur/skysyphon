{{-- Expects: $post (with author loaded), $isFollowed (in this feed), $isBlocked (everywhere) and $feedName. --}}
@php
    $name = $post->author?->displayName() ?? $post->author_did;
    $itemClass = 'px-3 py-1 text-left text-zinc-800 hover:bg-zinc-100 dark:text-zinc-100 dark:hover:bg-zinc-800';
@endphp
<span
    x-data="{ open: false, timer: null, show() { clearTimeout(this.timer); this.timer = setTimeout(() => this.open = true, 400) }, hide() { clearTimeout(this.timer); this.timer = setTimeout(() => this.open = false, 150) } }"
    x-on:mouseenter="show()"
    x-on:mouseleave="hide()"
    x-on:focusin="clearTimeout(timer); open = true"
    x-on:focusout="hide()"
    x-on:keydown.escape="open = false"
    class="relative inline-block min-w-0"
>
    <a href="https://bsky.app/profile/{{ $post->author_did }}" target="_blank" rel="noopener noreferrer" class="block truncate font-medium hover:underline">{{ $name }}</a>
    <span x-cloak x-show="open" x-transition.opacity.duration.100ms class="absolute left-0 top-full z-20 mt-1 flex w-max flex-col rounded-lg border border-zinc-200 bg-white py-1 text-sm font-normal shadow-lg dark:border-zinc-700 dark:bg-zinc-900" role="menu">
        <span class="px-3 py-1 text-xs text-zinc-500">{{ $post->author?->handle ? '@'.$post->author->handle : $name }}{{ $isBlocked ? ' · blocked everywhere' : ($isFollowed ? ' · followed in '.$feedName : '') }}</span>
        @if ($isBlocked)
            <button type="button" role="menuitem" wire:click="unblockAccount(@js($post->author_did))" x-on:click="open = false" class="{{ $itemClass }}">Unblock account</button>
        @else
            @if ($isFollowed)
                <button type="button" role="menuitem" wire:click="unfollowAccount(@js($post->author_did))" x-on:click="open = false" class="{{ $itemClass }}">Unfollow in {{ $feedName }}</button>
            @else
                <button type="button" role="menuitem" wire:click="followAccount(@js($post->author_did))" x-on:click="open = false" class="{{ $itemClass }}">Follow in {{ $feedName }}</button>
            @endif
            <button type="button" role="menuitem" wire:click="blockAccount(@js($post->author_did))" x-on:click="open = false" class="px-3 py-1 text-left text-red-600 hover:bg-red-50 dark:hover:bg-red-950">Block everywhere</button>
        @endif
    </span>
</span>
