<?php

namespace App\Services;

use Illuminate\Support\Str;

class LanguageFilter
{
    private const LOOKALIKES = [
        'a' => 'a@4', 'b' => 'b8', 'e' => 'e3', 'g' => 'g9', 'i' => 'i1!|', 'l' => 'l1|', 'o' => 'o0', 's' => 's$5', 't' => 't7+', 'u' => 'uv',
    ];

    private const ENDINGS = '(?:s|z|es|ed|er|ers|in|ing|y|ty|head|heads|face|hole|holes)?';

    private ?string $pattern = null;

    public function isOffensive(?string $text): bool
    {
        if (blank($text)) {
            return false;
        }

        return preg_match($this->pattern(), $this->normalize((string) $text)) === 1;
    }

    private function normalize(string $text): string
    {
        $text = preg_replace('/[\x{00AD}\x{200B}-\x{200F}\x{2060}\x{FEFF}]/u', '', $text) ?? $text;

        return mb_strtolower(Str::ascii($text));
    }

    private function pattern(): string
    {
        if ($this->pattern !== null) {
            return $this->pattern;
        }

        $words = collect(config('message_filter.words'))
            ->flatMap(fn (string $word): array => [$this->word($word), $this->spacedOut($word)])
            ->filter();

        $phrases = collect(config('message_filter.phrases'))
            ->map(fn (string $phrase): string => collect(explode(' ', $phrase))
                ->map(fn (string $word): string => $this->letters($word))
                ->implode('[\s\W_]+'));

        return $this->pattern = '/(?<![a-z0-9])(?:' . $words->concat($phrases)->implode('|') . ')(?![a-z0-9])/';
    }

    private function word(string $word): string
    {
        return $this->letters($word, strlen($word) > 3 ? '[.*_\-]?' : '') . self::ENDINGS;
    }

    /**
     * Catches letters typed apart, like "s h i t". Three letter words are
     * skipped because they match too much ordinary text.
     */
    private function spacedOut(string $word): ?string
    {
        if (strlen($word) < 4) {
            return null;
        }

        return collect(str_split($word))->map(fn (string $letter): string => $this->letter($letter))->implode('\s');
    }

    private function letters(string $word, string $separator = ''): string
    {
        return collect(str_split($word))
            ->map(fn (string $letter): string => $this->letter($letter) . '+')
            ->implode($separator);
    }

    private function letter(string $letter): string
    {
        $class = self::LOOKALIKES[$letter] ?? $letter;

        if (in_array($letter, ['a', 'e', 'i', 'o', 'u'], true)) {
            $class .= '*#';
        }

        return '[' . preg_quote($class, '/') . ']';
    }
}
