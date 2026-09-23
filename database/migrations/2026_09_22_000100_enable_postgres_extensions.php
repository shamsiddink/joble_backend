<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    // pg_trgm входит в стандартную поставку PostgreSQL.
    // postgis нужно ставить в саму СУБД отдельно, и CREATE EXTENSION требует прав суперпользователя.
    // Если PostGIS нет — поставьте JOBFLOW_POSTGIS=false в .env, карта будет работать на lat/lng.
    public function up(): void
    {
        DB::statement('CREATE EXTENSION IF NOT EXISTS pg_trgm');

        if (config('jobflow.postgis')) {
            DB::statement('CREATE EXTENSION IF NOT EXISTS postgis');
        }
    }

    public function down(): void
    {
        // Расширения не удаляем: ими могут пользоваться другие схемы
    }
};
