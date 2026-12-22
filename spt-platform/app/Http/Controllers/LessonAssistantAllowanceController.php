<?php

namespace App\Http\Controllers;

use App\Services\GroqQuota;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * How many lesson assistant questions the signed-in trainee may still ask
 * today, for the chat panel. Reading it costs no Groq request.
 */
class LessonAssistantAllowanceController extends Controller
{
    public function __invoke(Request $request, GroqQuota $quota): JsonResponse
    {
        return response()->json($quota->allowance($request->user()));
    }
}
