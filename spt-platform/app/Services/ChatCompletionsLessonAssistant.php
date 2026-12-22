<?php

namespace App\Services;

use Illuminate\Http\Client\Response;

/**
 * Providers that use the OpenAI-style Chat Completions format: Groq
 * (CHATBOT_DRIVER=groq) and OpenRouter (CHATBOT_DRIVER=openrouter). Each has its
 * own block in config/services.php, so switching provider or model is a .env
 * change. The model must support strict JSON-schema output.
 * The shared logic is in HostedLessonAssistant.
 */
class ChatCompletionsLessonAssistant extends HostedLessonAssistant
{
    protected function endpoint(): string
    {
        return '/chat/completions';
    }

    protected function payload(string $system, array $turns): array
    {
        return [
            'model' => $this->config('model'),
            'messages' => [['role' => 'system', 'content' => $system], ...$turns],
            'response_format' => ['type' => 'json_schema', 'json_schema' => [
                'name' => 'lesson_answer',
                'strict' => true,
                'schema' => self::SCHEMA,
            ]],
        ];
    }

    /** The first choice's text, unless the model stopped early (e.g. finish_reason "length"). */
    protected function replyText(Response $response): ?string
    {
        $choice = $response->json('choices.0');
        if (! is_array($choice) || ($choice['finish_reason'] ?? 'stop') !== 'stop') {
            return null;
        }

        $content = $choice['message']['content'] ?? null;

        return is_string($content) ? $content : null;
    }
}
