<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\Module;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Tests\TestCase;

class LessonAssistantTest extends TestCase
{
    use RefreshDatabase;

    private User $trainee;

    private Lesson $open;

    private Lesson $locked;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.groq.key' => 'test-key', 'services.groq.base_url' => 'https://api.groq.com/openai/v1']);
        Http::preventStrayRequests();
        Sleep::fake(); // the pause before a retry

        $course = Course::create(['activity_code' => 'C1', 'title' => 'Course', 'is_published' => true]);
        $one = Module::create(['course_id' => $course->id, 'title' => 'One', 'order' => 1]);
        $two = Module::create(['course_id' => $course->id, 'title' => 'Two', 'order' => 2]);
        $make = fn (Module $module, string $title, string $text) => Lesson::create([
            'course_id' => $course->id, 'module_id' => $module->id, 'title' => $title, 'order' => 1,
            'content' => [['type' => 'paragraph', 'text' => $text]],
        ]);
        $this->open = $make($one, 'What is AI', 'OPEN-TEXT');
        $this->locked = $make($two, 'Later lesson', 'LOCKED-TEXT');

        $this->trainee = User::factory()->create([
            'rank' => 'Patrolman/Patrolwoman (Pat)', 'role' => 'trainee',
            'unit_office' => 'Station 1', 'region' => 'NCRPO - National Capital Region Police Office',
        ]);
        Enrollment::create(['user_id' => $this->trainee->id, 'course_id' => $course->id, 'status' => 'enrolled']);
    }

    private function groq(array $reply): void
    {
        $reply += ['covered' => true, 'has_other' => false, 'answer' => 'An answer.', 'language' => 'en', 'sources' => ['What is AI']];
        Http::fake(['api.groq.com/*' => Http::response(
            ['choices' => [['message' => ['role' => 'assistant', 'content' => json_encode($reply)], 'finish_reason' => 'stop']]],
        )]);
    }

    private function ask(string $question = 'What is AI?', ?Lesson $lesson = null)
    {
        return $this->actingAs($this->trainee)
            ->postJson('/lessons/'.($lesson ?? $this->open)->id.'/assistant', ['question' => $question]);
    }

    public function test_answers_with_sources_and_sends_only_unlocked_lessons(): void
    {
        $this->groq([]);

        $this->ask()->assertOk()->assertExactJson(['answer' => 'An answer.', 'sources' => ['What is AI']]);

        Http::assertSent(function ($request) {
            $system = $request['messages'][0]['content'];

            return str_contains($system, 'OPEN-TEXT') && ! str_contains($system, 'LOCKED-TEXT')
                && $request->hasHeader('Authorization', 'Bearer test-key');
        });
    }

    public function test_off_topic_replies_are_replaced_with_the_fixed_line(): void
    {
        $this->groq(['covered' => false, 'answer' => 'Here is your Subic itinerary', 'sources' => []]);

        $this->ask('Plan a trip')->assertOk()
            ->assertJsonPath('answer', 'I can only help with the lessons you have unlocked in this course.');
    }

    public function test_an_answer_without_a_real_source_is_rejected(): void
    {
        $this->groq(['sources' => ['Later lesson']]);

        $this->ask()->assertOk()
            ->assertJsonPath('answer', 'I can only help with the lessons you have unlocked in this course.');
    }

    public function test_a_source_copied_with_extra_words_still_counts(): void
    {
        $this->groq(['sources' => ['### what is  AI (the trainee is reading this one)']]);

        $this->ask()->assertOk()->assertExactJson(['answer' => 'An answer.', 'sources' => ['What is AI']]);
    }

    public function test_partly_covered_questions_get_one_answer_and_one_notice(): void
    {
        $this->groq(['has_other' => true]);

        $answer = $this->ask('What is AI and plan a trip')->assertOk()->json('answer');

        $this->assertSame(1, substr_count($answer, 'An answer.'));
        $this->assertStringContainsString('outside your lessons', $answer);
    }

    public function test_locked_lessons_and_unenrolled_trainees_are_refused(): void
    {
        $this->ask(lesson: $this->locked)->assertForbidden();

        Enrollment::query()->delete();
        $this->ask()->assertForbidden();
    }

    public function test_personal_details_are_not_sent_to_groq(): void
    {
        $this->ask('My email is juan@pnp.gov.ph')->assertOk();

        Http::assertNothingSent();
    }

    public function test_groq_failure_returns_unavailable(): void
    {
        Http::fake(['*' => Http::response([], 500)]);

        $this->ask()->assertStatus(503);
    }

    public function test_questions_are_rate_limited(): void
    {
        // No limit per minute, only a daily one (App\Services\GroqQuota).
        config(['services.chatbot.max_per_day' => 3]);
        $this->groq([]);

        for ($i = 0; $i < 3; $i++) {
            $this->ask()->assertOk();
        }

        $this->ask()->assertStatus(429)->assertJsonPath('message', "You have asked today's 3 questions. You can ask again tomorrow.");
    }
}
