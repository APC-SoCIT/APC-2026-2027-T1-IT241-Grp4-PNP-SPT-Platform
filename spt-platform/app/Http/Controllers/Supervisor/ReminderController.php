<?php

namespace App\Http\Controllers\Supervisor;

use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Models\Module;
use App\Services\TrainingReminders;
use App\Support\SimpleXlsx;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Inertia\Inertia;

/**
 * Supervisor > Reminders: trainees who haven't finished a course, filtered by
 * course, module not done, status or name; send them a reminder now, or
 * export the filtered list to Excel or PDF (e.g. for an email blast).
 * The platform also reminds them automatically once a week.
 */
class ReminderController extends Controller
{
    public function __construct(private TrainingReminders $reminders) {}

    private function filters(Request $request): array
    {
        $valid = $request->validate([
            'course_id' => 'nullable|integer',
            'module_id' => 'nullable|integer',
            'status' => 'nullable|in:'.TrainingReminders::STATUS_IN_PROGRESS.','.TrainingReminders::STATUS_COURSE_RESET,
            'q' => 'nullable|string|max:100',
        ]);

        return array_filter($valid, fn ($v) => $v !== null && $v !== '');
    }

    public function index(Request $request)
    {
        $courses = Course::orderBy('title')->get(['id', 'title']);
        $modules = Module::whereIn('course_id', $courses->pluck('id'))
            ->orderBy('order')->orderBy('id')
            ->get(['id', 'course_id', 'title']);

        return Inertia::render('Supervisor/Reminders/Index', [
            'rows' => $this->reminders->rows(),
            'courses' => $courses,
            'modules' => $modules,
            'everyDays' => TrainingReminders::EVERY_DAYS,
            'cooldownHours' => TrainingReminders::MANUAL_COOLDOWN_HOURS,
        ]);
    }

    /** Send a reminder now to the selected rows (one per trainee). */
    public function send(Request $request)
    {
        $request->validate([
            'enrollment_ids' => 'required|array|min:1',
            'enrollment_ids.*' => 'integer',
        ]);

        $selected = collect($request->enrollment_ids)->flip();
        $rows = $this->reminders->rows()->filter(fn ($r) => $selected->has($r['enrollment_id']));
        $recent = $rows->where('reminded_recently', true);
        $sent = $this->reminders->send($rows->where('reminded_recently', false)->values());

        return back()->with('status', "reminders-sent:{$sent}:{$recent->pluck('trainee_id')->unique()->count()}");
    }

    public function excel(Request $request)
    {
        $rows = $this->reminders->rows($this->filters($request));

        $path = (new SimpleXlsx(
            'Unfinished courses',
            ['Name', 'Rank', 'Unit / office', 'Region', 'Email', 'Course', 'Status', 'Modules done', 'Modules not done', 'Enrolled', 'Last reminder'],
            $rows->map(fn ($r) => [
                $r['name'], $r['rank'], $r['unit_office'], $r['region'], $r['email'], $r['course_title'], $r['status'],
                "{$r['modules_done']} of {$r['modules_total']}",
                count($r['modules_not_done'])
                    ? collect($r['modules_not_done'])->pluck('title')->join('; ')
                    : ($r['modules_total'] ? 'All done; final exam not passed' : 'No modules'),
                $r['enrolled_at'], $r['last_reminded_at'] ?? 'Never',
            ]),
            [26, 26, 34, 30, 30, 34, 14, 13, 44, 12, 13],
        ))->save();

        return response()->download($path, $this->fileName('xlsx'), [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend();
    }

    public function pdf(Request $request)
    {
        $filters = $this->filters($request);
        $rows = $this->reminders->rows($filters);

        return Pdf::loadView('reports.training-reminders', [
            'rows' => $rows,
            'filterSummary' => $this->describe($filters),
            'generatedAt' => now()->timezone('Asia/Manila')->format('Y-m-d H:i'),
        ])->setPaper('a4', 'landscape')->download($this->fileName('pdf'));
    }

    private function fileName(string $ext): string
    {
        return 'unfinished-courses-'.now()->timezone('Asia/Manila')->format('Y-m-d').'.'.$ext;
    }

    private function describe(array $filters): string
    {
        return collect([
            isset($filters['course_id']) ? 'Course: '.Course::find($filters['course_id'])?->title : null,
            isset($filters['module_id']) ? 'Module not done: '.Module::find($filters['module_id'])?->title : null,
            isset($filters['status']) ? 'Status: '.$filters['status'] : null,
            isset($filters['q']) ? 'Search: "'.$filters['q'].'"' : null,
        ])->filter()->join(' · ');
    }
}
