<?php

namespace App\Http\Controllers\Api\V1\Chat;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Chat\MessageIndexRequest;
use App\Http\Requests\Api\V1\Chat\MessageStoreRequest;
use App\Http\Resources\MessageResource;
use App\Models\Conversation;
use App\Models\File;
use App\Models\Message;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class MessageController extends Controller
{
    public function index(MessageIndexRequest $request, Conversation $conversation)
    {
        if ($conversation->user_id !== auth()->id()) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $validated = $request->validated();
        $perPage = $validated['per_page'] ?? 50;

        $messages = $conversation->messages()
            ->orderBy('created_at')
            ->with('file')
            ->paginate($perPage);

        return MessageResource::collection($messages);
    }

    public function store(MessageStoreRequest $request, Conversation $conversation)
    {
        if ($conversation->user_id !== auth()->id()) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $validated = $request->validated();

        $fileId = null;
        $codeContent = $validated['code_content'] ?? null;

        if ($request->hasFile('file')) {
            $uploadedFile = $request->file('file');
            $path = $uploadedFile->store('chat_files', 'public');

            $savedFile = File::create([
                'user_id'    => auth()->id(),
                'project_id' => null,
                'name'       => $uploadedFile->getClientOriginalName(),
                'path'       => $path,
                'mime_type'  => $uploadedFile->getMimeType(),
                'size'       => $uploadedFile->getSize(),
            ]);

            $fileId = $savedFile->id;
            $codeContent = Storage::disk('public')->get($path);
        }

        $message = Message::create([
            'conversation_id' => $conversation->id,
            'role'            => $validated['role'],
            'content'         => $validated['content'] ?? null,
            'code_content'    => $codeContent,
            'file_id'         => $fileId,
        ]);

        if (
            $validated['role'] === 'user' &&
            in_array($conversation->title, [null, '', 'New Conversation'], true) &&
            $conversation->messages()->count() === 1
        ) {
            $raw = trim(preg_replace('/\s+/', ' ', (string) ($validated['content'] ?? '')));
            $title = $raw !== '' ? Str::limit($raw, 60) : 'New Conversation';
            $conversation->forceFill(['title' => $title])->save();
        }

        $message->load('file');

        return new MessageResource($message);
    }
}

