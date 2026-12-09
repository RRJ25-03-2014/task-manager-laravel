<?php

namespace App\Services;

use App\Models\Task;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Carbon;

class TaskService
{
    public function __construct(private readonly DjangoOverdueClient $djangoClient) {}

    public function syncOverdue(): array
    {
        $remote = $this->djangoClient->syncOverdue();
        if ($remote !== null) {
            return $remote;
        }

        $today = Carbon::today()->toDateString();
        $updated = Task::query()
            ->where('due_date', '<', $today)
            ->whereIn('status', [Task::STATUS_TODO, Task::STATUS_IN_PROGRESS])
            ->update([
                'status' => Task::STATUS_OVERDUE,
                'updated_at' => now(),
            ]);

        return [
            'updated_count' => $updated,
            'checked_at' => $today,
        ];
    }

    public function listForUser(User $user, array $filters = []): Collection
    {
        $this->syncOverdue();

        $query = Task::query()
            ->with(['project', 'assignee', 'creator', 'closedBy'])
            ->orderBy('due_date')
            ->orderByDesc('id');

        if (! $user->isAdmin()) {
            $query->where('assigned_to', $user->id);
        }

        if (! empty($filters['project_id'])) {
            $query->where('project_id', $filters['project_id']);
        }

        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        if (! empty($filters['priority'])) {
            $query->where('priority', $filters['priority']);
        }

        return $query->get();
    }

    public function showForUser(Task $task, User $user): Task
    {
        $this->syncOverdue();
        $task->refresh();

        if (! $user->isAdmin() && $task->assigned_to !== $user->id) {
            $this->abortJson(403, 'You do not have permission to view this task.');
        }

        return $task->load(['project', 'assignee', 'creator', 'closedBy']);
    }

    public function create(array $data, User $admin): Task
    {
        $dueDate = Carbon::parse($data['due_date'])->startOfDay();
        $status = $data['status'] ?? Task::STATUS_TODO;

        if ($dueDate->lt(Carbon::today()) && $status !== Task::STATUS_DONE) {
            $status = Task::STATUS_OVERDUE;
        }

        $task = Task::create([
            'project_id' => $data['project_id'],
            'assigned_to' => $data['assigned_to'],
            'created_by' => $admin->id,
            'title' => $data['title'],
            'description' => $data['description'],
            'priority' => $data['priority'],
            'status' => $status,
            'due_date' => $dueDate->toDateString(),
        ]);

        return $task->load(['project', 'assignee', 'creator', 'closedBy']);
    }

    public function update(Task $task, array $data): Task
    {
        $task->update($data);

        return $task->load(['project', 'assignee', 'creator', 'closedBy']);
    }

    public function updateStatus(Task $task, string $targetStatus, User $actor): Task
    {
        $this->syncOverdue();
        $task->refresh();

        if (! $actor->isAdmin() && $task->assigned_to !== $actor->id) {
            $this->abortJson(403, 'You can only update tasks assigned to you.');
        }

        if ($this->djangoClient->isConfigured()) {
            $remote = $this->djangoClient->validateTransition($task->id, $targetStatus, $actor->role, $actor->id);
            if ($remote !== null) {
                if ($remote['status'] >= 400 && $remote['status'] < 500 && $remote['status'] !== 404) {
                    $errorMessage = $remote['body']['message']
                        ?? $remote['body']['detail']
                        ?? 'Invalid status transition.';
                    $this->abortJson($remote['status'], $errorMessage);
                }

                if ($remote['status'] < 400) {
                    return $task->refresh()->load(['project', 'assignee', 'creator', 'closedBy']);
                }

                report(new \RuntimeException("Django transition validation returned HTTP {$remote['status']}."));
            }
        }

        if ($task->status === Task::STATUS_CLOSED) {
            $this->abortJson(422, 'Closed tasks cannot be modified.');
        }

        $isPastDue = $task->due_date->lt(Carbon::today())
            && ! in_array($task->status, [Task::STATUS_DONE, Task::STATUS_CLOSED], true);

        if ($task->status === Task::STATUS_OVERDUE || $isPastDue) {
            if (in_array($targetStatus, [Task::STATUS_IN_PROGRESS, Task::STATUS_TODO], true)) {
                $this->abortJson(422, 'Overdue tasks cannot return to IN_PROGRESS or TODO.');
            }

            if (in_array($targetStatus, [Task::STATUS_CLOSED, Task::STATUS_DONE], true) && ! $actor->isAdmin()) {
                $this->abortJson(403, 'Only admins can close overdue tasks.');
            }
        }

        if ($targetStatus === Task::STATUS_CLOSED && ! $actor->isAdmin()) {
            $this->abortJson(403, 'Only admins can close tasks.');
        }

        $attributes = ['status' => $targetStatus];
        if ($targetStatus === Task::STATUS_CLOSED) {
            $attributes['closed_at'] = now();
            $attributes['closed_by'] = $actor->id;
        }

        $task->update($attributes);

        return $task->load(['project', 'assignee', 'creator', 'closedBy']);
    }

    public function closeOverdue(Task $task, User $admin): Task
    {
        $this->syncOverdue();
        $task->refresh();

        if (! $admin->isAdmin()) {
            $this->abortJson(403, 'Only admins can close overdue tasks.');
        }

        if ($this->djangoClient->isConfigured()) {
            try {
                $remote = $this->djangoClient->closeOverdueTask($task->id, $admin->id);
                if ($remote !== null) {
                    if ($remote['status'] >= 400 && $remote['status'] < 500 && $remote['status'] !== 404) {
                        $errorMessage = $remote['body']['message']
                            ?? $remote['body']['detail']
                            ?? 'Unable to close overdue task.';
                        $this->abortJson($remote['status'], $errorMessage);
                    }

                    if ($remote['status'] < 400) {
                        return $task->refresh()->load(['project', 'assignee', 'creator', 'closedBy']);
                    }
                }
            } catch (\Throwable $e) {
                report($e);
            }
        }

        if ($task->status === Task::STATUS_CLOSED) {
            return $task->load(['project', 'assignee', 'creator', 'closedBy']);
        }

        if ($task->status !== Task::STATUS_OVERDUE) {
            $this->abortJson(422, 'Only overdue tasks can be closed via this action.');
        }

        $task->update([
            'status' => Task::STATUS_CLOSED,
            'closed_at' => now(),
            'closed_by' => $admin->id,
        ]);

        return $task->load(['project', 'assignee', 'creator', 'closedBy']);
    }

    public function delete(Task $task): void
    {
        $task->delete();
    }

    private function abortJson(int $status, string $message): never
    {
        throw new HttpResponseException(response()->json([
            'success' => false,
            'message' => $message,
        ], $status));
    }
}
