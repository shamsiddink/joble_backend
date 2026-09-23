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
        Schema::create('offers', function (Blueprint $table) {
            $table->id();
            $table->uuid('public_id')->unique();                // используется в URL вместо id
            $table->string('slug', 200);
            $table->foreignId('company_id')->constrained();
            $table->foreignId('category_id')->constrained();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('title', 200);
            $table->text('description');                        // markdown
            $table->string('experience_level', 10);
            $table->string('work_mode', 10);
            $table->string('work_type', 12)->default('full_time');
            $table->string('status', 12)->default('draft');
            $table->string('apply_method', 10)->default('internal');
            $table->string('apply_url', 500)->nullable();
            $table->string('apply_email')->nullable();
            $table->string('rejection_reason', 500)->nullable(); // причина отказа модератора
            $table->timestamp('featured_until')->nullable();    // платное выделение в ленте
            $table->timestamp('published_at')->nullable();
            $table->timestamp('expires_at')->nullable();

            // Денормализация для фильтра «min. earnings» и сортировки по зарплате:
            // месячная сумма в UZS, NULL — зарплата не указана. Пишет только recalc_offer_salary().
            $table->bigInteger('salary_min_uzs')->nullable();
            $table->bigInteger('salary_max_uzs')->nullable();

            $table->unsignedInteger('views_count')->default(0);
            $table->unsignedInteger('applications_count')->default(0);
            $table->timestamps();
            $table->softDeletes();
        });

        // Полнотекстовый поиск: title + компания + навыки + описание. Пишет только rebuild_offer_search().
        DB::statement('ALTER TABLE offers ADD COLUMN search_vector tsvector');

        PgSchema::check('offers', 'experience_level', ['intern', 'junior', 'mid', 'senior', 'lead', 'manager']);
        PgSchema::check('offers', 'work_mode', ['office', 'hybrid', 'remote']);
        PgSchema::check('offers', 'work_type', ['full_time', 'part_time', 'practice', 'freelance']);
        PgSchema::check('offers', 'status', ['draft', 'moderation', 'published', 'paused', 'closed', 'expired', 'rejected']);
        PgSchema::check('offers', 'apply_method', ['internal', 'external', 'email']);
        PgSchema::constraint('offers', 'published_at', "status <> 'published' OR published_at IS NOT NULL");
        PgSchema::constraint('offers', 'apply_url', "apply_method <> 'external' OR apply_url IS NOT NULL");
        PgSchema::constraint('offers', 'apply_email', "apply_method <> 'email' OR apply_email IS NOT NULL");

        // «Горячие» индексы частичные: лента работает только по опубликованным
        $published = "WHERE status = 'published' AND deleted_at IS NULL";
        DB::statement("CREATE INDEX offers_feed_idx ON offers (published_at DESC, id DESC) {$published}");
        DB::statement("CREATE INDEX offers_category_feed_idx ON offers (category_id, published_at DESC, id DESC) {$published}");
        DB::statement("CREATE INDEX offers_salary_high_idx ON offers (salary_max_uzs DESC NULLS LAST, id DESC) {$published}");
        DB::statement("CREATE INDEX offers_salary_low_idx ON offers (salary_min_uzs ASC NULLS LAST, id DESC) {$published}");
        DB::statement("CREATE INDEX offers_expires_idx ON offers (expires_at) {$published}");
        DB::statement('CREATE INDEX offers_company_status_idx ON offers (company_id, status)');
        DB::statement('CREATE INDEX offers_search_idx ON offers USING gin (search_vector)');
        DB::statement('CREATE INDEX offers_title_trgm ON offers USING gin (title gin_trgm_ops)');

        // Тип занятости + вилка. Строка с NULL в суммах — тип есть, зарплата не раскрыта.
        Schema::create('offer_salaries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('offer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employment_type_id')->constrained();
            $table->char('currency_code', 3);
            $table->decimal('amount_min', 14, 2)->nullable();
            $table->decimal('amount_max', 14, 2)->nullable();
            $table->string('period', 6)->default('month');
            $table->boolean('is_gross')->default(true);
            $table->unique(['offer_id', 'employment_type_id']);
            $table->index(['employment_type_id', 'offer_id']);
            $table->foreign('currency_code')->references('code')->on('currencies');
        });
        PgSchema::check('offer_salaries', 'period', ['hour', 'day', 'month', 'year']);
        PgSchema::constraint('offer_salaries', 'amounts', 'amount_min IS NULL OR amount_max IS NULL OR amount_min <= amount_max');
        PgSchema::constraint('offer_salaries', 'non_negative', 'coalesce(amount_min, 0) >= 0 AND coalesce(amount_max, 0) >= 0');

        // Точки на карте. Полностью удалённая вакансия может не иметь строк.
        Schema::create('offer_locations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('offer_id')->index()->constrained()->cascadeOnDelete();
            $table->foreignId('city_id')->constrained();
            $table->string('address')->nullable();
            $table->double('lat');
            $table->double('lng');
            $table->boolean('is_primary')->default(false);
            $table->index(['city_id', 'offer_id']);
        });
        PgSchema::geoPointFromLatLng('offer_locations');
        DB::statement('CREATE UNIQUE INDEX offer_locations_primary_unique ON offer_locations (offer_id) WHERE is_primary');

        Schema::create('offer_skills', function (Blueprint $table) {
            $table->foreignId('offer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('skill_id')->constrained()->cascadeOnDelete();
            $table->smallInteger('level')->default(3);
            $table->boolean('is_required')->default(true);
            $table->smallInteger('sort')->default(0);
            $table->primary(['offer_id', 'skill_id']);
            $table->index(['skill_id', 'offer_id']);
        });
        PgSchema::constraint('offer_skills', 'level', 'level BETWEEN 1 AND 5');
    }

    public function down(): void
    {
        Schema::dropIfExists('offer_skills');
        Schema::dropIfExists('offer_locations');
        Schema::dropIfExists('offer_salaries');
        Schema::dropIfExists('offers');
    }
};
