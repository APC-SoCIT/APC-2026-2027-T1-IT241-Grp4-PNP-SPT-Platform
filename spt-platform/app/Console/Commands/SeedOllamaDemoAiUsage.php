<?php

namespace App\Console\Commands;

use App\Models\Lesson;
use App\Models\User;
use App\Services\OllamaAiUsageLogger;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

class SeedOllamaDemoAiUsage extends Command
{
    protected $signature = 'ollama:assistant:seed-demo-usage';

    protected $description = 'Create clearly flagged synthetic Lesson Assistant analytics rows for a local showcase.';

    public function handle(): int
    {
        $userId = User::where('role', 'trainee')->value('id');
        $lessonId = Lesson::query()->value('id');
        $outcomes = ['answered', 'answered', 'bridge', 'declined', 'blocked', 'error'];

        for ($index = 0; $index < 18; $index++) {
            $requestId = (string) Str::uuid();
            $outcome = $outcomes[$index % count($outcomes)];
            $stage = $index % 3 === 0 ? 'classifier' : 'tutor';
            $model = $stage === 'classifier'
                ? (string) config('services.ollama.classifier_model')
                : (string) config('services.ollama.model');
            $status = match ($outcome) {
                'blocked' => 'blocked',
                'error' => 'timeout',
                default => 'ok',
            };

            app(OllamaAiUsageLogger::class)->recordStage(
                $userId ? (int) $userId : null,
                $lessonId ? (int) $lessonId : null,
                $requestId,
                $model,
                $stage,
                300 + ($index * 17),
                40 + ($index * 3),
                (int) config('ollama_lesson_assistant.ollama.num_ctx', 4096),
                0,
                $stage === 'tutor' ? 2 : 0,
                400 + ($index * 31),
                $status,
                $outcome,
                false,
                true
            );
        }

        $this->info('Created 18 synthetic demo usage rows. They are marked is_demo=true.');

        return self::SUCCESS;
    }
}
