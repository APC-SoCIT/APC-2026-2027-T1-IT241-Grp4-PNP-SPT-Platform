<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AiChatbotTabTest extends TestCase
{
    use RefreshDatabase;

    public function test_admins_see_the_chatbot_page_with_no_activity_yet(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->get('/admin/ai-chatbot')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Admin/AiChatbot')->where('chatbot.today.questions', 0)->where('chatbot.month.questions', 0));
    }

    public function test_only_admins_can_open_it(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'supervisor']))->get('/admin/ai-chatbot')->assertForbidden();
        $this->actingAs(User::factory()->create(['role' => 'trainee']))->get('/admin/ai-chatbot')->assertForbidden();
    }

    public function test_guests_are_sent_to_login(): void
    {
        $this->get('/admin/ai-chatbot')->assertRedirect('/login');
    }
}
