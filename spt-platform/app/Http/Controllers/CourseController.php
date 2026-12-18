<?php

namespace App\Http\Controllers;

use App\Models\Course;
use App\Models\Enrollment;
use App\Services\FinalExamAttempts;
use Illuminate\Http\Request;
use Inertia\Inertia;

class CourseController extends Controller
{
// app/Http/Controllers/CourseController.php
  public function index(Request $request)
    {
        $user = $request->user();
        $enrollments = $user->enrollments()->pluck('status', 'course_id');

        $attempts = app(FinalExamAttempts::class);

        $courses = Course::where('is_published', true)
            ->withCount('modules')
            ->with(['lessons.progress', 'modules'])
            ->get()
            ->map(function ($course) use ($user, $enrollments, $attempts) {
                $totalLessons = $course->lessons->count();

                $completedLessons = $course->lessons->filter(function ($lesson) use ($user) {
                    return $lesson->progress->where('user_id', $user->id)->where('quiz_passed', true)->isNotEmpty();
                })->count();

                $progressPercent = $totalLessons > 0 ? round(($completedLessons / $totalLessons) * 100) : 0;
                $allLessonsPassed = $totalLessons > 0 && $completedLessons === $totalLessons;

                // First lesson still to pass, module by module (lesson order
                // restarts in every module).
                $orderedLessons = $course->lessonsInLearningOrder();
                $nextLesson = $orderedLessons->first(function ($lesson) use ($user) {
                    return $lesson->progress->where('user_id', $user->id)->where('quiz_passed', true)->isEmpty();
                });

                // Has the trainee passed the current final exam? Results a
                // supervisor archived (course changed) must be redone.
                $examPassed = $user->examAttempts()->where('course_id', $course->id)
                    ->whereNull('archived_at')->where('passed', true)->exists();

                return [
                    'id' => $course->id,
                    'activity_code' => $course->activity_code,
                    'title' => $course->title,
                    'duration_hours' => $course->duration_hours,
                    'lesson_count' => $totalLessons > 0 ? $totalLessons : $course->modules_count,
                    'status' => $enrollments[$course->id] ?? null,
                    'lessons_total' => $totalLessons,
                    'lessons_completed' => $completedLessons,
                    'progress_percent' => $progressPercent,
                    'launch_lesson_id' => $nextLesson?->id ?? $orderedLessons->first()?->id,
                    'all_lessons_passed' => $allLessonsPassed,
                    'exam_passed' => $examPassed,
                    'exam_attempts_left' => $allLessonsPassed && ! $examPassed && isset($enrollments[$course->id])
                        ? $attempts->attemptsLeft($user, $course) : null,
                    'exam_max_attempts' => FinalExamAttempts::MAX_ATTEMPTS,
                ];
            });

        return Inertia::render('Courses/Index', ['courses' => $courses]);
    }

    public function enroll(Request $request, Course $course)
    {
        Enrollment::updateOrCreate(
            ['user_id' => $request->user()->id, 'course_id' => $course->id],
            ['status' => 'enrolled']
        );

        return back();
    }

    public function drop(Request $request, Course $course)
    {
        Enrollment::where('user_id', $request->user()->id)
            ->where('course_id', $course->id)
            ->delete();

        return back();
    }
}