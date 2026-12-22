<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Cache\RateLimiting\Unlimited;
use Illuminate\Http\Client\Response as GroqResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;

/**
 * How many lesson assistant questions each trainee may ask, from the Groq
 * plan's requests per day. Counts only: nothing a trainee typed is stored here.
 *
 * - Share: the plan's requests per day divided equally between the trainees
 *   who can use the assistant, at least 1 each.
 * - Spare questions: after their share, a trainee may keep asking, up to
 *   CHATBOT_MAX_PER_DAY in all, while Groq has more than a reserve
 *   (CHATBOT_RESERVE_PERCENT of the plan) free. The reserve is kept for
 *   trainees who have not used their share yet.
 * - No limit per minute: a trainee may ask at any time until today's limit.
 * - Nothing is sent to Groq while its plan is used up, or for the seconds Groq
 *   asks to wait when too many questions arrive in the same minute.
 *
 * The plan's requests per day come from GROQ_DAILY_LIMIT, or else from the
 * x-ratelimit-* headers Groq sends with every reply, so another plan or account
 * needs no code change. Groq refills the daily allowance gradually (one request
 * every 24h / limit), so a used-up plan frees a request again within minutes.
 */
class GroqQuota
{
    private const PLAN_KEY = 'lesson_assistant.groq.requests_per_day';

    private const LEFT_KEY = 'lesson_assistant.groq.requests_left';

    private const USED_UP_KEY = 'lesson_assistant.groq.used_up_until';

    private const BUSY_KEY = 'lesson_assistant.groq.busy_until';

    private const ZONE = 'Asia/Manila';

    /**
     * Called with every Groq reply: remember the plan's daily limit, how many
     * requests it has left, and how long Groq asked us to wait.
     */
    public function remember(GroqResponse $response): void
    {
        try {
            $limit = $response->header('x-ratelimit-limit-requests');
            $limit = is_numeric($limit) && (int) $limit > 0 ? (int) $limit : null;
            if ($limit) {
                Cache::forever(self::PLAN_KEY, $limit);
            }

            $left = $response->header('x-ratelimit-remaining-requests');
            $left = is_numeric($left) ? max(0, (int) $left) : null;
            if ($limit && $left !== null) {
                Cache::forever(self::LEFT_KEY, ['left' => $left, 'limit' => $limit, 'at' => now()->getTimestamp()]);
            }

            $retryAfter = $response->header('retry-after');
            $retryAfter = is_numeric($retryAfter) && $retryAfter > 0 ? (int) ceil((float) $retryAfter) : null;

            if ($left === 0) {
                // Used up: wait as long as Groq asks, else for one request to refill.
                $wait = $retryAfter ?? $this->refillSeconds($limit ?? $this->planDaily() ?? 100);
                Cache::put(self::USED_UP_KEY, now()->addSeconds($wait)->getTimestamp(), $wait);
            } elseif ($response->status() === 429) {
                // Requests are left today, but too many questions or tokens this minute.
                $wait = $retryAfter ?? 10;
                Cache::put(self::BUSY_KEY, now()->addSeconds($wait)->getTimestamp(), $wait);
            }

            // Groq refused without answering and does not count a refused request,
            // so neither does the trainee's share.
            $key = auth()->id() ? $this->dayKey(auth()->id()) : null;
            if ($response->status() === 429 && $key && RateLimiter::attempts($key) > 0) {
                RateLimiter::decrement($key, $this->secondsLeftToday());
            }
        } catch (\Throwable $e) {
            Log::warning('Lesson assistant: could not remember the Groq limits.', ['error' => $e->getMessage()]);
        }
    }

    /** Requests per day on the Groq plan: GROQ_DAILY_LIMIT, else what Groq last reported, else null. */
    public function planDaily(): ?int
    {
        $setting = config('services.groq.daily_limit');
        if (is_numeric($setting) && (int) $setting > 0) {
            return (int) $setting;
        }

        $reported = Cache::get(self::PLAN_KEY);

        return is_numeric($reported) ? (int) $reported : null;
    }

    /** Trainees who can use the assistant: enrolled in a course, not locked, not deleted. */
    public function trainees(): int
    {
        return User::where('role', 'trainee')->where('is_locked', false)->whereHas('enrollments')->count();
    }

    /** Each trainee's equal share of the plan per day (at least 1), or null while the plan's limit is unknown. */
    public function perTrainee(): ?int
    {
        $plan = $this->planDaily();

        return $plan === null ? null : max(1, intdiv($plan, max(1, $this->trainees())));
    }

    /** The most one trainee may ask today, spare questions included, or null for no daily limit. */
    public function maxPerDay(): ?int
    {
        return $this->maxFor($this->perTrainee());
    }

    /** Requests kept for trainees who have not used their share yet: CHATBOT_RESERVE_PERCENT of the plan. */
    public function reserve(): int
    {
        $percent = min(90, max(0, (int) config('services.chatbot.reserve_percent', 25)));

        return (int) ceil(($this->planDaily() ?? 0) * $percent / 100);
    }

    /** Requests Groq has free now: what its last reply said plus what has refilled since, or null if not known. */
    public function groqLeft(): ?int
    {
        $last = $this->lastLeft();
        if ($last === null) {
            return null;
        }

        $refilled = intdiv(max(0, now()->getTimestamp() - $last['at']), $this->refillSeconds($last['limit']));

        return min($last['limit'], $last['left'] + $refilled);
    }

    /** Seconds until Groq has more than the reserve free again, for spare questions: 0 if it has now or is not known. */
    public function secondsUntilSpare(): int
    {
        $last = $this->lastLeft();
        $left = $this->groqLeft();
        if ($last === null || $left > $this->reserve()) {
            return 0;
        }

        $every = $this->refillSeconds($last['limit']);
        $elapsed = max(0, now()->getTimestamp() - $last['at']);
        $needed = $this->reserve() + 1 - $left;

        return max(1, (intdiv($elapsed, $every) + $needed) * $every - $elapsed);
    }

    /** Seconds until Groq has a request free again, or 0 when the plan is not used up. */
    public function secondsUntilFree(): int
    {
        return $this->secondsUntil(self::USED_UP_KEY);
    }

    /** Seconds Groq asked to wait after too many questions in one minute, or 0. */
    public function secondsBusy(): int
    {
        return $this->secondsUntil(self::BUSY_KEY);
    }

    /**
     * The "lesson-assistant" rate limiter (see AppServiceProvider). Counted here,
     * under keys allowance() can read, rather than with Laravel's Limit objects.
     */
    public function limits(Request $request): JsonResponse|Unlimited
    {
        if ($wait = $this->secondsUntilFree()) {
            return $this->refuse('The lesson assistant has used up its questions for now. Please try again in about '.$this->about($wait).'.');
        }
        if ($wait = $this->secondsBusy()) {
            return $this->refuse('The lesson assistant is busy right now. Please try again in about '.$this->about($wait).'.');
        }

        // Trainees may ask at any time, as often as they like, until today's limit.
        $who = $request->user()?->id ?? $request->ip();
        $used = (int) RateLimiter::attempts($this->dayKey($who));
        $share = $this->perTrainee();
        $max = $this->maxFor($share);
        if ($max !== null && $used >= $max) {
            return $this->refuse("You have asked today's ".$this->count($max, 'question').'. You can ask again tomorrow.');
        }
        if ($share !== null && $used >= $share && ($wait = $this->secondsUntilSpare())) {
            return $this->refuse('You have used your share of '.$this->count($share, 'question')." today. The rest are kept for trainees who haven't asked yet. Please try again in about ".$this->about($wait).'.');
        }

        // Counted even while the plan's limit is unknown, so the share is right once it is.
        RateLimiter::hit($this->dayKey($who), $this->secondsLeftToday());

        return Limit::none();
    }

    /** What the chat panel shows a trainee: their share today, how many are left, and any wait. */
    public function allowance(User $trainee): array
    {
        $share = $this->perTrainee();
        $used = (int) RateLimiter::attempts($this->dayKey($trainee->id));

        return [
            'perDay' => $share,
            'maxPerDay' => $this->maxFor($share),
            // When the whole plan is smaller than the number of trainees, the share
            // is the minimum of one and the plan runs out first.
            'planPerDay' => $this->planDaily(),
            'used' => $used,
            'left' => $share === null ? null : max(0, $share - $used),
            'trainees' => $this->trainees(),
            'waitSeconds' => $this->secondsUntilFree(),
            'busySeconds' => $this->secondsBusy(),
            'spareInSeconds' => $this->secondsUntilSpare(),
        ];
    }

    /** The share, or CHATBOT_MAX_PER_DAY when that is more (spare questions). */
    private function maxFor(?int $share): ?int
    {
        $setting = max(0, (int) config('services.chatbot.max_per_day', 20));

        if ($share === null) {
            return $setting ?: null; // the plan's limit is not known yet
        }

        return max($share, $setting);
    }

    /** @return array{left: int, limit: int, at: int}|null */
    private function lastLeft(): ?array
    {
        $last = Cache::get(self::LEFT_KEY);

        return is_array($last) && isset($last['left'], $last['limit'], $last['at'])
            ? ['left' => (int) $last['left'], 'limit' => max(1, (int) $last['limit']), 'at' => (int) $last['at']]
            : null;
    }

    /** Groq frees one request every 24 hours divided by the plan's requests per day. */
    private function refillSeconds(int $limit): int
    {
        return max(1, (int) ceil(86400 / max(1, $limit)));
    }

    private function secondsUntil(string $key): int
    {
        $until = Cache::get($key);

        return is_numeric($until) ? max(0, (int) $until - now()->getTimestamp()) : 0;
    }

    private function dayKey(int|string $who): string
    {
        return "lesson-assistant-day:{$who}:".now(self::ZONE)->toDateString();
    }

    private function secondsLeftToday(): int
    {
        return (int) now(self::ZONE)->diffInSeconds(now(self::ZONE)->endOfDay()) + 1;
    }

    /** "7 seconds", "15 minutes", "3 hours": rounded up, so the wait is never longer than said. */
    private function about(int $seconds): string
    {
        return match (true) {
            $seconds < 60 => $this->count($seconds, 'second'),
            $seconds < 90 * 60 => $this->count((int) ceil($seconds / 60), 'minute'),
            default => $this->count((int) ceil($seconds / 3600), 'hour'),
        };
    }

    private function count(int $number, string $word): string
    {
        return "{$number} {$word}".($number === 1 ? '' : 's');
    }

    private function refuse(string $message): JsonResponse
    {
        return response()->json(['message' => $message], 429);
    }
}
