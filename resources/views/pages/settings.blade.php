<?php

use App\Actions\CatchUpJetstream;
use App\Actions\FindAccount;
use App\Models\AccountFilter;
use App\Enums\FilterType;
use App\Models\Hashtag;
use App\Models\Setting;
use App\Services\Jetstream\CatchUpResult;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Client\HttpClientException;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

new #[Title('Settings')] class extends Component
{
    /** The open tab: "hashtags" or "accounts". */
    #[Url]
    public string $tab = 'hashtags';

    public string $followTag = '';

    public string $blockTag = '';

    public string $followAccount = '';

    public string $blockAccount = '';

    public function add(string $type): void
    {
        $filterType = FilterType::from($type);
        $field = $filterType === FilterType::Follow ? 'followTag' : 'blockTag';
        $tag = Hashtag::normalize($this->{$field});

        $this->resetErrorBag($field);

        validator([$field => $tag], [
            $field => Hashtag::tagRules(),
        ], [
            "{$field}.required" => 'Enter a hashtag.',
            "{$field}.regex" => 'A hashtag cannot contain spaces or "#".',
        ])->validate();

        $existing = Hashtag::query()->where('tag', $tag)->first();

        if ($existing instanceof Hashtag) {
            $this->addError($field, $existing->type === $filterType
                ? "#{$tag} is already in this list."
                : "#{$tag} is in the {$existing->type->label()} list. Use “Move” there to switch it.");

            return;
        }

        Hashtag::query()->create(['tag' => $tag, 'type' => $filterType, 'is_active' => true]);

        $this->reset($field);
        unset($this->hashtags);
    }

    public function toggle(int $hashtagId): void
    {
        $hashtag = Hashtag::query()->findOrFail($hashtagId);
        $hashtag->update(['is_active' => ! $hashtag->is_active]);
        unset($this->hashtags);
    }

    public function move(int $hashtagId): void
    {
        $hashtag = Hashtag::query()->findOrFail($hashtagId);
        $hashtag->update(['type' => $hashtag->type === FilterType::Follow ? FilterType::Block : FilterType::Follow]);
        unset($this->hashtags);
    }

    public function delete(int $hashtagId): void
    {
        Hashtag::query()->whereKey($hashtagId)->delete();
        unset($this->hashtags);
    }

    public function addAccount(string $type, FindAccount $findAccount): void
    {
        $filterType = FilterType::from($type);
        $field = $filterType === FilterType::Follow ? 'followAccount' : 'blockAccount';
        $input = mb_trim($this->{$field});

        $this->resetErrorBag($field);

        if ($input === '') {
            $this->addError($field, 'Enter a handle.');

            return;
        }

        $actor = FindAccount::normalizeActor($input);

        if ($actor === null) {
            $this->addError($field, 'Enter a handle like alice.bsky.social, a DID or a bsky.app profile link.');

            return;
        }

        try {
            $author = $findAccount->handle($actor);
        } catch (HttpClientException) {
            $this->addError($field, "Bluesky couldn't be reached. Try again in a moment.");

            return;
        }

        if ($author === null) {
            $this->addError($field, "No Bluesky account found for {$input}.");

            return;
        }

        $existing = AccountFilter::query()->where('author_did', $author->did)->first();

        if ($existing instanceof AccountFilter) {
            $this->addError($field, $existing->type === $filterType
                ? "{$author->displayName()} is already in this list."
                : "{$author->displayName()} is in the {$existing->type->label()} list. Use “Move” there to switch it.");

            return;
        }

        AccountFilter::query()->create(['author_did' => $author->did, 'type' => $filterType, 'is_active' => true]);

        $this->reset($field);
        unset($this->accounts);
    }

    public function toggleAccount(int $accountFilterId): void
    {
        $accountFilter = AccountFilter::query()->findOrFail($accountFilterId);
        $accountFilter->update(['is_active' => ! $accountFilter->is_active]);
        unset($this->accounts);
    }

    public function moveAccount(int $accountFilterId): void
    {
        $accountFilter = AccountFilter::query()->findOrFail($accountFilterId);
        $accountFilter->update(['type' => $accountFilter->type === FilterType::Follow ? FilterType::Block : FilterType::Follow]);
        unset($this->accounts);
    }

    public function deleteAccount(int $accountFilterId): void
    {
        AccountFilter::query()->whereKey($accountFilterId)->delete();
        unset($this->accounts);
    }

    /**
     * @return array<string, Collection<int, AccountFilter>>
     */
    #[Computed]
    public function accounts(): array
    {
        $accounts = AccountFilter::query()->with('author')->get()
            ->sortBy(fn (AccountFilter $accountFilter): string => Str::lower($accountFilter->author->displayName()));

        return [
            FilterType::Follow->value => $accounts->where('type', FilterType::Follow)->values(),
            FilterType::Block->value => $accounts->where('type', FilterType::Block)->values(),
        ];
    }

    #[Computed]
    public function hashtagCount(): int
    {
        return collect($this->hashtags)->sum(fn (Collection $hashtags): int => $hashtags->count());
    }

    #[Computed]
    public function accountCount(): int
    {
        return collect($this->accounts)->sum(fn (Collection $accounts): int => $accounts->count());
    }

    /**
     * @return array<string, Collection<int, Hashtag>>
     */
    #[Computed]
    public function hashtags(): array
    {
        $hashtags = Hashtag::query()->orderBy('tag')->get();

        return [
            FilterType::Follow->value => $hashtags->where('type', FilterType::Follow)->values(),
            FilterType::Block->value => $hashtags->where('type', FilterType::Block)->values(),
        ];
    }

    #[Computed]
    public function lastRun(): ?CatchUpResult
    {
        $lastRun = Setting::get(Setting::JetstreamLastRun);

        return is_array($lastRun) ? CatchUpResult::fromArray($lastRun) : null;
    }

    #[Computed]
    public function isRunning(): bool
    {
        return CatchUpJetstream::isRunning();
    }
};
?>

<div class="space-y-8">
    <h1 class="text-xl font-semibold">Settings</h1>

    <div role="tablist" aria-label="Filter lists" class="flex gap-1 border-b border-zinc-200 dark:border-zinc-800">
        @foreach (['hashtags' => 'Hashtags', 'accounts' => 'Accounts'] as $tabKey => $tabLabel)
            <button
                type="button"
                role="tab"
                wire:key="tab-{{ $tabKey }}"
                wire:click="$set('tab', '{{ $tabKey }}')"
                aria-selected="{{ $tab === $tabKey ? 'true' : 'false' }}"
                @class([
                    '-mb-px border-b-2 px-3 py-2 text-sm font-medium',
                    'border-sky-600 text-sky-700 dark:text-sky-300' => $tab === $tabKey,
                    'border-transparent text-zinc-500 hover:text-zinc-900 dark:hover:text-zinc-100' => $tab !== $tabKey,
                ])
            >
                {{ $tabLabel }}
                <span class="ml-1 rounded-full bg-zinc-100 px-1.5 text-xs text-zinc-500 dark:bg-zinc-800">{{ $tabKey === 'accounts' ? $this->accountCount : $this->hashtagCount }}</span>
            </button>
        @endforeach
    </div>

    @if ($tab === 'accounts')
        <div class="grid gap-6 sm:grid-cols-2">
            @foreach ([FilterType::Follow, FilterType::Block] as $type)
                @php($field = $type === FilterType::Follow ? 'followAccount' : 'blockAccount')

                <section wire:key="accounts-{{ $type->value }}" class="rounded-xl border border-zinc-200 bg-white p-4 dark:border-zinc-800 dark:bg-zinc-900">
                    <h2 class="font-medium">{{ $type->label() }} accounts</h2>
                    <p class="mt-1 text-sm text-zinc-500">
                        {{ $type === FilterType::Follow
                            ? 'All new top-level posts from these accounts are added, with or without a followed hashtag.'
                            : 'New posts from these accounts are never added.' }}
                    </p>

                    <form wire:submit="addAccount('{{ $type->value }}')" class="mt-4 flex gap-2">
                        <label class="sr-only" for="{{ $field }}">Add a {{ Str::lower($type->label()) }} account</label>
                        <input
                            id="{{ $field }}"
                            type="text"
                            wire:model="{{ $field }}"
                            placeholder="@handle.bsky.social"
                            autocomplete="off"
                            class="min-w-0 flex-1 rounded-lg border border-zinc-300 bg-white px-3 py-1.5 text-sm focus:border-sky-500 focus:outline-none focus:ring-2 focus:ring-sky-500/20 dark:border-zinc-700 dark:bg-zinc-950"
                        >
                        <button type="submit" wire:loading.attr="disabled" wire:target="addAccount" class="rounded-lg bg-zinc-900 px-3 py-1.5 text-sm font-medium text-white hover:bg-zinc-700 disabled:opacity-60 dark:bg-zinc-100 dark:text-zinc-900 dark:hover:bg-zinc-300">Add</button>
                    </form>
                    @error($field)
                        <p class="mt-2 text-sm text-red-600">{{ $message }}</p>
                    @enderror

                    <ul class="mt-4 divide-y divide-zinc-100 dark:divide-zinc-800">
                        @forelse ($this->accounts[$type->value] as $accountFilter)
                            <li wire:key="account-{{ $accountFilter->id }}" class="flex items-center gap-2 py-2 text-sm">
                                <a href="https://bsky.app/profile/{{ $accountFilter->author_did }}" target="_blank" rel="noopener noreferrer" @class(['min-w-0 flex-1 truncate hover:underline', 'text-zinc-400 line-through' => ! $accountFilter->is_active])>
                                    <span class="font-medium">{{ $accountFilter->author->displayName() }}</span>
                                    @if ($accountFilter->author->handle && $accountFilter->author->display_name)
                                        <span class="text-zinc-500">{{ '@'.$accountFilter->author->handle }}</span>
                                    @endif
                                </a>

                                <button type="button" wire:click="toggleAccount({{ $accountFilter->id }})" class="text-xs text-zinc-500 hover:text-zinc-900 dark:hover:text-zinc-100">
                                    {{ $accountFilter->is_active ? 'Pause' : 'Resume' }}
                                </button>
                                <button type="button" wire:click="moveAccount({{ $accountFilter->id }})" class="text-xs text-zinc-500 hover:text-zinc-900 dark:hover:text-zinc-100">
                                    Move
                                </button>
                                <button type="button" wire:click="deleteAccount({{ $accountFilter->id }})" class="text-xs text-red-600 hover:text-red-800" aria-label="Delete {{ $accountFilter->author->displayName() }}">
                                    Delete
                                </button>
                            </li>
                        @empty
                            <li class="py-2 text-sm text-zinc-500">No accounts yet.</li>
                        @endforelse
                    </ul>
                </section>
            @endforeach
        </div>
    @else
        <div class="grid gap-6 sm:grid-cols-2">
            @foreach ([FilterType::Follow, FilterType::Block] as $type)
                @php($field = $type === FilterType::Follow ? 'followTag' : 'blockTag')

                <section wire:key="list-{{ $type->value }}" class="rounded-xl border border-zinc-200 bg-white p-4 dark:border-zinc-800 dark:bg-zinc-900">
                    <h2 class="font-medium">{{ $type->label() }} hashtags</h2>
                    <p class="mt-1 text-sm text-zinc-500">
                        {{ $type === FilterType::Follow
                            ? 'New posts with any of these tags are added to the feed.'
                            : 'New posts with any of these tags are never added.' }}
                    </p>

                    <form wire:submit="add('{{ $type->value }}')" class="mt-4 flex gap-2">
                        <label class="sr-only" for="{{ $field }}">Add a {{ Str::lower($type->label()) }} hashtag</label>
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
                        @forelse ($this->hashtags[$type->value] as $hashtag)
                            <li wire:key="hashtag-{{ $hashtag->id }}" class="flex items-center gap-2 py-2 text-sm">
                                <span @class(['flex-1 truncate font-medium', 'text-zinc-400 line-through' => ! $hashtag->is_active])>#{{ $hashtag->tag }}</span>

                                <button type="button" wire:click="toggle({{ $hashtag->id }})" class="text-xs text-zinc-500 hover:text-zinc-900 dark:hover:text-zinc-100">
                                    {{ $hashtag->is_active ? 'Pause' : 'Resume' }}
                                </button>
                                <button type="button" wire:click="move({{ $hashtag->id }})" class="text-xs text-zinc-500 hover:text-zinc-900 dark:hover:text-zinc-100">
                                    Move
                                </button>
                                <button type="button" wire:click="delete({{ $hashtag->id }})" class="text-xs text-red-600 hover:text-red-800" aria-label="Delete #{{ $hashtag->tag }}">
                                    Delete
                                </button>
                            </li>
                        @empty
                            <li class="py-2 text-sm text-zinc-500">No hashtags yet.</li>
                        @endforelse
                    </ul>
                </section>
            @endforeach
        </div>
    @endif

    <p class="text-sm text-zinc-500">Blocks always win: a post from a followed account is still skipped if it has a blocked hashtag. Changes apply to posts collected from now on. Posts already in the feed are not changed.</p>

    <section class="rounded-xl border border-zinc-200 bg-white p-4 text-sm dark:border-zinc-800 dark:bg-zinc-900">
        <h2 class="font-medium">Collection status</h2>

        @if ($this->isRunning)
            <p class="mt-2 text-sky-700 dark:text-sky-300">A refresh is running right now.</p>
        @endif

        @if ($this->lastRun === null)
            <p class="mt-2 text-zinc-500">No refresh has run yet. It runs every {{ config('services.jetstream.refresh_interval_minutes') }} minutes when the scheduler is running, or from the Refresh button on the feed.</p>
        @else
            <dl class="mt-3 grid grid-cols-[auto_1fr] gap-x-4 gap-y-1">
                <dt class="text-zinc-500">Last run</dt>
                <dd>{{ \Illuminate\Support\Carbon::parse($this->lastRun->finishedAt)->diffForHumans() }}</dd>

                @unless ($this->lastRun->initialised)
                    <dt class="text-zinc-500">Events read</dt>
                    <dd>{{ number_format($this->lastRun->processed) }}</dd>

                    <dt class="text-zinc-500">Posts stored</dt>
                    <dd>{{ number_format($this->lastRun->stored) }}</dd>

                    <dt class="text-zinc-500">Behind live</dt>
                    <dd>{{ $this->lastRun->caughtUp ? 'Caught up' : \Carbon\CarbonInterval::seconds($this->lastRun->lagSeconds)->cascade()->forHumans(short: true) }}</dd>
                @endunless
            </dl>

            @if ($this->lastRun->initialised)
                <p class="mt-2 text-zinc-500">Collection started at this point. Earlier posts are not collected.</p>
            @endif

            @if ($this->lastRun->gapSeconds)
                <p class="mt-3 rounded-lg bg-amber-50 px-3 py-2 text-amber-800 dark:bg-amber-950 dark:text-amber-200">
                    Posts were missed: Jetstream no longer had {{ \Carbon\CarbonInterval::seconds($this->lastRun->gapSeconds)->cascade()->forHumans(short: true) }} of events since the previous run.
                </p>
            @endif

            @if ($this->lastRun->error)
                <p class="mt-3 rounded-lg bg-red-50 px-3 py-2 text-red-800 dark:bg-red-950 dark:text-red-200">Last error: {{ $this->lastRun->error }}</p>
            @endif
        @endif
    </section>
</div>
