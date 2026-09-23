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
        // Валюты: переключатель UZS / USD / EUR
        Schema::create('currencies', function (Blueprint $table) {
            $table->char('code', 3)->primary();
            $table->string('symbol', 8);
            $table->smallInteger('sort')->default(0);
        });

        // Курсы ЦБ РУз (команда rates:fetch)
        Schema::create('exchange_rates', function (Blueprint $table) {
            $table->char('currency_code', 3);
            $table->date('rate_date');
            $table->decimal('rate_to_uzs', 18, 6);
            $table->string('source', 20)->default('CBU');
            $table->primary(['currency_code', 'rate_date']);
            $table->foreign('currency_code')->references('code')->on('currencies')->cascadeOnDelete();
        });
        PgSchema::constraint('exchange_rates', 'rate_positive', 'rate_to_uzs > 0');

        // 14 регионов. name = {"uz": "...", "ru": "...", "en": "..."}
        Schema::create('regions', function (Blueprint $table) {
            $table->id();
            $table->string('code', 10)->unique();               // ISO 3166-2: UZ-TK, UZ-BU ...
            $table->jsonb('name');
            $table->decimal('lat', 9, 6)->nullable();           // центр для подписи на карте
            $table->decimal('lng', 9, 6)->nullable();
            $table->smallInteger('sort')->default(0);
        });

        Schema::create('cities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('region_id')->index()->constrained();
            $table->string('slug', 60)->unique();
            $table->jsonb('name');
            $table->double('lat');
            $table->double('lng');
            $table->boolean('is_popular')->default(false);      // быстрые варианты в поле локации
            $table->smallInteger('sort')->default(0);
        });
        PgSchema::geoPointFromLatLng('cities', gistIndex: false);

        // Лента категорий (JavaScript, Python, ..., Banking)
        Schema::create('categories', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 40)->unique();
            $table->jsonb('name');
            $table->string('icon', 40);                         // имя иконки lucide, напр. landmark
            $table->string('color_from', 7)->nullable();
            $table->string('color_to', 7)->nullable();
            $table->boolean('is_new')->default(false);          // пульсирующая точка «new»
            $table->smallInteger('sort')->default(0);
            $table->boolean('is_active')->default(true);
        });

        // Навыки/технологии (теги на карточке)
        Schema::create('skills', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80);
            $table->string('slug', 80)->unique();
            $table->foreignId('category_id')->nullable()->constrained()->nullOnDelete();
            $table->jsonb('aliases')->default('[]');            // ["py", "python3"]
        });
        DB::statement('CREATE UNIQUE INDEX skills_name_lower_unique ON skills (lower(name))');
        DB::statement('CREATE INDEX skills_name_trgm ON skills USING gin (lower(name) gin_trgm_ops)');

        // Тип занятости: permanent / contract / b2b / internship
        Schema::create('employment_types', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();
            $table->jsonb('name');
            $table->smallInteger('sort')->default(0);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('employment_types');
        Schema::dropIfExists('skills');
        Schema::dropIfExists('categories');
        Schema::dropIfExists('cities');
        Schema::dropIfExists('regions');
        Schema::dropIfExists('exchange_rates');
        Schema::dropIfExists('currencies');
    }
};
