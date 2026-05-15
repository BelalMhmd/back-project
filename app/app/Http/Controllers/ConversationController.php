<?php

namespace App\Http\Controllers;

use App\Models\Conversation;
use Illuminate\Http\Request;
use App\Http\Resources\ConversationResource;

class ConversationController extends Controller
{
    /**
     * Display a listing of the user's conversations
     */
    public function index(Request $request)
    {
        $validated = $request->validate([
            'search'   => 'nullable|string|max:255',
            'per_page' => 'nullable|integer|min:1|max:100',
        ]);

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

    /**
     * Create a new conversation
     */
    public function store(Request $request)
    {
        $request->validate([
            'title' => 'nullable|string|max:255',
        ]);

        $conversation = Conversation::create([
            'user_id' => auth()->id(),
            'title'   => $request->title ?? 'New Conversation',
        ]);

        return new ConversationResource($conversation);
    }

    /**
     * Show a specific conversation
     */
    public function show(Conversation $conversation)
    {
        if ($conversation->user_id !== auth()->id()) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        // Keep this endpoint lightweight. For messages, use:
        // GET /api/conversations/{conversation}/messages?per_page=...
        $conversation->load('lastMessage')->loadCount('messages');

        return new ConversationResource($conversation);
    }

    /**
     * Update conversation title (rename chat)
     */
    public function update(Request $request, Conversation $conversation)
    {
        if ($conversation->user_id !== auth()->id()) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $validated = $request->validate([
            'title' => 'required|string|max:255',
        ]);

        $conversation->forceFill([
            'title' => $validated['title'],
        ])->save();

        $conversation->load('lastMessage')->loadCount('messages');

        return new ConversationResource($conversation);
    }

    /**
     * Delete a conversation
     */
    public function destroy(Conversation $conversation)
    {
        if ($conversation->user_id !== auth()->id()) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $conversation->delete();

        return response()->json(['message' => 'Conversation deleted successfully']);
    }
}