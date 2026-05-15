<?php

namespace App\Http\Controllers;

use App\Models\CodeSubmission;
use App\Models\File;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use App\Http\Resources\CodeSubmissionResource;

class CodeSubmissionController extends Controller
{
    // ────────────────────────────────────────────────────────────────
    // GET /my-submissions
    //submissions  user 
    // ────────────────────────────────────────────────────────────────
   public function index(Request $request)
{
    $submissions = CodeSubmission::with(['project', 'file'])
        ->where('user_id', auth()->id())
        ->latest()
        ->paginate(10);

    return CodeSubmissionResource::collection($submissions);
}

    // ────────────────────────────────────────────────────────────────
    // GET /submission/{submission}
    // ────────────────────────────────────────────────────────────────
    public function show(CodeSubmission $submission)
{
    if ($submission->user_id !== auth()->id()) {
        return response()->json(['message' => 'Unauthorized'], 403);
    }

    $submission->load(['project', 'file']);

    return new CodeSubmissionResource($submission);
}

    // ────────────────────────────────────────────────────────────────
    // POST /submit-code
    // Body (JSON):  { project_id, language, code_content }
    // Body (Form):  { project_id, language, file: <upload> }
    // ────────────────────────────────────────────────────────────────
    public function store(Request $request)
    {
        $validated = $request->validate([
            'project_id'   => 'required|integer|exists:projects,id',
            'file_id'      => 'nullable|exists:files,id',
            'code_content' => 'required_without:file|string',
            'language'     => 'required|string|max:50',
        ]);

        
        $project = \App\Models\Project::findOrFail($request->project_id);

        if ($project->user_id !== auth()->id()) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $code    = $request->code_content;
        $file_id = $request->file_id;

        // ── file upload ──────────────────────────────────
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

            $file_id = $savedFile->id;
            $code    = Storage::disk('public')->get($path);
        }

        //submission ─────────────────────────────────
        $submission = CodeSubmission::create([
            'user_id'      => auth()->id(),
            'project_id'   => $project->id,
            'file_id'      => $file_id,
            'code_content' => $code,
            'language'     => $request->language,
            'status'       => 'pending',
        ]);

        $submission->load(['project', 'file']);

        return new CodeSubmissionResource($submission);
    }
}