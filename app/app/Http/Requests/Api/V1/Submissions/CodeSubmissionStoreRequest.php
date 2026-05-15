<?php

namespace App\Http\Requests\Api\V1\Submissions;

use Illuminate\Foundation\Http\FormRequest;

class CodeSubmissionStoreRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'project_id'   => ['required', 'integer', 'exists:projects,id'],
            'file_id'      => ['nullable', 'integer', 'exists:files,id'],
            'file'         => ['nullable', 'file', 'max:10240'],
            'code_content' => ['required_without:file', 'string'],
            'language'     => ['required', 'string', 'max:50'],
        ];
    }
}

