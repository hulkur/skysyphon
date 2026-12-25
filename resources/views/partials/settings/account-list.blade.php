{{-- Expects: $title, $description, $field (input property), $submit (add action), $accounts (Collection<AccountFilter> with author), $blockedDids (array<string, true>, marks follows that a block overrides). --}}
<section class="rounded-xl border border-zinc-200 bg-white p-4 dark:border-zinc-800 dark:bg-zinc-900">
    <h2 class="font-medium">{{ $title }}</h2>
    <p class="mt-1 text-sm text-zinc-500">{{ $description }}</p>

    <form wire:submit="{{ $submit }}" class="mt-4 flex gap-2">
        <label class="sr-only" for="{{ $field }}">{{ $title }}: add an account</label>
        <input
            id="{{ $field }}"
            type="text"
            wire:model="{{ $field }}"
            placeholder="@handle.bsky.social"
            autocomplete="off"
            class="min-w-0 flex-1 rounded-lg border border-zinc-300 bg-white px-3 py-1.5 text-sm focus:border-sky-500 focus:outline-none focus:ring-2 focus:ring-sky-500/20 dark:border-zinc-700 dark:bg-zinc-950"
        >
        <button type="submit" wire:loading.attr="disabled" wire:target="{{ $submit }}" class="rounded-lg bg-zinc-900 px-3 py-1.5 text-sm font-medium text-white hover:bg-zinc-700 disabled:opacity-60 dark:bg-zinc-100 dark:text-zinc-900 dark:hover:bg-zinc-300">Add</button>
    </form>
    @error($field)
        <p class="mt-2 text-sm text-red-600">{{ $message }}</p>
    @enderror

    <ul class="mt-4 divide-y divide-zinc-100 dark:divide-zinc-800">
        @forelse ($accounts as $accountFilter)
            <li wire:key="account-{{ $accountFilter->id }}" class="flex items-center gap-2 py-2 text-sm">
                <a href="https://bsky.app/profile/{{ $accountFilter->author_did }}" target="_blank" rel="noopener noreferrer" @class(['min-w-0 flex-1 truncate hover:underline', 'text-zinc-400 line-through' => ! $accountFilter->is_active])>
                    <span class="font-medium">{{ $accountFilter->displayName() }}</span>
                    @if ($accountFilter->author?->handle && $accountFilter->author->display_name)
                        <span class="text-zinc-500">{{ '@'.$accountFilter->author->handle }}</span>
                    @endif
                </a>

                @if (isset($blockedDids[$accountFilter->author_did]))
                    <span class="rounded-full bg-red-50 px-1.5 text-xs text-red-700 dark:bg-red-950 dark:text-red-300" title="Blocked everywhere, so this follow collects nothing">blocked</span>
                @endif

                <button type="button" wire:click="toggleAccount({{ $accountFilter->id }})" class="text-xs text-zinc-500 hover:text-zinc-900 dark:hover:text-zinc-100">
                    {{ $accountFilter->is_active ? 'Pause' : 'Resume' }}
                </button>
                <button type="button" wire:click="deleteAccount({{ $accountFilter->id }})" class="text-xs text-red-600 hover:text-red-800" aria-label="Delete {{ $accountFilter->displayName() }}">
                    Delete
                </button>
            </li>
        @empty
            <li class="py-2 text-sm text-zinc-500">No accounts yet.</li>
        @endforelse
    </ul>
</section>
