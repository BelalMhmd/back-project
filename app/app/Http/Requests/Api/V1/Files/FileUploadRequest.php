<?php

namespace App\Http\Requests\Api\V1\Files;

use Illuminate\Foundation\Http\FormRequest;

class FileUploadRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'project_id' => ['required', 'integer', 'exists:projects,id'],
            'file'       => ['required', 'file', 'max:10240'],
        ];
    }
}

