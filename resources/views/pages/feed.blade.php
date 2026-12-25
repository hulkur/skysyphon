<?php

use App\Actions\CatchUpJetstream;
use App\Actions\RefreshFeed;
use App\Enums\FilterType;
use App\Jobs\RefreshFeedJob;
use App\Models\AccountFilter;
use App\Models\Author;
use App\Models\Feed;
use App\Models\Hashtag;
use App\Models\Post;
use App\Models\Setting;
use App\Services\Jetstream\CatchUpResult;
use App\Services\RichText;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Feed')] class extends Component
{
    use WithPagination;

    public Feed $feed;

    #[Url(as: 'unseen')]
    public bool $unseenOnly = false;

    public bool $refreshing = false;

    public ?int $latestIdBeforeRefresh = null;

    public ?string $notice = null;

    public bool $waitingForWorker = false;

    public ?string $refreshRequestedAt = null;

    public function mount(?Feed $feed = null): void
    {
        $this->feed = $feed ?? Feed::main();
        $this->refreshing = RefreshFeed::isPending();
    }

    public function refresh(): void
    {
        if (! RefreshFeed::isPending()) {
            RefreshFeed::markRequested();
            dispatch(new RefreshFeedJob);
        }

        $this->refreshing = true;
        $this->refreshRequestedAt = now()->toIso8601String();
        $this->waitingForWorker = false;
        $this->latestIdBeforeRefresh = (int) Post::query()->max('id');
        $this->notice = null;
    }

    /**
     * Polled while a refresh is pending; reports the result for this feed once it has finished.
     */
    public function checkRefresh(): void
    {
        if (RefreshFeed::isPending()) {
            $requestedAt = RefreshFeed::requestedAt();
            $this->waitingForWorker = ! CatchUpJetstream::isRunning()
                && $requestedAt !== null
                && $requestedAt->lt(now()->subSeconds(RefreshFeed::WorkerExpectedWithinSeconds));

            return;
        }

        $finishedAt = $this->lastRun?->finishedAt;
        $ran = $finishedAt !== null && $finishedAt !== ''
            && ($this->refreshRequestedAt === null || Carbon::parse($finishedAt)->gte(Carbon::parse($this->refreshRequestedAt)));

        $this->refreshing = false;
        $this->waitingForWorker = false;
        $this->refreshRequestedAt = null;
        $newPosts = $this->feed->posts()->where('posts.id', '>', $this->latestIdBeforeRefresh ?? PHP_INT_MAX)->count();
        $this->notice = match (true) {
            ! $ran => 'The refresh did not run: no queue worker picked it up. It will run once a worker starts.',
            $newPosts === 1 => '1 new post.',
            default => "{$newPosts} new posts.",
        };
        $this->latestIdBeforeRefresh = null;

        $this->resetPage();
        $this->forgetComputed();
        $this->dispatch('feed-updated');
    }

    public function followHashtag(string $tag): void
    {
        $tag = Hashtag::normalize($tag);

        if (! $this->isUsableTag($tag)) {
            return;
        }

        if (isset($this->blockedTags[$tag])) {
            $this->notice = "#{$tag} is blocked. Unblock it first.";

            return;
        }

        Hashtag::follow($tag, $this->feed);
        $this->forgetFilters();
        $this->notice = "#{$tag} is now followed in {$this->feed->name}. New posts with it will be collected from now on.";
    }

    public function unfollowHashtag(string $tag): void
    {
        $tag = Hashtag::normalize($tag);
        $this->feed->hashtags()->where('tag', $tag)->delete();
        $this->forgetFilters();
        $this->notice = "#{$tag} is no longer followed in {$this->feed->name}. Posts already here stay.";
    }

    public function blockHashtag(string $tag): void
    {
        $tag = Hashtag::normalize($tag);

        if (! $this->isUsableTag($tag)) {
            return;
        }

        Hashtag::block($tag);
        $this->forgetFilters();
        $this->notice = "#{$tag} is now blocked in every feed. New posts with it won't be collected.";
    }

    public function unblockHashtag(string $tag): void
    {
        $tag = Hashtag::normalize($tag);
        Hashtag::query()->ofType(FilterType::Block)->where('tag', $tag)->delete();
        $this->forgetFilters();
        $this->notice = "#{$tag} is no longer blocked.";
    }

    public function followAccount(string $did): void
    {
        $author = $this->knownAuthor($did);

        if (! $author instanceof Author) {
            return;
        }

        if (isset($this->blockedDids[$did])) {
            $this->notice = "{$author->displayName()} is blocked. Unblock them first.";

            return;
        }

        AccountFilter::follow($did, $this->feed);
        $this->forgetFilters();
        $this->notice = "{$author->displayName()} is now followed in {$this->feed->name}. Their new posts will be collected from now on.";
    }

    public function unfollowAccount(string $did): void
    {
        $author = $this->knownAuthor($did);

        if (! $author instanceof Author) {
            return;
        }

        $this->feed->accountFilters()->where('author_did', $did)->delete();
        $this->forgetFilters();
        $this->notice = "{$author->displayName()} is no longer followed in {$this->feed->name}. Posts already here stay.";
    }

    public function blockAccount(string $did): void
    {
        $author = $this->knownAuthor($did);

        if (! $author instanceof Author) {
            return;
        }

        AccountFilter::block($did);
        $this->forgetFilters();
        $this->notice = "{$author->displayName()} is now blocked in every feed. Their new posts won't be collected.";
    }

    public function unblockAccount(string $did): void
    {
        $author = $this->knownAuthor($did);

        if (! $author instanceof Author) {
            return;
        }

        AccountFilter::query()->where('author_did', $did)->where('type', FilterType::Block)->delete();
        $this->forgetFilters();
        $this->notice = "{$author->displayName()} is no longer blocked.";
    }

    public function markAllSeen(): void
    {
        $this->feed->markAllSeen();
        $this->forgetComputed();
        $this->dispatch('feed-updated');
    }

    public function markSeenUpTo(int $postId): void
    {
        $this->feed->markSeenUpTo($postId);
        $this->forgetComputed();
        $this->dispatch('feed-updated');
    }

    public function updatedUnseenOnly(): void
    {
        $this->resetPage();
    }

    /**
     * @return LengthAwarePaginator<int, Post>
     */
    #[Computed]
    public function posts(): LengthAwarePaginator
    {
        return $this->feed->posts()
            ->with(['author', 'hashtags' => fn ($query) => $query->where('feed_id', $this->feed->id)])
            ->when($this->unseenOnly, fn ($query) => $query->where('posts.id', '>', $this->feed->seen_post_id))
            ->orderByDesc('posted_at')
            ->orderByDesc('posts.id')
            ->paginate(25);
    }

    /**
     * All feeds for the switcher, with their unseen counts.
     *
     * @return Collection<int, Feed>
     */
    #[Computed]
    public function feeds(): Collection
    {
        return Feed::query()->ordered()->withUnseenCount()->get();
    }

    #[Computed]
    public function unseenCount(): int
    {
        return $this->feed->unseenCount();
    }

    #[Computed]
    public function hasFollows(): bool
    {
        return $this->feed->hashtags()->exists() || $this->feed->accountFilters()->exists();
    }

    #[Computed]
    public function lastRun(): ?CatchUpResult
    {
        $lastRun = Setting::get(Setting::JetstreamLastRun);

        return is_array($lastRun) ? CatchUpResult::fromArray($lastRun) : null;
    }

    /**
     * Tags followed in this feed.
     *
     * @return array<string, true>
     */
    #[Computed]
    public function followedTags(): array
    {
        return array_fill_keys($this->feed->hashtags()->pluck('tag')->all(), true);
    }

    /**
     * Tags blocked everywhere.
     *
     * @return array<string, true>
     */
    #[Computed]
    public function blockedTags(): array
    {
        return array_fill_keys(Hashtag::query()->ofType(FilterType::Block)->pluck('tag')->all(), true);
    }

    /**
     * Accounts followed in this feed.
     *
     * @return array<string, true>
     */
    #[Computed]
    public function followedDids(): array
    {
        return array_fill_keys($this->feed->accountFilters()->pluck('author_did')->all(), true);
    }

    /**
     * Accounts blocked everywhere.
     *
     * @return array<string, true>
     */
    #[Computed]
    public function blockedDids(): array
    {
        return array_fill_keys(AccountFilter::query()->where('type', FilterType::Block)->pluck('author_did')->all(), true);
    }

    /**
     * Renders a hashtag in post text with its hover menu.
     *
     * @return \Closure(string, string): string
     */
    protected function tagRenderer(): \Closure
    {
        return fn (string $label, string $tag): string => $this->renderHashtagMenu($label, Hashtag::normalize($tag));
    }

    protected function renderHashtagMenu(string $label, string $tag, bool $badge = false): string
    {
        $html = view('partials.hashtag-menu', [
            'tag' => $tag,
            'label' => $label,
            'isFollowed' => isset($this->followedTags[$tag]),
            'isBlocked' => isset($this->blockedTags[$tag]),
            'feedName' => $this->feed->name,
            'badge' => $badge,
        ])->render();

        return trim((string) preg_replace('/\s*\n\s*/', ' ', $html));
    }

    private function isUsableTag(string $tag): bool
    {
        if (validator(['tag' => $tag], ['tag' => Hashtag::tagRules()])->fails()) {
            $this->notice = "#{$tag} can't be used as a hashtag filter.";

            return false;
        }

        return true;
    }

    private function knownAuthor(string $did): ?Author
    {
        $author = Author::query()->find($did);

        if (! $author instanceof Author) {
            $this->notice = "That account isn't in the feed any more.";
        }

        return $author;
    }

    private function forgetFilters(): void
    {
        unset($this->followedTags, $this->blockedTags, $this->followedDids, $this->blockedDids, $this->hasFollows);
    }

    private function forgetComputed(): void
    {
        $this->feed->refresh();
        unset($this->posts, $this->feeds, $this->unseenCount, $this->lastRun);
    }
};
?>

<div class="space-y-4" @if ($refreshing) wire:poll.3s="checkRefresh" @endif>
    <nav aria-labelledby="feeds-label" class="flex flex-wrap items-center gap-2">
        <span id="feeds-label" class="mr-1 text-xs font-medium uppercase tracking-wide text-zinc-500">Feeds</span>

        @foreach ($this->feeds as $switcherFeed)
            @php($isCurrent = $switcherFeed->is($feed))
            <a
                wire:key="feed-link-{{ $switcherFeed->id }}"
                href="{{ $switcherFeed->is_main ? route('home') : route('feeds.show', $switcherFeed) }}"
                wire:navigate
                @if ($isCurrent) aria-current="page" @endif
                @class([
                    'flex items-center gap-1.5 rounded-full border px-3 py-1 text-sm font-medium transition-colors',
                    'border-sky-600 bg-sky-600 text-white' => $isCurrent,
                    'border-zinc-300 bg-white text-zinc-700 shadow-sm hover:border-sky-500 hover:bg-sky-50 hover:text-sky-700 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-200 dark:hover:border-sky-500 dark:hover:bg-sky-950 dark:hover:text-sky-300' => ! $isCurrent,
                ])
            >
                {{ $switcherFeed->name }}
                @if ($switcherFeed->unseen_count > 0)
                    <span @class([
                        'rounded-full px-1.5 text-xs font-semibold',
                        'bg-white/25' => $isCurrent,
                        'bg-sky-100 text-sky-700 dark:bg-sky-950 dark:text-sky-300' => ! $isCurrent,
                    ])>{{ number_format($switcherFeed->unseen_count) }}<span class="sr-only"> unseen</span></span>
                @endif
            </a>
        @endforeach

        <a href="{{ route('settings') }}" wire:navigate class="rounded-full border border-dashed border-zinc-300 px-3 py-1 text-sm text-zinc-500 hover:border-zinc-400 hover:text-zinc-900 dark:border-zinc-700 dark:hover:text-zinc-100">+ New feed</a>
    </nav>

    <div class="flex flex-wrap items-center gap-3">
        <h1 class="text-xl font-semibold">{{ $feed->name }}</h1>

        <a href="{{ route('settings', ['tab' => $feed->id]) }}" wire:navigate class="text-sm text-zinc-500 hover:text-zinc-900 hover:underline dark:hover:text-zinc-100">Edit filters</a>

        <span class="text-sm text-zinc-500">{{ number_format($this->unseenCount) }} unseen</span>

        <div class="ml-auto flex items-center gap-3">
            <label class="flex items-center gap-1.5 text-sm text-zinc-600 dark:text-zinc-400">
                <input type="checkbox" wire:model.live="unseenOnly" class="rounded border-zinc-300">
                Unseen only
            </label>

            @if ($this->unseenCount > 0)
                <button type="button" wire:click="markAllSeen" class="rounded-lg border border-zinc-300 px-3 py-1.5 text-sm hover:bg-zinc-100 dark:border-zinc-700 dark:hover:bg-zinc-800">
                    Mark all as seen
                </button>
            @endif

            <button
                type="button"
                wire:click="refresh"
                @disabled($refreshing)
                class="rounded-lg bg-sky-600 px-3 py-1.5 text-sm font-medium text-white hover:bg-sky-700 disabled:cursor-wait disabled:opacity-60"
            >
                {{ $refreshing ? 'Refreshing…' : 'Refresh' }}
            </button>
        </div>
    </div>

    @if ($waitingForWorker)
        <p class="rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-800 dark:bg-amber-950 dark:text-amber-200">
            Waiting for a queue worker to pick up the refresh. Start one with <code class="font-mono">php artisan queue:work</code> (or <code class="font-mono">composer run dev</code>).
        </p>
    @endif

    @if ($notice)
        <p class="rounded-lg bg-sky-50 px-3 py-2 text-sm text-sky-800 dark:bg-sky-950 dark:text-sky-200">{{ $notice }}</p>
    @endif

    @if ($this->lastRun?->error)
        <p class="rounded-lg bg-red-50 px-3 py-2 text-sm text-red-800 dark:bg-red-950 dark:text-red-200">
            The last refresh failed: {{ $this->lastRun->error }} It resumes from the same point next time.
        </p>
    @endif

    @if ($this->lastRun?->gapSeconds)
        <p class="rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-800 dark:bg-amber-950 dark:text-amber-200">
            Some posts were missed: Jetstream no longer had {{ \Carbon\CarbonInterval::seconds($this->lastRun->gapSeconds)->cascade()->forHumans(short: true) }} of events since the previous refresh.
        </p>
    @endif

    @php($dividerShown = false)

    <div class="space-y-3">
        @forelse ($this->posts as $index => $post)
            @php($isUnseen = $post->id > $feed->seen_post_id)

            @if (! $dividerShown && ! $isUnseen && $index > 0 && $this->posts[$index - 1]->id > $feed->seen_post_id)
                @php($dividerShown = true)
                <div wire:key="divider" class="flex items-center gap-3 py-1 text-xs font-medium uppercase tracking-wide text-sky-600 dark:text-sky-400">
                    <span class="h-px flex-1 bg-sky-200 dark:bg-sky-900"></span>
                    Seen before
                    <span class="h-px flex-1 bg-sky-200 dark:bg-sky-900"></span>
                </div>
            @endif

            <article wire:key="post-{{ $post->id }}" @class([
                'rounded-xl border bg-white p-4 dark:bg-zinc-900',
                'border-sky-300 ring-1 ring-sky-200 dark:border-sky-700 dark:ring-sky-900' => $isUnseen,
                'border-zinc-200 dark:border-zinc-800' => ! $isUnseen,
            ])>
                <header class="flex items-start gap-3">
                    @if ($post->author?->avatar_url)
                        <img src="{{ $post->author->avatar_url }}" alt="" class="size-10 shrink-0 rounded-full bg-zinc-200 object-cover" loading="lazy">
                    @else
                        <div class="flex size-10 shrink-0 items-center justify-center rounded-full bg-zinc-200 text-sm font-semibold text-zinc-500 dark:bg-zinc-800">
                            {{ Str::upper(Str::substr($post->author?->displayName() ?? '?', 0, 1)) }}
                        </div>
                    @endif

                    <div class="min-w-0 flex-1">
                        <div class="flex flex-wrap items-baseline gap-x-2">
                            @include('partials.account-menu', [
                                'post' => $post,
                                'isFollowed' => isset($this->followedDids[$post->author_did]),
                                'isBlocked' => isset($this->blockedDids[$post->author_did]),
                                'feedName' => $feed->name,
                            ])
                            @if ($post->author?->handle)
                                <span class="truncate text-sm text-zinc-500">{{ '@'.$post->author->handle }}</span>
                            @endif
                            <a href="{{ $post->webUrl() }}" target="_blank" rel="noopener noreferrer" class="text-sm text-zinc-500 hover:underline" title="{{ $post->posted_at->toDayDateTimeString() }}">
                                · {{ $post->posted_at->diffForHumans(short: true) }}
                            </a>
                        </div>

                        <div class="mt-1 break-words whitespace-pre-line text-[15px] leading-relaxed">{{ RichText::toHtml($post->text, $post->facets, $this->tagRenderer()) }}</div>

                        @if ($post->images)
                            @include('partials.image-viewer', ['post' => $post])
                        @endif

                        <footer class="mt-3 flex flex-wrap items-center gap-2">
                            @foreach ($post->hashtags as $hashtag)
                                <span wire:key="badge-{{ $post->id }}-{{ $hashtag->id }}">{!! $this->renderHashtagMenu('#'.$hashtag->tag, $hashtag->tag, badge: true) !!}</span>
                            @endforeach

                            @if ($isUnseen)
                                <button type="button" wire:click="markSeenUpTo({{ $post->id }})" class="ml-auto text-xs text-zinc-500 hover:text-zinc-900 dark:hover:text-zinc-100">
                                    Seen up to here
                                </button>
                            @endif
                        </footer>
                    </div>
                </header>
            </article>
        @empty
            <div class="rounded-xl border border-dashed border-zinc-300 p-8 text-center text-sm text-zinc-500 dark:border-zinc-700">
                @if (! $this->hasFollows)
                    Nothing is followed in {{ $feed->name }} yet. <a href="{{ route('settings', ['tab' => $feed->id]) }}" wire:navigate class="text-sky-600 hover:underline">Add hashtags or accounts</a>, then press Refresh.
                @elseif ($unseenOnly)
                    You're all caught up.
                @elseif ($this->lastRun?->initialised)
                    Collecting started. Posts that match this feed's hashtags and accounts will appear after the next refresh.
                @else
                    No posts yet. Press Refresh to collect new posts.
                @endif
            </div>
        @endforelse
    </div>

    {{ $this->posts->links() }}
</div>
