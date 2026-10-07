<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Support\Cache\Cached;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

/** Индекс прозрачности: как быстро и как часто компании отвечают на отклики. */
class StatsController extends Controller
{
    public function banks(): JsonResponse
    {
        $rows = Cached::remember(Cached::COMPANIES, 'stats:banks', Cached::ttl('companies'), fn () => DB::select(<<<'SQL'
            WITH answered AS (
                SELECT a.id,
                       o.company_id,
                       -- первый ответ работодателя: смена статуса после отклика
                       MIN(e.created_at) FILTER (WHERE e.to_status <> 'new') AS answered_at,
                       a.created_at
                  FROM applications a
                  JOIN offers o ON o.id = a.offer_id
             LEFT JOIN application_events e ON e.application_id = a.id
              GROUP BY a.id, o.company_id, a.created_at
            )
            SELECT c.slug AS company_slug,
                   count(*) AS applications,
                   count(answered.answered_at) AS answered,
                   percentile_cont(0.5) WITHIN GROUP (
                       ORDER BY EXTRACT(EPOCH FROM (answered.answered_at - answered.created_at)) / 3600
                   ) FILTER (WHERE answered.answered_at IS NOT NULL) AS median_response_hours
              FROM answered
              JOIN companies c ON c.id = answered.company_id
          GROUP BY c.slug
          ORDER BY c.slug
        SQL));

        return response()->json(['data' => array_map(fn ($row) => [
            'company_slug' => $row->company_slug,
            'applications' => (int) $row->applications,
            'median_response_hours' => $row->median_response_hours === null ? null : round((float) $row->median_response_hours, 1),
            'response_rate' => $row->applications > 0 ? round($row->answered / $row->applications, 3) : 0.0,
        ], $rows)]);
    }
}
