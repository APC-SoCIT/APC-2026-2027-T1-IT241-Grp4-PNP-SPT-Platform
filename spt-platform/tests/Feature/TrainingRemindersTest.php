<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\Enrollment;
use App\Models\ExamAttempt;
use App\Models\Lesson;
use App\Models\LessonProgress;
use App\Models\Module;
use App\Models\User;
use App\Notifications\TrainingReminder;
use App\Services\TrainingReminders;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;
use ZipArchive;

class TrainingRemindersTest extends TestCase
{
    use RefreshDatabase;

    private Course $course;
    private Module $m1;
    private Module $m2;

    protected function setUp(): void
    {
        parent::setUp();
        $this->course = Course::create(['activity_code' => 'R1', 'title' => 'Reminder course', 'is_published' => true]);
        $this->m1 = Module::create(['course_id' => $this->course->id, 'title' => 'Module One', 'order' => 1]);
        $this->m2 = Module::create(['course_id' => $this->course->id, 'title' => 'Module Two', 'order' => 2]);
        foreach ([$this->m1, $this->m1, $this->m2] as $i => $module) {
            Lesson::create(['course_id' => $this->course->id, 'module_id' => $module->id, 'title' => "Lesson {$i}", 'content' => [], 'order' => $i + 1]);
        }
    }

    /** Pass the quiz of these lessons of a module (all of them by default). */
    private function passLessons(User $user, Module $module, ?int $count = null): void
    {
        foreach ($module->lessons()->take($count ?? PHP_INT_MAX)->get() as $lesson) {
            LessonProgress::create(['user_id' => $user->id, 'lesson_id' => $lesson->id, 'quiz_score' => 1, 'quiz_passed' => true, 'completed_at' => now()]);
        }
    }

    private function user(string $role = 'trainee', array $attrs = []): User
    {
        return User::factory()->create(['role' => $role, 'rank' => 'Patrolman/Patrolwoman (Pat)', 'unit_office' => 'Station 1', 'region' => 'NCRPO - National Capital Region Police Office', ...$attrs]);
    }

    private function enroll(User $user, string $status = 'enrolled', $createdAt = null): Enrollment
    {
        $e = Enrollment::create(['user_id' => $user->id, 'course_id' => $this->course->id, 'status' => $status]);
        if ($createdAt) {
            $e->forceFill(['created_at' => $createdAt])->save();
        }

        return $e;
    }

    public function test_list_covers_unfinished_and_reset_trainees_with_modules_not_done(): void
    {
        $partway = $this->user('trainee', ['first_name' => 'Ana', 'last_name' => 'Aquino']);
        $this->enroll($partway);
        $this->passLessons($partway, $this->m1);

        $reset = $this->user('trainee', ['first_name' => 'Ben', 'last_name' => 'Bautista']);
        $this->enroll($reset);
        ExamAttempt::create(['user_id' => $reset->id, 'course_id' => $this->course->id, 'score' => 0, 'passed' => false, 'answers' => [], 'reset_at' => now()]);

        $this->enroll($this->user(), 'completed');            // finished: not listed
        $this->enroll($this->user('trainee', ['is_locked' => true])); // locked: not listed

        $rows = app(TrainingReminders::class)->rows();
        $this->assertCount(2, $rows);
        $this->assertSame('Ana Aquino', $rows[0]['name']);
        $this->assertSame(['Module Two'], collect($rows[0]['modules_not_done'])->pluck('title')->all());
        $this->assertSame(1, $rows[0]['modules_done']);
        $this->assertSame('Course reset', $rows[1]['status']);

        // Module filter: only trainees who haven't done Module One.
        $this->assertSame(['Ben Bautista'], app(TrainingReminders::class)->rows(['module_id' => $this->m1->id])->pluck('name')->all());
        $this->assertCount(1, app(TrainingReminders::class)->rows(['status' => 'Course reset']));
    }

    public function test_a_module_is_done_once_every_lesson_quiz_in_it_is_passed(): void
    {
        $trainee = $this->user('trainee', ['first_name' => 'Ana', 'last_name' => 'Aquino']);
        $this->enroll($trainee);

        // One of Module One's two lessons: not done yet.
        $this->passLessons($trainee, $this->m1, 1);
        $row = app(TrainingReminders::class)->rows()->first();
        $this->assertSame(0, $row['modules_done']);
        $this->assertSame(['Module One', 'Module Two'], collect($row['modules_not_done'])->pluck('title')->all());

        // Through the real quiz, as trainees do it: the second lesson finishes Module One.
        $last = $this->m1->lessons()->get()->last();
        $this->actingAs($trainee)->post("/lessons/{$last->id}/quiz", ['answers' => []])->assertOk();
        $row = app(TrainingReminders::class)->rows()->first();
        $this->assertSame(1, $row['modules_done']);
        $this->assertSame(['Module Two'], collect($row['modules_not_done'])->pluck('title')->all());
    }

    public function test_automatic_reminders_go_out_weekly(): void
    {
        Notification::fake();
        $old = $this->user();
        $this->enroll($old, createdAt: now()->subDays(8));
        $new = $this->user();
        $this->enroll($new, createdAt: now()->subDays(2));

        $this->artisan('training:send-reminders')->assertSuccessful();
        Notification::assertSentTo($old, TrainingReminder::class);
        Notification::assertNotSentTo($new, TrainingReminder::class);

        // Not again within the week.
        Notification::fake();
        $this->travel(6)->days();
        $this->artisan('training:send-reminders');
        Notification::assertNotSentTo($old, TrainingReminder::class);
        Notification::assertSentTo($new, TrainingReminder::class);

        // A week after the last one: again.
        Notification::fake();
        $this->travel(2)->days();
        $this->artisan('training:send-reminders');
        Notification::assertSentTo($old, TrainingReminder::class);
    }

    public function test_reminder_is_sent_by_email_and_in_the_app(): void
    {
        $trainee = $this->user();
        $this->enroll($trainee, createdAt: now()->subDays(8));

        app(TrainingReminders::class)->sendDue();

        $note = $trainee->notifications()->first();
        $this->assertStringContainsString('Reminder course', $note->data['message']);
        $this->assertSame(['mail', 'database'], (new TrainingReminder([]))->via($trainee));
    }

    public function test_supervisors_send_reminders_manually_once_a_day(): void
    {
        Notification::fake();
        $supervisor = $this->user('supervisor');
        $trainee = $this->user();
        $e = $this->enroll($trainee);

        $this->actingAs($supervisor)->get('/supervisor/reminders')->assertOk()
            ->assertInertia(fn ($page) => $page->component('Supervisor/Reminders/Index')->has('rows', 1));

        $this->actingAs($supervisor)->post('/supervisor/reminders/send', ['enrollment_ids' => [$e->id]])
            ->assertSessionHas('status', 'reminders-sent:1:0');
        Notification::assertSentToTimes($trainee, TrainingReminder::class, 1);

        // Again the same day: skipped.
        $this->actingAs($supervisor)->post('/supervisor/reminders/send', ['enrollment_ids' => [$e->id]])
            ->assertSessionHas('status', 'reminders-sent:0:1');
        Notification::assertSentToTimes($trainee, TrainingReminder::class, 1);

        // Trainees can't use it.
        $this->actingAs($trainee)->get('/supervisor/reminders')->assertForbidden();
    }

    public function test_exports_follow_the_filters(): void
    {
        $supervisor = $this->user('supervisor');
        $a = $this->user('trainee', ['first_name' => 'Ana', 'last_name' => 'Aquino']);
        $this->enroll($a);
        $this->passLessons($a, $this->m1);
        $b = $this->user('trainee', ['first_name' => 'Ben', 'last_name' => 'Bautista']);
        $this->enroll($b);

        $response = $this->actingAs($supervisor)->get("/supervisor/reminders/export/excel?module_id={$this->m1->id}")->assertOk();
        $this->assertStringContainsString('.xlsx', $response->headers->get('content-disposition'));

        $zip = new ZipArchive;
        $zip->open($response->getFile()->getPathname());
        $sheet = $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();
        $this->assertStringContainsString('Ben Bautista', $sheet);
        $this->assertStringNotContainsString('Ana Aquino', $sheet);
        $this->assertStringContainsString($b->email, $sheet);

        $pdf = $this->actingAs($supervisor)->get('/supervisor/reminders/export/pdf?q=ana')->assertOk();
        $this->assertSame('application/pdf', $pdf->headers->get('content-type'));
    }
}
