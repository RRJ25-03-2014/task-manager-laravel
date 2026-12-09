<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class TaskManagementTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $member;
    private User $otherMember;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $this->member = User::factory()->create(['role' => User::ROLE_USER]);
        $this->otherMember = User::factory()->create(['role' => User::ROLE_USER]);
    }

    public function test_user_can_register_with_strong_password_and_captcha_and_login(): void
    {
        $captchaRes = $this->getJson('/api/captcha');
        $captchaRes->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonStructure(['data' => ['captcha_id', 'image', 'expires_in']]);

        Cache::put('captcha:test-captcha-id', 'Ab7K9m', now()->addMinutes(5));

        $this->postJson('/api/register', [
            'name' => 'New Developer',
            'email' => 'weak@example.com',
            'password' => 'weakpass',
            'password_confirmation' => 'weakpass',
            'captcha_id' => 'test-captcha-id',
            'captcha_code' => 'Ab7K9m',
        ])->assertStatus(422)->assertJsonValidationErrors(['password']);

        Cache::put('captcha:test-captcha-id', 'Ab7K9m', now()->addMinutes(5));

        $this->postJson('/api/register', [
            'name' => 'New Developer',
            'email' => 'bot@example.com',
            'password' => 'StrongPass@123',
            'password_confirmation' => 'StrongPass@123',
            'captcha_id' => 'test-captcha-id',
            'captcha_code' => 'WRONG1',
        ])->assertStatus(422)->assertJsonValidationErrors(['captcha_code']);

        Cache::put('captcha:test-captcha-id', 'Ab7K9m', now()->addMinutes(5));

        $registerRes = $this->postJson('/api/register', [
            'name' => 'New Developer',
            'email' => 'dev@example.com',
            'password' => 'StrongPass@123',
            'password_confirmation' => 'StrongPass@123',
            'captcha_id' => 'test-captcha-id',
            'captcha_code' => 'ab7k9m',
        ]);

        $registerRes->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.user.role', User::ROLE_USER)
            ->assertJsonStructure(['data' => ['token', 'user']]);

        $this->postJson('/api/register', [
            'name' => 'Replay Bot',
            'email' => 'replay@example.com',
            'password' => 'StrongPass@123',
            'password_confirmation' => 'StrongPass@123',
            'captcha_id' => 'test-captcha-id',
            'captcha_code' => 'Ab7K9m',
        ])->assertStatus(422)->assertJsonValidationErrors(['captcha_code']);

        $loginRes = $this->postJson('/api/login', [
            'email' => 'dev@example.com',
            'password' => 'StrongPass@123',
        ]);

        $loginRes->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonStructure(['data' => ['token', 'user']]);
    }

    public function test_only_admin_can_create_projects_and_tasks(): void
    {
        $this->actingAs($this->member)
            ->postJson('/api/projects', ['name' => 'Unauthorized Project'])
            ->assertForbidden();

        $projectRes = $this->actingAs($this->admin)
            ->postJson('/api/projects', [
                'name' => 'API Migration',
                'description' => 'Move v1 endpoints to v2',
            ]);

        $projectRes->assertCreated()
            ->assertJsonPath('data.name', 'API Migration');

        $projectId = $projectRes->json('data.id');

        $this->actingAs($this->member)
            ->postJson('/api/tasks', [
                'project_id' => $projectId,
                'assigned_to' => $this->member->id,
                'title' => 'Blocked task',
                'description' => 'Should not succeed',
                'priority' => Task::PRIORITY_LOW,
                'due_date' => Carbon::tomorrow()->toDateString(),
            ])
            ->assertForbidden();

        $taskRes = $this->actingAs($this->admin)
            ->postJson('/api/tasks', [
                'project_id' => $projectId,
                'assigned_to' => $this->member->id,
                'title' => 'Build auth endpoints',
                'description' => 'Implement Sanctum login and register',
                'priority' => Task::PRIORITY_HIGH,
                'due_date' => Carbon::tomorrow()->toDateString(),
            ]);

        $taskRes->assertCreated()
            ->assertJsonPath('data.assignee.id', $this->member->id);
    }

    public function test_user_only_sees_and_updates_assigned_tasks(): void
    {
        $project = Project::create([
            'name' => 'Internal Tooling',
            'created_by' => $this->admin->id,
        ]);

        $ownTask = Task::create([
            'project_id' => $project->id,
            'assigned_to' => $this->member->id,
            'created_by' => $this->admin->id,
            'title' => 'Own task',
            'description' => 'Assigned to member',
            'priority' => Task::PRIORITY_MEDIUM,
            'status' => Task::STATUS_TODO,
            'due_date' => Carbon::tomorrow()->toDateString(),
        ]);

        $otherTask = Task::create([
            'project_id' => $project->id,
            'assigned_to' => $this->otherMember->id,
            'created_by' => $this->admin->id,
            'title' => 'Other task',
            'description' => 'Assigned to someone else',
            'priority' => Task::PRIORITY_LOW,
            'status' => Task::STATUS_TODO,
            'due_date' => Carbon::tomorrow()->toDateString(),
        ]);

        $listRes = $this->actingAs($this->member)->getJson('/api/tasks');
        $listRes->assertOk()->assertJsonCount(1, 'data');

        $this->actingAs($this->member)
            ->patchJson("/api/tasks/{$ownTask->id}/status", ['status' => Task::STATUS_IN_PROGRESS])
            ->assertOk()
            ->assertJsonPath('data.status', Task::STATUS_IN_PROGRESS);

        $this->actingAs($this->member)
            ->patchJson("/api/tasks/{$otherTask->id}/status", ['status' => Task::STATUS_IN_PROGRESS])
            ->assertForbidden();
    }

    public function test_overdue_rules_and_admin_only_closure(): void
    {
        $project = Project::create([
            'name' => 'Platform Ops',
            'created_by' => $this->admin->id,
        ]);

        $pastDueTask = Task::create([
            'project_id' => $project->id,
            'assigned_to' => $this->member->id,
            'created_by' => $this->admin->id,
            'title' => 'Expired deployment task',
            'description' => 'Past due date',
            'priority' => Task::PRIORITY_HIGH,
            'status' => Task::STATUS_IN_PROGRESS,
            'due_date' => Carbon::yesterday()->toDateString(),
        ]);

        $this->actingAs($this->member)
            ->getJson('/api/tasks')
            ->assertOk()
            ->assertJsonPath('data.0.status', Task::STATUS_OVERDUE);

        $this->actingAs($this->admin)
            ->patchJson("/api/tasks/{$pastDueTask->id}/status", ['status' => Task::STATUS_IN_PROGRESS])
            ->assertStatus(422);

        $this->actingAs($this->member)
            ->postJson("/api/tasks/{$pastDueTask->id}/close")
            ->assertForbidden();

        $this->actingAs($this->admin)
            ->postJson("/api/tasks/{$pastDueTask->id}/close")
            ->assertOk()
            ->assertJsonPath('data.status', Task::STATUS_CLOSED);
    }
}
