<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\AssistantUsageReport;
use Inertia\Inertia;

/**
 * Admin "AI chatbot" tab: how much the lesson chatbot (Groq, or whichever
 * provider CHATBOT_DRIVER picks) is being used.
 * The figures come from the assistant_usages table (counts only, never what
 * trainees typed) and are this platform's own estimates, not the provider's bill.
 */
class AiChatbotController extends Controller
{
    public function index(AssistantUsageReport $report)
    {
        $usage = $report->full();

        return Inertia::render('Admin/AiChatbot', [
            'chatbot' => [
                'settings' => $usage['settings'],
                'today' => ['questions' => $usage['today']['questions']],
                'month' => [
                    'label' => $usage['monthLabel'],
                    'questions' => $usage['month']['questions'],
                    'answered' => $usage['month']['answered'],
                    'rejected' => $usage['month']['rejected'],
                    'tokens' => $usage['month']['promptTokens'] + $usage['month']['outputTokens'],
                    'promptTokens' => $usage['month']['promptTokens'],
                    'outputTokens' => $usage['month']['outputTokens'],
                    'cost' => $usage['monthCost'],
                    'costIfPaid' => $usage['monthCostIfPaid'],
                    'problems' => $usage['month']['failed'],
                    'limitHits' => $usage['month']['limitHits'],
                ],
                'days' => $usage['days'],
                'resetsAt' => $usage['resetsAt'],
            ],
        ]);
    }
}
