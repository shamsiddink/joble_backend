<?php

use App\Support\Database\PgSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Контакт рекрутера в вакансии. Кому его видно, решает банк (contact_visibility):
 *   hidden     — только банку и модераторам;
 *   applicants — кандидатам, которые уже откликнулись на вакансию (по умолчанию);
 *   public     — всем посетителям.
 * Телефон хранится как +998XXXXXXXXX, Telegram — без @.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('offers', function (Blueprint $table) {
            $table->string('recruiter_name', 150)->nullable();
            $table->string('recruiter_phone', 13)->nullable();
            $table->string('recruiter_telegram', 32)->nullable();
            $table->string('contact_visibility', 10)->default('applicants');
        });

        PgSchema::check('offers', 'contact_visibility', ['hidden', 'applicants', 'public']);
    }

    public function down(): void
    {
        Schema::table('offers', function (Blueprint $table) {
            $table->dropColumn(['recruiter_name', 'recruiter_phone', 'recruiter_telegram', 'contact_visibility']);
        });
    }
};
