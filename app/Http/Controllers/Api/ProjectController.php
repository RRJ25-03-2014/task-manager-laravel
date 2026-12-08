<?php

namespace App\Http\Controllers\Api;

use App\Http\Requests\Project\StoreProjectRequest;
use App\Http\Requests\Project\UpdateProjectRequest;
use App\Http\Resources\ProjectResource;
use App\Models\Project;
use App\Services\ProjectService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProjectController extends ApiController
{
    public function __construct(private readonly ProjectService $projectService) {}

    public function index(Request $request): JsonResponse
    {
        $projects = $this->projectService->listForUser($request->user());

        return $this->successResponse(ProjectResource::collection($projects));
    }

    public function store(StoreProjectRequest $request): JsonResponse
    {
        $project = $this->projectService->create($request->validated(), $request->user());

        return $this->successResponse(ProjectResource::make($project), 'Project created.', 201);
    }

    public function show(Request $request, Project $project): JsonResponse
    {
        $details = $this->projectService->getDetailsForUser($project, $request->user());

        return $this->successResponse(ProjectResource::make($details));
    }

    public function update(UpdateProjectRequest $request, Project $project): JsonResponse
    {
        $updated = $this->projectService->update($project, $request->validated());

        return $this->successResponse(ProjectResource::make($updated), 'Project updated.');
    }

    public function destroy(Project $project): JsonResponse
    {
        $this->projectService->delete($project);

        return $this->successResponse(null, 'Project deleted.');
    }
}
