<?php

namespace App\Http\Controllers\Api\V1\Chat;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Chat\ConversationIndexRequest;
use App\Http\Requests\Api\V1\Chat\ConversationStoreRequest;
use App\Http\Requests\Api\V1\Chat\ConversationUpdateRequest;
use App\Http\Resources\ConversationResource;
use App\Models\Conversation;

class ConversationController extends Controller
{
    public function index(ConversationIndexRequest $request)
    {
        $validated = $request->validated();
        $perPage = $validated['per_page'] ?? 20;

        $query = Conversation::query()
            ->where('user_id', auth()->id())
            ->with('lastMessage')
            ->withCount('messages')
            ->orderByDesc('updated_at');

        if (!empty($validated['search'])) {
            $search = $validated['search'];
            $query->where(function ($q) use ($search) {
                $q->where('title', 'like', '%' . $search . '%')
                    ->orWhereHas('lastMessage', function ($m) use ($search) {
                        $m->where('content', 'like', '%' . $search . '%')
                            ->orWhere('code_content', 'like', '%' . $search . '%');
                    });
            });
        }

        return ConversationResource::collection(
            $query->paginate($perPage)
        );
    }

    public function store(ConversationStoreRequest $request)
    {
        $validated = $request->validated();

        $conversation = Conversation::create([
            'user_id' => auth()->id(),
            'title'   => $validated['title'] ?? 'New Conversation',
        ]);

        return new ConversationResource(
            $conversation->load('lastMessage')->loadCount('messages')
        );
    }

    public function show(Conversation $conversation)
    {
        if ($conversation->user_id !== auth()->id()) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        return new ConversationResource(
            $conversation->load('lastMessage')->loadCount('messages')
        );
    }

    public function update(ConversationUpdateRequest $request, Conversation $conversation)
    {
        if ($conversation->user_id !== auth()->id()) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $validated = $request->validated();

        $conversation->forceFill([
            'title' => $validated['title'],
        ])->save();

        return new ConversationResource(
            $conversation->load('lastMessage')->loadCount('messages')
        );
    }

    public function destroy(Conversation $conversation)
    {
        if ($conversation->user_id !== auth()->id()) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $conversation->delete();

        return response()->json(['message' => 'Conversation deleted successfully']);
    }
}

