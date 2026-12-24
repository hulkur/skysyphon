{{-- Expects: $post (with author loaded) and $type (?FilterType, the account's current list). --}}
@php
    use App\Enums\FilterType;
    $isFollowed = $type === FilterType::Follow;
    $isBlocked = $type === FilterType::Block;
    $name = $post->author?->displayName() ?? $post->author_did;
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
        <span class="px-3 py-1 text-xs text-zinc-500">{{ $post->author?->handle ? '@'.$post->author->handle : $name }}{{ $isFollowed ? ' · followed' : '' }}{{ $isBlocked ? ' · blocked' : '' }}</span>
        @unless ($isFollowed)
            <button type="button" role="menuitem" wire:click="followAccount(@js($post->author_did))" x-on:click="open = false" class="px-3 py-1 text-left text-zinc-800 hover:bg-zinc-100 dark:text-zinc-100 dark:hover:bg-zinc-800">{{ $isBlocked ? 'Move to followed' : 'Follow account' }}</button>
        @endunless
        @unless ($isBlocked)
            <button type="button" role="menuitem" wire:click="blockAccount(@js($post->author_did))" x-on:click="open = false" class="px-3 py-1 text-left text-red-600 hover:bg-red-50 dark:hover:bg-red-950">{{ $isFollowed ? 'Move to blocked' : 'Block account' }}</button>
        @endunless
    </span>
</span>
