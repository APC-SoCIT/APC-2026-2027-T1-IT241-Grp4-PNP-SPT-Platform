<?php

namespace App\Services;

use App\Models\AssistantUsage;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/**
 * What the admin screens show, for the provider CHATBOT_DRIVER picks (Groq on
 * this branch); its settings come from config('services.<driver>'). Days are
 * Philippine days, except for Gemini: Google counts daily quota per Pacific
 * day. Everything here is this app's own count: the provider's billing page is
 * the real figure.
 */
class AssistantUsageReport
{
    private const QUOTA_ZONE = 'America/Los_Angeles';

    private const LOCAL_ZONE = 'Asia/Manila';

    /** How the admin page names each provider, and where its rate limits are listed. */
    private const PROVIDERS = [
        'groq' => ['name' => 'Groq', 'company' => 'Groq', 'limitsAt' => 'console.groq.com/docs/rate-limits'],
        'gemini' => ['name' => 'Gemini', 'company' => 'Google', 'limitsAt' => 'aistudio.google.com/rate-limit'],
        'grok' => ['name' => 'Grok', 'company' => 'xAI', 'limitsAt' => 'console.x.ai'],
        'openrouter' => ['name' => 'OpenRouter', 'company' => 'OpenRouter', 'limitsAt' => null],
    ];

    private ?CarbonImmutable $now = null;

    /** For tests: pretend it is this moment. (Not a constructor argument, because the container would fill that in with UTC.) */
    public static function at(CarbonImmutable $now): self
    {
        $report = new self();
        $report->now = $now->setTimezone($report->zone());

        return $report;
    }

    private function now(): CarbonImmutable
    {
        return $this->now ?? CarbonImmutable::now($this->zone());
    }

    private function provider(): string
    {
        return (string) config('services.chatbot.driver');
    }

    /** Google resets Gemini's daily quota at Pacific midnight; for the others, a day is a Philippine day. */
    private function zone(): string
    {
        return $this->provider() === 'gemini' ? self::QUOTA_ZONE : self::LOCAL_ZONE;
    }

    public function settings(): array
    {
        $provider = $this->provider();
        $setting = fn (string $key) => config("services.{$provider}.{$key}");
        $tier = $setting('tier') === 'paid' ? 'paid' : 'free';
        $number = fn ($value) => is_numeric($value) ? (float) $value : null;
        $label = Str::headline($provider);

        return [
            'provider' => $provider,
            ...(self::PROVIDERS[$provider] ?? ['name' => $label, 'company' => $label, 'limitsAt' => null]),
            'envPrefix' => Str::upper($provider),
            'tier' => $tier,
            'model' => $setting('model'),
            'dailyLimit' => ($limit = $number($setting('daily_limit'))) ? (int) $limit : null,
            'priceInput' => $number($setting('price_input')),
            'priceOutput' => $number($setting('price_output')),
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
            $key = $row->created_at->setTimezone($this->zone())->format('Y-m-d');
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
            // Only Google publishes a fixed daily reset time.
            'resetsAt' => $this->provider() === 'gemini'
                ? $this->now()->endOfDay()->addSecond()->setTimezone(self::LOCAL_ZONE)->format('g:i A')
                : null,
        ];
    }

    private function between(CarbonImmutable $from, CarbonImmutable $to)
    {
        $zone = config('app.timezone');
        $query = AssistantUsage::whereBetween('created_at', [$from->setTimezone($zone), $to->setTimezone($zone)]);

        // The table also holds rows from other providers and models used before
        // (Groq's limits are per model), so count only the model in use. Gemini
        // keeps counting every row, as it always has.
        return $this->provider() === 'gemini'
            ? $query
            : $query->where('model', (string) config("services.{$this->provider()}.model"));
    }

    private function totals(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $query = $this->between($from, $to);

        return [
            'questions' => (clone $query)->count(),
            'answered' => (clone $query)->where('outcome', 'answered')->count(),
            'rejected' => (clone $query)->where('outcome', 'rejected')->count(),
            'failed' => (clone $query)->where('outcome', 'failed')->count(),
            // The provider refused because a limit was hit.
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
