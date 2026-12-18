<?php

namespace App\Http\Controllers\Supervisor;

use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Models\LessonProgress;
use App\Models\User;
use App\Services\TrainingStatus;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Monitor Trainees: the supervisor's view of every trainee's course status
 * (Not submitted / Submitted / Course reset / Archived), built from saved records only.
 */
class MonitoringController extends Controller
{
    public function __construct(private TrainingStatus $status) {}

    public function index(): Response
    {
        // No supervisor-to-trainee assignment exists yet, so this shows all
        // trainees. If assignments are added, scope TrainingStatus::rows().
        $rows = $this->status->rows();

        return Inertia::render('Supervisor/Trainees/Index', [
            'rows' => $rows,
            'stats' => $this->status->summary($rows),
            'courses' => Course::orderBy('title')->get(['id', 'title']),
        ]);
    }

    public function show(User $student): Response
    {
        abort_unless($student->role === 'trainee', 404);

        $student->load(['certificates.course', 'examAttempts.course']);

        $courses = $this->status->rows($student)
            ->where('status', '!=', TrainingStatus::NOT_ENROLLED)->values();

        return Inertia::render('Supervisor/Trainees/Show', [
            'student' => $student->only('id', 'first_name', 'last_name', 'rank', 'email', 'unit_office', 'region', 'is_locked'),
            'courses' => $courses,
            'quizScores' => $this->lessonQuizScores($student, $courses->pluck('course_id')->filter()->all()),
            'certificates' => $student->certificates->sortByDesc('issued_at')->values()->map(fn ($c) => [
                'course_title' => $c->course->title,
                'serial_id' => $c->serial_id,
                'issued_at' => $c->issued_at->format('Y-m-d'),
                'archived' => $c->archived_at !== null,
            ]),
            'examAttempts' => $student->examAttempts->sortByDesc('created_at')->values()->map(fn ($a) => [
                'id' => $a->id,
                'course_title' => $a->course->title,
                'score' => $a->score,
                'total' => $a->total_questions,
                'percent' => $a->percent(),
                'passed' => $a->passed,
                'date' => $a->created_at->format('Y-m-d'),
                'archived' => $a->archived_at !== null,
                'reset' => $a->reset_at !== null,
            ]),
        ]);
    }

    /** After a major course change: everyone redoes the course and takes the new final exam. */
    public function archive(Request $request, Course $course): RedirectResponse
    {
        $archived = $this->status->archiveCourse($course, $request->user());

        return back()->with('status', "course-results-archived:{$archived}");
    }

    /**
     * The trainee's latest lesson quiz score for every lesson of their courses,
     * grouped course > module > lesson in the order a trainee takes them.
     * Only the latest try is stored, and archiving a course clears it.
     */
    private function lessonQuizScores(User $student, array $courseIds): array
    {
        if ($courseIds === []) {
            return [];
        }

        $courses = Course::whereIn('id', $courseIds)
            ->with(['modules', 'lessons' => fn ($q) => $q->withCount('quizQuestions')])
            ->get()
            ->sortBy(fn ($c) => array_search($c->id, $courseIds))
            ->values();

        $progress = LessonProgress::where('user_id', $student->id)
            ->whereIn('lesson_id', $courses->flatMap->lessons->pluck('id'))
            ->get()
            ->keyBy('lesson_id');

        return $courses->map(function (Course $course) use ($progress) {
            $lessonsByModule = $course->lessonsInLearningOrder()->groupBy('module_id');

            $modules = $course->modules
                ->sortBy([['order', 'asc'], ['id', 'asc']])
                ->values()
                ->map(fn ($module) => [
                    'id' => $module->id,
                    'title' => $module->title,
                    'lessons' => ($lessonsByModule[$module->id] ?? collect())->map(function ($lesson) use ($progress) {
                        $p = $progress->get($lesson->id);
                        $total = $lesson->quiz_questions_count;

                        return [
                            'id' => $lesson->id,
                            'title' => $lesson->title,
                            'taken' => $p !== null,
                            'score' => $p?->quiz_score,
                            'total' => $total,
                            'percent' => $p && $total > 0 ? (int) round(($p->quiz_score / $total) * 100) : null,
                            'passed' => (bool) $p?->quiz_passed,
                            'date' => $p?->updated_at?->format('Y-m-d'),
                        ];
                    })->values(),
                ])
                ->filter(fn ($m) => $m['lessons']->isNotEmpty())
                ->values();

            return [
                'course_id' => $course->id,
                'course_title' => $course->title,
                'modules' => $modules,
            ];
        })->all();
    }
}
