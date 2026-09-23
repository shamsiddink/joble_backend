<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\AuditLogResource;
use App\Models\AuditLog;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class AuditLogController extends Controller
{
    /** ?entity_type=offer&entity_id=15&actor_id=3 */
    public function index(Request $request): AnonymousResourceCollection
    {
        $request->validate([
            'entity_type' => ['nullable', 'string', 'max:40'],
            'entity_id' => ['nullable', 'integer'],
            'actor_id' => ['nullable', 'integer'],
        ]);

        $page = AuditLog::query()
            ->with('actor')
            ->when($request->query('entity_type'), fn ($q, $v) => $q->where('entity_type', $v))
            ->when($request->query('entity_id'), fn ($q, $v) => $q->where('entity_id', $v))
            ->when($request->query('actor_id'), fn ($q, $v) => $q->where('actor_user_id', $v))
            ->latest('id')
            ->paginate($request->integer('per_page', 50));

        return AuditLogResource::collection($page);
    }
}
