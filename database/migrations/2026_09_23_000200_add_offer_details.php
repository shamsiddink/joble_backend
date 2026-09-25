<?php

use App\Support\Database\PgSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('offers', function (Blueprint $table) {
            // Разделы вакансии как в крупных job-бордах: отдельными полями, а не одним markdown
            $table->text('responsibilities')->nullable();
            $table->text('requirements')->nullable();
            $table->text('nice_to_have')->nullable();
            $table->jsonb('benefits')->default('[]');            // ["dms", "remote_days", "courses"]
            $table->jsonb('languages')->default('[]');           // [{"code": "en", "level": "B2"}]
            $table->jsonb('interview_steps')->default('[]');     // ["HR screening", "Tech interview"]
            $table->string('work_schedule', 12)->nullable();     // 5/2, 2/2, flexible, shift
            $table->smallInteger('hours_per_week')->nullable();
            $table->smallInteger('probation_months')->nullable();
            $table->smallInteger('vacancies_count')->default(1);
            $table->smallInteger('team_size')->nullable();
            $table->string('education_level', 12)->nullable();
            $table->string('travel_required', 10)->nullable();
            $table->boolean('accepts_students')->default(false);
            $table->boolean('accepts_disabled')->default(false);
        });

        PgSchema::check('offers', 'work_schedule', ['5/2', '2/2', '6/1', 'flexible', 'shift']);
        PgSchema::check('offers', 'education_level', ['none', 'secondary', 'vocational', 'bachelor', 'master', 'phd']);
        PgSchema::check('offers', 'travel_required', ['never', 'sometimes', 'often']);
        PgSchema::constraint('offers', 'hours_per_week', 'hours_per_week IS NULL OR hours_per_week BETWEEN 1 AND 80');
        PgSchema::constraint('offers', 'vacancies_count', 'vacancies_count BETWEEN 1 AND 999');
    }

    public function down(): void
    {
        Schema::table('offers', function (Blueprint $table) {
            $table->dropColumn([
                'responsibilities', 'requirements', 'nice_to_have', 'benefits', 'languages', 'interview_steps',
                'work_schedule', 'hours_per_week', 'probation_months', 'vacancies_count', 'team_size',
                'education_level', 'travel_required', 'accepts_students', 'accepts_disabled',
            ]);
        });
    }
};
