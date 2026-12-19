<?php

namespace App\Http\Middleware;

use App\Services\OllamaAiUsageLogger;
use App\Services\OllamaLessonAssistantRateLimiter;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class LimitOllamaLessonAssistantRequests
{
    public function __construct(
        private readonly OllamaAiUsageLogger $usageLogger,
        private readonly OllamaLessonAssistantRateLimiter $rateLimiter
    ) {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $request->attributes->set('ai_usage_request_id', (string) Str::uuid());
        $request->attributes->set('ai_usage_started_at', microtime(true));
        $request->attributes->set(
            'ai_usage_is_test',
            app()->runningInConsole() && app()->bound('ai_usage_test_mode')
        );

        $limit = $this->rateLimiter->effectiveLimit($request);
        $this->usageLogger->auditRateLimit($request, $limit);

        $key = 'ollama-lesson-assistant:trainee:'.$request->user()->getAuthIdentifier();
        [$allowed, $retryAfter] = $this->rateLimiter->attempt($key, $limit);
        if ($allowed) {
            return $next($request);
        }

        $this->usageLogger->logRateLimit(
            $request,
            (int) round((microtime(true) - (float) $request->attributes->get('ai_usage_started_at')) * 1000)
        );

        $inputQuestion = $request->input('question', '');
        $question = is_string($inputQuestion) ? $inputQuestion : '';
        $language = preg_match('/\b(?:ano|ang|mga|hindi|paano|bakit|magbigay|ipaliwanag|aralin|lesson)\b/iu', $question) === 1
            ? 'tl'
            : 'en';
        $message = (string) config('ollama_lesson_assistant.templates.'.$language.'.rate_limited');

        return response()->json(['message' => $message], 429, ['Retry-After' => (string) $retryAfter]);
    }
}
