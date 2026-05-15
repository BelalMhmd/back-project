<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ConversationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'         => $this->id,
            'title'      => $this->title,
            'user_id'    => $this->user_id,
            'created_at' => $this->created_at->format('Y-m-d H:i'),
            'updated_at' => $this->updated_at->format('Y-m-d H:i'),
            
            
            'last_message' => $this->whenLoaded('lastMessage', function () {
                return $this->lastMessage ? [
                    'id'      => $this->lastMessage->id,
                    'content' => $this->lastMessage->content,
                    'role'    => $this->lastMessage->role,
                    'time'    => $this->lastMessage->created_at->format('H:i'),
                ] : null;
            }),

       
            'messages_count' => $this->whenCounted('messages'),

            // Include full messages only when explicitly loaded (ConversationController@show)
            'messages' => \App\Http\Resources\MessageResource::collection(
                $this->whenLoaded('messages')
            ),
        ];
    }
}