<?php

use App\Support\Database\PgSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Справочник банков: лента направлений на площадке — это банки, а не профессии
        Schema::create('banks', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 40)->unique();
            $table->string('name', 60);                     // короткое имя для ленты: НБУ, SQB
            $table->string('full_name', 150);               // Национальный банк Узбекистана
            $table->string('logo', 60);                     // файл знака: nbu.png
            $table->foreignId('logo_file_id')->nullable()->constrained('files')->nullOnDelete();
            $table->string('color', 7);                     // фирменный цвет для кружка и маркера
            $table->jsonb('keywords')->default('[]');       // по ним компания вакансии сопоставляется с банком
            $table->boolean('compact')->default(false);     // плотный знак — рисуется мельче
            $table->boolean('placeholder')->default(false); // временная монограмма вместо логотипа
            $table->string('website')->nullable();
            $table->string('license_number', 20)->nullable();
            $table->smallInteger('founded_year')->nullable();
            $table->string('employees_range', 12)->nullable();
            $table->foreignId('hq_city_id')->nullable()->constrained('cities')->nullOnDelete();
            $table->text('description')->nullable();
            $table->jsonb('socials')->default('{}');        // {"telegram": "...", "linkedin": "..."}
            $table->boolean('is_active')->default(true);
            $table->smallInteger('sort')->default(0);
            $table->timestamps();
        });
        PgSchema::check('banks', 'employees_range', ['1-100', '101-500', '501-1000', '1001-5000', '5000+']);

        // Компания принадлежит банку; в вакансии банк продублирован для фильтра и карты
        Schema::table('companies', function (Blueprint $table) {
            $table->foreignId('bank_id')->nullable()->index()->constrained()->nullOnDelete();
        });
        Schema::table('offers', function (Blueprint $table) {
            $table->foreignId('bank_id')->nullable()->constrained()->nullOnDelete();
        });
        DB::statement("CREATE INDEX offers_bank_feed_idx ON offers (bank_id, published_at DESC) WHERE status = 'published' AND deleted_at IS NULL");

        // Счётчик вакансий банка для ленты — как у категорий
        DB::statement(<<<'SQL'
            CREATE MATERIALIZED VIEW mv_bank_counts AS
            SELECT b.id AS bank_id, count(o.id) AS offers
              FROM banks b
              LEFT JOIN offers o ON o.bank_id = b.id
                                AND o.status = 'published' AND o.deleted_at IS NULL
             GROUP BY b.id
        SQL);
        DB::statement('CREATE UNIQUE INDEX mv_bank_counts_pk ON mv_bank_counts (bank_id)');
    }

    public function down(): void
    {
        DB::statement('DROP MATERIALIZED VIEW IF EXISTS mv_bank_counts');
        Schema::table('offers', fn (Blueprint $table) => $table->dropConstrainedForeignId('bank_id'));
        Schema::table('companies', fn (Blueprint $table) => $table->dropConstrainedForeignId('bank_id'));
        Schema::dropIfExists('banks');
    }
};
