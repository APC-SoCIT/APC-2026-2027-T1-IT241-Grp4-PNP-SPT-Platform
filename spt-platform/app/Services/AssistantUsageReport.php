<?php

namespace App\Services;

use App\Models\AssistantUsage;
use Carbon\CarbonImmutable;

/**
 * What the admin screens show. Google counts daily quota per Pacific day, so
 * "today" and "this month" follow Pacific time too. Everything here is this
 * app's own count: Google's billing page is the real figure.
 */
class AssistantUsageReport
{
    private const QUOTA_ZONE = 'America/Los_Angeles';

    private ?CarbonImmutable $now = null;

    /** For tests: pretend it is this moment. (Not a constructor argument, because the container would fill that in with UTC.) */
    public static function at(CarbonImmutable $now): self
    {
        $report = new self();
        $report->now = $now->setTimezone(self::QUOTA_ZONE);

        return $report;
    }

    private function now(): CarbonImmutable
    {
        return $this->now ?? CarbonImmutable::now(self::QUOTA_ZONE);
    }

    public function settings(): array
    {
        $tier = config('services.gemini.tier') === 'paid' ? 'paid' : 'free';
        $number = fn ($value) => is_numeric($value) ? (float) $value : null;

        return [
            'tier' => $tier,
            'model' => config('services.gemini.model'),
            'dailyLimit' => ($limit = $number(config('services.gemini.daily_limit'))) ? (int) $limit : null,
            'priceInput' => $number(config('services.gemini.price_input')),
            'priceOutput' => $number(config('services.gemini.price_output')),
        ];
    }

    /** Small version for the dashboard card. */
    public function today(): array
    {
        $settings = $this->settings();
        $questions = $this->between($this->now()->startOfDay(), $this->now()->endOfDay())->count();

        return [
            'tier' => $settings['tier'],
            'questions' => $questions,
            'dailyLimit' => $settings['dailyLimit'],
        ];
    }

    public function full(): array
    {
        $settings = $this->settings();
        $today = $this->totals($this->now()->startOfDay(), $this->now()->endOfDay());
        $month = $this->totals($this->now()->startOfMonth(), $this->now()->endOfMonth());

        $since = $this->now()->startOfDay()->subDays(13);
        $rows = $this->between($since, $this->now()->endOfDay())->get(['created_at', 'outcome', 'prompt_tokens', 'output_tokens']);

        $days = [];
        for ($i = 13; $i >= 0; $i--) {
            $day = $this->now()->startOfDay()->subDays($i);
            $key = $day->format('Y-m-d');
            $days[$key] = ['date' => $key, 'label' => $day->format('M j'), 'questions' => 0, 'tokens' => 0, 'rejected' => 0, 'failed' => 0];
        }
        foreach ($rows as $row) {
            $key = $row->created_at->setTimezone(self::QUOTA_ZONE)->format('Y-m-d');
            if (! isset($days[$key])) {
                continue;
            }
            $days[$key]['questions']++;
            $days[$key]['tokens'] += $row->prompt_tokens + $row->output_tokens;
            $row->outcome === 'rejected' && $days[$key]['rejected']++;
            $row->outcome === 'failed' && $days[$key]['failed']++;
        }

        return [
            'settings' => $settings,
            'today' => $today,
            'month' => $month,
            'monthLabel' => $this->now()->format('F Y'),
            'days' => array_values($days),
            // What this month would cost at paid prices, shown on free tier too,
            // so the next owner can weigh staying free against paying.
            'monthCostIfPaid' => $this->cost($month, $settings),
            'monthCost' => $settings['tier'] === 'paid' ? $this->cost($month, $settings) : 0.0,
            'resetsAt' => $this->now()->endOfDay()->addSecond()->setTimezone('Asia/Manila')->format('g:i A'),
        ];
    }

    private function between(CarbonImmutable $from, CarbonImmutable $to)
    {
        $zone = config('app.timezone');

        return AssistantUsage::whereBetween('created_at', [$from->setTimezone($zone), $to->setTimezone($zone)]);
    }

    private function totals(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $query = $this->between($from, $to);

        return [
            'questions' => (clone $query)->count(),
            'answered' => (clone $query)->where('outcome', 'answered')->count(),
            'rejected' => (clone $query)->where('outcome', 'rejected')->count(),
            'failed' => (clone $query)->where('outcome', 'failed')->count(),
            // Google refused because a limit was hit.
            'limitHits' => (clone $query)->where('http_status', 429)->count(),
            'promptTokens' => (int) (clone $query)->sum('prompt_tokens'),
            'outputTokens' => (int) (clone $query)->sum('output_tokens'),
        ];
    }

    /** USD, or null while the token prices aren't filled in. */
    private function cost(array $totals, array $settings): ?float
    {
        if ($settings['priceInput'] === null || $settings['priceOutput'] === null) {
            return null;
        }

        return round(
            $totals['promptTokens'] / 1_000_000 * $settings['priceInput']
            + $totals['outputTokens'] / 1_000_000 * $settings['priceOutput'],
            4,
        );
    }
}
