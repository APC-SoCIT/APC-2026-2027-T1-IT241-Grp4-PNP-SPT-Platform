<?php

namespace App\Services;

use App\Models\OllamaAiUsageLog;
use App\Models\OllamaAiUsageSettingAudit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

class OllamaAiUsageLogger
{
    public function recordStage(
        ?int $userId,
        ?int $lessonId,
        ?string $requestId,
        string $model,
        string $stage,
        int $inputTokens = 0,
        int $outputTokens = 0,
        int $numCtx = 0,
        int $contextChars = 0,
        int $chunksSent = 0,
        int $latencyMs = 0,
        string $status = 'ok',
        string $outcome = 'error',
        bool $isTest = false,
        bool $isDemo = false
    ): OllamaAiUsageLog {
        $inputTokens = max(0, $inputTokens);
        $numCtx = max(0, $numCtx);
        if ($status === 'ok' && $numCtx > 0 && $inputTokens >= (int) ceil($numCtx * 0.9)) {
            $status = 'context_truncated';
        }

        return OllamaAiUsageLog::create([
            'user_id' => $userId,
            'lesson_id' => $lessonId,
            'request_id' => $requestId,
            'model' => mb_substr($model, 0, 128),
            'stage' => in_array($stage, ['classifier', 'tutor', 'warmup'], true) ? $stage : 'classifier',
            'input_tokens' => $inputTokens,
            'output_tokens' => max(0, $outputTokens),
            'num_ctx' => $numCtx,
            'context_chars' => max(0, $contextChars),
            'chunks_sent' => max(0, min(65535, $chunksSent)),
            'latency_ms' => max(0, $latencyMs),
            'status' => in_array($status, [
                'ok', 'timeout', 'invalid_json', 'rate_limited', 'context_truncated', 'error', 'blocked', 'cached',
            ], true) ? $status : 'error',
            'outcome' => in_array($outcome, [
                'answered', 'bridge', 'declined', 'blocked', 'privacy', 'error',
            ], true) ? $outcome : 'error',
            'is_test' => $isTest,
            'is_demo' => $isDemo,
            'created_at' => now(),
        ]);
    }

    public function finalizeRequest(
        Request $request,
        string $outcome,
        string $status = 'ok'
    ): void {
        $requestId = (string) $request->attributes->get('ai_usage_request_id', '');
        if ($requestId === '') {
            $requestId = (string) Str::uuid();
            $request->attributes->set('ai_usage_request_id', $requestId);
        }

        $rows = OllamaAiUsageLog::where('request_id', $requestId);
        if (! $rows->exists()) {
            $lesson = $request->route('lesson');
            $lessonId = is_object($lesson) && isset($lesson->id) ? (int) $lesson->id : null;
            $rowStatus = in_array($status, ['blocked', 'cached'], true)
                ? $status
                : ($outcome === 'error' ? 'error' : 'ok');

            $this->recordStage(
                $request->user()?->id,
                $lessonId,
                $requestId,
                (string) config('services.ollama.classifier_model'),
                'classifier',
                latencyMs: $this->requestLatency($request),
                status: $rowStatus,
                outcome: $outcome,
                isTest: (bool) $request->attributes->get('ai_usage_is_test', false)
            );

            return;
        }

        $updates = ['outcome' => $outcome];
        if (in_array($status, ['blocked', 'cached'], true)) {
            $updates['status'] = $status;
        }
        $rows->update($updates);
    }

    public function logRateLimit(Request $request, int $latencyMs = 0): void
    {
        $lesson = $request->route('lesson');
        $this->recordStage(
            $request->user()?->id,
            is_object($lesson) && isset($lesson->id) ? (int) $lesson->id : null,
            (string) $request->attributes->get('ai_usage_request_id', Str::uuid()),
            (string) config('services.ollama.classifier_model'),
            'classifier',
            numCtx: (int) config('ollama_lesson_assistant.ollama.num_ctx', 4096),
            latencyMs: $latencyMs,
            status: 'rate_limited',
            outcome: 'error',
            isTest: (bool) $request->attributes->get('ai_usage_is_test', false)
        );
    }

    public function auditRateLimit(Request $request, int $limit): void
    {
        $cacheKey = 'ollama-lesson-assistant:rate-limit-audit:'.$limit;
        try {
            if (Cache::has($cacheKey)) {
                return;
            }

            if (! Schema::hasTable('ollama_ai_usage_setting_audits')) {
                Cache::put($cacheKey, true, 60);

                return;
            }

            $lastAudit = OllamaAiUsageSettingAudit::where('setting', 'AI_RATE_LIMIT_PER_MINUTE')
                ->latest('id')
                ->first();

            if (! $lastAudit || (int) $lastAudit->new_value !== $limit) {
                OllamaAiUsageSettingAudit::create([
                    'actor_id' => $request->user()?->id,
                    'setting' => 'AI_RATE_LIMIT_PER_MINUTE',
                    'previous_value' => $lastAudit?->new_value,
                    'new_value' => $limit,
                    'created_at' => now(),
                ]);
            }

            Cache::put($cacheKey, true, 60);
        } catch (Throwable $error) {
            Log::channel('ollama_chatbot')->warning('Lesson assistant rate-limit audit unavailable', [
                'request_id' => (string) $request->attributes->get('ai_usage_request_id', ''),
                'stage' => 'rate_limit_audit',
                'error_class' => get_class($error),
            ]);
        }
    }

    private function requestLatency(Request $request): int
    {
        $startedAt = (float) $request->attributes->get('ai_usage_started_at', microtime(true));

        return (int) round(max(0, microtime(true) - $startedAt) * 1000);
    }
}
