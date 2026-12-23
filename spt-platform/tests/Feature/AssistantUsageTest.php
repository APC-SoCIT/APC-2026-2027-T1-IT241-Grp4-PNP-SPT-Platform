<?php

namespace Tests\Feature;

use App\Models\AssistantUsage;
use App\Models\User;
use App\Services\AssistantUsageReport;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AssistantUsageTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['role' => 'admin']);
    }

    private function usage(string $outcome = 'answered', int $in = 1000, int $out = 100, ?int $status = 200, $at = null): AssistantUsage
    {
        $row = AssistantUsage::create(['outcome' => $outcome, 'http_status' => $status, 'prompt_tokens' => $in, 'output_tokens' => $out, 'model' => 'm']);
        if ($at) {
            $row->forceFill(['created_at' => $at])->save();
        }

        return $row;
    }

    public function test_only_admins_can_open_the_page(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'supervisor']))->get('/admin/ai-chatbot')->assertForbidden();
        $this->actingAs(User::factory()->create(['role' => 'trainee']))->get('/admin/ai-chatbot')->assertForbidden();
        $this->actingAs($this->admin())->get('/admin/ai-chatbot')->assertOk();
    }

    public function test_page_and_dashboard_show_counts_tier_and_cost(): void
    {
        config(['services.gemini.tier' => 'paid', 'services.gemini.daily_limit' => '100',
            'services.gemini.price_input' => '0.10', 'services.gemini.price_output' => '0.40']);
        $this->usage('answered', 1_000_000, 500_000);
        $this->usage('rejected', 0, 0);
        $this->usage('failed', 0, 0, 429);

        $this->actingAs($this->admin())->get('/admin/ai-chatbot')->assertInertia(fn (Assert $page) => $page
            ->component('Admin/AiChatbot')
            ->where('chatbot.settings.tier', 'paid')
            ->where('chatbot.today.questions', 3)
            ->where('chatbot.month.rejected', 1)
            ->where('chatbot.month.limitHits', 1)
            ->where('chatbot.month.cost', 0.3)); // 1M x $0.10 + 0.5M x $0.40

        $this->actingAs($this->admin())->get('/admin/dashboard')->assertInertia(fn (Assert $page) => $page
            ->where('assistant.questions', 3)->where('assistant.dailyLimit', 100));
    }

    public function test_free_tier_costs_nothing_but_still_estimates_paid_prices(): void
    {
        config(['services.gemini.tier' => 'free', 'services.gemini.price_input' => '0.10', 'services.gemini.price_output' => '0.40']);
        $this->usage('answered', 1_000_000, 0);

        $this->actingAs($this->admin())->get('/admin/ai-chatbot')->assertInertia(fn (Assert $page) => $page
            ->where('chatbot.month.cost', 0)->where('chatbot.month.costIfPaid', 0.1));
    }

    public function test_missing_settings_do_not_break_the_page(): void
    {
        config(['services.gemini.tier' => null, 'services.gemini.daily_limit' => null,
            'services.gemini.price_input' => null, 'services.gemini.price_output' => null]);

        $this->actingAs($this->admin())->get('/admin/ai-chatbot')->assertInertia(fn (Assert $page) => $page
            ->where('chatbot.settings.tier', 'free')->where('chatbot.settings.dailyLimit', null)->where('chatbot.month.costIfPaid', null));
    }

    public function test_days_follow_the_pacific_day_google_uses_for_quota(): void
    {
        $now = CarbonImmutable::parse('2026-12-16 10:00:00', 'America/Los_Angeles');
        $this->usage(at: $now->subHours(2));   // 8:00 PST, today
        $this->usage(at: $now->subHours(11));  // 23:00 PST yesterday

        $report = AssistantUsageReport::at($now)->full();

        $this->assertSame(1, $report['today']['questions']);
        $this->assertSame(1, $report['days'][12]['questions']); // yesterday
        $this->assertSame(1, $report['days'][13]['questions']); // today
    }

    public function test_the_page_uses_the_pacific_day_when_built_by_the_container(): void
    {
        // 2026-12-16 23:00 UTC is 15:00 on Dec 16 in Pacific, so Dec 16 is "today"; a row at
        // 07:00 UTC Dec 16 (23:00 PST Dec 15) belongs to yesterday even though it is "today" in UTC.
        $this->travelTo(CarbonImmutable::parse('2026-12-16 23:00:00', 'UTC'));
        $this->usage(at: CarbonImmutable::parse('2026-12-16 07:00:00', 'UTC'));

        $report = app(AssistantUsageReport::class)->full();

        $this->assertSame(0, $report['today']['questions']);
        $this->assertSame('Dec 16', $report['days'][13]['label']);
        $this->assertSame('4:00 PM', $report['resetsAt']);
    }

    public function test_every_gemini_call_is_recorded_with_tokens_and_no_text(): void
    {
        config(['services.gemini.key' => 'k']);
        Http::fake(['*' => Http::sequence()->push([
            'candidates' => [['content' => ['parts' => [['text' => json_encode([
                'covered' => true, 'has_other' => false, 'answer' => 'SECRET-ANSWER', 'language' => 'en', 'sources' => ['T'],
            ])]]]]],
            'usageMetadata' => ['promptTokenCount' => 900, 'candidatesTokenCount' => 40, 'thoughtsTokenCount' => 10],
        ])->pushStatus(429)]);

        app(\App\Services\GeminiLessonAssistant::class)->ask('lessons', 'SECRET-QUESTION');

        $row = AssistantUsage::sole();
        $this->assertSame([900, 50, 'answered'], [$row->prompt_tokens, $row->output_tokens, $row->outcome]);
        $this->assertStringNotContainsString('SECRET', json_encode($row->getAttributes()));

        try {
            app(\App\Services\GeminiLessonAssistant::class)->ask('lessons', 'q');
            $this->fail('A Gemini rate limit should be reported as busy.');
        } catch (\App\Exceptions\ChatbotBusyException) {
            // Expected: the controller turns this into a "wait a minute" message.
        }
        $this->assertSame(['failed', 429], [AssistantUsage::latest('id')->first()->outcome, AssistantUsage::latest('id')->first()->http_status]);
    }
}
