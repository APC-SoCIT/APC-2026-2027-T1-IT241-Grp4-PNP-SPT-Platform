<?php

namespace App\Services;

use App\Models\Course;
use App\Models\Enrollment;
use App\Models\ExamAttempt;
use App\Models\Lesson;
use App\Models\LessonProgress;
use App\Models\Module;
use Illuminate\Support\Collection;

/**
 * Analytics > Trainee master list: every trainee's lesson quiz and final exam
 * results in one list, one row per trainee per quiz or exam. Enrolled
 * trainees who haven't taken one yet get a "Not taken" row, so filtering to a
 * lesson shows everyone who still owes it.
 *
 * Final exams show each trainee's current attempt (with "2 of 3" attempts
 * used) by default; all_attempts lists every attempt, including those from
 * before a course reset or archived by a supervisor, with that as a badge.
 *
 * Filters: course_id, module_id, lesson_id, type (quiz|exam),
 * result (passed|failed|not_taken), region, q (name, station or email),
 * all_attempts.
 */
class TraineeMasterList
{
    public const PASSED = 'Passed';
    public const FAILED = 'Failed';
    public const NOT_TAKEN = 'Not taken';

    public function rows(array $filters = []): Collection
    {
        $lessonFilter = isset($filters['lesson_id']) ? Lesson::find($filters['lesson_id']) : null;
        $moduleFilter = isset($filters['module_id']) ? Module::find($filters['module_id']) : null;
        $courseId = $filters['course_id'] ?? $lessonFilter?->course_id ?? $moduleFilter?->course_id;
        $type = $filters['type'] ?? null;
        // A module or lesson filter is about lesson quizzes only.
        $withQuizzes = $type !== 'exam';
        $withExams = $type !== 'quiz' && ! $lessonFilter && ! $moduleFilter;
        if ((isset($filters['lesson_id']) && ! $lessonFilter) || (isset($filters['module_id']) && ! $moduleFilter)) {
            return collect();
        }

        $region = $filters['region'] ?? null;
        $q = mb_strtolower(trim($filters['q'] ?? ''));

        $enrollments = Enrollment::query()
            ->where('status', '!=', 'dropped')
            ->when($courseId, fn ($query) => $query->where('course_id', $courseId))
            ->whereHas('user', fn ($u) => $u->where('role', 'trainee')->when($region, fn ($u) => $u->where('region', $region)))
            ->with(['user:id,first_name,last_name,rank,unit_office,region,email', 'course:id,title'])
            ->get()
            ->filter(fn ($e) => $q === '' || str_contains(mb_strtolower($e->user->name.' '.$e->user->unit_office.' '.$e->user->email), $q))
            ->values();

        if ($enrollments->isEmpty()) {
            return collect();
        }

        $courseIds = $enrollments->pluck('course_id')->unique();
        $userIds = $enrollments->pluck('user_id')->unique();
        $rows = collect();

        if ($withQuizzes) {
            $rows = $rows->concat($this->quizRows($enrollments, $courseIds, $userIds, $moduleFilter, $lessonFilter));
        }
        if ($withExams) {
            $rows = $rows->concat($this->examRows($enrollments, $courseIds, $userIds, ! empty($filters['all_attempts'])));
        }

        $result = match ($filters['result'] ?? null) {
            'passed' => self::PASSED,
            'failed' => self::FAILED,
            'not_taken' => self::NOT_TAKEN,
            default => null,
        };

        return $rows
            ->when($result, fn ($r) => $r->where('result', $result))
            ->sortBy([
                ['last_name', 'asc'], ['name', 'asc'], ['course_title', 'asc'],
                ['sequence', 'asc'], ['sort_date', 'asc'],
            ])
            ->map(fn ($r) => collect($r)->except(['last_name', 'sequence', 'sort_date'])->all())
            ->values();
    }

    private function base(Enrollment $e): array
    {
        $u = $e->user;

        return [
            'trainee_id' => $u->id,
            'name' => $u->name,
            'last_name' => $u->last_name,
            'rank' => $u->rank,
            'unit_office' => $u->unit_office,
            'region' => $u->region,
            'email' => $u->email,
            'course_id' => $e->course_id,
            'course_title' => $e->course?->title,
        ];
    }

    private function quizRows(Collection $enrollments, Collection $courseIds, Collection $userIds, ?Module $module, ?Lesson $lesson): Collection
    {
        $modules = Module::whereIn('course_id', $courseIds)->orderBy('order')->orderBy('id')->get(['id', 'course_id', 'title']);
        $moduleRank = $modules->values()->mapWithKeys(fn ($m, $i) => [$m->id => $i]);

        $lessons = Lesson::whereIn('course_id', $courseIds)
            ->when($module, fn ($query) => $query->where('module_id', $module->id))
            ->when($lesson, fn ($query) => $query->whereKey($lesson->id))
            ->withCount('quizQuestions')
            ->get(['id', 'course_id', 'module_id', 'title', 'order'])
            // Learning order: module order, then lesson order (lessons without a module last).
            ->sortBy(fn ($l) => [$moduleRank[$l->module_id] ?? PHP_INT_MAX, $l->order ?? PHP_INT_MAX, $l->id])
            ->values();
        $lessonsByCourse = $lessons->groupBy('course_id');
        $moduleTitles = $modules->pluck('title', 'id');

        $progress = LessonProgress::whereIn('user_id', $userIds)
            ->whereIn('lesson_id', $lessons->pluck('id'))
            ->get(['user_id', 'lesson_id', 'quiz_score', 'quiz_passed', 'updated_at'])
            ->keyBy(fn ($p) => $p->user_id.'-'.$p->lesson_id);

        return $enrollments->flatMap(function (Enrollment $e) use ($lessonsByCourse, $moduleTitles, $progress) {
            return $lessonsByCourse->get($e->course_id, collect())->values()->map(function ($l, $i) use ($e, $moduleTitles, $progress) {
                $p = $progress->get($e->user_id.'-'.$l->id);
                $total = $l->quiz_questions_count;

                return [
                    ...$this->base($e),
                    'key' => "q-{$e->user_id}-{$l->id}",
                    'type' => 'quiz',
                    'type_label' => 'Lesson quiz',
                    'module_title' => $moduleTitles[$l->module_id] ?? null,
                    'lesson_title' => $l->title,
                    'score' => $p && $total > 0 ? $p->quiz_score : null,
                    'total' => $p && $total > 0 ? $total : null,
                    'percent' => $p && $total > 0 ? (int) min(100, round($p->quiz_score / $total * 100)) : null,
                    'result' => $p === null ? self::NOT_TAKEN : ($p->quiz_passed ? self::PASSED : self::FAILED),
                    'date' => $p?->updated_at?->format('Y-m-d'),
                    'attempts_label' => null,
                    'badge' => $p && $total === 0 ? 'No quiz (reviewed)' : null,
                    'sequence' => $i,
                    'sort_date' => $p?->updated_at?->timestamp ?? 0,
                ];
            });
        });
    }

    private function examRows(Collection $enrollments, Collection $courseIds, Collection $userIds, bool $allAttempts): Collection
    {
        $attempts = ExamAttempt::whereIn('user_id', $userIds)->whereIn('course_id', $courseIds)
            ->with('course:id')
            ->orderBy('created_at')->orderBy('id')
            ->get()
            ->groupBy(fn ($a) => $a->user_id.'-'.$a->course_id);

        return $enrollments->flatMap(function (Enrollment $e) use ($attempts, $allAttempts) {
            $all = $attempts->get($e->user_id.'-'.$e->course_id, collect());
            $current = $all->whereNull('archived_at')->whereNull('reset_at');
            // Attempts toward the 3-attempt limit (FinalExamAttempts): current ones since the limit started.
            $counted = $current->filter(fn ($a) => ! $e->exam_attempts_since || $a->created_at >= $e->exam_attempts_since);
            $attemptsLabel = $counted->count().' of '.FinalExamAttempts::MAX_ATTEMPTS;

            $row = fn (?ExamAttempt $a, ?string $badge, ?string $label) => [
                ...$this->base($e),
                'key' => 'e-'.$e->user_id.'-'.$e->course_id.'-'.($a?->id ?? 'none'),
                'type' => 'exam',
                'type_label' => 'Final exam',
                'module_title' => null,
                'lesson_title' => null,
                'score' => $a?->score,
                'total' => $a ? $a->questionCount() : null,
                'percent' => $a ? $a->percent() : null,
                'result' => $a === null ? self::NOT_TAKEN : ($a->passed ? self::PASSED : self::FAILED),
                'date' => $a?->created_at?->format('Y-m-d'),
                'attempts_label' => $label,
                'badge' => $badge,
                'sequence' => PHP_INT_MAX,
                'sort_date' => $a?->created_at?->timestamp ?? PHP_INT_MAX,
            ];

            $badgeFor = fn (ExamAttempt $a) => $a->archived_at ? 'Archived' : ($a->reset_at ? 'Course reset' : null);

            if ($allAttempts) {
                if ($all->isEmpty()) {
                    return [$row(null, null, $attemptsLabel)];
                }

                return $all->map(fn ($a) => $row($a, $badgeFor($a), $badgeFor($a) ? null : $attemptsLabel))->values();
            }

            $latest = $current->last();
            if ($latest) {
                return [$row($latest, null, $attemptsLabel)];
            }

            // Not taken since the last reset or archive: say why, if that's the case.
            $previous = $all->last();

            return [$row(null, $previous ? $badgeFor($previous) : null, $attemptsLabel)];
        });
    }

    /** "Course: X · Lesson: Y · ..." for the PDF header. */
    public function describe(array $filters): string
    {
        return collect([
            isset($filters['course_id']) ? 'Course: '.Course::find($filters['course_id'])?->title : null,
            isset($filters['module_id']) ? 'Module: '.Module::find($filters['module_id'])?->title : null,
            isset($filters['lesson_id']) ? 'Lesson: '.Lesson::find($filters['lesson_id'])?->title : null,
            match ($filters['type'] ?? null) { 'quiz' => 'Lesson quizzes only', 'exam' => 'Final exams only', default => null },
            match ($filters['result'] ?? null) { 'passed' => 'Passed', 'failed' => 'Failed', 'not_taken' => 'Not taken', default => null },
            isset($filters['region']) ? 'Region: '.$filters['region'] : null,
            isset($filters['q']) ? 'Search: "'.$filters['q'].'"' : null,
            ! empty($filters['all_attempts']) ? 'All final exam attempts' : null,
        ])->filter()->join(' · ');
    }
}
