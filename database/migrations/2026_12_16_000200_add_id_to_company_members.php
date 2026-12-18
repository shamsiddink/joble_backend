<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Числовой id у участника команды — чтобы раздел «Команды банков» в /admin мог
 * открыть, изменить и удалить одну запись. Первичный ключ (company_id, user_id) остаётся прежним.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE company_members ADD COLUMN IF NOT EXISTS id bigserial UNIQUE');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE company_members DROP COLUMN IF EXISTS id');
    }
};
