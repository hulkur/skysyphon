{{-- Expects: $tag (normalised), $label, $isFollowed (in this feed), $isBlocked (everywhere), $feedName, $badge (bool). Rendered inline, so keep it free of meaningful newlines. --}}
@php
    $itemClass = 'px-3 py-1 text-left text-zinc-800 hover:bg-zinc-100 dark:text-zinc-100 dark:hover:bg-zinc-800';
    $dangerClass = 'px-3 py-1 text-left text-red-600 hover:bg-red-50 dark:hover:bg-red-950';
@endphp
<span
    x-data="{ open: false, timer: null, show() { clearTimeout(this.timer); this.timer = setTimeout(() => this.open = true, 400) }, hide() { clearTimeout(this.timer); this.timer = setTimeout(() => this.open = false, 150) } }"
    x-on:mouseenter="show()"
    x-on:mouseleave="hide()"
    x-on:focusin="clearTimeout(timer); open = true"
    x-on:focusout="hide()"
    x-on:keydown.escape="open = false"
    class="relative inline-block"
><a href="https://bsky.app/hashtag/{{ rawurlencode($tag) }}" target="_blank" rel="noopener noreferrer nofollow" @class([
    'rounded-full bg-zinc-100 px-2 py-0.5 text-xs text-zinc-600 hover:bg-zinc-200 dark:bg-zinc-800 dark:text-zinc-300 dark:hover:bg-zinc-700' => $badge,
    'text-sky-600 hover:underline dark:text-sky-400' => ! $badge,
])>{{ $label }}</a><span x-cloak x-show="open" x-transition.opacity.duration.100ms class="absolute left-0 top-full z-20 mt-1 flex w-max flex-col rounded-lg border border-zinc-200 bg-white py-1 text-sm font-normal not-italic shadow-lg dark:border-zinc-700 dark:bg-zinc-900" role="menu"><span class="px-3 py-1 text-xs text-zinc-500">#{{ $tag }}{{ $isBlocked ? ' · blocked everywhere' : ($isFollowed ? ' · followed in '.$feedName : '') }}</span>@if ($isBlocked)<button type="button" role="menuitem" wire:click="unblockHashtag(@js($tag))" x-on:click="open = false" class="{{ $itemClass }}">Unblock</button>@else @if ($isFollowed)<button type="button" role="menuitem" wire:click="unfollowHashtag(@js($tag))" x-on:click="open = false" class="{{ $itemClass }}">Unfollow in {{ $feedName }}</button>@else<button type="button" role="menuitem" wire:click="followHashtag(@js($tag))" x-on:click="open = false" class="{{ $itemClass }}">Follow in {{ $feedName }}</button>@endif <button type="button" role="menuitem" wire:click="blockHashtag(@js($tag))" x-on:click="open = false" class="{{ $dangerClass }}">Block everywhere</button>@endif</span></span>
