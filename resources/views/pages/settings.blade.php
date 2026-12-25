<?php

use App\Actions\CatchUpJetstream;
use App\Actions\DeleteFeed;
use App\Actions\FindAccount;
use App\Enums\FilterType;
use App\Models\AccountFilter;
use App\Models\Author;
use App\Models\Feed;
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
    public const string BlockedTab = 'blocked';

    /** The open tab: a feed id, or "blocked". Empty means the main feed. */
    #[Url]
    public string $tab = '';

    public string $newFeedName = '';

    public string $feedName = '';

    public string $followTag = '';

    public string $blockTag = '';

    public string $followAccount = '';

    public string $blockAccount = '';

    public function mount(): void
    {
        $this->feedName = $this->selectedFeed?->name ?? '';
    }

    public function updatedTab(): void
    {
        unset($this->selectedFeed);
        $this->feedName = $this->selectedFeed?->name ?? '';
        $this->reset('followTag', 'blockTag', 'followAccount', 'blockAccount');
        $this->resetErrorBag();
    }

    public function createFeed(): void
    {
        $this->validate(['newFeedName' => Feed::nameRules()], [
            'newFeedName.required' => 'Enter a name for the feed.',
            'newFeedName.unique' => 'There is already a feed with that name.',
        ]);

        $feed = Feed::query()->create(['name' => mb_trim($this->newFeedName)]);

        $this->reset('newFeedName');
        unset($this->feeds);
        $this->tab = (string) $feed->id;
        $this->updatedTab();
    }

    public function renameFeed(): void
    {
        $feed = $this->selectedFeed;

        if (! $feed instanceof Feed) {
            return;
        }

        $this->validate(['feedName' => Feed::nameRules($feed)], [
            'feedName.required' => 'Enter a name for the feed.',
            'feedName.unique' => 'There is already a feed with that name.',
        ]);

        $feed->update(['name' => mb_trim($this->feedName)]);
        unset($this->feeds);
    }

    public function deleteFeed(DeleteFeed $deleteFeed): void
    {
        $feed = $this->selectedFeed;

        if (! $feed instanceof Feed || $feed->is_main) {
            return;
        }

        $deleteFeed->handle($feed);

        unset($this->feeds);
        $this->tab = '';
        $this->updatedTab();
    }

    public function followHashtag(): void
    {
        $feed = $this->selectedFeed;
        $tag = $this->validatedTag('followTag');

        if (! $feed instanceof Feed || $tag === null) {
            return;
        }

        if (isset($this->blockedTags[$tag])) {
            $this->addError('followTag', "#{$tag} is blocked everywhere. Unblock it on the Blocked tab first.");

            return;
        }

        if ($feed->hashtags()->where('tag', $tag)->exists()) {
            $this->addError('followTag', "#{$tag} is already followed in {$feed->name}.");

            return;
        }

        Hashtag::follow($tag, $feed);
        $this->reset('followTag');
        $this->forgetLists();
    }

    public function blockHashtag(): void
    {
        $tag = $this->validatedTag('blockTag');

        if ($tag === null) {
            return;
        }

        if (isset($this->blockedTags[$tag])) {
            $this->addError('blockTag', "#{$tag} is already blocked.");

            return;
        }

        Hashtag::block($tag);
        $this->reset('blockTag');
        $this->forgetLists();
    }

    public function toggleHashtag(int $hashtagId): void
    {
        $hashtag = Hashtag::query()->findOrFail($hashtagId);
        $hashtag->update(['is_active' => ! $hashtag->is_active]);
        $this->forgetLists();
    }

    public function deleteHashtag(int $hashtagId): void
    {
        Hashtag::query()->whereKey($hashtagId)->delete();
        $this->forgetLists();
    }

    public function followAccount(FindAccount $findAccount): void
    {
        $feed = $this->selectedFeed;
        $author = $this->findAuthor('followAccount', $findAccount);

        if (! $feed instanceof Feed || ! $author instanceof Author) {
            return;
        }

        if (isset($this->blockedDids[$author->did])) {
            $this->addError('followAccount', "{$author->displayName()} is blocked everywhere. Unblock them on the Blocked tab first.");

            return;
        }

        if ($feed->accountFilters()->where('author_did', $author->did)->exists()) {
            $this->addError('followAccount', "{$author->displayName()} is already followed in {$feed->name}.");

            return;
        }

        AccountFilter::follow($author->did, $feed);
        $this->reset('followAccount');
        $this->forgetLists();
    }

    public function blockAccount(FindAccount $findAccount): void
    {
        $author = $this->findAuthor('blockAccount', $findAccount);

        if (! $author instanceof Author) {
            return;
        }

        if (isset($this->blockedDids[$author->did])) {
            $this->addError('blockAccount', "{$author->displayName()} is already blocked.");

            return;
        }

        AccountFilter::block($author->did);
        $this->reset('blockAccount');
        $this->forgetLists();
    }

    public function toggleAccount(int $accountFilterId): void
    {
        $accountFilter = AccountFilter::query()->findOrFail($accountFilterId);
        $accountFilter->update(['is_active' => ! $accountFilter->is_active]);
        $this->forgetLists();
    }

    public function deleteAccount(int $accountFilterId): void
    {
        AccountFilter::query()->whereKey($accountFilterId)->delete();
        $this->forgetLists();
    }

    /**
     * Feeds for the tabs, with how many follows each holds.
     *
     * @return Collection<int, Feed>
     */
    #[Computed]
    public function feeds(): Collection
    {
        return Feed::query()->ordered()->withCount(['hashtags', 'accountFilters'])->get();
    }

    /**
     * The feed whose tab is open, or null on the Blocked tab. Unknown ids fall back to the main feed.
     */
    #[Computed]
    public function selectedFeed(): ?Feed
    {
        if ($this->tab === self::BlockedTab) {
            return null;
        }

        return Feed::query()->find((int) $this->tab) ?? Feed::main();
    }

    /**
     * @return Collection<int, Hashtag>
     */
    #[Computed]
    public function followedHashtags(): Collection
    {
        return $this->selectedFeed?->hashtags()->orderBy('tag')->get() ?? new Collection;
    }

    /**
     * @return Collection<int, AccountFilter>
     */
    #[Computed]
    public function followedAccounts(): Collection
    {
        return $this->sortedAccounts($this->selectedFeed?->accountFilters()->with('author')->get() ?? new Collection);
    }

    /**
     * @return Collection<int, Hashtag>
     */
    #[Computed]
    public function blockedHashtags(): Collection
    {
        return Hashtag::query()->ofType(FilterType::Block)->orderBy('tag')->get();
    }

    /**
     * @return Collection<int, AccountFilter>
     */
    #[Computed]
    public function blockedAccounts(): Collection
    {
        return $this->sortedAccounts(AccountFilter::query()->where('type', FilterType::Block)->with('author')->get());
    }

    /**
     * @return array<string, true>
     */
    #[Computed]
    public function blockedTags(): array
    {
        return array_fill_keys($this->blockedHashtags->pluck('tag')->all(), true);
    }

    /**
     * @return array<string, true>
     */
    #[Computed]
    public function blockedDids(): array
    {
        return array_fill_keys($this->blockedAccounts->pluck('author_did')->all(), true);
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

    /**
     * The normalised tag from an input, or null after adding a validation error.
     */
    private function validatedTag(string $field): ?string
    {
        $tag = Hashtag::normalize($this->{$field});

        $this->resetErrorBag($field);

        $validator = validator([$field => $tag], [
            $field => Hashtag::tagRules(),
        ], [
            "{$field}.required" => 'Enter a hashtag.',
            "{$field}.regex" => 'A hashtag cannot contain spaces or "#".',
        ]);

        if ($validator->fails()) {
            $this->setErrorBag($validator->errors());

            return null;
        }

        return $tag;
    }

    /**
     * Look up the account typed into an input, or return null after adding an error.
     */
    private function findAuthor(string $field, FindAccount $findAccount): ?Author
    {
        $input = mb_trim($this->{$field});

        $this->resetErrorBag($field);

        if ($input === '') {
            $this->addError($field, 'Enter a handle.');

            return null;
        }

        $actor = FindAccount::normalizeActor($input);

        if ($actor === null) {
            $this->addError($field, 'Enter a handle like alice.bsky.social, a DID or a bsky.app profile link.');

            return null;
        }

        try {
            $author = $findAccount->handle($actor);
        } catch (HttpClientException) {
            $this->addError($field, "Bluesky couldn't be reached. Try again in a moment.");

            return null;
        }

        if ($author === null) {
            $this->addError($field, "No Bluesky account found for {$input}.");
        }

        return $author;
    }

    /**
     * @param  Collection<int, AccountFilter>  $accounts
     * @return Collection<int, AccountFilter>
     */
    private function sortedAccounts(Collection $accounts): Collection
    {
        return $accounts->sortBy(fn (AccountFilter $accountFilter): string => Str::lower($accountFilter->displayName()))->values();
    }

    private function forgetLists(): void
    {
        unset($this->feeds, $this->followedHashtags, $this->followedAccounts, $this->blockedHashtags, $this->blockedAccounts, $this->blockedTags, $this->blockedDids);
    }
};
?>

<div class="space-y-6">
    <h1 class="text-xl font-semibold">Settings</h1>

    <div class="flex flex-wrap items-end justify-between gap-3 border-b border-zinc-200 dark:border-zinc-800">
        <div role="tablist" aria-label="Feeds and blocks" class="flex flex-wrap gap-1">
            @foreach ($this->feeds as $tabFeed)
                @php($isOpen = $this->selectedFeed?->is($tabFeed) ?? false)
                <button
                    type="button"
                    role="tab"
                    wire:key="tab-{{ $tabFeed->id }}"
                    wire:click="$set('tab', '{{ $tabFeed->id }}')"
                    aria-selected="{{ $isOpen ? 'true' : 'false' }}"
                    @class([
                        '-mb-px border-b-2 px-3 py-2 text-sm font-medium',
                        'border-sky-600 text-sky-700 dark:text-sky-300' => $isOpen,
                        'border-transparent text-zinc-500 hover:text-zinc-900 dark:hover:text-zinc-100' => ! $isOpen,
                    ])
                >
                    {{ $tabFeed->name }}
                    <span class="ml-1 rounded-full bg-zinc-100 px-1.5 text-xs text-zinc-500 dark:bg-zinc-800">{{ $tabFeed->hashtags_count + $tabFeed->account_filters_count }}</span>
                </button>
            @endforeach

            <button
                type="button"
                role="tab"
                wire:key="tab-blocked"
                wire:click="$set('tab', 'blocked')"
                aria-selected="{{ $this->selectedFeed === null ? 'true' : 'false' }}"
                @class([
                    '-mb-px border-b-2 px-3 py-2 text-sm font-medium',
                    'border-red-600 text-red-700 dark:text-red-300' => $this->selectedFeed === null,
                    'border-transparent text-zinc-500 hover:text-zinc-900 dark:hover:text-zinc-100' => $this->selectedFeed !== null,
                ])
            >
                Blocked
                <span class="ml-1 rounded-full bg-zinc-100 px-1.5 text-xs text-zinc-500 dark:bg-zinc-800">{{ $this->blockedHashtags->count() + $this->blockedAccounts->count() }}</span>
            </button>
        </div>

        <form wire:submit="createFeed" class="mb-2 flex gap-2">
            <label class="sr-only" for="newFeedName">New feed name</label>
            <input
                id="newFeedName"
                type="text"
                wire:model="newFeedName"
                placeholder="New feed"
                autocomplete="off"
                maxlength="50"
                class="w-36 rounded-lg border border-zinc-300 bg-white px-3 py-1.5 text-sm focus:border-sky-500 focus:outline-none focus:ring-2 focus:ring-sky-500/20 dark:border-zinc-700 dark:bg-zinc-950"
            >
            <button type="submit" class="rounded-lg border border-zinc-300 px-3 py-1.5 text-sm hover:bg-zinc-100 dark:border-zinc-700 dark:hover:bg-zinc-800">Create</button>
        </form>
    </div>
    @error('newFeedName')
        <p class="-mt-4 text-right text-sm text-red-600">{{ $message }}</p>
    @enderror

    @if ($this->selectedFeed)
        @php($selectedFeed = $this->selectedFeed)

        <section wire:key="feed-{{ $selectedFeed->id }}" class="flex flex-wrap items-start gap-3">
            <form wire:submit="renameFeed" class="flex flex-1 flex-wrap items-center gap-2">
                <label for="feedName" class="text-sm text-zinc-500">Feed name</label>
                <input
                    id="feedName"
                    type="text"
                    wire:model="feedName"
                    maxlength="50"
                    class="min-w-0 flex-1 rounded-lg border border-zinc-300 bg-white px-3 py-1.5 text-sm focus:border-sky-500 focus:outline-none focus:ring-2 focus:ring-sky-500/20 sm:max-w-xs dark:border-zinc-700 dark:bg-zinc-950"
                >
                <button type="submit" class="rounded-lg border border-zinc-300 px-3 py-1.5 text-sm hover:bg-zinc-100 dark:border-zinc-700 dark:hover:bg-zinc-800">Rename</button>
                <a href="{{ $selectedFeed->is_main ? route('home') : route('feeds.show', $selectedFeed) }}" wire:navigate class="text-sm text-sky-600 hover:underline">Open feed</a>
            </form>

            @if ($selectedFeed->is_main)
                <p class="py-1.5 text-sm text-zinc-500">The main feed can't be deleted.</p>
            @else
                <button
                    type="button"
                    wire:click="deleteFeed"
                    wire:confirm="Delete the feed “{{ $selectedFeed->name }}”? Its follows are removed, and so are posts that are in no other feed."
                    class="rounded-lg border border-red-300 px-3 py-1.5 text-sm text-red-700 hover:bg-red-50 dark:border-red-800 dark:text-red-300 dark:hover:bg-red-950"
                >Delete feed</button>
            @endif
        </section>
        @error('feedName')
            <p class="-mt-4 text-sm text-red-600">{{ $message }}</p>
        @enderror

        <div class="grid gap-6 sm:grid-cols-2">
            @include('partials.settings.hashtag-list', [
                'title' => 'Followed hashtags',
                'description' => 'New posts with any of these tags are added to '.$selectedFeed->name.'.',
                'field' => 'followTag',
                'submit' => 'followHashtag',
                'hashtags' => $this->followedHashtags,
                'blockedTags' => $this->blockedTags,
            ])

            @include('partials.settings.account-list', [
                'title' => 'Followed accounts',
                'description' => 'All new top-level posts from these accounts are added to '.$selectedFeed->name.', with or without a followed hashtag.',
                'field' => 'followAccount',
                'submit' => 'followAccount',
                'accounts' => $this->followedAccounts,
                'blockedDids' => $this->blockedDids,
            ])
        </div>
    @else
        <div class="grid gap-6 sm:grid-cols-2">
            @include('partials.settings.hashtag-list', [
                'title' => 'Blocked hashtags',
                'description' => 'New posts with any of these tags are never added to any feed.',
                'field' => 'blockTag',
                'submit' => 'blockHashtag',
                'hashtags' => $this->blockedHashtags,
                'blockedTags' => [],
            ])

            @include('partials.settings.account-list', [
                'title' => 'Blocked accounts',
                'description' => 'New posts from these accounts are never added to any feed.',
                'field' => 'blockAccount',
                'submit' => 'blockAccount',
                'accounts' => $this->blockedAccounts,
                'blockedDids' => [],
            ])
        </div>
    @endif

    <p class="text-sm text-zinc-500">Follows belong to one feed; blocks apply to every feed and always win, so a followed hashtag or account that is also blocked collects nothing. A post can appear in several feeds. Changes apply to posts collected from now on. Posts already in a feed are not changed.</p>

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
