<?php

namespace Tests\Feature;

use App\Models\AssistantUsage;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\Module;
use App\Models\User;
use App\Services\GroqQuota;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Each trainee gets an equal share of the Groq plan's daily requests, learned from Groq's headers. */
class GroqQuotaTest extends TestCase
{
    use RefreshDatabase;

    private Course $course;

    private Lesson $lesson;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'services.groq.key' => 'groq-key',
            'services.groq.model' => 'groq-test-model',
            'services.groq.base_url' => 'https://api.groq.test/openai/v1',
            'services.groq.daily_limit' => null,
            'services.chatbot.max_per_day' => 0,  // no spare questions unless a test turns them on
            'services.chatbot.reserve_percent' => 25,
        ]);
        Http::preventStrayRequests();
        Sleep::fake();

        $this->course = Course::create(['activity_code' => 'C1', 'title' => 'Course', 'is_published' => true]);
        $module = Module::create(['course_id' => $this->course->id, 'title' => 'One', 'order' => 1]);
        $this->lesson = Lesson::create([
            'course_id' => $this->course->id, 'module_id' => $module->id, 'title' => 'What is AI', 'order' => 1,
            'content' => [['type' => 'paragraph', 'text' => 'OPEN-TEXT']],
        ]);
    }

    private function trainee(array $attributes = []): User
    {
        $user = User::factory()->create(['role' => 'trainee', ...$attributes]);
        Enrollment::create(['user_id' => $user->id, 'course_id' => $this->course->id, 'status' => 'enrolled']);

        return $user;
    }

    /** Groq answers, with the rate-limit headers it sends on every reply. */
    private function groq(int $perDay = 100, int $left = 99, int $status = 200, array $extraHeaders = []): void
    {
        $body = $status === 200
            ? ['choices' => [['message' => ['content' => json_encode([
                'covered' => true, 'has_other' => false, 'answer' => 'An answer.', 'language' => 'en', 'sources' => ['What is AI'],
            ])], 'finish_reason' => 'stop']], 'usage' => ['prompt_tokens' => 10, 'completion_tokens' => 5, 'total_tokens' => 15]]
            : ['error' => ['message' => 'Rate limit reached']];

        Http::fake(['api.groq.test/*' => Http::response($body, $status, [
            'x-ratelimit-limit-requests' => (string) $perDay,
            'x-ratelimit-remaining-requests' => (string) $left,
            'x-ratelimit-reset-requests' => '14m24s',
            'x-ratelimit-limit-tokens' => '8000',
            'x-ratelimit-remaining-tokens' => '7900',
            ...$extraHeaders,
        ])]);
    }

    private function ask(User $trainee)
    {
        return $this->actingAs($trainee)->postJson("/lessons/{$this->lesson->id}/assistant", ['question' => 'What is AI?']);
    }

    public function test_the_plans_daily_limit_is_learned_from_groq(): void
    {
        $quota = app(GroqQuota::class);
        $this->assertNull($quota->planDaily());

        $this->groq(perDay: 1000);
        $this->ask($this->trainee())->assertOk();

        $this->assertSame(1000, $quota->planDaily());
        config(['services.groq.daily_limit' => '250']); // a setting wins over what Groq reports
        $this->assertSame(250, $quota->planDaily());
    }

    public function test_the_plan_is_shared_equally_by_trainees_who_can_use_it(): void
    {
        config(['services.groq.daily_limit' => '100']);
        $this->trainee();
        $this->trainee();
        $this->trainee();
        $this->trainee(['is_locked' => true]);         // locked: not counted
        $this->trainee()->delete();                     // deleted: not counted
        User::factory()->create(['role' => 'trainee']); // not enrolled: not counted
        User::factory()->create(['role' => 'admin']);

        $quota = app(GroqQuota::class);
        $this->assertSame(3, $quota->trainees());
        $this->assertSame(33, $quota->perTrainee()); // 100 / 3

        config(['services.groq.daily_limit' => '2']);
        $this->assertSame(1, $quota->perTrainee()); // never below one each
    }

    public function test_a_trainee_who_used_their_share_waits_until_tomorrow(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-22 10:00', 'Asia/Manila'));
        config(['services.groq.daily_limit' => '4']);
        $this->groq();
        $first = $this->trainee();
        $second = $this->trainee(); // 4 / 2 trainees = 2 each

        $this->ask($first)->assertOk();
        $this->ask($first)->assertOk();
        $this->ask($first)->assertStatus(429)
            ->assertJsonPath('message', "You have asked today's 2 questions. You can ask again tomorrow.");
        $this->ask($second)->assertOk(); // others keep their own share

        $this->travelTo(CarbonImmutable::parse('2026-12-23 00:05', 'Asia/Manila'));
        $this->ask($first)->assertOk();
        Http::assertSentCount(4);
    }

    public function test_when_the_plan_is_used_up_nothing_is_sent_until_a_request_frees_up(): void
    {
        $trainee = $this->trainee();
        $this->groq(perDay: 100, left: 0); // this answer used the plan's last request

        $this->ask($trainee)->assertOk();
        $this->ask($trainee)->assertStatus(429)
            ->assertJsonPath('message', 'The lesson assistant has used up its questions for now. Please try again in about 15 minutes.');
        Http::assertSentCount(1);

        // Groq frees one request every 24h / 100 = 14.4 minutes.
        $this->travel(15)->minutes();
        $this->ask($trainee)->assertOk();
        Http::assertSentCount(2);
    }

    public function test_a_groq_refusal_waits_as_long_as_groq_asks(): void
    {
        $trainee = $this->trainee();
        $this->groq(left: 0, status: 429, extraHeaders: ['retry-after' => '90']);

        $this->ask($trainee)->assertStatus(503);
        $this->ask($trainee)->assertStatus(429)
            ->assertJsonPath('message', 'The lesson assistant has used up its questions for now. Please try again in about 2 minutes.');
        $this->assertSame(1, AssistantUsage::count());
    }

    public function test_when_groq_is_busy_for_a_moment_trainees_are_told_how_long_to_wait(): void
    {
        // Too many questions this minute, but requests are left today: not "used up".
        $this->freezeTime();
        $trainee = $this->trainee();
        $this->groq(left: 50, status: 429, extraHeaders: ['retry-after' => '7']);

        $this->ask($trainee)->assertStatus(503);
        $this->ask($trainee)->assertStatus(429)
            ->assertJsonPath('message', 'The lesson assistant is busy right now. Please try again in about 7 seconds.');
        Http::assertSentCount(1); // nothing sent while Groq asked to wait
        $this->assertSame(0, app(GroqQuota::class)->secondsUntilFree());

        // Groq refused without answering, so the question is not taken from the trainee's share.
        $this->actingAs($trainee)->getJson('/assistant/allowance')
            ->assertJsonPath('used', 0)->assertJsonPath('busySeconds', 7);

        $this->travel(8)->seconds();
        $this->ask($trainee)->assertStatus(503);
        Http::assertSentCount(2);
    }

    public function test_after_their_share_a_trainee_may_ask_spare_questions_up_to_the_daily_maximum(): void
    {
        config(['services.chatbot.max_per_day' => 4]);
        $this->groq(perDay: 10, left: 8); // more than the reserve (25% of 10 = 3) is free
        $first = $this->trainee();
        $second = $this->trainee();
        $this->trainee();
        $this->trainee(); // 10 / 4 trainees = 2 each

        for ($i = 0; $i < 4; $i++) {
            $this->ask($first)->assertOk(); // 2 shared, then 2 spare
        }
        $this->ask($first)->assertStatus(429)
            ->assertJsonPath('message', "You have asked today's 4 questions. You can ask again tomorrow.");
        $this->ask($second)->assertOk();
    }

    public function test_the_reserve_is_kept_for_trainees_who_have_not_used_their_share(): void
    {
        $this->freezeTime();
        config(['services.chatbot.max_per_day' => 4]);
        $this->groq(perDay: 10, left: 3); // only the reserve (25% of 10 = 3) is free
        $first = $this->trainee();
        $second = $this->trainee();
        $this->trainee();
        $this->trainee(); // 10 / 4 trainees = 2 each

        $this->ask($first)->assertOk();
        $this->ask($first)->assertOk();
        $this->ask($first)->assertStatus(429)->assertJsonPath('message',
            "You have used your share of 2 questions today. The rest are kept for trainees who haven't asked yet. Please try again in about 3 hours.");
        $this->ask($second)->assertOk(); // still within their share

        $this->actingAs($first)->getJson('/assistant/allowance')
            ->assertJsonPath('left', 0)->assertJsonPath('maxPerDay', 4)->assertJsonPath('spareInSeconds', 8640);

        // Groq frees one request every 24h / 10 = 2.4 hours: then 4 are free, more than the reserve.
        $this->travel(8640)->seconds();
        $this->ask($first)->assertOk();
    }

    public function test_the_chat_shows_each_trainee_their_share_and_how_many_are_left(): void
    {
        config(['services.groq.daily_limit' => '100']);
        $this->groq();
        $trainee = $this->trainee();
        $this->trainee(); // 100 / 2 trainees = 50 each

        $this->actingAs($trainee)->getJson('/assistant/allowance')->assertOk()->assertExactJson([
            'perDay' => 50, 'maxPerDay' => 50, 'planPerDay' => 100, 'used' => 0, 'left' => 50, 'trainees' => 2,
            'waitSeconds' => 0, 'busySeconds' => 0, 'spareInSeconds' => 0,
        ]);

        for ($i = 0; $i < 6; $i++) {
            $this->ask($trainee)->assertOk(); // no limit per minute
        }

        $this->actingAs($trainee)->getJson('/assistant/allowance')->assertJsonPath('used', 6)->assertJsonPath('left', 44);
        Http::assertSentCount(6); // reading the allowance asks Groq nothing
    }

    public function test_the_chat_says_when_the_plan_is_used_up_or_not_known_yet(): void
    {
        $this->freezeTime();
        $trainee = $this->trainee();

        $this->actingAs($trainee)->getJson('/assistant/allowance')
            ->assertJsonPath('perDay', null)->assertJsonPath('left', null)->assertJsonPath('waitSeconds', 0);

        $this->groq(perDay: 100, left: 0);
        $this->ask($trainee)->assertOk();

        $this->actingAs($trainee)->getJson('/assistant/allowance')
            ->assertJsonPath('perDay', 100)->assertJsonPath('waitSeconds', 864); // 24h / 100
    }

    public function test_with_more_trainees_than_daily_questions_each_still_gets_one(): void
    {
        config(['services.groq.daily_limit' => '2']);
        $trainee = $this->trainee();
        $this->trainee();
        $this->trainee();

        // 2 / 3 rounds down to 0, so each trainee is offered one, while the plan lasts.
        $this->actingAs($trainee)->getJson('/assistant/allowance')
            ->assertJsonPath('perDay', 1)->assertJsonPath('planPerDay', 2)->assertJsonPath('trainees', 3);
    }

    public function test_only_trainees_can_read_an_allowance(): void
    {
        $this->getJson('/assistant/allowance')->assertUnauthorized();
        $this->actingAs(User::factory()->create(['role' => 'admin']))->getJson('/assistant/allowance')->assertForbidden();
    }

    public function test_the_admin_page_shows_the_plan_and_each_trainees_share(): void
    {
        config(['services.chatbot.max_per_day' => 30]);
        $this->groq(perDay: 100);
        $this->ask($this->trainee())->assertOk();
        $this->trainee();
        $this->trainee();
        $this->trainee();

        $this->actingAs(User::factory()->create(['role' => 'admin']))->get('/admin/ai-chatbot')
            ->assertInertia(fn (Assert $page) => $page
                ->where('chatbot.settings.dailyLimit', 100)
                ->where('chatbot.settings.trainees', 4)
                ->where('chatbot.settings.perTrainee', 25)
                ->where('chatbot.settings.maxPerDay', 30)
                ->where('chatbot.settings.reserve', 25));
    }
}
