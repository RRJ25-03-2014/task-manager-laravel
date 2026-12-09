# Task & Project Management API (Laravel)

REST API for the Task & Project Management System built with Laravel 13, Sanctum token authentication, and MySQL.

## Overview

This service owns core authentication, user management, project CRUD, task assignment, and role-based access control. Overdue evaluation and overdue closure can run standalone or delegate to the companion Django service (`DJANGO_SERVICE_URL`) sharing the same MySQL database.

### Key Design Decisions

- **Controller / Service / Resource separation**: Controllers stay thin and delegate business logic to `ProjectService`, `TaskService`, and `DjangoOverdueClient`, while `FormRequest` classes handle input validation and `JsonResource` classes normalize response payloads.
- **Query optimization**: Relations (`project`, `assignee`, `creator`, `closedBy`) are eager-loaded across list and detail endpoints, with composite indexes on `(status, due_date)` and `(project_id, assigned_to)`.
- **Stateless Bearer Auth**: Sanctum personal access tokens are used instead of cookie-based SPA sessions so the frontend can deploy independently on Vercel or Netlify without cross-site cookie issues.
- **Consistent JSON Envelope**: All API responses share `{ "success": bool, "message": string, "data": mixed }`.

## Project Structure

```text
app/
  Http/
    Controllers/Api/   # AuthController, ProjectController, TaskController, HealthController
    Middleware/        # EnsureRole (role-based route protection)
    Requests/          # Auth, Project, and Task FormRequests
    Resources/         # UserResource, ProjectResource, TaskResource
  Models/              # User, Project, Task
  Services/            # ProjectService, TaskService, DjangoOverdueClient
database/
  migrations/          # Users (with role), projects, tasks, personal_access_tokens
  seeders/             # Idempotent DatabaseSeeder for test accounts and sample data
tests/
  Feature/             # TaskManagementTest (auth, RBAC, task scoping, overdue rules)
```

## Requirements

- PHP 8.4+
- Composer 2.x
- MySQL 8.0+ / MariaDB 10.6+

## Local Setup

1. Install dependencies and prepare environment configuration:

```bash
composer install
cp .env.example .env
php artisan key:generate
```

2. Create a MySQL database (e.g. `task_manager`) and update `.env`:

```env
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=task_manager
DB_USERNAME=root
DB_PASSWORD=

CORS_ALLOWED_ORIGINS=http://localhost:5173
DJANGO_SERVICE_URL=http://127.0.0.1:8001
DJANGO_SERVICE_KEY=local-service-key
```

3. Run migrations and seed sample records:

```bash
php artisan migrate --seed
```

4. Start the development server:

```bash
php artisan serve --port=8000
```

## Running Tests

PHPUnit is configured in `phpunit.xml` to use in-memory SQLite and isolate from external services (`DJANGO_SERVICE_URL=""`):

```bash
php artisan test
```

## Seeded Test Credentials

| Role  | Email                  | Password       |
| ----- | ---------------------- | -------------- |
| Admin | `admin@projectmgt.com` | `Password@123` |
| User  | `user@projectmgt.com`  | `Password@123` |
| User  | `sarah@projectmgt.com` | `Password@123` |

## API Reference

### Public Endpoints

| Method | Endpoint        | Description                         |
| ------ | --------------- | ----------------------------------- |
| GET    | `/api/health`   | Service & database health           |
| GET    | `/api/captcha`  | Generate SVG alphanumeric captcha   |
| POST   | `/api/register` | Register a new `user`               |
| POST   | `/api/login`    | Authenticate & issue token          |

### Authenticated Endpoints (`Authorization: Bearer <token>`)

| Method | Endpoint                 | Access | Description                                      |
| ------ | ------------------------ | ------ | ------------------------------------------------ |
| POST   | `/api/logout`            | Any    | Revoke current token                             |
| GET    | `/api/me`                | Any    | Current user profile                             |
| GET    | `/api/projects`          | Any    | All projects (Admin) or assigned projects (User) |
| GET    | `/api/projects/{id}`     | Any    | Project details with scoped task list            |
| GET    | `/api/tasks`             | Any    | Filterable by `project_id`, `status`, `priority` |
| GET    | `/api/tasks/{id}`        | Any    | Task details (own tasks for User)                |
| PATCH  | `/api/tasks/{id}/status` | Any    | Update task status with transition validation    |

### Admin-Only Endpoints (`role:admin`)

| Method | Endpoint                  | Description                            |
| ------ | ------------------------- | -------------------------------------- |
| GET    | `/api/users`              | List users for task assignment         |
| POST   | `/api/projects`           | Create project                         |
| PUT    | `/api/projects/{id}`      | Update project                         |
| DELETE | `/api/projects/{id}`      | Delete project                         |
| POST   | `/api/tasks`              | Create and assign task                 |
| PUT    | `/api/tasks/{id}`         | Update task fields                     |
| DELETE | `/api/tasks/{id}`         | Delete task                            |
| POST   | `/api/tasks/{id}/close`   | Close an `OVERDUE` task (`CLOSED`)     |
| POST   | `/api/tasks/sync-overdue` | Trigger overdue synchronization          |

## Deployment (Railway)

1. Provision a **MySQL** service in your Railway project.
2. Create a service from this repository. Railway builds via the included `Dockerfile` (PHP 8.4) using `railway.json`.
3. Configure environment variables:

```env
APP_NAME="ProjectTracker API"
APP_ENV=production
APP_DEBUG=false
APP_KEY=<output of: php artisan key:generate --show>
DB_CONNECTION=mysql
DB_URL=${{MySQL.MYSQL_URL}}
CORS_ALLOWED_ORIGINS=https://your-frontend.vercel.app
DJANGO_SERVICE_URL=https://your-django-service.up.railway.app
DJANGO_SERVICE_KEY=<shared-secret-matching-django>
```

On startup, `railway.json` runs `php artisan migrate --force && php artisan db:seed --force` (idempotent via `firstOrCreate`) before serving traffic.
