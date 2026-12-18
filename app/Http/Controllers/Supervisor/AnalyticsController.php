<?php

namespace App\Http\Controllers\Supervisor;

use App\Http\Controllers\Controller;
use App\Models\Certificate;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\ExamAttempt;
use App\Models\Lesson;
use App\Models\Module;
use App\Models\User;
use App\Services\TraineeMasterList;
use App\Support\SimpleXlsx;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Inertia\Inertia;

/**
 * Supervisor > Analytics, in two tabs:
 * - Overview: headline figures, completion by region and results by course,
 *   optionally narrowed to one course and/or region. Final exam figures count
 *   current attempts only (not archived, not from before a course reset).
 * - Trainee master list: every trainee's lesson quiz and final exam results
 *   in one filterable list, exportable to Excel and PDF.
 */
class AnalyticsController extends Controller
{
    /** Rows per page on the master list. Exports include every row. */
    private const PER_PAGE = 50;

    /** The PDF export stops here (large PDFs are slow); Excel has no limit. */
    private const PDF_MAX_ROWS = 1500;

    public function __construct(private TraineeMasterList $masterList) {}

    private function regionOptions(): array
    {
        return User::where('role', 'trainee')->whereNotNull('region')->where('region', '!=', '')
            ->distinct()->orderBy('region')->pluck('region')->all();
    }

    // ---------------------------------------------------------------- Overview

    public function index(Request $request)
    {
        $filters = array_filter($request->validate([
            'course_id' => 'nullable|integer',
            'region' => 'nullable|string|max:150',
        ]), fn ($v) => $v !== null && $v !== '');
        $courseId = $filters['course_id'] ?? null;
        $region = $filters['region'] ?? null;

        $trainee = fn ($q) => $q->where('role', 'trainee')->when($region, fn ($q) => $q->where('region', $region));

        // Percentages are null when there is nothing to divide by, so the page
        // can say "No data yet" instead of showing a measured-looking 0%.
        $traineeAccounts = User::where($trainee)->count();

        $enrollments = Enrollment::whereHas('user', $trainee)->when($courseId, fn ($q) => $q->where('course_id', $courseId));
        $enrolledTrainees = (clone $enrollments)->distinct()->count('user_id');
        $totalEnrollments = (clone $enrollments)->count();
        $completedEnrollments = (clone $enrollments)->where('status', 'completed')->count();
        $completionRate = $totalEnrollments > 0 ? (int) round(($completedEnrollments / $totalEnrollments) * 100) : null;

        // Current attempts only: archived ones and those before a course reset are history.
        $attempts = ExamAttempt::whereNull('archived_at')->whereNull('reset_at')
            ->whereHas('user', $trainee)
            ->when($courseId, fn ($q) => $q->where('course_id', $courseId));
        $totalAttempts = (clone $attempts)->count();
        $passedAttempts = (clone $attempts)->where('passed', true)->count();
        $avgPassRate = $totalAttempts > 0 ? (int) round(($passedAttempts / $totalAttempts) * 100) : null;

        $certificatesIssued = Certificate::whereHas('user', $trainee)
            ->when($courseId, fn ($q) => $q->where('course_id', $courseId))->count();

        // Course completion by region: each enrollment counts once.
        $regions = User::where($trainee)
            ->whereNotNull('region')
            ->with(['enrollments' => fn ($q) => $q->when($courseId, fn ($q) => $q->where('course_id', $courseId))])
            ->get()
            ->groupBy('region')
            ->map(function ($users, $regionName) {
                $total = $users->sum(fn ($u) => $u->enrollments->count());
                $completed = $users->sum(fn ($u) => $u->enrollments->where('status', 'completed')->count());

                return [
                    'region' => $regionName,
                    'completed' => $completed,
                    'total' => $total,
                    'percent' => $total > 0 ? (int) round(($completed / $total) * 100) : null,
                    'trainees' => $users->count(),
                ];
            })
            ->sortByDesc(fn ($r) => [$r['percent'] ?? -1, $r['total']])
            ->values();

        // Results by course: enrollments and current final exam attempts.
        $currentAttempts = (clone $attempts)->with('course')->get()->groupBy('course_id');
        $coursePerformance = Course::when($courseId, fn ($q) => $q->whereKey($courseId))
            ->withCount(['enrollments' => fn ($q) => $q->whereHas('user', $trainee)])
            ->orderBy('title')
            ->get()
            ->map(function ($course) use ($currentAttempts) {
                $forCourse = $currentAttempts->get($course->id, collect());
                $passed = $forCourse->where('passed', true)->count();

                return [
                    'title' => $course->title,
                    'enrollments_count' => $course->enrollments_count,
                    'attempts' => $forCourse->count(),
                    'passed' => $passed,
                    'pass_rate' => $forCourse->count() > 0 ? (int) round(($passed / $forCourse->count()) * 100) : null,
                    // Average grade in percent (raw scores differ by question count).
                    'avg_percent' => $forCourse->count() > 0 ? (int) round($forCourse->avg(fn ($a) => $a->percent())) : null,
                ];
            });

        return Inertia::render('Supervisor/Analytics', [
            'stats' => [
                'traineeAccounts' => $traineeAccounts,
                'enrolledTrainees' => $enrolledTrainees,
                'avgPassRate' => $avgPassRate,
                'examAttempts' => $totalAttempts,
                'examAttemptsPassed' => $passedAttempts,
                'completionRate' => $completionRate,
                'enrollments' => $totalEnrollments,
                'completedEnrollments' => $completedEnrollments,
                'certificatesIssued' => $certificatesIssued,
            ],
            'regions' => $regions,
            'coursePerformance' => $coursePerformance,
            'filters' => (object) $filters,
            'courses' => Course::orderBy('title')->get(['id', 'title']),
            'regionOptions' => $this->regionOptions(),
        ]);
    }

    // ----------------------------------------------------- Trainee master list

    private function masterFilters(Request $request): array
    {
        $valid = $request->validate([
            'course_id' => 'nullable|integer',
            'module_id' => 'nullable|integer',
            'lesson_id' => 'nullable|integer',
            'type' => 'nullable|in:quiz,exam',
            'result' => 'nullable|in:passed,failed,not_taken',
            'region' => 'nullable|string|max:150',
            'q' => 'nullable|string|max:100',
            'all_attempts' => 'nullable|boolean',
        ]);

        $filters = array_filter($valid, fn ($v) => $v !== null && $v !== '' && $v !== false && $v !== '0' && $v !== 0);
        if (isset($filters['all_attempts'])) {
            $filters['all_attempts'] = true;
        }

        return $filters;
    }

    public function masterList(Request $request)
    {
        $filters = $this->masterFilters($request);
        $rows = $this->masterList->rows($filters);
        $lastPage = max(1, (int) ceil($rows->count() / self::PER_PAGE));
        $page = min(max(1, (int) $request->query('page', 1)), $lastPage);

        return Inertia::render('Supervisor/AnalyticsMasterList', [
            'rows' => $rows->forPage($page, self::PER_PAGE)->values(),
            'summary' => [
                'total' => $rows->count(),
                'trainees' => $rows->pluck('trainee_id')->unique()->count(),
                'passed' => $rows->where('result', TraineeMasterList::PASSED)->count(),
                'failed' => $rows->where('result', TraineeMasterList::FAILED)->count(),
                'notTaken' => $rows->where('result', TraineeMasterList::NOT_TAKEN)->count(),
            ],
            'page' => $page,
            'lastPage' => $lastPage,
            'perPage' => self::PER_PAGE,
            'filters' => (object) $filters,
            'courses' => Course::orderBy('title')->get(['id', 'title']),
            'modules' => Module::orderBy('order')->orderBy('id')->get(['id', 'course_id', 'title']),
            'lessons' => Lesson::orderBy('order')->orderBy('id')->get(['id', 'course_id', 'module_id', 'title']),
            'regionOptions' => $this->regionOptions(),
            'pdfMaxRows' => self::PDF_MAX_ROWS,
        ]);
    }

    public function masterListExcel(Request $request)
    {
        $rows = $this->masterList->rows($this->masterFilters($request));

        $path = (new SimpleXlsx(
            'Trainee master list',
            ['Name', 'Rank', 'Unit / office', 'Region', 'Email', 'Course', 'Module', 'Lesson', 'Type',
                'Score', 'Out of', 'Percent', 'Result', 'Date', 'Final exam attempts', 'Note'],
            $rows->map(fn ($r) => [
                $r['name'], $r['rank'], $r['unit_office'], $r['region'], $r['email'], $r['course_title'],
                $r['module_title'], $r['lesson_title'], $r['type_label'],
                $r['score'], $r['total'], $r['percent'],
                $r['result'], $r['date'], $r['attempts_label'], $r['badge'],
            ]),
            [24, 24, 32, 28, 28, 32, 28, 28, 12, 8, 8, 9, 10, 12, 12, 14],
        ))->save();

        return response()->download($path, $this->fileName('xlsx'), [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend();
    }

    public function masterListPdf(Request $request)
    {
        $filters = $this->masterFilters($request);
        $rows = $this->masterList->rows($filters);

        return Pdf::loadView('reports.trainee-master-list', [
            'rows' => $rows->take(self::PDF_MAX_ROWS),
            'total' => $rows->count(),
            'max' => self::PDF_MAX_ROWS,
            'filterSummary' => $this->masterList->describe($filters),
            'generatedAt' => now()->timezone('Asia/Manila')->format('Y-m-d H:i'),
        ])->setPaper('a4', 'landscape')->download($this->fileName('pdf'));
    }

    private function fileName(string $ext): string
    {
        return 'trainee-master-list-'.now()->timezone('Asia/Manila')->format('Y-m-d').'.'.$ext;
    }
}
