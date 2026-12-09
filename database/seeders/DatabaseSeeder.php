<?php

namespace Database\Seeders;

use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $admin = User::firstOrCreate(
            ['email' => 'admin@projectmgt.com'],
            [
                'name' => 'Admin Manager',
                'password' => Hash::make('Password@123'),
                'role' => User::ROLE_ADMIN,
            ]
        );

        $user = User::firstOrCreate(
            ['email' => 'user@projectmgt.com'],
            [
                'name' => 'Alex Turner',
                'password' => Hash::make('Password@123'),
                'role' => User::ROLE_USER,
            ]
        );

        $sarah = User::firstOrCreate(
            ['email' => 'sarah@projectmgt.com'],
            [
                'name' => 'Sarah Jenkins',
                'password' => Hash::make('Password@123'),
                'role' => User::ROLE_USER,
            ]
        );

        $portalProject = Project::firstOrCreate(
            ['name' => 'Customer Portal v2'],
            [
                'description' => 'API modernization and client dashboard release.',
                'created_by' => $admin->id,
            ]
        );

        $billingProject = Project::firstOrCreate(
            ['name' => 'Billing Reconciliation'],
            [
                'description' => 'Monthly invoice export and payment webhook reliability.',
                'created_by' => $admin->id,
            ]
        );

        Task::firstOrCreate(
            ['project_id' => $portalProject->id, 'title' => 'Implement Sanctum token refresh'],
            [
                'assigned_to' => $user->id,
                'created_by' => $admin->id,
                'description' => 'Configure token expiry handling and clean logout invalidation.',
                'priority' => Task::PRIORITY_HIGH,
                'status' => Task::STATUS_IN_PROGRESS,
                'due_date' => Carbon::today()->addDays(4)->toDateString(),
            ]
        );

        Task::firstOrCreate(
            ['project_id' => $portalProject->id, 'title' => 'Audit role permissions on project endpoints'],
            [
                'assigned_to' => $user->id,
                'created_by' => $admin->id,
                'description' => 'Ensure regular users cannot mutate project records.',
                'priority' => Task::PRIORITY_MEDIUM,
                'status' => Task::STATUS_TODO,
                'due_date' => Carbon::today()->addDays(7)->toDateString(),
            ]
        );

        Task::firstOrCreate(
            ['project_id' => $portalProject->id, 'title' => 'Legacy session cleanup'],
            [
                'assigned_to' => $user->id,
                'created_by' => $admin->id,
                'description' => 'Remove deprecated cookie auth middleware from API routes.',
                'priority' => Task::PRIORITY_HIGH,
                'status' => Task::STATUS_OVERDUE,
                'due_date' => Carbon::today()->subDays(2)->toDateString(),
            ]
        );

        Task::firstOrCreate(
            ['project_id' => $billingProject->id, 'title' => 'Verify Stripe webhook signature check'],
            [
                'assigned_to' => $sarah->id,
                'created_by' => $admin->id,
                'description' => 'Validate webhook signatures before updating invoice status.',
                'priority' => Task::PRIORITY_HIGH,
                'status' => Task::STATUS_DONE,
                'due_date' => Carbon::today()->subDay()->toDateString(),
            ]
        );
    }
}
