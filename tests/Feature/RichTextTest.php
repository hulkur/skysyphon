<?php

declare(strict_types=1);

use App\Services\RichText;

function facet(int $start, int $end, array $feature): array
{
    return ['index' => ['byteStart' => $start, 'byteEnd' => $end], 'features' => [$feature]];
}

it('links tags, mentions and links using byte offsets', function (): void {
    $text = 'Héllo #php @ann.bsky.social example.com';

    $html = (string) RichText::toHtml($text, [
        facet(7, 11, ['$type' => 'app.bsky.richtext.facet#tag', 'tag' => 'php']),
        facet(12, 28, ['$type' => 'app.bsky.richtext.facet#mention', 'did' => 'did:plc:ann']),
        facet(29, 40, ['$type' => 'app.bsky.richtext.facet#link', 'uri' => 'https://example.com']),
    ]);

    expect($html)
        ->toStartWith('Héllo <a href="https://bsky.app/hashtag/php"')
        ->toContain('>#php</a>')
        ->toContain('href="https://bsky.app/profile/did:plc:ann"')
        ->toContain('>@ann.bsky.social</a>')
        ->toContain('href="https://example.com"');
});

it('escapes text and refuses unsafe link schemes', function (): void {
    $html = (string) RichText::toHtml('<b>hi</b> click', [
        facet(10, 15, ['$type' => 'app.bsky.richtext.facet#link', 'uri' => 'javascript:alert(1)']),
    ]);

    expect($html)->toBe('&lt;b&gt;hi&lt;/b&gt; click');
});

it('ignores facets outside the text or overlapping', function (): void {
    expect((string) RichText::toHtml('short', [
        facet(2, 99, ['$type' => 'app.bsky.richtext.facet#tag', 'tag' => 'x']),
        facet(0, 3, ['$type' => 'app.bsky.richtext.facet#tag', 'tag' => 'a']),
        facet(1, 4, ['$type' => 'app.bsky.richtext.facet#tag', 'tag' => 'b']),
    ]))->toBe('<a href="https://bsky.app/hashtag/a" target="_blank" rel="noopener noreferrer nofollow" class="text-sky-600 hover:underline dark:text-sky-400">sho</a>rt');
});

it('uses a custom renderer for hashtags and keeps newlines for pre-line display', function (): void {
    $html = (string) RichText::toHtml("Line\n#PHP", [
        facet(5, 9, ['$type' => 'app.bsky.richtext.facet#tag', 'tag' => 'PHP']),
    ], fn (string $label, string $tag): string => "<x data-tag=\"{$tag}\">{$label}</x>");

    expect($html)->toBe("Line\n<x data-tag=\"PHP\">#PHP</x>");
});
