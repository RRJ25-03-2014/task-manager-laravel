<?php

namespace App\Services;

use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;

class ProjectService
{
    public function __construct(private readonly TaskService $taskService) {}

    public function listForUser(User $user): Collection
    {
        $this->taskService->syncOverdue();

        $query = Project::query()->with('creator')->latest();

        if ($user->isAdmin()) {
            return $query->withCount([
                'tasks',
                'tasks as overdue_tasks_count' => fn ($q) => $q->where('status', Task::STATUS_OVERDUE),
            ])->get();
        }

        return $query
            ->whereHas('tasks', fn ($q) => $q->where('assigned_to', $user->id))
            ->withCount([
                'tasks' => fn ($q) => $q->where('assigned_to', $user->id),
                'tasks as overdue_tasks_count' => fn ($q) => $q
                    ->where('assigned_to', $user->id)
                    ->where('status', Task::STATUS_OVERDUE),
            ])
            ->get();
    }

    public function getDetailsForUser(Project $project, User $user): Project
    {
        $this->taskService->syncOverdue();

        if (! $user->isAdmin()) {
            $hasAssignedTask = $project->tasks()
                ->where('assigned_to', $user->id)
                ->exists();

            if (! $hasAssignedTask) {
                abort(403, 'You do not have access to this project.');
            }
        }

        $project->load([
            'creator',
            'tasks' => function ($query) use ($user) {
                if (! $user->isAdmin()) {
                    $query->where('assigned_to', $user->id);
                }
                $query->with(['assignee', 'creator', 'closedBy'])->orderBy('due_date');
            },
        ]);

        return $project;
    }

    public function create(array $data, User $admin): Project
    {
        $project = Project::create([
            'name' => $data['name'],
            'description' => $data['description'] ?? null,
            'created_by' => $admin->id,
        ]);

        return $project->load('creator')->loadCount('tasks');
    }

    public function update(Project $project, array $data): Project
    {
        $project->update([
            'name' => $data['name'],
            'description' => $data['description'] ?? null,
        ]);

        return $project->load('creator')->loadCount('tasks');
    }

    public function delete(Project $project): void
    {
        $project->delete();
    }
}
