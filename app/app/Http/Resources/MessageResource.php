<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class MessageResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'           => $this->id,
            'conversation_id' => $this->conversation_id,
            'role'         => $this->role,
            'content'      => $this->content,
            'code_content' => $this->code_content,          
            'file'         => $this->when($this->file_id, [
                'id'   => $this->file?->id,
                'name' => $this->file?->name,
                'url'  => $this->file?->path ? url('storage/' . $this->file->path) : null,
            ]),
            'created_at'   => $this->created_at->format('Y-m-d H:i:s'),
            'time'         => $this->created_at->format('H:i'),
        ];
    }
}