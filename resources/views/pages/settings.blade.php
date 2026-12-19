<?php

use App\Actions\CatchUpJetstream;
use App\Enums\HashtagType;
use App\Models\Hashtag;
use App\Models\Setting;
use App\Services\Jetstream\CatchUpResult;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Settings')] class extends Component
{
    public string $followTag = '';

    public string $blockTag = '';

    public function add(string $type): void
    {
        $hashtagType = HashtagType::from($type);
        $field = $hashtagType === HashtagType::Follow ? 'followTag' : 'blockTag';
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
            $this->addError($field, $existing->type === $hashtagType
                ? "#{$tag} is already in this list."
                : "#{$tag} is in the {$existing->type->label()} list. Use “Move” there to switch it.");

            return;
        }

        Hashtag::query()->create(['tag' => $tag, 'type' => $hashtagType, 'is_active' => true]);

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
        $hashtag->update(['type' => $hashtag->type === HashtagType::Follow ? HashtagType::Block : HashtagType::Follow]);
        unset($this->hashtags);
    }

    public function delete(int $hashtagId): void
    {
        Hashtag::query()->whereKey($hashtagId)->delete();
        unset($this->hashtags);
    }

    /**
     * @return array<string, Collection<int, Hashtag>>
     */
    #[Computed]
    public function hashtags(): array
    {
        $hashtags = Hashtag::query()->orderBy('tag')->get();

        return [
            HashtagType::Follow->value => $hashtags->where('type', HashtagType::Follow)->values(),
            HashtagType::Block->value => $hashtags->where('type', HashtagType::Block)->values(),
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

    <div class="grid gap-6 sm:grid-cols-2">
        @foreach ([HashtagType::Follow, HashtagType::Block] as $type)
            @php($field = $type === HashtagType::Follow ? 'followTag' : 'blockTag')

            <section wire:key="list-{{ $type->value }}" class="rounded-xl border border-zinc-200 bg-white p-4 dark:border-zinc-800 dark:bg-zinc-900">
                <h2 class="font-medium">{{ $type->label() }} hashtags</h2>
                <p class="mt-1 text-sm text-zinc-500">
                    {{ $type === HashtagType::Follow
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

    <p class="text-sm text-zinc-500">Changes apply to posts collected from now on. Posts already in the feed are not changed.</p>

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
