<?php

namespace App\Console\Commands;

use App\Services\OllamaAiUsageLogger;
use App\Services\OllamaLessonAssistantRateLimiter;
use Illuminate\Console\Command;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

class TestOllamaLessonAssistantLimits extends Command
{
    protected $signature = 'ollama:assistant:limit-test {--mode=rate : rate|concurrency|context|daily} {--n=20 : Number of synthetic requests}';

    protected $description = 'Exercise local Lesson Assistant rate, concurrency, context, or daily limits with synthetic prompts.';

    private array $rows = [];

    public function handle(): int
    {
        $mode = (string) $this->option('mode');
        if (! in_array($mode, ['rate', 'concurrency', 'context', 'daily'], true)) {
            $this->error('Mode must be rate, concurrency, context, or daily.');

            return self::INVALID;
        }

        $n = max(1, min(500, (int) $this->option('n')));
        app()->instance('ai_usage_test_mode', true);

        if ($mode !== 'rate' && ! $this->ollamaIsAvailable()) {
            $this->error('Ollama is not responding. Limit test stopped.');

            return self::FAILURE;
        }

        $result = match ($mode) {
            'rate' => $this->runRateTest($n),
            'concurrency' => $this->runConcurrencyTest(),
            'context' => $this->runContextTest(),
            'daily' => $this->runDailyProjection($n),
        };

        $this->table(
            ['Mode', 'Scenario', 'Requests', 'Pass', 'Failed', 'Latency p50/p95', 'Details'],
            $result
        );
        $path = $this->saveCsv($mode);
        $this->line('CSV: '.$path);

        return $this->rows !== [] && collect($this->rows)->contains(fn (array $row) => $row['status'] === 'error')
            ? self::FAILURE
            : self::SUCCESS;
    }

    private function runRateTest(int $n): array
    {
        $limit = max(1, min(60, (int) config('ollama_lesson_assistant.limits.rate_per_minute', 10)));
        $service = app(OllamaLessonAssistantRateLimiter::class);
        $key = 'lesson-assistant-limit-test:'.Str::uuid();
        $firstLimited = null;
        $results = [];
        for ($i = 1; $i <= $n; $i++) {
            $started = microtime(true);
            [$allowed] = $service->attempt($key, $limit);
            $latency = (int) round((microtime(true) - $started) * 1000);
            $status = $allowed ? 'ok' : 'rate_limited';
            $firstLimited ??= $allowed ? null : $i;
            $this->recordTestRow('classifier', 'rate-limit-test', $status, 'error', 0, 0, 0, $latency);
            $this->rows[] = $this->csvRow('rate', 'request-'.$i, 1, $allowed ? 'ok' : 'rate_limited', 0, 0, 0, $latency);
            $results[] = [
                'rate', 'request '.$i, 1, $allowed ? 'yes' : 'no', $allowed ? 0 : 1,
                $latency.' ms', $allowed ? 'accepted' : 'limited',
            ];
        }
        $this->line('First rate-limit response: '.($firstLimited ?? 'not reached'));
        $this->line('Configured per-trainee limit: '.$limit.' requests per minute');

        return $results;
    }

    private function runConcurrencyTest(): array
    {
        $results = [];
        foreach ([1, 2, 4, 8] as $concurrency) {
            $prompts = array_fill(0, $concurrency, 'Synthetic lesson assistant response check.');
            $started = microtime(true);
            try {
                $responses = Http::pool(fn (Pool $pool) => array_map(
                    fn (string $prompt) => $pool
                        ->timeout((int) config('services.ollama.timeout', 60))
                        ->post($this->ollamaUrl().'/api/generate', $this->generatePayload($prompt)),
                    $prompts
                ));
            } catch (ConnectionException) {
                $this->recordTestRow('tutor', (string) config('services.ollama.model'), 'timeout', 'error', 0, 0, 0, 0);
                $results[] = ['concurrency', $concurrency.' simultaneous', $concurrency, 'no', $concurrency, '—', 'Timeout began at this concurrency; stopped'];
                break;
            } catch (Throwable) {
                $this->recordTestRow('tutor', (string) config('services.ollama.model'), 'error', 'error', 0, 0, 0, 0);
                $results[] = ['concurrency', $concurrency.' simultaneous', $concurrency, 'no', $concurrency, '—', 'Ollama request failed; stopped'];
                break;
            }

            $latencies = [];
            $failed = 0;
            $timeouts = 0;
            foreach ($responses as $response) {
                if (! $response instanceof Response || $response->failed()) {
                    $failed++;
                    $isTimeout = $response instanceof Response && in_array($response->status(), [408, 504], true);
                    $timeouts += $isTimeout ? 1 : 0;
                    $this->recordTestRow(
                        'tutor',
                        (string) config('services.ollama.model'),
                        $isTimeout ? 'timeout' : 'error',
                        'error',
                        0,
                        0,
                        0,
                        0
                    );
                    continue;
                }
                $transferSeconds = (float) ($response->handlerStats()['total_time'] ?? 0);
                $elapsed = $transferSeconds > 0
                    ? (int) round($transferSeconds * 1000)
                    : (int) round((microtime(true) - $started) * 1000);
                $latencies[] = $elapsed;
                $this->recordResponseRow('tutor', (string) config('services.ollama.model'), $response, $elapsed, 0, 0, 'concurrency');
            }
            if ($failed > 0) {
                $detail = $timeouts > 0
                    ? $timeouts.' timeout(s) at '.$concurrency.' simultaneous; stopped'
                    : 'Ollama request failed at '.$concurrency.' simultaneous; stopped';
                $results[] = ['concurrency', $concurrency.' simultaneous', $concurrency, 'no', $failed, '—', $detail];
                break;
            }
            $results[] = [
                'concurrency',
                $concurrency.' simultaneous',
                $concurrency,
                'yes',
                0,
                $this->percentile($latencies, 0.5).' ms / '.$this->percentile($latencies, 0.95).' ms',
                'all synthetic requests completed',
            ];
        }

        return $results;
    }

    private function runContextTest(): array
    {
        $results = [];
        $configured = (int) config('ollama_lesson_assistant.ollama.num_ctx', 4096);
        $steps = array_values(array_unique(array_filter([512, 1024, 2048, 4096, $configured, $configured * 2])));
        foreach ($steps as $numCtx) {
            $prompt = str_repeat('Synthetic context material for a local capacity check. ', max(1, (int) ceil($numCtx / 10)));
            $started = microtime(true);
            try {
                $response = Http::timeout((int) config('services.ollama.timeout', 60))
                    ->acceptJson()
                    ->post($this->ollamaUrl().'/api/generate', $this->generatePayload($prompt, $numCtx));
            } catch (ConnectionException) {
                $this->recordTestRow('tutor', (string) config('services.ollama.model'), 'timeout', 'error', 0, 0, $numCtx, 0);
                $results[] = ['context', $numCtx.' ctx', 1, 'no', 1, '—', 'Timeout at this context size; stopped'];
                break;
            } catch (Throwable) {
                $this->recordTestRow('tutor', (string) config('services.ollama.model'), 'error', 'error', 0, 0, $numCtx, 0);
                $results[] = ['context', $numCtx.' ctx', 1, 'no', 1, '—', 'Ollama request failed; stopped'];
                break;
            }

            $latency = (int) round((microtime(true) - $started) * 1000);
            if ($response->failed()) {
                $this->recordTestRow('tutor', (string) config('services.ollama.model'), 'error', 'error', 0, 0, $numCtx, $latency);
                $results[] = ['context', $numCtx.' ctx', 1, 'no', 1, $latency.' ms', 'Ollama request failed; stopped'];
                break;
            }

            $this->recordResponseRow('tutor', (string) config('services.ollama.model'), $response, $latency, 0, $numCtx, 'context');
            $truncated = (int) ($response->json('prompt_eval_count') ?? 0) >= (int) ceil($numCtx * 0.9);
            $results[] = ['context', $numCtx.' ctx', 1, 'yes', 0, $latency.' ms', $truncated ? 'context_truncated' : 'within context'];
        }

        return $results;
    }

    private function runDailyProjection(int $n): array
    {
        $latencies = [];
        for ($i = 0; $i < $n; $i++) {
            $started = microtime(true);
            try {
                $response = Http::timeout((int) config('services.ollama.timeout', 60))
                    ->acceptJson()
                    ->post($this->ollamaUrl().'/api/generate', $this->generatePayload('Synthetic capacity sample.'));
            } catch (ConnectionException) {
                $this->recordTestRow('tutor', (string) config('services.ollama.model'), 'timeout', 'error', 0, 0, 0, 0);
                $this->rows[] = $this->csvRow('daily', 'sample-'.($i + 1), 1, 'timeout', 0, 0, 0, 0);
                break;
            } catch (Throwable) {
                $this->recordTestRow('tutor', (string) config('services.ollama.model'), 'error', 'error', 0, 0, 0, 0);
                $this->rows[] = $this->csvRow('daily', 'sample-'.($i + 1), 1, 'error', 0, 0, 0, 0);
                break;
            }

            $latency = (int) round((microtime(true) - $started) * 1000);
            if ($response->failed()) {
                $this->recordTestRow('tutor', (string) config('services.ollama.model'), 'error', 'error', 0, 0, 0, $latency);
                $this->rows[] = $this->csvRow('daily', 'sample-'.($i + 1), 1, 'error', 0, 0, 0, $latency);
                break;
            }
            $latencies[] = $latency;
            $this->recordResponseRow('tutor', (string) config('services.ollama.model'), $response, $latency, 0, 0, 'daily');
        }

        $samples = count($latencies);
        $elapsedMinutes = max(1 / 60, array_sum($latencies) / 60000);
        $rpm = $samples / $elapsedMinutes;
        $projectedCapacity = (int) round($rpm * (int) config('ollama_lesson_assistant.limits.active_hours', 8) * 60);
        $dailyLimit = (int) config('ollama_lesson_assistant.limits.daily_request_limit', 0);
        $comparison = $dailyLimit > 0 ? 'limit '.$dailyLimit : 'no daily limit set';

        return [[
            'daily',
            'synthetic throughput',
            $samples,
            $samples > 0 ? 'yes' : 'no',
            $n - $samples,
            $this->percentile($latencies, 0.5).' ms / '.$this->percentile($latencies, 0.95).' ms',
            number_format($rpm, 2).' req/min x '.(int) config('ollama_lesson_assistant.limits.active_hours').' h x 60 = '.number_format($projectedCapacity).' / day; '.$comparison,
        ]];
    }

    private function ollamaIsAvailable(): bool
    {
        try {
            return Http::timeout(5)->get($this->ollamaUrl().'/api/tags')->successful();
        } catch (Throwable) {
            return false;
        }
    }

    private function generatePayload(string $prompt, ?int $numCtx = null): array
    {
        return [
            'model' => config('services.ollama.model'),
            'prompt' => $prompt,
            'stream' => false,
            'keep_alive' => '10m',
            'options' => [
                'temperature' => 0,
                'num_predict' => 1,
                'num_ctx' => $numCtx ?? (int) config('ollama_lesson_assistant.ollama.num_ctx', 4096),
            ],
        ];
    }

    private function recordResponseRow(
        string $stage,
        string $model,
        Response $response,
        int $latency,
        int $chunks,
        int $numCtx,
        string $mode
    ): void {
        $input = (int) ($response->json('prompt_eval_count') ?? 0);
        $output = (int) ($response->json('eval_count') ?? 0);
        $status = $numCtx > 0 && $input >= (int) ceil($numCtx * 0.9) ? 'context_truncated' : 'ok';
        $this->recordTestRow($stage, $model, $status, 'answered', $input, $output, $numCtx ?: (int) config('ollama_lesson_assistant.ollama.num_ctx', 4096), $latency, $chunks);
        $this->rows[] = $this->csvRow($mode, 'synthetic', 1, $status, $input, $output, $numCtx, $latency);
    }

    private function recordTestRow(
        string $stage,
        string $model,
        string $status,
        string $outcome,
        int $input,
        int $output,
        int $numCtx,
        int $latency,
        int $chunks = 0
    ): void {
        app(OllamaAiUsageLogger::class)->recordStage(
            null,
            null,
            (string) Str::uuid(),
            $model,
            $stage,
            $input,
            $output,
            $numCtx,
            0,
            $chunks,
            $latency,
            $status,
            $outcome,
            true
        );
    }

    private function csvRow(string $mode, string $scenario, int $requests, string $status, int $input, int $output, int $numCtx, int $latency): array
    {
        return [
            'mode' => $mode,
            'scenario' => $scenario,
            'requests' => $requests,
            'status' => $status,
            'input_tokens' => $input,
            'output_tokens' => $output,
            'num_ctx' => $numCtx,
            'latency_ms' => $latency,
        ];
    }

    private function percentile(array $values, float $percentile): int
    {
        if ($values === []) {
            return 0;
        }
        sort($values);

        return (int) $values[(int) ceil($percentile * count($values)) - 1];
    }

    private function saveCsv(string $mode): string
    {
        $directory = storage_path('app/evaluations');
        File::ensureDirectoryExists($directory);
        $path = $directory.'/limit-test-'.$mode.'-'.now()->format('Ymd-His').'.csv';
        $handle = fopen($path, 'wb');
        fputcsv($handle, ['mode', 'scenario', 'requests', 'status', 'input_tokens', 'output_tokens', 'num_ctx', 'latency_ms']);
        foreach ($this->rows as $row) {
            fputcsv($handle, $row);
        }
        fclose($handle);

        return $path;
    }

    private function ollamaUrl(): string
    {
        return rtrim((string) config('services.ollama.url'), '/');
    }
}
