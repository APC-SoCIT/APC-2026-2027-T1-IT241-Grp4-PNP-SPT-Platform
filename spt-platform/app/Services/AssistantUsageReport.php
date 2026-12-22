<?php

namespace App\Services;

use App\Models\AssistantUsage;
use Carbon\CarbonImmutable;

/**
 * What the admin screens show about the Groq lesson chatbot, from the
 * assistant_usages table and config('services.groq'). Days are Philippine
 * days. Everything here is this app's own count: Groq's billing page is the
 * real figure.
 */
class AssistantUsageReport
{
    private const ZONE = 'Asia/Manila';

    private ?CarbonImmutable $now = null;

    /** For tests: pretend it is this moment. (Not a constructor argument, because the container would fill that in with UTC.) */
    public static function at(CarbonImmutable $now): self
    {
        $report = new self();
        $report->now = $now->setTimezone(self::ZONE);

        return $report;
    }

    private function now(): CarbonImmutable
    {
        return $this->now ?? CarbonImmutable::now(self::ZONE);
    }

    public function settings(): array
    {
        $tier = config('services.groq.tier') === 'paid' ? 'paid' : 'free';
        $number = fn ($value) => is_numeric($value) ? (float) $value : null;
        $quota = app(GroqQuota::class);

        return [
            'tier' => $tier,
            'model' => config('services.groq.model'),
            // GROQ_DAILY_LIMIT, or the limit Groq last reported for the plan.
            'dailyLimit' => $quota->planDaily(),
            'trainees' => $quota->trainees(),
            'perTrainee' => $quota->perTrainee(),
            // After their share, up to maxPerDay while Groq has more than reserve free.
            'maxPerDay' => $quota->maxPerDay(),
            'reserve' => $quota->reserve(),
            'priceInput' => $number(config('services.groq.price_input')),
            'priceOutput' => $number(config('services.groq.price_output')),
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
            $key = $row->created_at->setTimezone(self::ZONE)->format('Y-m-d');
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
        ];
    }

    private function between(CarbonImmutable $from, CarbonImmutable $to)
    {
        $zone = config('app.timezone');
        $query = AssistantUsage::whereBetween('created_at', [$from->setTimezone($zone), $to->setTimezone($zone)]);

        // Count only the model in use: Groq's limits are per model, and the table
        // can also hold rows from models used before.
        return $query->where('model', (string) config('services.groq.model'));
    }

    private function totals(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $query = $this->between($from, $to);

        return [
            'questions' => (clone $query)->count(),
            'answered' => (clone $query)->where('outcome', 'answered')->count(),
            'rejected' => (clone $query)->where('outcome', 'rejected')->count(),
            'failed' => (clone $query)->where('outcome', 'failed')->count(),
            // Groq refused because a limit was hit.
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
