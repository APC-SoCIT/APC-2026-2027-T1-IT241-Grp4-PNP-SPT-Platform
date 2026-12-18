<?php

namespace App\Http\Controllers;

use App\Models\Lesson;
use App\Models\LessonProgress;
use Illuminate\Http\Request;
use Inertia\Inertia;

class LessonViewController extends Controller
{
    public function show(Request $request, Lesson $lesson)
    {
        $user = $request->user();
        $course = $lesson->course;

        // Guard: must be enrolled in the course this lesson belongs to
        $enrolled = $user->enrollments()->where('course_id', $lesson->course_id)->exists();
        abort_unless($enrolled, 403, 'You must enroll in this course before viewing lessons.');

        // Every module of the course, in order, each with its lessons in order.
        $modules = $course->modules()->orderBy('order')->orderBy('id')->with('lessons')->get()->values();

        $progressMap = LessonProgress::where('user_id', $user->id)
            ->whereIn('lesson_id', $modules->flatMap->lessons->pluck('id'))
            ->get()
            ->keyBy('lesson_id');
        $isPassed = fn ($lessonId) => (bool) ($progressMap->get($lessonId)?->quiz_passed ?? false);

        // A module unlocks once every lesson (quiz passed) of every module
        // before it is done. Inside a module a lesson unlocks when the one
        // before it is passed. Finished modules stay open for review.
        $earlierModulesDone = true;
        $unlockedLessonIds = [];
        $navigator = $modules->map(function ($m, $index) use (&$earlierModulesDone, &$unlockedLessonIds, $isPassed) {
            $moduleLessons = $m->lessons->values();
            $unlocked = $earlierModulesDone;
            $passedCount = $moduleLessons->filter(fn ($l) => $isPassed($l->id))->count();
            $completed = $moduleLessons->isNotEmpty() && $passedCount === $moduleLessons->count();

            $items = [];
            if ($unlocked) {
                $items = $moduleLessons->map(function ($l, $i) use ($moduleLessons, $isPassed) {
                    return [
                        'id' => $l->id,
                        'title' => $l->title,
                        'passed' => $isPassed($l->id),
                        'unlocked' => $i === 0 || $isPassed($moduleLessons[$i - 1]->id),
                    ];
                })->all();
                foreach ($items as $item) {
                    if ($item['unlocked']) {
                        $unlockedLessonIds[] = $item['id'];
                    }
                }
            }

            // Where clicking the module should land: the first lesson still to
            // pass, or the first lesson once the module is finished.
            $open = collect($items)->first(fn ($item) => $item['unlocked'] && ! $item['passed']) ?? ($items[0] ?? null);

            $earlierModulesDone = $earlierModulesDone && $passedCount === $moduleLessons->count();

            return [
                'id' => $m->id,
                'number' => $index + 1,
                'title' => $m->title,
                'unlocked' => $unlocked,
                'completed' => $completed,
                'lessonCount' => $moduleLessons->count(),
                'passedCount' => $passedCount,
                'openLessonId' => $open['id'] ?? null,
                // A locked module doesn't reveal its lessons.
                'lessons' => $items,
            ];
        })->values();

        $module = $lesson->module;
        $moduleNav = $navigator->firstWhere('id', $module->id);
        abort_unless($moduleNav['unlocked'], 403, 'Complete the previous module to unlock this one.');

        $sidebar = collect($moduleNav['lessons']);
        $currentIndex = $sidebar->search(fn ($item) => $item['id'] === $lesson->id);
        abort_unless($sidebar[$currentIndex]['unlocked'], 403, 'Complete the previous lesson\'s quiz to unlock this one.');

        $totalLessons = $sidebar->count();
        $completedCount = $sidebar->where('passed', true)->count();

        // Previous/next follow the whole course, so the last lesson of a
        // module leads into the next module (once it is unlocked).
        $ordered = $modules->flatMap->lessons->values();
        $position = $ordered->search(fn ($l) => $l->id === $lesson->id);
        $next = $ordered->get($position + 1);
        $previous = $position > 0 ? $ordered->get($position - 1) : null;
        $numberOf = fn ($moduleId) => $navigator->firstWhere('id', $moduleId)['number'];

        return Inertia::render('Lessons/Show', [
            'module' => [
                'id' => $module->id,
                'title' => $module->title,
                'number' => $moduleNav['number'],
                'count' => $modules->count(),
            ],
            'course' => ['id' => $course->id, 'title' => $course->title],
            'lesson' => $lesson,
            'sidebar' => $sidebar->values(),
            'modules' => $navigator,
            'currentIndex' => $currentIndex,
            'progressPercent' => $totalLessons > 0 ? round(($completedCount / $totalLessons) * 100) : 0,
            'nextLesson' => $next?->id,
            'nextUnlocked' => $next !== null && in_array($next->id, $unlockedLessonIds, true),
            'nextModule' => $next && $next->module_id !== $lesson->module_id ? $numberOf($next->module_id) : null,
            'previousLesson' => $previous?->id,
            'previousModule' => $previous && $previous->module_id !== $lesson->module_id ? $numberOf($previous->module_id) : null,
        ]);
    }
}
