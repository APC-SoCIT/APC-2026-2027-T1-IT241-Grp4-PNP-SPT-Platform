<?php

namespace App\Models;

use App\Models\Concerns\BelongsToActiveTrainee;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Enrollment extends Model
{
    use BelongsToActiveTrainee, HasFactory;

    protected $fillable = ['user_id', 'course_id', 'status', 'exam_question_ids', 'exam_attempts_since', 'last_reminded_at'];

    // exam_question_ids: the questions drawn for the final exam the trainee has
    // open. exam_attempts_since: only final exam attempts from then count
    // toward the 3-attempt limit.
    protected $casts = ['exam_question_ids' => 'array', 'exam_attempts_since' => 'datetime', 'last_reminded_at' => 'datetime'];

    public function course()
    {
        return $this->belongsTo(Course::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}