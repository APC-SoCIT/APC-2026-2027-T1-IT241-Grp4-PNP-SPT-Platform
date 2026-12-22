<?php

namespace App\Services;

use Illuminate\Http\Client\Response;

/**
 * xAI's Grok, through its Responses API. Selected with CHATBOT_DRIVER=grok.
 * store=false asks xAI not to keep the exchange. Whether xAI may use it to
 * improve its models depends on the xAI account's data-sharing setting, so
 * check that before going live. The shared logic is in HostedLessonAssistant.
 */
class GrokLessonAssistant extends HostedLessonAssistant
{
    public function __construct()
    {
        parent::__construct('grok', 'Grok');
    }

    protected function endpoint(): string
    {
        return '/responses';
    }

    protected function payload(string $system, array $turns): array
    {
        return [
            'model' => $this->config('model'),
            'input' => [['role' => 'system', 'content' => $system], ...$turns],
            'store' => false,
            'text' => ['format' => [
                'type' => 'json_schema',
                'name' => 'lesson_answer',
                'strict' => true,
                'schema' => self::SCHEMA,
            ]],
        ];
    }

    /** The first output_text part of Grok's message, if the reply was completed. */
    protected function replyText(Response $response): ?string
    {
        if ($response->json('status', 'completed') !== 'completed') {
            return null;
        }

        foreach ((array) $response->json('output', []) as $item) {
            if (! is_array($item) || ($item['type'] ?? null) !== 'message') {
                continue;
            }
            foreach ((array) ($item['content'] ?? []) as $part) {
                if (is_array($part) && ($part['type'] ?? null) === 'output_text' && is_string($part['text'] ?? null)) {
                    return $part['text'];
                }
            }
        }

        return null;
    }
}
