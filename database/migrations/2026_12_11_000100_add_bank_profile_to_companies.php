<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Профиль банка, который рекрутер заполняет после регистрации (страница /employer/onboarding на фронте):
 * фирменный цвет, слоган, факты о банке, контакты HR и «почему у нас».
 * Всё это видно в карточке банка над лентой и на публичной странице банка.
 *
 * Какой это банк из справочника, хранится в уже существующей companies.bank_id;
 * фронт получает и присылает его как bank_key (= banks.slug).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->string('brand_color', 7)->nullable();
            $table->string('tagline', 160)->nullable();
            $table->smallInteger('founded_year')->nullable();
            $table->string('headquarters', 255)->nullable();
            $table->integer('branches_count')->nullable();
            $table->string('phone', 20)->nullable();
            $table->string('hr_email', 255)->nullable();
            $table->string('telegram', 64)->nullable();
            $table->string('instagram', 64)->nullable();
            $table->jsonb('benefits')->default('[]');
        });
    }

    public function down(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->dropColumn([
                'brand_color', 'tagline', 'founded_year', 'headquarters', 'branches_count',
                'phone', 'hr_email', 'telegram', 'instagram', 'benefits',
            ]);
        });
    }
};
