<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Inertia\Inertia;

/**
 * Admin "AI chatbot" tab. A placeholder: it isn't connected to a chatbot, a
 * database table or any API yet, so the page shows empty states.
 *
 * To wire it up, pass real figures as the `chatbot` prop. The page reads these
 * optional keys and shows "No data yet" for any that are missing:
 *
 *   'settings' => ['model' => 'name', 'tier' => 'free'|'paid', 'dailyLimit' => 500],
 *   'today'    => ['questions' => 0],
 *   'month'    => ['label' => 'December 2026', 'questions' => 0, 'answered' => 0, 'rejected' => 0,
 *                  'tokens' => 0, 'cost' => 0.0, 'problems' => 0],
 *   'days'     => [['date' => '2026-12-17', 'label' => 'Dec 17', 'questions' => 0, 'tokens' => 0,
 *                   'rejected' => 0, 'failed' => 0]],
 */
class AiChatbotController extends Controller
{
    public function index()
    {
        return Inertia::render('Admin/AiChatbot', [
            'chatbot' => null,
        ]);
    }
}
