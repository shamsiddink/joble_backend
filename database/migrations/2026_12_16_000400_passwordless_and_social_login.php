<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Вход без пароля и через соцсети.
 *  - login_codes: шестизначные коды входа на почту (сотрудники банков входят только так, соискатели — по желанию);
 *  - social_accounts: привязанные Google, GitHub, Apple ID и Telegram;
 *  - users.email необязательна: Telegram почту не отдаёт, её можно добавить позже.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('login_codes', function (Blueprint $table) {
            $table->id();
            $table->string('email', 255)->index();
            $table->string('code_hash', 64);
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->timestamp('expires_at');
            $table->timestamp('consumed_at')->nullable();
            $table->string('ip', 45)->nullable();
            $table->timestamps();
        });

        Schema::create('social_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            // google | github | apple | telegram
            $table->string('provider', 20);
            $table->string('provider_user_id', 191);
            $table->string('email', 255)->nullable();
            $table->string('name', 150)->nullable();
            $table->timestamps();

            $table->unique(['provider', 'provider_user_id']);
            $table->index('user_id');
        });

        DB::statement('ALTER TABLE users ALTER COLUMN email DROP NOT NULL');
    }

    public function down(): void
    {
        Schema::dropIfExists('social_accounts');
        Schema::dropIfExists('login_codes');
        // Аккаунты без почты (только Telegram) вернуть под NOT NULL нельзя — оставляем колонку как есть
    }
};
