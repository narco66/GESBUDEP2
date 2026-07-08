<?php

namespace App\Services\Audit;

use App\Models\AuditLog;
use App\Models\Exercise;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

class AuditService
{
    public function log(
        string $action,
        ?Model $entity = null,
        ?array $before = null,
        ?array $after = null,
        ?string $exerciseId = null,
    ): AuditLog {
        $user = Auth::user();
        $exercise = $exerciseId ?? Exercise::current()?->id;

        $previous = AuditLog::query()->orderByDesc('id')->first();
        $payload = json_encode([
            'occurred_at' => now()->toIso8601String(),
            'user_id' => $user?->id,
            'action' => $action,
            'entity_type' => $entity ? class_basename($entity) : null,
            'entity_id' => $entity?->getKey(),
        ]);
        $hashChain = hash('sha256', ($previous?->hash_chain ?? 'GENESIS').$payload);

        return AuditLog::query()->create([
            'occurred_at' => now(),
            'user_id' => $user?->id,
            'role_id' => $user?->roles()->first()?->id,
            'action' => $action,
            'entity_type' => $entity ? class_basename($entity) : null,
            'entity_id' => $entity?->getKey(),
            'exercise_id' => $exercise,
            'before_data' => $before,
            'after_data' => $after,
            'ip' => request()?->ip(),
            'correlation_id' => Str::uuid()->toString(),
            'hash_chain' => $hashChain,
        ]);
    }

    public function logModelChange(string $action, Model $entity, ?array $before = null): AuditLog
    {
        $after = $entity->wasRecentlyCreated || $action !== 'deleted'
            ? $this->filterAttributes($entity)
            : null;

        return $this->log($action, $entity, $before, $after);
    }

    /** @return array<string, mixed> */
    private function filterAttributes(Model $entity): array
    {
        $hidden = ['password', 'remember_token'];

        return collect($entity->getAttributes())
            ->except($hidden)
            ->map(fn ($v) => is_string($v) && strlen($v) > 500 ? substr($v, 0, 500).'…' : $v)
            ->all();
    }
}
