<?php

namespace App\Services;

use Illuminate\Support\Collection;

/**
 * The one place that decides what a trainee has unlocked, shared by the lesson
 * page and the lesson assistant so they can't drift apart.
 */
class LessonAccess
{
    /**
     * A module unlocks once every lesson (quiz passed) of every module before it
     * is done. Inside a module a lesson unlocks when the one before it is passed.
     *
     * @param  Collection  $modules  the course's modules in order, lessons loaded
     * @param  callable  $isPassed  fn (int $lessonId): bool
     * @return array{modules: list<int>, lessons: list<int>} unlocked ids
     */
    public static function unlocked(Collection $modules, callable $isPassed): array
    {
        $unlocked = ['modules' => [], 'lessons' => []];

        foreach ($modules as $module) {
            $lessons = $module->lessons->values();
            $unlocked['modules'][] = $module->id;

            foreach ($lessons as $i => $lesson) {
                if ($i === 0 || $isPassed($lessons[$i - 1]->id)) {
                    $unlocked['lessons'][] = $lesson->id;
                }
            }

            if (! $lessons->every(fn ($lesson) => $isPassed($lesson->id))) {
                break;
            }
        }

        return $unlocked;
    }
}
