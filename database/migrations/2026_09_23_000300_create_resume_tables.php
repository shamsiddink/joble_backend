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
        // Резюме-конструктор: у кандидата их может быть несколько под разные позиции
        Schema::create('resumes', function (Blueprint $table) {
            $table->id();
            $table->uuid('public_id')->unique();
            $table->foreignId('user_id')->index()->constrained()->cascadeOnDelete();
            $table->string('title', 150);                        // желаемая должность
            $table->foreignId('category_id')->nullable()->constrained()->nullOnDelete();
            $table->string('experience_level', 10)->nullable();
            $table->foreignId('city_id')->nullable()->constrained()->nullOnDelete();
            $table->boolean('relocation')->default(false);
            $table->string('travel_ready', 10)->default('never');
            $table->jsonb('employment_types')->default('[]');    // ["permanent", "b2b"]
            $table->jsonb('work_modes')->default('[]');          // ["remote", "hybrid"]
            $table->decimal('salary_expectation', 14, 2)->nullable();
            $table->char('salary_currency', 3)->nullable();
            $table->text('about')->nullable();
            $table->jsonb('contacts')->default('{}');            // {"phone": "...", "telegram": "@..."}
            $table->foreignId('photo_file_id')->nullable()->constrained('files')->nullOnDelete();
            $table->foreignId('cv_file_id')->nullable()->constrained('files')->nullOnDelete();
            $table->string('status', 10)->default('draft');
            $table->string('visibility', 10)->default('employers');
            $table->unsignedInteger('views_count')->default(0);
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->foreign('salary_currency')->references('code')->on('currencies');
        });
        PgSchema::check('resumes', 'experience_level', ['intern', 'junior', 'mid', 'senior', 'lead', 'manager']);
        PgSchema::check('resumes', 'travel_ready', ['never', 'sometimes', 'often']);
        PgSchema::check('resumes', 'status', ['draft', 'published', 'hidden']);
        PgSchema::check('resumes', 'visibility', ['public', 'employers', 'link']);
        DB::statement('ALTER TABLE resumes ADD COLUMN search_vector tsvector');
        DB::statement('CREATE INDEX resumes_search_idx ON resumes USING gin (search_vector)');
        DB::statement("CREATE INDEX resumes_published_idx ON resumes (published_at DESC) WHERE status = 'published' AND deleted_at IS NULL");

        // Опыт работы
        Schema::create('resume_experiences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('resume_id')->index()->constrained()->cascadeOnDelete();
            $table->string('company', 150);
            $table->string('position', 150);
            $table->string('city', 80)->nullable();
            $table->string('website')->nullable();
            $table->date('started_on');
            $table->date('finished_on')->nullable();             // NULL — работает сейчас
            $table->text('description')->nullable();
            $table->smallInteger('sort')->default(0);
        });
        PgSchema::constraint('resume_experiences', 'period', 'finished_on IS NULL OR finished_on >= started_on');

        // Образование, курсы и сертификаты — одной таблицей с типом
        Schema::create('resume_educations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('resume_id')->index()->constrained()->cascadeOnDelete();
            $table->string('kind', 12)->default('education');
            $table->string('institution', 150);
            $table->string('faculty', 150)->nullable();
            $table->string('degree', 12)->nullable();
            $table->smallInteger('finished_year')->nullable();
            $table->smallInteger('sort')->default(0);
        });
        PgSchema::check('resume_educations', 'kind', ['education', 'course', 'certificate']);
        PgSchema::check('resume_educations', 'degree', ['secondary', 'vocational', 'bachelor', 'master', 'phd']);

        Schema::create('resume_skills', function (Blueprint $table) {
            $table->foreignId('resume_id')->constrained()->cascadeOnDelete();
            $table->foreignId('skill_id')->constrained()->cascadeOnDelete();
            $table->smallInteger('level')->default(3);
            $table->primary(['resume_id', 'skill_id']);
            $table->index(['skill_id', 'resume_id']);
        });
        PgSchema::constraint('resume_skills', 'level', 'level BETWEEN 1 AND 5');

        Schema::create('resume_languages', function (Blueprint $table) {
            $table->foreignId('resume_id')->constrained()->cascadeOnDelete();
            $table->string('code', 5);                           // uz, ru, en, tr ...
            $table->string('level', 6);                          // A1..C2, native
            $table->primary(['resume_id', 'code']);
        });
        PgSchema::check('resume_languages', 'level', ['A1', 'A2', 'B1', 'B2', 'C1', 'C2', 'native']);

        // Отклик может ссылаться на резюме вместо загруженного файла
        Schema::table('applications', function (Blueprint $table) {
            $table->foreignId('resume_id')->nullable()->constrained()->nullOnDelete();
        });

        // Поисковый вектор резюме: должность + навыки + опыт
        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION rebuild_resume_search(p_resume_id bigint DEFAULT NULL)
            RETURNS integer LANGUAGE plpgsql AS $$
            DECLARE affected integer;
            BEGIN
                UPDATE resumes r
                   SET search_vector =
                         setweight(to_tsvector('simple', r.title), 'A')
                      || setweight(to_tsvector('simple', coalesce(
                             (SELECT string_agg(sk.name, ' ')
                                FROM resume_skills rs JOIN skills sk ON sk.id = rs.skill_id
                               WHERE rs.resume_id = r.id), '')), 'B')
                      || setweight(to_tsvector('simple', coalesce(
                             (SELECT string_agg(re.position || ' ' || re.company, ' ')
                                FROM resume_experiences re WHERE re.resume_id = r.id), '')), 'B')
                      || setweight(to_tsvector('simple', coalesce(left(r.about, 4000), '')), 'D')
                 WHERE p_resume_id IS NULL OR r.id = p_resume_id;
                GET DIAGNOSTICS affected = ROW_COUNT;
                RETURN affected;
            END $$
        SQL);
    }

    public function down(): void
    {
        DB::statement('DROP FUNCTION IF EXISTS rebuild_resume_search(bigint)');
        Schema::table('applications', fn (Blueprint $table) => $table->dropConstrainedForeignId('resume_id'));
        Schema::dropIfExists('resume_languages');
        Schema::dropIfExists('resume_skills');
        Schema::dropIfExists('resume_educations');
        Schema::dropIfExists('resume_experiences');
        Schema::dropIfExists('resumes');
    }
};
