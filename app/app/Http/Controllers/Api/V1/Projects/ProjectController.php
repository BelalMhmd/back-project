<?php

namespace App\Http\Controllers\Api\V1\Projects;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Projects\ProjectIndexRequest;
use App\Http\Requests\Api\V1\Projects\ProjectStoreRequest;
use App\Http\Requests\Api\V1\Projects\ProjectUpdateRequest;
use App\Http\Resources\ProjectResource;
use App\Models\Project;

class ProjectController extends Controller
{
    public function index(ProjectIndexRequest $request)
    {
        $validated = $request->validated();
        $perPage = $validated['per_page'] ?? 20;

        $projects = Project::query()
            ->where('user_id', auth()->id())
            ->withCount('files')
            ->orderByDesc('updated_at')
            ->paginate($perPage);

        return ProjectResource::collection($projects);
    }

    public function store(ProjectStoreRequest $request)
    {
        $validated = $request->validated();

        $project = Project::create([
            'user_id'     => auth()->id(),
            'name'        => $validated['name'],
            'description' => $validated['description'] ?? null,
            'status'      => 'active',
        ]);

        $project->loadCount('files');

        return new ProjectResource($project);
    }

    public function show(Project $project)
    {
        if ($project->user_id !== auth()->id()) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $project->loadCount('files');

        return new ProjectResource($project);
    }

    public function update(ProjectUpdateRequest $request, Project $project)
    {
        if ($project->user_id !== auth()->id()) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $validated = $request->validated();

        $project->update($validated);
        $project->loadCount('files');

        return new ProjectResource($project);
    }

    public function destroy(Project $project)
    {
        if ($project->user_id !== auth()->id()) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $project->delete();

        return response()->json(['message' => 'Project deleted']);
    }
}

