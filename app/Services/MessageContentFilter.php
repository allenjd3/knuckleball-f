<?php

namespace App\Services;

use App\Enums\MessageViolation;
use Illuminate\Support\Str;

class MessageContentFilter
{
    public function __construct(private LanguageFilter $language) {}

    public function violation(?string $text): ?MessageViolation
    {
        if (blank($text)) {
            return null;
        }

        $text = $this->normalize((string) $text);

        return match (true) {
            $this->matchesAny($text, config('messaging.safety_patterns')) => MessageViolation::Safety,
            $this->language->isOffensive($text) => MessageViolation::Language,
            $this->hasImage($text) => MessageViolation::Image,
            $this->matchesAny($text, config('messaging.scam_patterns')) => MessageViolation::Scam,
            $this->hasContactInfo($text) => MessageViolation::ContactInfo,
            $this->hasOutsideLink($text) => MessageViolation::Link,
            default => null,
        };
    }

    private function normalize(string $text): string
    {
        $text = preg_replace('/[\x{00AD}\x{200B}-\x{200F}\x{2060}\x{FEFF}]/u', '', $text) ?? $text;

        return mb_strtolower(str_replace(['’', '‘'], "'", Str::ascii(str_replace(['’', '‘'], "'", $text))));
    }

    /**
     * @param  array<int, string>  $patterns
     */
    private function matchesAny(string $text, array $patterns): bool
    {
        return preg_match('/(?<![a-z0-9])(?:' . implode('|', $patterns) . ')(?![a-z0-9])/s', $text) === 1;
    }

    private function hasImage(string $text): bool
    {
        $hosts = implode('|', array_map(fn (string $host): string => preg_quote($host, '/'), config('messaging.image_hosts')));

        return collect([
            '/data:\s*image\//',
            '/<\s*img\b/',
            '/!\[[^\]]*\]\(/',
            '/(?:https?:\/\/|www\.|[a-z0-9-]+\.[a-z]{2,}\/)\S*\.(?:jpe?g|png|gif|webp|heic|heif|avif|bmp|tiff?|svg)(?![a-z0-9])/',
            "/(?<![a-z0-9-])(?:[a-z0-9-]+\.)*(?:{$hosts})(?![a-z0-9.-]*[a-z0-9])/",
        ])->contains(fn (string $pattern): bool => preg_match($pattern, $text) === 1);
    }

    private function hasContactInfo(string $text): bool
    {
        $apps = config('messaging.other_apps');

        return collect([
            '/[a-z0-9._%+-]+\s?@\s?[a-z0-9-]+\.[a-z]{2,}/',
            '/(?:\bat\b|\(at\)|\[at\])\s*(?:gmail|yahoo|hotmail|outlook|icloud|aol|proton)/',
            '/(?<![\d#$.-])(?:\+?1[\s.-]?)?(?:\(\d{3}\)\s?|\d{3}[\s.-])\d{3}[\s.-]\d{4}(?![\d-])/',
            '/(?<![\d#$.])\d{10}(?!\d)/',
            "/\b(?:add|text|message|msg|dm|call|find|reach|contact|talk|chat|move|switch|hit)\b.{0,30}\b(?:on|via|over|to|my)\b.{0,15}\b(?:{$apps})\b/s",
            "/\bmy\s+(?:{$apps})\b/",
            '/\b(?:text|call)\s+(?:me|my (?:phone|cell|number))\b/',
        ])->contains(fn (string $pattern): bool => preg_match($pattern, $text) === 1);
    }

    private function hasOutsideLink(string $text): bool
    {
        preg_match_all(
            '/(?:https?:\/\/|www\.)([^\s\/?#:]+)|(?<![@\w.-])((?:[a-z0-9-]+\.)+(?:com|net|org|io|app|gg|xyz|info|shop|store|ru|biz|tv|ly))(?![\w-])/',
            $text,
            $matches,
        );

        return collect($matches[1])
            ->merge($matches[2])
            ->filter()
            ->map(fn (string $host): string => preg_replace('/^www\./', '', rtrim($host, '.,;!)')) ?? $host)
            ->contains(fn (string $host): bool => ! collect(config('messaging.allowed_links'))
                ->contains(fn (string $allowed): bool => $host === $allowed || str_ends_with($host, ".{$allowed}")));
    }
}
