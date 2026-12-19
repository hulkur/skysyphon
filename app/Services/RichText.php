<?php

declare(strict_types=1);

namespace App\Services;

use Closure;
use Illuminate\Support\HtmlString;

/**
 * Renders Bluesky post text with its facets (links, mentions and hashtags) as safe HTML.
 *
 * Facet offsets count UTF-8 bytes, so slicing uses the 8bit encoding. Line breaks are kept as
 * newlines, so the container should use `white-space: pre-line`.
 */
final class RichText
{
    private const string LinkClass = 'text-sky-600 hover:underline dark:text-sky-400';

    /**
     * @param  list<array<string, mixed>>|null  $facets
     * @param  (Closure(string $label, string $tag): string)|null  $renderTag  Custom HTML for hashtags; must not contain newlines.
     */
    public static function toHtml(string $text, ?array $facets, ?Closure $renderTag = null): HtmlString
    {
        $segments = self::sortedFacets($facets ?? [], mb_strlen($text, '8bit'));
        $html = '';
        $position = 0;

        foreach ($segments as [$start, $end, $feature]) {
            if ($start < $position) {
                continue;
            }

            $html .= self::escape(self::slice($text, $position, $start));
            $html .= self::renderFeature(self::slice($text, $start, $end), $feature, $renderTag);
            $position = $end;
        }

        $html .= self::escape(self::slice($text, $position, mb_strlen($text, '8bit')));

        return new HtmlString($html);
    }

    /**
     * @param  list<array<string, mixed>>  $facets
     * @return list<array{0: int, 1: int, 2: array<string, mixed>}>
     */
    private static function sortedFacets(array $facets, int $length): array
    {
        $segments = [];

        foreach ($facets as $facet) {
            $start = $facet['index']['byteStart'] ?? null;
            $end = $facet['index']['byteEnd'] ?? null;
            $feature = $facet['features'][0] ?? null;

            if (is_int($start) && is_int($end) && $start >= 0 && $end > $start && $end <= $length && is_array($feature)) {
                $segments[] = [$start, $end, $feature];
            }
        }

        usort($segments, fn (array $a, array $b): int => $a[0] <=> $b[0]);

        return $segments;
    }

    /**
     * @param  array<string, mixed>  $feature
     * @param  (Closure(string $label, string $tag): string)|null  $renderTag
     */
    private static function renderFeature(string $label, array $feature, ?Closure $renderTag): string
    {
        if ($renderTag instanceof Closure && ($feature['$type'] ?? null) === 'app.bsky.richtext.facet#tag' && is_string($feature['tag'] ?? null)) {
            return $renderTag($label, $feature['tag']);
        }

        $url = match ($feature['$type'] ?? null) {
            'app.bsky.richtext.facet#link' => is_string($feature['uri'] ?? null) && preg_match('#^https?://#i', $feature['uri']) === 1 ? $feature['uri'] : null,
            'app.bsky.richtext.facet#mention' => is_string($feature['did'] ?? null) ? 'https://bsky.app/profile/'.$feature['did'] : null,
            'app.bsky.richtext.facet#tag' => is_string($feature['tag'] ?? null) ? 'https://bsky.app/hashtag/'.rawurlencode($feature['tag']) : null,
            default => null,
        };

        if ($url === null) {
            return self::escape($label);
        }

        return '<a href="'.self::escape($url).'" target="_blank" rel="noopener noreferrer nofollow" class="'.self::LinkClass.'">'.self::escape($label).'</a>';
    }

    private static function slice(string $text, int $start, int $end): string
    {
        return mb_strcut($text, $start, $end - $start, '8bit');
    }

    private static function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
