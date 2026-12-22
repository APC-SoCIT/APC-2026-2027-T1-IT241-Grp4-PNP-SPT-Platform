<?php

namespace App\Services;

use App\Models\Enrollment;
use App\Models\ExamAttempt;
use App\Models\Lesson;
use App\Models\LessonProgress;
use App\Models\Module;
use App\Notifications\TrainingReminder;
use Illuminate\Support\Collection;

/**
 * Reminders for trainees who haven't finished a course: enrolled, final exam
 * not passed yet. That includes trainees redoing a course after a course reset
 * (3 failed final exams) or after a supervisor archived the results.
 *
 * - The platform reminds each of them once a week (sendDue(), run daily by
 *   the scheduler), counting from the last reminder or from enrolling.
 * - Supervisors can send one now from the Reminders page.
 * - The same list exports to Excel and PDF, e.g. for an email blast.
 */
class TrainingReminders
{
    public const STATUS_IN_PROGRESS = 'In progress';
    public const STATUS_COURSE_RESET = 'Course reset';

    /** Days between automatic reminders. */
    public const EVERY_DAYS = 7;

    /** A supervisor's manual reminder skips trainees reminded this recently. */
    public const MANUAL_COOLDOWN_HOURS = 24;

    /**
     * One row per unfinished enrollment, optionally filtered:
     * course_id, module_id (that module not done yet), status, q (name, unit, email).
     */
    public function rows(array $filters = []): Collection
    {
        $enrollments = Enrollment::query()
            ->where('status', 'enrolled')
            ->whereHas('user', fn ($q) => $q->where('role', 'trainee')->where('is_locked', false))
            ->when($filters['course_id'] ?? null, fn ($q, $id) => $q->where('course_id', $id))
            ->with(['user:id,first_name,last_name,rank,unit_office,region,email', 'course:id,title'])
            ->get();

        if ($enrollments->isEmpty()) {
            return collect();
        }

        $courseIds = $enrollments->pluck('course_id')->unique();
        $userIds = $enrollments->pluck('user_id')->unique();

        $modules = Module::whereIn('course_id', $courseIds)
            ->orderBy('order')->orderBy('id')
            ->get(['id', 'course_id', 'title'])
            ->groupBy('course_id');

        // A module is done once every lesson quiz in it is passed: the rule that
        // unlocks the next module and the final exam. (Passing a quiz doesn't
        // write module_completions, so that table can't be used here.)
        $lessonIds = Lesson::whereIn('module_id', $modules->flatten()->pluck('id'))
            ->get(['id', 'module_id'])
            ->groupBy('module_id')
            ->map(fn ($lessons) => $lessons->pluck('id'));

        $passed = LessonProgress::whereIn('user_id', $userIds)
            ->whereIn('lesson_id', $lessonIds->flatten())
            ->where('quiz_passed', true)
            ->get(['user_id', 'lesson_id'])
            ->groupBy('user_id')
            ->map(fn ($p) => $p->pluck('lesson_id')->flip());

        // Latest current attempt per trainee and course, to spot course resets.
        $latest = ExamAttempt::whereIn('user_id', $userIds)->whereIn('course_id', $courseIds)
            ->whereNull('archived_at')
            ->orderBy('created_at')->orderBy('id')
            ->get(['user_id', 'course_id', 'passed', 'reset_at'])
            ->keyBy(fn ($a) => $a->user_id.'-'.$a->course_id);

        $rows = $enrollments->map(function (Enrollment $e) use ($modules, $lessonIds, $passed, $latest) {
            $attempt = $latest->get($e->user_id.'-'.$e->course_id);
            if ($attempt?->passed) {
                return null; // passed already; status not updated for some reason
            }

            $courseModules = $modules->get($e->course_id, collect());
            $passedIds = $passed->get($e->user_id, collect());
            $notDone = $courseModules
                ->reject(fn ($m) => $lessonIds->get($m->id, collect())->every(fn ($id) => $passedIds->has($id)))
                ->values();
            $user = $e->user;

            return [
                'enrollment_id' => $e->id,
                'trainee_id' => $user->id,
                'name' => $user->name,
                'last_name' => $user->last_name,
                'rank' => $user->rank,
                'unit_office' => $user->unit_office,
                'region' => $user->region,
                'email' => $user->email,
                'course_id' => $e->course_id,
                'course_title' => $e->course?->title,
                'status' => $attempt?->reset_at ? self::STATUS_COURSE_RESET : self::STATUS_IN_PROGRESS,
                'modules_total' => $courseModules->count(),
                'modules_done' => $courseModules->count() - $notDone->count(),
                'modules_not_done' => $notDone->map(fn ($m) => ['id' => $m->id, 'title' => $m->title])->all(),
                'enrolled_at' => $e->created_at?->format('Y-m-d'),
                'last_reminded_at' => $e->last_reminded_at?->format('Y-m-d'),
                'reminded_recently' => $e->last_reminded_at?->gt(now()->subHours(self::MANUAL_COOLDOWN_HOURS)) ?? false,
            ];
        })->filter();

        $moduleId = (int) ($filters['module_id'] ?? 0);
        $status = $filters['status'] ?? null;
        $q = mb_strtolower(trim($filters['q'] ?? ''));

        return $rows
            ->when($moduleId, fn ($r) => $r->filter(fn ($row) => collect($row['modules_not_done'])->contains('id', $moduleId)))
            ->when($status, fn ($r) => $r->where('status', $status))
            ->when($q !== '', fn ($r) => $r->filter(fn ($row) => str_contains(mb_strtolower($row['name'].' '.$row['unit_office'].' '.$row['email']), $q)))
            ->sortBy([['last_name', 'asc'], ['name', 'asc'], ['course_title', 'asc']])
            ->values();
    }

    /**
     * Send one reminder per trainee covering the given rows (their unfinished
     * courses), and record it on each enrollment. Returns trainees reminded.
     */
    public function send(Collection $rows): int
    {
        $byTrainee = $rows->groupBy('trainee_id');
        $users = \App\Models\User::whereIn('id', $byTrainee->keys())->get()->keyBy('id');

        foreach ($byTrainee as $traineeId => $traineeRows) {
            $user = $users->get($traineeId);
            if (! $user) {
                continue;
            }

            $user->notify(new TrainingReminder($traineeRows->map(fn ($r) => [
                'course_title' => $r['course_title'],
                'status' => $r['status'],
                'modules_done' => $r['modules_done'],
                'modules_total' => $r['modules_total'],
            ])->values()->all()));

            Enrollment::whereIn('id', $traineeRows->pluck('enrollment_id'))->update(['last_reminded_at' => now()]);
        }

        return $byTrainee->count();
    }

    /** Automatic weekly reminders: courses not reminded (or enrolled) in the last week. */
    public function sendDue(): int
    {
        $cutoff = now()->subDays(self::EVERY_DAYS);
        $dueIds = Enrollment::where('status', 'enrolled')
            ->where(fn ($q) => $q->where('last_reminded_at', '<=', $cutoff)
                ->orWhere(fn ($q) => $q->whereNull('last_reminded_at')->where('created_at', '<=', $cutoff)))
            ->pluck('id')
            ->flip();

        return $this->send($this->rows()->filter(fn ($r) => $dueIds->has($r['enrollment_id']))->values());
    }
}
