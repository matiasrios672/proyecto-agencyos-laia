<?php

namespace App\Http\Controllers\Messaging;

use App\Actions\Messaging\DeleteMessage;
use App\Actions\Messaging\ReactToMessage;
use App\Actions\Messaging\SendMessage;
use App\Actions\Messaging\UpdateMessage;
use App\Events\UserTyping;
use App\Http\Controllers\Controller;
use App\Http\Requests\MessageRequest;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\MessageReaction;
use App\Support\Messaging\Presenter;
use Illuminate\Broadcasting\BroadcastException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class MessageController extends Controller
{
    public function store(MessageRequest $request, Conversation $conversation, SendMessage $send): JsonResponse
    {
        abort_unless($conversation->isAccessibleBy($request->user()), 403);

        $reply = $request->validated('reply_to_id');
        $message = $send->handle($conversation, $request->user(), (string) $request->validated('body'), $request->validated('mentions') ?? [],
            array_values($request->file('attachments') ?? []), $reply === null ? null : (int) $reply);

        return response()->json(['message' => Presenter::message($message)], 201);
    }

    public function update(MessageRequest $request, Message $message, UpdateMessage $update): JsonResponse
    {
        $this->authorizeOwn($request, $message);

        $message = $update->handle($message, $request->user(), (string) $request->validated('body'), $request->validated('mentions') ?? []);

        return response()->json(['message' => Presenter::message($message)]);
    }

    public function destroy(Request $request, Message $message, DeleteMessage $delete): JsonResponse
    {
        $this->authorizeOwn($request, $message);

        $delete->handle($message, $request->user());

        return response()->json(['ok' => true]);
    }

    /** Reaccionar (o quitar la reacción) a cualquier mensaje vigente de una conversación a la que se tiene acceso. */
    public function react(Request $request, Message $message, ReactToMessage $react): JsonResponse
    {
        abort_unless($message->conversation->isAccessibleBy($request->user()), 403);

        $data = $request->validate(['reaction' => ['present', 'nullable', Rule::in(MessageReaction::TYPES)]]);

        return response()->json(['reactions' => $react->handle($message, $request->user(), $data['reaction'])]);
    }

    /** Aviso efímero de «está escribiendo…». Si el tiempo real no responde, no pasa nada. */
    public function typing(Request $request, Conversation $conversation): JsonResponse
    {
        $me = $request->user();
        abort_unless($conversation->isAccessibleBy($me), 403);

        try {
            event(new UserTyping($conversation->channelName(), $me->id, $me->name));
        } catch (BroadcastException) {
            // Reverb caído: es solo un indicador.
        }

        return response()->json(['ok' => true]);
    }

    /** Solo se editan / borran los mensajes propios (ni el sysadmin toca mensajes de otras personas) y mientras siga el acceso. */
    private function authorizeOwn(Request $request, Message $message): void
    {
        abort_unless($message->user_id === $request->user()->id && $message->conversation->isAccessibleBy($request->user()), 403);
    }
}
