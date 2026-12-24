{{-- Expects: $post. Thumbnails open a slider showing one full-size image at a time, navigable with arrow keys, buttons or swipes; modified clicks still open the image in a new tab. --}}
@php($images = $post->imageUrls())
<div
    x-data="{
        images: @js(array_map(fn (array $image): array => ['src' => $image['full'], 'alt' => $image['alt']], $images)),
        open: false,
        index: 0,
        touchStartX: null,
        show(index) { this.index = index; this.open = true; this.preload() },
        go(index) { if (index >= 0 && index < this.images.length) { this.index = index; this.preload() } },
        preload() { [this.index - 1, this.index + 1].forEach((i) => { if (this.images[i]) { new Image().src = this.images[i].src } }) },
        onKeydown(event) {
            if (! this.open) return;
            const actions = { ArrowLeft: () => this.go(this.index - 1), ArrowRight: () => this.go(this.index + 1), Home: () => this.go(0), End: () => this.go(this.images.length - 1), Escape: () => this.open = false };
            if (actions[event.key]) { event.preventDefault(); actions[event.key]() }
        },
        onTouchEnd(event) {
            if (this.touchStartX === null) return;
            const distance = event.changedTouches[0].clientX - this.touchStartX;
            this.touchStartX = null;
            if (Math.abs(distance) > 50) { this.go(this.index + (distance < 0 ? 1 : -1)) }
        },
    }"
    x-on:keydown.window="onKeydown($event)"
    @class(['mt-3 grid gap-2', 'grid-cols-2' => count($images) > 1])
>
    @foreach ($images as $imageIndex => $image)
        <a
            wire:key="image-{{ $post->id }}-{{ $imageIndex }}"
            href="{{ $image['full'] }}"
            target="_blank"
            rel="noopener noreferrer"
            aria-label="Open image {{ $imageIndex + 1 }} of {{ count($images) }}{{ $image['alt'] !== '' ? ': '.$image['alt'] : '' }}"
            x-on:click="if (! ($event.metaKey || $event.ctrlKey || $event.shiftKey || $event.altKey)) { $event.preventDefault(); show({{ $imageIndex }}) }"
        >
            <img src="{{ $image['thumb'] }}" alt="{{ $image['alt'] }}" loading="lazy" class="max-h-80 w-full cursor-zoom-in rounded-lg bg-zinc-100 object-cover dark:bg-zinc-800">
        </a>
    @endforeach

    <template x-teleport="body">
        <div
            x-show="open"
            x-cloak
            x-transition.opacity.duration.150ms
            x-trap.inert.noscroll="open"
            role="dialog"
            aria-modal="true"
            aria-roledescription="carousel"
            aria-label="Post images"
            class="fixed inset-0 z-50 flex flex-col bg-black/90 text-white"
        >
            <div class="flex shrink-0 items-center justify-between gap-4 px-4 py-3 text-sm">
                <span aria-live="polite" x-text="`Image ${index + 1} of ${images.length}`"></span>
                <button type="button" x-on:click="open = false" class="rounded-full bg-white/10 px-3 py-1 hover:bg-white/20 focus-visible:outline-2 focus-visible:outline-white">Close <span aria-hidden="true">✕</span></button>
            </div>

            <div
                class="relative flex min-h-0 flex-1 items-center justify-center px-4"
                x-on:click.self="open = false"
                x-on:touchstart.passive="touchStartX = $event.touches[0].clientX"
                x-on:touchend="onTouchEnd($event)"
            >
                <template x-if="open">
                    <figure class="flex max-h-full max-w-full flex-col items-center" role="group" aria-roledescription="slide" :aria-label="`${index + 1} of ${images.length}`">
                        <img :src="images[index].src" :alt="images[index].alt" class="max-h-[calc(100vh-9rem)] max-w-full rounded-lg object-contain">
                        <figcaption x-show="images[index].alt !== ''" x-text="images[index].alt" class="mt-2 max-h-16 max-w-prose overflow-y-auto text-center text-sm text-zinc-300"></figcaption>
                    </figure>
                </template>

                @if (count($images) > 1)
                    <button type="button" x-on:click="go(index - 1)" :disabled="index === 0" aria-label="Previous image" class="absolute left-2 top-1/2 -translate-y-1/2 rounded-full bg-white/10 px-3 py-2 text-2xl hover:bg-white/20 focus-visible:outline-2 focus-visible:outline-white disabled:opacity-30"><span aria-hidden="true">‹</span></button>
                    <button type="button" x-on:click="go(index + 1)" :disabled="index === images.length - 1" aria-label="Next image" class="absolute right-2 top-1/2 -translate-y-1/2 rounded-full bg-white/10 px-3 py-2 text-2xl hover:bg-white/20 focus-visible:outline-2 focus-visible:outline-white disabled:opacity-30"><span aria-hidden="true">›</span></button>
                @endif
            </div>

            @if (count($images) > 1)
                <div class="flex shrink-0 justify-center gap-2 py-3">
                    @foreach ($images as $imageIndex => $image)
                        <button
                            type="button"
                            wire:key="dot-{{ $post->id }}-{{ $imageIndex }}"
                            x-on:click="go({{ $imageIndex }})"
                            :aria-current="index === {{ $imageIndex }}"
                            aria-label="Show image {{ $imageIndex + 1 }}"
                            class="size-2.5 rounded-full focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white"
                            :class="index === {{ $imageIndex }} ? 'bg-white' : 'bg-white/30 hover:bg-white/60'"
                        ></button>
                    @endforeach
                </div>
            @endif
        </div>
    </template>
</div>
