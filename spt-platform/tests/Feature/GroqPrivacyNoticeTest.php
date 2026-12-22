<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The Privacy Notice names Groq as the company that receives lesson assistant questions. */
class GroqPrivacyNoticeTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_privacy_notice_names_groq_when_the_assistant_is_on(): void
    {
        config(['legal.ai_assistant' => true]);

        $this->get('/privacy')->assertOk()->assertInertia(fn ($page) => $page
            ->component('Legal/Privacy')
            ->where('aiAssistant', true)
            ->where('processors.ai_assistant', fn ($provider) => str_starts_with($provider, 'Groq, Inc.')));
    }
}
