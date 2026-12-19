<?php

namespace App\Contracts;

use App\Models\Lesson;

interface OllamaLessonChunkRetriever
{
    /**
     * @param iterable<Lesson> $unlockedLessons
     * @return array<int, array{lesson_title: string, text: string, score: float}>
     */
    public function retrieve(string $query, iterable $unlockedLessons): array;

    /**
     * @param iterable<Lesson> $unlockedLessons
     * @return array<int, array{lesson_title: string, text: string, score: float}>
     */
    public function rank(string $query, iterable $unlockedLessons): array;
}
