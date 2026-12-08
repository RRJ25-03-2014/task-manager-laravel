<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class DjangoOverdueClient
{
    private ?string $baseUrl;
    private string $serviceKey;

    public function __construct()
    {
        $url = config('services.django.url');
        $this->baseUrl = $url ? rtrim($url, '/') : null;
        $this->serviceKey = (string) config('services.django.key', '');
    }

    public function isConfigured(): bool
    {
        return ! empty($this->baseUrl);
    }

    public function syncOverdue(): ?array
    {
        if (! $this->isConfigured()) {
            return null;
        }

        try {
            $response = Http::timeout(4)
                ->withHeaders(['X-Service-Key' => $this->serviceKey])
                ->post("{$this->baseUrl}/api/overdue/sync/");

            if ($response->successful()) {
                return $response->json('data');
            }
        } catch (\Throwable $e) {
            Log::warning('Django overdue sync request failed', ['error' => $e->getMessage()]);
        }

        return null;
    }

    public function closeOverdueTask(int $taskId, int $actorId): ?array
    {
        if (! $this->isConfigured()) {
            return null;
        }

        $response = Http::timeout(4)
            ->withHeaders(['X-Service-Key' => $this->serviceKey])
            ->post("{$this->baseUrl}/api/overdue/tasks/{$taskId}/close/", [
                'actor_id' => $actorId,
            ]);

        return [
            'status' => $response->status(),
            'body' => $response->json(),
        ];
    }

    public function validateTransition(int $taskId, string $status, string $actorRole, int $actorId): ?array
    {
        if (! $this->isConfigured()) {
            return null;
        }

        try {
            $response = Http::timeout(4)
                ->withHeaders(['X-Service-Key' => $this->serviceKey])
                ->post("{$this->baseUrl}/api/tasks/{$taskId}/validate-transition/", [
                    'status' => $status,
                    'actor_role' => $actorRole,
                    'actor_id' => $actorId,
                ]);

            return [
                'status' => $response->status(),
                'body' => $response->json(),
            ];
        } catch (\Throwable $e) {
            Log::warning('Django transition validation failed', ['error' => $e->getMessage()]);

            return null;
        }
    }
}
