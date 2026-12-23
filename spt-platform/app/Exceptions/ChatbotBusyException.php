<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * A LessonChatbot provider throws this when the provider says it is rate limited
 * (for example HTTP 429), so the trainee is told to wait instead of seeing a
 * generic "unavailable" message. Any other failure still returns null.
 */
class ChatbotBusyException extends RuntimeException {}
