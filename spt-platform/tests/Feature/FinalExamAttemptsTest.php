<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\Enrollment;
use App\Models\ExamAttempt;
use App\Models\ExamQuestion;
use App\Models\ExamSetting;
use App\Models\Lesson;
use App\Models\LessonProgress;
use App\Models\Module;
use App\Models\ModuleCompletion;
use App\Models\User;
use App\Services\TrainingStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class FinalExamAttemptsTest extends TestCase
{
    use RefreshDatabase;

    private Course $course;
    private Lesson $lesson;
    private Module $module;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake();

        $this->course = Course::create(['activity_code' => 'FX', 'title' => 'Exam course', 'is_published' => true]);
        $this->module = Module::create(['course_id' => $this->course->id, 'title' => 'Module 1']);
        $this->lesson = Lesson::create(['course_id' => $this->course->id, 'module_id' => $this->module->id, 'title' => 'Lesson 1', 'content' => []]);

        foreach (range(1, 10) as $i) {
            ExamQuestion::create([
                'course_id' => $this->course->id, 'type' => 'multiple_choice', 'question' => "Question {$i}",
                'answer_data' => ['choices' => ['A', 'B'], 'correct_choice' => 'A'],
            ]);
        }
        ExamSetting::create(['course_id' => $this->course->id, 'question_count' => 5, 'time_limit_minutes' => 60, 'pass_threshold_percent' => 80]);
    }

    private function user(string $role = 'trainee'): User
    {
        return User::factory()->create(['role' => $role, 'rank' => 'Patrolman/Patrolwoman (Pat)', 'unit_office' => 'Station 1', 'region' => 'NCRPO - National Capital Region Police Office']);
    }

    private function readyTrainee(): User
    {
        $user = $this->user();
        Enrollment::create(['user_id' => $user->id, 'course_id' => $this->course->id, 'status' => 'enrolled']);
        $this->passLesson($user);

        return $user;
    }

    private function passLesson(User $user): void
    {
        LessonProgress::create(['user_id' => $user->id, 'lesson_id' => $this->lesson->id, 'quiz_score' => 1, 'quiz_passed' => true, 'completed_at' => now()]);
        ModuleCompletion::create(['user_id' => $user->id, 'module_id' => $this->module->id, 'completed_at' => now()]);
    }

    /** Open the exam and return the drawn question ids. */
    private function openExam(User $user): array
    {
        $ids = [];
        $this->actingAs($user)->get("/exams/{$this->course->id}")->assertOk()
            ->assertInertia(function ($page) use (&$ids) {
                $ids = collect($page->toArray()['props']['questions'])->pluck('id')->all();
            });

        return $ids;
    }

    private function takeExam(User $user, bool $pass)
    {
        $ids = $this->openExam($user);

        return $this->actingAs($user)->post("/exams/{$this->course->id}", [
            'answers' => collect($ids)->mapWithKeys(fn ($id) => [$id => $pass ? 'A' : 'B'])->all(),
        ]);
    }

    public function test_each_exam_draws_the_set_number_of_questions_and_keeps_them_on_reload(): void
    {
        $user = $this->readyTrainee();

        $first = $this->openExam($user);
        $this->assertCount(5, $first);
        $this->assertSame($first, $this->openExam($user), 'Reloading must show the same questions.');

        $this->actingAs($user)->post("/exams/{$this->course->id}", ['answers' => collect($first)->mapWithKeys(fn ($id) => [$id => 'B'])->all()])
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('attempt.total', 5)->where('attempt.attempt_number', 1)->where('attempt.attempts_left', 2));

        $attempt = ExamAttempt::firstOrFail();
        $this->assertSame(5, $attempt->total_questions);
        $this->assertEqualsCanonicalizing($first, $attempt->question_ids);
        $this->assertNull(Enrollment::first()->exam_question_ids, 'The draw is cleared after submitting.');

        // Over several draws, attempts get different questions or a different order.
        $draws = collect(range(1, 8))->map(function () use ($user) {
            Enrollment::query()->update(['exam_question_ids' => null]);

            return implode(',', $this->openExam($user));
        });
        $this->assertGreaterThan(1, $draws->unique()->count());
    }

    public function test_answers_for_questions_not_drawn_are_ignored(): void
    {
        $user = $this->readyTrainee();
        $drawn = $this->openExam($user);
        $all = ExamQuestion::pluck('id');

        $this->actingAs($user)->post("/exams/{$this->course->id}", ['answers' => $all->mapWithKeys(fn ($id) => [$id => 'A'])->all()])
            ->assertInertia(fn ($page) => $page->where('attempt.score', 5)->where('attempt.total', 5));
    }

    public function test_the_exam_locks_once_passed(): void
    {
        $user = $this->readyTrainee();
        $this->takeExam($user, pass: true)->assertOk()->assertInertia(fn ($page) => $page->where('attempt.passed', true));

        // Opening it again (say, reloading the result page, which keeps the
        // exam's address) shows the result; submitting again is refused.
        $this->actingAs($user)->get("/exams/{$this->course->id}")
            ->assertRedirect(route('exams.result', ExamAttempt::firstOrFail()));
        $this->actingAs($user)->post("/exams/{$this->course->id}", ['answers' => [1 => 'A']])->assertForbidden();
        $this->assertSame(1, ExamAttempt::count());
    }

    public function test_three_fails_reset_the_course_then_give_three_new_attempts(): void
    {
        $user = $this->readyTrainee();

        $this->takeExam($user, pass: false)->assertInertia(fn ($page) => $page->where('attempt.attempts_left', 2));
        $this->takeExam($user, pass: false)->assertInertia(fn ($page) => $page->where('attempt.attempts_left', 1));
        $this->openExam($user);
        $this->actingAs($user)->get("/exams/{$this->course->id}")
            ->assertInertia(fn ($page) => $page->where('attempt_number', 3)->where('max_attempts', 3));
        $this->takeExam($user, pass: false)->assertInertia(fn ($page) => $page->where('attempt.course_reset', true));

        // All three kept as history, marked as reset; lesson and module progress cleared.
        $this->assertSame(3, ExamAttempt::whereNotNull('reset_at')->count());
        $this->assertSame(0, LessonProgress::where('user_id', $user->id)->count());
        $this->assertSame(0, ModuleCompletion::where('user_id', $user->id)->count());

        // Exam closed until the course is redone: opening it shows the reset
        // result again, and submitting is refused.
        $this->actingAs($user)->get("/exams/{$this->course->id}")
            ->assertRedirect(route('exams.result', ExamAttempt::latest('id')->firstOrFail()));
        $this->actingAs($user)->post("/exams/{$this->course->id}", ['answers' => [1 => 'A']])->assertForbidden();

        // Supervisors see the reset.
        $supervisor = $this->user('supervisor');
        $row = app(TrainingStatus::class)->rows($user)->first();
        $this->assertSame(TrainingStatus::COURSE_RESET, $row['status']);
        $this->actingAs($supervisor)->get("/supervisor/trainees/{$user->id}")
            ->assertInertia(fn ($page) => $page->where('examAttempts.0.reset', true)->where('examAttempts.2.reset', true));

        // Redo the course: 3 fresh attempts.
        $this->passLesson($user);
        $this->actingAs($user)->get("/exams/{$this->course->id}")->assertOk()
            ->assertInertia(fn ($page) => $page->where('attempt_number', 1));
        $this->actingAs($user)->get('/courses')
            ->assertInertia(fn ($page) => $page->where('courses.0.exam_attempts_left', 3));
    }

    public function test_attempts_from_before_the_limit_existed_do_not_count(): void
    {
        $user = $this->readyTrainee();
        foreach (range(1, 4) as $i) {
            $old = ExamAttempt::create(['user_id' => $user->id, 'course_id' => $this->course->id, 'score' => 0, 'passed' => false, 'answers' => []]);
            $old->forceFill(['created_at' => now()->subDays(5)])->save();
        }
        // What the migration does for existing enrollments.
        Enrollment::query()->update(['exam_attempts_since' => now()->subDay()]);

        $this->actingAs($user)->get("/exams/{$this->course->id}")->assertOk()
            ->assertInertia(fn ($page) => $page->where('attempt_number', 1));
    }

    public function test_admins_cannot_draw_more_than_the_bank_minus_five(): void
    {
        $admin = $this->user('admin');
        $url = "/admin/courses/{$this->course->id}/exam-settings";
        $base = ['time_limit_minutes' => 60, 'pass_threshold_percent' => 80];

        // Bank of 10: 6 per exam needs 11.
        $this->actingAs($admin)->put($url, [...$base, 'question_count' => 6])->assertSessionHasErrors('question_count');
        $this->actingAs($admin)->put($url, [...$base, 'question_count' => 5])->assertSessionHasNoErrors();
        $this->assertSame(5, ExamSetting::first()->question_count);

        // Empty: whole bank.
        $this->actingAs($admin)->put($url, [...$base, 'question_count' => null])->assertSessionHasNoErrors();
        $this->assertNull(ExamSetting::first()->question_count);

        // Adding or deleting questions no longer overwrites the setting.
        $this->actingAs($admin)->put($url, [...$base, 'question_count' => 5]);
        ExamQuestion::first()->delete();
        $this->actingAs($admin)->delete('/admin/exam-questions/'.ExamQuestion::first()->id);
        $this->assertSame(5, ExamSetting::first()->question_count);
    }

    public function test_a_bank_smaller_than_the_setting_uses_every_question(): void
    {
        ExamSetting::query()->update(['question_count' => 50]);
        $user = $this->readyTrainee();

        $this->assertCount(10, $this->openExam($user));
    }
}
