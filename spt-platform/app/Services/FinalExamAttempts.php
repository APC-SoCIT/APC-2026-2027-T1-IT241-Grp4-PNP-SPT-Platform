<?php

namespace App\Services;

use App\Models\Course;
use App\Models\Enrollment;
use App\Models\ExamAttempt;
use App\Models\LessonProgress;
use App\Models\ModuleCompletion;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Final exam retake rules.
 *
 * - A trainee gets MAX_ATTEMPTS tries. After the last fail the course is
 *   reset: every lesson quiz and module must be done again, then the trainee
 *   gets MAX_ATTEMPTS fresh tries. The failed attempts stay in history,
 *   marked reset_at ("Course reset").
 * - Once passed, the exam is locked.
 * - Each exam draws the admin's "questions per exam" at random from the bank,
 *   in shuffled order. The draw is kept on the enrollment until submitted, so
 *   reloading the page shows the same questions.
 */
class FinalExamAttempts
{
    public const MAX_ATTEMPTS = 3;

    /**
     * The bank must hold at least this many questions more than each exam
     * draws, so attempts get different questions.
     */
    public const SPARE_QUESTIONS = 5;

    /** Attempts that count: not archived by a supervisor, not from before a course reset. */
    private function countedAttempts(User $user, Course $course)
    {
        $since = $this->enrollment($user, $course)?->exam_attempts_since;

        return ExamAttempt::where('user_id', $user->id)
            ->where('course_id', $course->id)
            ->whereNull('archived_at')
            ->whereNull('reset_at')
            ->when($since, fn ($q) => $q->where('created_at', '>=', $since));
    }

    public function enrollment(User $user, Course $course): ?Enrollment
    {
        return Enrollment::where('user_id', $user->id)->where('course_id', $course->id)->first();
    }

    public function hasPassed(User $user, Course $course): bool
    {
        return $this->passedAttempt($user, $course) !== null;
    }

    /** The trainee's passing final exam for this course, unless archived. */
    public function passedAttempt(User $user, Course $course): ?ExamAttempt
    {
        return ExamAttempt::where('user_id', $user->id)->where('course_id', $course->id)
            ->whereNull('archived_at')->where('passed', true)->latest('id')->first();
    }

    public function failedAttempts(User $user, Course $course): int
    {
        return $this->countedAttempts($user, $course)->where('passed', false)->count();
    }

    /** The attempt number the trainee is on now (1..MAX_ATTEMPTS). */
    public function currentAttemptNumber(User $user, Course $course): int
    {
        return min(self::MAX_ATTEMPTS, $this->failedAttempts($user, $course) + 1);
    }

    public function attemptsLeft(User $user, Course $course): int
    {
        return max(0, self::MAX_ATTEMPTS - $this->failedAttempts($user, $course));
    }

    /**
     * The questions for the exam the trainee has open, drawing a new random
     * set if none is saved yet (or the saved one points at deleted questions).
     */
    public function drawQuestions(User $user, Course $course): Collection
    {
        $enrollment = $this->enrollment($user, $course);
        $bank = $course->examQuestions()->get();
        $saved = collect($enrollment?->exam_question_ids ?? []);

        if ($saved->isNotEmpty() && $saved->every(fn ($id) => $bank->contains('id', $id))) {
            $byId = $bank->keyBy('id');

            return $saved->map(fn ($id) => $byId[$id])->values();
        }

        $perExam = $course->examSettings?->question_count;
        $draw = $bank->shuffle()->take($perExam && $perExam < $bank->count() ? $perExam : $bank->count())->values();

        $enrollment?->update(['exam_question_ids' => $draw->pluck('id')->all()]);

        return $draw;
    }

    /** The questions saved for the open exam, in the order shown, or null if none. */
    public function savedQuestions(User $user, Course $course): ?Collection
    {
        $ids = collect($this->enrollment($user, $course)?->exam_question_ids ?? []);
        if ($ids->isEmpty()) {
            return null;
        }

        $byId = $course->examQuestions()->whereIn('id', $ids)->get()->keyBy('id');

        return $ids->filter(fn ($id) => $byId->has($id))->map(fn ($id) => $byId[$id])->values();
    }

    public function clearDraw(User $user, Course $course): void
    {
        $this->enrollment($user, $course)?->update(['exam_question_ids' => null]);
    }

    /**
     * After the last allowed fail: mark the counted attempts as reset, clear the
     * trainee's lesson and module progress in this course, and start a fresh
     * set of attempts.
     */
    public function resetCourse(User $user, Course $course): void
    {
        DB::transaction(function () use ($user, $course) {
            $now = now();

            $this->countedAttempts($user, $course)->update(['reset_at' => $now]);

            LessonProgress::where('user_id', $user->id)
                ->whereIn('lesson_id', $course->lessons()->pluck('id'))
                ->delete();
            ModuleCompletion::where('user_id', $user->id)
                ->whereIn('module_id', $course->modules()->pluck('id'))
                ->delete();

            $this->enrollment($user, $course)?->update([
                'status' => 'enrolled',
                'exam_question_ids' => null,
                'exam_attempts_since' => $now,
            ]);
        });
    }
}
