<?php

namespace App\Services\Broadcast\Bot;

use RuntimeException;

/**
 * A question the AI could not read. The message is shown to the admin, so it
 * never holds the question, the API key or what the service answered.
 */
class BotInterpreterException extends RuntimeException {}
