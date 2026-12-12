<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Подтверждение, что компания — настоящий банк.
 *
 *  company_verifications — заявки работодателя:
 *    corporate_email — код на рабочую почту в домене банка;
 *    manual          — контакт HR для звонка и письмо/доверенность, решает модератор.
 *  verified_email_domains — официальные почтовые домены банков (заполняет модератор в /admin).
 *    Код с такого домена подтверждает банк сразу; с любого другого корпоративного — заявка уходит модератору.
 *
 * Итог проверки — уже существующее поле companies.verified_at (значок «Проверенный банк»).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('company_verifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('method', 20);                     // corporate_email | manual
            $table->string('status', 20);                     // pending_code | pending_review | approved | rejected
            $table->string('email', 190)->nullable();
            $table->string('email_domain', 120)->nullable();
            $table->string('code_hash')->nullable();
            $table->timestamp('code_expires_at')->nullable();
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->string('contact_name', 150)->nullable();
            $table->string('contact_phone', 40)->nullable();
            $table->string('document_path')->nullable();      // приватный диск local, только для модератора
            $table->text('note')->nullable();
            $table->text('review_note')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();

            $table->index(['company_id', 'status']);
            $table->index('status');
        });

        Schema::create('verified_email_domains', function (Blueprint $table) {
            $table->id();
            $table->string('bank_slug', 60)->index();         // banks.slug
            $table->string('domain', 120)->unique();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('verified_email_domains');
        Schema::dropIfExists('company_verifications');
    }
};
