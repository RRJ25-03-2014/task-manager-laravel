<?php

namespace App\Http\Controllers\Api;

use App\Http\Requests\Task\StoreTaskRequest;
use App\Http\Requests\Task\UpdateTaskRequest;
use App\Http\Requests\Task\UpdateTaskStatusRequest;
use App\Http\Resources\TaskResource;
use App\Models\Task;
use App\Services\TaskService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TaskController extends ApiController
{
    public function __construct(private readonly TaskService $taskService) {}

    public function index(Request $request): JsonResponse
    {
        $tasks = $this->taskService->listForUser(
            $request->user(),
            $request->only(['project_id', 'status', 'priority']),
        );

        return $this->successResponse(TaskResource::collection($tasks));
    }

    public function store(StoreTaskRequest $request): JsonResponse
    {
        $task = $this->taskService->create($request->validated(), $request->user());

        return $this->successResponse(TaskResource::make($task), 'Task created.', 201);
    }

    public function show(Request $request, Task $task): JsonResponse
    {
        $loaded = $this->taskService->showForUser($task, $request->user());

        return $this->successResponse(TaskResource::make($loaded));
    }

    public function update(UpdateTaskRequest $request, Task $task): JsonResponse
    {
        $updated = $this->taskService->update($task, $request->validated());

        return $this->successResponse(TaskResource::make($updated), 'Task updated.');
    }

    public function updateStatus(UpdateTaskStatusRequest $request, Task $task): JsonResponse
    {
        $updated = $this->taskService->updateStatus(
            $task,
            $request->validated('status'),
            $request->user(),
        );

        return $this->successResponse(TaskResource::make($updated), 'Task status updated.');
    }

    public function closeOverdue(Request $request, Task $task): JsonResponse
    {
        $closed = $this->taskService->closeOverdue($task, $request->user());

        return $this->successResponse(TaskResource::make($closed), 'Overdue task closed.');
    }

    public function syncOverdue(): JsonResponse
    {
        $result = $this->taskService->syncOverdue();

        return $this->successResponse($result, 'Overdue tasks synchronized.');
    }

    public function destroy(Task $task): JsonResponse
    {
        $this->taskService->delete($task);

        return $this->successResponse(null, 'Task deleted.');
    }
}
