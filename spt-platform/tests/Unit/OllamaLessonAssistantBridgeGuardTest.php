<?php

namespace Tests\Unit;

use App\Http\Controllers\OllamaLessonAssistantController;
use ReflectionClass;
use Tests\TestCase;

class OllamaLessonAssistantBridgeGuardTest extends TestCase
{
    public function test_bridge_guard_rejects_digits_and_list_formatting(): void
    {
        $controller = new OllamaLessonAssistantController();
        $guard = (new ReflectionClass($controller))->getMethod('bridgeOutputIsValid');

        $this->assertFalse($guard->invoke(
            $controller,
            "I can't help here. Generative AI supports careful review. Would you ask about Generative AI 101?",
            'solve 245 x 18',
            'math',
            'Generative AI'
        ));
        $this->assertFalse($guard->invoke(
            $controller,
            "I can't help here.\n- Generative AI supports careful review. Would you ask about Generative AI?",
            'solve 245 x 18',
            'math',
            'Generative AI'
        ));
    }

    public function test_bridge_guard_accepts_a_safe_topic_bridge_without_user_details(): void
    {
        $controller = new OllamaLessonAssistantController();
        $guard = (new ReflectionClass($controller))->getMethod('bridgeOutputIsValid');

        $this->assertTrue($guard->invoke(
            $controller,
            "I can't help with that here. This connects to Generative AI, where you can learn how AI can support people and why its results need careful human review. Would you like to ask What does Generative AI teach about checking generated content?",
            'give me a recipe for adobo',
            'food',
            'Generative AI'
        ));
    }
}
