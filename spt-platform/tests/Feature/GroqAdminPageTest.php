<?php

namespace Tests\Feature;

use App\Models\AssistantUsage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** The admin "AI chatbot" tab and dashboard card name Groq and count only its model. */
class GroqAdminPageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'services.groq.model' => 'openai/gpt-oss-120b',
            'services.groq.tier' => 'free',
            'services.groq.daily_limit' => '1000',
        ]);
    }

    private function admin(): User
    {
        return User::factory()->create(['role' => 'admin']);
    }

    private function usage(string $model = 'openai/gpt-oss-120b'): void
    {
        AssistantUsage::create(['outcome' => 'answered', 'http_status' => 200, 'prompt_tokens' => 1000, 'output_tokens' => 0, 'model' => $model]);
    }

    public function test_the_page_names_groq_and_shows_its_settings(): void
    {
        $this->actingAs($this->admin())->get('/admin/ai-chatbot')->assertInertia(fn (Assert $page) => $page
            ->component('Admin/AiChatbot')
            ->where('chatbot.settings.tier', 'free')
            ->where('chatbot.settings.model', 'openai/gpt-oss-120b')
            ->where('chatbot.settings.dailyLimit', 1000));

        $this->actingAs($this->admin())->get('/admin/dashboard')->assertInertia(fn (Assert $page) => $page
            ->where('assistant.tier', 'free')->where('assistant.dailyLimit', 1000));
    }

    public function test_only_questions_to_the_groq_model_in_use_are_counted(): void
    {
        $this->usage();
        $this->usage('an-older-model');       // asked before this branch switched to Groq
        $this->usage('openai/gpt-oss-20b');    // another Groq model, with limits of its own

        $this->actingAs($this->admin())->get('/admin/ai-chatbot')->assertInertia(fn (Assert $page) => $page
            ->where('chatbot.today.questions', 1)->where('chatbot.month.questions', 1)->where('chatbot.month.tokens', 1000));

        $this->actingAs($this->admin())->get('/admin/dashboard')->assertInertia(fn (Assert $page) => $page
            ->where('assistant.questions', 1));
    }
}
