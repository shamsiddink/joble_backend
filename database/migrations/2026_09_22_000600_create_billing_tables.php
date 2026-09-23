<?php

use App\Support\Database\PgSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pricing_plans', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();               // basic, pro, premium
            $table->jsonb('name');
            $table->unsignedBigInteger('price_uzs');
            $table->smallInteger('duration_days')->default(30);
            $table->jsonb('features')->default('{}');           // {"featured_days": 7}
            $table->boolean('is_active')->default(true);
        });

        // Для Payme/Click понадобится отдельная таблица транзакций по их протоколу
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained();
            $table->foreignId('offer_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('pricing_plan_id')->constrained();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedBigInteger('amount_uzs');
            $table->string('status', 10)->default('pending');
            $table->string('provider', 10)->nullable();
            $table->string('provider_txn_id', 100)->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
            $table->unique(['provider', 'provider_txn_id']);
            $table->index(['company_id', 'created_at']);
        });
        PgSchema::check('orders', 'status', ['pending', 'paid', 'failed', 'cancelled', 'refunded']);
        PgSchema::check('orders', 'provider', ['payme', 'click', 'uzum', 'invoice']);
    }

    public function down(): void
    {
        Schema::dropIfExists('orders');
        Schema::dropIfExists('pricing_plans');
    }
};
