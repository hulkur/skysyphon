<?php

use App\Models\Post;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Component;

new class extends Component
{
    /**
     * Posts that are unseen in at least one of their feeds, each counted once.
     */
    #[Computed]
    public function count(): int
    {
        return Post::query()
            ->whereHas('feeds', fn (Builder $feeds) => $feeds->whereColumn('posts.id', '>', 'feeds.seen_post_id'))
            ->count();
    }

    #[On('feed-updated')]
    public function refreshCount(): void
    {
        unset($this->count);
    }
};
?>

<span>
    @if ($this->count > 0)
        <span class="rounded-full bg-sky-600 px-1.5 py-0.5 text-xs font-semibold text-white" title="Unseen posts">{{ number_format($this->count) }}</span>
    @endif
</span>
