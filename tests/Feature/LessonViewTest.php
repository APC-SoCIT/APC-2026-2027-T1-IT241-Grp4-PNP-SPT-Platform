<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\LessonProgress;
use App\Models\Module;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LessonViewTest extends TestCase
{
    use RefreshDatabase;

    public function test_lesson_page_shows_the_module_position_not_its_database_id(): void
    {
        // A module in another course first, so database IDs and positions differ.
        $other = Course::create(['activity_code' => 'C0', 'title' => 'Other course']);
        Module::create(['course_id' => $other->id, 'title' => 'Unrelated', 'order' => 1]);

        $course = Course::create(['activity_code' => 'C1', 'title' => 'Course One', 'is_published' => true]);
        Module::create(['course_id' => $course->id, 'title' => 'Intro', 'order' => 1]);
        $second = Module::create(['course_id' => $course->id, 'title' => 'Deep dive', 'order' => 2]);
        $lesson = Lesson::create(['course_id' => $course->id, 'module_id' => $second->id, 'title' => 'Lesson 1', 'content' => [], 'order' => 1]);

        $trainee = User::factory()->create([
            'rank' => 'Patrolman/Patrolwoman (Pat)', 'role' => 'trainee',
            'unit_office' => 'Station 1', 'region' => 'NCRPO - National Capital Region Police Office',
        ]);
        Enrollment::create(['user_id' => $trainee->id, 'course_id' => $course->id, 'status' => 'enrolled']);

        $this->assertNotSame(2, $second->id);

        $this->actingAs($trainee)->get("/lessons/{$lesson->id}")->assertOk()
            ->assertInertia(fn ($page) => $page->component('Lessons/Show')
                ->where('module.number', 2)
                ->where('module.count', 2)
                ->where('course.title', 'Course One'));
    }

    /** A course with two modules of two lessons each, and an enrolled trainee. */
    private function twoModuleCourse(): array
    {
        $course = Course::create(['activity_code' => 'C2', 'title' => 'Course Two', 'is_published' => true]);
        $one = Module::create(['course_id' => $course->id, 'title' => 'Module one', 'order' => 1]);
        $two = Module::create(['course_id' => $course->id, 'title' => 'Module two', 'order' => 2]);

        // Lesson order restarts in every module, as in the admin editor.
        $lessons = [
            'a1' => Lesson::create(['course_id' => $course->id, 'module_id' => $one->id, 'title' => 'A1', 'content' => [], 'order' => 1]),
            'a2' => Lesson::create(['course_id' => $course->id, 'module_id' => $one->id, 'title' => 'A2', 'content' => [], 'order' => 2]),
            'b1' => Lesson::create(['course_id' => $course->id, 'module_id' => $two->id, 'title' => 'B1', 'content' => [], 'order' => 1]),
            'b2' => Lesson::create(['course_id' => $course->id, 'module_id' => $two->id, 'title' => 'B2', 'content' => [], 'order' => 2]),
        ];

        $trainee = User::factory()->create([
            'rank' => 'Patrolman/Patrolwoman (Pat)', 'role' => 'trainee',
            'unit_office' => 'Station 1', 'region' => 'NCRPO - National Capital Region Police Office',
        ]);
        Enrollment::create(['user_id' => $trainee->id, 'course_id' => $course->id, 'status' => 'enrolled']);

        return [$trainee, $lessons];
    }

    private function pass(User $trainee, Lesson ...$lessons): void
    {
        foreach ($lessons as $lesson) {
            LessonProgress::create(['user_id' => $trainee->id, 'lesson_id' => $lesson->id, 'quiz_passed' => true, 'quiz_score' => 1]);
        }
    }

    public function test_next_module_stays_locked_until_every_lesson_of_the_earlier_module_is_passed(): void
    {
        [$trainee, $l] = $this->twoModuleCourse();
        $this->pass($trainee, $l['a1']);

        $this->actingAs($trainee)->get("/lessons/{$l['b1']->id}")->assertForbidden();

        $this->actingAs($trainee)->get("/lessons/{$l['a2']->id}")->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('modules.0.unlocked', true)
                ->where('modules.1.unlocked', false)
                ->where('modules.1.lessons', [])
                ->where('nextUnlocked', false)
                ->where('nextModule', 2));
    }

    public function test_finished_modules_can_be_revisited_and_the_next_module_opens(): void
    {
        [$trainee, $l] = $this->twoModuleCourse();
        $this->pass($trainee, $l['a1'], $l['a2']);

        // Module 2 is open, and so is a finished lesson back in module 1.
        $this->actingAs($trainee)->get("/lessons/{$l['b1']->id}")->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('modules.0.completed', true)
                ->where('modules.1.unlocked', true)
                ->where('modules.1.openLessonId', $l['b1']->id)
                ->where('previousLesson', $l['a2']->id)
                ->where('previousModule', 1));

        $this->actingAs($trainee)->get("/lessons/{$l['a2']->id}")->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('nextLesson', $l['b1']->id)
                ->where('nextUnlocked', true)
                ->where('nextModule', 2));
    }

    public function test_lessons_inside_a_module_still_unlock_one_at_a_time(): void
    {
        [$trainee, $l] = $this->twoModuleCourse();
        $this->pass($trainee, $l['a1'], $l['a2']);

        $this->actingAs($trainee)->get("/lessons/{$l['b2']->id}")->assertForbidden();
    }

    public function test_course_resume_target_follows_module_order(): void
    {
        [$trainee, $l] = $this->twoModuleCourse();
        $this->pass($trainee, $l['a1'], $l['a2']);

        // Ordering by lesson "order" alone would pick A1/B1 ties; the resume
        // target must be the first unpassed lesson of the earliest module.
        $this->actingAs($trainee)->get('/courses')->assertOk()
            ->assertInertia(fn ($page) => $page->where('courses.0.launch_lesson_id', $l['b1']->id));
    }
}
