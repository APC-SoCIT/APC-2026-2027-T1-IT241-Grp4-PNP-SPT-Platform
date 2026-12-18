<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Models\ExamQuestion;
use App\Models\ExamSetting;
use App\Services\FinalExamAttempts;
use Illuminate\Http\Request;
use Inertia\Inertia;

class ExamQuestionController extends Controller
{
    public function index(Course $course)
    {
        $questions = $course->examQuestions;

        return Inertia::render('Admin/ExamQuestions/Index', [
            'course' => $course->only('id', 'title'),
            'questions' => $questions,
            'settings' => [
                'time_limit_minutes' => $course->examSettings?->time_limit_minutes ?? 120,
                'pass_threshold_percent' => $course->examSettings?->pass_threshold_percent ?? 80,
                'question_count' => $course->examSettings?->question_count, // null: whole bank
            ],
            'liveQuestionCount' => $questions->count(),
            'spareQuestions' => FinalExamAttempts::SPARE_QUESTIONS,
        ]);
    }

    public function updateSettings(Request $request, Course $course)
    {
        $bank = $course->examQuestions()->count();
        $spare = FinalExamAttempts::SPARE_QUESTIONS;

        $request->validate([
            // Half-hour steps from 30 minutes to 8 hours (matches the admin time picker).
            'time_limit_minutes' => 'required|integer|min:30|max:480|multiple_of:30',
            'pass_threshold_percent' => 'required|integer|min:1|max:100',
            // Questions per exam, drawn at random each attempt. Empty: the whole
            // bank (shuffled). The bank needs $spare more than the exam draws.
            'question_count' => ['nullable', 'integer', 'min:1', function ($attribute, $value, $fail) use ($bank, $spare) {
                if ($value !== null && $bank < $value + $spare) {
                    $fail("The bank has {$bank} questions. To draw {$value} per exam it needs at least ".($value + $spare)
                        ." (".$spare." more than the exam). Add questions or lower the number.");
                }
            }],
        ]);

        ExamSetting::updateOrCreate(
            ['course_id' => $course->id],
            [
                'time_limit_minutes' => $request->time_limit_minutes,
                'pass_threshold_percent' => $request->pass_threshold_percent,
                'question_count' => $request->question_count,
            ]
        );

        return back();
    }

    public function update(Request $request, ExamQuestion $question)
    {
        $request->validate([
            'type' => 'required|in:multiple_choice,true_false,matching,identification',
            'question' => 'required|string',
            'answer_data' => 'required|array',
        ]);

        $question->update([
            'type' => $request->type,
            'question' => $request->question,
            'answer_data' => $request->answer_data,
        ]);

        return back();
    }

    public function store(Request $request, Course $course)
    {
        $request->validate([
            'type' => 'required|in:multiple_choice,true_false,matching,identification',
            'question' => 'required|string',
            'answer_data' => 'required|array',
        ]);

        $course->examQuestions()->create([
            'type' => $request->type,
            'question' => $request->question,
            'answer_data' => $request->answer_data,
        ]);

        return back();
    }

    public function destroy(ExamQuestion $question)
    {
        $question->delete();

        return back();
    }

    public function preview(Course $course)
    {
        $questions = $course->examQuestions->map(function ($q) {
            $data = ['id' => $q->id, 'type' => $q->type, 'question' => $q->question];

            if ($q->type === 'matching') {
                $data['pairs'] = $q->answer_data['pairs'];
                $data['right_options'] = collect($q->answer_data['pairs'])->pluck('right')->shuffle()->values();
            } else {
                $data['choices'] = $q->answer_data['choices'] ?? [];
            }

            return $data;
        });

        return Inertia::render('Admin/ExamQuestions/Preview', [
            'course' => $course->only('id', 'title'),
            'questions' => $questions,
            'settings' => [
                'time_limit_minutes' => $course->examSettings?->time_limit_minutes ?? 120,
                'pass_threshold_percent' => $course->examSettings?->pass_threshold_percent ?? 80,
            ],
        ]);
    }
}