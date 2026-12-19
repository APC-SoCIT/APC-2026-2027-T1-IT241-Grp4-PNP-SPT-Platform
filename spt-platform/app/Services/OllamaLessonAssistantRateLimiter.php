<?php

namespace App\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Throwable;

class OllamaLessonAssistantRateLimiter
{
    public function effectiveLimit(Request $request): int
    {
        $fallback = static fn (): int => max(
            1,
            min(60, (int) config(
                'ollama_lesson_assistant.limits.rate_per_minute',
                env('AI_RATE_LIMIT_PER_MINUTE', 10)
            ))
        );

        try {
            return Cache::remember('ollama-lesson-assistant:effective-rate-limit', 60, $fallback);
        } catch (Throwable $error) {
            Log::channel('ollama_chatbot')->warning('Lesson assistant rate-limit cache unavailable', [
                'request_id' => (string) $request->attributes->get('ai_usage_request_id', ''),
                'stage' => 'rate_limit_config',
                'error_class' => get_class($error),
            ]);

            return $fallback();
        }
    }

    public function attempt(string $key, int $limit): array
    {
        if (RateLimiter::tooManyAttempts($key, $limit)) {
            return [false, RateLimiter::availableIn($key)];
        }

        RateLimiter::hit($key, 60);

        return [true, 0];
    }
}
