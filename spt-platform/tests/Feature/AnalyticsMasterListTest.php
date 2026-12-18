<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\Enrollment;
use App\Models\ExamAttempt;
use App\Models\Lesson;
use App\Models\LessonProgress;
use App\Models\LessonQuizQuestion;
use App\Models\Module;
use App\Models\User;
use App\Services\TraineeMasterList;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use ZipArchive;

class AnalyticsMasterListTest extends TestCase
{
    use RefreshDatabase;

    private Course $course;
    private Module $module;
    private Lesson $l1;
    private Lesson $l2;
    private User $ana;
    private User $ben;

    protected function setUp(): void
    {
        parent::setUp();
        $this->course = Course::create(['activity_code' => 'M1', 'title' => 'Master course', 'is_published' => true]);
        $this->module = Module::create(['course_id' => $this->course->id, 'title' => 'Module A', 'order' => 1]);
        $this->l1 = Lesson::create(['course_id' => $this->course->id, 'module_id' => $this->module->id, 'order' => 1, 'title' => 'Lesson One', 'content' => []]);
        $this->l2 = Lesson::create(['course_id' => $this->course->id, 'module_id' => $this->module->id, 'order' => 2, 'title' => 'Lesson Two', 'content' => []]);
        foreach ([$this->l1, $this->l1, $this->l2] as $i => $lesson) {
            LessonQuizQuestion::create(['lesson_id' => $lesson->id, 'question' => "Q{$i}", 'choices' => ['A', 'B'], 'correct_choice' => 'A']);
        }

        $this->ana = $this->trainee('Ana', 'Aquino', 'PRO 3 - Central Luzon');
        $this->ben = $this->trainee('Ben', 'Bautista', 'NCRPO - National Capital Region Police Office');
        foreach ([$this->ana, $this->ben] as $u) {
            Enrollment::create(['user_id' => $u->id, 'course_id' => $this->course->id, 'status' => 'enrolled']);
        }

        // Ana: passed lesson 1 (2/2), failed lesson 2 (0/1); 3 failed exams before a reset, then 1 current pass.
        LessonProgress::create(['user_id' => $this->ana->id, 'lesson_id' => $this->l1->id, 'quiz_score' => 2, 'quiz_passed' => true, 'completed_at' => now()]);
        LessonProgress::create(['user_id' => $this->ana->id, 'lesson_id' => $this->l2->id, 'quiz_score' => 0, 'quiz_passed' => false]);
        foreach (range(1, 3) as $i) {
            ExamAttempt::create(['user_id' => $this->ana->id, 'course_id' => $this->course->id, 'score' => 1, 'total_questions' => 5, 'passed' => false, 'answers' => [], 'reset_at' => now()]);
        }
        ExamAttempt::create(['user_id' => $this->ana->id, 'course_id' => $this->course->id, 'score' => 5, 'total_questions' => 5, 'passed' => true, 'answers' => []]);
        // Ben: nothing taken.
    }

    private function trainee(string $first, string $last, string $region): User
    {
        return User::factory()->create(['role' => 'trainee', 'first_name' => $first, 'last_name' => $last, 'rank' => 'Patrolman/Patrolwoman (Pat)', 'unit_office' => 'Station 1', 'region' => $region]);
    }

    private function rows(array $filters = [])
    {
        return app(TraineeMasterList::class)->rows($filters);
    }

    public function test_one_row_per_trainee_per_quiz_and_exam_including_not_taken(): void
    {
        $rows = $this->rows();
        // 2 trainees x (2 lesson quizzes + 1 final exam)
        $this->assertCount(6, $rows);

        $ana = $rows->where('trainee_id', $this->ana->id)->values();
        $this->assertSame(['Lesson One', 'Lesson Two', null], $ana->pluck('lesson_title')->all());
        $this->assertSame([TraineeMasterList::PASSED, TraineeMasterList::FAILED, TraineeMasterList::PASSED], $ana->pluck('result')->all());
        $this->assertSame(100, $ana[0]['percent']);
        $this->assertSame('1 of 3', $ana[2]['attempts_label'], 'Only the attempt after the reset counts.');

        $ben = $rows->where('trainee_id', $this->ben->id);
        $this->assertSame([TraineeMasterList::NOT_TAKEN], $ben->pluck('result')->unique()->values()->all());
    }

    public function test_filters(): void
    {
        $this->assertSame(['Ana Aquino', 'Ben Bautista'], $this->rows(['lesson_id' => $this->l2->id])->pluck('name')->all());
        $this->assertCount(4, $this->rows(['module_id' => $this->module->id]), 'Module filter shows lesson quizzes only.');
        $this->assertCount(2, $this->rows(['type' => 'exam']));
        $this->assertSame(['Ben Bautista'], $this->rows(['type' => 'exam', 'result' => 'not_taken'])->pluck('name')->all());
        $this->assertSame(['Lesson Two'], $this->rows(['result' => 'failed'])->pluck('lesson_title')->all());
        $this->assertCount(3, $this->rows(['region' => 'PRO 3 - Central Luzon']));
        $this->assertCount(3, $this->rows(['q' => 'bautista']));
    }

    public function test_all_attempts_brings_in_course_reset_history(): void
    {
        $exams = $this->rows(['type' => 'exam', 'all_attempts' => true])->where('trainee_id', $this->ana->id)->values();
        $this->assertCount(4, $exams);
        $this->assertSame(['Course reset', 'Course reset', 'Course reset', null], $exams->pluck('badge')->all());
    }

    public function test_page_pagination_and_exports(): void
    {
        $supervisor = User::factory()->create(['role' => 'supervisor']);

        $this->actingAs($supervisor)->get('/supervisor/analytics/master-list?type=exam')->assertOk()
            ->assertInertia(fn ($page) => $page->component('Supervisor/AnalyticsMasterList')
                ->where('summary.total', 2)->where('summary.passed', 1)->where('summary.notTaken', 1)->has('rows', 2));

        $xlsx = $this->actingAs($supervisor)->get("/supervisor/analytics/master-list/export/excel?lesson_id={$this->l1->id}")->assertOk();
        $zip = new ZipArchive;
        $zip->open($xlsx->getFile()->getPathname());
        $sheet = $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();
        $this->assertStringContainsString('Lesson One', $sheet);
        $this->assertStringNotContainsString('Lesson Two', $sheet);

        $pdf = $this->actingAs($supervisor)->get('/supervisor/analytics/master-list/export/pdf?all_attempts=1')->assertOk();
        $this->assertSame('application/pdf', $pdf->headers->get('content-type'));

        $this->actingAs($this->ana)->get('/supervisor/analytics/master-list')->assertForbidden();
    }

    public function test_overview_counts_current_attempts_and_filters_by_region(): void
    {
        $supervisor = User::factory()->create(['role' => 'supervisor']);

        // 4 attempts saved, 3 from before a course reset: only the current pass counts.
        $this->actingAs($supervisor)->get('/supervisor/analytics')->assertOk()
            ->assertInertia(fn ($page) => $page->where('stats.examAttempts', 1)->where('stats.avgPassRate', 100)
                ->where('coursePerformance.0.attempts', 1));

        $this->actingAs($supervisor)->get('/supervisor/analytics?region='.urlencode('NCRPO - National Capital Region Police Office'))
            ->assertInertia(fn ($page) => $page->where('stats.traineeAccounts', 1)->where('stats.examAttempts', 0)
                ->where('stats.avgPassRate', null)->where('filters.region', 'NCRPO - National Capital Region Police Office'));
    }
}
