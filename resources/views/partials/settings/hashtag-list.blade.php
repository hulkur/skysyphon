{{-- Expects: $title, $description, $field (input property), $submit (add action), $hashtags (Collection<Hashtag>), $blockedTags (array<string, true>, marks follows that a block overrides). --}}
<section class="rounded-xl border border-zinc-200 bg-white p-4 dark:border-zinc-800 dark:bg-zinc-900">
    <h2 class="font-medium">{{ $title }}</h2>
    <p class="mt-1 text-sm text-zinc-500">{{ $description }}</p>

    <form wire:submit="{{ $submit }}" class="mt-4 flex gap-2">
        <label class="sr-only" for="{{ $field }}">{{ $title }}: add a hashtag</label>
        <input
            id="{{ $field }}"
            type="text"
            wire:model="{{ $field }}"
            placeholder="#hashtag"
            autocomplete="off"
            class="min-w-0 flex-1 rounded-lg border border-zinc-300 bg-white px-3 py-1.5 text-sm focus:border-sky-500 focus:outline-none focus:ring-2 focus:ring-sky-500/20 dark:border-zinc-700 dark:bg-zinc-950"
        >
        <button type="submit" class="rounded-lg bg-zinc-900 px-3 py-1.5 text-sm font-medium text-white hover:bg-zinc-700 dark:bg-zinc-100 dark:text-zinc-900 dark:hover:bg-zinc-300">Add</button>
    </form>
    @error($field)
        <p class="mt-2 text-sm text-red-600">{{ $message }}</p>
    @enderror

    <ul class="mt-4 divide-y divide-zinc-100 dark:divide-zinc-800">
        @forelse ($hashtags as $hashtag)
            <li wire:key="hashtag-{{ $hashtag->id }}" class="flex items-center gap-2 py-2 text-sm">
                <span @class(['flex-1 truncate font-medium', 'text-zinc-400 line-through' => ! $hashtag->is_active])>#{{ $hashtag->tag }}</span>

                @if (isset($blockedTags[$hashtag->tag]))
                    <span class="rounded-full bg-red-50 px-1.5 text-xs text-red-700 dark:bg-red-950 dark:text-red-300" title="Blocked everywhere, so this follow collects nothing">blocked</span>
                @endif

                <button type="button" wire:click="toggleHashtag({{ $hashtag->id }})" class="text-xs text-zinc-500 hover:text-zinc-900 dark:hover:text-zinc-100">
                    {{ $hashtag->is_active ? 'Pause' : 'Resume' }}
                </button>
                <button type="button" wire:click="deleteHashtag({{ $hashtag->id }})" class="text-xs text-red-600 hover:text-red-800" aria-label="Delete #{{ $hashtag->tag }}">
                    Delete
                </button>
            </li>
        @empty
            <li class="py-2 text-sm text-zinc-500">No hashtags yet.</li>
        @endforelse
    </ul>
</section>
