<?php

namespace App\Http\Controllers\Api\V1\Files;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Files\FileIndexRequest;
use App\Http\Requests\Api\V1\Files\FileUploadRequest;
use App\Models\File;
use App\Models\Project;
use Illuminate\Support\Facades\Storage;

class FileController extends Controller
{
    public function upload(FileUploadRequest $request)
    {
        $validated = $request->validated();

        $project = Project::findOrFail($validated['project_id']);
        if ($project->user_id !== auth()->id()) {
            return response()->json(['message' => 'Unauthorized - this project is not yours'], 403);
        }

        $uploaded = $request->file('file');
        $path = $uploaded->store('files', 'public');

        $savedFile = File::create([
            'user_id'    => auth()->id(),
            'project_id' => $project->id,
            'name'       => $uploaded->getClientOriginalName(),
            'path'       => $path,
            'mime_type'  => $uploaded->getMimeType(),
            'size'       => $uploaded->getSize(),
        ]);

        return response()->json([
            'message' => 'File uploaded successfully',
            'file'    => $savedFile,
        ], 201);
    }

    public function index(FileIndexRequest $request, Project $project)
    {
        if ($project->user_id !== auth()->id()) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $validated = $request->validated();
        $perPage = $validated['per_page'] ?? 20;

        $files = $project->files()
            ->orderByDesc('created_at')
            ->paginate($perPage);

        return response()->json($files);
    }

    public function destroy(File $file)
    {
        if ($file->user_id !== auth()->id()) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        Storage::disk('public')->delete($file->path);
        $file->delete();

        return response()->json(['message' => 'File deleted successfully']);
    }
}

