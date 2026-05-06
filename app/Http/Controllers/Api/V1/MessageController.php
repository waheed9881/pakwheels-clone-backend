<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Conversation;
use App\Models\Message;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MessageController extends Controller
{
    public function index(Request $request, Conversation $conversation): JsonResponse
    {
        $this->authorize('view', $conversation);

        $messages = $conversation->messages()
            ->with('sender:id,name')
            ->orderBy('created_at')
            ->paginate(50);

        return response()->json(['data' => $messages]);
    }

    public function store(Request $request, Conversation $conversation): JsonResponse
    {
        $this->authorize('sendMessage', $conversation);

        $data = $request->validate([
            'body' => ['nullable', 'string', 'max:10000'],
            'offer_amount' => ['nullable', 'numeric', 'min:0'],
            'attachments' => ['nullable', 'array'],
        ]);

        $message = Message::create([
            'conversation_id' => $conversation->id,
            'sender_user_id' => $request->user()->id,
            'body' => $data['body'] ?? null,
            'offer_amount' => $data['offer_amount'] ?? null,
            'attachments' => $data['attachments'] ?? null,
        ]);

        $conversation->update(['last_message_at' => now()]);

        return response()->json(['data' => $message->load('sender:id,name')], 201);
    }
}
