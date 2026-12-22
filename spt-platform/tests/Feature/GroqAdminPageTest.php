<?php

namespace Tests\Feature;

use App\Models\AssistantUsage;
use App\Models\User;
use App\Services\AssistantUsageReport;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** The admin "AI chatbot" tab and dashboard card while Groq answers the chatbot. */
class GroqAdminPageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'services.chatbot.driver' => 'groq',
            'services.groq.model' => 'openai/gpt-oss-120b',
            'services.groq.tier' => 'free',
            'services.groq.daily_limit' => '1000',
            'services.groq.price_input' => '0.15',
            'services.groq.price_output' => '0.60',
            // Gemini's settings must not leak onto the Groq page.
            'services.gemini.model' => 'gemini-model',
            'services.gemini.daily_limit' => '20',
        ]);
    }

    private function admin(): User
    {
        return User::factory()->create(['role' => 'admin']);
    }

    private function usage(string $utc, int $in = 1000, string $model = 'openai/gpt-oss-120b'): void
    {
        AssistantUsage::create(['outcome' => 'answered', 'http_status' => 200, 'prompt_tokens' => $in, 'output_tokens' => 0, 'model' => $model])
            ->forceFill(['created_at' => CarbonImmutable::parse($utc, 'UTC')])->save();
    }

    public function test_only_questions_to_the_groq_model_in_use_are_counted(): void
    {
        $now = now()->toDateTimeString();
        $this->usage($now);
        $this->usage($now, model: 'gemini-3.5-flash-lite'); // asked while the team used Gemini
        $this->usage($now, model: 'openai/gpt-oss-20b');    // another Groq model, with limits of its own

        $this->actingAs($this->admin())->get('/admin/ai-chatbot')->assertInertia(fn (Assert $page) => $page
            ->where('chatbot.today.questions', 1)->where('chatbot.month.questions', 1)->where('chatbot.month.tokens', 1000));

        $this->actingAs($this->admin())->get('/admin/dashboard')->assertInertia(fn (Assert $page) => $page
            ->where('assistant.questions', 1));
    }

    public function test_the_page_names_groq_and_shows_its_settings(): void
    {
        $this->actingAs($this->admin())->get('/admin/ai-chatbot')->assertInertia(fn (Assert $page) => $page
            ->component('Admin/AiChatbot')
            ->where('chatbot.settings.provider', 'groq')
            ->where('chatbot.settings.name', 'Groq')
            ->where('chatbot.settings.company', 'Groq')
            ->where('chatbot.settings.envPrefix', 'GROQ')
            ->where('chatbot.settings.limitsAt', 'console.groq.com/docs/rate-limits')
            ->where('chatbot.settings.model', 'openai/gpt-oss-120b')
            ->where('chatbot.settings.dailyLimit', 1000)
            // Groq publishes no fixed daily reset time, so the page shows none.
            ->where('chatbot.resetsAt', null));

        $this->actingAs($this->admin())->get('/admin/dashboard')->assertInertia(fn (Assert $page) => $page
            ->where('assistant.tier', 'free')->where('assistant.dailyLimit', 1000));
    }

    public function test_free_groq_costs_nothing_but_estimates_groq_prices(): void
    {
        $this->usage(now()->toDateTimeString(), 1_000_000);

        $this->actingAs($this->admin())->get('/admin/ai-chatbot')->assertInertia(fn (Assert $page) => $page
            ->where('chatbot.month.cost', 0)->where('chatbot.month.costIfPaid', 0.15)); // 1M x $0.15
    }

    public function test_days_are_philippine_days(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-22 08:30:00', 'UTC')); // 4:30 PM, Dec 22 in Manila
        $this->usage('2026-12-22 01:00:00'); // 9:00 AM Dec 22 in Manila (still Dec 21 in Pacific time)
        $this->usage('2026-12-21 15:00:00'); // 11:00 PM Dec 21 in Manila

        $report = app(AssistantUsageReport::class)->full();

        $this->assertSame(1, $report['today']['questions']);
        $this->assertSame('Dec 22', $report['days'][13]['label']);
        $this->assertSame(1, $report['days'][13]['questions']);
        $this->assertSame(1, $report['days'][12]['questions']);
    }
}
