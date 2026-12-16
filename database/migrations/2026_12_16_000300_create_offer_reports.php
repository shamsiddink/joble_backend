<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Жалобы на вакансии: кандидат отмечает подозрительную вакансию (фейк, просят деньги, сбор личных данных, спам),
 * администратор разбирает жалобу в /admin/reports — отклоняет или снимает вакансию.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('offer_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('offer_id')->constrained('offers')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            // fake | asks_money | personal_data | spam | other
            $table->string('reason', 20);
            $table->text('comment')->nullable();
            // open | dismissed | actioned
            $table->string('status', 12)->default('open');
            $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('resolved_at')->nullable();
            $table->text('resolution_note')->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at']);
            $table->index(['offer_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('offer_reports');
    }
};
