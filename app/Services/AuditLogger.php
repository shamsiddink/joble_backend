<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class AuditLogger
{
    public function log(?User $actor, Model $entity, string $action, ?array $changes = null): void
    {
        AuditLog::create([
            'actor_user_id' => $actor?->id,
            'entity_type' => str($entity::class)->classBasename()->snake()->value(),
            'entity_id' => $entity->getKey(),
            'action' => $action,
            'changes' => $changes,
            'ip' => request()?->ip(),
        ]);
    }
}
