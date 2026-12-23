<?php

namespace App\Contracts;

/**
 * The one thing every AI chatbot branch must provide: a class that turns
 * (unlocked lesson text + a question) into a scoped answer.
 *
 * Only the class implementing this talks to the AI provider (Gemini, a local
 * Llama, ...). Controllers, routes and the admin AI chatbot tab depend on the
 * shape below, so swapping providers means replacing one class.
 *
 * See docs/ai-chatbot-contract.md.
 */
interface LessonChatbot
{
    /**
     * @param  string  $lessons   Plain text of the lessons this trainee has unlocked,
     *                            one "### {lesson title}" heading per lesson.
     * @param  string  $question  The trainee's message (already checked for personal data).
     * @param  list<array{question: string, answer: string}>  $history  Recent exchanges, oldest first.
     * @return array{covered: bool, has_other: bool, answer: string, language: string, sources: list<string>}|null
     *         null when the provider failed (timeout, quota, unusable reply).
     *         A provider may instead throw App\Exceptions\ChatbotBusyException when the
     *         provider says it is rate limited (the trainee is told to wait).
     *         language is "en" or "tl". sources are lesson titles exactly as given.
     */
    public function ask(string $lessons, string $question, array $history = []): ?array;
}
