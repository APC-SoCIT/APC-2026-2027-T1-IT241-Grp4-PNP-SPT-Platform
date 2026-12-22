<?php

namespace Tests\Feature;

use App\Models\AssistantUsage;
use App\Models\User;
use App\Services\AssistantUsageReport;
use App\Services\GroqLessonAssistant;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AssistantUsageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // The page counts only the model in use.
        config(['services.groq.model' => 'm']);
    }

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
        config(['services.groq.tier' => 'paid', 'services.groq.daily_limit' => '100',
            'services.groq.price_input' => '0.10', 'services.groq.price_output' => '0.40']);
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
        config(['services.groq.tier' => 'free', 'services.groq.price_input' => '0.10', 'services.groq.price_output' => '0.40']);
        $this->usage('answered', 1_000_000, 0);

        $this->actingAs($this->admin())->get('/admin/ai-chatbot')->assertInertia(fn (Assert $page) => $page
            ->where('chatbot.month.cost', 0)->where('chatbot.month.costIfPaid', 0.1));
    }

    public function test_missing_settings_do_not_break_the_page(): void
    {
        config(['services.groq.tier' => null, 'services.groq.daily_limit' => null,
            'services.groq.price_input' => null, 'services.groq.price_output' => null]);

        $this->actingAs($this->admin())->get('/admin/ai-chatbot')->assertInertia(fn (Assert $page) => $page
            ->where('chatbot.settings.tier', 'free')->where('chatbot.settings.dailyLimit', null)->where('chatbot.month.costIfPaid', null));
    }

    public function test_days_are_philippine_days(): void
    {
        $now = CarbonImmutable::parse('2026-12-16 10:00:00', 'Asia/Manila');
        // Stored in UTC, as the app stores created_at.
        $this->usage(at: $now->subHours(2)->utc());   // 8:00 AM, today
        $this->usage(at: $now->subHours(11)->utc());  // 11:00 PM yesterday

        $report = AssistantUsageReport::at($now)->full();

        $this->assertSame(1, $report['today']['questions']);
        $this->assertSame(1, $report['days'][12]['questions']); // yesterday
        $this->assertSame(1, $report['days'][13]['questions']); // today
    }

    public function test_the_page_uses_the_philippine_day_when_built_by_the_container(): void
    {
        // 2026-12-16 23:00 UTC is 7:00 AM on Dec 17 in Manila, so Dec 17 is "today"; a row at
        // 15:00 UTC Dec 16 (11:00 PM Dec 16 in Manila) belongs to yesterday even though it is "today" in UTC.
        $this->travelTo(CarbonImmutable::parse('2026-12-16 23:00:00', 'UTC'));
        $this->usage(at: CarbonImmutable::parse('2026-12-16 15:00:00', 'UTC'));

        $report = app(AssistantUsageReport::class)->full();

        $this->assertSame(0, $report['today']['questions']);
        $this->assertSame('Dec 17', $report['days'][13]['label']);
    }

    public function test_every_groq_call_is_recorded_with_tokens_and_no_text(): void
    {
        config(['services.groq.key' => 'k', 'services.groq.base_url' => 'https://api.groq.test/openai/v1']);
        Http::fake(['*' => Http::sequence()->push([
            'choices' => [['message' => ['content' => json_encode([
                'covered' => true, 'has_other' => false, 'answer' => 'SECRET-ANSWER', 'language' => 'en', 'sources' => ['T'],
            ])], 'finish_reason' => 'stop']],
            'usage' => ['prompt_tokens' => 900, 'completion_tokens' => 50, 'total_tokens' => 950],
        ])->pushStatus(429)]);

        app(GroqLessonAssistant::class)->ask('lessons', 'SECRET-QUESTION');

        $row = AssistantUsage::sole();
        $this->assertSame([900, 50, 'answered'], [$row->prompt_tokens, $row->output_tokens, $row->outcome]);
        $this->assertStringNotContainsString('SECRET', json_encode($row->getAttributes()));

        app(GroqLessonAssistant::class)->ask('lessons', 'q');
        $this->assertSame(['failed', 429], [AssistantUsage::latest('id')->first()->outcome, AssistantUsage::latest('id')->first()->http_status]);
    }
}
