<?php

namespace App\Http\Controllers;

use App\Models\Course;
use App\Models\ExamAttempt;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use App\Services\CertificateIssuer;
use App\Services\FinalExamAttempts;

class ExamController extends Controller
{
    public function __construct(private FinalExamAttempts $attempts) {}

    /**
     * Who may open or submit the final exam: enrolled, every lesson quiz
     * passed, and not already passed (the exam locks once passed).
     */
    private function guardExamAccess($user, Course $course): void
    {
        $alreadyEnrolled = $user->enrollments()->where('course_id', $course->id)->exists();
        abort_unless($alreadyEnrolled, 403, 'You must enroll in this course before taking the exam.');

        abort_if($this->attempts->hasPassed($user, $course), 403, 'You have already passed this final exam.');

        abort_unless($this->lessonsDone($user, $course), 403, 'Complete all lessons before taking the final exam.');
    }

    private function lessonsDone($user, Course $course): bool
    {
        $passedLessons = $course->lessons()
            ->whereHas('progress', fn ($q) => $q->where('user_id', $user->id)->where('quiz_passed', true))
            ->count();

        return $passedLessons === $course->lessons()->count();
    }

    /**
     * The result to show instead of the exam: once it is passed, or after the
     * attempt that reset the course while its lessons aren't passed again yet.
     */
    private function resultToShowInstead($user, Course $course): ?ExamAttempt
    {
        if ($passed = $this->attempts->passedAttempt($user, $course)) {
            return $passed;
        }

        $latest = ExamAttempt::where('user_id', $user->id)->where('course_id', $course->id)
            ->whereNull('archived_at')->latest('id')->first();

        return $latest?->reset_at && ! $this->lessonsDone($user, $course) ? $latest : null;
    }

    public function show(Request $request, Course $course)
    {
        $user = $request->user();

        // After submitting, the result page keeps the exam's address, so
        // reloading it opens the exam again: show that result instead of the
        // "already passed" or "complete all lessons" error.
        if ($result = $this->resultToShowInstead($user, $course)) {
            return redirect()->route('exams.result', $result);
        }

        $this->guardExamAccess($user, $course);

        // A random set from the bank, in shuffled order, kept until submitted.
        $drawn = $this->attempts->drawQuestions($user, $course);

        $questions = $drawn->map(fn ($q) => [
            'id' => $q->id,
            'type' => $q->type,
            'question' => $q->question,
            'choices' => $q->answer_data['choices'] ?? [],
            'pairs' => $q->answer_data['pairs'] ?? [], // only 'left' side shown to trainee; 'right' options extracted below
        ]);

        // For matching questions, trainees pick from a shuffled pool of right-side answers
        $questions = $questions->map(function ($q) {
            if ($q['type'] === 'matching') {
                $q['right_options'] = collect($q['pairs'])->pluck('right')->shuffle()->values();
            }
            return $q;
        });

        $settings = $course->examSettings;

        return Inertia::render('Exam/Show', [
            'course' => ['id' => $course->id, 'title' => $course->title],
            'questions' => $questions,
            'time_limit_minutes' => $settings?->time_limit_minutes ?? 120,
            'pass_threshold_percent' => $settings?->pass_threshold_percent ?? 80,
            'attempt_number' => $this->attempts->currentAttemptNumber($user, $course),
            'max_attempts' => FinalExamAttempts::MAX_ATTEMPTS,
        ]);
    }

   public function submit(Request $request, Course $course)
    {
        $request->validate(['answers' => 'required|array']);

        $user = $request->user();
        $this->guardExamAccess($user, $course);

        // Grade the questions this trainee was shown. An exam opened before
        // question draws existed falls back to the whole bank.
        $questions = $this->attempts->savedQuestions($user, $course) ?? $course->examQuestions;
        $attemptNumber = $this->attempts->currentAttemptNumber($user, $course);

        $correctCount = 0;
        $breakdown = [];

        foreach ($questions as $question) {
            $submitted = $request->answers[$question->id] ?? null;

            $isCorrect = match ($question->type) {
                'multiple_choice', 'true_false' => $submitted === $question->answer_data['correct_choice'],
                'identification' => is_string($submitted) && strtolower(trim($submitted)) === strtolower(trim($question->answer_data['correct_answer'])),
                'matching' => $this->gradeMatching($submitted, $question->answer_data['pairs']),
                default => false,
            };

            if ($isCorrect) {
                $correctCount++;
            }

            $breakdown[] = [
                'question_id' => $question->id,
                'question' => $question->question,
                'type' => $question->type,
                'correct' => $isCorrect,
                // Deliberately NOT including the correct answer here
            ];
        }

        $totalQuestions = max($questions->count(), 1);
        $percent = round(($correctCount / $totalQuestions) * 100);
        $passThreshold = $course->examSettings?->pass_threshold_percent ?? 80;
        $passed = $percent >= $passThreshold;

        $attempt = ExamAttempt::create([
            'user_id' => $user->id,
            'course_id' => $course->id,
            'score' => $correctCount,
            'total_questions' => $questions->count(),
            'passed' => $passed,
            'answers' => $request->answers,
            'question_ids' => $questions->pluck('id')->all(),
        ]);

        $this->attempts->clearDraw($user, $course);

        // Out of attempts: the trainee redoes the whole course, then gets a fresh set.
        $courseReset = false;
        if ($passed) {
            $user->enrollments()->where('course_id', $course->id)->update(['status' => 'completed']);
            app(CertificateIssuer::class)->issue($user, $course);
        } elseif ($this->attempts->attemptsLeft($user, $course) === 0) {
            $this->attempts->resetCourse($user, $course);
            $courseReset = true;
        }

        return Inertia::render('Exam/Result', [
            'attempt' => [
                'score' => $attempt->score,
                'total' => $totalQuestions,
                'percent' => $percent,
                'passed' => $attempt->passed,
                'course_title' => $course->title,
                'course_id' => $course->id,
                'attempt_number' => $attemptNumber,
                'max_attempts' => FinalExamAttempts::MAX_ATTEMPTS,
                'attempts_left' => $passed || $courseReset ? null : $this->attempts->attemptsLeft($user, $course),
                'course_reset' => $courseReset,
            ],
            'breakdown' => $breakdown,
        ]);
    }

    private function gradeMatching($submitted, array $correctPairs): bool
    {
        if (! is_array($submitted)) {
            return false;
        }

        foreach ($correctPairs as $pair) {
            if (($submitted[$pair['left']] ?? null) !== $pair['right']) {
                return false; // every pair must be correct — no partial credit
            }
        }

        return true;
    }

    public function result(Request $request, ExamAttempt $attempt)
    {
        abort_unless($attempt->user_id === $request->user()->id, 403);

        return Inertia::render('Exam/Result', [
            'attempt' => [
                'score' => $attempt->score,
                'total' => $attempt->questionCount(),
                'percent' => $attempt->percent(),
                'passed' => $attempt->passed,
                'course_title' => $attempt->course->title,
                'course_id' => $attempt->course_id,
                'course_reset' => $attempt->reset_at !== null,
            ],
            // The question-by-question breakdown is only shown right after submitting.
            'breakdown' => [],
        ]);
    }
}