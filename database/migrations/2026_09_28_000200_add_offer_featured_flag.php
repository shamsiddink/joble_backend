<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Сортировка ленты шла по выражению с now() — планировщик не мог взять индекс
        // и сканировал всю таблицу. Флаг обновляет offers:expire раз в час.
        Schema::table('offers', fn (Blueprint $table) => $table->boolean('is_featured')->default(false));

        DB::statement('UPDATE offers SET is_featured = (featured_until IS NOT NULL AND featured_until > now())');
        DB::statement(<<<'SQL'
            CREATE INDEX offers_feed_featured_idx
                ON offers (is_featured DESC, published_at DESC, id DESC)
             WHERE status = 'published' AND deleted_at IS NULL
        SQL);
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS offers_feed_featured_idx');
        Schema::table('offers', fn (Blueprint $table) => $table->dropColumn('is_featured'));
    }
};
