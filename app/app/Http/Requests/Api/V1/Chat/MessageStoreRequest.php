<?php

namespace App\Http\Requests\Api\V1\Chat;

use Illuminate\Foundation\Http\FormRequest;

class MessageStoreRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'content'      => ['nullable', 'string'],
            'code_content' => ['nullable', 'string'],
            'file'         => ['nullable', 'file', 'max:10240'],
            'role'         => ['required', 'in:user,assistant'],
        ];
    }
}

