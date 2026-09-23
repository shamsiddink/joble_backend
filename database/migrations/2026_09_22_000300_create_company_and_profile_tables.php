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
        // Вход через Google / GitHub / OneID
        Schema::create('user_identities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('provider', 20);
            $table->string('provider_user_id', 191);
            $table->timestamps();
            $table->unique(['provider', 'provider_user_id']);
        });

        // Все загрузки: логотипы, резюме
        Schema::create('files', function (Blueprint $table) {
            $table->id();
            $table->foreignId('owner_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('disk', 20)->default('local');
            $table->string('path', 500);
            $table->string('original_name');
            $table->string('mime', 100);
            $table->unsignedBigInteger('size_bytes');
            $table->char('sha256', 64)->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('companies', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 80)->unique();
            $table->string('name', 150);
            $table->string('legal_name')->nullable();
            $table->string('tin', 9)->nullable()->unique();      // СТИР (ИНН)
            $table->foreignId('logo_file_id')->nullable()->constrained('files')->nullOnDelete();
            $table->string('website')->nullable();
            $table->text('description')->nullable();
            $table->string('size_range', 10)->nullable();
            $table->string('status', 10)->default('pending');
            $table->timestamp('verified_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
        PgSchema::check('companies', 'size_range', ['1-10', '11-50', '51-200', '201-1000', '1000+']);
        PgSchema::check('companies', 'status', ['pending', 'active', 'blocked']);
        DB::statement('CREATE INDEX companies_name_trgm ON companies USING gin (name gin_trgm_ops)');

        // Кто управляет компанией
        Schema::create('company_members', function (Blueprint $table) {
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->index()->constrained()->cascadeOnDelete();
            $table->string('role', 10)->default('recruiter');
            $table->timestamp('created_at')->useCurrent();
            $table->primary(['company_id', 'user_id']);
        });
        PgSchema::check('company_members', 'role', ['owner', 'admin', 'recruiter']);

        Schema::create('candidate_profiles', function (Blueprint $table) {
            $table->foreignId('user_id')->primary()->constrained()->cascadeOnDelete();
            $table->string('headline', 150)->nullable();
            $table->string('experience_level', 10)->nullable();
            $table->foreignId('city_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('desired_salary', 14, 2)->nullable();
            $table->char('desired_currency', 3)->nullable();
            $table->boolean('open_to_remote')->default(true);
            $table->foreignId('cv_file_id')->nullable()->constrained('files')->nullOnDelete();
            $table->text('about')->nullable();
            $table->jsonb('links')->default('{}');               // {"github": "...", "telegram": "..."}
            $table->timestamps();
            $table->foreign('desired_currency')->references('code')->on('currencies');
        });
        PgSchema::check('candidate_profiles', 'experience_level', ['intern', 'junior', 'mid', 'senior', 'lead', 'manager']);

        Schema::create('candidate_skills', function (Blueprint $table) {
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('skill_id')->constrained()->cascadeOnDelete();
            $table->smallInteger('level')->default(3);
            $table->primary(['user_id', 'skill_id']);
        });
        PgSchema::constraint('candidate_skills', 'level', 'level BETWEEN 1 AND 5');
    }

    public function down(): void
    {
        Schema::dropIfExists('candidate_skills');
        Schema::dropIfExists('candidate_profiles');
        Schema::dropIfExists('company_members');
        Schema::dropIfExists('companies');
        Schema::dropIfExists('files');
        Schema::dropIfExists('user_identities');
    }
};
