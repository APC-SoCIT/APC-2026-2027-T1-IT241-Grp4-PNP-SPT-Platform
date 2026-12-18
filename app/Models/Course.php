<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

class Course extends Model
{
    use HasFactory;

    protected $fillable = [
        'activity_code', 'title', 'description', 'instructor_name',
        'duration_hours', 'lesson_count', 'is_published',
    ];

    public function examSettings()
    {
        return $this->hasOne(ExamSetting::class);
    }

    public function modules()
    {
        return $this->hasMany(Module::class);
    }

    public function enrollments()
    {
        return $this->hasMany(Enrollment::class);
    }
    
    public function examQuestions()
    {
        return $this->hasMany(ExamQuestion::class);
    }

    public function lessons()
    {
        return $this->hasMany(Lesson::class)->orderBy('order');
    }

    /**
     * The course's lessons in the order a trainee takes them: module by
     * module, then by lesson order inside each module. Lesson "order" restarts
     * at 1 in every module, so lessons() alone interleaves modules.
     */
    public function lessonsInLearningOrder(): Collection
    {
        $moduleRank = $this->modules
            ->sortBy([['order', 'asc'], ['id', 'asc']])
            ->values()
            ->pluck('id')
            ->flip();

        return $this->lessons
            ->sortBy(fn ($lesson) => [$moduleRank[$lesson->module_id] ?? PHP_INT_MAX, $lesson->order, $lesson->id])
            ->values();
    }
}
