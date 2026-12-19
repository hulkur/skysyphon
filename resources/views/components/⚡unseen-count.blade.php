<?php

use App\Services\FeedBookmark;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Component;

new class extends Component
{
    #[Computed]
    public function count(): int
    {
        return FeedBookmark::unseenCount();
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
