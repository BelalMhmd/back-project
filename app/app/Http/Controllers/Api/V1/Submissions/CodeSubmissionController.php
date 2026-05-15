<?php

namespace App\Http\Controllers\Api\V1\Submissions;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Submissions\CodeSubmissionIndexRequest;
use App\Http\Requests\Api\V1\Submissions\CodeSubmissionStoreRequest;
use App\Http\Resources\CodeSubmissionResource;
use App\Models\CodeSubmission;
use App\Models\File;
use App\Models\Project;
use Illuminate\Support\Facades\Storage;

class CodeSubmissionController extends Controller
{
    public function index(CodeSubmissionIndexRequest $request)
    {
        $validated = $request->validated();
        $perPage = $validated['per_page'] ?? 10;

        $submissions = CodeSubmission::with(['project', 'file', 'analysisResult'])
            ->where('user_id', auth()->id())
            ->orderByDesc('created_at')
            ->paginate($perPage);

        return CodeSubmissionResource::collection($submissions);
    }

    public function show(CodeSubmission $submission)
    {
        if ($submission->user_id !== auth()->id()) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $submission->load(['project', 'file', 'analysisResult']);

        return new CodeSubmissionResource($submission);
    }

    public function store(CodeSubmissionStoreRequest $request)
    {
        $validated = $request->validated();

        $project = Project::findOrFail($validated['project_id']);
        if ($project->user_id !== auth()->id()) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $code = $validated['code_content'] ?? null;
        $fileId = $validated['file_id'] ?? null;

        if ($request->hasFile('file')) {
            $uploadedFile = $request->file('file');
            $path = $uploadedFile->store('files', 'public');

            $savedFile = File::create([
                'user_id'    => auth()->id(),
                'project_id' => $project->id,
                'name'       => $uploadedFile->getClientOriginalName(),
                'path'       => $path,
                'mime_type'  => $uploadedFile->getMimeType(),
                'size'       => $uploadedFile->getSize(),
            ]);

            $fileId = $savedFile->id;
            $code = Storage::disk('public')->get($path);
        }

        $submission = CodeSubmission::create([
            'user_id'      => auth()->id(),
            'project_id'   => $project->id,
            'file_id'      => $fileId,
            'code_content' => $code,
            'language'     => $validated['language'],
            'status'       => 'pending',
        ]);

        $submission->load(['project', 'file', 'analysisResult']);

        return new CodeSubmissionResource($submission);
    }
}

