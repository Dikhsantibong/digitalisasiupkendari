<?php

namespace App\Http\Controllers;

use App\Services\Broadcast\Bot\BotRunner;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Where Fonnte posts the chats of the broadcast number (Device → Webhook). It
 * has no session and no login: the secret in the address is the key, and a chat
 * only gets what the account of its number may see ({@see BotRunner}).
 */
class WhatsappWebhookController extends Controller
{
    public function __invoke(Request $request, BotRunner $bot, string $secret): Response
    {
        abort_unless(hash_equals(BotRunner::secret(), $secret), 404);

        // Switched off: still a 200, or Fonnte posts the same chat 15 more times.
        if (BotRunner::enabled()) {
            // Fonnte posts JSON; read from the body itself, whatever content type it announces.
            $chat = json_decode($request->getContent(), true);
            $bot->receive(is_array($chat) ? $chat : $request->all());
        }

        return response('OK');
    }
}
