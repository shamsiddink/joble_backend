<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * CV GoStaff: версия CV принадлежит пользователю; разделы — отдельные таблицы с порядком (position).
 * Удаление пользователя или CV удаляет всё каскадно.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cvs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('title', 120);
            $table->boolean('is_default')->default(false);
            $table->string('template', 20)->default('classic');
            $table->string('full_name', 150)->default('');
            $table->string('headline', 150)->default('');
            $table->string('photo_path')->nullable();
            $table->string('email', 190)->default('');
            $table->string('phone', 40)->default('');
            $table->string('city', 120)->default('');
            $table->string('linkedin', 255)->default('');
            $table->string('github', 255)->default('');
            $table->string('portfolio', 255)->default('');
            $table->text('summary')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'is_default']);
        });

        Schema::create('cv_experiences', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('cv_id')->constrained('cvs')->cascadeOnDelete();
            $table->unsignedSmallInteger('position')->default(0);
            $table->string('company', 190);
            $table->string('job_title', 190);
            $table->string('city', 120)->default('');
            $table->char('start_month', 7)->nullable(); // YYYY-MM
            $table->char('end_month', 7)->nullable();
            $table->boolean('is_current')->default(false);
            $table->text('description')->nullable();
        });

        Schema::create('cv_educations', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('cv_id')->constrained('cvs')->cascadeOnDelete();
            $table->unsignedSmallInteger('position')->default(0);
            $table->string('institution', 190);
            $table->string('degree', 120)->default('');
            $table->string('field', 190)->default('');
            $table->char('start_month', 7)->nullable();
            $table->char('end_month', 7)->nullable();
        });

        Schema::create('cv_skills', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('cv_id')->constrained('cvs')->cascadeOnDelete();
            $table->unsignedSmallInteger('position')->default(0);
            $table->string('name', 80);
        });

        Schema::create('cv_languages', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('cv_id')->constrained('cvs')->cascadeOnDelete();
            $table->unsignedSmallInteger('position')->default(0);
            $table->string('name', 60);
            $table->string('level', 10); // A1..C2 | native
        });

        Schema::create('cv_certifications', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('cv_id')->constrained('cvs')->cascadeOnDelete();
            $table->unsignedSmallInteger('position')->default(0);
            $table->string('name', 190);
            $table->string('issuer', 190)->default('');
            $table->char('issued_month', 7)->nullable();
            $table->string('url', 255)->default('');
        });

        Schema::create('cv_projects', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('cv_id')->constrained('cvs')->cascadeOnDelete();
            $table->unsignedSmallInteger('position')->default(0);
            $table->string('name', 190);
            $table->string('role', 120)->default('');
            $table->string('url', 255)->default('');
            $table->text('description')->nullable();
        });
    }

    public function down(): void
    {
        foreach (['cv_projects', 'cv_certifications', 'cv_languages', 'cv_skills', 'cv_educations', 'cv_experiences', 'cvs'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
