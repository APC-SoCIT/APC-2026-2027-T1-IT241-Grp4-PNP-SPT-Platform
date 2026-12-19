<?php

namespace App\Services;

use App\Contracts\OllamaLessonChunkRetriever;
use App\Models\Lesson;
use Illuminate\Support\Facades\Cache;

class OllamaKeywordLessonChunkRetriever implements OllamaLessonChunkRetriever
{
    private const CHUNK_WORDS = 200;

    private const STOP_WORDS = [
        'a', 'an', 'and', 'are', 'as', 'at', 'be', 'by', 'for', 'from', 'how', 'i',
        'in', 'is', 'it', 'me', 'of', 'on', 'or', 'that', 'the', 'this', 'to', 'was',
        'what', 'when', 'where', 'which', 'who', 'why', 'with', 'you',
        'ako', 'ang', 'ano', 'ba', 'bakit', 'bilang', 'dahil', 'din', 'ito', 'kaya',
        'kung', 'mga', 'na', 'ng', 'pa', 'paano', 'para', 'rin', 'sa', 'sino', 'tayo',
        'ay', 'ni', 'nito', 'iyan', 'yung',
    ];

    private const SYNONYMS = [
        'ai' => ['artificial', 'intelligence'],
        'system' => ['systems'],
        'systems' => ['system'],
        'work' => ['works'],
        'works' => ['work'],
        'result' => ['results'],
        'results' => ['result'],
        'gawain' => ['task', 'tasks'],
        'gawin' => ['perform', 'tasks'],
        'iisip' => ['think', 'thinking'],
        'kayang' => ['capable', 'can'],
        'resulta' => ['result', 'output'],
        'suriin' => ['review', 'check'],
        'tao' => ['person', 'people', 'human'],
    ];

    public function retrieve(string $query, iterable $unlockedLessons): array
    {
        $threshold = (float) config('ollama_lesson_assistant.retrieval.score_threshold', 0.25);

        return array_values(array_filter(
            $this->rank($query, $unlockedLessons),
            fn (array $chunk): bool => (float) ($chunk['score'] ?? 0) >= $threshold
        ));
    }

    public function rank(string $query, iterable $unlockedLessons): array
    {
        $queryTokens = $this->tokens($query);
        if ($queryTokens === []) {
            return [];
        }

        $chunks = [];
        foreach ($unlockedLessons as $lesson) {
            if (! $lesson instanceof Lesson) {
                continue;
            }

            foreach ($this->cachedChunks($lesson) as $chunk) {
                $chunks[] = $chunk;
            }
        }

        if ($chunks === []) {
            return [];
        }

        $documentTokens = array_map(
            fn (array $chunk): array => $this->tokens($chunk['lesson_title'].' '.$chunk['text']),
            $chunks
        );
        $documentCount = count($documentTokens);
        $averageLength = array_sum(array_map('count', $documentTokens)) / max(1, $documentCount);
        $documentFrequencies = [];
        foreach ($documentTokens as $tokens) {
            foreach (array_unique($tokens) as $token) {
                $documentFrequencies[$token] = ($documentFrequencies[$token] ?? 0) + 1;
            }
        }

        foreach ($chunks as $index => &$chunk) {
            $frequencies = array_count_values($documentTokens[$index]);
            $length = count($documentTokens[$index]);
            $score = 0.0;

            foreach ($queryTokens as $token) {
                $frequency = $frequencies[$token] ?? 0;
                if ($frequency === 0) {
                    continue;
                }

                $documentFrequency = $documentFrequencies[$token] ?? 0;
                $inverseFrequency = log(1 + ($documentCount - $documentFrequency + 0.5) / ($documentFrequency + 0.5));
                $normalization = $frequency + 1.5 * (1 - 0.75 + 0.75 * $length / max(1, $averageLength));
                $score += $inverseFrequency * ($frequency * 2.5) / $normalization;
            }

            $chunk['score'] = $score;
        }
        unset($chunk);

        usort($chunks, fn (array $left, array $right): int => $right['score'] <=> $left['score']);

        return array_slice(array_values($chunks), 0, 3);
    }

    private function cachedChunks(Lesson $lesson): array
    {
        $content = $lesson->content ?? [];
        $version = hash('sha256', serialize([$lesson->updated_at?->timestamp, $content]));
        $cacheKey = 'ollama_lesson_assistant.chunks.'.hash(
            'sha256',
            $lesson->getKey().'|'.$lesson->title.'|'.$version
        );

        return Cache::rememberForever($cacheKey, fn (): array => $this->chunk(
            $lesson->title,
            $this->contentText($content)
        ));
    }

    private function chunk(string $title, string $content): array
    {
        $words = preg_split('/\s+/u', trim($content), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        if ($words === []) {
            return [];
        }

        $wordCount = count($words);
        $groupCount = (int) ceil($wordCount / self::CHUNK_WORDS);
        while ($groupCount > 1 && intdiv($wordCount, $groupCount) < 150) {
            $groupCount--;
        }
        if ($groupCount === 1 && $wordCount > 250) {
            $groupCount = 2;
        }

        $groupSize = intdiv($wordCount, $groupCount);
        $remainder = $wordCount % $groupCount;
        $groups = [];
        $offset = 0;
        for ($index = 0; $index < $groupCount; $index++) {
            $size = $groupSize + ($index < $remainder ? 1 : 0);
            $groups[] = array_slice($words, $offset, $size);
            $offset += $size;
        }

        return array_map(
            fn (array $words): array => [
                'lesson_title' => $title,
                'text' => implode(' ', $words),
            ],
            $groups
        );
    }

    private function contentText(array $blocks): string
    {
        $parts = [];
        foreach ($blocks as $block) {
            $text = match ($block['type'] ?? null) {
                'heading', 'paragraph', 'callout' => (string) ($block['text'] ?? ''),
                'bullet_list' => collect($block['items'] ?? [])
                    ->map(fn (array $item): string => trim(($item['bold'] ?? '').' '.($item['text'] ?? '')))
                    ->implode('. '),
                default => '',
            };

            $text = trim(preg_replace('/\s+/u', ' ', strip_tags($text)));
            if ($text !== '') {
                $parts[] = $text;
            }
        }

        return implode(' ', $parts);
    }

    private function tokens(string $text): array
    {
        $tokens = preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($text), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $stopWords = array_fill_keys(self::STOP_WORDS, true);

        $tokens = array_values(array_filter(
            $tokens,
            fn (string $token): bool => mb_strlen($token) > 1 && ! isset($stopWords[$token])
        ));

        $expandedTokens = $tokens;
        foreach ($tokens as $token) {
            array_push($expandedTokens, ...(self::SYNONYMS[$token] ?? []));
        }

        return $expandedTokens;
    }
}
