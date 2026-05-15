<?php

namespace App\Http\Controllers;

use App\Models\File;
use App\Models\Project;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class FileController extends Controller
{
    /**
     * Upload a code file to a specific project
     */
    public function upload(Request $request)
    {
        $request->headers->set('Accept', 'application/json');

        $request->validate([
            'project_id' => 'required|integer|exists:projects,id',
            'file'       => 'required|file|max:10240',
        ]);

        $project = Project::findOrFail($request->project_id);

        if ($project->user_id !== auth()->id()) {
            return response()->json([
                'message' => 'Unauthorized - this project is not yours'
            ], 403);
        }

        $file = $request->file('file');
        $path = $file->store('files', 'public');

        $savedFile = File::create([
            'user_id'    => auth()->id(),
            'project_id' => $project->id,
            'name'       => $file->getClientOriginalName(),
            'path'       => $path,
            'mime_type'  => $file->getMimeType(),
            'size'       => $file->getSize(),
        ]);

        return response()->json([
            'message' => 'File uploaded successfully',
            'file'    => $savedFile,
        ], 201);
    }

    /**
     * Display all files for a specific project
     */
       
    public function index(Project $project)
    {
        if ($project->user_id !== auth()->id()) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $files = $project->files()->latest()->get();

        return response()->json($files);
    }

    /**
     * Delete a file
     */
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