<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Банк подключает администратор площадки, а не сам работодатель.
 *
 *  company_invitations — приглашение в команду банка по ссылке из письма:
 *    владельца приглашает администратор площадки, сотрудников — владелец или администратор банка
 *    (только на почту в официальном домене банка). Токен хранится хэшем.
 *  companies.seats_limit — сколько человек может быть в команде (участники + ожидающие приглашения).
 *  bank_requests — заявка банка на подключение с сайта: вместо самостоятельной регистрации банка.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->unsignedSmallInteger('seats_limit')->default(5);
        });

        Schema::create('company_invitations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('email', 190);
            $table->string('role', 20);                       // owner | admin | recruiter
            $table->char('token_hash', 64)->unique();         // sha256 от токена из ссылки
            $table->foreignId('invited_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('accepted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('expires_at');
            $table->timestamp('accepted_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();

            $table->index(['company_id', 'email']);
        });

        Schema::create('bank_requests', function (Blueprint $table) {
            $table->id();
            $table->string('bank_slug', 60)->nullable();      // banks.slug, если банк выбран из справочника
            $table->string('organization', 150);
            $table->string('contact_name', 150);
            $table->string('position', 150)->nullable();
            $table->string('email', 190);
            $table->string('phone', 40);
            $table->text('note')->nullable();
            $table->string('status', 20)->default('new');     // new | in_progress | connected | rejected
            $table->text('admin_note')->nullable();
            $table->timestamps();

            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bank_requests');
        Schema::dropIfExists('company_invitations');
        Schema::table('companies', function (Blueprint $table) {
            $table->dropColumn('seats_limit');
        });
    }
};
