<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\OllamaAiUsageLog;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;

class OllamaAiChatbotAnalyticsController extends Controller
{
    public function index(Request $request)
    {
        $showTestTraffic = $request->boolean('show_test_traffic');
        $pendingMigrations = [];
        if (! Schema::hasTable('ollama_ai_usage_logs')) {
            $pendingMigrations[] = '2026_12_19_000001_create_ollama_ai_usage_logs_table';
        }
        if (! Schema::hasTable('ollama_ai_usage_setting_audits')) {
            $pendingMigrations[] = '2026_12_19_000002_create_ollama_ai_usage_setting_audits_table';
        }

        $timezone = 'Asia/Manila';
        $now = CarbonImmutable::now($timezone);
        if (! Schema::hasTable('ollama_ai_usage_logs')) {
            $days = collect(range(13, 0))->map(fn (int $daysAgo): array => [
                'day' => $now->subDays($daysAgo)->toDateString(),
                'requests' => 0,
                'tokens' => 0,
                'outOfScope' => 0,
                'blocked' => 0,
                'bridge' => 0,
                'failed' => 0,
                'averageLatency' => 0,
            ])->all();

            return Inertia::render('Admin/OllamaAiChatbot/Index', [
                'showTestTraffic' => $showTestTraffic,
                'pendingMigrations' => $pendingMigrations,
                'today' => [
                    'requests' => 0,
                    'limit' => (int) config('ollama_lesson_assistant.limits.daily_request_limit', 0),
                    'progress' => 0,
                    'resetLabel' => 'Analytics unavailable until migrations are applied',
                    'tutorModel' => (string) config('services.ollama.model'),
                    'classifierModel' => (string) config('services.ollama.classifier_model'),
                ],
                'month' => [
                    'questions' => 0,
                    'answered' => 0,
                    'outOfScope' => 0,
                    'tokensIn' => 0,
                    'tokensOut' => 0,
                    'averageContextPercent' => 0,
                    'contextTruncated' => 0,
                    'timeouts' => 0,
                    'errors' => 0,
                    'rateLimited' => 0,
                ],
                'days' => $days,
                'down' => false,
                'recentFailures' => 0,
            ]);
        }

        $resetTime = (string) config('ollama_lesson_assistant.limits.daily_reset_time', '00:00');
        if (preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $resetTime) !== 1) {
            $resetTime = '00:00';
        }
        [$resetHour, $resetMinute] = array_map('intval', explode(':', $resetTime));
        $resetPoint = $now->setTime($resetHour, $resetMinute);
        $todayStart = ($now->lt($resetPoint) ? $resetPoint->subDay() : $resetPoint)->utc();
        $nextReset = $now->lt($resetPoint) ? $resetPoint : $resetPoint->addDay();
        $monthStart = $now->startOfMonth()->utc();
        $historyStart = $now->subDays(13)->startOfDay()->utc();
        $nowUtc = $now->utc();

        $todayLogs = $this->logsBetween($todayStart, $nowUtc, $showTestTraffic)->get();
        $monthLogs = $this->logsBetween($monthStart, $nowUtc, $showTestTraffic)->get();
        $historyLogs = $this->logsBetween($historyStart, $nowUtc, $showTestTraffic)->get();
        $recentFailures = $this->usageQuery($showTestTraffic)
            ->where('stage', '!=', 'warmup')
            ->whereIn('status', ['timeout', 'error', 'invalid_json'])
            ->where('created_at', '>=', now()->subMinutes(5))
            ->count();

        $todayRequests = $this->requestSummaries($todayLogs);
        $monthRequests = $this->requestSummaries($monthLogs);
        $historyRequests = $this->requestSummaries($historyLogs);
        $daily = collect(range(13, 0))->map(function (int $daysAgo) use ($now, $timezone, $historyRequests) {
            $date = $now->subDays($daysAgo)->toDateString();
            $requests = $historyRequests->filter(
                fn (array $row): bool => CarbonImmutable::parse($row['created_at'])->setTimezone($timezone)->toDateString() === $date
            )->values();
            $count = $requests->count();

            return [
                'day' => $date,
                'requests' => $count,
                'tokens' => $requests->sum('tokens'),
                'outOfScope' => $requests->whereIn('outcome', ['declined', 'bridge'])->count(),
                'blocked' => $requests->whereIn('outcome', ['blocked', 'privacy'])->count(),
                'bridge' => $requests->where('outcome', 'bridge')->count(),
                'failed' => $requests->where('outcome', 'error')->count(),
                'averageLatency' => $count > 0 ? (int) round($requests->avg('latency_ms')) : 0,
            ];
        })->all();

        $limit = (int) config('ollama_lesson_assistant.limits.daily_request_limit', 0);
        $tokenRows = $monthLogs->whereIn('stage', ['classifier', 'tutor']);
        $contextPercentages = $tokenRows
            ->filter(fn (OllamaAiUsageLog $row): bool => $row->num_ctx > 0)
            ->map(fn (OllamaAiUsageLog $row): float => min(100, ($row->input_tokens / $row->num_ctx) * 100));

        return Inertia::render('Admin/OllamaAiChatbot/Index', [
            'showTestTraffic' => $showTestTraffic,
            'pendingMigrations' => $pendingMigrations,
            'today' => [
                'requests' => $todayRequests->count(),
                'limit' => $limit,
                'progress' => $limit > 0 ? min(100, (int) round(($todayRequests->count() / $limit) * 100)) : null,
                'resetLabel' => 'Next reset: '.$nextReset->format('H:i').' Manila time',
                'tutorModel' => (string) config('services.ollama.model'),
                'classifierModel' => (string) config('services.ollama.classifier_model'),
            ],
            'month' => [
                'questions' => $monthRequests->count(),
                'answered' => $monthRequests->where('outcome', 'answered')->count(),
                'outOfScope' => $monthRequests->whereIn('outcome', ['declined', 'bridge'])->count(),
                'tokensIn' => $monthLogs->sum('input_tokens'),
                'tokensOut' => $monthLogs->sum('output_tokens'),
                'averageContextPercent' => $contextPercentages->isNotEmpty()
                    ? (int) round($contextPercentages->avg())
                    : 0,
                'contextTruncated' => $monthLogs->where('status', 'context_truncated')->count(),
                'timeouts' => $monthLogs->where('status', 'timeout')->count(),
                'errors' => $monthLogs->whereIn('status', ['error', 'invalid_json'])->count(),
                'rateLimited' => $monthLogs->where('status', 'rate_limited')->count(),
            ],
            'days' => $daily,
            'down' => $recentFailures >= 3,
            'recentFailures' => $recentFailures,
        ]);
    }

    private function logsBetween(CarbonImmutable $start, CarbonImmutable $end, bool $showTestTraffic)
    {
        return $this->usageQuery($showTestTraffic)->whereBetween('created_at', [$start, $end]);
    }

    private function usageQuery(bool $showTestTraffic): Builder
    {
        $query = OllamaAiUsageLog::query();
        if (! $showTestTraffic) {
            $query->where('is_test', false);
        }
        if (app()->environment('production') && config('ollama_lesson_assistant.analytics.hide_demo_in_production', true)) {
            $query->where('is_demo', false);
        }

        return $query;
    }

    private function requestSummaries($logs)
    {
        return $logs
            ->where('stage', '!=', 'warmup')
            ->groupBy(fn (OllamaAiUsageLog $row): string => (string) ($row->request_id ?? 'row-'.$row->id))
            ->map(function ($rows): array {
                return [
                    'outcome' => $rows->last()->outcome,
                    'created_at' => $rows->min('created_at')?->toISOString(),
                    'latency_ms' => $rows->sum('latency_ms'),
                    'tokens' => $rows->sum('input_tokens') + $rows->sum('output_tokens'),
                ];
            });
    }
}
