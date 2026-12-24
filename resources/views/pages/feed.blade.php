<?php

use App\Actions\CatchUpJetstream;
use App\Enums\FilterType;
use App\Actions\RefreshFeed;
use App\Jobs\RefreshFeedJob;
use App\Models\AccountFilter;
use App\Models\Author;
use App\Models\Hashtag;
use App\Models\Post;
use App\Models\Setting;
use App\Services\FeedBookmark;
use App\Services\Jetstream\CatchUpResult;
use App\Services\RichText;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Feed')] class extends Component
{
    use WithPagination;

    #[Url(as: 'unseen')]
    public bool $unseenOnly = false;

    public bool $refreshing = false;

    public ?int $latestIdBeforeRefresh = null;

    public ?string $notice = null;

    public bool $waitingForWorker = false;

    public ?string $refreshRequestedAt = null;

    public function mount(): void
    {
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
     * Polled while a refresh is pending; reports the result once it has finished.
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
        $newPosts = Post::query()->where('id', '>', $this->latestIdBeforeRefresh ?? PHP_INT_MAX)->count();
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
        $this->assignHashtag($tag, FilterType::Follow);
    }

    public function blockHashtag(string $tag): void
    {
        $this->assignHashtag($tag, FilterType::Block);
    }

    public function followAccount(string $did): void
    {
        $this->assignAccount($did, FilterType::Follow);
    }

    public function blockAccount(string $did): void
    {
        $this->assignAccount($did, FilterType::Block);
    }

    public function markAllSeen(): void
    {
        FeedBookmark::markAllSeen();
        $this->forgetComputed();
        $this->dispatch('feed-updated');
    }

    public function markSeenUpTo(int $postId): void
    {
        FeedBookmark::markSeenUpTo($postId);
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
        return Post::query()
            ->with(['author', 'hashtags'])
            ->when($this->unseenOnly, fn ($query) => $query->where('id', '>', $this->bookmarkId))
            ->orderByDesc('posted_at')
            ->orderByDesc('id')
            ->paginate(25);
    }

    #[Computed]
    public function bookmarkId(): int
    {
        return FeedBookmark::postId();
    }

    #[Computed]
    public function unseenCount(): int
    {
        return FeedBookmark::unseenCount();
    }

    #[Computed]
    public function hasFilters(): bool
    {
        return Hashtag::query()->exists() || AccountFilter::query()->exists();
    }

    #[Computed]
    public function lastRun(): ?CatchUpResult
    {
        $lastRun = Setting::get(Setting::JetstreamLastRun);

        return is_array($lastRun) ? CatchUpResult::fromArray($lastRun) : null;
    }

    /**
     * Followed and blocked state of every known hashtag, keyed by tag.
     *
     * @return array<string, FilterType>
     */
    #[Computed]
    public function hashtagTypes(): array
    {
        return Hashtag::query()->pluck('type', 'tag')->all();
    }

    /**
     * Followed and blocked state of every listed account, keyed by DID.
     *
     * @return array<string, FilterType>
     */
    #[Computed]
    public function accountTypes(): array
    {
        return AccountFilter::query()->pluck('type', 'author_did')->all();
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
            'type' => $this->hashtagTypes[$tag] ?? null,
            'badge' => $badge,
        ])->render();

        return trim((string) preg_replace('/\s*\n\s*/', ' ', $html));
    }

    private function assignHashtag(string $tag, FilterType $type): void
    {
        $tag = Hashtag::normalize($tag);

        if (validator(['tag' => $tag], ['tag' => Hashtag::tagRules()])->fails()) {
            $this->notice = "#{$tag} can't be used as a hashtag filter.";

            return;
        }

        Hashtag::assign($tag, $type);
        unset($this->hashtagTypes, $this->hasFilters);

        $this->notice = $type === FilterType::Follow
            ? "#{$tag} is now followed. New posts with it will be collected from now on."
            : "#{$tag} is now blocked. New posts with it won't be collected.";
    }

    private function assignAccount(string $did, FilterType $type): void
    {
        $author = Author::query()->find($did);

        if (! $author instanceof Author) {
            $this->notice = "That account isn't in the feed any more.";

            return;
        }

        AccountFilter::assign($author->did, $type);
        unset($this->accountTypes, $this->hasFilters);

        $this->notice = $type === FilterType::Follow
            ? "{$author->displayName()} is now followed. Their new posts will be collected from now on."
            : "{$author->displayName()} is now blocked. Their new posts won't be collected.";
    }

    private function forgetComputed(): void
    {
        unset($this->posts, $this->bookmarkId, $this->unseenCount, $this->lastRun);
    }
};
?>

<div class="space-y-4" @if ($refreshing) wire:poll.3s="checkRefresh" @endif>
    <div class="flex flex-wrap items-center gap-3">
        <h1 class="text-xl font-semibold">Feed</h1>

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
            @php($isUnseen = $post->id > $this->bookmarkId)

            @if (! $dividerShown && ! $isUnseen && $index > 0 && $this->posts[$index - 1]->id > $this->bookmarkId)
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
                            @include('partials.account-menu', ['post' => $post, 'type' => $this->accountTypes[$post->author_did] ?? null])
                            @if ($post->author?->handle)
                                <span class="truncate text-sm text-zinc-500">{{ '@'.$post->author->handle }}</span>
                            @endif
                            <a href="{{ $post->webUrl() }}" target="_blank" rel="noopener noreferrer" class="text-sm text-zinc-500 hover:underline" title="{{ $post->posted_at->toDayDateTimeString() }}">
                                · {{ $post->posted_at->diffForHumans(short: true) }}
                            </a>
                        </div>

                        <div class="mt-1 break-words whitespace-pre-line text-[15px] leading-relaxed">{{ RichText::toHtml($post->text, $post->facets, $this->tagRenderer()) }}</div>

                        @if ($post->images)
                            <div @class(['mt-3 grid gap-2', 'grid-cols-2' => count($post->images) > 1])>
                                @foreach ($post->imageUrls() as $imageIndex => $image)
                                    <a wire:key="image-{{ $post->id }}-{{ $imageIndex }}" href="{{ $image['full'] }}" target="_blank" rel="noopener noreferrer">
                                        <img src="{{ $image['thumb'] }}" alt="{{ $image['alt'] }}" loading="lazy" class="max-h-80 w-full rounded-lg bg-zinc-100 object-cover dark:bg-zinc-800">
                                    </a>
                                @endforeach
                            </div>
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
                @if (! $this->hasFilters)
                    Nothing followed yet. <a href="{{ route('settings') }}" wire:navigate class="text-sky-600 hover:underline">Add hashtags or accounts in Settings</a>, then press Refresh.
                @elseif ($unseenOnly)
                    You're all caught up.
                @elseif ($this->lastRun?->initialised)
                    Collecting started. Posts that match your hashtags and accounts will appear after the next refresh.
                @else
                    No posts yet. Press Refresh to collect new posts.
                @endif
            </div>
        @endforelse
    </div>

    {{ $this->posts->links() }}
</div>
