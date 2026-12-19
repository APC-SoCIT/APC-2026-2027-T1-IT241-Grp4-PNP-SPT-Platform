<?php

namespace App\Providers;

use App\Contracts\OllamaLessonChunkRetriever;
use App\Services\OllamaKeywordLessonChunkRetriever;
use Illuminate\Support\ServiceProvider;

class OllamaAssistantServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(OllamaLessonChunkRetriever::class, OllamaKeywordLessonChunkRetriever::class);
    }
}
