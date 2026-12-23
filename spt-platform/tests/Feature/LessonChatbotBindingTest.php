<?php

namespace Tests\Feature;

use App\Contracts\LessonChatbot;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\Module;
use App\Models\User;
use App\Services\GeminiLessonAssistant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LessonChatbotBindingTest extends TestCase
{
    use RefreshDatabase;

    public function test_gemini_is_the_default_provider(): void
    {
        $this->assertInstanceOf(GeminiLessonAssistant::class, app(LessonChatbot::class));
    }

    public function test_an_unknown_driver_fails_loudly(): void
    {
        config(['services.chatbot.driver' => 'nope']);

        $this->expectException(\InvalidArgumentException::class);
        app(LessonChatbot::class);
    }

    public function test_the_lesson_endpoint_uses_whatever_provider_is_bound(): void
    {
        $course = Course::create(['activity_code' => 'C1', 'title' => 'Course', 'is_published' => true]);
        $module = Module::create(['course_id' => $course->id, 'title' => 'One', 'order' => 1]);
        $lesson = Lesson::create([
            'course_id' => $course->id, 'module_id' => $module->id, 'title' => 'What is AI', 'order' => 1,
            'content' => [['type' => 'paragraph', 'text' => 'OPEN-TEXT']],
        ]);
        $trainee = User::factory()->create(['role' => 'trainee']);
        Enrollment::create(['user_id' => $trainee->id, 'course_id' => $course->id, 'status' => 'enrolled']);

        $this->app->bind(LessonChatbot::class, fn () => new class implements LessonChatbot
        {
            public function ask(string $lessons, string $question, array $history = []): ?array
            {
                return ['covered' => true, 'has_other' => false, 'answer' => 'From a fake provider.',
                    'language' => 'en', 'sources' => ['What is AI']];
            }
        });

        $this->actingAs($trainee)
            ->postJson("/lessons/{$lesson->id}/assistant", ['question' => 'What is AI?'])
            ->assertOk()
            ->assertExactJson(['answer' => 'From a fake provider.', 'sources' => ['What is AI']]);
    }
}
